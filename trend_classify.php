<?php
/**
 * trend_classify.php — 미분류 게시물을 AI(제미나이)가 7개 홍보유형으로 분류 (AJAX).
 *  닷홈 타임아웃을 피하려고 한 번에 12건씩만 처리 → 화면 JS가 끝날 때까지 반복 호출.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/trend_config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$cat = trim($_POST['category'] ?? '');
if (!isset($TREND_CATS[$cat])) { echo json_encode(['ok' => false, 'text' => '알 수 없는 업종']); exit; }
$ym  = trend_ym();
$pdo = db();

// 미분류 12건 집기.
$st = $pdo->prepare("SELECT id, caption FROM sns_trend_posts WHERE category = ? AND ym = ? AND ptype IS NULL LIMIT 12");
$st->execute([$cat, $ym]);
$rows = $st->fetchAll();

$remainSql = $pdo->prepare("SELECT COUNT(*) c FROM sns_trend_posts WHERE category = ? AND ym = ? AND ptype IS NULL");

if (!$rows) {
    $remainSql->execute([$cat, $ym]);
    echo json_encode(['ok' => true, 'done' => 0, 'remain' => 0]); exit;
}

// 캡션 목록 → 제미나이 분류 요청.
$list = '';
foreach ($rows as $i => $r) {
    $cap = mb_substr(trim((string) $r['caption']), 0, 200);
    if ($cap === '') { $cap = '(캡션 없음)'; }
    $list .= ($i + 1) . '. ' . str_replace("\n", ' ', $cap) . "\n";
}
$typesStr = implode(', ', $TREND_TYPES);

$prompt = <<<PROMPT
아래는 인스타그램 홍보 게시물 캡션 목록이야. 각 게시물의 홍보방법 유형을 다음 중 하나로 분류해줘.
유형: {$typesStr}

분류 기준: 이벤트형(추첨·참여 이벤트), 할인형(가격할인·쿠폰), 체험단형(체험단·협찬 모집/후기), 숏폼형(릴스·영상 중심 안내), 일상공유형(일상·분위기 공유), 신메뉴소개형(신제품·신메뉴 소개), 후기형(고객 후기·리뷰 인용), 기타(해당 없음).

[캡션 목록]
{$list}

[응답 형식 - 반드시 JSON]
{"types":[{"i":1,"type":"이벤트형"},{"i":2,"type":"일상공유형"}]}
PROMPT;

$payload = [
    'contents' => [[ 'parts' => [[ 'text' => $prompt ]] ]],
    'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 2000, 'responseMimeType' => 'application/json', 'thinkingConfig' => ['thinkingBudget' => 0]],
];
$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_MODEL . ':generateContent?key=' . GEMINI_API_KEY);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_TIMEOUT => 25,
]);
$res  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($res === false || $code !== 200) { echo json_encode(['ok' => false, 'text' => 'AI 분류 실패(코드 ' . $code . ')']); exit; }

$d = json_decode($res, true);
$text = trim($d['candidates'][0]['content']['parts'][0]['text'] ?? '');
$text = trim(preg_replace('/```(?:json)?/i', '', $text));
$parsed = json_decode($text, true);
if (!is_array($parsed)) {
    $a = strpos($text, '{'); $b = strrpos($text, '}');
    if ($a !== false && $b !== false && $b > $a) { $parsed = json_decode(substr($text, $a, $b - $a + 1), true); }
}

$up = $pdo->prepare('UPDATE sns_trend_posts SET ptype = ? WHERE id = ?');
$done = 0;
foreach (($parsed['types'] ?? []) as $t) {
    $idx  = (int) ($t['i'] ?? 0) - 1;
    $type = trim((string) ($t['type'] ?? ''));
    if (!isset($rows[$idx])) { continue; }
    if (!in_array($type, $TREND_TYPES, true)) { $type = '기타'; }
    $up->execute([$type, $rows[$idx]['id']]);
    $done++;
}
// AI가 일부 빼먹으면 남은 건 '기타'로 채워 무한루프 방지.
if ($done === 0) {
    foreach ($rows as $r) { $up->execute(['기타', $r['id']]); $done++; }
}

$remainSql->execute([$cat, $ym]);
$remain = (int) $remainSql->fetch()['c'];

echo json_encode(['ok' => true, 'done' => $done, 'remain' => $remain], JSON_UNESCAPED_UNICODE);
