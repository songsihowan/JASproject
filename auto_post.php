<?php
/**
 * auto_post.php - 사진 1~3장으로 카드+멘트를 만들어 "미리보기"를 보여준다(아직 저장 안 함).
 *
 * 흐름:
 *   - auto.php에서 사진/멘트/플랫폼/스타일/시간/반복을 받아
 *   - 각 사진 분석 -> 게시글(멘트 반영) -> 사진마다 카드 생성 -> 글자 검사
 *   - 결과를 "미리보기" 화면으로 보여줌:
 *        [이대로 예약] -> auto_confirm.php (예약 저장)
 *        [다시 만들기] -> auto_post.php 재호출(저장해 둔 원본으로 다시 생성, 재업로드 불필요)
 *
 * 저장(예약)은 auto_confirm.php가 한다. 발행은 cron.php가 시간 맞춰.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/lib_channels.php';
require_once __DIR__ . '/lib_card.php';   // 카드 합성 + card_clean_caption(머리말 제거)

require_login();
$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }
$uid = (int) $_SESSION['user_id'];

function finish(string $kind, string $msg): void
{
    $_SESSION['flash'] = $kind . ':' . $msg;
    header('Location: posts.php');
    exit;
}

/* ----- 꾸미기 스타일 ----- */
function style_text(string $key): string
{
    $m = [
        'clean'  => '깔끔하고 미니멀한 디자인. 여백을 넉넉히, 색은 한두 가지만, 단정한 고딕 서체.',
        'warm'   => '감성적이고 따뜻한 분위기. 부드러운 색감, 은은한 그라데이션, 손글씨 느낌의 포인트.',
        'pop'    => '발랄하고 생기있는 팝 스타일. 밝고 대비 강한 색, 굵고 큰 서체, 경쾌한 느낌.',
        'sale'   => '강렬한 프로모션/세일 느낌. 큰 강조 문구와 배지, 눈에 확 띄는 포인트 컬러.',
        'luxury' => '고급스러운 럭셔리 톤. 어두운 배경에 골드/화이트 포인트, 세리프 서체, 절제된 여백.',
    ];
    return $m[$key] ?? $m['clean'];
}

/* ----- Gemini 도우미 ----- */
function gemini_text(string $prompt): string
{
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . GEMINI_API_KEY;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]),
        CURLOPT_TIMEOUT => 60,
    ]);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200) { return ''; }
    $d = json_decode((string) $res, true); $out = '';
    foreach (($d['candidates'][0]['content']['parts'] ?? []) as $part) { if (isset($part['text'])) { $out .= $part['text']; } }
    return trim($out);
}

function gemini_vision(string $prompt, string $imgBytes, string $mime): string
{
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . GEMINI_API_KEY;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [
            ['text' => $prompt],
            ['inlineData' => ['mimeType' => $mime, 'data' => base64_encode($imgBytes)]],
        ]]]]),
        CURLOPT_TIMEOUT => 60,
    ]);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200) { return ''; }
    $d = json_decode((string) $res, true); $out = '';
    foreach (($d['candidates'][0]['content']['parts'] ?? []) as $part) { if (isset($part['text'])) { $out .= $part['text']; } }
    return trim($out);
}

