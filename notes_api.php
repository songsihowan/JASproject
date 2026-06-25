<?php
/**
 * notes_api.php — "우리 가게 맞춤 멘트" 추천을 JSON으로 돌려준다.
 *
 * 왜: 멘트 예시 버튼을 업종 일반이 아니라 "이 가게"에 맞춰 보여주려고.
 * 동작: 프로필(이름·업종·톤·소개)로 Gemini가 멘트 6개 생성 → 세션에 캐시.
 *       (캐시 있으면 그걸 바로 줌 → 매번 호출 안 함. ?refresh=1 이면 새로 생성.)
 * 반환: {ok:bool, notes:[{label, text}, ...]}
 */
require_once __DIR__ . '/profile.php';
require_login();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/catalog.php';

header('Content-Type: application/json; charset=utf-8');

$p = current_profile();
if (!$p) { echo json_encode(['ok' => false, 'notes' => []], JSON_UNESCAPED_UNICODE); exit; }

// 이 업종의 "무엇을 알릴까요?" 종류 — 추천 후보를 업종에 맞춰 생성한다.
$kinds = $CATALOG[$p['biz_type']]['kinds'] ?? ($CATALOG['기타']['kinds'] ?? ['소식', '추천', '이벤트', '공지', '감사 인사']);

// 프로필이 바뀌면 캐시도 자동으로 새로(서명으로 구분).
$sig = md5(($p['store_name'] ?? '') . '|' . ($p['biz_type'] ?? '') . '|' . ($p['default_tone'] ?? '') . '|' . ($p['intro'] ?? ''));
$ck  = 'store_notes_k_' . $sig;
if (!empty($_SESSION[$ck]) && empty($_GET['refresh'])) {
    echo json_encode(['ok' => true, 'notes' => $_SESSION[$ck], 'cached' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') {
    echo json_encode(['ok' => false, 'notes' => []], JSON_UNESCAPED_UNICODE); exit;
}

$prompt = "가게 정보:\n"
    . "- 이름: " . ($p['store_name'] ?? '') . "\n"
    . "- 업종: " . ($p['biz_type'] ?? '') . "\n"
    . "- 글 톤: " . ($p['default_tone'] ?? '') . "\n"
    . "- 소개: " . ($p['intro'] ?? '') . "\n\n"
    . "아래 각 '홍보 종류'마다, 이 업체가 SNS에 바로 올릴 만한 예시 글을 1개씩 만들어줘.\n"
    . "- 각 1~2문장 + 어울리는 해시태그 2~3개 + 이모지 1개. 위 톤·업종 특성에 맞춰서.\n"
    . "- label은 해당 '홍보 종류' 이름을 그대로 써(앞에 어울리는 이모지 1개 붙여도 좋음).\n"
    . "- 업종에 안 맞는 내용(예: 뉴스·정보 업종에 '신메뉴')은 절대 만들지 마.\n"
    . "반드시 JSON 배열로만 답해(설명 금지): [{\"label\":\"\",\"text\":\"\"}, ...]\n"
    . "홍보 종류: " . implode(', ', $kinds);

$url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . GEMINI_API_KEY;
$payload = ['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['temperature' => 0.85]];
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
]);
$raw  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$notes = [];
if ($raw !== false && $code < 300) {
    $d = json_decode($raw, true);
    $t = $d['candidates'][0]['content']['parts'][0]['text'] ?? '';
    $t = preg_replace('#```(json)?#i', '', $t);
    $s = strpos($t, '['); $e = strrpos($t, ']');
    if ($s !== false && $e !== false) {
        $arr = json_decode(substr($t, $s, $e - $s + 1), true);
        if (is_array($arr)) { $notes = $arr; }
    }
}

$clean = [];
foreach ($notes as $n) {
    $text = trim((string) ($n['text'] ?? ''));
    if ($text !== '') {
        $clean[] = ['label' => trim((string) ($n['label'] ?? '멘트')) ?: '멘트', 'text' => $text];
    }
}
if ($clean) { $_SESSION[$ck] = $clean; }

echo json_encode(['ok' => !empty($clean), 'notes' => $clean], JSON_UNESCAPED_UNICODE);
