<?php
/**
 * autofill.php — 가게 주소(홈페이지·인스타·블로그) 한 줄로 프로필 자동 세팅.
 *
 * 흐름:
 *   1) 주소 입력 → 2) 서버가 그 페이지를 읽어옴 → 3) AI가 분석해서
 *   업종/가게이름/톤/한줄소개 + (추가로) 해시태그·멘트예시·영업시간을 뽑음 →
 *   4) 미리 채운 확인 화면 → 사장님은 고치고 "저장"(save_profile.php)만.
 *
 * 왜 이렇게: 빈 칸을 처음부터 채우는 건 막막하니까, "있는 정보"를 AI가 먼저
 *            채워주고 사람은 확인만 하면 훨씬 쉽고 빠르다.
 *
 * ※ catalog.php의 $CATALOG(업종 목록)·$TONES(톤 목록)에서 "고르게" 해서
 *   기존 설정칸과 100% 호환되는 값만 나오게 한다.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/config.php';
require_login();

$p        = current_profile();          // 온보딩 중이면 null일 수 있음
$bizList  = array_keys($CATALOG);
$toneList = $TONES;

/* ───────── 도우미: 페이지 텍스트 가져오기 ───────── */
function af_fetch_text(string $url): array
{
    $url = trim($url);
    if ($url === '') { return ['ok' => false, 'error' => '주소가 비어 있어요.']; }
    if (!preg_match('#^https?://#i', $url)) { $url = 'https://' . $url; }
    if (!filter_var($url, FILTER_VALIDATE_URL)) { return ['ok' => false, 'error' => '주소 형식이 올바르지 않아요.']; }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36',
        CURLOPT_HTTPHEADER     => ['Accept-Language: ko,en;q=0.8'],
    ]);
    $html = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    if ($html === false || $code >= 400) {
        return ['ok' => false, 'error' => '페이지를 못 읽었어요 (HTTP ' . (int) $code . ($cerr ? ', ' . $cerr : '') . ').'];
    }

    // 메타 정보(자바스크립트 사이트도 og: 태그는 서버에 박혀 있는 경우가 많음).
    $grab = function (string $pattern) use ($html): string {
        return preg_match($pattern, $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    };
    $title = $grab('#<title[^>]*>(.*?)</title>#is');
    $ogt   = $grab('#<meta[^>]+property=["\']og:title["\'][^>]+content=["\'](.*?)["\']#is');
    $ogd   = $grab('#<meta[^>]+property=["\']og:description["\'][^>]+content=["\'](.*?)["\']#is');
    $ogs   = $grab('#<meta[^>]+property=["\']og:site_name["\'][^>]+content=["\'](.*?)["\']#is');
    $desc  = $grab('#<meta[^>]+name=["\']description["\'][^>]+content=["\'](.*?)["\']#is');

    // 본문 텍스트.
    $body = preg_replace('#<(script|style|noscript|svg)[^>]*>.*?</\1>#is', ' ', $html);
    $body = preg_replace('#<[^>]+>#', ' ', $body);
    $body = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $body = trim(preg_replace('#\s+#u', ' ', $body));
    $body = mb_substr($body, 0, 6000);

    $info = '';
    if ($ogs)  { $info .= "사이트명: $ogs\n"; }
    if ($title){ $info .= "제목: $title\n"; }
    if ($ogt)  { $info .= "og제목: $ogt\n"; }
    if ($ogd)  { $info .= "og설명: $ogd\n"; }
    if ($desc) { $info .= "설명: $desc\n"; }
    $info .= "본문: " . $body;

    if (mb_strlen(trim($info)) < 40) {
        return ['ok' => false, 'error' => '페이지에서 읽을 내용이 거의 없어요(자바스크립트로만 보이는 사이트일 수 있어요). 아래에 직접 붙여넣어 주세요.'];
    }
    return ['ok' => true, 'text' => $info, 'url' => $url];
}

