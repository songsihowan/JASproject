<?php
/**
 * ai_generate.php — AI(제미나이)로 SNS 게시글 생성 (모드 B의 핵심)
 *
 * 하는 일: 사용자가 준 소재(brief)를 받아 제미나이에 보내고,
 *         ① 충분하면 게시글(캡션+해시태그)을, ② 부족하면 되물어볼 질문을 돌려줍니다.
 *
 * 왜 별도 파일(엔드포인트)인가: 화면(compose.php)이 자바스크립트로 이 주소를 호출해
 *                          결과만 받아 칸을 채우는 구조라서. 화면과 처리를 분리하면 깔끔합니다.
 *
 * 우리 원칙: AI는 "표현·구성은 채우되, 사실은 지어내지 말고 부족하면 되물어본다."
 *           (사실을 지어내면 허위·과장 광고가 되기 때문)
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/profile.php';

// 응답은 항상 JSON으로 (자바스크립트가 받기 좋게).
header('Content-Type: application/json; charset=utf-8');

// 로그인한 사용자만 호출 가능.
// 왜: 아무나 이 주소를 두드리면 우리 AI 사용량(비용/한도)을 낭비시킬 수 있어서.
if (empty($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['type' => 'error', 'text' => '잘못된 접근입니다.']);
    exit;
}

// 키가 아직 안 들어갔으면 친절히 안내.
if (GEMINI_API_KEY === '여기에_제미나이_API_키' || GEMINI_API_KEY === '') {
    echo json_encode(['type' => 'error', 'text' => '제미나이 API 키가 설정되지 않았습니다. config.php를 확인하세요.']);
    exit;
}

// 입력 모드: guide(가이드 칩) — 직접 쓰기 AI 도움
$mode = $_POST['mode'] ?? 'guide';
$tone = trim($_POST['tone'] ?? '친근');
$foundImage = '';

// 프로필에서 가게명·소개·업종을 가져와 맥락에 더함.
$prof  = current_profile();
$store = $prof['store_name'] ?? '';
$intro = $prof['intro'] ?? '';

{
    // ── 가이드 모드 ──
    $biz  = trim($_POST['biz']  ?? '') ?: ($prof['biz_type'] ?? '');
    $kind = trim($_POST['kind'] ?? '');
    $core = trim($_POST['core'] ?? '');

    $instruction = <<<PROMPT
너는 한국어 SNS 마케팅 글 작성 도우미야. 아래 가게/사용자 정보와 이번 글 주제로, 인스타그램·페이스북에 올릴 게시글 후보를 만들어.

[가게/사용자 정보]
- 업종/유형: {$biz}
- 이름: {$store}
- 소개: {$intro}
- 기본 톤: {$tone}

[이번 글]
- 알림 종류: {$kind}
- 핵심 정보(사용자 입력): {$core}

[규칙]
1. 서로 다른 느낌의 게시글 후보를 정확히 3개 만들어라.
2. 표현과 구성(문장, 톤, 이모지, 해시태그)은 자연스럽게 채워라. 톤은 "{$tone}"을 기본으로.
3. 사용자가 주지 않은 사실(가격, 날짜, 효능, 위치 등)은 절대 지어내지 마라.
4. 핵심 정보가 비어 있거나 부족하면, 질문하지 말고 그 부분을 대괄호 빈칸(예: [가격], [기간])으로 남긴 채 후보를 만들어라.
5. 각 후보의 해시태그는 5개 이내로.

[응답 형식 - 반드시 JSON]
{"type":"options","items":["<후보1 전체 글+해시태그>","<후보2>","<후보3>"]}
PROMPT;
}

// ── 제미나이 호출 요청 만들기 ──
$payload = [
    'contents' => [[ 'parts' => [[ 'text' => $instruction ]] ]],
    'generationConfig' => [
        'temperature'      => 0.7,           // 적당히 창의적으로
        'maxOutputTokens'  => 3000,          // 후보 3개가 안 잘리게 넉넉히 (한국어는 토큰을 많이 씀)
        'responseMimeType' => 'application/json', // 왜: 응답을 JSON으로 강제해 파싱을 쉽게
        'thinkingConfig'   => ['thinkingBudget' => 0], // 2.5 flash의 '생각'이 토큰을 먹어 답이 잘리는 것 방지
    ],
];

$url = 'https://generativelanguage.googleapis.com/v1beta/models/'
     . GEMINI_MODEL . ':generateContent?key=' . GEMINI_API_KEY;

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_TIMEOUT        => 25, // AI는 몇 초 걸릴 수 있어 넉넉히
]);
$res  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_error($ch);
curl_close($ch);

if ($res === false) {
    echo json_encode(['type' => 'error', 'text' => 'AI 서버 통신 실패: ' . $err]);
    exit;
}
if ($code !== 200) {
    // 키 오류·한도 초과 등은 여기로 옴.
    echo json_encode(['type' => 'error', 'text' => 'AI 응답 오류(코드 ' . $code . '). 키나 사용 한도를 확인하세요.']);
    exit;
}

// ── 응답에서 실제 텍스트 꺼내기 ──
// 제미나이 응답 구조: candidates[0].content.parts[0].text 안에 우리가 시킨 JSON이 들어 있음.
$data = json_decode($res, true);
$text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
if ($text === '') {
    echo json_encode(['type' => 'error', 'text' => 'AI가 빈 응답을 보냈습니다. 다시 시도해주세요.']);
    exit;
}

// AI가 준 JSON을 해석. (코드블록 ``` 으로 감싸거나 앞뒤 잡소리가 붙어도 견고하게)
$text = trim($text);
$text = preg_replace('/```(?:json)?/i', '', $text);   // 코드펜스 제거
$text = trim($text);
$parsed = json_decode($text, true);
if (!is_array($parsed)) {                              // 실패 시 { ~ } 부분만 잘라 재시도
    $a = strpos($text, '{'); $b = strrpos($text, '}');
    if ($a !== false && $b !== false && $b > $a) { $parsed = json_decode(substr($text, $a, $b - $a + 1), true); }
}
if (is_array($parsed) && ($parsed['type'] ?? '') === 'options' && !empty($parsed['items'])) {
    // 정상: 후보 여러 개 + (기사면) 대표 이미지 전달.
    echo json_encode(['type' => 'options', 'items' => array_values($parsed['items']), 'image' => $foundImage]);
} elseif (is_array($parsed) && ($parsed['type'] ?? '') === 'question' && isset($parsed['text'])) {
    // 정보 부족: 되물어볼 질문 전달.
    echo json_encode(['type' => 'question', 'text' => $parsed['text']]);
} else {
    // 혹시 형식이 안 맞으면, 받은 글 하나를 후보로 취급(안전망).
    echo json_encode(['type' => 'options', 'items' => [$text]]);
}
