<?php
/**
 * trends.php — 홍보 트렌드 리포트 (사이드바 "리포트" 메뉴).
 *  업종 선택 → 수집 → AI 유형분석 → 요약카드 + 차트 + 랭킹 + 인사이트.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/trend_config.php';
require_once __DIR__ . '/nav.php';
require_login();
$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }

$cats = array_keys($TREND_CATS);
$matchedCat = trend_cat_for_biz($p['biz_type']);        // 가입 업종 → 트렌드 업종군
$cat  = isset($_GET['cat']) && isset($TREND_CATS[$_GET['cat']]) ? $_GET['cat'] : $matchedCat;
$isMatched = ($cat === $matchedCat);
$ym   = trend_ym();
$pdo  = db();

// 집계: 표본 수, 미분류 수, 유형별 통계.
$q = $pdo->prepare('SELECT COUNT(*) c, SUM(ptype IS NULL) un FROM sns_trend_posts WHERE category = ? AND ym = ?');
$q->execute([$cat, $ym]);
$row = $q->fetch();
$total = (int) $row['c'];
$unclassified = (int) $row['un'];

$typeStats = [];
if ($total > 0) {
    $q2 = $pdo->prepare(
        "SELECT ptype, COUNT(*) cnt, ROUND(AVG(score)) avg_score,
                SUM(comment_total) ct, SUM(comment_positive) cp
         FROM sns_trend_posts
         WHERE category = ? AND ym = ? AND ptype IS NOT NULL AND ptype != '기타'
         GROUP BY ptype ORDER BY avg_score DESC"
    );
    $q2->execute([$cat, $ym]);
    $typeStats = $q2->fetchAll();
}
$topType = $typeStats[0]['ptype'] ?? null;

// 캐시된 인사이트.
$qi = $pdo->prepare('SELECT insight FROM sns_trend_insights WHERE category = ? AND ym = ?');
$qi->execute([$cat, $ym]);
$insight = trim((string) ($qi->fetch()['insight'] ?? ''));
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>홍보 트렌드 리포트 — SNS Auto</title>
<link rel="stylesheet" href="app.css">
<style>
  .statgrid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:16px 0;}
  .stat{background:#fff;border:1px solid var(--high);border-radius:14px;padding:16px;}
  .stat .lb{font-size:13px;color:var(--out);} .stat .vl{font-size:22px;font-weight:800;margin-top:4px;}
  .stat .sub{font-size:12px;color:var(--out);margin-top:4px;}
  table.rank{width:100%;border-collapse:collapse;font-size:14px;margin-top:8px;}
  table.rank td,table.rank th{border-bottom:1px solid var(--high);padding:9px 6px;text-align:left;}
  table.rank th{color:var(--out);font-size:12.5px;font-weight:700;}
  .num{text-align:right!important;white-space:nowrap;}
  /* 등장 애니메이션 — 아래에서 스르륵 */
  .reveal{opacity:0;transform:translateY(16px);}
  .reveal.show{opacity:1;transform:none;transition:opacity .55s ease, transform .55s cubic-bezier(.2,.7,.2,1);}
  @media (prefers-reduced-motion:reduce){ .reveal{opacity:1;transform:none;} }
