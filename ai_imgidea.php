<?php
/**
 * ai_imgidea.php — 핵심정보/글로 "어떤 이미지가 좋을지" 예시(추천)를 만들어준다.
 *  반환: {"ideas":["밝은 카페 디저트 클로즈업","...", ...]}
 *  이 예시를 칩으로 보여주고, 누르면 이미지 설명칸에 채워진다(→ ai_image.php로 생성).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/profile.php';
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) { echo json_encode(['ideas' => []]); exit; }
if (GEMINI_API_KEY === '' || GEMINI_API_KEY === '여기에_제미나이_API_키') { echo json_encode(['ideas' => []]); exit; }

$core    = trim($_POST['core'] ?? '');
$content = trim($_POST['content'] ?? '');
$basis = $core !== '' ? $core : $content;
if ($basis === '') { echo json_encode(['ideas' => []]); exit; }

$prompt = <<<PROMPT
아래 소재로 SNS 게시물에 어울리는 "사진 아이디어" 4개를 추천해줘.
각 아이디어는 한국어로 8~16자 정도의 짧은 사진 묘사여야 해(예: "밝은 카페 디저트 클로즈업", "신상 화장품 진열 컷").
글자나 텍스트가 들어간 이미지는 추천하지 마. 분위기·구도·소재 중심으로.

[소재]
{$basis}

[응답 형식 - 반드시 JSON]
{"ideas":["아이디어1","아이디어2","아이디어3","아이디어4"]}
PROMPT;

$payload = [
    'contents' => [[ 'parts' => [[ 'text' => $prompt ]] ]],
    'generationConfig' => ['temperature' => 0.6, 'maxOutputTokens' => 1000, 'responseMimeType' => 'application/json', 'thinkingConfig' => ['thinkingBudget' => 0]],
];
$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_MODEL . ':generateContent?key=' . GEMINI_API_KEY;
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_TIMEOUT        => 20,
]);
$res  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($res === false || $code !== 200) { echo json_encode(['ideas' => []]); exit; }

$d = json_decode($res, true);
$text = trim($d['candidates'][0]['content']['parts'][0]['text'] ?? '');
$text = trim(preg_replace('/```(?:json)?/i', '', $text));
$parsed = json_decode($text, true);
if (!is_array($parsed)) {
    $a = strpos($text, '{'); $b = strrpos($text, '}');
    if ($a !== false && $b !== false && $b > $a) { $parsed = json_decode(substr($text, $a, $b - $a + 1), true); }
}
$ideas = [];
foreach (($parsed['ideas'] ?? []) as $it) {
    $it = trim((string) $it);
    if ($it !== '') { $ideas[] = mb_substr($it, 0, 40); }
}
echo json_encode(['ideas' => array_slice($ideas, 0, 4)]);
