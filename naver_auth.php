<?php
/**
 * naver_auth.php — 네이버 로그인 "시작" 단계
 *
 * 하는 일: 사용자를 네이버의 로그인/동의 화면으로 보냅니다.
 * 왜 필요한가: 비밀번호를 우리가 직접 받지 않고, 네이버가 본인 확인을
 *            대신 해준 뒤 "이 사람 맞다"는 신호(code)를 돌려주게 하기 위해서입니다.
 *            → 우리가 비밀번호를 저장하지 않으니 더 안전합니다.
 */
require_once __DIR__ . '/config.php';

// state 값: 임의의 무작위 문자열.
// 왜 필요한가: 돌아왔을 때 "내가 보낸 요청이 맞는지" 확인하는 보안 장치(CSRF 방지).
//            이게 없으면 공격자가 가짜 로그인 응답을 끼워넣을 수 있습니다.
$state = bin2hex(random_bytes(16));
$_SESSION['naver_oauth_state'] = $state;

// 네이버 인증 주소를 조립합니다.
$params = http_build_query([
    'response_type' => 'code',                 // "인증 코드를 달라"는 뜻
    'client_id'     => NAVER_CLIENT_ID,
    'redirect_uri'  => NAVER_CALLBACK_URL,      // 끝나고 돌아올 우리 주소
    'state'         => $state,
]);

$authorizeUrl = 'https://nid.naver.com/oauth2.0/authorize?' . $params;

// 사용자를 네이버로 보냄. 여기서부터는 네이버 화면입니다.
header('Location: ' . $authorizeUrl);
exit;
