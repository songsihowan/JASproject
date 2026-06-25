<?php
/**
 * lib_gen.php — 사진 한 장 → 캡션 + 카드(서버 합성) 생성 "공용" 함수.
 *
 * 왜: 오토파일럿은 워커(명령줄)에서 돌기 때문에, 세션/웹에 의존하지 않는 생성 함수가 필요하다.
 *     Gemini 호출 도우미를 자체로 갖고(이름 충돌 방지 ap_ 접두), 카드 합성은 lib_card.php를 쓴다.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_card.php';

function ap_gemini_text(string $prompt): string
{
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') { return ''; }
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . GEMINI_API_KEY;
    $payload = ['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['temperature' => 0.8]];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 40,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($raw === false || $code >= 300) { return ''; }
    $d = json_decode($raw, true);
    return trim((string) ($d['candidates'][0]['content']['parts'][0]['text'] ?? ''));
}

function ap_gemini_vision(string $prompt, string $bytes, string $mime): string
{
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') { return ''; }
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . GEMINI_API_KEY;
    $payload = ['contents' => [['parts' => [
        ['text' => $prompt],
        ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($bytes)]],
    ]]]];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 50,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($raw === false || $code >= 300) { return ''; }
    $d = json_decode($raw, true);
    return trim((string) ($d['candidates'][0]['content']['parts'][0]['text'] ?? ''));
}

/** 글자 없는 AI 이미지를 만들어 bytes로 돌려준다(실패 시 ''). */
function ap_ai_image(string $topic): string
{
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') { return ''; }
    $prompt = "다음 소재에 어울리는 고품질 사진 한 장을 만들어줘. 이미지 안에 글자나 텍스트는 절대 넣지 말고, 분위기를 사진처럼 시각적으로만 표현해.\n[소재] " . $topic;
    $payload = ['contents' => [['parts' => [['text' => $prompt]]]]];
    $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent?key=' . GEMINI_API_KEY);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 90, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE)]);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($res === false || $code !== 200) { return ''; }
    $d = json_decode($res, true);
    foreach (($d['candidates'][0]['content']['parts'] ?? []) as $part) {
        if (isset($part['inlineData']['data'])) { return (string) base64_decode($part['inlineData']['data']); }
    }
    return '';
}

/** 3단계 검수: 카드 이미지 + 글이 이 가게(업종)에 맞고 서로 일치하는지 확인. ['ok'=>bool,'reason'=>string] */
function ap_verify_post(string $cardBytes, string $caption, array $prof): array
{
    $store = $prof['store_name'] ?? ''; $biz = $prof['biz_type'] ?? '';
    $q = "첨부 이미지는 '" . $biz . ($store !== '' ? ' / ' . $store : '') . "'의 SNS 홍보 카드다. 아래 글과 함께 검수해줘.\n"
       . "① 이미지·글이 이 업종·가게에 어울리나? ② 이미지와 글 내용이 서로 일치하나? ③ 사실과 다르거나 엉뚱·과장된 내용은 없나?\n"
       . "셋 다 괜찮으면 정확히 'OK', 하나라도 문제면 'BAD: 짧은 이유' 형식으로만 답해라.\n\n[글]\n" . mb_substr($caption, 0, 300);
    $v = ap_gemini_vision($q, $cardBytes, 'image/jpeg');
    $ok = ($v !== '' && stripos($v, 'BAD') === false);
    return ['ok' => $ok, 'reason' => $ok ? '' : trim($v)];
}

/**
 * 사진(또는 AI 이미지) → 캡션 + 카드. $prof = ['store_name','biz_type','tone','intro'].
 * $photoFull 가 빈 문자열이고 $allowAI=true 면 AI가 이미지를 직접 생성한다.
 * 반환: ['ok'=>bool, 'caption'=>string, 'card_rel'=>상대경로, 'error'=>string]
 */
