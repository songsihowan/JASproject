<?php
/**
 * ai_image.php — AI 이미지 생성/합성 (제미나이 gemini-2.5-flash-image)
 *  - deco=new  : 글/설명을 바탕으로 새 이미지 생성 (글자 없음)
 *  - deco=card : 등록한 사진 + 문장을 제미나이에게 전달 → AI가 직접 판단해
 *                카피를 얹은 "수정된 카드뉴스 이미지"를 만들어 돌려받음
 * 결과 이미지는 uploads 폴더에 저장하고 그 주소를 반환한다.
 * ※ 이미지 생성/수정은 건당 비용이 듭니다.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/lib_gen.php';   // 서버 카드 합성(make_card_image) + ap_gemini_text
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');   // 경고가 JSON 응답을 깨지 않도록
set_time_limit(120);              // 이미지 생성은 30초를 넘을 수 있음

function jerr(string $t): void { echo json_encode(['type' => 'error', 'text' => $t]); exit; }

if (empty($_SESSION['user_id'])) { jerr('로그인이 필요해요.'); }
if (GEMINI_API_KEY === '여기에_제미나이_API_키' || GEMINI_API_KEY === '') { jerr('제미나이 API 키가 설정되지 않았어요.'); }

$content = trim($_POST['content'] ?? '');
$core    = trim($_POST['core'] ?? '');
$desc    = trim($_POST['prompt'] ?? '');   // 사용자가 직접 적은/고른 이미지 설명
$deco    = (($_POST['deco'] ?? 'new') === 'card') ? 'card' : 'new';
// 우선순위: 이미지 설명 > 핵심정보 > 글 내용.
$basis = $desc !== '' ? $desc : ($core !== '' ? $core : $content);
if ($basis === '') { jerr('이미지 설명을 적거나, 핵심 정보·글을 먼저 적어주세요.'); }

// 프로필 (업종·가게이름·톤 — 카피/배색 판단에 활용)
$p     = function_exists('current_profile') ? current_profile() : null;
$biz   = $p['biz_type'] ?? '기타';
$store = $p['store_name'] ?? '';
$tone  = $p['default_tone'] ?? '깔끔';

// uploads 폴더 준비
$dir = __DIR__ . '/uploads';
if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
if (!is_dir($dir) || !is_writable($dir)) { jerr('uploads 폴더에 쓸 수 없어요. 폴더 권한(755)을 확인하세요.'); }

// 이미지 기록 (테이블 없어도 무시)
function record_image(string $path, string $source): void {
    try {
        require_once __DIR__ . '/db.php';
        db()->prepare('INSERT INTO sns_images (user_id, path, source) VALUES (:u, :p, :s)')
            ->execute([':u' => (int) $_SESSION['user_id'], ':p' => $path, ':s' => $source]);
    } catch (Throwable $e) { /* 기록 실패는 무시 */ }
}

/**
 * 서버가 글자를 박은 카드를 제미나이에게 보내 "글자는 그대로, 디자인만" 다듬게 한다(폴리시).
 * 성공 시 다듬어진 이미지 bytes, 실패 시 ''.
 */
/** 사진 + 지시문을 제미나이 이미지 모델에 보내 "편집된 이미지" bytes를 받는다(실패 시 ''). */
function ai_gemini_image_edit(string $bytes, string $mime, string $prompt): string {
    if (GEMINI_API_KEY === '') { return ''; }
    $payload = ['contents' => [['parts' => [
        ['text' => $prompt],
        ['inlineData' => ['mimeType' => $mime, 'data' => base64_encode($bytes)]],
    ]]]];
    $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent?key=' . GEMINI_API_KEY);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_TIMEOUT => 90]);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($res === false || $code !== 200) { return ''; }
    $d = json_decode($res, true);
    foreach (($d['candidates'][0]['content']['parts'] ?? []) as $part) {
        if (isset($part['inlineData']['data'])) { return (string) base64_decode($part['inlineData']['data']); }
    }
    return '';
}

// ── 요청 본문(parts) 구성 ──
$parts = [];

