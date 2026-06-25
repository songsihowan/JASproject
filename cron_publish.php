<?php
/**
 * cron_publish.php — 예약·반복 글을 "시각이 되면" 실제로 인스타에 올리는 일꾼.
 *
 * 왜 필요: 서버가 스스로 시간을 못 재서, 외부 크론(cron-job.org)이 이 주소를
 *         1분~5분마다 두드려 줘야 예약 글이 제때 발행됨.
 * 호출 예: https://songsh.pureprompt.io/sns-login/cron_publish.php?key=sns-cron-7f3a9
 *
 * 동작:
 *   - 발행 시각이 지난 'scheduled' 글 중 인스타 대상인 것을 골라 발행.
 *   - 1회 예약 → 'published'로 마무리.
 *   - 반복(daily/weekly) → 발행 후 다음 시각으로 재예약(계속 돌게).
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib_meta.php';
require_once __DIR__ . '/lib_band.php';
require_once __DIR__ . '/lib_channels.php';

header('Content-Type: text/plain; charset=utf-8');

// 보안: 정해진 key 없이는 실행 금지(아무나 못 돌리게).
if (($_GET['key'] ?? '') !== CRON_SECRET) {
    http_response_code(403);
    echo 'forbidden';
    exit;
}

$pdo = db();
// 시각이 지난 예약 글(인스타/페북 대상)만.
$rows = $pdo->query(
    "SELECT * FROM sns_posts
     WHERE status = 'scheduled'
       AND scheduled_at <= NOW()
       AND (targets LIKE '%instagram%' OR targets LIKE '%facebook%' OR targets LIKE '%band%')
     ORDER BY scheduled_at ASC
     LIMIT 10"
)->fetchAll();

if (!$rows) {
    echo "발행할 예약 글 없음 (" . date('Y-m-d H:i:s') . ")";
    exit;
}

$done = 0; $fail = 0;
foreach ($rows as $po) {
    $tg      = explode(',', $po['targets']);
    $content = $po['content'];
    $img     = (string) ($po['image_path'] ?? '');

    // 대상 플랫폼별로 발행. 하나라도 실패하면 ok=false.
    $ok = true; $detail = [];
    $puid = (int) $po['user_id'];
    if (in_array('instagram', $tg, true)) {
        $cred = get_channel($puid, 'instagram');
        $ri = $cred ? meta_publish_instagram($content, $img, $cred) : ['ok' => false, 'error' => '인스타 미연동'];
        $detail[] = 'IG ' . ($ri['ok'] ? '✓' : '✗ ' . $ri['error']);
        if (!$ri['ok']) { $ok = false; }
    }
    if (in_array('facebook', $tg, true)) {
        $cred = get_channel($puid, 'facebook');
        $rf = $cred ? fb_publish_page($content, $img, $cred) : ['ok' => false, 'error' => '페북 미연동'];
        $detail[] = 'FB ' . ($rf['ok'] ? '✓' : '✗ ' . $rf['error']);
        if (!$rf['ok']) { $ok = false; }
    }
    if (in_array('band', $tg, true)) {
        $cred = get_channel($puid, 'band');
        $rb = $cred ? band_publish($content, $img, $cred) : ['ok' => false, 'error' => '밴드 미연동'];
        $detail[] = 'BAND ' . ($rb['ok'] ? '✓' : '✗ ' . $rb['error']);
        if (!$rb['ok']) { $ok = false; }
    }
    $r = ['ok' => $ok, 'error' => implode(' / ', $detail)];

    if ($r['ok']) {
        $done++;
        if (in_array($po['repeat_rule'], ['daily', 'weekly'], true)) {
            // 반복 글: 다음 시각으로 재예약(계속 돌게).
            $add  = $po['repeat_rule'] === 'weekly' ? '+7 days' : '+1 day';
            $next = date('Y-m-d H:i:s', strtotime($po['scheduled_at'] . ' ' . $add));
            // 다음 시각이 과거면 오늘 기준으로 당겨줌(밀린 경우 방지).
            if (strtotime($next) <= time()) {
                $next = date('Y-m-d H:i:s', strtotime('now ' . $add));
            }
            $pdo->prepare('UPDATE sns_posts SET scheduled_at = ? WHERE id = ?')->execute([$next, $po['id']]);
            echo "✓ #{$po['id']} 발행+재예약({$po['repeat_rule']}) → {$next}\n";
        } else {
            $pdo->prepare("UPDATE sns_posts SET status = 'published' WHERE id = ?")->execute([$po['id']]);
            echo "✓ #{$po['id']} 발행 완료\n";
        }
    } else {
        $fail++;
        $pdo->prepare("UPDATE sns_posts SET status = 'failed' WHERE id = ?")->execute([$po['id']]);
        echo "✗ #{$po['id']} 실패: " . $r['error'] . "\n";
    }
}

echo "\n끝. 성공 {$done}건, 실패 {$fail}건 (" . date('Y-m-d H:i:s') . ")";
