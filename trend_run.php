<?php
/**
 * trend_run.php — 트렌드 수집을 "끝까지" 돌리는 진행 페이지.
 *  cron_trend.php?ajax=1 을 청크 단위로 반복 호출해서 타임아웃 없이 수집 완료.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/nav.php';
require_login();
$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }
?>
<!DOCTYPE html>
<html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>트렌드 수집 — SNS Auto</title><link rel="stylesheet" href="app.css">
</head><body>
<?php render_shell_open('report', $p); ?>
<div class="wrap" style="max-width:620px">
  <div class="card">
    <h1 class="title">📥 트렌드 데이터 수집</h1>
    <p class="subtle">해시태그에서 48시간 지난 이번 달 게시물을 모아 댓글 감성·유형까지 분석해요. 조금씩 끊어서 끝까지 돌립니다.</p>

    <button class="btn btn-primary" id="startBtn" style="margin-top:16px;"><i class="ti ti-download"></i> 수집 시작</button>

    <div id="prog" style="display:none;margin-top:16px;">
      <div style="height:12px;background:var(--cardlow);border-radius:8px;overflow:hidden;"><div id="bar" style="height:100%;width:10%;background:var(--pri2);transition:width .3s;"></div></div>
      <p id="progTxt" style="font-size:14px;color:var(--osv);margin-top:10px;">시작하는 중…</p>
    </div>
    <div id="doneBox" style="display:none;margin-top:16px;" class="msg ok"></div>
    <a href="trends.php" class="btn btn-ghost" style="margin-top:14px;"><i class="ti ti-chart-bar"></i> 리포트 보기</a>
  </div>
</div>
<?php render_shell_close(); ?>
<script>
  function $(s){return document.querySelector(s);}
  async function call(qs){ var r=await fetch('cron_trend.php?'+qs); return await r.json(); }
  $('#startBtn').onclick=async function(){
    $('#startBtn').disabled=true; $('#prog').style.display='block';
    var total=0;
    try{
      // 1단계: 해시태그 1개씩 빠른 수집
      var ci=0, totalTags=99;
      while(ci<totalTags){
        $('#progTxt').textContent='① 게시물 수집 중… ('+(ci+1)+'/'+(totalTags===99?'?':totalTags)+' 해시태그)';
        $('#bar').style.width=(5+ci*4)+'%';
        var d=await call('mode=collect&ci='+ci);
        if(!d.ok){ throw new Error(d.text||'수집 실패'); }
        totalTags=d.totalTags||8;
        if(d.done){ break; }
        ci=d.next;
      }
      // 2단계: AI 분석 (1건씩 끝까지)
      var guard=0;
      while(guard<500){
        guard++;
        var a=await call('mode=analyze');
        if(!a.ok){ throw new Error(a.text||'분석 실패'); }
        total=a.total;
        $('#progTxt').textContent='② AI 분석 중… (남은 '+a.remain+'건, 누적 '+total+'건)';
        $('#bar').style.width=Math.min(95,40+guard*2)+'%';
        if(a.remain<=0){ break; }
      }
      $('#bar').style.width='100%'; $('#prog').style.display='none';
      var b=$('#doneBox'); b.style.display='block';
      b.textContent='✓ 수집·분석 완료! 이번 달 누적 '+total+'건. 리포트에서 확인하세요.';
    }catch(e){
      $('#progTxt').textContent='문제가 생겼어요: '+e.message+' — 새로고침 후 이어서 돌리면 돼요. (이미 모은 건 저장됨)';
      $('#startBtn').disabled=false;
    }
  };
</script>
</body></html>
