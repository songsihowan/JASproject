<?php
/**
 * fb_connect.php — "페이스북 연동하기" 버튼이 누르는 곳.
 * 하는 일: 페이스북 권한 승인 화면으로 보낸다 → fb_callback.php 로 돌아옴.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_meta.php'; // META_GRAPH_VER
require_login();

if (META_APP_SECRET === '') {
    exit('config.php의 META_APP_SECRET(페이스북 앱 시크릿)를 먼저 채워주세요. (메타 앱 → 앱 설정 → 기본 설정 → 앱 시크릿 코드)');
}

$state = bin2hex(random_bytes(8));
$_SESSION['fb_oauth_state'] = $state;

$redirect = preg_replace('#^http://#i', 'https://', rtrim(BASE_URL, '/')) . '/fb_callback.php';

$params = http_build_query([
    'client_id'     => META_APP_ID,
    'redirect_uri'  => $redirect,
    'response_type' => 'code',
    // business_management: 비즈니스(Meta Business Suite)에 묶인 페이지도 목록에 나오게 함.
    // instagram_basic: 해시태그 검색(트렌드 수집)에 필요.
    'scope'         => 'pages_show_list,pages_manage_posts,pages_read_engagement,business_management,instagram_basic',
    // 이전에 승인했어도 새 권한을 다시 묻게 한다(빠진 권한 재요청).
    'auth_type'     => 'rerequest',
    'state'         => $state,
]);
header('Location: https://www.facebook.com/' . META_GRAPH_VER . '/dialog/oauth?' . $params);
exit;