</style>
</head>
<body>
<?php render_shell_open('report', $p); ?>
<div class="wrap">
  <div class="studio-head"><h1>📊 홍보 트렌드 리포트</h1><p><?= htmlspecialchars($ym) ?> · 인스타그램 해시태그 표본 기반 · 참여점수 = 좋아요 + 댓글×2</p></div>
  <p class="subtle" style="margin-top:4px;">내 업종 <b><?= htmlspecialchars($matchedCat) ?></b> 기준으로 자동 분석돼요.</p>

  <div id="autoBanner" style="display:none;align-items:center;gap:10px;background:#eef2ff;border:1px solid #c9d8f0;color:#003fa4;border-radius:12px;padding:13px 16px;margin:14px 0;font-size:14px;font-weight:600;">
    <i class="ti ti-loader-2"></i> <span id="autoBannerTxt">자동 분석 중이에요…</span>
  </div>

  <?php $othersOpen = ($cat !== $matchedCat); ?>
  <div style="margin:14px 0;">
    <div class="chips">
      <a class="chip <?= $cat === $matchedCat ? 'kon' : '' ?>" href="trends.php?cat=<?= urlencode($matchedCat) ?>">
        <i class="ti ti-star"></i> <?= htmlspecialchars($matchedCat) ?> <small style="opacity:.7;font-weight:600;">내 업종</small>
      </a>
      <div class="chip" id="moreBtn" onclick="document.getElementById('moreCats').style.display='flex';this.style.display='none';"
           style="cursor:pointer;border-style:dashed;<?= $othersOpen ? 'display:none;' : '' ?>">＋ 다른 업종</div>
    </div>
    <div class="chips" id="moreCats" style="margin-top:8px;<?= $othersOpen ? 'display:flex;' : 'display:none;' ?>">
      <?php foreach ($cats as $c): if ($c === $matchedCat) { continue; } ?>
        <a class="chip <?= $c === $cat ? 'kon' : '' ?>" href="trends.php?cat=<?= urlencode($c) ?>"><?= htmlspecialchars($c) ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($total === 0): ?>
    <div class="card reveal" style="text-align:center;padding:44px 20px;">
      <div style="font-size:34px;">📊</div>
      <p style="font-size:15px;font-weight:700;margin-top:8px;">이번 달 <?= htmlspecialchars($cat) ?> 트렌드를 준비 중이에요</p>
      <p class="subtle" style="margin-top:6px;">매월 데이터가 쌓이면 인기 홍보유형과 인사이트가 여기에 나타나요.</p>
    </div>
  <?php else: ?>

    <div class="statgrid reveal">
      <div class="stat"><div class="lb">이달의 인기 홍보유형</div><div class="vl"><?= $topType ? htmlspecialchars($topType) : '분석 전' ?></div><div class="sub">평균 참여점수 1위</div></div>
      <div class="stat"><div class="lb">분석 표본</div><div class="vl"><?= number_format($total) ?>건</div><div class="sub">해시태그 <?= count($TREND_CATS[$cat]) ?>개 · <?= htmlspecialchars($ym) ?></div></div>
      <div class="stat"><div class="lb">유형 분류</div><div class="vl"><?= number_format($total - $unclassified) ?>건</div><div class="sub"><?= $unclassified > 0 ? '미분류 ' . $unclassified . '건' : '완료 ✓' ?></div></div>
    </div>

    <?php if ($typeStats): ?>
      <div class="card reveal">
        <h2><i class="ti ti-chart-bar" style="color:var(--pri)"></i> 유형별 평균 참여점수</h2>
        <div style="position:relative;height:230px;"><canvas id="typeChart"></canvas></div>
      </div>

      <div class="card reveal">
        <h2><i class="ti ti-trophy" style="color:var(--pri)"></i> 이달의 랭킹</h2>
        <table class="rank">
          <tr><th>순위</th><th>유형</th><th class="num">표본 수</th><th class="num">평균 참여점수</th><th class="num">댓글 분위기</th></tr>
          <?php foreach ($typeStats as $i => $t): ?>
            <?php $ct = (int) $t['ct']; $cp = (int) $t['cp']; $pct = $ct > 0 ? round($cp / $ct * 100) : null; ?>
            <tr><td><?= $i + 1 ?></td><td><b><?= htmlspecialchars($t['ptype']) ?></b></td>
                <td class="num"><?= number_format($t['cnt']) ?></td>
                <td class="num"><b><?= number_format($t['avg_score']) ?></b></td>
                <td class="num"><?= $ct > 0 ? ('댓글 ' . number_format($ct) . '중 긍정 ' . number_format($cp) . ' (' . $pct . '%)') : '<span style="color:var(--out)">—</span>' ?></td></tr>
          <?php endforeach; ?>
        </table>
        <p class="hint" style="margin-top:6px;">※ 댓글 분위기는 <b>수집된 댓글</b> 기준이에요(전체 댓글 아님). 점수는 <b>좋아요 + 긍정댓글×2</b>로 계산해요.</p>
      </div>

      <div class="card reveal">
        <h2><i class="ti ti-bulb" style="color:var(--pri)"></i> AI 인사이트 — 상위 20%는 뭐가 달랐나</h2>
        <?php if ($insight !== ''): ?>
          <p style="font-size:14.5px;line-height:1.7;white-space:pre-wrap;"><?= htmlspecialchars($insight) ?></p>
        <?php else: ?>
          <p class="subtle" id="insMsg">참여 상위·하위 게시물의 공통점을 분석하고 있어요…</p>
          <button id="insightBtn" style="display:none;"></button>
        <?php endif; ?>
      </div>
    <?php endif; ?>

  <?php endif; ?>

  <p class="hint" style="margin-top:6px;">※ 표본: 해시태그 인기(top)·최신(recent) 게시물 · 작성자 정보는 수집하지 않아요 · 네이버 트렌드는 API 발급 후 추가 예정</p>
