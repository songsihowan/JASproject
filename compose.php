<?php
/**
 * compose.php — AI 콘텐츠 스튜디오
 * ✍️ 직접 쓰기 + AI 후보 도움 → 사진 추가 → 발행
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/lib_channels.php';
require_once __DIR__ . '/nav.php';
require_login();

$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }

// 채널 연동 상태(연결된 채널만 발행 대상으로 선택 가능).
$uid = (int) $_SESSION['user_id'];
$connected = [
    'instagram' => channel_connected($uid, 'instagram'),
    'facebook'  => channel_connected($uid, 'facebook'),
    'threads'   => channel_connected($uid, 'threads'),
    'youtube'   => channel_connected($uid, 'youtube'),
    'band'      => channel_connected($uid, 'band'),
];

$kinds   = $CATALOG[$p['biz_type']]['kinds'] ?? $CATALOG['기타']['kinds'];
$example = $CATALOG[$p['biz_type']]['example'] ?? '';
$defaultDate = date('Y-m-d');
$defaultTime = date('H:i', time() + 3600);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>콘텐츠 — SNS Auto</title>
<link rel="stylesheet" href="app.css">
<style>
  /* 연동 전 플랫폼 칩 — 흐리게 + 점선 */
  .chip.dim{opacity:.6;border:1px dashed var(--high);color:var(--out);background:transparent;}
  .chip.dim small{font-weight:600;color:var(--amber);}
  /* 심사중(준비중) 플랫폼 칩 — 블라인드(흐림·회색) + '심사중' 배지 */
  .chip.review{opacity:.5;filter:grayscale(.55);border:1px dashed var(--outv);color:var(--out);background:transparent;cursor:not-allowed;}
  .chip.review small{font-weight:700;color:var(--amber);margin-left:3px;font-size:11px;}
  /* 사진 썸네일(여러 장) */
  #thumbs{display:none;grid-template-columns:repeat(5,1fr);gap:8px;margin-top:14px;}
  .thwrap{position:relative;}
  .thmb{width:100%;height:70px;object-fit:cover;border-radius:10px;border:1px solid var(--high);background:#fff;display:block;}
  .thx{position:absolute;top:-6px;right:-6px;width:20px;height:20px;background:#dc2626;color:#fff;border-radius:50%;font-size:13px;line-height:20px;text-align:center;cursor:pointer;}
  /* 드래그앤드롭 영역 */
  #dropzone{border:2px dashed var(--outv);border-radius:16px;padding:34px 16px;min-height:170px;text-align:center;color:var(--osv);cursor:pointer;background:var(--cardlow);transition:.15s;}
  #dropzone:hover{border-color:var(--pri);}
  #dropzone.over{border-color:var(--pri);background:rgba(0,80,203,.08);color:var(--pri);}
  #dropzone > .ti{color:var(--pri);}
  #dropzone #thumbs{margin-top:16px;}
  /* 미리보기 */
  @media (max-width:900px){ .pv-spacer{display:none!important;} }
  .pv{border:1px solid var(--high);border-radius:14px;overflow:hidden;background:#fff;max-width:380px;margin:0 auto;}
  .pv-head{display:flex;align-items:center;gap:8px;padding:10px 12px;}
  .pv-av{width:32px;height:32px;border-radius:50%;background:var(--pri2);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;flex-shrink:0;}
  .pv-av.fb{background:#1877F2;} .pv-av.bd{background:#03C75A;}
  .pv-name{font-weight:700;font-size:13px;} .pv-sub{font-size:11px;color:var(--out);}
  .pv-img{width:100%;aspect-ratio:4/5;object-fit:cover;background:#fff;display:block;}
  .pv-img.fb{aspect-ratio:4/5;max-height:none;object-fit:cover;background:#fff;}
  .pv-act{display:flex;gap:14px;padding:8px 12px;font-size:19px;color:#222;}
  .pv-cap{padding:8px 12px 12px;font-size:13px;line-height:1.55;white-space:pre-wrap;word-break:break-word;}
  .pv-empty{padding:34px 16px;text-align:center;color:var(--out);font-size:13px;line-height:1.6;}
  .pv-imgwrap{position:relative;}
  .pv-nav{position:absolute;top:50%;transform:translateY(-50%);width:30px;height:30px;border-radius:50%;background:rgba(0,0,0,.42);color:#fff;display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:20px;user-select:none;line-height:1;}
  .pv-nav:hover{background:rgba(0,0,0,.62);} .pv-nav.l{left:8px;} .pv-nav.r{right:8px;}
  .pv-count{position:absolute;top:8px;right:8px;background:rgba(0,0,0,.6);color:#fff;font-size:11px;font-weight:700;padding:2px 9px;border-radius:10px;}
  .pv-imgwrap{position:relative;}
  .pv-nav{position:absolute;top:50%;transform:translateY(-50%);width:30px;height:30px;border-radius:50%;
    background:rgba(0,0,0,.45);color:#fff;border:0;display:flex;align-items:center;justify-content:center;
    font-size:20px;line-height:1;cursor:pointer;user-select:none;}
  .pv-nav.l{left:8px;} .pv-nav.r{right:8px;}
  .pv-count{position:absolute;top:8px;right:8px;background:rgba(0,0,0,.6);color:#fff;font-size:11px;font-weight:700;
    padding:2px 9px;border-radius:9999px;}
  .pv-dots{display:flex;justify-content:center;gap:5px;padding:7px 0;}
  .pv-dots span{width:6px;height:6px;border-radius:50%;background:var(--outv);}
  .pv-dots span.on{background:var(--pri);}
  .pv-more{padding:0 12px 12px;font-size:12px;color:var(--out);}
  /* 후보 생성 중 — 우측 패널 로딩 */
  .panel-loading{text-align:center;padding:36px 0 30px;color:var(--out);font-size:13px;line-height:1.6;}
  .panel-loading .spinner{margin:0 auto 14px;}
</style>
</head>
<body>
<?php render_shell_open('compose', $p); ?>

<div class="wrap">
  <div class="pbar">
    <span>🏪 <b><?= htmlspecialchars($p['biz_type']) ?></b> · <?= htmlspecialchars($p['store_name']) ?> · 톤 <b><?= htmlspecialchars($p['default_tone']) ?></b></span>
    <a href="settings.php"><i class="ti ti-settings"></i> 설정</a>
  </div>

  <div class="studio-head"><h1>AI 콘텐츠 스튜디오</h1><p>핵심 정보만 넣으면 AI가 글·카드를 만들어줘요. 사진을 더해 바로 발행하세요.</p></div>

  <form action="save_post.php" method="post" enctype="multipart/form-data">
  <div class="grid2">
    <div>
      <div class="card">
        <h2><i class="ti ti-edit" style="color:var(--pri)"></i> 콘텐츠 입력</h2>

        <span class="field">콘텐츠 종류</span>
        <div class="chips" id="mediaMode" style="margin-bottom:14px"></div>
        <span class="field">발행 플랫폼</span>
        <div class="chips" id="plats"></div>
        <input type="hidden" name="targets_csv" id="targets_csv" value="instagram">

        <!-- 직접 쓰기 (가이드 칩으로 AI 도움) -->
        <div id="directFields" style="margin-top:16px">
          <span class="field">무엇을 알릴까요?</span>
          <div class="chips" id="kinds"></div>
          <span class="field">핵심 정보 <span style="color:var(--out);font-weight:400">(아는 만큼만)</span></span>
          <input type="text" id="core" placeholder="예: <?= htmlspecialchars($example) ?>">
        </div>

        <span class="field">톤</span>
        <div class="chips" id="tones"></div>

        <button type="button" class="btn btn-primary" id="aiBtn" style="margin-top:18px"><i class="ti ti-sparkles"></i> <span id="aiBtnTxt">AI 후보 생성하기</span></button>
        <div id="aiMsg" class="msg"></div>
      </div>

      <div class="card">
        <h2><i class="ti ti-file-text" style="color:var(--pri)"></i> 글 내용</h2>
        <textarea name="content" id="content" placeholder="후보를 누르면 채워지고, 직접 수정할 수 있어요." required></textarea>
      </div>

      <div class="card">
        <h2><i class="ti ti-photo" style="color:var(--pri)"></i> <span id="mediaCardTitle">사진 추가</span> <span id="mediaCardHint" style="font-size:13px;font-weight:600;color:var(--out)">(최대 10장)</span></h2>
        <div id="md_image">
          <div id="dropzone">
            <i class="ti ti-plus" style="font-size:40px;"></i>
            <div style="margin-top:10px;font-weight:600;">사진을 여기로 끌어다 놓거나 클릭해서 이용하세요</div>
            <div class="hint" style="margin-top:4px;line-height:1.6;">
              최대 <b>10장</b> · 한 장 <b>8MB 이하</b> · jpg·png<br>
              권장 <b>4:5 비율 · 1080×1350px</b> (자동으로 4:5로 맞춰져요)
            </div>
            <div id="thumbs"></div>
          </div>
          <input type="file" id="imgFile" name="images[]" accept="image/*" multiple onchange="onPickImages(this)" style="display:none">
          <button type="button" class="btn btn-primary" id="decoBtn" onclick="decorateWithText()" style="margin-top:12px;"><i class="ti ti-wand"></i> ✨ 이 글로 사진 꾸미기 (홍보물)</button>
          <button type="button" class="btn btn-outline" id="aiImgBtn" onclick="toggleAiPanel()" style="margin-top:8px;"><i class="ti ti-sparkles"></i> 사진 없이 AI 이미지 만들기</button>
          <div id="aiImgPanel" style="display:none;margin-top:12px;border:1px solid var(--high);border-radius:12px;padding:14px;background:var(--cardlow);">
            <div style="display:flex;align-items:center;justify-content:space-between;">
              <span class="field" style="margin:0">어떤 이미지를 만들까요?</span>
              <a href="#" onclick="closeAiPanel();return false;" style="font-size:13px;color:var(--out);"><i class="ti ti-x"></i> 닫기</a>
            </div>
            <input type="text" id="aiPrompt" placeholder="예: 밝은 카페의 디저트 클로즈업" style="margin-top:8px;">
            <span class="field" style="margin-top:12px">이미지 스타일</span>
            <div class="chips" id="decoChips"></div>
            <p class="hint" id="decoHint" style="margin-top:6px;"></p>
            <div style="font-size:12px;color:var(--out);margin-top:10px;">💡 추천 (핵심정보 기반) — 누르면 채워져요</div>
            <div id="aiIdeas" class="chips" style="margin-top:6px;"></div>
            <div class="btnrow">
              <button type="button" class="btn btn-ghost" onclick="closeAiPanel()">취소</button>
              <button type="button" class="btn btn-primary" id="aiMakeBtn" onclick="aiImage()"><i class="ti ti-sparkles"></i> 이 설명으로 만들기</button>
            </div>
          </div>
        </div>
        <div id="md_video" style="display:none">
          <input type="file" id="vidFile" name="video" accept="video/*" onchange="previewVideo(this)">
          <p class="hint">⚠️ 영상은 용량이 커서 지금 무료 서버(닷홈)에선 불안정해요. <b>내부서버 준비되면 안정화</b>될 예정이에요. 당분간은 이미지+글을 추천해요.</p>
        </div>
        <div id="aiUrls"></div>
        <div id="vidPreview" style="display:none;margin-top:10px;font-size:13px;color:var(--out)"></div>
        <p class="hint" id="imgCount" style="margin-top:6px"></p>
        <div id="aiImgMsg" class="msg"></div>
      </div>

      <div class="card">
        <h2><i class="ti ti-calendar" style="color:var(--pri)"></i> 발행 방법</h2>
        <div class="chips" id="pubChips"></div>
        <input type="hidden" name="publish_mode" id="publish_mode" value="now">
        <input type="hidden" name="repeat_rule" id="repeat_rule" value="daily">

        <div id="schedRow" style="display:none">
          <div class="two" style="margin-top:12px">
            <div><span class="field">발행일</span><input type="date" name="sched_date" value="<?= $defaultDate ?>"></div>
            <div><span class="field">시간</span><input type="time" name="sched_time" value="<?= $defaultTime ?>"></div>
          </div>
        </div>
        <div id="repeatRow" style="display:none">
          <span class="field">반복 주기</span>
          <div class="chips" id="repChips"></div>
          <p class="hint">반복은 정해진 주기마다 그 시간에 자동 발행돼요. (서버 크론 <b>cron.php</b>가 5분마다 자동 실행 — 활성화됨)</p>
        </div>

        <button type="submit" class="btn btn-primary" id="pubBtn" style="margin-top:16px"><i class="ti ti-bolt"></i> 지금 바로 올리기</button>
      </div>
    </div>

    <div>
      <div class="panel" id="aiPanel">
        <h2><i class="ti ti-bolt" style="color:var(--pri)"></i> 제미나이 추천 후보</h2>
        <p class="subtle" id="panelEmpty">왼쪽에서 입력하고 버튼을 누르면 여기에 후보가 떠요.</p>
        <div id="aiOptions"></div>
      </div>

      <!-- 왼쪽 '사진 추가' 높이에 맞추기 위한 여백 (PC에서만) -->
      <div class="pv-spacer" style="height:640px;"></div>

      <div class="card" id="previewCard">
        <h2><i class="ti ti-eye" style="color:var(--pri)"></i> 미리보기 <span style="font-size:13px;font-weight:600;color:var(--out)">— 실제 올라갈 모습</span></h2>
        <div class="tabs" id="pvTabs">
          <div class="tab on" data-pv="instagram"><i class="ti ti-brand-instagram"></i> 인스타</div>
          <div class="tab" data-pv="facebook"><i class="ti ti-brand-facebook"></i> 페북</div>
          <div class="tab" data-pv="threads">@ 스레드</div>
          <div class="tab" data-pv="youtube">▶ 유튜브</div>
          <div class="tab" data-pv="band"><span class="nmark">N</span> 밴드</div>
        </div>
        <div id="pvBody"></div>
      </div>
    </div>
  </div>
  </form>
</div>

<?php render_shell_close(); ?>

<div class="loadwrap" id="loadOverlay">
  <div class="loadbox">
    <div class="spinner"></div>
    <div class="lt" id="loadTitle">처리 중이에요…</div>
    <div class="ls" id="loadSub">잠시만 기다려 주세요</div>
  </div>
</div>

<script>
  var KINDS = <?= json_encode($kinds, JSON_UNESCAPED_UNICODE) ?>;
  var TONES = <?= json_encode($TONES, JSON_UNESCAPED_UNICODE) ?>;
  var BIZ   = <?= json_encode($p['biz_type'], JSON_UNESCAPED_UNICODE) ?>;
  var sel = { plats:['instagram'], kind:KINDS[0], tone:<?= json_encode($p['default_tone'], JSON_UNESCAPED_UNICODE) ?> };
  var mode = 'direct';
  function $(s){ return document.querySelector(s); }

  function single(boxId, items, key, kcls){
    var box=$('#'+boxId); if(!box) return;
    items.forEach(function(v){
      var c=document.createElement('div'); c.className='chip'+(sel[key]===v?(kcls?' kon':' on'):''); c.textContent=v;
      c.onclick=function(){ sel[key]=v; box.querySelectorAll('.chip').forEach(function(x){x.classList.remove('on','kon');}); c.classList.add(kcls?'kon':'on'); };
      box.appendChild(c);
    });
  }
  single('kinds', KINDS, 'kind', true);
  single('tones', TONES, 'tone', false);

  // 브랜드 마크(인라인 SVG — CDN 없이 항상 보이는 컬러 로고)
  var IGMARK = '<svg viewBox="0 0 24 24" width="18" height="18" style="vertical-align:-4px"><defs><linearGradient id="igg" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stop-color="#feda75"/><stop offset=".35" stop-color="#fa7e1e"/><stop offset=".62" stop-color="#d62976"/><stop offset="1" stop-color="#962fbf"/></linearGradient></defs><rect x="2" y="2" width="20" height="20" rx="6" fill="url(#igg)"/><circle cx="12" cy="12" r="4.6" fill="none" stroke="#fff" stroke-width="2"/><circle cx="17.4" cy="6.6" r="1.3" fill="#fff"/></svg>';
  var FBMARK = '<svg viewBox="0 0 24 24" width="18" height="18" style="vertical-align:-4px"><rect width="24" height="24" rx="6" fill="#1877F2"/><path d="M15.3 8.5h-1.7c-.5 0-.8.4-.8 1V11h2.4l-.35 2.3h-2.05V20h-2.4v-6.7H8.4V11h1.95V9.2c0-1.9 1.15-3.2 3-3.2h1.95v2.5z" fill="#fff"/></svg>';
  var BANDMARK = '<svg viewBox="0 0 24 24" width="18" height="18" style="vertical-align:-4px"><rect width="24" height="24" rx="6" fill="#03C75A"/><text x="12" y="17" text-anchor="middle" font-size="13" font-weight="800" fill="#fff" font-family="sans-serif">N</text></svg>';
  // 추가 플랫폼 브랜드 마크 (실제 로고 색·모양)
  var THREADSMARK = '<svg viewBox="0 0 24 24" width="18" height="18" style="vertical-align:-4px"><rect width="24" height="24" rx="6" fill="#000"/><path transform="translate(3.1,3.1) scale(0.74)" fill="#fff" d="M12.186 24h-.007c-3.581-.024-6.334-1.205-8.184-3.509C2.35 18.44 1.5 15.586 1.472 12.01v-.017c.03-3.579.879-6.43 2.525-8.482C5.845 1.205 8.6.024 12.18 0h.014c2.746.02 5.043.725 6.826 2.098 1.677 1.29 2.858 3.13 3.509 5.467l-2.04.569c-1.104-3.96-3.898-5.984-8.304-6.015-2.91.022-5.11.936-6.54 2.717C4.307 6.504 3.616 8.914 3.589 12c.027 3.086.718 5.496 2.057 7.166 1.43 1.781 3.631 2.695 6.54 2.717 2.623-.02 4.358-.631 5.8-2.045 1.647-1.613 1.618-3.593 1.09-4.798-.31-.71-.873-1.3-1.634-1.75-.192 1.352-.622 2.446-1.284 3.272-.886 1.102-2.14 1.704-3.73 1.79-1.202.065-2.361-.218-3.259-.801-1.063-.689-1.685-1.74-1.752-2.964-.065-1.19.408-2.285 1.33-3.082.88-.76 2.119-1.207 3.583-1.291a13.853 13.853 0 0 1 3.02.142c-.126-.742-.375-1.332-.75-1.757-.513-.586-1.308-.883-2.359-.89h-.029c-.844 0-1.992.232-2.721 1.32L7.734 7.847c.98-1.454 2.568-2.256 4.478-2.256h.044c3.194.02 5.097 1.975 5.287 5.388.108.046.216.094.321.142 1.49.7 2.58 1.761 3.154 3.07.797 1.82.871 4.79-1.548 7.158-1.85 1.81-4.094 2.628-7.277 2.65Z"/></svg>';
  var YTMARK = '<svg viewBox="0 0 24 24" width="18" height="18" style="vertical-align:-4px"><rect width="24" height="24" rx="6" fill="#FF0000"/><path d="M9.8 8.2l6.4 3.8-6.4 3.8z" fill="#fff"/></svg>';
  var XMARK = '<svg viewBox="0 0 24 24" width="18" height="18" style="vertical-align:-4px"><rect width="24" height="24" rx="6" fill="#000"/><path fill="#fff" d="M13.95 10.85 18.2 6h-1.5l-3.43 3.93L10.5 6H6.7l4.46 6.4L6.7 18h1.5l3.62-4.15L14.6 18h3.8l-4.45-7.15zm-1.3 1.5-.42-.6-3.6-5.05h1.65l2.7 3.78.42.6 3.5 4.9h-1.66l-3.0-4.23z"/></svg>';
  var _ttN = 'M12.53.02C13.84 0 15.14.01 16.44 0c.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z';
  var TIKTOKMARK = '<svg viewBox="0 0 24 24" width="18" height="18" style="vertical-align:-4px"><rect width="24" height="24" rx="6" fill="#010101"/><path transform="translate(4.1,3.6) scale(0.66)" fill="#25F4EE" d="'+_ttN+'"/><path transform="translate(3.1,3.0) scale(0.66)" fill="#FE2C55" d="'+_ttN+'"/><path transform="translate(3.6,3.3) scale(0.66)" fill="#fff" d="'+_ttN+'"/></svg>';

  var CONNECTED = <?= json_encode($connected, JSON_UNESCAPED_UNICODE) ?>;

  // 플랫폼별 가능한 미디어 종류 (photo=사진, video=영상)
  // 왜: "사진" 모드면 영상 전용(유튜브·틱톡) 숨기고, "영상" 모드면 영상 안 되는 곳(밴드) 숨김.
  var CAPS = {
    instagram:['photo','video'], facebook:['photo','video'], threads:['photo','video'],
    youtube:['video'], band:['photo'], twitter:['photo','video'], tiktok:['video']
  };
  var mediaMode = 'photo'; // 'photo'(사진) | 'video'(영상)
  function plats_supports(key){ return (CAPS[key]||[]).indexOf(mediaMode) >= 0; }

  // 연결 안 된 플랫폼은 기본 선택에서 제외.
  sel.plats = sel.plats.filter(function(x){ return CONNECTED[x]; });

  var AVAIL=[['instagram', IGMARK + ' 인스타'],['facebook', FBMARK + ' 페북'],['threads', THREADSMARK + ' 스레드'],['youtube', YTMARK + ' 유튜브']];
  var REVIEW=[['band', BANDMARK + ' 밴드'],['twitter', XMARK + ' 트위터'],['tiktok', TIKTOKMARK + ' 틱톡']];

  // 현재 모드(사진/영상)에 맞는 플랫폼만 칩으로 그린다.
  function renderPlats(){
    var box=$('#plats'); box.innerHTML='';
    // 이 모드에서 안 되는 플랫폼은 선택에서도 빼기.
    sel.plats = sel.plats.filter(function(x){ return plats_supports(x); });
    AVAIL.forEach(function(pr){
      if(!plats_supports(pr[0])) return; // 이 모드에서 불가 → 숨김
      var c=document.createElement('div');
      // 유튜브는 영상 모드에서만 보이며, 발행 백엔드 준비 중이라 안내 팝업.
      if(pr[0]==='youtube'){
        if(CONNECTED['youtube']){
          // 연동됨 → 영상 모드에서 선택 가능(영상을 올리면 쇼츠로 발행).
          c.className='chip'+(sel.plats.indexOf('youtube')>=0?' on':''); c.innerHTML=pr[1]+' <small>· 쇼츠</small>';
          c.title='영상을 올리면 유튜브 쇼츠로 발행돼요';
          c.onclick=function(){ var i=sel.plats.indexOf('youtube'); if(i>=0){sel.plats.splice(i,1);c.classList.remove('on');}else{sel.plats.push('youtube');c.classList.add('on');} $('#targets_csv').value=sel.plats.join(','); };
        } else {
          c.className='chip dim'; c.innerHTML=pr[1]+' <small>· 연동하기</small>'; c.title='유튜브는 영상·쇼츠로 올라가요';
          c.onclick=function(){ if(confirm('📺 유튜브는 영상·쇼츠로 올라가요.\n\n아직 연동 전이에요. 지금 연동할까요?')){ location.href='connect.php'; } };
        }
        box.appendChild(c); return;
      }
      var on=CONNECTED[pr[0]];
      if(on){
        c.className='chip'+(sel.plats.indexOf(pr[0])>=0?' on':''); c.innerHTML=pr[1];
        c.onclick=function(){ var i=sel.plats.indexOf(pr[0]); if(i>=0){sel.plats.splice(i,1);c.classList.remove('on');}else{sel.plats.push(pr[0]);c.classList.add('on');} $('#targets_csv').value=sel.plats.join(','); };
      } else {
        c.className='chip dim'; c.innerHTML=pr[1]+' <small>· 연동하기</small>'; c.title='아직 연동 전이에요';
        c.onclick=function(){ if(confirm('아직 연동 전이에요. 지금 연동할까요?')){ location.href='connect.php'; } };
      }
      box.appendChild(c);
    });
    REVIEW.forEach(function(pr){
      if(!plats_supports(pr[0])) return; // 모드 필터 (예: 틱톡=영상만, 밴드=사진만)
      var c=document.createElement('div');
      c.className='chip review';
      c.innerHTML=pr[1]+' <small>심사중</small>';
      c.title='아직 심사 중인 플랫폼이에요. 승인되면 바로 열어드릴게요.';
      c.onclick=function(){ alert('아직 심사 중인 플랫폼이에요. 승인되면 바로 열어드릴게요.'); };
      box.appendChild(c);
    });
    $('#targets_csv').value=sel.plats.join(',');
  }

  // 사진/영상 모드 토글.
  function renderModeToggle(){
    var box=$('#mediaMode'); if(!box) return; box.innerHTML='';
    [['photo','📷 사진'],['video','🎬 영상']].forEach(function(pr){
      var c=document.createElement('div'); c.className='chip'+(mediaMode===pr[0]?' on':''); c.textContent=pr[1];
      c.onclick=function(){
        if(mediaMode===pr[0]) return;
        mediaMode=pr[0];
        renderModeToggle(); renderPlats();
        // 사진/영상에 따라 업로드 영역·제목을 직접 전환(위에서 골랐으니 아래 중복 탭은 없앰).
        var isVid=(mediaMode==='video');
        if($('#md_image')) $('#md_image').style.display=isVid?'none':'block';
        if($('#md_video')) $('#md_video').style.display=isVid?'block':'none';
        if($('#mediaCardTitle')) $('#mediaCardTitle').textContent=isVid?'영상 추가':'사진 추가';
        if($('#mediaCardHint'))  $('#mediaCardHint').textContent =isVid?'(세로 9:16 권장)':'(최대 10장)';
        if(typeof clearMedia==='function') clearMedia(); // 모드 바꾸면 올린 미디어 초기화
        if(typeof renderPreview==='function') renderPreview();
      };
      box.appendChild(c);
    });
  }

  renderModeToggle();
  renderPlats();

  // 발행 방식 칩
  var PUB=[['now','지금 바로'],['schedule','예약'],['repeat','반복']];
  function buildPub(){
    var box=$('#pubChips'); box.innerHTML='';
    var avail = (mode==='direct') ? [PUB[0]] : PUB;   // 직접 쓰기는 '지금 바로'만
    var has=false;
    avail.forEach(function(pr){
      var c=document.createElement('div'); c.className='chip'+(($('#publish_mode').value===pr[0])?' kon':''); c.textContent=pr[1];
      c.onclick=function(){ $('#publish_mode').value=pr[0]; box.querySelectorAll('.chip').forEach(function(x){x.classList.remove('kon');}); c.classList.add('kon'); refreshPub(); };
      box.appendChild(c); if($('#publish_mode').value===pr[0]) has=true;
    });
    if(!has){ $('#publish_mode').value='now'; box.firstChild && box.firstChild.classList.add('kon'); }
    refreshPub();
  }
  function refreshPub(){
    var m=$('#publish_mode').value;
    $('#schedRow').style.display=(m==='schedule'||m==='repeat')?'block':'none';
    $('#repeatRow').style.display=(m==='repeat')?'block':'none';
    $('#pubBtn').innerHTML = (m==='now'?'<i class="ti ti-bolt"></i> 지금 바로 올리기':(m==='repeat'?'<i class="ti ti-repeat"></i> 반복 예약하기':'<i class="ti ti-clock"></i> 예약하기'));
  }
  // 반복 주기 칩
  [['daily','매일'],['weekly','매주']].forEach(function(pr){
    var c=document.createElement('div'); c.className='chip'+($('#repeat_rule').value===pr[0]?' kon':''); c.textContent=pr[1];
    c.onclick=function(){ $('#repeat_rule').value=pr[0]; $('#repChips').querySelectorAll('.chip').forEach(function(x){x.classList.remove('kon');}); c.classList.add('kon'); };
    $('#repChips').appendChild(c);
  });

  function updateBtn(){ $('#aiBtnTxt').textContent='AI 후보 생성하기'; }

  // 추천 후보 패널이 커진 만큼만 미리보기를 아래로 밀기 (스페이서를 그만큼 줄임)
  var _spBase=640, _panelBase=0;
  function adjustSpacer(){
    var sp=document.querySelector('.pv-spacer'), pn=$('#aiPanel'); if(!sp||!pn) return;
    if(!_panelBase) _panelBase=pn.offsetHeight;
    var grow=pn.offsetHeight-_panelBase;
    sp.style.height=Math.max(0,_spBase-Math.max(0,grow))+'px';
  }
  window.addEventListener('load',function(){ var pn=$('#aiPanel'); if(pn) _panelBase=pn.offsetHeight; });

  function showMsg(kind,text){ var m=$('#aiMsg'); m.className='msg '+kind; m.style.display='block'; m.textContent=text; }

  $('#aiBtn').onclick=function(){ aiGenerate(); };

  async function aiGenerate(){
    var btn=$('#aiBtn'); var body='tone='+encodeURIComponent(sel.tone);
    body+='&mode=guide&biz='+encodeURIComponent(BIZ)+'&kind='+encodeURIComponent(sel.kind)+'&core='+encodeURIComponent($('#core').value.trim());
    btn.disabled=true; $('#aiBtnTxt').textContent='생성 중…'; $('#panelEmpty').style.display='none';
    $('#aiOptions').innerHTML='<div class="panel-loading"><div class="spinner"></div><b>AI가 후보를 만들고 있어요…</b><br>보통 5~10초 걸려요</div>';
    adjustSpacer();
    try{
      var resp=await fetch('ai_generate.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body});
      var data=await resp.json();
      if(data.image){ addAiUrl(data.image); }
      if(data.type==='options'){ renderOptions(data.items); showMsg('ok','✓ 마음에 드는 후보를 누르면 글 내용에 채워져요.'); }
      else if(data.type==='question'){ $('#aiOptions').innerHTML=''; showMsg('q','🤔 '+data.text); $('#panelEmpty').style.display='block'; }
      else { $('#aiOptions').innerHTML=''; showMsg('e', data.text||'문제가 발생했어요.'); $('#panelEmpty').style.display='block'; }
    }catch(e){ $('#aiOptions').innerHTML=''; showMsg('e','요청에 실패했어요.'); $('#panelEmpty').style.display='block'; }
    btn.disabled=false; updateBtn(); adjustSpacer();
  }

  function renderOptions(items){
    var box=$('#aiOptions'); box.innerHTML='';
    items.forEach(function(text,i){
      var d=document.createElement('div'); d.className='cand';
      d.innerHTML=(i===0?'<div class="badge">최고의 매칭</div>':'')+'<div class="tone"><i class="ti ti-pencil"></i> 후보 '+(i+1)+'</div>';
      var pp=document.createElement('div'); pp.className='ctext'; pp.textContent=text; d.appendChild(pp);
      d.onclick=function(){ document.querySelectorAll('.cand').forEach(function(z){z.classList.remove('sel');}); d.classList.add('sel'); $('#content').value=text; if(typeof renderPreview==='function') renderPreview(); showMsg('ok','✓ 후보 '+(i+1)+'를 골랐어요.'); $('#content').scrollIntoView({behavior:'smooth',block:'center'}); };
      box.appendChild(d);
    });
    adjustSpacer();
  }

  function esc(s){ return (s||'').replace(/[&<>]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;'}[c];}); }

  // ── 사진 여러 장 (최대 10) — 각 사진 오른쪽 위 ×로 빼기 가능 ──
  var aiUrls = [];        // AI 이미지 URL 목록
  var pickedFiles = [];   // 업로드한 사진 File 목록 (빼기 가능하도록 직접 관리)
  var pvVideoUrl = '';    // 미리보기용 영상 주소(영상 모드)
  function imgMsg(kind,text){ var m=$('#aiImgMsg'); m.className='msg '+kind; m.style.display='block'; m.textContent=text; }
  function totalCount(){ return pickedFiles.length + aiUrls.length; }

  function syncAiInputs(){
    var c=$('#aiUrls'); c.innerHTML='';
    aiUrls.forEach(function(u){ var i=document.createElement('input'); i.type='hidden'; i.name='image_urls[]'; i.value=u; c.appendChild(i); });
  }
  // 실제 제출되는 파일 입력(input.files)을 pickedFiles로 다시 채운다.
  function rebuildInput(){
    try{ var dt=new DataTransfer(); pickedFiles.forEach(function(f){ dt.items.add(f); }); $('#imgFile').files=dt.files; }catch(e){}
  }
  function thumbWrap(setSrc, onRemove){
    var w=document.createElement('div'); w.className='thwrap';
    w.onclick=function(e){ e.stopPropagation(); }; // 썸네일 클릭이 파일창을 열지 않게
    var im=document.createElement('img'); im.className='thmb'; setSrc(im); w.appendChild(im);
    var x=document.createElement('span'); x.className='thx'; x.textContent='×'; x.title='사진 빼기';
    x.onclick=function(e){ e.stopPropagation(); onRemove(); };
    w.appendChild(x); return w;
  }
  function renderThumbs(){
    var box=$('#thumbs'); box.innerHTML='';
    pickedFiles.forEach(function(f,idx){
      box.appendChild(thumbWrap(
        function(im){ var r=new FileReader(); r.onload=function(e){ im.src=e.target.result; }; r.readAsDataURL(f); },
        function(){ pickedFiles.splice(idx,1); rebuildInput(); renderThumbs(); }
      ));
    });
    aiUrls.forEach(function(u,idx){
      box.appendChild(thumbWrap(
        function(im){ im.src=u; },
        function(){ aiUrls.splice(idx,1); syncAiInputs(); renderThumbs(); }
      ));
    });
    var n=totalCount();
    box.style.display = n ? 'grid' : 'none';
    $('#imgCount').textContent = n ? ('사진 '+n+'장'+(n>10?' — 10장을 넘었어요! 10장까지만 올라가요':' / 최대 10')) : '';
    $('#imgCount').style.color = (n>10) ? '#c0392b' : 'var(--out)';
    if(typeof renderPreview==='function') renderPreview();
  }
  function onPickImages(inp){
    Array.prototype.forEach.call(inp.files, function(f){ pickedFiles.push(f); });
    if(totalCount() > 10){ alert('사진은 최대 10장까지예요. 넘는 사진은 ×로 빼주세요.'); }
    rebuildInput();
    renderThumbs();
  }
  function addAiUrl(u){
    if(totalCount() >= 10){ imgMsg('e','사진이 이미 10장이에요. 더는 못 넣어요.'); return; }
    aiUrls.push(u); syncAiInputs(); renderThumbs();
  }
  function clearVideo(){ var v=$('#vidFile'); if(v)v.value=''; pvVideoUrl=''; $('#vidPreview').style.display='none'; if(typeof renderPreview==='function') renderPreview(); }
  function clearMedia(){ pickedFiles=[]; rebuildInput(); aiUrls=[]; syncAiInputs(); renderThumbs(); clearVideo(); }

  function previewVideo(inp){
    if(inp.files && inp.files[0]){
      pvVideoUrl = URL.createObjectURL(inp.files[0]);
      $('#vidPreview').style.display='block';
      $('#vidPreview').innerHTML='🎬 '+esc(inp.files[0].name)+' <a href="#" onclick="clearVideo();return false;" style="color:var(--pri);margin-left:6px;">빼기</a>';
      if(typeof renderPreview==='function') renderPreview();
    }
  }
  // 미디어 입력 탭 (이미지/영상)
  document.querySelectorAll('#mediaTabs .tab').forEach(function(t){
    t.onclick=function(){
      var md=t.getAttribute('data-md');
      document.querySelectorAll('#mediaTabs .tab').forEach(function(x){x.classList.remove('on');}); t.classList.add('on');
      $('#md_image').style.display=(md==='image')?'block':'none';
      $('#md_video').style.display=(md==='video')?'block':'none';
      clearMedia();
    };
  });
  function closeAiPanel(){ $('#aiImgPanel').style.display='none'; }
  function toggleAiPanel(){
    if($('#aiImgPanel').style.display==='block'){ closeAiPanel(); return; }
    openAiPanel();
  }
  function openAiPanel(){
    if(totalCount() >= 10){ imgMsg('e','사진이 이미 10장이에요.'); return; }
    $('#aiImgPanel').style.display='block';
    fetchIdeas();
    var p=$('#aiPrompt'); if(p) p.focus();
  }
  async function fetchIdeas(){
    var box=$('#aiIdeas'); box.innerHTML='<span class="hint">추천 가져오는 중…</span>';
    var core=($('#core')?$('#core').value.trim():''); var content=$('#content').value.trim();
    try{
      var resp=await fetch('ai_imgidea.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'core='+encodeURIComponent(core)+'&content='+encodeURIComponent(content)});
      var data=await resp.json();
      box.innerHTML='';
      (data.ideas||[]).forEach(function(idea){
        var c=document.createElement('div'); c.className='chip'; c.textContent=idea;
        c.onclick=function(){ $('#aiPrompt').value=idea; };
        box.appendChild(c);
      });
      if(!(data.ideas||[]).length){ box.innerHTML='<span class="hint">핵심 정보를 적으면 더 좋은 추천이 나와요. 직접 입력해도 돼요.</span>'; }
    }catch(e){ box.innerHTML='<span class="hint">추천을 못 가져왔어요. 직접 입력해도 돼요.</span>'; }
  }
  // 이미지 스타일 선택 — 새 이미지 만들기 vs 내 사진을 카드뉴스로
  var decoMode='new';
  (function(){
    var HINTS={'new':'설명을 바탕으로 글자 없는 새 사진을 만들어요.',
               'card':'올려둔 사진(첫 번째 장)은 그대로 두고, AI가 뽑은 카피 문구만 글자로 얹어요. 원본은 변형되지 않아요.'};
    var box=$('#decoChips'); if(!box) return;
    [['new','🖼 새 이미지 만들기']].forEach(function(pr){
      var c=document.createElement('div'); c.className='chip'+(decoMode===pr[0]?' kon':''); c.textContent=pr[1];
      c.onclick=function(){ decoMode=pr[0]; box.querySelectorAll('.chip').forEach(function(x){x.classList.remove('kon');}); c.classList.add('kon'); $('#decoHint').textContent=HINTS[pr[0]]; };
      box.appendChild(c);
    });
    $('#decoHint').textContent=HINTS['new'];
  })();

  // 사진을 1080×1350 이하 JPEG으로 줄여서 전송 (업로드 용량 제한 회피)
  function shrinkImage(file){
    return new Promise(function(res){
      var img=new Image();
      img.onload=function(){
        var w=img.width,h=img.height,r=Math.min(1,1080/w,1350/h); w=Math.round(w*r); h=Math.round(h*r);
        var cv=document.createElement('canvas'); cv.width=w; cv.height=h;
        cv.getContext('2d').drawImage(img,0,0,w,h);
        cv.toBlob(function(b){ res(b||file); },'image/jpeg',0.9);
      };
      img.onerror=function(){ res(file); };
      img.src=URL.createObjectURL(file);
    });
  }

  async function aiImage(){
    if(totalCount() >= 10){ imgMsg('e','사진이 이미 10장이에요.'); return; }
    var prompt=($('#aiPrompt')?$('#aiPrompt').value.trim():'');
    var content=$('#content').value.trim();
    var core=($('#core')?$('#core').value.trim():'');
    if(!prompt && !content && !core){ imgMsg('e','이미지 설명을 적거나, 핵심 정보·글을 먼저 적어주세요.'); return; }
    var isCard=(decoMode==='card'), srcFile=null, srcUrl='';
    if(isCard){
      if(pickedFiles.length) srcFile=pickedFiles[0];
      else if(aiUrls.length) srcUrl=aiUrls[0];
      else { imgMsg('e','카드뉴스로 만들 사진을 먼저 올려주세요. (올린 사진 중 첫 번째 장이 사용돼요)'); return; }
    }
    var btn=$('#aiMakeBtn'); if(btn){ btn.disabled=true; btn.innerHTML='<i class="ti ti-loader-2"></i> 만드는 중…'; }
    imgMsg('ok', isCard ? '카드뉴스 만드는 중… (원본은 그대로, 글자만 얹어요)' : '이미지 만드는 중… (30초쯤 걸려요)');
    try{
      var resp;
      if(isCard && srcFile){
        var blob=await shrinkImage(srcFile);
        var fd=new FormData();
        fd.append('photo', blob, 'photo.jpg');
        fd.append('deco','card'); fd.append('prompt',prompt); fd.append('content',content); fd.append('core',core);
        resp=await fetch('ai_image.php',{method:'POST',body:fd});
      } else {
        var body='prompt='+encodeURIComponent(prompt)+'&content='+encodeURIComponent(content)+'&core='+encodeURIComponent(core)+'&deco='+encodeURIComponent(decoMode);
        if(srcUrl) body+='&image_url='+encodeURIComponent(srcUrl);
        resp=await fetch('ai_image.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body});
      }
      var raw=await resp.text(); var data=null;
      try{ data=JSON.parse(raw); }catch(_){}
      if(!data){ imgMsg('e','서버 응답 오류(HTTP '+resp.status+'). 잠시 후 다시 시도해주세요.'); }
      else if(data.type==='image'){ addAiUrl(data.url); imgMsg('ok', isCard?'✓ 카드뉴스 이미지를 추가했어요.':'✓ 이미지를 추가했어요.'); $('#aiPrompt').value=''; }
      else { imgMsg('e', data.text||'이미지 생성에 실패했어요.'); }
    }catch(e){ imgMsg('e','요청에 실패했어요. 인터넷 연결을 확인하고 다시 시도해주세요.'); }
    if(btn){ btn.disabled=false; btn.innerHTML='<i class="ti ti-sparkles"></i> 이 설명으로 만들기'; }
  }

  // ── ✨ 이 글로 사진 꾸미기: 올린 사진 + 지금 글의 핵심 → 홍보물 카드(서버 합성, 안 깨짐) ──
  async function decorateWithText(){
    var content=$('#content').value.trim();
    if(!pickedFiles.length){ imgMsg('e','꾸밀 사진을 먼저 올려주세요.'); return; }
    if(!content){ imgMsg('e','먼저 글을 채워주세요 (추천 후보를 누르거나 직접 작성).'); return; }
    if(totalCount() >= 10){ imgMsg('e','사진이 이미 10장이에요.'); return; }
    var btn=$('#decoBtn'); if(btn){ btn.disabled=true; btn.innerHTML='<i class="ti ti-loader-2"></i> 꾸미는 중…'; }
    showLoad('홍보물 만드는 중이에요…','AI가 디자인하고 글자 검사까지 해요 · 20~40초 걸려요');
    imgMsg('ok','이 글로 사진을 홍보물로 꾸미는 중이에요…');
    try{
      var blob=await shrinkImage(pickedFiles[0]);
      var fd=new FormData();
      fd.append('photo', blob, 'photo.jpg');
      fd.append('deco','card');
      fd.append('content',content);
      fd.append('core', ($('#core')?$('#core').value.trim():''));
      var resp=await fetch('ai_image.php',{method:'POST',body:fd});
      var raw=await resp.text(); var data=null; try{ data=JSON.parse(raw); }catch(_){}
      if(data && data.type==='image'){
        addAiUrl(data.url);
        if(data.src==='gemini_card'){ imgMsg('ok','✓ 제미나이가 디자인한 홍보물이에요! 미리보기에서 확인하세요.'); }
        else if(data.src==='gemini_card_warn'){ imgMsg('q','✓ 제미나이가 디자인했어요. 글자가 일부 깨졌을 수 있으니 미리보기에서 꼭 확인하세요. (이상하면 다시 누르면 새로 만들어요)'); }
        else { imgMsg('ok','✓ 홍보물을 만들었어요. (제미나이 연결이 안 돼서 기본 카드로 만들었어요)'); }
        if(typeof renderPreview==='function') renderPreview();
      }
      else { imgMsg('e', (data&&data.text)||'꾸미기에 실패했어요. 잠시 후 다시 시도해주세요.'); }
    }catch(e){ imgMsg('e','요청에 실패했어요. 다시 시도해주세요.'); }
    hideLoad();
    if(btn){ btn.disabled=false; btn.innerHTML='<i class="ti ti-wand"></i> ✨ 이 글로 사진 꾸미기 (홍보물)'; }
  }

  // ── 플랫폼별 미리보기 ──
  var STORE = <?= json_encode($p['store_name'], JSON_UNESCAPED_UNICODE) ?> || '우리 가게';
  var pvTab = 'instagram';
  var pvIdx = 0;   // 미리보기에서 보고 있는 사진 번호(캐러셀)
  function getPreviewImages(){
    var arr=[];
    pickedFiles.forEach(function(f){ arr.push(URL.createObjectURL(f)); });
    aiUrls.forEach(function(u){ arr.push(u); });
    return arr;
  }
  window.pvMove=function(d){ var imgs=getPreviewImages(); if(imgs.length<2) return; pvIdx=(pvIdx+d+imgs.length)%imgs.length; renderPreview(); };
  function pvImageBlock(imgs, cls){
    if(!imgs.length) return '';
    if(pvIdx>=imgs.length) pvIdx=0;
    var nav = imgs.length>1
      ? '<div class="pv-nav l" onclick="pvMove(-1)">‹</div><div class="pv-nav r" onclick="pvMove(1)">›</div><div class="pv-count">'+(pvIdx+1)+'/'+imgs.length+'</div>'
      : '';
    return '<div class="pv-imgwrap"><img class="pv-img '+(cls||'')+'" src="'+imgs[pvIdx]+'">'+nav+'</div>';
  }
  function pvDots(imgs){
    if(imgs.length<2) return '';
    return '<div class="pv-dots">'+imgs.map(function(_,i){return '<span class="'+(i===pvIdx?'on':'')+'"></span>';}).join('')+'</div>';
  }
  function renderPreview(){
    var body=$('#pvBody'); if(!body) return;
    var cap=$('#content').value.trim();
    var imgs=getPreviewImages();
    var isVid=(mediaMode==='video');
    var name=STORE, init=(name||'가').charAt(0);
    var hasMedia = isVid ? !!pvVideoUrl : (imgs.length>0);
    if(!cap && !hasMedia){ body.innerHTML='<div class="pv-empty">글과 '+(isVid?'영상':'사진')+'을 넣으면<br>여기에 미리보기가 떠요</div>'; return; }

    // 미디어 블록 — 영상 모드면 <video>, 사진 모드면 사진(캐러셀).
    function media(cls){
      if(isVid){
        return pvVideoUrl
          ? '<div class="pv-imgwrap"><video class="pv-img '+(cls||'')+'" src="'+pvVideoUrl+'" controls muted playsinline></video></div>'
          : '<div class="pv-empty">영상을 올리면 여기 미리보기가 떠요</div>';
      }
      return imgs.length ? pvImageBlock(imgs,cls) : '';
    }
    var dots = isVid ? '' : pvDots(imgs);

    var h='';
    if(pvTab==='instagram'){
      h='<div class="pv"><div class="pv-head"><div class="pv-av">'+esc(init)+'</div><div class="pv-name">'+esc(name)+'</div></div>'
        +(hasMedia?media(''):'<div class="pv-empty">인스타는 사진·영상이 필수예요</div>')
        +dots
        +'<div class="pv-act"><i class="ti ti-heart"></i><i class="ti ti-message-circle"></i><i class="ti ti-send"></i></div>'
        +(cap?'<div class="pv-cap"><b>'+esc(name)+'</b> '+esc(cap)+'</div>':'')+'</div>';
    } else if(pvTab==='facebook'){
      h='<div class="pv"><div class="pv-head"><div class="pv-av fb">'+esc(init)+'</div><div><div class="pv-name">'+esc(name)+'</div><div class="pv-sub">방금 전 · 🌐</div></div></div>'
        +(cap?'<div class="pv-cap" style="padding-top:0">'+esc(cap)+'</div>':'')
        +media('fb')+dots
        +'<div class="pv-act"><i class="ti ti-thumb-up"></i><i class="ti ti-message-circle"></i><i class="ti ti-share-3"></i></div></div>';
    } else if(pvTab==='threads'){
      h='<div class="pv"><div class="pv-head"><div class="pv-av" style="background:#000">'+esc(init)+'</div><div><div class="pv-name">'+esc(name)+'</div><div class="pv-sub">스레드</div></div></div>'
        +(cap?'<div class="pv-cap" style="padding-top:0">'+esc(cap)+'</div>':'')
        +media('')+dots
        +'<div class="pv-act"><i class="ti ti-heart"></i><i class="ti ti-message-circle"></i><i class="ti ti-repeat"></i><i class="ti ti-send"></i></div></div>';
    } else if(pvTab==='youtube'){
      if(!isVid){
        h='<div class="pv"><div class="pv-empty" style="padding:46px 16px;line-height:1.7;">유튜브는 <b>영상</b>만 올라가요.<br>위에서 <b>🎬 영상</b>을 선택하고<br>영상을 올려주세요.</div></div>';
      } else {
        h='<div class="pv" style="max-width:260px;margin:0 auto;">'
          +(pvVideoUrl
              ? '<div class="pv-imgwrap"><video class="pv-img" style="aspect-ratio:9/16;object-fit:cover" src="'+pvVideoUrl+'" controls muted playsinline></video></div>'
              : '<div class="pv-empty" style="aspect-ratio:9/16;display:flex;align-items:center;justify-content:center;">영상을 올리면<br>쇼츠 미리보기가 떠요</div>')
          +'<div class="pv-cap"><b>'+esc(cap?cap.split('\n')[0]:'(제목)')+'</b></div>'
          +'<div class="pv-more">📺 쇼츠로 올라가요 · 세로 9:16 권장</div></div>';
      }
    } else { // band
      h='<div class="pv"><div class="pv-head"><div class="pv-av bd">N</div><div><div class="pv-name">'+esc(name)+'</div><div class="pv-sub">밴드</div></div></div>'
        +(cap?'<div class="pv-cap" style="padding-top:0">'+esc(cap)+'</div>':'')
        +(imgs.length?'<img class="pv-img fb" src="'+imgs[0]+'">':'')
        +'<div class="pv-more">밴드는 글 + 첫 사진만 올라가요'+(imgs.length>1?' (여러 장 중 1장)':'')+'</div></div>';
    }
    body.innerHTML=h;
  }
  document.querySelectorAll('#pvTabs .tab').forEach(function(t){
    t.onclick=function(){ pvTab=t.getAttribute('data-pv'); document.querySelectorAll('#pvTabs .tab').forEach(function(x){x.classList.remove('on');}); t.classList.add('on'); renderPreview(); };
  });
  $('#content').addEventListener('input', renderPreview);

  // 드래그앤드롭으로 사진 추가
  (function(){
    var dz=$('#dropzone'); if(!dz) return;
    dz.onclick=function(){ $('#imgFile').click(); };
    ['dragenter','dragover'].forEach(function(ev){ dz.addEventListener(ev,function(e){ e.preventDefault(); dz.classList.add('over'); }); });
    ['dragleave','dragend'].forEach(function(ev){ dz.addEventListener(ev,function(e){ e.preventDefault(); dz.classList.remove('over'); }); });
    dz.addEventListener('drop',function(e){
      e.preventDefault(); dz.classList.remove('over');
      var files=e.dataTransfer&&e.dataTransfer.files; if(!files||!files.length) return;
      Array.prototype.forEach.call(files,function(f){ if(f.type.indexOf('image/')===0) pickedFiles.push(f); });
      if(totalCount()>10){ alert('사진은 최대 10장까지예요. 넘는 사진은 ×로 빼주세요.'); }
      rebuildInput(); renderThumbs();
    });
  })();

  // ── 로딩 오버레이 ──
  function showLoad(t,s){ var o=$('#loadOverlay'); if(!o) return; $('#loadTitle').textContent=t||'처리 중이에요…'; $('#loadSub').textContent=s||'잠시만 기다려 주세요'; o.classList.add('on'); }
  function hideLoad(){ var o=$('#loadOverlay'); if(o) o.classList.remove('on'); }
  (function(){
    var f=document.querySelector('form[action="save_post.php"]'); if(!f) return;
    f.addEventListener('submit', function(){
      var m=$('#publish_mode')?$('#publish_mode').value:'now';
      if(m==='now') showLoad('발행 중이에요…','SNS에 올리는 중이라 몇 초 걸려요');
      else if(m==='repeat') showLoad('반복 예약 등록 중…','잠시만요');
      else showLoad('예약 저장 중…','잠시만요');
    });
  })();

  buildPub(); // 초기 발행 방식 칩
  renderPreview(); // 초기 미리보기

  // 추천 후보 라벨 → "무엇을 알릴까요?" 종류 칩 자동 선택.
  function selectKindByLabel(label){
    if(!label || typeof KINDS==='undefined') return;
    var clean=String(label).replace(/[^가-힣a-zA-Z0-9·]/g,'').trim();
    if(!clean) return;
    var match=null;
    KINDS.forEach(function(k){ var kc=String(k).replace(/\s/g,''); if(clean.indexOf(kc)>=0 || kc.indexOf(clean)>=0) match=k; });
    if(!match) return;
    sel.kind=match;
    var box=document.getElementById('kinds');
    if(box){ box.querySelectorAll('.chip').forEach(function(x){ x.classList.remove('on','kon'); if(x.textContent.trim()===match) x.classList.add('kon'); }); }
  }

  // 들어오면 "제미나이 추천 후보" 패널에 우리 가게 맞춤 멘트를 미리 채워둠(누르면 글에 들어감).
  (function(){
    var box=$('#aiOptions'), content=$('#content'), empty=$('#panelEmpty');
    if(!box||!content) return;
    fetch('notes_api.php').then(function(r){return r.json();}).then(function(j){
      if(!(j&&j.ok&&j.notes&&j.notes.length)) return;
      if(box.children.length) return;            // 이미 AI 후보가 떠 있으면 안 덮음
      if(empty) empty.style.display='none';
      j.notes.forEach(function(n){
        var d=document.createElement('div'); d.className='cand';
        var tone=document.createElement('div'); tone.className='tone';
        tone.innerHTML='<i class="ti ti-bulb"></i> ';
        tone.appendChild(document.createTextNode(n.label||'추천 멘트'));
        d.appendChild(tone);
        var pp=document.createElement('div'); pp.className='ctext'; pp.textContent=n.text; d.appendChild(pp);
        d.onclick=function(){
          document.querySelectorAll('.cand').forEach(function(z){z.classList.remove('sel');});
          d.classList.add('sel'); content.value=n.text;
          selectKindByLabel(n.label);
          if(typeof renderPreview==='function') renderPreview();
          if(typeof showMsg==='function') showMsg('ok','✓ 추천 멘트를 글에 채웠어요. (종류도 맞췄어요)');
          content.scrollIntoView({behavior:'smooth',block:'center'});
        };
        box.appendChild(d);
      });
      if(typeof adjustSpacer==='function') adjustSpacer();
    }).catch(function(){});
  })();
</script>
</body>
</html>