function gemini_make_card(string $copySource, string $imgBytes, string $imgMime, array $p, string $styleText): array
{
    $biz = $p['biz_type'] ?? '기타'; $store = $p['store_name'] ?? ''; $tone = $p['default_tone'] ?? '깔끔';
    $prompt = "너는 SNS 카드뉴스 디자인 디렉터다. 첨부한 사진을 바로 게시할 수 있는 '완성형 카드뉴스' 1장으로 만들어줘. 규격 1080x1350(4:5) 세로형.\n\n"
        . "[최우선 규칙 - 원본 보존]\n"
        . "- 첨부한 사진이 대표 이미지다. 피사체.구도.색감.질감을 그대로 유지하고, 새로운 사물이나 배경을 만들어 넣지 마라.\n"
        . "- 허용 작업: 4:5 크롭/리사이즈, 글자(카피) 얹기, 가독성을 위한 반투명 오버레이.\n\n"
        . "[꾸미기 스타일]\n- " . $styleText . "\n\n"
        . "[디자인 판단]\n"
        . "- 글자 위치: 주인공(음식.인물.제품)을 가리지 않는 빈 공간을 골라라.\n"
        . "- 한 장에 하나의 메시지: 후킹 메인 카피 1줄 + 짧은 서브 카피 1줄. 텍스트 점유율 40% 이하.\n"
        . "- 글자는 모두 정확한 한국어로, 오탈자 없이 크고 선명하게. 자음/모음이 분리되거나 깨진 글자가 한 글자도 없어야 한다.\n\n"
        . "[업종] " . $biz . ($store !== '' ? "\n[가게 이름] " . $store : '') . "\n[톤앤매너] " . $tone
        . "\n\n[이 사진의 카피 소재]\n" . mb_substr($copySource, 0, 400);

    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent?key=' . GEMINI_API_KEY;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [
            ['text' => $prompt],
            ['inlineData' => ['mimeType' => $imgMime, 'data' => base64_encode($imgBytes)]],
        ]]]]),
        CURLOPT_TIMEOUT => 90,
    ]);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200) {
        $ed = json_decode((string) $res, true);
        return ['ok' => false, 'bytes' => '', 'mime' => '', 'error' => '카드 생성 실패: ' . mb_substr($ed['error']['message'] ?? ('코드 ' . $code), 0, 160)];
    }
    $d = json_decode((string) $res, true);
    foreach (($d['candidates'][0]['content']['parts'] ?? []) as $part) {
        if (isset($part['inlineData']['data'])) {
            return ['ok' => true, 'bytes' => base64_decode($part['inlineData']['data']),
                    'mime' => $part['inlineData']['mimeType'] ?? 'image/png', 'error' => ''];
        }
    }
    return ['ok' => false, 'bytes' => '', 'mime' => '', 'error' => '카드 이미지를 받지 못했어요.'];
}

function card_text_is_clean(string $cardBytes, string $cardMime): bool
{
    $q = "이 이미지는 SNS에 올릴 한국어 카드뉴스다. 이미지 안의 '글자'만 평가해라.\n"
       . "- 한글 자음/모음이 분리되거나 깨진 글자가 있는가?\n- 의미 없는 글자나 명백한 오탈자가 있는가?\n- 글자가 잘려서 읽을 수 없는가?\n"
       . "하나라도 해당하면 정확히 'BAD', 모두 정상이면 정확히 'OK'라고만 답해라. 다른 말 금지.";
    $v = gemini_vision($q, $cardBytes, $cardMime);
    if ($v === '') { return true; }
    return stripos($v, 'BAD') === false;
}

/* ----- 0) 입력 ----- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { finish('err', '잘못된 접근이에요.'); }
if (empty($_POST) && empty($_FILES)) {
    finish('err', '사진 용량이 서버 허용 한도(현재 8MB)를 넘었어요. 사진을 줄이거나 서버 한도를 올린 뒤 다시 시도해 주세요.');
}

$allowedP = ['instagram', 'facebook', 'threads', 'band'];
$targets = array_values(array_intersect((array) ($_POST['targets'] ?? []), $allowedP));
if (!$targets) { finish('err', '발행할 플랫폼을 하나 이상 선택해 주세요.'); }

$date = trim($_POST['sched_date'] ?? '');
$time = trim($_POST['sched_time'] ?? '');
$ts   = strtotime($date . ' ' . $time);
if ($date === '' || $time === '' || $ts === false) { finish('err', '발행 날짜와 시간을 정해주세요.'); }
if ($ts < time() - 120) { finish('err', '발행 시간이 이미 지났어요. 미래 시간으로 정해주세요.'); }

$repeat = $_POST['repeat_rule'] ?? 'none';
if (!in_array($repeat, ['none', 'daily', 'weekly'], true)) { $repeat = 'none'; }

$styleKey = $_POST['style'] ?? 'clean';
$styleTxt = style_text($styleKey);

$note      = trim($_POST['note'] ?? '');
$noteRaw   = !empty($_POST['note_raw']);
$promoType = trim($_POST['promo_type'] ?? '');

$dir = __DIR__ . '/uploads';
if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
if (!is_dir($dir) || !is_writable($dir)) { finish('err', 'uploads 폴더에 쓸 수 없어요(권한 확인).'); }

/* ----- 사진 모으기: 새 업로드(photos[]) 또는 재생성용 원본(orig[]) ----- */
$photos = [];   // [['bytes','mime','orig'=>상대경로], ...]

