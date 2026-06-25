<?php
/**
 * lib_card.php — 사진에 "서버가 직접" 한글 글자를 얹어 카드 이미지를 만든다.
 *
 * 왜: AI 이미지 생성기는 한글을 깨뜨리지만, 서버가 폰트(나눔고딕)로 찍으면 절대 안 깨진다.
 * 흐름: 사진을 4:5로 꽉 채워 크롭 → 아래쪽 어두운 띠(글자 가독성) → 헤드라인+보조문구를 폰트로 합성.
 *
 * make_card_image(사진bytes, 헤드라인, 보조문구, 스타일키, 가게명) → ['ok'=>, 'bytes'=>JPEG, 'error'=>]
 */

/** 폰트 경로(굵게 우선/일반). 없으면 ''. */
function card_font(bool $bold = false): string
{
    $cand = $bold
        ? [__DIR__ . '/fonts/NanumGothicBold.ttf', __DIR__ . '/fonts/NanumGothic.ttf']
        : [__DIR__ . '/fonts/NanumGothic.ttf', __DIR__ . '/fonts/NanumGothicBold.ttf'];
    foreach ($cand as $f) { if (is_file($f)) { return $f; } }
    return '';
}

/** 이모지/그림문자 제거(폰트가 못 그려서 네모로 나오는 것 방지). */
function card_clean_text(string $t): string
{
    $t = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2190}-\x{21FF}\x{2B00}-\x{2BFF}\x{FE00}-\x{FE0F}\x{2122}\x{20E3}]/u', '', $t);
    return trim(preg_replace('/\s+/u', ' ', (string) $t));
}

/** 글자 픽셀 너비. */
function card_text_w(string $font, float $size, string $t): int
{
    $b = imagettfbbox($size, 0, $font, $t);
    return (int) abs($b[2] - $b[0]);
}

/** maxW(px)에 맞게 줄바꿈(글자 단위 — 한글에 안전). */
function card_wrap(string $font, float $size, string $text, int $maxW): array
{
    $text = trim($text);
    if ($text === '') { return []; }
    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $lines = []; $cur = '';
    foreach ($chars as $ch) {
        $try = $cur . $ch;
        if (card_text_w($font, $size, $try) > $maxW && $cur !== '') {
            $lines[] = $cur; $cur = ($ch === ' ') ? '' : $ch;
        } else {
            $cur = $try;
        }
    }
    if (trim($cur) !== '') { $lines[] = $cur; }
    return $lines;
}

/** 스타일별 색(띠 색, 포인트색). */
function card_style_colors(string $key): array
{
    switch ($key) {
        case 'warm':   return ['accent' => [255, 178, 70]];
        case 'pop':    return ['accent' => [255, 90, 140]];
        case 'sale':   return ['accent' => [255, 210, 80]];
        case 'luxury': return ['accent' => [210, 180, 120]];
        default:       return ['accent' => [120, 180, 255]]; // clean
    }
}

/** AI 글에서 "네, ~작성해 드립니다 ---" 같은 머리말·설명을 떼고 홍보 본문만 남긴다. */
function card_clean_caption(string $t): string
{
    $t = trim($t);
    if ($t === '') { return ''; }
    $t = preg_replace('/```[a-zA-Z]*\n?|```/', '', $t);   // 코드펜스 제거
    // "---" 구분선 앞이 머리말이면 뒷부분만.
    if (strpos($t, '---') !== false) {
        $parts = explode('---', $t);
        $head = trim($parts[0]);
        if ($head === '' || preg_match('/(작성|드립니다|만들었|바탕으로|요청|아래|다음)/u', $head)) {
            array_shift($parts);
            $t = trim(implode('---', $parts));
        }
    }
    // 첫 줄이 인사·안내 머리말이면 제거(여러 줄까지).
    $lines = preg_split('/\r?\n/', $t);
    while (count($lines) > 1 && preg_match('/^(네|예|알겠습니다|좋아요|물론|안녕하세요)[,!.\s]?.*(작성|드립니다|만들었|준비했|도와|아래|바탕)/u', trim($lines[0]))) {
        array_shift($lines);
    }
    $t = implode("\n", $lines);
    return trim($t, " \t\n\r-");
}

