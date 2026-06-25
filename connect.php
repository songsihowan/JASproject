<?php
/**
 * connect.php — 채널 연동 화면.
 * "연동하기" 버튼 → 로그인 승인 → "연결됨". 연결 끊기도 가능.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/lib_channels.php';
require_once __DIR__ . '/nav.php';
require_login();
$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }
$uid = (int) $_SESSION['user_id'];

// 연결 끊기.
if (!empty($_GET['disconnect']) && in_array($_GET['disconnect'], ['instagram', 'facebook', 'band', 'threads', 'youtube'], true)) {
    delete_channel($uid, $_GET['disconnect']);
    header('Location: connect.php?ok=disc'); exit;
}

$ig = get_channel($uid, 'instagram');
$fb = get_channel($uid, 'facebook');
$bd = get_channel($uid, 'band');
$th = get_channel($uid, 'threads');
$yt = get_channel($uid, 'youtube');

$okMsg = ''; $errMsg = '';
if (isset($_GET['ok'])) {
    $okMsg = $_GET['ok'] === 'instagram' ? '인스타그램이 연결됐어요! 🎉'
           : ($_GET['ok'] === 'facebook' ? '페이스북 페이지가 연결됐어요! 🎉'
           : ($_GET['ok'] === 'threads' ? '스레드가 연결됐어요! 🎉'
           : ($_GET['ok'] === 'youtube' ? '유튜브가 연결됐어요! 🎉'
           : ($_GET['ok'] === 'disc' ? '연결을 끊었어요.' : '완료됐어요.'))));
}
if (isset($_GET['err'])) { $errMsg = $_GET['err']; }

// 한 채널 카드 렌더.
function chan_card(string $name, string $icon, ?array $c, string $connectUrl, string $platform): string
{
    $on = $c !== null;
    $dot = $on ? '#1d9e75' : '#cbd2dd';
    $sub = $on ? ('연결됨' . (!empty($c['name']) ? ' · ' . htmlspecialchars($c['name']) : '')) : '연동 전';
    $h  = '<div style="display:flex;align-items:center;gap:12px;padding:16px;border:1px solid var(--high);border-radius:14px;margin-bottom:12px;background:#fff;">';
    $h .= '<span style="font-size:22px;">' . $icon . '</span>';
    $h .= '<span style="width:9px;height:9px;border-radius:50%;background:' . $dot . ';flex-shrink:0;"></span>';
    $h .= '<div style="flex:1;min-width:0;"><div style="font-weight:700;">' . htmlspecialchars($name) . '</div>';
    $h .= '<div style="font-size:12px;color:var(--out);">' . $sub . '</div></div>';
    if ($on) {
        $h .= '<span style="font-size:12px;font-weight:700;color:#1d9e75;background:#e8f5ee;border:1px solid #bfe6cf;padding:6px 12px;border-radius:9999px;">✓ 연결됨</span>';
        if ($connectUrl !== '#') {
            $h .= '<a href="' . $connectUrl . '" style="font-size:12px;color:var(--pri);margin-left:8px;">다시 연동</a>';
            $h .= '<a href="connect.php?disconnect=' . $platform . '" onclick="return confirm(\'연결을 끊을까요?\')" style="font-size:12px;color:var(--out);margin-left:6px;">끊기</a>';
        }
    } else {
        $h .= '<a href="' . $connectUrl . '" class="btn btn-primary" style="width:auto;padding:8px 16px;font-size:13px;">연동하기</a>';
    }
    $h .= '</div>';
    return $h;
}
?>
<!DOCTYPE html>
<html lang="ko"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>채널 연동 — SNS Auto</title>
<link rel="stylesheet" href="app.css">
</head><body>
<?php render_shell_open('settings', $p); ?>
<div class="wrap" style="max-width:600px">
  <div class="card">
    <h1 class="title">채널 연동</h1>
    <p class="subtle">버튼을 누르면 로그인 창이 떠요. 승인하면 "연결됨"으로 바뀌고, 그 채널에 실제로 발행돼요.</p>

    <?php if ($okMsg): ?><div class="msg ok" style="display:block;margin:14px 0;">✓ <?= htmlspecialchars($okMsg) ?></div><?php endif; ?>
    <?php if ($errMsg): ?><div class="msg e" style="display:block;margin:14px 0;color:#c0392b;">⚠ <?= htmlspecialchars($errMsg) ?></div><?php endif; ?>

    <div style="margin-top:16px;">
      <?php
        $IG_SVG = '<svg viewBox="0 0 24 24" width="26" height="26"><defs><linearGradient id="igg2" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stop-color="#feda75"/><stop offset=".35" stop-color="#fa7e1e"/><stop offset=".62" stop-color="#d62976"/><stop offset="1" stop-color="#962fbf"/></linearGradient></defs><rect x="2" y="2" width="20" height="20" rx="6" fill="url(#igg2)"/><circle cx="12" cy="12" r="4.6" fill="none" stroke="#fff" stroke-width="2"/><circle cx="17.4" cy="6.6" r="1.3" fill="#fff"/></svg>';
        $FB_SVG = '<svg viewBox="0 0 24 24" width="26" height="26"><rect width="24" height="24" rx="6" fill="#1877F2"/><path d="M15.3 8.5h-1.7c-.5 0-.8.4-.8 1V11h2.4l-.35 2.3h-2.05V20h-2.4v-6.7H8.4V11h1.95V9.2c0-1.9 1.15-3.2 3-3.2h1.95v2.5z" fill="#fff"/></svg>';
        $BAND_SVG = '<svg viewBox="0 0 24 24" width="26" height="26"><rect width="24" height="24" rx="6" fill="#03C75A"/><text x="12" y="17" text-anchor="middle" font-size="13" font-weight="800" fill="#fff" font-family="sans-serif">N</text></svg>';
        $TH_SVG = '<svg viewBox="0 0 24 24" width="26" height="26"><rect width="24" height="24" rx="6" fill="#000"/><text x="12" y="17" text-anchor="middle" font-size="15" font-weight="900" fill="#fff" font-family="sans-serif">@</text></svg>';
        $YT_SVG = '<svg viewBox="0 0 24 24" width="26" height="26"><rect width="24" height="24" rx="6" fill="#FF0000"/><path d="M9.8 8.2l6.4 3.8-6.4 3.8z" fill="#fff"/></svg>';
        echo chan_card('인스타그램', $IG_SVG, $ig, 'ig_connect.php', 'instagram');
        echo chan_card('페이스북 페이지', $FB_SVG, $fb, 'fb_connect.php', 'facebook');
        echo chan_card('스레드', $TH_SVG, $th, 'threads_connect.php', 'threads');
        echo chan_card('유튜브 (영상·쇼츠)', $YT_SVG, $yt, 'yt_connect.php', 'youtube');
        echo chan_card('네이버 밴드', $BAND_SVG, $bd, 'band_connect.php', 'band');
      ?>
    </div>

    <div class="warnbox" style="margin-top:8px;">
      <i class="ti ti-info-circle"></i> 개발 단계에선 <b>본인 계정과 테스터로 등록한 계정</b>만 연결돼요.
      외부 사용자까지 열려면 메타 "앱 검수"를 통과해야 해요.
    </div>
  </div>
</div>
<?php render_shell_close(); ?>
</body></html>
