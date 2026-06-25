<?php
/**
 * lib_meta.php — 인스타그램(메타)에 "실제로" 글을 올리는 도구 모음
 *
 * 핵심 흐름(인스타 콘텐츠 발행 API):
 *   ① 미디어 컨테이너 생성  : POST /{ig-id}/media        (image_url + caption)
 *   ② 발행                 : POST /{ig-id}/media_publish (①에서 받은 creation_id)
 *
 * 왜 두 단계인가: 인스타는 "올릴 거 먼저 준비(컨테이너) → 확정(발행)" 2단계로 동작해서.
 *
 * ⚠️ 인스타 규칙 2가지(자주 막히는 부분):
 *   - 글만 있는 게시물은 불가. 사진/영상이 "반드시" 있어야 함.
 *   - 사진은 JPEG만 받음(PNG/WEBP는 거부) → 아래에서 자동으로 JPG로 변환함.
 *   - 사진 주소는 "외부에서 접속 가능한 공개 URL"이어야 함(인스타가 직접 받아감).
 */

require_once __DIR__ . '/config.php';

/** 그래프 API 버전 */
const META_GRAPH_VER = 'v21.0';

/**
 * 인스타 인증정보를 가져온다.
 * 지금은 config.php 값을 쓰고, 나중에 사용자별 DB 저장으로 바꾸기 쉽게 함수로 감쌌다.
 */
function meta_ig_credentials(): array
{
    return [
        'token'   => defined('META_IG_TOKEN')   ? META_IG_TOKEN   : '',
        'ig_id'   => defined('META_IG_USER_ID')  ? META_IG_USER_ID : '',
    ];
}

/** 연동이 되어 있는지(토큰·계정ID가 채워졌는지) */
function meta_ig_connected(): bool
{
    $c = meta_ig_credentials();
    return $c['token'] !== '' && $c['ig_id'] !== '';
}

/**
 * 공용 curl 호출 — 결과를 [성공여부, 디코드된 응답, 원문, http코드]로 돌려준다.
 */
function meta_http(string $method, string $url, array $params): array
{
    $ch = curl_init();
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    } else {
        curl_setopt($ch, CURLOPT_URL, $url . '?' . http_build_query($params));
    }
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);   // 멈춘 호출이 게이트웨이 타임아웃 내기 전에 끊기게
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return [false, null, $cerr, 0];
    }
    $d = json_decode($raw, true);
    $ok = ($code >= 200 && $code < 300) && !isset($d['error']);
    return [$ok, $d, $raw, $code];
}

/** 메타 응답에서 사람이 읽을 오류 메시지만 뽑아낸다. */
function meta_err(?array $d, string $raw): string
{
    if (isset($d['error']['message'])) {
        return $d['error']['message'];
    }
    return mb_substr($raw, 0, 300);
}

/**
 * 주소가 실제로 "열리는 이미지"인지 서버에서 확인(메타가 못 가져오는 문제 진단).
 * 반환: ['ok'=>이미지로 확인됨, 'connected'=>서버가 그 주소에 닿기는 했는지, 'code'=>HTTP코드]
 *   - ok=true                 : 200/206 + image/video → 확실히 열림.
 *   - connected=false(code 0) : 서버가 그 주소에 "아예 못 닿음". 공용 서버가 자기 도메인으로의
 *                               self-접속(loopback/hairpin)을 막은 경우. 이때 파일의 외부 공개
 *                               여부는 서버 안에서는 알 수 없음.
 *   - connected=true, ok=false: 닿긴 했는데 403/404 등 → 진짜로 막혔거나 없는 것.
 */
function meta_url_image_probe(string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_RANGE          => '0-4095', // 앞부분만 살짝 받아 확인
        // 인증서 검증은 끔: 우리는 "이미지가 열리나"만 확인하면 되고,
        // 서버 CA 목록이 낡아 https를 http로 잘못 떨어뜨리는 것(→페북 거부)을 막기 위해.
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ct   = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    $connected = ($code > 0); // HTTP 응답코드를 받았다 = 그 주소에 닿긴 했다.
    $ok = ($code === 200 || $code === 206) && (stripos($ct, 'image/') !== false || stripos($ct, 'video/') !== false);
    return ['ok' => $ok, 'connected' => $connected, 'code' => $code];
}

/**
 * (호환용) 예전처럼 true/false만 필요한 자리에서 쓰는 헬퍼.
 */
function meta_url_image_ok(string $url): bool
{
    return meta_url_image_probe($url)['ok'];
}

