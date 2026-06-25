<?php
/**
 * naver_callback.php — 네이버 로그인 "돌아오는" 단계 (핵심)
 *
 * 하는 일(순서대로):
 *   1) 네이버가 보낸 state가 우리가 보낸 것과 같은지 검사 (보안)
 *   2) 받은 code를 "토큰(access_token)"으로 교환
 *   3) 토큰으로 네이버에 "이 사람 정보 줘"라고 요청
 *   4) 우리 DB에 회원을 만들거나(처음) 갱신하고(재방문)
 *   5) 로그인 상태로 만든 뒤 대시보드로 보냄
 *
 * 왜 단계가 이렇게 많나: 비밀번호 없이 안전하게 "본인 확인 → 정보 수령"을
 *                     하기 위한 표준 절차(OAuth 2.0)이기 때문입니다.
 */
require_once __DIR__ . '/db.php';

// ── 0) 에러를 깔끔히 보여주는 도우미 ──
// 왜: 문제가 생겼을 때 백지 화면 대신 원인을 알려주면 고치기 쉽기 때문.
function fail(string $msg): void
{
    http_response_code(400);
    echo '<meta charset="utf-8"><div style="font-family:sans-serif;padding:40px;">';
    echo '<h3>로그인 처리 중 문제가 발생했습니다</h3>';
    echo '<p style="color:#666">' . htmlspecialchars($msg) . '</p>';
    echo '<a href="index.php">← 다시 로그인</a></div>';
    exit;
}

// ── 1) state 검사 (보안) ──
$code  = $_GET['code']  ?? '';
$state = $_GET['state'] ?? '';
if ($code === '' || $state === '') {
    fail('네이버로부터 올바른 응답을 받지 못했습니다. (code/state 없음)');
}
// 우리가 보낸 state와 다르면 위조된 요청일 수 있으므로 중단.
if (empty($_SESSION['naver_oauth_state']) || !hash_equals($_SESSION['naver_oauth_state'], $state)) {
    fail('보안 검증(state)에 실패했습니다. 다시 시도해주세요.');
}
unset($_SESSION['naver_oauth_state']); // 한 번 쓴 state는 버림 (재사용 방지)

// ── 작은 도우미: 네이버 서버에 요청 보내기 (cURL) ──
// 왜 cURL인가: PHP에서 외부 서버(API)에 안전하게 요청하는 표준 방법이라서.
function httpGet(string $url, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,  // 결과를 화면에 출력하지 말고 변수로 받기
        CURLOPT_TIMEOUT        => 10,    // 10초 안에 응답 없으면 포기 (무한 대기 방지)
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    $body = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        fail('네이버 서버 통신 실패: ' . $err);
    }
    $json = json_decode($body, true);
    if (!is_array($json)) {
        fail('네이버 응답을 해석할 수 없습니다.');
    }
    return $json;
}

// ── 2) code → access_token 교환 ──
$tokenUrl = 'https://nid.naver.com/oauth2.0/token?' . http_build_query([
    'grant_type'    => 'authorization_code',
    'client_id'     => NAVER_CLIENT_ID,
    'client_secret' => NAVER_CLIENT_SECRET,
    'code'          => $code,
    'state'         => $state,
]);
$token = httpGet($tokenUrl);
if (empty($token['access_token'])) {
    fail('토큰 발급에 실패했습니다. 네이버 키 설정을 확인하세요.');
}
$accessToken = $token['access_token'];

// ── 3) 토큰으로 사용자 정보 요청 ──
$profile = httpGet('https://openapi.naver.com/v1/nid/me', [
    'Authorization: Bearer ' . $accessToken,
]);
if (($profile['resultcode'] ?? '') !== '00' || empty($profile['response'])) {
    fail('사용자 정보를 가져오지 못했습니다.');
}
$me = $profile['response'];

// 네이버가 주는 값들 (동의 항목에 따라 일부는 없을 수 있음)
$providerUserId = $me['id'];                       // 항상 제공되는 고유 ID
$email          = $me['email']         ?? null;
$name           = $me['name']          ?? ($me['nickname'] ?? null);
$profileImage   = $me['profile_image'] ?? null;

// ── 4) DB에 회원 만들기 또는 갱신하기 ──
// 왜 "INSERT ... ON CONFLICT DO UPDATE"인가:
//   처음이면 새로 만들고, 이미 있으면 정보만 갱신 → 코드 한 번으로 둘 다 처리.
$pdo = db();
$stmt = $pdo->prepare(
    'INSERT INTO sns_users (provider, provider_user_id, email, name, profile_image, last_login_at)
     VALUES (:provider, :pid, :email, :name, :img, NOW())
     ON CONFLICT (provider, provider_user_id) DO UPDATE SET
        email = EXCLUDED.email,
        name = EXCLUDED.name,
        profile_image = EXCLUDED.profile_image,
        last_login_at = NOW()'
);
$stmt->execute([
    ':provider' => 'naver',
    ':pid'      => $providerUserId,
    ':email'    => $email,
    ':name'     => $name,
    ':img'      => $profileImage,
]);

// 방금 처리한 회원의 내부 id를 조회 (세션에 저장하기 위해)
$find = $pdo->prepare('SELECT id, name, profile_image FROM sns_users WHERE provider = ? AND provider_user_id = ?');
$find->execute(['naver', $providerUserId]);
$user = $find->fetch();

// ── 5) 로그인 상태로 만들기 ──
// 왜 session_regenerate_id인가: 로그인 직후 세션 ID를 새로 발급해
//                            세션 고정 공격(session fixation)을 막기 위해.
session_regenerate_id(true);
$_SESSION['user_id'] = $user['id'];
$_SESSION['name']    = $user['name'];
$_SESSION['image']   = $user['profile_image'];

// 대시보드로 이동 → 로그인 완료
header('Location: dashboard.php');
exit;