if ($deco === 'card') {
    // ── 등록된 사진 받기: ① 업로드(multipart) ② 서버에 있는 이미지 경로 ──
    $bytes = '';
    if (!empty($_FILES['photo']['tmp_name']) && is_uploaded_file($_FILES['photo']['tmp_name'])) {
        $bytes = (string) file_get_contents($_FILES['photo']['tmp_name']);
    } elseif (($_FILES['photo']['error'] ?? 0) > 0 && ($_FILES['photo']['error'] ?? 0) !== UPLOAD_ERR_NO_FILE) {
        jerr('사진 업로드에 실패했어요. 사진이 너무 크면 줄여서 다시 시도해주세요.');
    } else {
        $iu = trim($_POST['image_url'] ?? '');
        if ($iu !== '' && strpos($iu, 'uploads/') === 0) {
            $f = __DIR__ . '/uploads/' . basename($iu);
            if (is_file($f)) { $bytes = (string) file_get_contents($f); }
        }
    }
    if ($bytes === '') { jerr('카드뉴스로 만들 사진을 받지 못했어요. 사진을 먼저 올려주세요.'); }
    $imgMime = (strncmp($bytes, "\x89PNG", 4) === 0) ? 'image/png' : 'image/jpeg';

    // ★ 서버가 한글을 직접 얹어 카드 합성(절대 안 깨짐). AI에게 글자를 그리게 하지 않는다.
    $headline = ''; $sub = '';
    $hj = ap_gemini_text(
        "홍보 카드에 큼직하게 넣을 짧은 문구. 반드시 JSON 한 개로만: {\"headline\":\"(최대 14자, 이모지 금지)\",\"sub\":\"(최대 22자, 없으면 빈칸, 이모지 금지)\"}\n"
        . "[가게] " . $store . " / [업종] " . $biz . " / [톤] " . $tone . "\n[소재] " . mb_substr($basis, 0, 220)
    );
    $hj = preg_replace('#```(json)?#i', '', (string) $hj);
    $js = strpos($hj, '{'); $je = strrpos($hj, '}');
    if ($js !== false && $je !== false) {
        $o = json_decode(substr($hj, $js, $je - $js + 1), true);
        if (is_array($o)) { $headline = trim((string) ($o['headline'] ?? '')); $sub = trim((string) ($o['sub'] ?? '')); }
    }
    if ($headline === '') { $headline = $store !== '' ? $store : '오늘의 추천'; }

    $cardStyle = in_array($_POST['cardstyle'] ?? '', ['clean', 'warm', 'pop', 'sale', 'luxury'], true) ? $_POST['cardstyle'] : 'clean';

    // ② 서버가 사진에 한글(헤드라인/서브)을 또렷이 박는다 — 깨짐 0의 "글자 박힌 이미지".
    $r = make_card_image($bytes, $headline, $sub, $cardStyle, $store);
    if (!$r['ok']) { jerr('카드 만들기 실패: ' . ($r['error'] ?? '잠시 후 다시 시도해주세요.')); }

    // ③ 그 "글자 박힌 이미지"를 제미나이한테 보내 "인스타 홍보물로 꾸며줘 (글자는 그대로 유지)".
    $decoPrompt = "첨부한 이미지는 한국어 글자가 들어간 SNS 홍보 카드다. 이 카드를 인스타그램 피드에 어울리는 감각적인 홍보물로 더 멋지게 꾸며줘. "
        . "배경·색감·조명·질감·그래픽 요소·레이아웃을 세련되게 디자인해라. "
        . "단, 이미 적혀 있는 '한글 글자'는 내용·철자·위치를 그대로 유지하고, 절대 다시 쓰거나 변형하거나 깨뜨리지 마라. 세로 4:5 비율을 유지하라.";
    $designed = ai_gemini_image_edit($r['bytes'], 'image/jpeg', $decoPrompt);

    if ($designed !== '') {
        $finalBytes = $designed;
        $v = ap_gemini_vision("이 이미지의 한글 글자가 깨졌는가? 자음/모음이 분리되거나, 의미 없는 글자, 잘려서 못 읽는 글자가 하나라도 있으면 정확히 'BAD', 모두 멀쩡하면 정확히 'OK'라고만 답해라.", $designed, 'image/jpeg');
        $src = (stripos($v, 'BAD') === false) ? 'gemini_card' : 'gemini_card_warn';
    } else {
        // 제미나이 호출이 실패한 경우에만 서버 카드(안 깨짐) 그대로.
        $finalBytes = $r['bytes']; $src = 'server_card';
    }

    $name = 'card_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.jpg';
    file_put_contents($dir . '/' . $name, $finalBytes);
    record_image('uploads/' . $name, $src);
    echo json_encode(['type' => 'image', 'url' => 'uploads/' . $name, 'src' => $src]);
    exit;
} else {
    // ── 새 이미지 생성 — 글자 없이 ──
    $prompt = "다음 소재에 어울리는 고품질 사진 한 장을 만들어줘. "
            . "이미지 안에 글자나 텍스트는 절대 넣지 말고, 소재의 분위기를 사진처럼 시각적으로만 표현해줘.\n\n[소재]\n"
            . mb_substr($basis, 0, 400);
    if ($content !== '' && $content !== $basis) {
        $prompt .= "\n\n[참고 게시글 분위기]\n" . mb_substr($content, 0, 300);
    }
    $parts[] = ['text' => $prompt];
}

// ── 제미나이 이미지 모델 호출 (사진+지시문 → 수정된 이미지 반환) ──
$payload = ['contents' => [[ 'parts' => $parts ]]];
$url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent?key=' . GEMINI_API_KEY;

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_TIMEOUT        => 90,
]);
$res  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$cerr = curl_error($ch);
curl_close($ch);

if ($res === false || $code !== 200) {
    $emsg = '';
    $ed = json_decode((string) $res, true);
    if (isset($ed['error']['message'])) { $emsg = ' · ' . mb_substr($ed['error']['message'], 0, 200); }
    elseif ($cerr !== '') { $emsg = ' · ' . $cerr; }
    jerr('이미지 생성 실패(코드 ' . $code . ')' . $emsg);
}

// 응답에서 base64 이미지 데이터 찾기.
$d = json_decode($res, true);
$b64 = ''; $mime = 'image/png';
foreach (($d['candidates'][0]['content']['parts'] ?? []) as $part) {
    if (isset($part['inlineData']['data'])) {
        $b64  = $part['inlineData']['data'];
        $mime = $part['inlineData']['mimeType'] ?? 'image/png';
        break;
    }
}
if ($b64 === '') { jerr('이미지를 받지 못했어요. 다시 시도해주세요.'); }

$ext  = (strpos($mime, 'jpeg') !== false) ? 'jpg' : 'png';
$name = ($deco === 'card' ? 'card_' : 'ai_') . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
file_put_contents($dir . '/' . $name, base64_decode($b64));
record_image('uploads/' . $name, $deco === 'card' ? 'ai_card' : 'ai');

echo json_encode(['type' => 'image', 'url' => 'uploads/' . $name]);