/**
 * 서버 파일을 JPEG로 보장하고, 위치 정보를 돌려준다.
 *   - 외부 http(s) 주소: external 에 담아 반환(변환 안 함).
 *   - 서버 파일: JPG로 변환(인스타·페북은 JPEG만 안전) 후 상대경로/로컬경로 반환.
 * 반환: ['ok'=>bool, 'external'=>외부URL, 'rel'=>상대경로, 'full'=>로컬파일경로, 'error'=>...]
 */
function meta_ensure_jpeg(string $imagePath): array
{
    $fail = function (string $e) { return ['ok' => false, 'external' => '', 'rel' => '', 'full' => '', 'error' => $e]; };

    if ($imagePath === '') { return $fail('이미지가 없습니다.'); }
    if (preg_match('#^https?://#i', $imagePath)) {
        return ['ok' => true, 'external' => $imagePath, 'rel' => '', 'full' => '', 'error' => ''];
    }

    $local = __DIR__ . '/' . ltrim($imagePath, '/');
    if (!is_file($local)) { return $fail('이미지 파일을 찾을 수 없습니다: ' . $imagePath); }

    $relPath = ltrim($imagePath, '/');
    $ext = strtolower(pathinfo($local, PATHINFO_EXTENSION));

    // 영상은 변환하지 않고 그대로 통과(이미지로 변환 시 대용량 메모리 폭발 → 500 방지).
    if (in_array($ext, ['mp4', 'mov', 'webm', 'm4v'], true)) {
        return ['ok' => true, 'external' => '', 'rel' => $relPath, 'full' => $local, 'error' => ''];
    }

    if (!function_exists('imagecreatefromstring')) {
        // GD 없으면 jpg는 원본 그대로라도 시도(비율 보정만 못함).
        if (in_array($ext, ['jpg', 'jpeg'], true)) {
            return ['ok' => true, 'external' => '', 'rel' => $relPath, 'full' => $local, 'error' => ''];
        }
        return $fail('서버에 GD 이미지 모듈이 없어 JPG 변환을 못 해요. JPG 사진을 올려주세요.');
    }

    $img = @imagecreatefromstring(file_get_contents($local));
    if ($img === false) { return $fail('이미지를 열 수 없어요(손상). 다시 시도해보세요.'); }

    // ★ SNS 안전 규격으로 보정: 비율(4:5~1.91:1) 맞춤 + 너비 1440 이하 + JPEG.
    //   비율을 벗어나면 흰 여백을 채워 "잘리지 않게" 한다.
    $canvas = meta_normalize_for_ig($img);
    imagedestroy($img);

    $base   = preg_replace('/\.[a-z0-9]+$/i', '', $relPath);
    if ($base === $relPath) { $base = $relPath; }
    $jpgRel = $base . '_ig.jpg';            // 보정본은 별도 파일(원본 보존)
    $jpgFull = __DIR__ . '/' . ltrim($jpgRel, '/');
    $saved   = imagejpeg($canvas, $jpgFull, 88);
    imagedestroy($canvas);

    if (!$saved || !is_file($jpgFull) || filesize($jpgFull) < 100) {
        return $fail('JPG 변환 결과가 비어 있어요(서버 GD의 JPEG 지원 문제일 수 있음).');
    }
    @chmod($jpgFull, 0644);
    return ['ok' => true, 'external' => '', 'rel' => ltrim($jpgRel, '/'), 'full' => $jpgFull, 'error' => ''];
}

/**
 * GD 이미지를 4:5(세로)로 "꽉 채워" 보정한 새 캔버스를 돌려준다.
 *  - 가운데 기준으로 넘치는 가장자리만 잘라 4:5(=0.8) 비율로(흰 여백 없음).
 *  - 최종 너비는 1440px 이하.
 */