/* ───────── 도우미: 네이버 지역검색(이름으로 후보 찾기) ───────── */
function af_naver_search(string $query): array
{
    if (!defined('NAVER_CLIENT_ID') || NAVER_CLIENT_ID === '' || !defined('NAVER_CLIENT_SECRET') || NAVER_CLIENT_SECRET === '') {
        return ['ok' => false, 'error' => '네이버 검색 키가 없어요. (config.php의 NAVER_CLIENT_ID / NAVER_CLIENT_SECRET 확인)'];
    }
    $url = 'https://openapi.naver.com/v1/search/local.json?display=5&query=' . urlencode($query);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => [
            'X-Naver-Client-Id: ' . NAVER_CLIENT_ID,
            'X-Naver-Client-Secret: ' . NAVER_CLIENT_SECRET,
        ],
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($raw === false) { return ['ok' => false, 'error' => '검색 호출 실패: ' . $cerr]; }
    $d = json_decode($raw, true);
    if ($code >= 300 || !isset($d['items'])) {
        return ['ok' => false, 'error' => '검색 실패 (HTTP ' . (int) $code . ') ' . ($d['errorMessage'] ?? '')];
    }
    $items = [];
    foreach ($d['items'] as $it) {
        $items[] = [
            'name'     => html_entity_decode(trim(strip_tags($it['title'] ?? '')), ENT_QUOTES, 'UTF-8'),
            'category' => $it['category'] ?? '',
            'tel'      => $it['telephone'] ?? '',
            'addr'     => ($it['roadAddress'] ?? '') ?: ($it['address'] ?? ''),
            'link'     => $it['link'] ?? '',
        ];
    }
    return ['ok' => true, 'items' => $items];
}

/* ───────── 도우미: Gemini로 분석 ───────── */
function af_gemini_json(string $prompt, ?array $image = null): array
{
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') {
        return ['ok' => false, 'error' => 'AI 키(GEMINI_API_KEY)가 설정돼 있지 않아요.'];
    }
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . GEMINI_API_KEY;
    $parts = [['text' => $prompt]];
    if ($image && !empty($image['data'])) {
        // 캡처 이미지를 같이 보내면 Gemini가 그림을 읽어서 분석한다.
        $parts[] = ['inline_data' => ['mime_type' => $image['mime'], 'data' => $image['data']]];
    }
    $payload = ['contents' => [['parts' => $parts]], 'generationConfig' => ['temperature' => 0.4]];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 40,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false || $code >= 300) {
        return ['ok' => false, 'error' => 'AI 호출 실패 (HTTP ' . (int) $code . ').'];
    }
    $d = json_decode($raw, true);
    $text = $d['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if ($text === '') { return ['ok' => false, 'error' => 'AI 응답이 비었어요.']; }

    // ```json ... ``` 펜스 제거 후 첫 { ~ 마지막 } 파싱.
    $text = preg_replace('#```(json)?#i', '', $text);
    $s = strpos($text, '{'); $e = strrpos($text, '}');
    if ($s === false || $e === false) { return ['ok' => false, 'error' => 'AI 응답을 해석할 수 없어요.']; }
    $obj = json_decode(substr($text, $s, $e - $s + 1), true);
    if (!is_array($obj)) { return ['ok' => false, 'error' => 'AI 응답(JSON)을 해석할 수 없어요.']; }
    return ['ok' => true, 'data' => $obj];
}

/* ───────── 처리 ───────── */
$step  = $_POST['step'] ?? 'input';
$error = '';
$ai    = null;
$srcUrl = '';
$candidates = null;
$searchName = '';

if ($step === 'search') {
    $searchName = trim($_POST['name'] ?? '');
    if ($searchName === '') {
        $error = '가게 이름을 입력해 주세요.';
    } else {
        $s = af_naver_search($searchName);
        if (!$s['ok']) { $error = $s['error']; }
        elseif (empty($s['items'])) { $error = '"' . $searchName . '" 검색 결과가 없어요. 이름을 더 정확히 적거나, 캡처/주소 방식을 써보세요.'; }
        else { $candidates = $s['items']; }
    }
}

