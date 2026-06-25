<?php
/**
 * yt_callback.php — 유튜브 로그인 후 돌아오는 곳. 토큰 받아 저장.
 *
 * 구글은 access_token(1시간)과 refresh_token(장기)을 준다.
 * → refresh_token을 저장하고, 발행할 때마다 새 access_token으로 교환해 쓴다.
 *   (그래서 sns_channels의 access_token 칸에는 refresh_token을 넣는다.)
 *
 * 준비물(config.php): YOUTUBE_CLIENT_ID, YOUTUBE_CLIENT_SECRET, BASE_URL
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_channels.php';
require_login();

function yt_fail(string $msg): void
{
    echo '<meta charset="utf-8"><div style="font-family:sans-serif;max-width:520px;margin:0 auto;padding:44px 22px;">';
    echo '<h3>유튜브 연동 실패</h3>';
    echo '<p style="color:#666;line-height:1.7;">' . htmlspecialchars($msg) . '</p>';
    echo '<a href="connect.php">← 돌아가기</a></div>';
    exit;
}

if (!empty($_GET['error'])) {
    yt_fail('연동이 취소됐어요: ' . ($_GET['error_description'] ?? $_GET['error']));
}

// 보안 검증(state).
$state = $_GET['state'] ?? '';
if ($state === '' || empty($_SESSION['yt_oauth_state']) || !hash_equals($_SESSION['yt_oauth_state'], $state)) {
    yt_fail('보안 검증(state)에 실패했어요. 다시 시도해 주세요.');
}
unset($_SESSION['yt_oauth_state']);

$code = $_GET['code'] ?? '';
if ($code === '') { yt_fail('인증 코드를 받지 못했어요.'); }

$redirect = rtrim(BASE_URL, '/') . '/yt_callback.php';

// ── 1) code → 토큰(access + refresh) ──
$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_TIMEOUT        => 20,
    CURLOPT_POSTFIELDS     => http_build_query([
        'client_id'     => YOUTUBE_CLIENT_ID,
        'client_secret' => YOUTUBE_CLIENT_SECRET,
        'grant_type'    => 'authorization_code',
        'redirect_uri'  => $redirect,
        'code'          => $code,
    ]),
]);
$raw = curl_exec($ch);
curl_close($ch);
$d = json_decode((string) $raw, true);
if (empty($d['access_token'])) {
    yt_fail('토큰 교환 실패: ' . mb_substr((string) $raw, 0, 300));
}
$accessToken  = $d['access_token'];
$refreshToken = $d['refresh_token'] ?? '';
if ($refreshToken === '') {
    yt_fail('갱신 토큰(refresh_token)을 못 받았어요. 구글 계정 보안 설정에서 이 앱 접근을 한번 해제한 뒤 다시 연동해 주세요.');
}

// ── 2) 채널 정보(이름) 가져오기 — 표시용 ──
$channelId = ''; $channelTitle = '유튜브 채널';
$ch = curl_init('https://www.googleapis.com/youtube/v3/channels?' . http_build_query(['part' => 'snippet', 'mine' => 'true']));
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $accessToken],
]);
$raw2 = curl_exec($ch);
curl_close($ch);
$d2 = json_decode((string) $raw2, true);
if (!empty($d2['items'][0])) {
    $channelId    = $d2['items'][0]['id'] ?? '';
    $channelTitle = $d2['items'][0]['snippet']['title'] ?? '유튜브 채널';
}

// ── 3) refresh_token 저장 (account_id=채널ID, token=refresh_token) ──
// 발행 때 lib_youtube가 이 refresh_token으로 새 access_token을 받아 업로드한다.
save_channel((int) $_SESSION['user_id'], 'youtube', $channelId, $channelTitle, $refreshToken, null);

header('Location: connect.php?ok=youtube');
exit;