function meta_normalize_for_ig($img)
{
    $w = imagesx($img); $h = imagesy($img);
    if ($w < 1 || $h < 1) { return $img; }
    $TR = 0.8; // 4:5 (가로/세로)
    $r  = $w / $h;

    if ($r >= $TR) { // 가로로 넓음 → 좌우를 잘라 4:5
        $srcH = $h; $srcW = (int) round($h * $TR);
        $srcX = (int) round(($w - $srcW) / 2); $srcY = 0;
    } else {         // 세로로 김 → 위아래를 잘라 4:5
        $srcW = $w; $srcH = (int) round($w / $TR);
        $srcX = 0;  $srcY = (int) round(($h - $srcH) / 2);
    }

    // 출력 크기 = 잘라낸 영역. 단, 인스타 규격에 맞춰 너비를 보정한다.
    //  - 너무 크면(>1440) 1440으로 축소(용량 절약).
    //  - 너무 작으면(<1080) 1080으로 확대 → "이미지가 너무 작아" 거부당하는 것 방지.
    //    (인스타는 최소 320px, 권장 1080px. 작은 사진은 키워서라도 규격을 맞춘다.)
    $OW = $srcW; $OH = $srcH;
    if ($OW > 1440) { $s = 1440 / $OW; $OW = (int) round($OW * $s); $OH = (int) round($OH * $s); }
    if ($OW < 1080) { $s = 1080 / $OW; $OW = (int) round($OW * $s); $OH = (int) round($OH * $s); }
    $OW = max(1, $OW); $OH = max(1, $OH);

    $canvas = imagecreatetruecolor($OW, $OH);
    $white  = imagecolorallocate($canvas, 255, 255, 255);
    imagefilledrectangle($canvas, 0, 0, $OW, $OH, $white);
    imagecopyresampled($canvas, $img, 0, 0, $srcX, $srcY, $OW, $OH, $srcW, $srcH);
    return $canvas;
}

/**
 * 인스타용: 메타가 가져갈 수 있는 "공개 이미지 URL"을 만든다(인스타는 URL만 받음).
 * 반환: ['ok'=>bool, 'url'=>string, 'error'=>string]
 */
function meta_public_image(string $imagePath): array
{
    $j = meta_ensure_jpeg($imagePath);
    if (!$j['ok']) { return ['ok' => false, 'url' => '', 'error' => $j['error']]; }
    if ($j['external'] !== '') { return ['ok' => true, 'url' => $j['external'], 'error' => '']; }

    // 인스타가 원하는 "직접 .jpg 주소"로 넘긴다(.../uploads/사진.jpg).
    // 왜: 인스타 발행 API는 물음표가 붙은 스크립트 주소(img.php?f=...)를 "직접 이미지 파일이
    //     아님"으로 보고 거절한다("Only photo or video..."). 끝이 .jpg인 직접 파일 주소여야
    //     받아준다. (이 서버는 .jpg 정적 파일을 올바른 형식으로 잘 내보내는 것을 확인함.)
    $host  = preg_replace('#^https?://#i', '', rtrim(BASE_URL, '/'));
    $https = 'https://' . $host . '/' . $j['rel'];
    $http  = 'http://'  . $host . '/' . $j['rel'];

    // 1) https 로 "열리는 이미지"인지 확인 → 확실하면 그대로 사용.
    $ph = meta_url_image_probe($https);
    if ($ph['ok']) { return ['ok' => true, 'url' => $https, 'error' => '']; }

    // 2) http 로도 시도.
    $pt = meta_url_image_probe($http);
    if ($pt['ok']) { return ['ok' => true, 'url' => $http, 'error' => '']; }

    // 3) 자가검사로 "이미지"라고 확정은 못 했다. 하지만 로컬 사진 파일이 분명히 있으면 → 진행한다.
    //    왜: 공용 서버는 자기 도메인으로의 self-접속이 막혀(hairpin) 자가검사가 헛도는 일이 잦다.
    //        바깥(인스타)에서는 사진이 열리므로, 최종 판단은 인스타에게 맡긴다.
    //        → 정말 못 받으면 인스타가 "컨테이너 생성 실패"로 진짜 이유를 알려준다.
    //    단, 서버가 그 주소에 "닿았는데" 403·404·5xx를 받은 경우(=진짜로 막혔거나 없음)만 차단한다.
    $localExists = ($j['full'] !== '' && is_file($j['full']));
    $blocked = ($ph['connected'] && $ph['code'] >= 400) || ($pt['connected'] && $pt['code'] >= 400);
    if ($localExists && !$blocked) {
        return ['ok' => true, 'url' => $https, 'error' => ''];
    }

    // 4) 로컬 파일이 없거나(경로 문제), 서버가 닿았는데 막힌 경우(403/404 등) → 진짜 실패.
    $why = $blocked
        ? ('응답코드 ' . max((int) $ph['code'], (int) $pt['code']) . ' — uploads 폴더 공개/권한 확인')
        : ('서버에서 사진 파일을 찾지 못함 — 업로드 경로 확인');
    return ['ok' => false, 'url' => $https,
        'error' => '이미지 주소를 준비하지 못했어요(' . $https . ', ' . $why . ').'];
}

