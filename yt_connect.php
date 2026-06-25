<?php
/**
 * yt_connect.php — 유튜브 연동 시작 (구글 OAuth).
 *
 * 하는 일: 로그인한 사용자를 구글 로그인·동의 화면으로 보낸다.
 *   승인하면 yt_callback.php 로 code를 들고 돌아온다.
 *
 * 준비물(config.php): YOUTUBE_CLIENT_ID, YOUTUBE_CLIENT_SECRET, BASE_URL
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/config.php';
require_login();

if (!defined('YOUTUBE_CLIENT_ID') || YOUTUBE_CLIENT_ID === '') {
    exit('⚠ config.php에 YOUTUBE_CLIENT_ID가 아직 설정되지 않았어요.');
}

$redirect = rtrim(BASE_URL, '/') . '/yt_callback.php';

$state = bin2hex(random_bytes(16));
$_SESSION['yt_oauth_state'] = $state;

$authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
    'client_id'     => YOUTUBE_CLIENT_ID,
    'redirect_uri'  => $redirect,
    'response_type' => 'code',
    // 영상 업로드 + (표시용)채널 정보 읽기 권한
    'scope'         => 'https://www.googleapis.com/auth/youtube.upload https://www.googleapis.com/auth/youtube.readonly',
    'access_type'   => 'offline',  // 장기 사용을 위한 refresh_token 받기
    'prompt'        => 'consent',   // 매번 동의 화면 → refresh_token 확실히 발급
    'state'         => $state,
]);

header('Location: ' . $authUrl);
exit;
