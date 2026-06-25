<?php
/**
 * band_connect.php — "밴드 연동하기" 버튼이 누르는 곳.
 * 밴드 로그인(승인) 화면으로 보낸다 → band_callback.php 로 돌아옴.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/config.php';
require_login();

if (BAND_CLIENT_ID === '' || BAND_CLIENT_SECRET === '') {
    exit('config.php의 BAND_CLIENT_ID / BAND_CLIENT_SECRET 를 먼저 채워주세요. (developers.band.us에서 앱 등록 후 발급)');
}

$state = bin2hex(random_bytes(8));
$_SESSION['band_oauth_state'] = $state;

$redirect = preg_replace('#^http://#i', 'https://', rtrim(BASE_URL, '/')) . '/band_callback.php';

$params = http_build_query([
    'response_type' => 'code',
    'client_id'     => BAND_CLIENT_ID,
    'redirect_uri'  => $redirect,
    'state'         => $state,
]);
header('Location: https://auth.band.us/oauth2/authorize?' . $params);
exit;
