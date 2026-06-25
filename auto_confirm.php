<?php
/**
 * auto_confirm.php - 미리보기에서 [이대로 예약]을 누르면 호출.
 * 이미 만들어 둔 카드 경로/글/시간/플랫폼/반복을 받아 sns_posts에 status='scheduled'로 저장.
 * (재생성 없음 = AI 비용 추가 없음.) 실제 발행은 cron.php가 시간 맞춰.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/db.php';
require_login();
$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }
$uid = (int) $_SESSION['user_id'];

function back(string $kind, string $msg): void
{
    $_SESSION['flash'] = $kind . ':' . $msg;
    header('Location: scheduled.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { back('err', '잘못된 접근이에요.'); }

// 글.
$caption = trim($_POST['caption'] ?? '');
if ($caption === '') { back('err', '글 내용이 비어 있어요.'); }

// 카드 경로 검증: uploads/ 안의 실제 이미지 파일만 허용(경로 조작 방지).
$cards = (array) ($_POST['cards'] ?? []);
$valid = [];
foreach ($cards as $c) {
    $rel = 'uploads/' . basename((string) $c);
    if (preg_match('/\.(png|jpe?g|webp)$/i', $rel) && is_file(__DIR__ . '/' . $rel)) {
        $valid[] = $rel;
    }
}
$valid = array_slice($valid, 0, 3);
if (!$valid) { back('err', '카드 이미지를 찾을 수 없어요. 다시 만들어 주세요.'); }
$imagePath = implode(',', $valid);

// 플랫폼.
$allowedP = ['instagram', 'facebook', 'threads', 'band'];
$targets = array_values(array_intersect((array) ($_POST['targets'] ?? []), $allowedP));
if (!$targets) { back('err', '발행할 플랫폼이 없어요.'); }
$targetsStr = implode(',', $targets);

// 시간.
$date = trim($_POST['sched_date'] ?? '');
$time = trim($_POST['sched_time'] ?? '');
$ts   = strtotime($date . ' ' . $time);
if ($ts === false) { back('err', '발행 시간이 올바르지 않아요.'); }
if ($ts < time() - 120) { back('err', '발행 시간이 이미 지났어요. 다시 정해주세요.'); }
$scheduledDb = date('Y-m-d H:i:s', $ts);

// 반복.
$repeat = $_POST['repeat_rule'] ?? 'none';
if (!in_array($repeat, ['none', 'daily', 'weekly'], true)) { $repeat = 'none'; }

// 저장.
try {
    db()->prepare(
        'INSERT INTO sns_posts (user_id, content, image_path, scheduled_at, targets, status, repeat_rule)
         VALUES (:u,:c,:img,:s,:t,:st,:r)'
    )->execute([
        ':u' => $uid, ':c' => $caption, ':img' => $imagePath,
        ':s' => $scheduledDb, ':t' => $targetsStr, ':st' => 'scheduled', ':r' => $repeat,
    ]);
} catch (Throwable $e) {
    back('err', '예약 저장 실패: ' . mb_substr($e->getMessage(), 0, 160));
}

$when = date('n월 j일 H:i', $ts);
$rep  = $repeat === 'daily' ? ' (매일 반복)' : ($repeat === 'weekly' ? ' (매주 반복)' : '');
back('ok', '예약했어요! ' . $when . '에 ' . implode('.', $targets) . '에 자동으로 올라가요' . $rep . '. (아래 목록에서 취소·시간변경 가능)');
