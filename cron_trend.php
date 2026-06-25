<?php
/**
 * cron_trend.php — 트렌드 수집 (아주 잘게: 해시태그 1개 / 게시물 1개 단위).
 *   - mode=collect&ci=0 : 해시태그 1개만 수집(메타 호출 3번, AI 안 씀).
 *   - mode=analyze       : ptype 없는 글 1개를 댓글감성+유형분류.
 *  trend_run.php 가 둘을 끝까지 반복. 외부 크론(?key=)은 예산 안에서 돌림.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/lib_meta.php';
require_once __DIR__ . '/lib_channels.php';
require_once __DIR__ . '/lib_trend.php';
require_once __DIR__ . '/trend_config.php';
@set_time_limit(0);
@ignore_user_abort(true);

$byKey   = (($_GET['key'] ?? '') === CRON_SECRET);
$byLogin = !empty($_SESSION['user_id']);
if (!$byKey && !$byLogin) { http_response_code(403); echo 'forbidden'; exit; }
header('Content-Type: application/json; charset=utf-8');

$pdo = db();
$ym  = trend_ym();
$monthStart = strtotime(date('Y-m-01 00:00:00'));
$cutoff48   = time() - 48 * 3600;

// 전 업종 해시태그를 한 줄 목록으로 평탄화.
$flat = [];
foreach ($TREND_CATS as $cat => $tags) { foreach ($tags as $tag) { $flat[] = ['cat' => $cat, 'tag' => $tag]; } }

$owner = $pdo->query("SELECT user_id FROM sns_channels WHERE platform='ig_biz' ORDER BY connected_at DESC LIMIT 1")->fetch();
if (!$owner) { echo json_encode(['ok' => false, 'text' => '수집용(ig_biz) 연동 계정이 없어요.']); exit; }
$cred = get_channel((int) $owner['user_id'], 'ig_biz');
$g = 'https://graph.facebook.com/' . META_GRAPH_VER;

/** 해시태그 1개 수집(메타 호출 3번). 반환 저장 수. */
function collect_tag(PDO $pdo, array $cred, string $g, string $cat, string $tag, string $ym, int $monthStart, int $cutoff48): int
{
    [$okh, $dh] = meta_http('GET', $g . '/ig_hashtag_search', ['user_id' => $cred['account_id'], 'q' => $tag, 'access_token' => $cred['token']]);
    $hid = $dh['data'][0]['id'] ?? '';
    if ($hid === '') { return 0; }

    $ins = $pdo->prepare(
        'INSERT INTO sns_trend_posts
           (category,hashtag,media_id,caption,like_count,comment_count,comment_total,comment_positive,score,scored,ptype,permalink,posted_at,ym)
         VALUES (:cat,:tag,:mid,:cap,:lk,:cm,0,0,:sc,1,NULL,:pl,:pa,:ym)
         ON CONFLICT (media_id, ym) DO NOTHING'
    );
    $saved = 0;
    foreach (['recent_media', 'top_media'] as $edge) {
        [$ok, $d] = meta_http('GET', $g . '/' . $hid . '/' . $edge, [
            'user_id' => $cred['account_id'], 'fields' => 'id,caption,like_count,comments_count,permalink,timestamp', 'limit' => 20, 'access_token' => $cred['token'],
        ]);
        foreach (($d['data'] ?? []) as $m) {
            $ts = isset($m['timestamp']) ? strtotime($m['timestamp']) : 0;
            if ($ts < $monthStart || $ts > $cutoff48) { continue; }
            $lk = (int) ($m['like_count'] ?? 0);
            $cm = (int) ($m['comments_count'] ?? 0);
            $ins->execute([
                ':cat' => $cat, ':tag' => $tag, ':mid' => (string) ($m['id'] ?? ''),
                ':cap' => mb_substr((string) ($m['caption'] ?? ''), 0, 2000),
                ':lk' => $lk, ':cm' => $cm, ':sc' => $lk + $cm * 2,
                ':pl' => mb_substr((string) ($m['permalink'] ?? ''), 0, 300),
                ':pa' => $ts ? date('Y-m-d H:i:s', $ts) : null, ':ym' => $ym,
            ]);
            if ($ins->rowCount() > 0) { $saved++; }
        }
    }
    return $saved;
}