/**
 * 인스타용 사진을 "메타 CDN(fbcdn)" 주소로 바꾼다.
 *
 * 왜 필요한가:
 *   인스타 발행 수집기가 우리 서버 주소에서 사진을 못 가져오는 문제가 있다
 *   (오류 9004/2207052 "media could not be fetched"). 우리 서버는 브라우저·페북 미리보기·
 *   SSL 검사까지 다 통과하는데도 인스타 발행만 거부당한다(2026년경 메타 쪽 이슈).
 *   해결: 사진을 "페이스북 페이지에 비공개로" 잠깐 올리면 메타 자기 CDN(scontent/fbcdn)
 *        주소가 나오는데, 메타는 자기 CDN에서는 사진을 확실히 가져간다. 그 주소를 인스타에 준다.
 *
 * $fbCreds = ['token'=>페이지토큰, 'page_id'=>페이지ID] (페북 발행에 쓰는 그 값)
 * 반환: ['ok'=>bool, 'url'=>fbcdn주소, 'error'=>...]
 */
function meta_image_via_fbcdn(string $imagePath, array $fbCreds): array
{
    if (empty($fbCreds['token']) || empty($fbCreds['page_id'])) {
        return ['ok' => false, 'url' => '', 'error' => '페이스북 페이지 연동이 없어 메타 CDN 경유를 못 해요.'];
    }
    $j = meta_ensure_jpeg($imagePath);
    if (!$j['ok']) { return ['ok' => false, 'url' => '', 'error' => $j['error']]; }

    $base = 'https://graph.facebook.com/' . META_GRAPH_VER . '/' . $fbCreds['page_id'];

    // 1) 페이지에 "비공개·임시"로 사진 올리기 → photo id 받기.
    //    (published=false → 페이지 피드에 안 뜸. temporary=true → 임시 보관용.)
    if ($j['external'] !== '') {
        [$ok, $d, $raw] = meta_http('POST', $base . '/photos', [
            'url'          => $j['external'],
            'published'    => 'false',
            'temporary'    => 'true',
            'access_token' => $fbCreds['token'],
        ]);
    } else {
        $ch = curl_init($base . '/photos');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_POSTFIELDS     => [
                'published'    => 'false',
                'temporary'    => 'true',
                'access_token' => $fbCreds['token'],
                'source'       => new CURLFile($j['full'], 'image/jpeg', basename($j['full'])),
            ],
        ]);
        $raw  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $d  = json_decode((string) $raw, true);
        $ok = ($code >= 200 && $code < 300) && is_array($d) && !isset($d['error']);
    }
    if (!$ok || empty($d['id'])) {
        return ['ok' => false, 'url' => '', 'error' => '메타 CDN 업로드 실패: ' . meta_err($d, $raw)];
    }
    $photoId = $d['id'];

    // 2) 그 사진의 공개 CDN 주소(images[].source)들 중 가장 큰 것을 고른다.
    [$ok2, $d2, $raw2] = meta_http('GET', 'https://graph.facebook.com/' . META_GRAPH_VER . '/' . $photoId, [
        'fields'       => 'images',
        'access_token' => $fbCreds['token'],
    ]);
    if (!$ok2 || empty($d2['images']) || !is_array($d2['images'])) {
        return ['ok' => false, 'url' => '', 'error' => '메타 CDN 주소 조회 실패: ' . meta_err($d2, $raw2)];
    }
    $best = ''; $bestW = -1;
    foreach ($d2['images'] as $im) {
        $w = (int) ($im['width'] ?? 0);
        if ($w > $bestW && !empty($im['source'])) { $bestW = $w; $best = $im['source']; }
    }
    if ($best === '') {
        return ['ok' => false, 'url' => '', 'error' => '메타 CDN 주소가 비어 있어요.'];
    }
    return ['ok' => true, 'url' => $best, 'error' => ''];
}

/**
 * 인스타그램에 사진 1장 + 글을 발행한다.
 * 반환: ['ok'=>bool, 'id'=>발행글ID, 'error'=>실패사유, 'image_url'=>실제사용URL]
 */