if (!empty($_FILES['photos']) && is_array($_FILES['photos']['name'])) {
    $names = $_FILES['photos']['name'];
    for ($i = 0; $i < count($names); $i++) {
        if (count($photos) >= 3) { break; }
        $err = $_FILES['photos']['error'][$i];
        if ($err === UPLOAD_ERR_NO_FILE) { continue; }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) { finish('err', '사진이 서버 허용 용량(8MB)을 넘었어요. 더 작은 사진으로 올려주세요.'); }
        if ($err !== UPLOAD_ERR_OK) { finish('err', '사진 업로드에 실패했어요(코드 ' . $err . ').'); }
        $ext = strtolower(pathinfo($names[$i], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) { finish('err', '사진은 jpg.png.webp만 돼요.'); }
        $bytes = (string) file_get_contents($_FILES['photos']['tmp_name'][$i]);
        $mime  = (strncmp($bytes, "\x89PNG", 4) === 0) ? 'image/png' : 'image/jpeg';
        $on = 'orig_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
        @file_put_contents($dir . '/' . $on, $bytes);
        $photos[] = ['bytes' => $bytes, 'mime' => $mime, 'orig' => 'uploads/' . $on];
    }
} elseif (!empty($_POST['orig']) && is_array($_POST['orig'])) {
    // 재생성: 저장해 둔 원본에서 다시.
    foreach ($_POST['orig'] as $o) {
        if (count($photos) >= 3) { break; }
        $rel = 'uploads/' . basename((string) $o);     // 경로 조작 방지
        $full = __DIR__ . '/' . $rel;
        if (!is_file($full)) { continue; }
        $bytes = (string) file_get_contents($full);
        $mime  = (strncmp($bytes, "\x89PNG", 4) === 0) ? 'image/png' : 'image/jpeg';
        $photos[] = ['bytes' => $bytes, 'mime' => $mime, 'orig' => $rel];
    }
}
if (!$photos) { finish('err', '사진을 한 장 이상 올려주세요.'); }

$biz = $p['biz_type'] ?? '기타'; $store = $p['store_name'] ?? ''; $tone = $p['default_tone'] ?? '깔끔';

/* ----- 1) 각 사진 분석 ----- */
$analyses = [];
foreach ($photos as $ph) {
    $a = gemini_vision(
        "이 사진을 보고 SNS 홍보에 쓸 핵심을 한국어로 2~3줄로. 무엇이 찍혔는지.분위기.강조 포인트만.\n[업종] " . $biz . ($store !== '' ? " / [가게] " . $store : ''),
        $ph['bytes'], $ph['mime']
    );
    $analyses[] = ($a !== '') ? $a : (($store !== '' ? $store . ' ' : '') . $biz . ' 사진');
}

/* ----- 2) 게시물 캡션(멘트 반영) ----- */
$joined = '';
foreach ($analyses as $k => $a) { $joined .= '[사진' . ($k + 1) . "]\n" . $a . "\n\n"; }
$cntTxt = count($photos) >= 2 ? (count($photos) . '장 묶음(캐러셀) 게시물') : '단일 사진 게시물';
if ($note !== '' && $noteRaw) {
    $caption = $note;
} else {
    $typeLine = ($promoType !== '') ? ("\n[이 홍보의 목적/유형 - 이 목적에 딱 맞게 작성]\n" . $promoType . "\n") : '';
    $noteLine = ($note !== '') ? ("\n[사장님이 꼭 넣고 싶은 멘트 - 핵심 메시지로 반드시 자연스럽게 반영]\n" . $note . "\n") : '';
    $caption = gemini_text(
        "아래 사진 분석들을 바탕으로 인스타그램.페이스북 홍보 글 1개를 한국어로 써줘(" . $cntTxt . ").\n"
        . "(1) 첫 줄 후킹 (2) 본문 2~4줄 친근하게 (3) 해시태그 4~6개 (4) 과장.허위 금지 (5) 이모지 1~3개.\n"
        . "(6) 머리말·설명·인사 없이 '홍보 글 본문만' 출력. '네 ~ 작성해 드립니다' 같은 문장이나 '---' 절대 금지.\n"
        . "[업종] " . $biz . ($store !== '' ? "\n[가게] " . $store : '') . "\n[톤] " . $tone . $typeLine . $noteLine . "\n\n" . $joined
    );
    if ($caption === '' && $note !== '') { $caption = $note; }
}
if ($caption === '') { finish('err', 'AI 글 작성에 실패했어요. 멘트를 적어주시거나 잠시 후 다시 시도해 주세요.'); }
$caption = card_clean_caption($caption);

