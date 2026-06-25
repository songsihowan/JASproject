<?php
/**
 * lib_youtube.php — 유튜브에 영상(쇼츠 포함)을 업로드한다.
 *
 * 토큰: 저장된 refresh_token으로 매번 새 access_token을 받아 쓴다(구글 토큰은 1시간 만료).
 * 업로드: "이어올리기(resumable)" 2단계 — ① 메타데이터로 세션 시작 → ② 영상 바이트 PUT.
 *         세로(9:16)·3분 이하 영상이면 유튜브가 자동으로 쇼츠로 분류한다.
 *
 * ⚠️ 앱이 구글 "검수 전(테스트)"이면, 업로드한 영상은 공개로 설정해도 비공개로 잠길 수 있어요.
 *    (검수 통과 후 공개됨 — 메타 앱 검수와 같은 개념)
 */
require_once __DIR__ . '/config.php';

/** refresh_token → 새 access_token */
function yt_access_token(string $refreshToken): string
{
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_POSTFIELDS     => http_build_query([
            'client_id'     => YOUTUBE_CLIENT_ID,
            'client_secret' => YOUTUBE_CLIENT_SECRET,
            'grant_type'    => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]),
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    $d = json_decode((string) $raw, true);
    return $d['access_token'] ?? '';
}

/**
 * 유튜브에 영상 업로드.
 * $creds     = ['token'=>refresh_token, 'account_id'=>채널ID]  (get_channel(uid,'youtube'))
 * $videoPath = 'uploads/vid_xxx.mp4' (콤마로 여러 개면 첫 영상 사용)
 * 반환: ['ok'=>bool,'id'=>영상ID,'error'=>사유,'permalink'=>주소]
 */
function youtube_publish(string $content, string $videoPath, ?array $creds = null): array
{
    if (empty($creds['token'])) {
        return ['ok' => false, 'id' => '', 'error' => '유튜브가 아직 연동되지 않았어요. (설정 → 채널 연동)'];
    }

    // 영상 파일 확인(유튜브는 영상만).
    $first = trim(explode(',', $videoPath)[0] ?? '');
    if ($first === '' || !preg_match('/\.(mp4|mov|webm|m4v)$/i', $first)) {
        return ['ok' => false, 'id' => '', 'error' => '유튜브는 영상이 필요해요. "영상" 모드에서 영상을 올려주세요.'];
    }
    $local = __DIR__ . '/' . ltrim($first, '/');
    if (!is_file($local)) {
        return ['ok' => false, 'id' => '', 'error' => '영상 파일을 찾을 수 없어요: ' . $first];
    }

    // 1) access_token 받기.
    $token = yt_access_token($creds['token']);
    if ($token === '') {
        return ['ok' => false, 'id' => '', 'error' => '유튜브 토큰 갱신 실패. 설정에서 다시 연동해 주세요.'];
    }

    // 2) 제목/설명 만들기. 제목=글 첫 줄(최대 90자), 설명=전체 + #Shorts.
    $title = trim(preg_split('/\r\n|\r|\n/', $content)[0] ?? '');
    if ($title === '') { $title = '새 게시물'; }
    $title = mb_substr($title, 0, 90);
    $desc  = $content . "\n\n#Shorts";

    $meta = json_encode([
        'snippet' => [
            'title'       => $title,
            'description' => $desc,
            'categoryId'  => '22', // People & Blogs (무난한 기본 분류)
        ],
        'status' => [
            'privacyStatus'           => 'public', // 검수 전엔 비공개로 잠길 수 있음
            'selfDeclaredMadeForKids' => false,
        ],
    ], JSON_UNESCAPED_UNICODE);

    // 3) resumable 업로드 시작 → 업로드 세션 URL 받기.
    $size = filesize($local);
    $ch = curl_init('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HEADER         => true, // 응답 헤더에서 Location 추출
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json; charset=UTF-8',
            'X-Upload-Content-Type: video/*',
            'X-Upload-Content-Length: ' . $size,
        ],
        CURLOPT_POSTFIELDS     => $meta,
    ]);
    $resp  = curl_exec($ch);
    $hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 300) {
        $body = substr((string) $resp, $hsize);
        $jb   = json_decode($body, true);
        $em   = $jb['error']['message'] ?? mb_substr($body, 0, 300);
        return ['ok' => false, 'id' => '', 'error' => '업로드 시작 실패(코드 ' . $code . '): ' . $em];
    }
    $headers = substr((string) $resp, 0, $hsize);
    if (!preg_match('/^location:\s*(\S+)/im', $headers, $m)) {
        return ['ok' => false, 'id' => '', 'error' => '업로드 세션 주소(Location)를 못 받았어요.'];
    }
    $uploadUrl = trim($m[1]);

    // 4) 영상 바이트 업로드(PUT, 스트리밍).
    $fp = fopen($local, 'rb');
    if (!$fp) { return ['ok' => false, 'id' => '', 'error' => '영상 파일을 열지 못했어요.']; }
    $ch = curl_init($uploadUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_UPLOAD         => true, // PUT 방식 스트리밍 업로드
        CURLOPT_INFILE         => $fp,
        CURLOPT_INFILESIZE     => $size,
        CURLOPT_TIMEOUT        => 600,  // 대용량 영상 대비
        CURLOPT_HTTPHEADER     => ['Content-Type: video/*'],
    ]);
    $raw2  = curl_exec($ch);
    $code2 = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fp);

    $d2 = json_decode((string) $raw2, true);
    if ($code2 < 200 || $code2 >= 300 || empty($d2['id'])) {
        $em = $d2['error']['message'] ?? mb_substr((string) $raw2, 0, 300);
        return ['ok' => false, 'id' => '', 'error' => '영상 업로드 실패: ' . $em];
    }

    $vid = $d2['id'];
    // 세로 짧은 영상은 쇼츠로 분류됨 → /shorts/ 주소가 보통 동작.
    return ['ok' => true, 'id' => $vid, 'error' => '', 'permalink' => 'https://www.youtube.com/shorts/' . $vid];
}
