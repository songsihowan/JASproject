<?php
/**
 * onboarding.php — 첫 로그인 시 가게/사용자 프로필 입력 (1회)
 * 왜: 업종·가게명·톤을 한 번 받아두면, 이후 글 쓸 때 매번 안 물어도 됨.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/catalog.php';
require_login();

// 이미 프로필이 있으면 다시 온보딩할 필요 없음 → 글작성으로.
if (current_profile()) {
    header('Location: compose.php');
    exit;
}
$name = $_SESSION['name'] ?? '회원';
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>시작하기 — SNS 자동 발행</title>
<link rel="stylesheet" href="app.css">
</head>
<body>
<div style="text-align:center;padding:22px 16px 4px;"><span style="font-weight:800;color:#0050cb;font-size:18px;">SNS Auto</span></div>

<div class="wrap" style="max-width:560px">
  <div class="card">
    <h1 class="title">환영해요, <?= htmlspecialchars($name) ?>님 👋</h1>
    <p class="subtle">먼저 어떤 곳인지 알려주세요. 한 번만 정하면 AI가 글을 맞춤으로 써드려요.</p>

    <!-- 가장 쉬운 길: 주소로 자동 채우기 -->
    <a href="autofill.php" class="btn btn-primary" style="margin-top:16px;">🔗 가게 주소로 자동 채우기 (추천)</a>
    <p class="subtle" style="text-align:center;font-size:12px;margin:10px 0 4px;">홈페이지·인스타·블로그 주소만 넣으면 AI가 알아서 채워드려요</p>
    <div style="text-align:center;color:#c0c6cf;font-size:12px;margin:6px 0;">— 또는 직접 입력 —</div>

    <form action="save_profile.php" method="post" id="form">
      <input type="hidden" name="biz_type" id="biz_type" value="">
      <input type="hidden" name="default_tone" id="default_tone" value="친근">

      <label class="field">어떤 일을 하시나요? (업종/유형)</label>
      <div class="chips" id="bizChips"></div>

      <label class="field" for="store_name">가게 이름 / 닉네임</label>
      <input type="text" id="store_name" name="store_name" placeholder="예: 행복카페 또는 송시환" required>

      <label class="field">기본 글 톤</label>
      <div class="chips" id="toneChips"></div>

      <label class="field" for="intro">한 줄 소개 <span style="color:#a1a1aa;font-weight:400">(선택 — AI가 참고해요)</span></label>
      <input type="text" id="intro" name="intro" placeholder="예: 분위기 좋은 동네 디저트 카페">

      <button type="submit" class="btn btn-primary" style="margin-top:24px;">시작하기</button>
    </form>
  </div>
</div>

<script>
  var BIZ = <?= json_encode(array_keys($CATALOG), JSON_UNESCAPED_UNICODE) ?>;
  var TONES = <?= json_encode($TONES, JSON_UNESCAPED_UNICODE) ?>;

  function buildChips(boxId, items, hiddenId, cls){
    var box = document.getElementById(boxId);
    items.forEach(function(v){
      var b = document.createElement('div');
      b.className = 'chip' + (cls||'');
      b.textContent = v;
      b.onclick = function(){
        document.getElementById(hiddenId).value = v;
        box.querySelectorAll('.chip').forEach(function(x){ x.classList.remove('on'); });
        b.classList.add('on');
      };
      box.appendChild(b);
    });
  }
  buildChips('bizChips', BIZ, 'biz_type', '');
  buildChips('toneChips', TONES, 'default_tone', ' blue');
  // 톤 기본값(친근) 미리 선택 표시
  document.querySelectorAll('#toneChips .chip').forEach(function(c){ if(c.textContent==='친근') c.classList.add('on'); });

  // 업종 미선택 방지
  document.getElementById('form').addEventListener('submit', function(e){
    if(!document.getElementById('biz_type').value){ e.preventDefault(); alert('업종/유형을 선택해주세요.'); }
  });
</script>
</body>
</html>
