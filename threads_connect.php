<?php
/**
 * threads_connect.php — 스레드 연동 시작.
 *
 * 하는 일: 로그인한 사용자를 스레드 로그인(OAuth) 화면으로 보낸다.
 *   사용자가 "허용"을 누르면 threads_callback.php 로 code를 들고 돌아온다.
 *
 * 준비물(config.php에 필요): THREADS_APP_ID, THREADS_APP_SECRET, BASE_URL
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/config.php';
require_login();

if (!defined('THREADS_APP_ID') || THREADS_APP_ID === '') {
    exit('⚠ config.php에 THREADS_APP_ID가 아직 설정되지 않았어요.');
}

// 로그인 끝나고 돌아올 주소 — 메타에 등록한 "리디렉션 콜백 URL"과 글자까지 같아야 함.
$redirect = rtrim(BASE_URL, '/') . '/threads_callback.php';

// CSRF 방지용 임의값(state) — 콜백에서 같은 값인지 확인한다.
$state = bin2hex(random_bytes(16));
$_SESSION['threads_oauth_state'] = $state;

// 스레드 인증 화면으로 보내기.
$authUrl = 'https://threads.net/oauth/authorize?' . http_build_query([
    'client_id'     => THREADS_APP_ID,
    'redirect_uri'  => $redirect,
    'scope'         => 'threads_basic,threads_content_publish', // 읽기 + 발행 권한
    'response_type' => 'code',
    'state'         => $state,
]);

// 진단 모드: threads_connect.php?debug=1 로 들어오면 "실제로 보내는 값"을 화면에 찍는다.
// (스레드로 넘어가기 전에 client_id가 제대로 실리는지 눈으로 확인용)
if (isset($_GET['debug'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo "THREADS_APP_ID = " . (defined('THREADS_APP_ID') ? THREADS_APP_ID : '(정의 안 됨!)') . "\n";
    echo "BASE_URL       = " . (defined('BASE_URL') ? BASE_URL : '(정의 안 됨!)') . "\n";
    echo "redirect_uri   = " . $redirect . "\n\n";
    echo "보내는 주소(authorize URL):\n" . $authUrl . "\n";
    exit;
}

header('Location: ' . $authUrl);
exit;
