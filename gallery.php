<?php
/**
 * gallery.php — 갤러리 + 오토파일럿.
 *  - 사진을 갤러리에 쌓아두면, 오토파일럿이 정한 요일/시간에 한 장씩 골라 자동 발행.
 *  - "다음 발행 예고"를 보여주고, 그대로 두면 자동 발행 / 다시 만들기 / 건너뛰기.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/nav.php';
require_login();
require_once __DIR__ . '/db.php';

$p = current_profile();
if (!$p) { header('Location: onboarding.php'); exit; }
$uid = (int) $_SESSION['user_id'];

$pdo = db();
try { $pdo->exec("SET TIME ZONE 'Asia/Seoul'"); } catch (Throwable $e) {}

$flash = '';

/* ---------- POST 처리 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    if ($act === 'save_settings') {
        $enabled = !empty($_POST['enabled']);
        $days    = trim($_POST['days'] ?? 'daily');
        if ($days === '' ) { $days = 'daily'; }
        $time    = preg_match('/^\d{1,2}:\d{2}/', $_POST['post_time'] ?? '') ? $_POST['post_time'] : '18:00';
        $targets = array_values(array_intersect(['instagram', 'facebook', 'threads'], $_POST['targets'] ?? []));
        if (!$targets) { $targets = ['instagram', 'facebook']; }
        $style   = in_array($_POST['style'] ?? '', ['clean', 'warm', 'pop', 'sale', 'luxury'], true) ? $_POST['style'] : 'clean';
        $focus   = in_array($_POST['focus'] ?? '', ['mix', 'menu', 'mood', 'story'], true) ? $_POST['focus'] : 'mix';
        $imgMode = in_array($_POST['image_mode'] ?? '', ['gallery', 'auto', 'ai'], true) ? $_POST['image_mode'] : 'auto';

        // 프로필 스냅샷도 같이 저장(워커가 세션 없이 쓰도록).
        $st = $pdo->prepare(
            "INSERT INTO sns_autopilot (user_id, enabled, days, post_time, targets, style, focus, image_mode, store_name, biz_type, tone, intro, updated_at)
             VALUES (:u,:en,:d,:t,:tg,:st,:fc,:im,:sn,:bz,:tn,:in, NOW())
             ON CONFLICT (user_id) DO UPDATE SET
               enabled=EXCLUDED.enabled, days=EXCLUDED.days, post_time=EXCLUDED.post_time, targets=EXCLUDED.targets,
               style=EXCLUDED.style, focus=EXCLUDED.focus, image_mode=EXCLUDED.image_mode, store_name=EXCLUDED.store_name, biz_type=EXCLUDED.biz_type, tone=EXCLUDED.tone, intro=EXCLUDED.intro, updated_at=NOW()"
        );
        $st->execute([
            ':u' => $uid, ':en' => $enabled ? 't' : 'f', ':d' => $days, ':t' => $time, ':tg' => implode(',', $targets), ':st' => $style, ':fc' => $focus, ':im' => $imgMode,
            ':sn' => $p['store_name'] ?? '', ':bz' => $p['biz_type'] ?? '', ':tn' => $p['default_tone'] ?? '깔끔', ':in' => $p['intro'] ?? '',
        ]);
        $flash = $enabled ? '오토파일럿이 켜졌어요. 갤러리에 사진이 있으면 곧 다음 발행을 준비해요.' : '설정을 저장했어요.';
    } elseif ($act === 'skip' || $act === 'regen') {
        $pid = (int) ($_POST['post_id'] ?? 0);
        $row = $pdo->prepare("SELECT id FROM sns_posts WHERE id=? AND user_id=? AND status='scheduled'");
        $row->execute([$pid, $uid]);
        if ($row->fetch()) {
            $pdo->prepare("UPDATE sns_posts SET status='canceled' WHERE id=?")->execute([$pid]);
            // 연결된 갤러리 사진: skip이면 건너뜀, regen이면 다시 대기(다시 생성).
            $newStatus = ($act === 'skip') ? 'skipped' : 'waiting';
            $pdo->prepare("UPDATE sns_gallery SET status=:s, post_id=NULL WHERE post_id=:p")->execute([':s' => $newStatus, ':p' => $pid]);
            $flash = ($act === 'skip') ? '이 사진은 건너뛰었어요. 다음 사진으로 준비할게요.' : '다시 만들게요. 잠시 후 새 예고가 떠요.';
        }
    } elseif ($act === 'del_photo') {
        $gid = (int) ($_POST['gid'] ?? 0);
        $g = $pdo->prepare("SELECT image_path FROM sns_gallery WHERE id=? AND user_id=? AND status IN ('waiting','skipped')");
        $g->execute([$gid, $uid]);
        if ($g->fetch()) { $pdo->prepare("DELETE FROM sns_gallery WHERE id=?")->execute([$gid]); $flash = '사진을 갤러리에서 뺐어요.'; }
    }
    $_SESSION['flash'] = $flash;
    header('Location: gallery.php'); exit;
}
if (!empty($_SESSION['flash'])) { $flash = $_SESSION['flash']; unset($_SESSION['flash']); }

/* ---------- 데이터 읽기 ---------- */
$ap = $pdo->prepare("SELECT * FROM sns_autopilot WHERE user_id=?"); $ap->execute([$uid]);
$ap = $ap->fetch(PDO::FETCH_ASSOC) ?: ['enabled' => false, 'days' => 'daily', 'post_time' => '18:00', 'targets' => 'instagram,facebook', 'style' => 'clean'];
$apDays = (string) ($ap['days'] ?? 'daily');
$apTargets = array_filter(explode(',', (string) ($ap['targets'] ?? 'instagram,facebook')));
$apTime = substr((string) ($ap['post_time'] ?? '18:00'), 0, 5);