function meta_publish_instagram(string $content, string $imagePath, ?array $creds = null, ?array $imgHostCreds = null): array
{
    $c = $creds ?? meta_ig_credentials();
    if (empty($c['token']) || empty($c['ig_id'])) {
        return ['ok' => false, 'id' => '', 'error' => '인스타그램이 아직 연동되지 않았어요. (설정에서 연동)'];
    }
    if (trim($imagePath) === '') {
        return ['ok' => false, 'id' => '', 'error' => '인스타그램은 사진(또는 영상)이 꼭 필요해요. 사진을 한 장 넣어주세요.'];
    }

    // 사진이 여러 장이면 캐러셀로 발행.
    $items = array_values(array_filter(array_map('trim', explode(',', $imagePath))));
    $hasVideo = false;
    foreach ($items as $it) { if (preg_match('/\.(mp4|mov|webm|m4v)$/i', $it)) { $hasVideo = true; break; } }
    if (count($items) > 1 && !$hasVideo) {
        return meta_publish_instagram_carousel($content, $items, $c, $imgHostCreds);
    }
    $imagePath = $items[0] ?? $imagePath; // 단일

    // 1) 인스타가 가져갈 공개 이미지 URL 만들기.
    //    먼저 메타 CDN(fbcdn) 경유를 시도 — 인스타 발행 수집기가 "우리 서버"에서는 사진을
    //    못 가져오는 경우가 있어(9004/2207052), 메타 자기 CDN 주소면 확실히 가져간다.
    //    fbcdn을 못 만들면(페북 연동 없음 등) 우리 서버 주소로 폴백한다.
    $imageUrl = '';
    if ($imgHostCreds) {
        $fb = meta_image_via_fbcdn($imagePath, $imgHostCreds);
        if ($fb['ok']) { $imageUrl = $fb['url']; }
    }
    if ($imageUrl === '') {
        $pi = meta_public_image($imagePath);
        if (!$pi['ok']) {
            return ['ok' => false, 'id' => '', 'error' => $pi['error']];
        }
        $imageUrl = $pi['url'];
    }

    $isVideo = (bool) preg_match('/\.(mp4|mov|webm|m4v)$/i', $imagePath);
    $base = 'https://graph.instagram.com/' . META_GRAPH_VER . '/' . $c['ig_id'];

    // 2) 미디어 컨테이너 생성.
    if ($isVideo) {
        $createParams = [
            'media_type'   => 'REELS',
            'video_url'    => $imageUrl,
            'caption'      => $content,
            'access_token' => $c['token'],
        ];
    } else {
        $createParams = [
            'image_url'    => $imageUrl,
            'caption'      => $content,
            'access_token' => $c['token'],
        ];
    }
    [$ok1, $d1, $raw1] = meta_http('POST', $base . '/media', $createParams);
    if (!$ok1 || empty($d1['id'])) {
        // 진단용: 인스타가 준 "전체 오류"를 그대로 보여준다(코드·상세·메타가 받은 URI).
        //  - error_user_msg 끝 'URI:' 뒤가 비어 있으면 → 주소가 메타에 안 넘어간 것(우리 쪽 문제).
        //  - 우리 주소가 그대로 찍히면 → 메타가 그 주소에서 못 가져온 것(메타/호스팅 문제).
        $em = is_array($d1['error'] ?? null) ? $d1['error'] : [];
        $detail = '컨테이너 생성 실패'
            . ' | code=' . ($em['code'] ?? '?') . '/' . ($em['error_subcode'] ?? '?')
            . ' | ' . ($em['error_user_title'] ?? ($em['message'] ?? ''))
            . ' | ' . ($em['error_user_msg'] ?? '')
            . ' | [우리가 보낸 주소: ' . $imageUrl . ']';
        return ['ok' => false, 'id' => '', 'error' => $detail, 'image_url' => $imageUrl];
    }
    $creationId = $d1['id'];

    // 3) 컨테이너가 "발행 준비됨(FINISHED)"이 될 때까지 기다린다.
    //    왜: 준비 전에 발행하면 "Media ID is not available"(아직 준비 안 됨)이 난다.
    //    영상은 인코딩 때문에 오래, 사진도 (특히 외부에서 가져온 경우) 잠깐 걸린다.
    //    그래서 사진·영상 모두 상태를 확인한 뒤 발행한다.
    $maxTries = $isVideo ? 20 : 10;   // 영상 최대 ~100초, 사진 최대 ~30초
    $wait     = $isVideo ? 5 : 3;
    $ready    = false;
    for ($i = 0; $i < $maxTries; $i++) {
        [$okS, $dS] = meta_http('GET', 'https://graph.instagram.com/' . META_GRAPH_VER . '/' . $creationId, [
            'fields' => 'status_code', 'access_token' => $c['token'],
        ]);
        $sc = $dS['status_code'] ?? '';
        if ($sc === 'FINISHED') { $ready = true; break; }
        if ($sc === 'ERROR')    { return ['ok' => false, 'id' => '', 'error' => '미디어 처리 중 오류(인스타). 다른 파일로 시도해주세요.']; }
        sleep($wait); // 아직 준비 중이면 잠깐 기다렸다 다시 확인
    }
    if (!$ready) {
        return ['ok' => false, 'id' => '', 'error' => '미디어가 준비되는 데 시간이 더 걸려요. 잠시 후 다시 시도해주세요.'];
    }

    // 4) 발행.
    [$ok2, $d2, $raw2] = meta_http('POST', $base . '/media_publish', [
        'creation_id'  => $creationId,
        'access_token' => $c['token'],
    ]);
    if (!$ok2 || empty($d2['id'])) {
        return ['ok' => false, 'id' => '', 'error' => '발행 실패: ' . meta_err($d2, $raw2), 'image_url' => $imageUrl];
    }

    // 발행 성공 — "게시물 바로가기 주소(permalink)"도 가져온다.
    // (이미 발행은 끝났으니, 이 조회가 실패해도 성공으로 친다.)
    $permalink = '';
    [$okL, $dL] = meta_http('GET', 'https://graph.instagram.com/' . META_GRAPH_VER . '/' . $d2['id'], [
        'fields' => 'permalink', 'access_token' => $c['token'],
    ]);
    if ($okL && !empty($dL['permalink'])) { $permalink = $dL['permalink']; }

    return ['ok' => true, 'id' => $d2['id'], 'error' => '', 'image_url' => $imageUrl, 'permalink' => $permalink];
}

