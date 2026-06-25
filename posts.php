<?php
/**
 * posts.php — 발행 내역 (사장님이 보는 "내 글 목록")
 *
 * 하는 일: 내가 올린 글을 최신순으로, 앱 공통 사이드바 안에서 보여준다.
 *   - 사진 썸네일 · 글 내용 · 상태(발행완료/실패/예약) · 시각
 *   - 플랫폼 태그를 누르면 실제 올라간 게시물로 바로가기(sns_published.permalink)
 *   - 방금 발행했다면 위에 flash 결과 배너 표시
 *
 * compose.php와 같은 틀(render_shell_open/close + app.css)을 써서 디자인을 통일한다.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/nav.php';
require_login();

$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }

$pdo = db();
$uid = (int) $_SESSION['user_id'];

function h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

// 방금 발행 결과(flash) 꺼내기 — 한 번 보여주고 비운다.
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
$flashKind = ''; $flashMsg = '';
if ($flash !== '' && strpos($flash, ':') !== false) {
    [$flashKind, $flashMsg] = explode(':', $flash, 2);
}

// 내 글 목록(최신 50개).
try {
    $st = $pdo->prepare(
        'SELECT id, content, image_path, targets, status, repeat_rule, scheduled_at
         FROM sns_posts WHERE user_id = :u ORDER BY id DESC LIMIT 50'
    );
    $st->execute([':u' => $uid]);
    $posts = $st->fetchAll();
} catch (Throwable $e) { $posts = null; }

// 발행 바로가기 링크(글ID별 → 플랫폼별 permalink).
$linksByPost = [];
try {
    $st2 = $pdo->prepare(
        'SELECT post_id, platform, permalink FROM sns_published
         WHERE user_id = :u AND post_id IS NOT NULL'
    );
    $st2->execute([':u' => $uid]);
    foreach ($st2->fetchAll() as $row) {
        $linksByPost[(int) $row['post_id']][$row['platform']] = $row['permalink'];
    }
} catch (Throwable $e) { /* 테이블 없으면 링크 없이 표시 */ }

