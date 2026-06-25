<?php
/**
 * threads_callback.php — 스레드 로그인 후 돌아오는 곳.
 *
 * 하는 일: 받은 code를 토큰으로 교환(단기 → 60일 장기) 하고,
 *         sns_channels 테이블에 저장(save_channel) 한 뒤 작성 화면으로 돌아간다.
 *
 * 준비물(config.php): THREADS_APP_ID, THREADS_APP_SECRET, BASE_URL
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_channels.php';
require_login();

function tc_fail(string $msg): void
{
    echo '<meta charset="utf-8"><div style="font-family:sans-serif;max-width:520px;margin:0 auto;padding:44px 22px;">';
    echo '<h3>스레드 연동 실패</h3>';
    echo '<p style="color:#666;line-height:1.7;">' . htmlspecialchars($msg) . '</p>';
    echo '<a href="compose.php">← 돌아가기</a></div>';
    exit;
}

// 사용자가 거부했거나 메타가 오류를 돌려준 경우.
if (!empty($_GET['error'])) {
    tc_fail('연동이 취소됐어요: ' . ($_GET['error_description'] ?? $_GET['error']));
}

// 보안 검증(state) — 보낸 값과 돌아온 값이 같아야 함(CSRF 방지).
$state = $_GET['state'] ?? '';
if ($state === '' || empty($_SESSION['threads_oauth_state']) || !hash_equals($_SESSION['threads_oauth_state'], $state)) {
    tc_fail('보안 검증(state)에 실패했어요. 작성 화면에서 다시 시도해 주세요.');
}
unset($_SESSION['threads_oauth_state']);

$code = $_GET['code'] ?? '';
if ($code === '') { tc_fail('인증 코드를 받지 못했어요. 다시 시도해 주세요.'); }

$redirect = rtrim(BASE_URL, '/') . '/threads_callback.php';

// ── 1) code → 단기 토큰(1시간) + 스레드 사용자 ID ──
$ch = curl_init('https://graph.threads.net/oauth/access_token');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_TIMEOUT        => 20,
    CURLOPT_POSTFIELDS     => http_build_query([
        'client_id'     => THREADS_APP_ID,
        'client_secret' => THREADS_APP_SECRET,
        'grant_type'    => 'authorization_code',
        'redirect_uri'  => $redirect,
        'code'          => $code,
    ]),
]);
$raw = curl_exec($ch);
curl_close($ch);
$d = json_decode((string) $raw, true);
if (empty($d['access_token']) || empty($d['user_id'])) {
    tc_fail('토큰 교환 실패: ' . mb_substr((string) $raw, 0, 300));
}
$shortToken    = $d['access_token'];
$threadsUserId = (string) $d['user_id'];

// ── 2) 단기 → 장기 토큰(약 60일) ──
$ch = curl_init('https://graph.threads.net/access_token?' . http_build_query([
    'grant_type'    => 'th_exchange_token',
    'client_secret' => THREADS_APP_SECRET,
    'access_token'  => $shortToken,
]));
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
$raw2 = curl_exec($ch);
curl_close($ch);
$d2 = json_decode((string) $raw2, true);
$longToken = $d2['access_token'] ?? $shortToken;             // 교환 실패해도 단기 토큰으로라도 저장
$expiresIn = (int) ($d2['expires_in'] ?? 5184000);           // 기본 60일
$expiresAt = date('Y-m-d H:i:s', time() + $expiresIn);

// ── 3) 채널 저장(인스타·페북과 같은 자리) ──
save_channel((int) $_SESSION['user_id'], 'threads', $threadsUserId, '스레드 계정', $longToken, $expiresAt);

// ── 4) 완료 → 채널 연동 화면으로(연결됨 표시) ──
header('Location: connect.php?ok=threads');
exit;
