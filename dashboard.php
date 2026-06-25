<?php
/**
 * dashboard.php — 로그인 후 홈 (관문 + 사이드바 셸)
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/nav.php';
require_login();

$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }
$name = $_SESSION['name'] ?? '회원';
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>대시보드 — SNS Auto</title>
<link rel="stylesheet" href="app.css">
</head>
<body>
<?php render_shell_open('home', $p); ?>
<div class="wrap">
  <div class="pbar">
    <span>🏪 <b><?= htmlspecialchars($p['biz_type']) ?></b> · <?= htmlspecialchars($p['store_name']) ?></span>
    <a href="settings.php"><i class="ti ti-settings"></i> 설정</a>
  </div>
  <div class="studio-head"><h1><?= htmlspecialchars($name) ?>님, 안녕하세요 👋</h1><p>무엇을 하시겠어요?</p></div>
  <div class="grid2" style="grid-template-columns:1fr 1fr;">
    <a href="compose.php" class="card" style="text-decoration:none;display:flex;flex-direction:column;gap:6px;">
      <i class="ti ti-sparkles" style="font-size:28px;color:var(--pri)"></i>
      <b style="font-size:16px">새 글 작성·예약</b>
      <span class="subtle">AI로 게시글을 만들고 예약/발행해요.</span>
    </a>
    <a href="posts.php" class="card" style="text-decoration:none;display:flex;flex-direction:column;gap:6px;">
      <i class="ti ti-list-check" style="font-size:28px;color:var(--pri)"></i>
      <b style="font-size:16px">예약 목록</b>
      <span class="subtle">예약·발행한 글을 한눈에 봐요.</span>
    </a>
  </div>
</div>
<?php render_shell_close(); ?>
</body>
</html>