function ap_generate_post(string $photoFull, array $prof, string $styleKey, string $uploadsDir, string $focus = 'mix', bool $allowAI = false): array
{
    $biz   = $prof['biz_type'] ?? '기타';
    $store = $prof['store_name'] ?? '';
    $tone  = $prof['tone'] ?? '깔끔';

    // 강조 포인트(앵글) — 매일 다른 각도로.
    $angles = [
        '신메뉴·오늘의 추천 강조', '가게 분위기·공간 강조', '혜택·이벤트 안내',
        '감성·일상 이야기', '단골·재방문 유도', '신선한 재료·정성 강조', '날씨·계절에 맞춘 인사',
    ];
    $focusSets = [
        'menu'  => ['신메뉴·오늘의 추천 강조', '신선한 재료·정성 강조', '오늘의 추천 메뉴'],
        'mood'  => ['가게 분위기·공간 강조', '감성·일상 이야기', '날씨·계절에 맞춘 인사'],
        'story' => ['감성·일상 이야기', '단골·재방문 유도', '감사·인사'],
    ];
    $pool = $focusSets[$focus] ?? $angles;
    $angle = $pool[array_rand($pool)];

    // 이미지 확보: 사진 있으면 사진(분석), 없고 AI 허용이면 AI 생성.
    $bytes = ''; $mime = 'image/jpeg';
    if ($photoFull !== '' && is_file($photoFull)) {
        $bytes = (string) file_get_contents($photoFull);
        $mime  = (strncmp($bytes, "\x89PNG", 4) === 0) ? 'image/png' : 'image/jpeg';
        $a = ap_gemini_vision("이 사진을 보고 SNS 홍보에 쓸 핵심을 한국어로 2~3줄로. 무엇이 찍혔는지·분위기·강조 포인트만.\n[업종] " . $biz . ($store !== '' ? " / [가게] " . $store : ''), $bytes, $mime);
        if ($a === '') { $a = ($store !== '' ? $store . ' ' : '') . $biz . ' 사진'; }
    } elseif ($allowAI) {
        $bytes = ap_ai_image(($store !== '' ? $store . ' ' : '') . $biz . ' 홍보 이미지, ' . $angle);
        if ($bytes === '') { return ['ok' => false, 'error' => 'AI 이미지 생성 실패']; }
        $mime = 'image/png';
        $a = $biz . ($store !== '' ? ' / ' . $store : '') . ' — ' . $angle;
    } else {
        return ['ok' => false, 'error' => '사진 없음(AI 생성 꺼짐)'];
    }

    // 캡션(게시물 본문).
    $caption = ap_gemini_text(
        "아래 자료로 인스타그램·페이스북 홍보 글 1개를 한국어로 써줘.\n"
        . "(1) 첫 줄 후킹 (2) 본문 2~4줄 친근하게 (3) 해시태그 4~6개 (4) 과장·허위 금지 (5) 이모지 1~3개.\n"
        . "(6) 머리말·설명·인사 없이 '홍보 글 본문만' 출력. '네 ~ 작성해 드립니다' 같은 문장이나 '---' 절대 금지.\n"
        . "[이번 글의 강조 포인트] " . $angle . " — 매번 다른 각도로 써서 매일 똑같지 않게.\n"
        . "[업종] " . $biz . ($store !== '' ? "\n[가게] " . $store : '') . "\n[톤] " . $tone . "\n\n" . $a
    );
    $caption = card_clean_caption($caption);
    if ($caption === '') { $caption = ($store !== '' ? $store . ' ' : '') . '오늘의 추천'; }

    // 3) 카드 헤드라인/보조문구.
    $headline = ''; $sub = '';
    $hj = ap_gemini_text(
        "홍보 카드에 큼직하게 넣을 짧은 문구. 반드시 JSON 한 개로만: {\"headline\":\"(최대 14자, 이모지 금지)\",\"sub\":\"(최대 22자, 없으면 빈칸, 이모지 금지)\"}\n"
        . "[가게] " . $store . " / [업종] " . $biz . " / [톤] " . $tone . "\n[글] " . mb_substr($caption, 0, 160)
    );
    $hj = preg_replace('#```(json)?#i', '', $hj);
    $s = strpos($hj, '{'); $e = strrpos($hj, '}');
    if ($s !== false && $e !== false) {
        $o = json_decode(substr($hj, $s, $e - $s + 1), true);
        if (is_array($o)) { $headline = trim((string) ($o['headline'] ?? '')); $sub = trim((string) ($o['sub'] ?? '')); }
    }
    if ($headline === '') { $headline = $store !== '' ? $store : '오늘의 추천'; }

    // 4) 카드 합성(서버가 한글 얹음 — 안 깨짐).
    $r = make_card_image($bytes, $headline, $sub, $styleKey, $store);
    if (!$r['ok']) {
        return ['ok' => true, 'caption' => $caption, 'card_rel' => '', 'verified' => false, 'reason' => '카드 합성 실패', 'error' => $r['error'] ?? ''];
    }

    // 5) 3단계 검수(이미지·가게·글 일치 확인).
    $verify = ap_verify_post($r['bytes'], $caption, $prof);

    if (!is_dir($uploadsDir)) { @mkdir($uploadsDir, 0755, true); }
    $name = 'card_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.jpg';
    @file_put_contents($uploadsDir . '/' . $name, $r['bytes']);
    @chmod($uploadsDir . '/' . $name, 0644);

    return ['ok' => true, 'caption' => $caption, 'card_rel' => 'uploads/' . $name, 'verified' => $verify['ok'], 'reason' => $verify['reason'], 'error' => ''];
}
