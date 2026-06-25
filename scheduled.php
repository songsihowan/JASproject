<?php
/**
 * scheduled.php - 내 "예약 대기" 글 목록 + 취소 + 시간변경.
 * cron.php는 status='scheduled'만 발행하므로, 취소하면 status='canceled'로 바꿔 발행에서 빠진다.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/nav.php';
require_login();
$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }
$uid = (int) $_SESSION['user_id'];
$pdo = db();

/* ----- 동작 처리(취소/시간변경) ----- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $id  = (int) ($_POST['id'] ?? 0);

    if ($act === 'cancel' && $id > 0) {
        $pdo->prepare("UPDATE sns_posts SET status='canceled' WHERE id=:id AND user_id=:u AND status='scheduled'")
            ->execute([':id' => $id, ':u' => $uid]);
        $_SESSION['flash'] = 'ok:예약을 취소했어요.';
    } elseif ($act === 'reschedule' && $id > 0) {
        $ts = strtotime(trim($_POST['sched_date'] ?? '') . ' ' . trim($_POST['sched_time'] ?? ''));
        if ($ts === false) {
            $_SESSION['flash'] = 'err:시간이 올바르지 않아요.';
        } elseif ($ts < time() - 120) {
            $_SESSION['flash'] = 'err:이미 지난 시간이에요. 미래로 정해주세요.';
        } else {
            $pdo->prepare("UPDATE sns_posts SET scheduled_at=:s WHERE id=:id AND user_id=:u AND status='scheduled'")
                ->execute([':s' => date('Y-m-d H:i:s', $ts), ':id' => $id, ':u' => $uid]);
            $_SESSION['flash'] = 'ok:발행 시간을 ' . date('n월 j일 H:i', $ts) . '로 바꿨어요.';
        }
    }
    header('Location: scheduled.php');
    exit;
}

/* ----- 목록 ----- */
$rows = [];
try {
    $st = $pdo->prepare(
        "SELECT id, content, image_path, scheduled_at, targets, repeat_rule
           FROM sns_posts
          WHERE user_id=:u AND status='scheduled'
          ORDER BY scheduled_at ASC"
    );
    $st->execute([':u' => $uid]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $rows = []; }

// flash.
$flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
$fk = ''; $fm = '';
if ($flash !== '' && strpos($flash, ':') !== false) { [$fk, $fm] = explode(':', $flash, 2); }

$platLabel = ['instagram' => '인스타', 'facebook' => '페북', 'threads' => '스레드', 'band' => '밴드'];
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES); };
?>
<!DOCTYPE html>
<html lang="ko"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>예약 목록 — SNS Auto</title>
<link rel="stylesheet" href="app.css">
<style>
  .item{display:flex;gap:12px;padding:14px;border:1px solid var(--high);border-radius:14px;margin-bottom:12px;background:#fff;}
  .item img{width:72px;height:90px;object-fit:cover;border-radius:10px;border:1px solid var(--high);flex-shrink:0;}
  .item .body{flex:1;min-width:0;}
  .item .when{font-weight:700;}
  .item .cap{font-size:13px;color:var(--out);margin:4px 0;max-height:38px;overflow:hidden;}
  .tagk{font-size:11px;color:var(--pri);background:#f3f0ff;border:1px solid #e3dcff;border-radius:9999px;padding:2px 8px;margin-right:4px;}
  .acts{display:flex;gap:8px;margin-top:8px;align-items:center;flex-wrap:wrap;}
  .acts button,.acts a{font-size:12px;padding:6px 12px;border-radius:9999px;border:1px solid var(--high);background:#fff;cursor:pointer;text-decoration:none;color:var(--out);}
  .acts .danger{color:#c0392b;border-color:#f0c9c2;}
  details.resched{margin-top:8px;} details.resched>summary{font-size:12px;color:var(--pri);cursor:pointer;}
  .resched .rrow{display:flex;gap:8px;margin-top:8px;}
  .resched input{padding:8px;border:1px solid var(--high);border-radius:8px;}
</style>
</head><body>
<?php render_shell_open('auto', $p); ?>
<div class="wrap" style="max-width:640px">
  <div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
      <h1 class="title" style="margin:0;">🗓 예약 목록</h1>
      <a href="auto.php" class="btn btn-primary" style="width:auto;padding:8px 16px;font-size:13px;text-decoration:none;">+ 새 자동 카드뉴스</a>
    </div>
    <p class="subtle">정한 시간에 자동으로 올라갈 예약들이에요. 시간 전이면 취소하거나 시간을 바꿀 수 있어요.</p>

    <?php if ($fm !== ''): ?>
      <div class="msg <?= $fk === 'ok' ? 'ok' : 'e' ?>" style="display:block;margin:14px 0;<?= $fk === 'ok' ? '' : 'color:#c0392b;' ?>"><?= $fk === 'ok' ? '✓ ' : '⚠ ' ?><?= $h($fm) ?></div>
    <?php endif; ?>

    <?php if (!$rows): ?>
      <div class="warnbox" style="margin-top:14px;"><i class="ti ti-calendar"></i> 예약 대기 중인 글이 없어요. <a href="auto.php">새 자동 카드뉴스</a>를 만들어 보세요.</div>
    <?php else: ?>
      <?php foreach ($rows as $r):
        $imgs = array_filter(array_map('trim', explode(',', (string) $r['image_path'])));
        $thumb = $imgs[0] ?? '';
        $ts = strtotime($r['scheduled_at']);
        $tg = array_filter(array_map('trim', explode(',', (string) $r['targets'])));
        $rep = $r['repeat_rule'] === 'daily' ? '매일' : ($r['repeat_rule'] === 'weekly' ? '매주' : '');
      ?>
      <div class="item">
        <?php if ($thumb !== ''): ?><img src="<?= $h($thumb) ?>" alt=""><?php endif; ?>
        <div class="body">
          <div class="when">🗓 <?= $h(date('n월 j일(D) H:i', $ts)) ?> <?= $rep ? '<span class="tagk">' . $rep . ' 반복</span>' : '' ?></div>
          <div>
            <?php foreach ($tg as $t): ?><span class="tagk"><?= $h($platLabel[$t] ?? $t) ?></span><?php endforeach; ?>
            <?= count($imgs) > 1 ? '<span class="tagk">카드 ' . count($imgs) . '장</span>' : '' ?>
          </div>
          <div class="cap"><?= $h(mb_substr((string) $r['content'], 0, 60)) ?><?= mb_strlen((string) $r['content']) > 60 ? '…' : '' ?></div>
          <div class="acts">
            <form method="post" onsubmit="return confirm('이 예약을 취소할까요?');" style="display:inline;">
              <input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button type="submit" class="danger">취소</button>
            </form>
            <details class="resched">
              <summary>시간 변경</summary>
              <form method="post" class="rrow">
                <input type="hidden" name="action" value="reschedule"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <input type="date" name="sched_date" value="<?= $h(date('Y-m-d', $ts)) ?>" required>
                <input type="time" name="sched_time" value="<?= $h(date('H:i', $ts)) ?>" required>
                <button type="submit" class="btn btn-primary" style="width:auto;padding:6px 14px;font-size:12px;">저장</button>
              </form>
            </details>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
<?php render_shell_close(); ?>
</body></html>
