<?php
/**
 * ig_callback.php — 인스타 로그인 후 돌아오는 곳.
 * 하는 일: code → 토큰 교환 → 오래가는 토큰으로 교환 → 계정 정보 저장.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_meta.php';      // meta_http 사용
require_once __DIR__ . '/lib_channels.php';
require_login();

function ig_fail(string $msg): void
{
    header('Location: connect.php?err=' . urlencode($msg));
    exit;
}

// 사용자가 거부했거나 오류.
if (isset($_GET['error'])) {
    ig_fail('인스타 연동을 취소했어요. (' . ($_GET['error_description'] ?? $_GET['error']) . ')');
}
// CSRF state 검증.
if (empty($_GET['state']) || ($_GET['state'] !== ($_SESSION['ig_oauth_state'] ?? ''))) {
    ig_fail('보안 확인(state)에 실패했어요. 다시 시도해주세요.');
}
unset($_SESSION['ig_oauth_state']);

$code = $_GET['code'] ?? '';
if ($code === '') { ig_fail('인증 코드를 받지 못했어요.'); }

$redirect = preg_replace('#^http://#i', 'https://', rtrim(BASE_URL, '/')) . '/ig_callback.php';

// 1) code → 단기 토큰.
[$ok, $d, $raw] = meta_http('POST', 'https://api.instagram.com/oauth/access_token', [
    'client_id'     => INSTAGRAM_APP_ID,
    'client_secret' => INSTAGRAM_APP_SECRET,
    'grant_type'    => 'authorization_code',
    'redirect_uri'  => $redirect,
    'code'          => $code,
]);
// 응답이 {access_token,user_id} 또는 {data:[{...}]} 형태일 수 있음.
$shortTok = $d['access_token'] ?? ($d['data'][0]['access_token'] ?? '');
$igUserId = (string) ($d['user_id'] ?? ($d['data'][0]['user_id'] ?? ''));
if ($shortTok === '') { ig_fail('토큰 교환 실패: ' . meta_err($d, $raw)); }

// 2) 단기 → 장기(60일) 토큰.
[$ok2, $d2, $raw2] = meta_http('GET', 'https://graph.instagram.com/access_token', [
    'grant_type'    => 'ig_exchange_token',
    'client_secret' => INSTAGRAM_APP_SECRET,
    'access_token'  => $shortTok,
]);
$longTok = $d2['access_token'] ?? '';
$expires = isset($d2['expires_in']) ? date('Y-m-d H:i:s', time() + (int) $d2['expires_in']) : null;
if ($longTok === '') { ig_fail('장기 토큰 교환 실패: ' . meta_err($d2, $raw2)); }

// 3) 계정 정보(아이디·사용자명).
[$ok3, $d3] = meta_http('GET', 'https://graph.instagram.com/me', [
    'fields' => 'user_id,username', 'access_token' => $longTok,
]);
$accountId = (string) ($d3['user_id'] ?? $igUserId);
$username  = $d3['username'] ?? '';
if ($accountId === '') { ig_fail('계정 정보를 가져오지 못했어요.'); }

// 4) 저장.
save_channel((int) $_SESSION['user_id'], 'instagram', $accountId, $username ? '@' . $username : '', $longTok, $expires);

header('Location: connect.php?ok=instagram');
exit;