$upcoming = $pdo->prepare("SELECT * FROM sns_posts WHERE user_id=? AND status='scheduled' AND scheduled_at > NOW() ORDER BY scheduled_at LIMIT 5");
$upcoming->execute([$uid]); $upcoming = $upcoming->fetchAll(PDO::FETCH_ASSOC);

$waitCnt = (int) $pdo->query("SELECT count(*) FROM sns_gallery WHERE user_id=" . $uid . " AND status='waiting'")->fetchColumn();
$gal = $pdo->prepare("SELECT * FROM sns_gallery WHERE user_id=? AND status IN ('waiting','queued','skipped') ORDER BY (status='queued') DESC, created_at ASC LIMIT 24");
$gal->execute([$uid]); $gal = $gal->fetchAll(PDO::FETCH_ASSOC);

$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES); };
$wdays = [1 => '월', 2 => '화', 3 => '수', 4 => '목', 5 => '금', 6 => '토', 7 => '일'];
$statusBadge = ['waiting' => ['예정', '#eef3fb', '#0050cb'], 'queued' => ['발행대기', '#fff7e6', '#874d00'], 'skipped' => ['건너뜀', '#f1efe8', '#5f5e5a']];
?>
<!DOCTYPE html>
<html lang="ko"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>갤러리 · 오토파일럿 — SNS Auto</title>
<link rel="stylesheet" href="app.css">
<style>
  .gwrap{max-width:640px;}
  .toggle{display:flex;align-items:center;gap:10px;}
  .wd{display:inline-block;width:38px;height:38px;line-height:38px;text-align:center;border-radius:50%;border:1px solid var(--high);cursor:pointer;font-size:14px;margin:2px;user-select:none;}
  .wd.on{background:#0050cb;color:#fff;border-color:#0050cb;}
  .grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;}
  .cell{position:relative;aspect-ratio:1;border-radius:10px;overflow:hidden;background:var(--cardlow,#f3f5f9);border:1px solid var(--high);}
  .cell img{width:100%;height:100%;object-fit:cover;display:block;}
  .cell .bdg{position:absolute;top:4px;left:4px;font-size:10px;padding:1px 6px;border-radius:6px;}
  .cell .del{position:absolute;top:3px;right:3px;background:rgba(0,0,0,.5);color:#fff;border:none;border-radius:50%;width:20px;height:20px;font-size:12px;cursor:pointer;line-height:1;}
  .addcell{display:flex;align-items:center;justify-content:center;border:1.5px dashed var(--out);color:#0050cb;cursor:pointer;font-size:26px;}
  .nextcard{border:1px solid var(--high);border-radius:14px;padding:12px;display:flex;gap:12px;}
  .nextcard img{width:84px;height:84px;border-radius:10px;object-fit:cover;flex-shrink:0;}
  .styleChip{display:inline-block;padding:6px 12px;border:1px solid var(--high);border-radius:9999px;margin:2px;cursor:pointer;font-size:13px;}
  .styleChip.on{background:#0050cb;color:#fff;border-color:#0050cb;}
</style>
</head>
<body>
<?php render_shell_open('gallery', $p); ?>
<div class="wrap gwrap">

  <?php if ($flash): ?><div class="msg ok" style="display:block;margin-bottom:14px;">✓ <?= $h($flash) ?></div><?php endif; ?>

  <!-- 예정된 발행 미리보기(여러 건 미리 준비) -->
  <div class="card">
    <h1 class="title" style="font-size:18px;"><i class="ti ti-calendar-up"></i> 예정된 발행 <span class="subtle" style="font-weight:400;">미리보기</span></h1>
    <?php if ($upcoming): ?>
      <p class="subtle" style="margin-bottom:10px;">앞으로 올라갈 글들을 <b>미리</b> 만들어 뒀어요. 그대로 두면 정한 시간에 자동 발행 · 마음에 안 들면 각 글에서 바꾸거나 건너뛰세요.</p>
      <?php
        $todayPost = null;
        foreach ($upcoming as $tp) { if (date('Y-m-d', strtotime($tp['scheduled_at'])) === date('Y-m-d')) { $todayPost = $tp; break; } }
      ?>
      <?php if ($todayPost): ?>
        <div style="background:#fff0f0;border:1px solid #ffc9c9;border-radius:10px;padding:10px 12px;margin-bottom:12px;font-size:13px;color:#c0392b;font-weight:700;">📢 오늘 <?= $h(date('H:i', strtotime($todayPost['scheduled_at']))) ?>에 올라가요!</div>
      <?php endif; ?>
      <?php foreach ($upcoming as $i => $np): ?>
      <div class="nextcard" style="<?= $i > 0 ? 'margin-top:10px;' : '' ?>">
        <?php if (!empty($np['image_path'])): ?><img src="<?= $h(explode(',', $np['image_path'])[0]) ?>" alt=""><?php endif; ?>
        <div style="min-width:0;flex:1;">
<?php
            $schD = date('Y-m-d', strtotime($np['scheduled_at']));
            $isToday = ($schD === date('Y-m-d'));
            $isTomo  = ($schD === date('Y-m-d', strtotime('+1 day')));
            $dayLbl  = $isToday ? '오늘' : ($isTomo ? '내일' : date('n/j', strtotime($np['scheduled_at'])));
          ?>
          <div style="font-size:13px;font-weight:700;margin-bottom:3px;">
            <span style="display:inline-block;font-size:11px;padding:1px 8px;border-radius:9px;margin-right:5px;<?= $isToday ? 'background:#ffe3e3;color:#c0392b;' : 'background:#eef3fb;color:#0050cb;' ?>"><?= $dayLbl ?></span>
            <span style="color:#0050cb;"><i class="ti ti-clock"></i> <?= $h(date('H:i', strtotime($np['scheduled_at']))) ?> · <?= $h(str_replace(['instagram','facebook','threads'], ['인스타','페북','스레드'], $np['targets'])) ?></span>
          </div>
          <div style="font-size:13px;line-height:1.5;color:#333;"><?= $h(mb_substr($np['content'], 0, 80)) ?><?= mb_strlen($np['content']) > 80 ? '…' : '' ?></div>
          <div style="display:flex;gap:8px;margin-top:8px;">
            <form method="post"><input type="hidden" name="action" value="regen"><input type="hidden" name="post_id" value="<?= (int) $np['id'] ?>"><button class="btn btn-ghost" style="padding:5px 11px;font-size:12px;"><i class="ti ti-refresh"></i> 다시</button></form>
            <form method="post" onsubmit="return confirm('이 사진을 건너뛸까요?');"><input type="hidden" name="action" value="skip"><input type="hidden" name="post_id" value="<?= (int) $np['id'] ?>"><button class="btn btn-ghost" style="padding:5px 11px;font-size:12px;"><i class="ti ti-player-skip-forward"></i> 건너뛰기</button></form>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    <?php elseif (empty($ap['enabled'])): ?>
      <p class="subtle">오토파일럿이 꺼져 있어요. 아래에서 켜고 사진을 올리면, 정한 시간마다 자동으로 다음 발행을 준비해요.</p>
    <?php elseif ($waitCnt === 0): ?>
      <p class="subtle">갤러리에 사진이 없어요. 아래 <b>+ 버튼</b>으로 사진을 올리면 다음 발행을 준비해요.</p>
    <?php else: ?>
      <p class="subtle">다음 발행을 준비 중이에요. 잠시 후(최대 1분) 새로고침하면 예고가 떠요.</p>
    <?php endif; ?>
  </div>

  <!-- 갤러리 -->
  <div class="card">
    <div style="display:flex;align-items:center;margin-bottom:10px;">
      <h1 class="title" style="font-size:18px;margin:0;"><i class="ti ti-photo"></i> 내 갤러리 <span class="subtle" style="font-weight:400;">· 대기 <?= $waitCnt ?>장</span></h1>
    </div>
    <div class="grid" id="grid">
      <?php foreach ($gal as $c): $b = $statusBadge[$c['status']] ?? ['', '#eee', '#333']; ?>
        <div class="cell">
          <img src="<?= $h($c['image_path']) ?>" alt="">
          <span class="bdg" style="background:<?= $b[1] ?>;color:<?= $b[2] ?>;"><?= $b[0] ?></span>
          <?php if (in_array($c['status'], ['waiting', 'skipped'], true)): ?>
            <form method="post" onsubmit="return confirm('이 사진을 뺄까요?');"><input type="hidden" name="action" value="del_photo"><input type="hidden" name="gid" value="<?= (int) $c['id'] ?>"><button class="del" title="빼기">×</button></form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <div class="cell addcell" onclick="document.getElementById('galFile').click();"><i class="ti ti-plus"></i></div>
    </div>
    <input type="file" id="galFile" accept="image/png,image/jpeg,image/webp" multiple style="display:none;">
    <p class="subtle" id="upMsg" style="font-size:12px;margin-top:8px;">사진을 여러 장 올려두면 알아서 하나씩 발행돼요. (한 장 50MB 이하)</p>
  </div>

  <!-- 오토파일럿 설정 -->
  <form method="post" class="card">
    <input type="hidden" name="action" value="save_settings">
    <h1 class="title" style="font-size:18px;"><i class="ti ti-robot"></i> 오토파일럿 설정</h1>

    <label class="toggle" style="margin:8px 0 16px;">
      <input type="checkbox" name="enabled" value="1" <?= !empty($ap['enabled']) ? 'checked' : '' ?> style="width:18px;height:18px;">
      <b>오토파일럿 켜기</b> <span class="subtle">— 정한 요일·시간에 갤러리 사진을 자동 발행</span>
    </label>

    <span class="field">발행 요일</span>
    <div style="margin:6px 0;">
      <?php foreach ($wdays as $n => $lbl): $on = ($apDays === 'daily' || in_array((string) $n, explode(',', $apDays), true)); ?>
        <span class="wd <?= $on ? 'on' : '' ?>" data-d="<?= $n ?>"><?= $lbl ?></span>
      <?php endforeach; ?>
      <span class="subtle" style="font-size:12px;margin-left:6px;">(다 선택 = 매일)</span>
    </div>
    <input type="hidden" name="days" id="daysHidden" value="<?= $h($apDays) ?>">

    <span class="field" style="margin-top:8px;">발행 시간</span>
    <input type="time" name="post_time" value="<?= $h($apTime) ?>" style="width:160px;">

    <span class="field" style="margin-top:14px;">올릴 곳</span>
    <div style="margin:6px 0;">
      <?php foreach (['instagram' => '인스타그램', 'facebook' => '페이스북', 'threads' => '스레드'] as $k => $lbl): ?>
        <label style="margin-right:14px;font-size:14px;"><input type="checkbox" name="targets[]" value="<?= $k ?>" <?= in_array($k, $apTargets, true) ? 'checked' : '' ?>> <?= $lbl ?></label>
      <?php endforeach; ?>
    </div>

    <span class="field" style="margin-top:8px;">카드 스타일</span>
    <div id="styleBox" style="margin:6px 0;">
      <?php foreach (['clean' => '깔끔', 'warm' => '따뜻', 'pop' => '팝', 'sale' => '세일', 'luxury' => '고급'] as $k => $lbl): ?>
        <span class="styleChip <?= ($ap['style'] ?? 'clean') === $k ? 'on' : '' ?>" data-s="<?= $k ?>"><?= $lbl ?></span>
      <?php endforeach; ?>
    </div>
    <input type="hidden" name="style" id="styleHidden" value="<?= $h($ap['style'] ?? 'clean') ?>">

    <span class="field" style="margin-top:14px;">이미지 방식</span>
    <select name="image_mode" style="width:280px;">
      <?php $afImg = $ap['image_mode'] ?? 'auto'; foreach (['auto' => '갤러리 우선, 없으면 AI 생성', 'gallery' => '갤러리 사진만 사용', 'ai' => '항상 AI가 이미지 생성'] as $ik => $il): ?>
        <option value="<?= $ik ?>" <?= $afImg === $ik ? 'selected' : '' ?>><?= $il ?></option>
      <?php endforeach; ?>
    </select>
    <p class="subtle" style="font-size:12px;margin:6px 0 0;">⚠️ 'AI 생성'은 실제 가게 사진이 아니에요 — 음식·실물 상품은 실제 사진을 권장해요.</p>

    <span class="field" style="margin-top:14px;">기본 홍보 방향 <span class="subtle" style="font-weight:400;">(주로 어떤 글을 쓸지)</span></span>
    <select name="focus" style="width:220px;">
      <?php $afFocus = $ap['focus'] ?? 'mix'; foreach (['mix' => '골고루 (자동 다양하게)', 'menu' => '메뉴·상품 위주', 'mood' => '분위기·공간 위주', 'story' => '감성·일상 위주'] as $fk => $fl): ?>
        <option value="<?= $fk ?>" <?= $afFocus === $fk ? 'selected' : '' ?>><?= $fl ?></option>
      <?php endforeach; ?>
    </select>

    <button class="btn btn-primary" style="margin-top:20px;">설정 저장</button>
  </form>

</div>
<?php render_shell_close(); ?>

<script>
  // 요일 칩.
  function syncDays(){
    var on=[].slice.call(document.querySelectorAll('.wd.on')).map(function(x){return x.getAttribute('data-d');});
    document.getElementById('daysHidden').value = (on.length===7||on.length===0) ? 'daily' : on.join(',');
  }
  document.querySelectorAll('.wd').forEach(function(w){ w.onclick=function(){ w.classList.toggle('on'); syncDays(); }; });
  syncDays();

  // 스타일 칩.
  document.querySelectorAll('#styleBox .styleChip').forEach(function(c){
    c.onclick=function(){ document.querySelectorAll('#styleBox .styleChip').forEach(function(x){x.classList.remove('on');}); c.classList.add('on'); document.getElementById('styleHidden').value=c.getAttribute('data-s'); };
  });

  // 갤러리 업로드(한 장씩 — 8MB 한도 우회, 끝나면 새로고침).
  var galFile=document.getElementById('galFile');
  galFile.addEventListener('change', async function(){
    var files=Array.prototype.slice.call(galFile.files||[]);
    if(!files.length) return;
    var msg=document.getElementById('upMsg');
    for(var i=0;i<files.length;i++){
      msg.textContent='⏳ 올리는 중 ('+(i+1)+'/'+files.length+')…';
      var fd=new FormData(); fd.append('photo', files[i]);
      try{ var r=await fetch('gallery_add.php',{method:'POST',body:fd}); var j=await r.json(); if(!j.ok){ msg.textContent='실패: '+(j.error||'업로드 오류'); return; } }
      catch(e){ msg.textContent='업로드 중 오류가 났어요.'; return; }
    }
    msg.textContent='✓ 올렸어요! 새로고침할게요…';
    location.reload();
  });
</script>
</body>
</html>