/* ----- 3) 카드용 짧은 헤드라인/보조문구 (서버가 사진에 얹을 글자) ----- */
$headline = ''; $sub = '';
$hj = gemini_text(
    "아래 정보로 홍보 카드(이미지)에 큼직하게 넣을 짧은 문구를 만들어줘.\n"
    . "반드시 JSON 한 개로만: {\"headline\":\"(최대 14자, 눈길 끄는 핵심. 이모지 금지)\",\"sub\":\"(최대 22자 보조설명, 없으면 빈칸. 이모지 금지)\"}\n"
    . "[가게] " . $store . " / [업종] " . $biz . " / [톤] " . $tone . "\n"
    . ($promoType !== '' ? "[홍보 유형] " . $promoType . "\n" : '')
    . ($note !== '' ? "[사장님 멘트] " . $note . "\n" : '')
    . "[홍보글 참고] " . mb_substr($caption, 0, 180)
);
$hj = preg_replace('#```(json)?#i', '', (string) $hj);
$js = strpos($hj, '{'); $je = strrpos($hj, '}');
if ($js !== false && $je !== false) {
    $obj = json_decode(substr($hj, $js, $je - $js + 1), true);
    if (is_array($obj)) { $headline = trim((string) ($obj['headline'] ?? '')); $sub = trim((string) ($obj['sub'] ?? '')); }
}
if ($headline === '') {
    $firstLine = trim(explode("\n", $note)[0] ?? '');
    $headline = $firstLine !== '' ? mb_substr($firstLine, 0, 16) : ($store !== '' ? $store : '오늘의 추천');
}

/* ----- 4) 카드 생성: 서버가 사진에 한글을 "직접" 얹음(절대 안 깨짐) ----- */
require_once __DIR__ . '/lib_card.php';
$cardPaths = []; $origPaths = []; $skipped = 0;
foreach ($photos as $idx => $ph) {
    $origPaths[] = $ph['orig'];
    $r = make_card_image($ph['bytes'], $headline, $sub, $styleKey, $store);
    if (!$r['ok']) {
        // 합성 실패(예: webp 미지원) → 원본 사진을 그대로 사용(글은 캡션에).
        $cardPaths[] = $ph['orig'];
        continue;
    }
    $name = 'card_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.jpg';
    file_put_contents($dir . '/' . $name, $r['bytes']);
    $cardPaths[] = 'uploads/' . $name;
    try { require_once __DIR__ . '/db.php'; db()->prepare('INSERT INTO sns_images (user_id, path, source) VALUES (:u,:p,:s)')->execute([':u' => $uid, ':p' => 'uploads/' . $name, ':s' => 'auto_card']); }
    catch (Throwable $e) { /* 무시 */ }
}
if (!$cardPaths) { finish('err', '카드 생성에 실패했어요. 잠시 후 다시 시도해 주세요.'); }