/**
 * 인스타그램 캐러셀(사진 여러 장) 발행.
 *  각 사진을 is_carousel_item으로 컨테이너 생성 → CAROUSEL 묶음 → 발행.
 */
function meta_publish_instagram_carousel(string $content, array $items, array $c, ?array $imgHostCreds = null): array
{
    $base = 'https://graph.instagram.com/' . META_GRAPH_VER . '/' . $c['ig_id'];
    $childIds = [];
    foreach ($items as $path) {
        // 각 사진도 메타 CDN(fbcdn) 경유 우선, 실패 시 우리 서버 주소로 폴백.
        $childUrl = '';
        if ($imgHostCreds) {
            $fb = meta_image_via_fbcdn($path, $imgHostCreds);
            if ($fb['ok']) { $childUrl = $fb['url']; }
        }
        if ($childUrl === '') {
            $pi = meta_public_image($path);
            if (!$pi['ok']) { return ['ok' => false, 'id' => '', 'error' => '사진 처리 실패: ' . $pi['error']]; }
            $childUrl = $pi['url'];
        }
        [$ok, $d, $raw] = meta_http('POST', $base . '/media', [
            'image_url'        => $childUrl,
            'is_carousel_item' => 'true',
            'access_token'     => $c['token'],
        ]);
        if (!$ok || empty($d['id'])) { return ['ok' => false, 'id' => '', 'error' => '캐러셀 항목 생성 실패: ' . meta_err($d, $raw)]; }
        $childIds[] = $d['id'];
    }
    // 캐러셀 컨테이너.
    [$okC, $dC, $rawC] = meta_http('POST', $base . '/media', [
        'media_type'   => 'CAROUSEL',
        'children'     => implode(',', $childIds),
        'caption'      => $content,
        'access_token' => $c['token'],
    ]);
    if (!$okC || empty($dC['id'])) { return ['ok' => false, 'id' => '', 'error' => '캐러셀 생성 실패: ' . meta_err($dC, $rawC)]; }
    // 발행.
    [$okP, $dP, $rawP] = meta_http('POST', $base . '/media_publish', [
        'creation_id'  => $dC['id'],
        'access_token' => $c['token'],
    ]);
    if (!$okP || empty($dP['id'])) { return ['ok' => false, 'id' => '', 'error' => '캐러셀 발행 실패: ' . meta_err($dP, $rawP)]; }
    return ['ok' => true, 'id' => $dP['id'], 'error' => ''];
}

/**
 * 토큰이 살아있는지 확인하고 계정 정보를 가져온다(연동 상태 점검용).
 * 반환: ['ok'=>bool, 'username'=>..., 'error'=>...]
 */
