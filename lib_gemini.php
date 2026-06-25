<?php
/**
 * lib_gemini.php — 제미나이 호출 공용 함수
 * 왜: 여러 화면이 같은 제미나이 호출 로직을 재사용하기 위해.
 */
require_once __DIR__ . '/config.php';

// 지시문을 보내 JSON 응답(배열)을 받음. 실패 시 null.
function gemini_json(string $instruction, int $maxTokens = 2000): ?array
{
    $payload = [
        'contents' => [[ 'parts' => [[ 'text' => $instruction ]] ]],
        'generationConfig' => [
            'temperature'      => 0.6,
            'maxOutputTokens'  => $maxTokens,
            'responseMimeType' => 'application/json',
            'thinkingConfig'   => ['thinkingBudget' => 0],
        ],
    ];
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_MODEL . ':generateContent?key=' . GEMINI_API_KEY;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_TIMEOUT        => 30,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($res === false || $code !== 200) { return null; }

    $d = json_decode($res, true);
    $t = trim($d['candidates'][0]['content']['parts'][0]['text'] ?? '');
    $t = trim(preg_replace('/```(?:json)?/i', '', $t));
    $p = json_decode($t, true);
    if (!is_array($p)) {
        $a = strpos($t, '{'); $b = strrpos($t, '}');
        if ($a !== false && $b !== false && $b > $a) { $p = json_decode(substr($t, $a, $b - $a + 1), true); }
    }
    return is_array($p) ? $p : null;
}
