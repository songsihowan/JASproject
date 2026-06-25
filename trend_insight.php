<?php
/**
 * trend_insight.php — 상위 20% vs 하위 20% 게시물의 공통점을 AI가 요약 (AJAX, 월·업종당 1회 캐시).
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/trend_config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$cat = trim($_POST['category'] ?? '');
if (!isset($TREND_CATS[$cat])) { echo json_encode(['ok' => false, 'text' => '알 수 없는 업종']); exit; }
$ym  = trend_ym();
$pdo = db();

// 캐시 확인.
$st = $pdo->prepare('SELECT insight FROM sns_trend_insights WHERE category = ? AND ym = ?');
$st->execute([$cat, $ym]);
$hit = $st->fetch();
if ($hit && trim((string) $hit['insight']) !== '') {
    echo json_encode(['ok' => true, 'insight' => $hit['insight']], JSON_UNESCAPED_UNICODE); exit;
}

// 상위/하위 20% 캡션 표본 (각 최대 12건).
$cnt = $pdo->prepare('SELECT COUNT(*) c FROM sns_trend_posts WHERE category = ? AND ym = ?');
$cnt->execute([$cat, $ym]);
$total = (int) $cnt->fetch()['c'];
if ($total < 20) { echo json_encode(['ok' => false, 'text' => '표본이 부족해요(20건 이상 필요). 먼저 수집해주세요.']); exit; }
$take = max(5, min(12, (int) floor($total * 0.2)));

$top = $pdo->prepare('SELECT caption, score FROM sns_trend_posts WHERE category = ? AND ym = ? ORDER BY score DESC LIMIT ' . $take);
$bot = $pdo->prepare('SELECT caption, score FROM sns_trend_posts WHERE category = ? AND ym = ? ORDER BY score ASC LIMIT ' . $take);
$top->execute([$cat, $ym]); $bot->execute([$cat, $ym]);

$mk = function (array $rows): string {
    $s = '';
    foreach ($rows as $i => $r) { $s .= ($i + 1) . '. ' . str_replace("\n", ' ', mb_substr(trim((string) $r['caption']), 0, 150)) . "\n"; }
    return $s;
};
$topList = $mk($top->fetchAll());
$botList = $mk($bot->fetchAll());

$prompt = <<<PROMPT
아래는 같은 업종({$cat}) 인스타 홍보 게시물 중 참여(좋아요·댓글)가 높았던 글과 낮았던 글의 캡션이야.

[참여 상위 게시물]
{$topList}

[참여 하위 게시물]
{$botList}

소상공인 사장님에게 알려줄 인사이트를 한국어로 정리해줘:
1) 상위 글의 공통점 2~3가지, 2) 하위 글의 공통점 1~2가지, 3) 바로 따라할 실행 팁 1가지.
전체 4줄 이내, 쉬운 말로.

[응답 형식 - 반드시 JSON]
{"insight":"…"}
PROMPT;

$payload = [
    'contents' => [[ 'parts' => [[ 'text' => $prompt ]] ]],
    'generationConfig' => ['temperature' => 0.4, 'maxOutputTokens' => 1500, 'responseMimeType' => 'application/json', 'thinkingConfig' => ['thinkingBudget' => 0]],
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
if ($res === false || $code !== 200) { echo json_encode(['ok' => false, 'text' => 'AI 요약 실패(코드 ' . $code . ')']); exit; }

$d = json_decode($res, true);
$text = trim($d['candidates'][0]['content']['parts'][0]['text'] ?? '');
$text = trim(preg_replace('/```(?:json)?/i', '', $text));
$parsed = json_decode($text, true);
$insight = trim((string) ($parsed['insight'] ?? ''));
if ($insight === '') { echo json_encode(['ok' => false, 'text' => '요약을 받지 못했어요.']); exit; }

$pdo->prepare('INSERT INTO sns_trend_insights (category, ym, insight) VALUES (?, ?, ?)
               ON CONFLICT (category, ym) DO UPDATE SET insight = EXCLUDED.insight')->execute([$cat, $ym, $insight]);

echo json_encode(['ok' => true, 'insight' => $insight], JSON_UNESCAPED_UNICODE);