function meta_ig_check(?array $creds = null): array
{
    $c = $creds ?? meta_ig_credentials();
    if (empty($c['token']) || empty($c['ig_id'])) {
        return ['ok' => false, 'username' => '', 'error' => '연동 정보 없음'];
    }
    [$ok, $d, $raw] = meta_http('GET', 'https://graph.instagram.com/' . META_GRAPH_VER . '/' . $c['ig_id'], [
        'fields' => 'username,account_type', 'access_token' => $c['token'],
    ]);
    if (!$ok) {
        return ['ok' => false, 'username' => '', 'error' => meta_err($d, $raw)];
    }
    return ['ok' => true, 'username' => $d['username'] ?? '', 'error' => ''];
}

/* ─────────────────────────────────────────────────────────────
 *  페이스북 "페이지" 발행 (graph.facebook.com — 인스타와 별도 토큰)
 *  ※ 개인 페북 담벼락은 API 발행 불가. "페이지"에만 올라갑니다.
 *  ※ 인스타와 달리 글만(사진 없이)도 올릴 수 있습니다.
 * ───────────────────────────────────────────────────────────── */

function fb_page_credentials(): array
{
    return [
        'token'   => defined('FB_PAGE_TOKEN') ? FB_PAGE_TOKEN : '',
        'page_id' => defined('FB_PAGE_ID')    ? FB_PAGE_ID    : '',
    ];
}

function fb_page_connected(): bool
{
    $c = fb_page_credentials();
    return $c['token'] !== '' && $c['page_id'] !== '';
}

/**
 * 페이스북 페이지에 글(+선택 사진/영상)을 발행한다.
 * 반환: ['ok'=>bool, 'id'=>발행ID, 'error'=>사유]
 */
function fb_publish_page(string $content, string $imagePath, ?array $creds = null): array
{
    $c = $creds ?? fb_page_credentials();
    if (empty($c['token']) || empty($c['page_id'])) {
        return ['ok' => false, 'id' => '', 'error' => '페이스북 페이지가 아직 연동되지 않았어요. (설정에서 연동)'];
    }
    $base = 'https://graph.facebook.com/' . META_GRAPH_VER . '/' . $c['page_id'];

    // 사진/영상이 없으면 글만 발행.
    if (trim($imagePath) === '') {
        [$ok, $d, $raw] = meta_http('POST', $base . '/feed', [
            'message'      => $content,
            'access_token' => $c['token'],
        ]);
        if (!$ok || empty($d['id'])) {
            return ['ok' => false, 'id' => '', 'error' => '발행 실패: ' . meta_err($d, $raw)];
        }
        return ['ok' => true, 'id' => $d['id'], 'error' => ''];
    }

    // 사진이 여러 장이면 다중 사진 게시물로.
    $items = array_values(array_filter(array_map('trim', explode(',', $imagePath))));
    $hasVideo = false;
    foreach ($items as $it) { if (preg_match('/\.(mp4|mov|webm|m4v)$/i', $it)) { $hasVideo = true; break; } }
    if (count($items) > 1 && !$hasVideo) {
        return fb_publish_page_multi($content, $items, $c);
    }
    $imagePath = $items[0] ?? $imagePath; // 단일

    $isVideo = (bool) preg_match('/\.(mp4|mov|webm|m4v)$/i', $imagePath);
    $method = '';

    if ($isVideo) {
        // 영상은 파일 URL 방식.
        $method = '영상URL';
        $pi = meta_public_image($imagePath);
        if (!$pi['ok']) { return ['ok' => false, 'id' => '', 'error' => $pi['error']]; }
        [$ok, $d, $raw] = meta_http('POST', $base . '/videos', [
            'file_url'     => $pi['url'],
            'description'  => $content,
            'access_token' => $c['token'],
        ]);
    } else {
        // 사진: JPEG 보장 후, 로컬 파일이면 "바이트를 직접 업로드"(페북이 우리 서버를 못 가져가도 됨).
        $j = meta_ensure_jpeg($imagePath);
        if (!$j['ok']) { return ['ok' => false, 'id' => '', 'error' => $j['error']]; }

        if ($j['external'] !== '') {
            // 외부 이미지는 URL로 전달.
            $method = 'URL';
            [$ok, $d, $raw] = meta_http('POST', $base . '/photos', [
                'url'          => $j['external'],
                'caption'      => $content,
                'access_token' => $c['token'],
            ]);
        } else {
            $method = '직접업로드(' . round(filesize($j['full']) / 1024) . 'KB)';
            // 로컬 파일 → multipart 업로드(source).
            $ch = curl_init($base . '/photos');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_TIMEOUT        => 60,
                CURLOPT_POSTFIELDS     => [
                    'caption'      => $content,
                    'access_token' => $c['token'],
                    'source'       => new CURLFile($j['full'], 'image/jpeg', basename($j['full'])),
                ],
            ]);
            $raw  = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $d  = json_decode((string) $raw, true);
            $ok = ($code >= 200 && $code < 300) && is_array($d) && !isset($d['error']);
        }
    }
    if (!$ok || empty($d['id'])) {
        return ['ok' => false, 'id' => '', 'error' => '발행 실패[' . $method . ']: ' . meta_err($d, $raw)];
    }
    return ['ok' => true, 'id' => $d['id'], 'error' => ''];
}

