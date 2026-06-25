<?php
/**
 * type_examples.php — "홍보 유형"별로 이 가게에 맞는 예시 글을 만들어 돌려준다(JSON).
 * auto 화면에서 유형 버튼을 누르면, 그 유형의 예시가 바로 아래에 뜨도록 미리 받아둠.
 * 프로필 기준 세션 캐시라 매번 호출 안 함. 반환: {ok, examples:{유형명: 예시글}}
 */
require_once __DIR__ . '/profile.php';
require_login();
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$p = current_profile();
if (!$p) { echo json_encode(['ok' => false, 'examples' => []], JSON_UNESCAPED_UNICODE); exit; }

$types = ['신메뉴·신상품 소개', '할인·이벤트 안내', '오늘의 추천', '신규 오픈 알림', '공지·휴무 안내', '감사·인사', '단골 재방문 유도', '예약·주문 안내'];

$sig = md5(($p['store_name'] ?? '') . '|' . ($p['biz_type'] ?? '') . '|' . ($p['default_tone'] ?? '') . '|' . ($p['intro'] ?? ''));
$ck  = 'type_ex_' . $sig;
if (!empty($_SESSION[$ck]) && empty($_GET['refresh'])) {
    echo json_encode(['ok' => true, 'examples' => $_SESSION[$ck], 'cached' => true], JSON_UNESCAPED_UNICODE); exit;
}
if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') { echo json_encode(['ok' => false, 'examples' => []], JSON_UNESCAPED_UNICODE); exit; }

$prompt = "가게 정보:\n"
    . "- 이름: " . ($p['store_name'] ?? '') . "\n"
    . "- 업종: " . ($p['biz_type'] ?? '') . "\n"
    . "- 글 톤: " . ($p['default_tone'] ?? '') . "\n"
    . "- 소개: " . ($p['intro'] ?? '') . "\n\n"
    . "아래 각 '홍보 유형'마다, 이 가게가 SNS에 바로 올릴 만한 예시 글을 1개씩 만들어줘.\n"
    . "- 각 예시는 1~2문장 + 어울리는 해시태그 2개 + 이모지 1개. 위 톤에 맞춰서.\n"
    . "- 반드시 JSON 객체 '하나'로만 답해(설명 금지). 키는 아래 유형명을 '그대로' 쓸 것:\n"
    . "유형: " . implode(', ', $types) . "\n"
    . "형식 예: {\"오늘의 추천\":\"...\", \"감사·인사\":\"...\"}";

$url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . GEMINI_API_KEY;
$payload = ['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['temperature' => 0.85]];
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 35,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
]);
$raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);

$examples = [];
if ($raw !== false && $code < 300) {
    $d = json_decode($raw, true);
    $t = $d['candidates'][0]['content']['parts'][0]['text'] ?? '';
    $t = preg_replace('#```(json)?#i', '', $t);
    $s = strpos($t, '{'); $e = strrpos($t, '}');
    if ($s !== false && $e !== false) {
        $obj = json_decode(substr($t, $s, $e - $s + 1), true);
        if (is_array($obj)) {
            foreach ($types as $ty) {
                if (!empty($obj[$ty])) { $examples[$ty] = trim((string) $obj[$ty]); }
            }
        }
    }
}
if ($examples) { $_SESSION[$ck] = $examples; }

echo json_encode(['ok' => !empty($examples), 'examples' => $examples], JSON_UNESCAPED_UNICODE);
