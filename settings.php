<?php
/**
 * settings.php — 개인설정 (프로필 변경, 사이드바 셸)
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/lib_meta.php';
require_once __DIR__ . '/nav.php';
require_login();

$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }

// 채널 연동 상태(연동하기로 연결한 DB 토큰 기준).
require_once __DIR__ . '/lib_channels.php';
$uid = (int) $_SESSION['user_id'];
$igc = get_channel($uid, 'instagram');
$fbc = get_channel($uid, 'facebook');
$thc = get_channel($uid, 'threads');
$ytc = get_channel($uid, 'youtube');
$bdc = get_channel($uid, 'band');
$chan = [
    'instagram' => ['name' => '인스타그램', 'on' => $igc !== null, 'who' => $igc['name'] ?? ''],
    'facebook'  => ['name' => '페이스북 페이지', 'on' => $fbc !== null, 'who' => $fbc['name'] ?? ''],
    'threads'   => ['name' => '스레드(Threads)', 'on' => $thc !== null, 'who' => $thc['name'] ?? ''],
    'youtube'   => ['name' => '유튜브', 'on' => $ytc !== null, 'who' => $ytc['name'] ?? ''],
    'band'      => ['name' => '네이버 밴드', 'on' => $bdc !== null, 'who' => $bdc['name'] ?? ''],
];

?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>설정 — SNS Auto</title>
<link rel="stylesheet" href="app.css">
</head>
<body>
<?php render_shell_open('settings', $p); ?>
<div class="wrap" style="max-width:640px">
  <div class="card">
    <h1 class="title">개인설정</h1>
    <p class="subtle">프로필을 바꾸면 AI 글쓰기에 바로 반영돼요.</p>
    <?php if (isset($_GET['saved'])): ?><div class="msg ok" style="display:block;margin-top:14px;">✓ 저장됐어요.</div><?php endif; ?>

    <!-- 주소로 자동 채우기 진입 -->
    <a href="autofill.php" class="btn btn-ghost" style="margin-top:14px;"><i class="ti ti-link"></i> 🔗 가게 주소로 자동 채우기</a>
    <p class="subtle" style="font-size:12px;margin:6px 0 4px;">홈페이지·인스타·블로그 주소를 넣으면 AI가 업종·톤·소개를 자동으로 채워줘요.</p>

    <form action="save_profile.php" method="post" id="form">
      <input type="hidden" name="from" value="settings">
      <input type="hidden" name="biz_type" id="biz_type" value="<?= htmlspecialchars($p['biz_type']) ?>">
      <input type="hidden" name="default_tone" id="default_tone" value="<?= htmlspecialchars($p['default_tone']) ?>">

      <span class="field">업종/유형</span>
      <div class="chips" id="bizChips"></div>
      <span class="field">가게 이름 / 닉네임</span>
      <input type="text" name="store_name" value="<?= htmlspecialchars($p['store_name']) ?>" required>
      <span class="field">기본 글 톤</span>
      <div class="chips" id="toneChips"></div>
      <span class="field">한 줄 소개</span>
      <input type="text" name="intro" value="<?= htmlspecialchars($p['intro'] ?? '') ?>" placeholder="예: 분위기 좋은 동네 디저트 카페">

      <button type="submit" class="btn btn-primary" style="margin-top:24px;">저장하기</button>
    </form>
  </div>

  <!-- 채널 연동 -->
  <div class="card" id="connect">
    <h1 class="title">채널 연동</h1>
    <p class="subtle">연결된 채널에만 실제로 발행돼요. 연동 전 채널은 콘텐츠 화면에서 흐리게 보여요.</p>
    <?php foreach ($chan as $key => $c): ?>
      <div style="display:flex;align-items:center;gap:10px;padding:12px 4px;border-bottom:1px solid var(--high);">
        <span style="width:9px;height:9px;border-radius:50%;background:<?= $c['on'] ? '#1d9e75' : '#cbd2dd' ?>;flex-shrink:0;"></span>
        <div style="flex:1;min-width:0;">
          <div style="font-weight:700;font-size:14px;"><?= htmlspecialchars($c['name']) ?></div>
          <div style="font-size:12px;color:var(--out);"><?= $c['on'] ? ('연결됨' . ($c['who'] ? ' · ' . htmlspecialchars($c['who']) : '')) : '연동 전' ?></div>
        </div>
        <?php if ($c['on']): ?>
          <span style="font-size:12px;font-weight:700;color:#1d9e75;background:#e8f5ee;border:1px solid #bfe6cf;padding:5px 11px;border-radius:9999px;">✓ 연결됨</span>
        <?php else: ?>
          <a href="connect.php" style="font-size:12px;font-weight:700;color:#0050cb;background:#eef3fb;border:1px solid #c9d8f0;padding:5px 11px;border-radius:9999px;text-decoration:none;">연동하기</a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <a href="connect.php" class="btn btn-ghost" style="margin-top:14px;"><i class="ti ti-plug"></i> 채널 연동 관리</a>
  </div>
</div>
<?php render_shell_close(); ?>

<script>
  var BIZ = <?= json_encode(array_keys($CATALOG), JSON_UNESCAPED_UNICODE) ?>;
  var TONES = <?= json_encode($TONES, JSON_UNESCAPED_UNICODE) ?>;
  function buildChips(boxId, items, hiddenId, kcls, cur){
    var box=document.getElementById(boxId);
    items.forEach(function(v){
      var b=document.createElement('div'); b.className='chip'+(v===cur?(kcls?' kon':' on'):''); b.textContent=v;
      b.onclick=function(){ document.getElementById(hiddenId).value=v; box.querySelectorAll('.chip').forEach(function(x){x.classList.remove('on','kon');}); b.classList.add(kcls?'kon':'on'); };
      box.appendChild(b);
    });
  }
  buildChips('bizChips', BIZ, 'biz_type', true, <?= json_encode($p['biz_type'], JSON_UNESCAPED_UNICODE) ?>);
  buildChips('toneChips', TONES, 'default_tone', false, <?= json_encode($p['default_tone'], JSON_UNESCAPED_UNICODE) ?>);
</script>
</body>
</html>
