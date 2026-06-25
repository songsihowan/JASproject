<?php
/**
 * trend_ingest.php — PC 수집기(collect.py)와 닷홈 DB 사이의 가벼운 창구.
 *  PC에서 메타·AI 작업을 다 하고, 여기로는 "완성된 한 줄"만 보내 저장한다.
 *  → 닷홈은 빠른 INSERT만 하므로 타임아웃이 없다. 외부 DB 접속도 불필요.
 *
 *  보안: ?key=CRON_SECRET 필요.
 *  동작:
 *   - action=creds    : 수집에 필요한 토큰·키·설정을 PC에 내려줌(운영자만).
 *   - action=existing : 이번 달 이미 저장된 media_id 목록(중복 방지).
 *   - action=save     : 완성된 게시물 한 줄 INSERT.
 *   - action=cleanup  : 1년 지난 데이터 삭제.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_channels.php';
require_once __DIR__ . '/trend_config.php';
header('Content-Type: application/json; charset=utf-8');

if (($_GET['key'] ?? ($_POST['key'] ?? '')) !== CRON_SECRET) { http_response_code(403); echo json_encode(['ok' => false, 'text' => 'forbidden']); exit; }

$pdo    = db();
$ym     = trend_ym();
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

if ($action === 'creds') {
    $owner = $pdo->query("SELECT user_id FROM sns_channels WHERE platform='ig_biz' ORDER BY connected_at DESC LIMIT 1")->fetch();
    if (!$owner) { echo json_encode(['ok' => false, 'text' => 'ig_biz 연동 계정 없음']); exit; }
    $cred = get_channel((int) $owner['user_id'], 'ig_biz');
    echo json_encode([
        'ok'           => true,
        'ig_id'        => $cred['account_id'],
        'ig_token'     => $cred['token'],
        'gemini_key'   => GEMINI_API_KEY,
        'gemini_model' => GEMINI_MODEL,
        'graph_ver'    => defined('META_GRAPH_VER') ? META_GRAPH_VER : 'v21.0',
        'ym'           => $ym,
        'month_start'  => date('Y-m-01\T00:00:00+0000'),
        'cats'         => $TREND_CATS,
        'types'        => $TREND_TYPES,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'existing') {
    $st = $pdo->prepare("SELECT media_id FROM sns_trend_posts WHERE ym = ?");
    $st->execute([$ym]);
    echo json_encode(['ok' => true, 'ids' => array_column($st->fetchAll(), 'media_id')]);
    exit;
}

if ($action === 'save') {
    $f = $_POST;
    $st = $pdo->prepare(
        'INSERT INTO sns_trend_posts
           (category,hashtag,media_id,caption,like_count,comment_count,comment_total,comment_positive,score,scored,ptype,permalink,posted_at,ym)
         VALUES (:cat,:tag,:mid,:cap,:lk,:cm,:ct,:cp,:sc,1,:pt,:pl,:pa,:ym)
         ON CONFLICT (media_id, ym) DO NOTHING'
    );
    $st->execute([
        ':cat' => mb_substr((string) ($f['category'] ?? ''), 0, 40),
        ':tag' => mb_substr((string) ($f['hashtag'] ?? ''), 0, 60),
        ':mid' => (string) ($f['media_id'] ?? ''),
        ':cap' => mb_substr((string) ($f['caption'] ?? ''), 0, 2000),
        ':lk'  => (int) ($f['like_count'] ?? 0),
        ':cm'  => (int) ($f['comment_count'] ?? 0),
        ':ct'  => (int) ($f['comment_total'] ?? 0),
        ':cp'  => (int) ($f['comment_positive'] ?? 0),
        ':sc'  => (int) ($f['score'] ?? 0),
        ':pt'  => mb_substr((string) ($f['ptype'] ?? '기타'), 0, 20),
        ':pl'  => mb_substr((string) ($f['permalink'] ?? ''), 0, 300),
        ':pa'  => ($f['posted_at'] ?? '') !== '' ? (string) $f['posted_at'] : null,
        ':ym'  => $ym,
    ]);
    echo json_encode(['ok' => true, 'inserted' => $st->rowCount()]);
    exit;
}

if ($action === 'cleanup') {
    $d = $pdo->prepare("DELETE FROM sns_trend_posts WHERE created_at < (NOW() - INTERVAL '1 year')");
    $d->execute();
    $pdo->prepare("DELETE FROM sns_trend_insights WHERE created_at < (NOW() - INTERVAL '1 year')")->execute();
    echo json_encode(['ok' => true, 'deleted' => $d->rowCount()]);
    exit;
}

echo json_encode(['ok' => false, 'text' => 'action 지정(creds/existing/save/cleanup)']);