$PLAT = ['instagram' => '인스타', 'facebook' => '페북', 'band' => '밴드', 'threads' => '스레드', 'youtube' => '유튜브', 'twitter' => '트위터', 'tiktok' => '틱톡'];
$STATUS = [
    'published' => ['발행 완료', '#16a34a'],
    'failed'    => ['발행 실패', '#dc2626'],
    'scheduled' => ['예약됨',    '#0050cb'],
];
$base = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>발행 내역 — SNS Auto</title>
<link rel="stylesheet" href="app.css">
<style>
  .flash{border-radius:12px;padding:13px 16px;font-size:14px;font-weight:600;margin-bottom:18px;display:flex;align-items:center;gap:9px;}
  .flash.ok{background:#eafaf0;color:#16794a;border:1px solid #bfead0;}
  .flash.warn{background:#fff7ed;color:#9a3412;border:1px solid #fed7aa;}
  .flash.err{background:#fdecec;color:#b91c1c;border:1px solid #f7c9c9;}
  .pl-item{display:flex;gap:14px;padding:14px;border:1px solid var(--high);border-radius:14px;background:#fff;margin-bottom:12px;}
  .pl-thumb{width:76px;height:76px;border-radius:11px;object-fit:cover;background:var(--cardlow);flex-shrink:0;}
  .pl-thumb.empty{display:flex;align-items:center;justify-content:center;color:var(--outv);font-size:26px;}
  .pl-body{flex:1;min-width:0;}
  .pl-meta{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:5px;}
  .pl-badge{font-size:12px;font-weight:700;padding:3px 10px;border-radius:20px;color:#fff;}
  .pl-time{color:var(--out);font-size:12px;}
  .pl-text{font-size:14px;color:var(--ink,#222);line-height:1.55;margin:0 0 9px;word-break:break-word;
           display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
  .pl-tags{display:flex;gap:6px;flex-wrap:wrap;}
  .pl-tag{font-size:12px;font-weight:600;color:var(--out);background:var(--cardlow);border-radius:8px;padding:4px 10px;text-decoration:none;}
  .pl-tag.live{color:var(--pri);background:rgba(0,80,203,.09);}
  .pl-empty{text-align:center;color:var(--out);padding:54px 0;line-height:1.7;}
</style>
</head>
<body>
<?php render_shell_open('posts', $p); ?>

<div class="wrap">
  <div class="pbar">
    <span>📋 발행 내역</span>
    <a href="compose.php"><i class="ti ti-plus"></i> 새 글 작성</a>
  </div>

  <div class="studio-head"><h1>발행 내역</h1><p>지금까지 올린 글과 결과를 한눈에 볼 수 있어요. 플랫폼 태그를 누르면 실제 게시물로 이동해요.</p></div>

  <?php if ($flashMsg !== ''): ?>
    <div class="flash <?= h($flashKind ?: 'ok') ?>">
      <i class="ti ti-<?= $flashKind === 'err' ? 'alert-circle' : ($flashKind === 'warn' ? 'alert-triangle' : 'circle-check') ?>"></i>
      <span><?= h($flashMsg) ?></span>
    </div>
  <?php endif; ?>

  <?php if ($posts === null): ?>
    <div class="flash err"><i class="ti ti-alert-circle"></i><span>목록을 불러오지 못했어요. DB 설치(setup_db_v2.sql)가 됐는지 확인해 주세요.</span></div>
  <?php elseif (!$posts): ?>
    <div class="card pl-empty">아직 올린 글이 없어요.<br>‘새 글 작성’으로 첫 글을 올려보세요.</div>
  <?php else: ?>
    <?php foreach ($posts as $po):
        $stt = $STATUS[$po['status']] ?? [$po['status'], '#888'];
        $firstImg = trim(explode(',', (string) $po['image_path'])[0] ?? '');
        $isVid = preg_match('/\.(mp4|mov|webm|m4v)$/i', $firstImg);
        $thumb = ($firstImg !== '' && !$isVid)
                 ? (preg_match('#^https?://#i', $firstImg) ? $firstImg : ($base !== '' ? $base . '/' . ltrim($firstImg, '/') : $firstImg))
                 : '';
        $tgs = array_filter(array_map('trim', explode(',', (string) $po['targets'])));
        $links = $linksByPost[(int) $po['id']] ?? [];
    ?>
      <div class="pl-item">
        <?php if ($thumb !== ''): ?>
          <img class="pl-thumb" src="<?= h($thumb) ?>" loading="lazy" alt="">
        <?php else: ?>
          <div class="pl-thumb empty"><?= $isVid ? '🎬' : '📝' ?></div>
        <?php endif; ?>
        <div class="pl-body">
          <div class="pl-meta">
            <span class="pl-badge" style="background:<?= $stt[1] ?>"><?= h($stt[0]) ?></span>
            <?php if ($po['repeat_rule'] && $po['repeat_rule'] !== 'none'): ?>
              <span class="pl-badge" style="background:#7c3aed;">🔁 <?= $po['repeat_rule'] === 'weekly' ? '매주' : '매일' ?></span>
            <?php endif; ?>
            <span class="pl-time"><?= h($po['scheduled_at']) ?></span>
          </div>
          <p class="pl-text"><?= $po['content'] !== '' ? h($po['content']) : '(내용 없음)' ?></p>
          <div class="pl-tags">
            <?php foreach ($tgs as $t): $lbl = $PLAT[$t] ?? $t; $url = $links[$t] ?? ''; ?>
              <?php if ($url !== ''): ?>
                <a class="pl-tag live" href="<?= h($url) ?>" target="_blank" rel="noopener"><?= h($lbl) ?> ↗</a>
              <?php else: ?>
                <span class="pl-tag"><?= h($lbl) ?></span>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php render_shell_close(); ?>
</body>
</html>