/* ----- 5) 미리보기 화면 ----- */
require_once __DIR__ . '/nav.php';
$platLabel = ['instagram' => '인스타그램', 'facebook' => '페이스북', 'threads' => '스레드', 'band' => '밴드'];
$platNames = array_map(function ($t) use ($platLabel) { return $platLabel[$t] ?? $t; }, $targets);
$whenTxt = date('Y-m-d(D) H:i', $ts);
$repTxt  = $repeat === 'daily' ? '매일 반복' : ($repeat === 'weekly' ? '매주 반복' : '한 번만');
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES); };
?>
<!DOCTYPE html>
<html lang="ko"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>미리보기 — SNS Auto</title>
<link rel="stylesheet" href="app.css">
<style>
  .cards{display:flex;gap:10px;flex-wrap:wrap;margin:10px 0 4px;}
  .cards img{width:160px;border-radius:12px;border:1px solid var(--high);}
  .meta{font-size:13px;color:var(--out);margin:6px 0;}
  .row{display:flex;gap:10px;margin-top:16px;}
  .row .btn{flex:1;}
  .btn-ghost{background:#fff;border:1px solid var(--high);color:var(--out);}
</style>
</head><body>
<?php render_shell_open('auto', $p); ?>
<div class="wrap" style="max-width:640px">
  <div class="card">
    <h1 class="title">미리보기 — 이대로 올릴까요?</h1>
    <p class="subtle">AI가 만든 카드와 글이에요. 글은 고칠 수 있고, 마음에 안 들면 다시 만들 수 있어요.
      <?= $skipped > 0 ? '<b style="color:var(--amber)">글자 깨진 ' . (int) $skipped . '장은 자동 제외됐어요.</b>' : '' ?></p>

    <div class="cards">
      <?php foreach ($cardPaths as $cp): ?><img src="<?= $h($cp) ?>" alt="카드"><?php endforeach; ?>
    </div>
    <div class="meta">🗓 <b><?= $h($whenTxt) ?></b> · <?= $h($repTxt) ?> · 📣 <?= $h(implode(', ', $platNames)) ?> · 🖼 카드 <?= count($cardPaths) ?>장</div>

    <!-- 이대로 예약: 생성된 카드 경로 그대로 저장(재생성 비용 없음) -->
    <form action="auto_confirm.php" method="post">
      <label class="field" style="display:block;margin:12px 0 6px;">글 내용 (수정 가능)</label>
      <textarea name="caption" rows="6" style="width:100%;padding:10px;border:1px solid var(--high);border-radius:10px;resize:vertical;font-family:inherit;"><?= $h($caption) ?></textarea>
      <?php foreach ($cardPaths as $cp): ?><input type="hidden" name="cards[]" value="<?= $h($cp) ?>"><?php endforeach; ?>
      <?php foreach ($targets as $t): ?><input type="hidden" name="targets[]" value="<?= $h($t) ?>"><?php endforeach; ?>
      <input type="hidden" name="sched_date" value="<?= $h($date) ?>">
      <input type="hidden" name="sched_time" value="<?= $h($time) ?>">
      <input type="hidden" name="repeat_rule" value="<?= $h($repeat) ?>">
      <div class="row">
        <button type="submit" class="btn btn-primary">✓ 이대로 예약하기</button>
      </div>
    </form>

    <!-- 다시 만들기: 저장해 둔 원본으로 재생성(사진 다시 안 올려도 됨) -->
    <form action="auto_post.php" method="post" style="margin-top:10px;" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='⏳ 다시 만드는 중…';">
      <?php foreach ($origPaths as $op): ?><input type="hidden" name="orig[]" value="<?= $h($op) ?>"><?php endforeach; ?>
      <?php foreach ($targets as $t): ?><input type="hidden" name="targets[]" value="<?= $h($t) ?>"><?php endforeach; ?>
      <input type="hidden" name="sched_date" value="<?= $h($date) ?>">
      <input type="hidden" name="sched_time" value="<?= $h($time) ?>">
      <input type="hidden" name="repeat_rule" value="<?= $h($repeat) ?>">
      <input type="hidden" name="style" value="<?= $h($styleKey) ?>">
      <input type="hidden" name="note" value="<?= $h($note) ?>">
      <?php if ($noteRaw): ?><input type="hidden" name="note_raw" value="1"><?php endif; ?>
      <div class="row">
        <button type="submit" class="btn btn-ghost">🔄 다시 만들기</button>
        <a href="auto.php" class="btn btn-ghost" style="text-align:center;text-decoration:none;line-height:1.6;">← 처음부터</a>
      </div>
    </form>
  </div>
</div>
<?php render_shell_close(); ?>
</body></html>