function make_card_image(string $photoBytes, string $headline, string $sub, string $styleKey = 'clean', string $store = ''): array
{
    if (!function_exists('imagettftext')) { return ['ok' => false, 'error' => 'FreeType 없음']; }
    $fb = card_font(true); $fr = card_font(false);
    if ($fb === '') { return ['ok' => false, 'error' => '한글 폰트 없음 (app/fonts/NanumGothic.ttf)']; }
    if ($fr === '') { $fr = $fb; }

    $headline = card_clean_text($headline);
    $sub      = card_clean_text($sub);
    $store    = card_clean_text($store);
    if ($headline === '' && $sub === '') { $headline = $store !== '' ? $store : '오늘의 소식'; }

    $src = @imagecreatefromstring($photoBytes);
    if ($src === false) { return ['ok' => false, 'error' => '사진을 열 수 없음']; }

    $W = 1080; $H = 1350;
    $sw = imagesx($src); $sh = imagesy($src);
    $tr = $W / $H; $r = ($sh > 0) ? $sw / $sh : $tr;
    if ($r >= $tr) { $cropH = $sh; $cropW = (int) round($sh * $tr); $cx = (int) round(($sw - $cropW) / 2); $cy = 0; }
    else           { $cropW = $sw; $cropH = (int) round($sw / $tr); $cx = 0; $cy = (int) round(($sh - $cropH) / 2); }

    $cv = imagecreatetruecolor($W, $H);
    imagecopyresampled($cv, $src, 0, 0, $cx, $cy, $W, $H, $cropW, $cropH);
    imagedestroy($src);

    // 아래쪽 어두운 띠(아래로 갈수록 진하게) — 글자 가독성.
    imagealphablending($cv, true);
    $bandTop = (int) round($H * 0.50);
    for ($y = $bandTop; $y < $H; $y++) {
        $t = ($y - $bandTop) / max(1, ($H - $bandTop));
        $op = (int) round(25 + 80 * $t);          // 0..127 (불투명도)
        $col = imagecolorallocatealpha($cv, 0, 0, 0, 127 - $op);
        imageline($cv, 0, $y, $W, $y, $col);
    }

    $col = card_style_colors($styleKey);
    $white  = imagecolorallocate($cv, 255, 255, 255);
    $subc   = imagecolorallocate($cv, 226, 233, 243);
    $acc    = imagecolorallocate($cv, $col['accent'][0], $col['accent'][1], $col['accent'][2]);
    $shadow = imagecolorallocatealpha($cv, 0, 0, 0, 35);

    $pad = 74; $maxW = $W - 2 * $pad;

    // 헤드라인 크기 자동 축소(2줄 이내 목표).
    $hsize = 80;
    $hlines = card_wrap($fb, $hsize, $headline, $maxW);
    while (count($hlines) > 2 && $hsize > 46) { $hsize -= 6; $hlines = card_wrap($fb, $hsize, $headline, $maxW); }
    if (count($hlines) > 3) { $hlines = array_slice($hlines, 0, 3); }
    $hLineH = (int) round($hsize * 1.30);

    $ssize = 38;
    $slines = $sub !== '' ? card_wrap($fr, $ssize, $sub, $maxW) : [];
    if (count($slines) > 2) { $slines = array_slice($slines, 0, 2); }
    $sLineH = (int) round($ssize * 1.34);

    $gap = $slines ? 20 : 0;
    $blockH = count($hlines) * $hLineH + count($slines) * $sLineH + $gap;
    $bottomMargin = 100;
    $startY = $H - $bottomMargin - $blockH;

    // 포인트 바.
    imagefilledrectangle($cv, $pad, $startY - 30, $pad + 66, $startY - 20, $acc);

    // 헤드라인.
    $y = $startY;
    foreach ($hlines as $ln) {
        $y += $hLineH;
        imagettftext($cv, $hsize, 0, $pad + 2, $y + 2, $shadow, $fb, $ln);
        imagettftext($cv, $hsize, 0, $pad, $y, $white, $fb, $ln);
    }
    // 보조문구.
    if ($slines) {
        $y += $gap;
        foreach ($slines as $ln) {
            $y += $sLineH;
            imagettftext($cv, $ssize, 0, $pad + 1, $y + 1, $shadow, $fr, $ln);
            imagettftext($cv, $ssize, 0, $pad, $y, $subc, $fr, $ln);
        }
    }

    // 가게명(상단 반투명 라벨).
    if ($store !== '') {
        $tsz = 33;
        $tw = card_text_w($fr, $tsz, $store);
        $pill = imagecolorallocatealpha($cv, 0, 0, 0, 60);
        imagefilledrectangle($cv, $pad, 56, $pad + $tw + 44, 56 + 56, $pill);
        imagettftext($cv, $tsz, 0, $pad + 22, 56 + 38, $white, $fr, $store);
    }

    ob_start();
    imagejpeg($cv, null, 90);
    $out = ob_get_clean();
    imagedestroy($cv);

    if (!$out) { return ['ok' => false, 'error' => 'JPEG 생성 실패']; }
    return ['ok' => true, 'bytes' => $out];
}
