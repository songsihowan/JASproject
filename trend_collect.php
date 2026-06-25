<?php
/**
 * trend_collect.php — 해시태그 "한 개"만 수집해 DB에 적재 (AJAX).
 *  닷홈 시간제한(보통 30초)을 피하려고 한 번에 해시태그 1개만 처리하고,
 *  화면 JS가 idx를 0,1,2…로 올리며 반복 호출한다.
 *  ⚠️ 해시태그 검색은 주 30개 한도 — 업종당 2~3개만 사용.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/lib_meta.php';
require_once __DIR__ . '/lib_channels.php';
require_once __DIR__ . '/trend_config.php';
header('Content-Type: application/json; charset=utf-8');
@set_time_limit(25);
require_login();

$uid = (int) $_SESSION['user_id'];
$cat = trim($_POST['category'] ?? '');
$idx = (int) ($_POST['idx'] ?? 0);
if (!isset($TREND_CATS[$cat])) { echo json_encode(['ok' => false, 'text' => '알 수 없는 업종이에요.']); exit; }

$cred = get_channel($uid, 'ig_biz');
if (!$cred) { echo json_encode(['ok' => false, 'text' => '트렌드 수집용 연동이 없어요. (trend_debug.php로 점검)']); exit; }

$tags = array_values($TREND_CATS[$cat]);
$ym   = trend_ym();
$pdo  = db();

$totalNow = function () use ($pdo, $cat, $ym): int {
    $st = $pdo->prepare('SELECT COUNT(*) c FROM sns_trend_posts WHERE category = ? AND ym = ?');
    $st->execute([$cat, $ym]);
    return (int) $st->fetch()['c'];
};

// 인덱스를 벗어나면 종료.
if ($idx >= count($tags)) {
    echo json_encode(['ok' => true, 'total' => $totalNow(), 'remain' => 0]); exit;
}

$tag = $tags[$idx];
$g   = 'https://graph.facebook.com/' . META_GRAPH_VER;
$err = '';

// 1) 해시태그 ID.
[$ok1, $d1, $raw1] = meta_http('GET', $g . '/ig_hashtag_search', [
    'user_id' => $cred['account_id'], 'q' => $tag, 'access_token' => $cred['token'],
]);
$hid = $d1['data'][0]['id'] ?? '';

if ($hid !== '') {
    $ins = $pdo->prepare(
        'INSERT INTO sns_trend_posts (category, hashtag, media_id, caption, like_count, comment_count, score, permalink, posted_at, ym)
         VALUES (:cat,:tag,:mid,:cap,:lk,:cm,:sc,:pl,:pa,:ym)
         ON CONFLICT (media_id, ym) DO NOTHING'
    );
    // 2) 게시물 수집 → "이번 달에 올라온 글만" 저장(월별로 깨끗하게).
    //    recent_media(최신) 위주 + top_media(인기)도 받되, 날짜 필터로 이번 달만 남긴다.
    $monthStart = strtotime(date('Y-m-01 00:00:00'));   // 이달 1일 0시
    foreach (['recent_media', 'top_media'] as $edge) {
        [$ok2, $d2] = meta_http('GET', $g . '/' . $hid . '/' . $edge, [
            'user_id'      => $cred['account_id'],
            'fields'       => 'id,caption,like_count,comments_count,permalink,timestamp',
            'limit'        => 30,
            'access_token' => $cred['token'],
        ]);
        foreach (($d2['data'] ?? []) as $m) {
            $ts = isset($m['timestamp']) ? strtotime($m['timestamp']) : 0;
            // 이번 달에 올라온 게시물만 (역대 인기글·지난달 글 제외).
            if ($ts < $monthStart) { continue; }
            $lk = (int) ($m['like_count'] ?? 0);
            $cm = (int) ($m['comments_count'] ?? 0);
            $ins->execute([
                ':cat' => $cat, ':tag' => $tag, ':mid' => (string) ($m['id'] ?? ''),
                ':cap' => mb_substr((string) ($m['caption'] ?? ''), 0, 2000),
                ':lk' => $lk, ':cm' => $cm, ':sc' => $lk + $cm * 2,
                ':pl' => mb_substr((string) ($m['permalink'] ?? ''), 0, 300),
                ':pa' => $ts ? date('Y-m-d H:i:s', $ts) : null,
                ':ym' => $ym,
            ]);
        }
    }
} else {
    $err = '#' . $tag . ' 검색 실패: ' . meta_err($d1, $raw1);
}

$remain = count($tags) - ($idx + 1);
echo json_encode([
    'ok'     => true,
    'tag'    => $tag,
    'total'  => $totalNow(),
    'remain' => $remain,
    'text'   => $err,
], JSON_UNESCAPED_UNICODE);
