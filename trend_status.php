<?php
/**
 * trend_status.php — 지금 DB에 트렌드 데이터가 얼마나 들어와 있는지 확인.
 *  수집이 잘 됐는지, 어떤 업종·유형이 쌓였는지 한눈에.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/trend_config.php';
require_once __DIR__ . '/nav.php';
require_login();
$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }
$pdo = db();
$ym  = trend_ym();

$total = (int) $pdo->query("SELECT COUNT(*) c FROM sns_trend_posts")->fetch()['c'];
$thisMonth = (int) $pdo->prepare("SELECT COUNT(*) c FROM sns_trend_posts WHERE ym=?")->execute([$ym]) ?: 0;
$tm = $pdo->prepare("SELECT COUNT(*) c FROM sns_trend_posts WHERE ym=?"); $tm->execute([$ym]); $thisMonth = (int) $tm->fetch()['c'];

$byCat = $pdo->query("SELECT category, COUNT(*) c, SUM(ptype IS NULL) un FROM sns_trend_posts GROUP BY category ORDER BY c DESC")->fetchAll();
$recent = $pdo->query("SELECT category, hashtag, ptype, like_count, comment_count, comment_total, comment_positive, score, posted_at, LEFT(caption,60) cap FROM sns_trend_posts ORDER BY id DESC LIMIT 15")->fetchAll();
?>
<!DOCTYPE html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>트렌드 데이터 현황</title><link rel="stylesheet" href="app.css">
<style>table{width:100%;border-collapse:collapse;font-size:12.5px;margin-top:8px;} td,th{border-bottom:1px solid var(--high);padding:7px 5px;text-align:left;vertical-align:top;} th{color:var(--out);font-weight:700;} .num{text-align:right;white-space:nowrap;}</style>
</head><body>
<?php render_shell_open('report', $p); ?>
<div class="wrap">
  <div class="studio-head"><h1>🗃 트렌드 데이터 현황</h1><p>지금 DB에 쌓인 수집 데이터를 확인해요.</p></div>

  <div class="statgrid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:16px 0;">
    <div class="card"><div style="font-size:13px;color:var(--out)">전체 누적</div><div style="font-size:24px;font-weight:800;"><?= number_format($total) ?>건</div></div>
    <div class="card"><div style="font-size:13px;color:var(--out)">이번 달(<?= htmlspecialchars($ym) ?>)</div><div style="font-size:24px;font-weight:800;"><?= number_format($thisMonth) ?>건</div></div>
    <div class="card"><div style="font-size:13px;color:var(--out)">업종 수</div><div style="font-size:24px;font-weight:800;"><?= count($byCat) ?>개</div></div>
  </div>

  <?php if ($total === 0): ?>
    <div class="card" style="text-align:center;padding:36px;">
      <p style="font-weight:700;">아직 수집된 데이터가 없어요</p>
      <p class="subtle" style="margin-top:6px;">PC에서 <b>수집.bat</b>을 한 번 돌려야 채워져요. (검은 창에 "✓ 저장: N건"이 떠야 성공)</p>
    </div>
  <?php else: ?>
    <div class="card">
      <h2><i class="ti ti-list"></i> 업종별 수집 현황</h2>
      <table><tr><th>업종</th><th class="num">건수</th><th class="num">미분석</th><th>리포트</th></tr>
      <?php foreach ($byCat as $r): ?>
        <tr><td><b><?= htmlspecialchars($r['category']) ?></b></td><td class="num"><?= number_format($r['c']) ?></td>
            <td class="num"><?= (int) $r['un'] ?></td>
            <td><a href="trends.php?cat=<?= urlencode($r['category']) ?>" style="color:var(--pri)">보기 →</a></td></tr>
      <?php endforeach; ?>
      </table>
    </div>

    <div class="card">
      <h2><i class="ti ti-clock"></i> 최근 수집된 게시물 15건</h2>
      <table><tr><th>업종</th><th>#태그</th><th>유형</th><th>캡션</th><th class="num">좋아요</th><th class="num">댓글(긍정)</th><th class="num">점수</th><th>작성일</th></tr>
      <?php foreach ($recent as $r): ?>
        <tr><td><?= htmlspecialchars($r['category']) ?></td><td><?= htmlspecialchars($r['hashtag']) ?></td>
            <td><?= $r['ptype'] ? htmlspecialchars($r['ptype']) : '<span style="color:var(--out)">미분석</span>' ?></td>
            <td><?= htmlspecialchars($r['cap']) ?></td>
            <td class="num"><?= number_format((int) $r['like_count']) ?></td>
            <td class="num"><?= (int) $r['comment_total'] ?>(<?= (int) $r['comment_positive'] ?>)</td>
            <td class="num"><b><?= number_format((int) $r['score']) ?></b></td>
            <td><?= $r['posted_at'] ? date('n/j', strtotime($r['posted_at'])) : '' ?></td></tr>
      <?php endforeach; ?>
      </table>
    </div>

    <a href="trends.php" class="btn btn-primary" style="max-width:320px;"><i class="ti ti-chart-bar"></i> 트렌드 리포트 보기</a>
  <?php endif; ?>
</div>
<?php render_shell_close(); ?>
</body></html>
