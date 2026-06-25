<?php
/**
 * nav.php — 공용 앱 셸(사이드바 + 모바일 상단바)
 * 사용법: 각 화면에서 require 후 render_shell_open('compose') ... 본문 ... render_shell_close()
 * 왜 함수로: 사이드바를 화면마다 복붙하지 않고 한 곳에서 관리하기 위해.
 */

function render_shell_open(string $active, array $profile = null): void
{
    $name = $_SESSION['name'] ?? '회원';
    $initial = mb_substr($name, 0, 1);
    // 메뉴: [키, 라벨, 아이콘, 링크, 준비중?]
    $items = [
        ['home',     '대시보드',  'ti-dashboard',   'dashboard.php', false],
        ['compose',  '콘텐츠',    'ti-edit',        'compose.php',   false],
        ['report',   '리포트',    'ti-chart-bar',   'trends.php',    false],
        ['comment',  '댓글 관리', 'ti-message-2',   '#',             true],
        ['settings', '설정',      'ti-settings',    'settings.php',  false],
    ];
    ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/tabler-icons/3.2.0/tabler-icons.min.css">
<div class="mtop">
  <button class="burger" onclick="document.querySelector('.sidebar').classList.add('open');document.querySelector('.scrim').classList.add('open');" aria-label="메뉴 열기"><i class="ti ti-menu-2"></i></button>
  <span class="mbrand">SNS Auto</span>
</div>
<div class="scrim" onclick="this.classList.remove('open');document.querySelector('.sidebar').classList.remove('open');"></div>
<div class="shell">
  <aside class="sidebar">
    <div class="sb-brand">SNS Auto</div>
    <div class="sb-plan">비즈니스 플랜</div>
    <nav class="sb-nav">
      <?php foreach ($items as $it): ?>
        <a href="<?= $it[3] ?>"
           class="<?= $active === $it[0] ? 'active' : '' ?> <?= $it[4] ? 'soon' : '' ?>"
           <?= $it[4] ? 'onclick="alert(\'준비 중인 기능이에요 🙏\');return false;"' : '' ?>>
          <i class="ti <?= $it[2] ?>"></i><span><?= $it[1] ?></span><?= $it[4] ? ' <small style="margin-left:auto;font-size:10px">준비중</small>' : '' ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sb-user">
      <div class="sb-avatar"><?= htmlspecialchars($initial) ?></div>
      <div><b><?= htmlspecialchars($name) ?></b><small><?= $profile ? htmlspecialchars($profile['biz_type']) : '회원' ?></small></div>
    </div>
    <a href="logout.php" class="sb-nav" style="margin-top:10px;color:var(--out);font-size:13px;padding:8px 14px;"><i class="ti ti-logout"></i> 로그아웃</a>
  </aside>
  <main class="main">
    <?php
}

function render_shell_close(): void
{
    ?>
  </main>
</div>
    <?php
}
