<?php
/**
 * logout.php — 로그아웃
 *
 * 하는 일: 로그인 기억(세션)을 완전히 지우고 첫 화면으로 보냅니다.
 * 왜 필요한가: 공용 PC 등에서 다음 사람이 내 계정으로 들어오지 못하게
 *            "로그인 상태를 깨끗이 끝내는" 장치가 있어야 하기 때문입니다.
 */
require_once __DIR__ . '/config.php';

// 1) 세션에 저장된 값 모두 비우기
$_SESSION = [];

// 2) 세션 쿠키도 만료시키기.
// 왜: 서버 쪽 세션만 지우고 브라우저 쿠키를 남기면 찌꺼기가 남기 때문.
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}

// 3) 세션 자체를 파기
session_destroy();

// 4) 첫 화면으로
header('Location: index.php');
exit;
