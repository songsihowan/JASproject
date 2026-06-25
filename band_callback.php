<?php
/**
 * band_callback.php — 밴드 승인 후 돌아오는 곳.
 * code → 액세스 토큰(Basic 인증) → 내 밴드 목록 → 선택/저장.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_band.php';
require_once __DIR__ . '/lib_channels.php';
require_login();

function band_fail(string $msg): void
{
    header('Location: connect.php?err=' . urlencode($msg));
    exit;
}

if (isset($_GET['error'])) {
    band_fail('밴드 연동을 취소했어요. (' . ($_GET['error_description'] ?? $_GET['error']) . ')');
}
if (empty($_GET['state']) || ($_GET['state'] !== ($_SESSION['band_oauth_state'] ?? ''))) {
    band_fail('보안 확인(state)에 실패했어요. 다시 시도해주세요.');
}
unset($_SESSION['band_oauth_state']);

$code = $_GET['code'] ?? '';
if ($code === '') { band_fail('인증 코드를 받지 못했어요.'); }

$redirect = preg_replace('#^http://#i', 'https://', rtrim(BASE_URL, '/')) . '/band_callback.php';

// 1) code → 토큰 (밴드는 Authorization: Basic 헤더 필요).
$ch = curl_init('https://auth.band.us/oauth2/token?' . http_build_query([
    'grant_type'   => 'authorization_code',
    'code'         => $code,
    'redirect_uri' => $redirect,
]));
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Authorization: Basic ' . base64_encode(BAND_CLIENT_ID . ':' . BAND_CLIENT_SECRET)],
    CURLOPT_TIMEOUT        => 30,
]);
$raw = curl_exec($ch);
curl_close($ch);
$tok = json_decode((string) $raw, true);
$accessToken = $tok['access_token'] ?? '';
if ($accessToken === '') {
    band_fail('토큰 교환 실패: ' . mb_substr((string) $raw, 0, 200));
}

// 2) 내 밴드 목록.
$bands = band_list($accessToken);
if (!$bands) {
    band_fail('가입한 밴드를 찾지 못했어요. 밴드 앱 권한(글쓰기)을 허용했는지, 가입한 밴드가 있는지 확인해주세요.');
}

// 3) 1개면 바로 저장.
if (count($bands) === 1) {
    $b = $bands[0];
    save_channel((int) $_SESSION['user_id'], 'band', $b['band_key'], $b['name'], $accessToken, null);
    header('Location: connect.php?ok=band'); exit;
}

// 4) 여러 개면 선택(토큰+목록 세션 보관 → 폼엔 인덱스만).
$_SESSION['band_token'] = $accessToken;
$_SESSION['band_list']  = $bands;
?>
<!DOCTYPE html>
<html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>밴드 선택</title>
<style>
  body{font-family:'Apple SD Gothic Neo',sans-serif;max-width:520px;margin:40px auto;padding:0 16px;color:#1a1a1a;}
  h1{font-size:19px;} .pg{display:flex;align-items:center;gap:10px;border:1px solid #ddd;border-radius:10px;padding:14px;margin-bottom:10px;}
  button{padding:8px 14px;border:0;border-radius:8px;background:#03c75a;color:#fff;font-weight:700;cursor:pointer;}
</style></head><body>
<h1>🟢 어느 밴드에 발행할까요?</h1>
<p style="color:#666;font-size:14px;">연동할 밴드를 하나 선택하세요.</p>
<?php foreach ($bands as $i => $b): ?>
  <form method="post" action="band_save.php" class="pg">
    <div style="flex:1;font-weight:600;"><?= htmlspecialchars($b['name'] ?: '(이름 없음)') ?></div>
    <input type="hidden" name="idx" value="<?= (int) $i ?>">
    <button type="submit">이 밴드 연동</button>
  </form>
<?php endforeach; ?>
</body></html>
