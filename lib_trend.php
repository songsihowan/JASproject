<?php
/**
 * lib_trend.php — 트렌드 수집 도구 (댓글 조회 + AI 긍부정 + AI 유형분류).
 *  ※ lib_meta.php(meta_http), config.php 가 먼저 로드돼 있어야 함.
 */

/**
 * 한 게시물의 댓글을 가져와 긍/부정을 AI로 판단.
 * 반환: ['total'=>수집된 댓글 수, 'positive'=>긍정 수]
 *  ※ 남의 게시물은 메타가 댓글을 일부만/안 줄 수 있음 → 그땐 total=0.
 */
function trend_comment_sentiment(string $mediaId, array $cred): array
{
    $g = 'https://graph.facebook.com/' . META_GRAPH_VER;
    [$ok, $d] = meta_http('GET', $g . '/' . $mediaId . '/comments', [
        'fields' => 'text', 'limit' => 30, 'access_token' => $cred['token'],
    ]);
    $texts = [];
    foreach (($d['data'] ?? []) as $c) {
        $t = trim((string) ($c['text'] ?? ''));
        if ($t !== '') { $texts[] = mb_substr($t, 0, 120); }
    }
    $total = count($texts);
    if ($total === 0) { return ['total' => 0, 'positive' => 0]; }

    // 댓글 묶음 → 제미나이 긍/부정 (호출 1번).
    $list = '';
    foreach ($texts as $i => $t) { $list .= ($i + 1) . '. ' . str_replace("\n", ' ', $t) . "\n"; }
    $prompt = "다음은 인스타 게시물의 댓글들이야. 각 댓글이 긍정(칭찬·호감·기대)인지 아닌지 판단해서, 긍정 댓글의 번호만 배열로 줘. 단순 이모지·태그·문의는 긍정 아님.\n\n[댓글]\n{$list}\n[응답형식 JSON]\n{\"positive\":[1,3,5]}";

    $payload = [
        'contents' => [[ 'parts' => [[ 'text' => $prompt ]] ]],
        'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 800, 'responseMimeType' => 'application/json', 'thinkingConfig' => ['thinkingBudget' => 0]],
    ];
    $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_MODEL . ':generateContent?key=' . GEMINI_API_KEY);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_TIMEOUT => 20]);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);

    $pos = 0;
    if ($res !== false && $code === 200) {
        $dd = json_decode($res, true);
        $txt = trim($dd['candidates'][0]['content']['parts'][0]['text'] ?? '');
        $txt = trim(preg_replace('/```(?:json)?/i', '', $txt));
        $pj = json_decode($txt, true);
        if (!is_array($pj)) { $a = strpos($txt, '{'); $b = strrpos($txt, '}'); if ($a !== false && $b !== false) { $pj = json_decode(substr($txt, $a, $b - $a + 1), true); } }
        $pos = is_array($pj['positive'] ?? null) ? count($pj['positive']) : 0;
        if ($pos > $total) { $pos = $total; }
    } else {
        // AI 실패 시: 보수적으로 0 (점수 부풀리지 않음). 댓글 수는 기록됨.
        $pos = 0;
    }
    return ['total' => $total, 'positive' => $pos];
}

/**
 * 캡션 묶음을 7개 홍보유형으로 분류. 반환: [캡션index => 유형]
 */
function trend_classify_captions(array $captions, array $types): array
{
    if (!$captions) { return []; }
    $list = '';
    foreach ($captions as $i => $c) {
        $c = mb_substr(trim((string) $c), 0, 180); if ($c === '') { $c = '(캡션 없음)'; }
        $list .= ($i + 1) . '. ' . str_replace("\n", ' ', $c) . "\n";
    }
    $typesStr = implode(', ', $types);
    $prompt = "아래 인스타 홍보 캡션들을 다음 유형 중 하나로 분류해줘.\n유형: {$typesStr}\n\n[캡션]\n{$list}\n[응답형식 JSON]\n{\"types\":[{\"i\":1,\"type\":\"이벤트형\"}]}";

    $payload = [
        'contents' => [[ 'parts' => [[ 'text' => $prompt ]] ]],
        'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 1500, 'responseMimeType' => 'application/json', 'thinkingConfig' => ['thinkingBudget' => 0]],
    ];
    $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_MODEL . ':generateContent?key=' . GEMINI_API_KEY);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_TIMEOUT => 25]);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $out = [];
    if ($res !== false && $code === 200) {
        $dd = json_decode($res, true);
        $txt = trim($dd['candidates'][0]['content']['parts'][0]['text'] ?? '');
        $txt = trim(preg_replace('/```(?:json)?/i', '', $txt));
        $pj = json_decode($txt, true);
        if (!is_array($pj)) { $a = strpos($txt, '{'); $b = strrpos($txt, '}'); if ($a !== false && $b !== false) { $pj = json_decode(substr($txt, $a, $b - $a + 1), true); } }
        foreach (($pj['types'] ?? []) as $t) {
            $idx = (int) ($t['i'] ?? 0) - 1;
            $ty  = trim((string) ($t['type'] ?? ''));
            if (!in_array($ty, $types, true)) { $ty = '기타'; }
            $out[$idx] = $ty;
        }
    }
    return $out;
}
