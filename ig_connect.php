<?php
/**
 * ig_connect.php — "인스타 연동하기" 버튼이 누르는 곳.
 * 하는 일: 인스타 로그인(승인) 화면으로 사용자를 보낸다.
 * 끝나면 인스타가 ig_callback.php 로 code를 들고 돌아온다.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/config.php';
require_login();

if (INSTAGRAM_APP_SECRET === '') {
    exit('config.php의 INSTAGRAM_APP_SECRET 를 먼저 채워주세요. (메타 앱 → Instagram → 앱 시크릿 코드)');
}

// CSRF 방지용 무작위 state (콜백에서 검증).
$state = bin2hex(random_bytes(8));
$_SESSION['ig_oauth_state'] = $state;

// 콜백 주소는 반드시 https (메타가 http 콜백을 거부).
$redirect = preg_replace('#^http://#i', 'https://', rtrim(BASE_URL, '/')) . '/ig_callback.php';

$params = http_build_query([
    'client_id'     => INSTAGRAM_APP_ID,
    'redirect_uri'  => $redirect,
    'response_type' => 'code',
    'scope'         => 'instagram_business_basic,instagram_business_content_publish',
    'state'         => $state,
]);
header('Location: https://www.instagram.com/oauth/authorize?' . $params);
exit;
