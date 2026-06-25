<?php
/**
 * auto.php - "사진 1~3장 + 멘트 + 시간 + 플랫폼 + 스타일 -> 미리보기 -> 예약" 진입 화면.
 * 똑똑한 기본값으로 "사진만 올리면 바로" 진행되게 하고, 시간은 빠른선택 칩으로 받는다.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/lib_channels.php';
require_once __DIR__ . '/nav.php';
require_login();
$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }
$uid = (int) $_SESSION['user_id'];

// 이미지 카드라 영상 전용 유튜브는 제외. 연동된 것만 기본 선택(A: 기본값).
$plats = [
    'instagram' => ['인스타그램', get_channel($uid, 'instagram') !== null],
    'facebook'  => ['페이스북',   get_channel($uid, 'facebook')  !== null],
    'threads'   => ['스레드',     get_channel($uid, 'threads')   !== null],
    'band'      => ['네이버 밴드', get_channel($uid, 'band')      !== null],
];
$anyOn = false;
foreach ($plats as $v) { if ($v[1]) { $anyOn = true; break; } }

$styles = ['clean' => '🤍 깔끔', 'warm' => '🧡 감성', 'pop' => '🎉 발랄', 'sale' => '🔥 세일강조', 'luxury' => '🖤 고급'];
?>
<!DOCTYPE html>
<html lang="ko"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>자동 카드뉴스 예약 — SNS Auto</title>
<link rel="stylesheet" href="app.css">
<style>
  .pill{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border:1px solid var(--high);
        border-radius:9999px;cursor:pointer;font-size:13px;background:#fff;user-select:none;margin:0 6px 8px 0;}
  .pill input{margin:0;} .pill.off{opacity:.5;}
  .tchip,.styleChip{padding:8px 14px;border:1px solid var(--high);border-radius:9999px;cursor:pointer;
        font-size:13px;background:#fff;margin:0 6px 8px 0;display:inline-block;user-select:none;}
  .tchip.on,.styleChip.on{border-color:var(--pri);color:var(--pri);font-weight:700;background:#f3f0ff;}
  .thumbs{display:flex;gap:8px;flex-wrap:wrap;margin:10px 0;}
  .thumbs img{width:84px;height:105px;object-fit:cover;border-radius:10px;border:1px solid var(--high);}
</style>
</head><body>
<?php render_shell_open('auto', $p); ?>
<div class="wrap" style="max-width:600px">
  <div class="card">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
      <h1 class="title" style="margin:0;">⚡ 콘텐츠 만들기</h1>
      <span style="display:flex;gap:14px;white-space:nowrap;">
        <a href="compose.php" style="font-size:13px;color:var(--out);font-weight:700;">✎ 직접·고급</a>
        <a href="scheduled.php" style="font-size:13px;color:var(--pri);font-weight:700;">예약 목록 →</a>
      </span>
    </div>
    <p class="subtle">사진을 올리면 AI가 <b>글·카드</b>를 만들어 <b>미리보기</b>로 보여줘요. 확인하고 예약하면 정한 시간에 자동으로 올라가요.
      <br>나머지는 기본값이라 <b>사진만 올려도</b> 바로 돼요. 여러 장(최대 3장)이면 캐러셀로 올라가요.</p>

    <?php if (!$anyOn): ?>
      <div class="warnbox" style="margin:14px 0;">
        <i class="ti ti-info-circle"></i> 연동된 플랫폼이 없어요. 먼저 <a href="connect.php">채널 연동</a>을 해주세요.
      </div>
    <?php endif; ?>

    <form action="auto_post.php" method="post" enctype="multipart/form-data" id="autoForm">

      <label class="field" style="display:block;margin:4px 0 8px;">사진 (최대 3장)</label>
      <input type="file" name="photos[]" id="photos" accept="image/png,image/jpeg,image/webp" multiple required
             style="display:block;width:100%;margin-bottom:6px;">
      <div class="thumbs" id="thumbs"></div>

      <label class="field" style="display:block;margin:14px 0 8px;">무엇을 알릴까요? <span style="color:var(--out);font-weight:400">(고르면 AI가 그 내용으로 써줘요 · 안 골라도 돼요)</span></label>
      <div id="typeChips" style="margin-bottom:8px;">
        <span class="styleChip" data-t="신메뉴·신상품 소개">🆕 신메뉴·신상품</span>
        <span class="styleChip" data-t="할인·이벤트 안내">🔖 할인·이벤트</span>
        <span class="styleChip" data-t="오늘의 추천">👍 오늘의 추천</span>
        <span class="styleChip" data-t="신규 오픈 알림">🎉 신규 오픈</span>
        <span class="styleChip" data-t="공지·휴무 안내">📢 공지·휴무</span>
        <span class="styleChip" data-t="감사·인사">💬 감사·인사</span>
        <span class="styleChip" data-t="단골 재방문 유도">🔁 재방문 유도</span>
        <span class="styleChip" data-t="예약·주문 안내">📅 예약·주문</span>
      </div>
      <input type="hidden" name="promo_type" id="promo_type" value="">
      <div id="typeExample" style="display:none;background:#f3f0ff;border:1px solid var(--high);border-radius:10px;padding:11px 13px;margin:2px 0 10px;">
        <div style="font-size:12px;color:var(--pri);font-weight:700;margin-bottom:4px;">💡 이렇게 나와요 <span id="typeExampleLoading" style="color:var(--out);font-weight:400;"></span></div>
        <div id="typeExampleText" style="font-size:13px;color:#333;line-height:1.55;white-space:pre-wrap;"></div>
        <button type="button" id="typeExampleUse" class="btn btn-ghost" style="margin-top:8px;padding:6px 12px;font-size:13px;">이 멘트로 쓰기 ✎</button>
      </div>
      <label class="field" style="display:block;margin:14px 0 8px;">직접 쓰기 <span style="color:var(--out);font-weight:400">(위에 없는 내용이면 · 아는 대로 한 줄, 비우면 AI가 알아서)</span></label>
      <textarea name="note" id="note" rows="3" placeholder="예: 오늘 저녁 7시까지 삼겹살 1+1!"
                style="width:100%;padding:10px;border:1px solid var(--high);border-radius:10px;resize:vertical;font-family:inherit;"></textarea>
      <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:var(--out);margin:6px 0 2px;">
        <input type="checkbox" name="note_raw" value="1"> 이 멘트를 AI가 다듬지 않고 글에 그대로 사용
      </label>

      <label class="field" style="display:block;margin:14px 0 8px;">발행 플랫폼</label>
      <div style="margin-bottom:6px;">
        <?php foreach ($plats as $key => $v): ?>
          <label class="pill<?= $v[1] ? '' : ' off' ?>">
            <input type="checkbox" name="targets[]" value="<?= $key ?>" <?= $v[1] ? 'checked' : '' ?>>
            <?= htmlspecialchars($v[0]) ?><?= $v[1] ? '' : ' <span style="color:var(--out);font-size:11px">(연동 전)</span>' ?>
          </label>
        <?php endforeach; ?>
      </div>

      <label class="field" style="display:block;margin:14px 0 8px;">꾸미기 스타일</label>
      <input type="hidden" name="style" id="style" value="clean">
      <div id="styleChips" style="margin-bottom:6px;">
        <?php foreach ($styles as $key => $label): ?>
          <span class="styleChip<?= $key === 'clean' ? ' on' : '' ?>" data-k="<?= $key ?>"><?= $label ?></span>
        <?php endforeach; ?>
      </div>

      <label class="field" style="display:block;margin:14px 0 8px;">발행 시간</label>
      <div id="timeChips" style="margin-bottom:6px;">
        <span class="tchip on" data-mode="tonight"></span>
        <span class="tchip" data-mode="tomorrow9">내일 오전 9시</span>
        <span class="tchip" data-mode="custom">직접 선택</span>
      </div>
      <div id="customTime" style="display:none;gap:8px;margin:6px 0 0;">
        <input type="date" id="cDate" style="padding:10px;border:1px solid var(--high);border-radius:10px;">
        <input type="time" id="cTime" style="padding:10px;border:1px solid var(--high);border-radius:10px;">
      </div>
      <!-- 실제 제출되는 값(칩이 채워줌) -->
      <input type="hidden" name="sched_date" id="sched_date">
      <input type="hidden" name="sched_time" id="sched_time">
      <p class="subtle" id="timeEcho" style="font-size:12px;margin:8px 0 0;"></p>

      <label class="field" style="display:block;margin:14px 0 8px;">반복</label>
      <select name="repeat_rule"
              style="width:100%;padding:10px;border:1px solid var(--high);border-radius:10px;margin-bottom:16px;">
        <option value="none">한 번만</option>
        <option value="daily">매일 같은 시간</option>
        <option value="weekly">매주 같은 요일·시간</option>
      </select>

      <button type="submit" class="btn btn-primary" id="goBtn" <?= $anyOn ? '' : 'disabled' ?>
              style="width:100%;">⚡ 카드 만들기 (미리보기)</button>
      <p class="subtle" style="margin-top:10px;font-size:12px;">
        ※ 사진 수만큼 카드를 만들어요(장당 20~40초). 다음 화면에서 보고 예약하면 돼요.
      </p>
    </form>
  </div>
</div>
<script>
function pad(n){ return (n<10?'0':'')+n; }
function fmt(d){ return d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate()); }

// --- 시간 빠른선택(B) ---
var sd=document.getElementById('sched_date'), st=document.getElementById('sched_time'),
    echo=document.getElementById('timeEcho'), custom=document.getElementById('customTime'),
    cD=document.getElementById('cDate'), cT=document.getElementById('cTime');

// '오늘 저녁 7시'는 이미 지났으면 '내일 저녁 7시'로.
var now=new Date(), tonight=new Date(); tonight.setHours(19,0,0,0);
var tonightLabel='오늘 저녁 7시';
if(tonight<=now){ tonight.setDate(tonight.getDate()+1); tonightLabel='내일 저녁 7시'; }
document.querySelector('.tchip[data-mode=tonight]').textContent=tonightLabel;

var tom9=new Date(); tom9.setDate(tom9.getDate()+1); tom9.setHours(9,0,0,0);

function setTime(date,time,label){
  sd.value=date; st.value=time;
  echo.textContent='→ '+date+' '+time+(label?(' ('+label+')'):'');
}
function applyMode(mode){
  if(mode==='tonight'){ custom.style.display='none'; setTime(fmt(tonight),'19:00',tonightLabel); }
  else if(mode==='tomorrow9'){ custom.style.display='none'; setTime(fmt(tom9),'09:00','내일 오전 9시'); }
  else { // custom
    custom.style.display='flex';
    if(!cD.value){ cD.value=fmt(tom9); } if(!cT.value){ cT.value='12:00'; }
    setTime(cD.value,cT.value,'직접 선택');
  }
}
document.querySelectorAll('#timeChips .tchip').forEach(function(c){
  c.addEventListener('click',function(){
    document.querySelectorAll('#timeChips .tchip').forEach(function(x){x.classList.remove('on');});
    c.classList.add('on'); applyMode(c.getAttribute('data-mode'));
  });
});
cD.addEventListener('change',function(){ setTime(cD.value,cT.value||'12:00','직접 선택'); });
cT.addEventListener('change',function(){ setTime(cD.value||fmt(tom9),cT.value,'직접 선택'); });
applyMode('tonight'); // 기본값(A)

// --- 사진 미리보기(최대 3) ---
var inp=document.getElementById('photos'), tb=document.getElementById('thumbs');
inp.addEventListener('change',function(){
  tb.innerHTML='';
  var files=Array.prototype.slice.call(inp.files||[]);
  if(files.length>3){ alert('최대 3장까지예요. 앞에서 3장만 사용돼요.'); }
  files.slice(0,3).forEach(function(f){ var img=document.createElement('img'); img.src=URL.createObjectURL(f); tb.appendChild(img); });
});

// --- 스타일 칩 ---
var chips=document.querySelectorAll('#styleChips .styleChip'), styleInput=document.getElementById('style');
chips.forEach(function(c){ c.addEventListener('click',function(){
  chips.forEach(function(x){x.classList.remove('on');}); c.classList.add('on'); styleInput.value=c.getAttribute('data-k');
});});

// --- 홍보 유형 칩: 누르면 그 유형 예시가 바로 아래에 뜨고, promo_type에 저장 ---
var TYPE_EX = {}, TYPE_EX_LOADED = false;
var exBox=document.getElementById('typeExample'), exText=document.getElementById('typeExampleText'),
    exLoad=document.getElementById('typeExampleLoading'), exUse=document.getElementById('typeExampleUse');

function showTypeExample(type){
  if(!type){ exBox.style.display='none'; return; }
  exBox.style.display='block';
  if(TYPE_EX[type]){ exText.textContent=TYPE_EX[type]; exLoad.textContent=''; }
  else { exText.textContent=''; exLoad.textContent = TYPE_EX_LOADED ? '(예시 준비 안 됨)' : '(불러오는 중…)'; }
}

// 가게 맞춤 예시를 한 번에 받아둠(세션 캐시라 빠름).
fetch('type_examples.php').then(function(r){return r.json();}).then(function(j){
  TYPE_EX_LOADED=true;
  if(j&&j.ok&&j.examples){ TYPE_EX=j.examples; }
  var sel=document.querySelector('#typeChips .styleChip.on');
  if(sel){ showTypeExample(sel.getAttribute('data-t')); }
}).catch(function(){ TYPE_EX_LOADED=true; });

document.querySelectorAll('#typeChips .styleChip').forEach(function(c){
  c.addEventListener('click',function(){
    var was=c.classList.contains('on');
    document.querySelectorAll('#typeChips .styleChip').forEach(function(x){x.classList.remove('on');});
    var pt=document.getElementById('promo_type');
    if(was){ pt.value=''; showTypeExample(''); }
    else { c.classList.add('on'); pt.value=c.getAttribute('data-t'); showTypeExample(c.getAttribute('data-t')); }
  });
});

if(exUse){ exUse.addEventListener('click',function(){
  var nb=document.getElementById('note'); var t=exText.textContent.trim();
  if(nb && t){ if(nb.value.trim() && !confirm('직접 쓰기 칸을 이 예시로 바꿀까요?')) return; nb.value=t; nb.focus(); }
}); }

// --- 제출: 사진을 "한 장씩" 따로 올려(8MB 한도 우회) 경로만 모아 제출 ---
var form=document.getElementById('autoForm'), btn=document.getElementById('goBtn');
form.addEventListener('submit',async function(e){
  e.preventDefault();
  if(form.querySelectorAll('input[name="targets[]"]:checked').length===0){ alert('발행할 플랫폼을 하나 이상 골라주세요.'); return; }
  if(!sd.value||!st.value){ alert('발행 시간을 골라주세요.'); return; }
  var files=Array.prototype.slice.call(inp.files||[]).slice(0,3);
  if(files.length===0){ alert('사진을 한 장 이상 올려주세요.'); return; }

  btn.disabled=true;
  // 이전 시도의 경로 히든 제거(재시도 대비)
  form.querySelectorAll('input[name="orig[]"]').forEach(function(x){x.remove();});

  try{
    for(var i=0;i<files.length;i++){
      btn.textContent='⏳ 사진 올리는 중 ('+(i+1)+'/'+files.length+')…';
      var fd=new FormData(); fd.append('photo', files[i]);
      var res=await fetch('upload_one.php',{method:'POST',body:fd});
      var j=await res.json();
      if(!j.ok){ throw new Error(j.error||'업로드 실패'); }
      var hi=document.createElement('input'); hi.type='hidden'; hi.name='orig[]'; hi.value=j.path; form.appendChild(hi);
    }
  }catch(err){
    alert('사진 업로드 실패: '+err.message);
    btn.disabled=false; btn.textContent='⚡ 카드 만들기 (미리보기)'; return;
  }

  // 큰 파일 input은 제출에서 빼고(disabled→미전송), 경로(orig[])만 보냄
  inp.disabled=true;
  btn.textContent='⏳ 카드 만드는 중… (장당 20~40초)';
  form.submit(); // auto_post.php가 orig[]로 받아 카드 생성
});
</script>
<?php render_shell_close(); ?>
</body></html>