if ($step === 'analyze') {
    $srcUrl   = trim($_POST['url'] ?? '');
    $pasted   = trim($_POST['pasted'] ?? '');
    $candName = trim($_POST['cand_name'] ?? '');

    $text  = '';
    $image = null;

    // 우선순위: ⓪ 이름검색 선택 → ① 캡처 이미지 → ② 붙여넣은 글 → ③ 주소
    if ($candName !== '') {
        $text = "가게이름: " . $candName . "\n"
              . "업종(네이버 분류): " . trim($_POST['cand_cat'] ?? '') . "\n"
              . "주소: " . trim($_POST['cand_addr'] ?? '') . "\n"
              . "전화: " . trim($_POST['cand_tel'] ?? '');
    } elseif (!empty($_FILES['shot']['tmp_name']) && is_uploaded_file($_FILES['shot']['tmp_name'])) {
        $tmp  = $_FILES['shot']['tmp_name'];
        $mime = function_exists('mime_content_type') ? (mime_content_type($tmp) ?: '') : '';
        if ($mime === '' || strpos($mime, 'image/') !== 0) {
            $error = '이미지 파일(스크린샷)만 올려주세요.';
        } elseif (($_FILES['shot']['size'] ?? 0) > 15 * 1024 * 1024) {
            $error = '캡처 이미지가 너무 커요(15MB 이하).';
        } else {
            $image = ['mime' => $mime, 'data' => base64_encode((string) file_get_contents($tmp))];
        }
    } elseif ($pasted !== '') {
        $text = mb_substr($pasted, 0, 6000);
    } elseif ($srcUrl !== '') {
        $f = af_fetch_text($srcUrl);
        if (!$f['ok']) { $error = $f['error']; }
        else { $text = $f['text']; $srcUrl = $f['url']; }
    } else {
        $error = '캡처 이미지·주소·붙여넣기 중 하나는 넣어주세요.';
    }

    if ($error === '' && ($image !== null || $text !== '')) {
        $prompt = "너는 소상공인 SNS 홍보를 돕는 분석가야. 아래 자료(가게 웹페이지 글, 또는 첨부한 화면 캡처 이미지)를 읽고 프로필을 채워줘.\n"
            . "반드시 아래 JSON '한 개'로만 답해(설명 금지).\n"
            . "- biz_type: 반드시 다음 목록 중 가장 가까운 하나만: " . implode(', ', $bizList) . "\n"
            . "- tone: 반드시 다음 중 하나만: " . implode(', ', $toneList) . "\n"
            . "- store_name: 가게/브랜드 이름\n"
            . "- intro: 한 줄 소개(25자 내외)\n"
            . "- hashtags: 어울리는 해시태그 5개(배열, # 포함)\n"
            . "- sample_notes: 실제로 올릴 만한 짧은 홍보 문구 예시 2개(배열)\n"
            . "- hours: 영업시간(없으면 \"\")\n"
            . "- phone: 전화번호(없으면 \"\")\n"
            . "- summary: 이 가게가 어떤 곳인지 2문장 요약\n"
            . "형식: {\"store_name\":\"\",\"biz_type\":\"\",\"tone\":\"\",\"intro\":\"\",\"hashtags\":[],\"sample_notes\":[],\"hours\":\"\",\"phone\":\"\",\"summary\":\"\"}\n\n"
            . ($image !== null
                ? "자료는 '첨부한 화면 캡처 이미지'야. 이미지 속 글자(가게이름·업종·영업시간·전화·메뉴·소개 등)를 읽어서 채워줘."
                : "=== 페이지 정보 ===\n" . $text);
        $r = af_gemini_json($prompt, $image);
        if (!$r['ok']) { $error = $r['error']; }
        else {
            $ai = $r['data'];
            // 목록에 없는 값이면 보정.
            if (!in_array($ai['biz_type'] ?? '', $bizList, true)) { $ai['biz_type'] = $bizList[0] ?? ''; }
            if (!in_array($ai['tone'] ?? '', $toneList, true))    { $ai['tone']     = $toneList[0] ?? ''; }
        }
    }
}

