<?php
/**
 * disk.php — uploads 폴더 용량 확인 + 정리 도구.
 *  닷홈 무료 디스크(500MB)가 꽉 차면 이미지 저장·발행이 실패하므로,
 *  여기서 사용량을 보고 오래된 파일을 지워 공간을 확보한다.
 */
require_once __DIR__ . '/profile.php';
require_login();

$dir = __DIR__ . '/uploads';
$msg = '';

// 정리 동작.
if (!empty($_GET['clean']) && is_dir($dir)) {
    $now = time(); $deleted = 0; $freed = 0;
    foreach (glob($dir . '/*') as $f) {
        if (!is_file($f)) { continue; }
        $old = ($now - filemtime($f)) > 3 * 86400; // 3일 지난 것
        $hit = ($_GET['clean'] === 'all') || ($_GET['clean'] === 'old' && $old);
        if ($hit) { $freed += filesize($f); @unlink($f) && $deleted++; }
    }
    $msg = "정리 완료: {$deleted}개 삭제, " . round($freed / 1048576, 1) . "MB 확보.";
}

// 현재 사용량 집계.
$files = is_dir($dir) ? array_filter(glob($dir . '/*'), 'is_file') : [];
$total = 0; $info = [];
foreach ($files as $f) { $s = filesize($f); $total += $s; $info[] = ['name' => basename($f), 'size' => $s, 'm' => filemtime($f)]; }
usort($info, fn($a, $b) => $b['size'] - $a['size']);
$totalMB = round($total / 1048576, 1);
$pct = min(100, round($total / (500 * 1048576) * 100));
?>
<!DOCTYPE html>
<html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>디스크 정리</title>
<style>
  body{font-family:'Apple SD Gothic Neo',sans-serif;max-width:620px;margin:30px auto;padding:0 16px;color:#1a1a1a;line-height:1.6;}
  h1{font-size:20px;} .bar{height:18px;background:#eee;border-radius:9px;overflow:hidden;margin:8px 0;}
  .fill{height:100%;background:<?= $pct > 85 ? '#dc2626' : '#0050cb' ?>;width:<?= $pct ?>%;}
  .btn{display:inline-block;padding:10px 16px;border-radius:8px;text-decoration:none;font-weight:700;font-size:14px;margin:6px 6px 0 0;}
  .b1{background:#0050cb;color:#fff;} .b2{background:#fdecec;color:#c0392b;border:1px solid #f4c4c4;}
  table{width:100%;border-collapse:collapse;font-size:13px;margin-top:14px;} td{border-bottom:1px solid #eee;padding:6px 4px;}
  .ok{background:#e8f5ee;color:#1d7a4d;padding:10px;border-radius:8px;}
</style></head><body>
<h1>💾 uploads 폴더 용량</h1>
<?php if ($msg): ?><p class="ok">✓ <?= htmlspecialchars($msg) ?></p><?php endif; ?>

<p><b><?= $totalMB ?>MB</b> 사용 중 · 파일 <?= count($files) ?>개 · 닷홈 무료 한도 약 500MB</p>
<div class="bar"><div class="fill"></div></div>
<p style="font-size:13px;color:#666"><?= $pct ?>% (전체 닷홈 디스크 기준 대략치 — 다른 파일도 있으면 실제론 더 찼을 수 있어요)</p>

<?php if ($pct > 70): ?><p style="color:#c0392b;font-weight:700">⚠ 거의 찼어요. 정리하면 발행이 다시 될 거예요.</p><?php endif; ?>

<a class="btn b1" href="disk.php?clean=old" onclick="return confirm('3일 지난 파일을 지울까요?')">🧹 3일 지난 파일 정리</a>
<a class="btn b2" href="disk.php?clean=all" onclick="return confirm('uploads의 모든 파일을 지웁니다. 이미 발행된 글의 사진은 SNS에 그대로 있으니 안전해요. 진행할까요?')">전체 비우기</a>

<h3 style="margin-top:22px;">큰 파일 Top 15</h3>
<table>
  <?php foreach (array_slice($info, 0, 15) as $it): ?>
    <tr><td><?= htmlspecialchars($it['name']) ?></td>
        <td style="text-align:right;white-space:nowrap;"><?= round($it['size'] / 1048576, 2) ?>MB</td>
        <td style="text-align:right;color:#999;white-space:nowrap;"><?= date('n/j H:i', $it['m']) ?></td></tr>
  <?php endforeach; ?>
</table>
<p style="font-size:13px;color:#666;margin-top:16px;">※ 여기 파일을 지워도 <b>이미 SNS에 올라간 게시물은 그대로</b> 남아요. (SNS가 자기 서버에 사본을 가지므로)</p>
</body></html>