/**
 * 페이스북 페이지에 사진 여러 장을 한 게시물로 발행.
 *  각 사진을 published=false로 올려 fbid 확보 → /feed에 attached_media로 묶기.
 */
function fb_publish_page_multi(string $content, array $items, array $c): array
{
    $base = 'https://graph.facebook.com/' . META_GRAPH_VER . '/' . $c['page_id'];
    $fbids = [];
    foreach ($items as $path) {
        $j = meta_ensure_jpeg($path);
        if (!$j['ok']) { return ['ok' => false, 'id' => '', 'error' => $j['error']]; }

        if ($j['external'] !== '') {
            [$ok, $d, $raw] = meta_http('POST', $base . '/photos', [
                'url'          => $j['external'],
                'published'    => 'false',
                'access_token' => $c['token'],
            ]);
        } else {
            $ch = curl_init($base . '/photos');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_TIMEOUT        => 60,
                CURLOPT_POSTFIELDS     => [
                    'published'    => 'false',
                    'access_token' => $c['token'],
                    'source'       => new CURLFile($j['full'], 'image/jpeg', basename($j['full'])),
                ],
            ]);
            $raw  = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $d  = json_decode((string) $raw, true);
            $ok = ($code >= 200 && $code < 300) && is_array($d) && !isset($d['error']);
        }
        if (!$ok || empty($d['id'])) { return ['ok' => false, 'id' => '', 'error' => '사진 업로드 실패: ' . meta_err($d, $raw)]; }
        $fbids[] = $d['id'];
    }
    // attached_media로 피드 게시.
    $params = ['message' => $content, 'access_token' => $c['token']];
    foreach ($fbids as $i => $fid) {
        $params['attached_media[' . $i . ']'] = json_encode(['media_fbid' => $fid]);
    }
    [$okF, $dF, $rawF] = meta_http('POST', $base . '/feed', $params);
    if (!$okF || empty($dF['id'])) { return ['ok' => false, 'id' => '', 'error' => '다중 사진 발행 실패: ' . meta_err($dF, $rawF)]; }
    return ['ok' => true, 'id' => $dF['id'], 'error' => ''];
}

/**
 * 페이지에 연결된 인스타 비즈니스 계정을 찾아 "트렌드 수집용(ig_biz)" 채널로 저장.
 * 해시태그 검색 API는 IG비즈니스ID + instagram_basic 권한의 사용자 토큰이 필요해서 따로 보관한다.
 * ※ 호출 전에 lib_channels.php 가 로드되어 있어야 함.
 */
function fb_save_ig_biz(int $uid, string $pageId, string $userTok): string
{
    [$ok, $d] = meta_http('GET', 'https://graph.facebook.com/' . META_GRAPH_VER . '/' . $pageId, [
        'fields' => 'instagram_business_account', 'access_token' => $userTok,
    ]);
    $igb = $d['instagram_business_account']['id'] ?? '';
    if ($igb !== '' && function_exists('save_channel')) {
        save_channel($uid, 'ig_biz', $igb, '트렌드 수집용', $userTok, date('Y-m-d H:i:s', time() + 55 * 86400));
    }
    return $igb;
}

/** 페이지 토큰이 살아있는지 + 페이지 이름 확인(연동 점검용). */
function fb_page_check(?array $creds = null): array
{
    $c = $creds ?? fb_page_credentials();
    if (empty($c['token']) || empty($c['page_id'])) {
        return ['ok' => false, 'name' => '', 'error' => '연동 정보 없음'];
    }
    [$ok, $d, $raw] = meta_http('GET', 'https://graph.facebook.com/' . META_GRAPH_VER . '/' . $c['page_id'], [
        'fields' => 'name', 'access_token' => $c['token'],
    ]);
    if (!$ok) {
        return ['ok' => false, 'name' => '', 'error' => meta_err($d, $raw)];
    }
    return ['ok' => true, 'name' => $d['name'] ?? '', 'error' => ''];
}