</div>
<?php render_shell_close(); ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.4/chart.umd.min.js"></script>
<script>
  var CAT = <?= json_encode($cat, JSON_UNESCAPED_UNICODE) ?>;
  var STATE = {
    total: <?= (int) $total ?>,
    unclassified: <?= (int) $unclassified ?>,
    hasTypes: <?= $typeStats ? 'true' : 'false' ?>,
    hasInsight: <?= $insight !== '' ? 'true' : 'false' ?>,
    matched: <?= $isMatched ? 'true' : 'false' ?>
  };
  function $(s){ return document.querySelector(s); }
  function msg(el, kind, text){ var m=$(el); if(!m) return; m.className='msg '+kind; m.style.display='block'; m.textContent=text; }
  function banner(t){ var b=$('#autoBanner'); if(!b) return; b.style.display='flex'; var x=$('#autoBannerTxt'); if(x) x.textContent=t; }

  // 수집.
  var cb=$('#collectBtn');
  if(cb) cb.onclick=async function(){
    cb.disabled=true;
    var idx=0, total=0, warn='';
    try{
      while(true){
        cb.innerHTML='<i class="ti ti-loader-2"></i> 수집 중… ('+(idx+1)+'번째 해시태그)';
        var r=await fetch('trend_collect.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'category='+encodeURIComponent(CAT)+'&idx='+idx});
        var d=await r.json();
        if(!d.ok){ msg('#actMsg','e',d.text||'수집 실패'); cb.disabled=false; cb.innerHTML='<i class="ti ti-download"></i> 이번 달 데이터 수집하기'; return; }
        total=d.total; if(d.text) warn=d.text;
        if(d.remain<=0){
          msg('#actMsg','ok','✓ '+total+'건 확보! 새로고침해요…'+(warn?' ('+warn+')':''));
          setTimeout(function(){location.reload();},1000); return;
        }
        idx++;
      }
    }catch(e){ msg('#actMsg','e','요청 실패 — 잠시 후 다시 시도해주세요.'); cb.disabled=false; cb.innerHTML='<i class="ti ti-download"></i> 이번 달 데이터 수집하기'; }
  };

  // AI 유형 분석 (남은 게 없을 때까지 반복).
  var kb=$('#classifyBtn');
  if(kb) kb.onclick=async function(){
    kb.disabled=true;
    try{
      while(true){
        kb.innerHTML='<i class="ti ti-loader-2"></i> 분석 중…';
        var r=await fetch('trend_classify.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'category='+encodeURIComponent(CAT)});
        var d=await r.json();
        if(!d.ok){ msg('#actMsg','e',d.text||'분석 실패'); kb.disabled=false; return; }
        if(d.remain<=0){ msg('#actMsg','ok','✓ 분류 완료! 새로고침해요…'); setTimeout(function(){location.reload();},800); return; }
        msg('#actMsg','ok','분석 중… 남은 게시물 '+d.remain+'건');
      }
    }catch(e){ msg('#actMsg','e','요청 실패'); kb.disabled=false; }
  };

  // 인사이트.
  var ib=$('#insightBtn');
  if(ib) ib.onclick=async function(){
    ib.disabled=true; ib.innerHTML='<i class="ti ti-loader-2"></i> 분석 중…';
    try{
      var r=await fetch('trend_insight.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'category='+encodeURIComponent(CAT)});
      var d=await r.json();
      if(d.ok){ location.reload(); } else { msg('#insMsg','e',d.text||'실패했어요.'); ib.disabled=false; ib.innerHTML='<i class="ti ti-bulb"></i> 인사이트 뽑기'; }
    }catch(e){ msg('#insMsg','e','요청 실패'); ib.disabled=false; }
  };

  // 차트.
  var TYPES = <?= json_encode(array_column($typeStats, 'ptype'), JSON_UNESCAPED_UNICODE) ?>;
  var SCORES = <?= json_encode(array_map('intval', array_column($typeStats, 'avg_score'))) ?>;
  var el=document.getElementById('typeChart');
  if(el && window.Chart && TYPES.length){
    new Chart(el,{ type:'bar',
      data:{ labels:TYPES, datasets:[{ data:SCORES, backgroundColor:'#0066ff', borderRadius:6 }] },
      options:{ indexAxis:'y', responsive:true, maintainAspectRatio:false,
        plugins:{ legend:{ display:false } },
        scales:{ x:{ grid:{ color:'rgba(0,0,0,.06)' } }, y:{ grid:{ display:false } } } }
    });
  }

  // 카드가 아래에서 스르륵 등장 (순차)
  document.querySelectorAll('.reveal').forEach(function(el,i){ setTimeout(function(){ el.classList.add('show'); }, 90 + i*120); });

  // 인사이트가 아직 없으면 조용히 자동 생성(1회, 이후 캐시).
  if(STATE.total>0 && STATE.hasTypes && !STATE.hasInsight && $('#insightBtn')){ $('#insightBtn').click(); }
</script>
</body>
</html>