$hasProfile = (bool) $p;
$manualUrl  = $hasProfile ? 'settings.php' : 'onboarding.php'; // 손으로 직접 입력하는 양식.
$useShell   = $hasProfile;   // 프로필 있으면 사이드바 셸, 온보딩 중이면 단순 화면.
if ($useShell) { require_once __DIR__ . '/nav.php'; }
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>주소로 자동 채우기 — SNS Auto</title>
<link rel="stylesheet" href="app.css">
<style>
  .af-note{font-size:12px;color:var(--out);margin:6px 0 0;}
  .af-grid{display:flex;flex-wrap:wrap;gap:7px;}
  .af-pill{font-size:12px;background:#eef3fb;border:1px solid #c9d8f0;color:#0050cb;padding:5px 10px;border-radius:9999px;}
  .af-box{background:#f7f9fc;border:1px solid var(--high);border-radius:12px;padding:14px;margin-top:12px;}
  .af-box h4{margin:0 0 8px;font-size:13px;color:#334;}
  .af-spin{display:inline-block;}
  .af-cand{display:flex;flex-direction:column;gap:3px;text-align:left;width:100%;background:#fff;border:1px solid var(--high);border-radius:12px;padding:12px 14px;margin-top:10px;cursor:pointer;font:inherit;}
  .af-cand:hover{border-color:#0050cb;background:#f7faff;}
  /* 시간 걸리는 작업용 전체화면 로딩 */
  #afLoading{display:none;position:fixed;inset:0;background:rgba(255,255,255,.93);z-index:9999;flex-direction:column;align-items:center;justify-content:center;gap:18px;}
  #afLoading .af-sp{width:48px;height:48px;border:5px solid #dce6f5;border-top-color:#0050cb;border-radius:50%;animation:afspin .9s linear infinite;}
  #afLoading p{font-weight:700;color:#0050cb;margin:0;}
  @keyframes afspin{to{transform:rotate(360deg);}}
</style>
</head>
<body>
<div id="afLoading"><div class="af-sp"></div><p id="afLoadingMsg">불러오는 중이에요…</p></div>
<?php if ($useShell): render_shell_open('settings', $p); else: ?>
  <div style="text-align:center;padding:22px 16px 4px;"><span style="font-weight:800;color:#0050cb;font-size:18px;">SNS Auto</span></div>
<?php endif; ?>

<div class="wrap" style="max-width:600px">

<?php if (!$ai && $candidates === null): ?>
  <!-- 1단계-A: 이름으로 검색(자동) -->
  <div class="card">
    <h1 class="title">✨ 가게 정보 자동 채우기</h1>
    <p class="subtle">가게 이름을 검색하면 후보가 떠요. 맞는 가게를 고르면 업종·소개가 자동으로 채워져요.</p>
    <?php if ($error): ?><div class="msg" style="display:block;margin-top:12px;background:#fdecec;border:1px solid #f5b5b5;color:#c0392b;padding:10px 12px;border-radius:10px;"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="post" id="nameForm">
      <input type="hidden" name="step" value="search">
      <label class="field" for="name">가게 이름</label>
      <input type="text" id="name" name="name" value="<?= htmlspecialchars($searchName) ?>" placeholder="예: 이미녕 보말칼국수" style="width:100%;" autofocus>
      <button type="submit" class="btn btn-primary" id="nameBtn" style="margin-top:10px;">🔍 검색</button>
      <p class="af-note">이름만 넣으면 네이버에서 후보를 찾아줘요. 동명 가게는 다음 화면에서 골라요.</p>
    </form>
    <p style="text-align:center;margin-top:16px;font-size:13px;border-top:1px solid var(--high);padding-top:14px;">
      찾는 가게가 없거나 직접 쓰고 싶으면 → <a href="<?= $manualUrl ?>" style="color:#0050cb;font-weight:700;text-decoration:underline;">✏️ 직접 입력하기</a>
    </p>
  </div>

  <!-- 1단계-B: 다른 방법(캡처/주소/붙여넣기) -->
  <div class="card">
    <h1 class="title" style="font-size:16px;">다른 방법으로 채우기</h1>
    <p class="subtle">이름으로 안 나오면 — 화면 캡처, 주소, 또는 직접 붙여넣기로도 돼요.</p>

    <form method="post" id="afForm" enctype="multipart/form-data">
      <input type="hidden" name="step" value="analyze">

      <label class="field" for="shot">① 화면 캡처 올리기 <span class="subtle" style="font-weight:400;">(가장 쉬움 · 네이버 지도 추천)</span></label>
      <input type="file" id="shot" name="shot" accept="image/*">
      <p class="af-note">네이버 지도·홈페이지 화면을 <b>캡처(스크린샷)해서 올리면</b> AI가 그림을 읽어 채워줘요. 글자 복사 안 해도 돼요!</p>

      <div style="text-align:center;color:#c0c6cf;font-size:12px;margin:14px 0;">— 또는 —</div>

      <label class="field" for="url">② 가게 주소</label>
      <input type="text" id="url" name="url" value="<?= htmlspecialchars($srcUrl) ?>" placeholder="예: https://instagram.com/our_cafe 또는 홈페이지 주소" <?= $error ? '' : 'autofocus' ?>>
      <p class="af-note">홈페이지·네이버 블로그·스마트스토어가 가장 잘 읽혀요. (인스타는 소개 정도만)</p>

      <p id="naverTip" style="display:none;margin-top:10px;background:#fff7e6;border:1px solid #ffd591;color:#874d00;padding:10px 12px;border-radius:10px;font-size:13px;line-height:1.5;">
        🧭 <b>네이버 지도/플레이스</b>는 주소만으론 안 읽혀요(자바스크립트 화면). 대신 그 화면의 <b>가게 이름·업종·소개·영업시간·전화·메뉴 글자를 복사</b>해서 아래 칸에 붙여넣어 주세요. 그게 제일 정확해요.
      </p>

      <details id="pasteWrap" style="margin-top:12px;">
        <summary style="cursor:pointer;font-size:13px;color:var(--out);">주소가 잘 안 읽히면 ▸ 가게 소개를 직접 붙여넣기 (네이버 추천)</summary>
        <textarea name="pasted" id="pasted" rows="5" style="width:100%;margin-top:8px;" placeholder="가게 이름, 업종, 무엇을 파는지, 분위기, 영업시간, 전화 등을 화면에서 복사해 붙여넣으세요."><?= htmlspecialchars($_POST['pasted'] ?? '') ?></textarea>
      </details>

      <button type="submit" class="btn btn-primary" id="afBtn" style="margin-top:18px;">분석하기</button>
    </form>
  </div>
  <?php if (!$hasProfile): ?>
    <p style="text-align:center;margin-top:14px;"><a href="onboarding.php" class="subtle" style="text-decoration:underline;">건너뛰고 직접 입력할게요</a></p>
  <?php endif; ?>

<?php elseif ($candidates !== null): ?>
  <!-- 1단계-C: 후보 선택 -->
  <div class="card">
    <h1 class="title">어느 가게가 맞아요?</h1>
    <p class="subtle">"<?= htmlspecialchars($searchName) ?>" 검색 결과예요. 맞는 가게를 누르면 정보를 채워드려요.</p>
    <?php foreach ($candidates as $cand): ?>
      <form method="post" style="margin:0;">
        <input type="hidden" name="step" value="analyze">
        <input type="hidden" name="cand_name" value="<?= htmlspecialchars($cand['name']) ?>">
        <input type="hidden" name="cand_cat"  value="<?= htmlspecialchars($cand['category']) ?>">
        <input type="hidden" name="cand_addr" value="<?= htmlspecialchars($cand['addr']) ?>">
        <input type="hidden" name="cand_tel"  value="<?= htmlspecialchars($cand['tel']) ?>">
        <button type="submit" class="af-cand">
          <span style="font-weight:700;"><?= htmlspecialchars($cand['name']) ?></span>
          <?php if ($cand['category']): ?><span style="font-size:12px;color:var(--out);"><?= htmlspecialchars($cand['category']) ?></span><?php endif; ?>
          <span style="font-size:12px;color:var(--out);">📍 <?= htmlspecialchars($cand['addr']) ?><?= $cand['tel'] ? ' · ☎ ' . htmlspecialchars($cand['tel']) : '' ?></span>
        </button>
      </form>
    <?php endforeach; ?>
    <p style="text-align:center;margin-top:12px;font-size:13px;">
      <a href="autofill.php" class="subtle" style="text-decoration:underline;">↺ 다시 검색</a>
      &nbsp;·&nbsp;
      이 중에 없으면 <a href="<?= $manualUrl ?>" style="color:#0050cb;font-weight:700;text-decoration:underline;">✏️ 직접 입력</a>
    </p>
  </div>

<?php else: ?>
  <!-- 2단계: 확인 -->
  <div class="card">
    <h1 class="title">이렇게 채워봤어요 ✨</h1>
    <p class="subtle">AI가 분석한 결과예요. 틀린 곳만 고치고 저장하세요.</p>
    <?php if (!empty($ai['summary'])): ?><p class="af-note" style="margin-top:8px;">🔍 <?= htmlspecialchars($ai['summary']) ?></p><?php endif; ?>

    <form action="save_profile.php" method="post" id="form">
      <?php if ($hasProfile): ?><input type="hidden" name="from" value="settings"><?php endif; ?>
      <input type="hidden" name="biz_type" id="biz_type" value="<?= htmlspecialchars($ai['biz_type']) ?>">
      <input type="hidden" name="default_tone" id="default_tone" value="<?= htmlspecialchars($ai['tone']) ?>">

      <span class="field">업종/유형</span>
      <div class="chips" id="bizChips"></div>

      <label class="field" for="store_name">가게 이름 / 닉네임</label>
      <input type="text" id="store_name" name="store_name" value="<?= htmlspecialchars($ai['store_name'] ?? '') ?>" required>

      <span class="field">기본 글 톤</span>
      <div class="chips" id="toneChips"></div>

      <label class="field" for="intro">한 줄 소개</label>
      <input type="text" id="intro" name="intro" value="<?= htmlspecialchars($ai['intro'] ?? '') ?>" placeholder="예: 분위기 좋은 동네 디저트 카페">

      <button type="submit" class="btn btn-primary" style="margin-top:22px;">이대로 저장하기</button>
    </form>
  </div>

  <!-- 참고용 추가 정보 -->
  <?php if (!empty($ai['hashtags']) || !empty($ai['sample_notes']) || !empty($ai['hours']) || !empty($ai['phone'])): ?>
  <div class="card">
    <h1 class="title" style="font-size:16px;">AI가 찾은 추가 정보 <span class="subtle" style="font-weight:400;">(참고용)</span></h1>
    <?php if (!empty($ai['hours'])): ?><div class="af-box"><h4>🕒 영업시간</h4><?= htmlspecialchars($ai['hours']) ?></div><?php endif; ?>
    <?php if (!empty($ai['phone'])): ?><div class="af-box"><h4>📞 전화</h4><?= htmlspecialchars($ai['phone']) ?></div><?php endif; ?>
    <?php if (!empty($ai['hashtags']) && is_array($ai['hashtags'])): ?>
      <div class="af-box"><h4># 추천 해시태그</h4><div class="af-grid">
        <?php foreach ($ai['hashtags'] as $h): ?><span class="af-pill"><?= htmlspecialchars($h) ?></span><?php endforeach; ?>
      </div></div>
    <?php endif; ?>
    <?php if (!empty($ai['sample_notes']) && is_array($ai['sample_notes'])): ?>
      <div class="af-box"><h4>✍️ 멘트 예시</h4>
        <?php foreach ($ai['sample_notes'] as $s): ?><p style="margin:4px 0;">· <?= htmlspecialchars($s) ?></p><?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p class="af-note">해시태그·멘트는 글 쓸 때 참고용이에요(프로필엔 업종·이름·톤·소개만 저장돼요).</p>
  </div>
  <?php endif; ?>

  <p style="text-align:center;margin-top:8px;"><a href="autofill.php" class="subtle" style="text-decoration:underline;">↺ 다른 주소로 다시 분석</a></p>
<?php endif; ?>

</div>

<?php if ($useShell) { render_shell_close(); } ?>

<script>
  // 분석 버튼 로딩 표시(읽기+AI로 몇 초 걸려요).
  // 시간 걸리는 작업엔 전체화면 로딩 애니메이션을 보여준다.
  function afShowLoading(msg){
    var o = document.getElementById('afLoading');
    var m = document.getElementById('afLoadingMsg');
    if (m) { m.textContent = msg || '불러오는 중이에요…'; }
    if (o) { o.style.display = 'flex'; }
  }

  var afForm = document.getElementById('afForm');
  if (afForm) {
    afForm.addEventListener('submit', function(){
      var b = document.getElementById('afBtn');
      if (b) { b.disabled = true; b.textContent = '⏳ 분석 중…'; }
      afShowLoading('AI가 읽고 분석하는 중이에요… (5~15초)');
    });
  }

  // 이름 검색.
  var nameForm = document.getElementById('nameForm');
  if (nameForm) {
    nameForm.addEventListener('submit', function(){
      var b = document.getElementById('nameBtn');
      if (b) { b.disabled = true; b.textContent = '🔍 검색 중…'; }
      afShowLoading('가게를 찾는 중이에요…');
    });
  }

  // 후보를 고르면(분석으로 넘어감) 로딩 표시.
  document.querySelectorAll('.af-cand').forEach(function(btn){
    btn.addEventListener('click', function(){ afShowLoading('AI가 가게 정보를 정리하는 중이에요…'); });
  });

  // 네이버 지도/플레이스 주소를 넣으면 → 붙여넣기 안내를 띄우고 칸을 자동으로 연다.
  var urlIn = document.getElementById('url');
  if (urlIn) {
    var checkNaver = function(){
      var v = (urlIn.value || '').toLowerCase();
      var isNaver = /(map\.naver|place\.naver|naver\.me|m\.place\.naver)/.test(v);
      var tip = document.getElementById('naverTip');
      var wrap = document.getElementById('pasteWrap');
      if (tip) { tip.style.display = isNaver ? 'block' : 'none'; }
      if (isNaver && wrap) { wrap.open = true; var t = document.getElementById('pasted'); if (t) t.focus(); }
    };
    urlIn.addEventListener('input', checkNaver);
    urlIn.addEventListener('paste', function(){ setTimeout(checkNaver, 50); });
    checkNaver();
  }

  // 확인 단계: 업종/톤 칩.
  var BIZ = <?= json_encode($bizList, JSON_UNESCAPED_UNICODE) ?>;
  var TONES = <?= json_encode($toneList, JSON_UNESCAPED_UNICODE) ?>;
  function buildChips(boxId, items, hiddenId, kcls, cur){
    var box = document.getElementById(boxId);
    if (!box) return;
    items.forEach(function(v){
      var b = document.createElement('div');
      b.className = 'chip' + (v===cur ? (kcls?' kon':' on') : '');
      b.textContent = v;
      b.onclick = function(){
        document.getElementById(hiddenId).value = v;
        box.querySelectorAll('.chip').forEach(function(x){ x.classList.remove('on','kon'); });
        b.classList.add(kcls?'kon':'on');
      };
      box.appendChild(b);
    });
  }
  buildChips('bizChips', BIZ, 'biz_type', true, <?= json_encode($ai['biz_type'] ?? '', JSON_UNESCAPED_UNICODE) ?>);
  buildChips('toneChips', TONES, 'default_tone', false, <?= json_encode($ai['tone'] ?? '', JSON_UNESCAPED_UNICODE) ?>);
</script>
</body>
</html>