/** ptype 없는 글 1개 분석. 반환 남은 미분석 수. */
function analyze_one(PDO $pdo, array $cred, string $ym): int
{
    global $TREND_TYPES;
    $q = $pdo->prepare("SELECT id, media_id, caption, like_count, comment_count FROM sns_trend_posts WHERE ym=? AND ptype IS NULL LIMIT 1");
    $q->execute([$ym]);
    if ($r = $q->fetch()) {
        $sent  = trend_comment_sentiment((string) $r['media_id'], $cred);
        $pos   = $sent['total'] > 0 ? $sent['positive'] : (int) $r['comment_count'];
        $score = (int) $r['like_count'] + $pos * 2;
        $types = trend_classify_captions([(string) $r['caption']], $TREND_TYPES);
        $pdo->prepare("UPDATE sns_trend_posts SET comment_total=?, comment_positive=?, score=?, ptype=? WHERE id=?")
            ->execute([$sent['total'], $sent['positive'], $score, $types[0] ?? '기타', $r['id']]);
    }
    $rem = $pdo->prepare("SELECT COUNT(*) c FROM sns_trend_posts WHERE ym=? AND ptype IS NULL");
    $rem->execute([$ym]);
    return (int) $rem->fetch()['c'];
}

$mode = $_GET['mode'] ?? '';

if ($mode === 'collect') {
    $ci = (int) ($_GET['ci'] ?? 0);
    if ($ci >= count($flat)) { echo json_encode(['ok' => true, 'done' => true, 'totalTags' => count($flat)]); exit; }
    $f = $flat[$ci];
    $saved = collect_tag($pdo, $cred, $g, $f['cat'], $f['tag'], $ym, $monthStart, $cutoff48);
    echo json_encode(['ok' => true, 'mode' => 'collect', 'ci' => $ci, 'tag' => $f['tag'], 'saved' => $saved, 'next' => $ci + 1, 'totalTags' => count($flat)], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($mode === 'analyze') {
    $remain = analyze_one($pdo, $cred, $ym);
    if ($remain <= 0) { $pdo->prepare("DELETE FROM sns_trend_posts WHERE created_at < (NOW() - INTERVAL '1 year')")->execute(); }
    $tot = (int) $pdo->query("SELECT COUNT(*) c FROM sns_trend_posts WHERE ym=" . $pdo->quote($ym))->fetch()['c'];
    echo json_encode(['ok' => true, 'mode' => 'analyze', 'remain' => $remain, 'total' => $tot], JSON_UNESCAPED_UNICODE);
    exit;
}

// 외부 크론(키): 예산 안에서 수집→분석.
if ($byKey) {
    header('Content-Type: text/plain; charset=utf-8');
    $start = time(); $saved = 0;
    foreach ($flat as $f) { $saved += collect_tag($pdo, $cred, $g, $f['cat'], $f['tag'], $ym, $monthStart, $cutoff48); if (time() - $start > 18) { break; } }
    $rem = 1;
    while ($rem > 0 && (time() - $start) < 25) { $rem = analyze_one($pdo, $cred, $ym); }
    $pdo->prepare("DELETE FROM sns_trend_posts WHERE created_at < (NOW() - INTERVAL '1 year')")->execute();
    echo "트렌드 수집 (" . date('Y-m-d H:i') . ") · 새로 저장 {$saved}건 · 미분석 남음 {$rem}건";
    exit;
}

echo json_encode(['ok' => false, 'text' => 'mode를 지정하세요(collect/analyze).']);
