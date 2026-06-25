<?php
/**
 * save_post.php — 작성한 글을 검사하고 DB에 저장 (예약)
 *
 * 하는 일: compose.php가 보낸 내용을 받아 ① 검사 → ② 이미지 저장(있으면)
 *         → ③ DB에 예약 글로 저장 → ④ 예약 목록으로 이동.
 *
 * 왜 저장 처리를 따로 두나: 검사·저장 로직을 한곳에 모아두면
 *                       화면 코드(compose)가 깔끔해지고 보안 처리도 한 군데서 챙길 수 있어서.
 */
require_once __DIR__ . '/db.php';

// 로그인 보호 + POST 요청만 허용.
// 왜: 로그인 안 한 사람이나 잘못된 접근으로 글이 저장되면 안 되기 때문.
if (empty($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

function back_with_error(string $msg): void
{
    // 왜: 문제가 생기면 빈 화면 대신 이유를 보여주고 되돌아가게.
    echo '<meta charset="utf-8"><div style="font-family:sans-serif;padding:40px;">';
    echo '<h3>저장 중 문제가 발생했습니다</h3><p style="color:#666">' . htmlspecialchars($msg) . '</p>';
    echo '<a href="compose.php">← 다시 작성</a></div>';
    exit;
}

// 업로드 실패 코드를 사람이 읽을 말로 바꿔준다.
// 왜: 사진이 조용히 사라지면 "사진을 넣어주세요"라고만 떠서 원인을 알 수 없기 때문.
function upload_err_text(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:  return '사진 파일이 서버가 허용하는 업로드 용량을 초과했어요(서버 설정 한도)';
        case UPLOAD_ERR_PARTIAL:    return '사진이 일부만 전송됐어요(네트워크가 끊겼을 수 있어요)';
        case UPLOAD_ERR_NO_TMP_DIR: return '서버에 임시 폴더가 없어요(서버 설정 문제)';
        case UPLOAD_ERR_CANT_WRITE: return '서버 디스크에 저장하지 못했어요';
        default:                    return '업로드 오류(코드 ' . $code . ')';
    }
}

// ── 1) 입력값 검사 ──
$content = trim($_POST['content'] ?? '');
$publishMode = $_POST['publish_mode'] ?? 'schedule';  // now(지금) 또는 schedule(예약)
// 대상 SNS는 쉼표로 묶인 문자열(targets_csv)로 들어옴 → 배열로 분해.
$targets = array_filter(array_map('trim', explode(',', $_POST['targets_csv'] ?? '')));

if ($content === '') {
    back_with_error('글 내용이 비어 있습니다.');
}
if (count($targets) === 0) {
    back_with_error('대상 SNS를 하나 이상 선택해주세요.');
}

// 대상 SNS는 정해진 값만 허용 (안전: 엉뚱한 값이 들어오는 것 방지).
$allowed = ['instagram', 'facebook', 'threads', 'youtube', 'band'];
$targets = array_values(array_intersect($targets, $allowed));
if (count($targets) === 0) {
    back_with_error('올바른 대상 SNS가 아닙니다.');
}
$targetsStr = implode(',', $targets);

// 발행 시각·반복 결정.
// now=지금 / schedule=1회 예약 / repeat=반복(매일·매주).
$repeatRule = 'none';
if ($publishMode === 'now') {
    $scheduledDb = date('Y-m-d H:i:s');
} else {
    $date = $_POST['sched_date'] ?? '';
    $time = $_POST['sched_time'] ?? '';
    $ts = strtotime($date . ' ' . $time);
    if ($date === '' || $time === '' || $ts === false) {
        back_with_error('날짜와 시간을 정해주세요.');
    }
    $scheduledDb = date('Y-m-d H:i:s', $ts);
    if ($publishMode === 'repeat') {
        $r = $_POST['repeat_rule'] ?? 'daily';
        $repeatRule = in_array($r, ['daily', 'weekly'], true) ? $r : 'daily';
    }
}

// ── 2) 미디어 저장 (사진 여러 장 — 최대 10 — 또는 영상) ──
// 사진은 콤마(,)로 이어 한 칸에 저장한다. (예: uploads/a.jpg,uploads/b.jpg)
$paths = [];
$newUploads = [];   // 이번에 새로 업로드된 원본 사진 (sns_images 기록용)
$dir = __DIR__ . '/uploads';
if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
if (!is_dir($dir) || !is_writable($dir)) {
    back_with_error('업로드 폴더에 쓸 수 없습니다. uploads 폴더 권한을 확인하세요.');
}
$okExt = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

// (a) 업로드한 사진들 (images[])
if (!empty($_FILES['images']) && is_array($_FILES['images']['name'])) {
    $cnt = count($_FILES['images']['name']);
    for ($i = 0; $i < $cnt; $i++) {
        if (count($paths) >= 10) { break; }
        $upErr = $_FILES['images']['error'][$i];
        if ($upErr === UPLOAD_ERR_NO_FILE) { continue; } // 그 칸은 그냥 비어 있을 뿐(정상)
        if ($upErr !== UPLOAD_ERR_OK) {
            // 사진을 넣었는데 도착을 못 한 경우 → 조용히 버리지 말고 이유를 알려준다.
            back_with_error('사진 업로드에 실패했어요: ' . upload_err_text($upErr) . '.');
        }
        $ext = strtolower(pathinfo($_FILES['images']['name'][$i], PATHINFO_EXTENSION));
        if (!in_array($ext, $okExt, true)) { back_with_error('이미지는 jpg, png, gif, webp만 올릴 수 있습니다.'); }
        if ($_FILES['images']['size'][$i] > 8 * 1024 * 1024) { back_with_error('이미지 한 장은 8MB 이하만 가능합니다.'); }
        $newName = 'img_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file($_FILES['images']['tmp_name'][$i], $dir . '/' . $newName)) {
            back_with_error('이미지 저장에 실패했습니다.');
        }
        $paths[] = 'uploads/' . $newName;
        $newUploads[] = 'uploads/' . $newName;
    }
}

// (b) AI/기사 이미지 주소들 (image_urls[])
$urls = $_POST['image_urls'] ?? [];
if (!is_array($urls)) { $urls = [$urls]; }
foreach ($urls as $u) {
    if (count($paths) >= 10) { break; }
    $u = trim((string) $u);
    if ($u !== '' && (preg_match('#^https?://#i', $u) || preg_match('#^uploads/#', $u))) {
        $paths[] = mb_substr($u, 0, 500);
    }
}

// (c) 사진이 하나도 없으면 영상 시도.
if (empty($paths) && !empty($_FILES['video']['name'])) {
    // 영상이 도착 못 했으면(대부분 서버 용량 한도 초과) 조용히 넘기지 말고 이유를 알려준다.
    // 왜: 안 그러면 영상이 빠진 채 "글만" 발행돼 헷갈린다.
    $vErr = $_FILES['video']['error'];
    if ($vErr !== UPLOAD_ERR_OK) {
        back_with_error('영상 업로드에 실패했어요: ' . upload_err_text($vErr) . '. 영상은 용량이 커서 서버 한도를 넘기 쉬워요. (.user.ini의 upload_max_filesize·post_max_size를 늘리거나, 더 짧은 영상으로 시도해 주세요)');
    }
    $vext = strtolower(pathinfo($_FILES['video']['name'], PATHINFO_EXTENSION));
    if (!in_array($vext, ['mp4', 'mov', 'webm', 'm4v'], true)) { back_with_error('영상은 mp4, mov, webm만 올릴 수 있습니다.'); }
    if ($_FILES['video']['size'] > 300 * 1024 * 1024) { back_with_error('영상 용량은 300MB 이하만 가능합니다.'); }
    $vname = 'vid_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $vext;
    if (!move_uploaded_file($_FILES['video']['tmp_name'], $dir . '/' . $vname)) { back_with_error('영상 저장에 실패했습니다.'); }
    $paths[] = 'uploads/' . $vname;
}

// 최대 10장 제한 후 콤마로 합치기.
$paths = array_slice($paths, 0, 10);
$imagePath = $paths ? implode(',', $paths) : null;

// ── 3) DB에 글 저장 ──
$pdo = db();

// 업로드한 원본 사진을 이미지 기록(sns_images)에 저장 — 테이블 없으면 무시.
try {
    $stImg = $pdo->prepare("INSERT INTO sns_images (user_id, path, source) VALUES (:u, :p, 'upload')");
    foreach ($newUploads as $np) { $stImg->execute([':u' => $_SESSION['user_id'], ':p' => $np]); }
} catch (Throwable $e) { /* 기록 실패는 무시 */ }
$stmt = $pdo->prepare(
    'INSERT INTO sns_posts (user_id, content, image_path, scheduled_at, targets, status, repeat_rule)
     VALUES (:uid, :content, :img, :sched, :targets, :status, :repeat)
     RETURNING id'
);
$stmt->execute([
    ':uid'     => $_SESSION['user_id'],
    ':content' => $content,
    ':img'     => $imagePath,
    ':sched'   => $scheduledDb,
    ':targets' => $targetsStr,
    ':status'  => 'scheduled', // 예약·반복은 이대로, '지금'은 아래에서 결과로 갱신
    ':repeat'  => $repeatRule,
]);
$postId = (int) $stmt->fetchColumn();   // PostgreSQL: RETURNING id 로 새 글 번호 받기

// ── 4) "지금 발행"이면 실제 SNS에 올린다 ──
// 왜 여기서만: 예약·반복은 크론이 시각 맞춰 올리고, '지금'만 즉시 발행한다.
if ($publishMode === 'now') {
    require_once __DIR__ . '/lib_meta.php';
    require_once __DIR__ . '/lib_channels.php';
    $uid = (int) $_SESSION['user_id'];
    $results = []; $tried = false; $anyFail = false;

    // 한 플랫폼 발행 결과를 표준 형태로 담는 도우미.
    // 왜: 화면 표시·DB 기록을 한 형식으로 처리하려고 모양을 통일한다.
    $record = function (string $key, string $label, array $r) use (&$results, &$anyFail) {
        $results[] = [
            'key'       => $key,
            'label'     => $label,
            'ok'        => !empty($r['ok']),
            'error'     => $r['error'] ?? '',
            'id'        => $r['id'] ?? '',
            'permalink' => $r['permalink'] ?? '',
        ];
        if (empty($r['ok'])) { $anyFail = true; }
    };

    // 인스타그램.
    if (in_array('instagram', $targets, true)) {
        $tried = true;
        $cred = get_channel($uid, 'instagram');
        // 페북 연동 정보도 같이 넘긴다: 인스타가 우리 서버에서 사진을 못 가져올 때
        // 사진을 메타 CDN(fbcdn) 경유로 올리기 위함(없으면 우리 서버 주소로 폴백).
        $fbCredForImg = get_channel($uid, 'facebook');
        $r = $cred ? meta_publish_instagram($content, (string) $imagePath, $cred, $fbCredForImg)
                   : ['ok' => false, 'error' => '인스타그램이 연동되지 않았어요. (설정 → 채널 연동)'];
        $record('instagram', '인스타그램', $r);
    }
    // 페이스북 페이지.
    if (in_array('facebook', $targets, true)) {
        $tried = true;
        $cred = get_channel($uid, 'facebook');
        $r = $cred ? fb_publish_page($content, (string) $imagePath, $cred)
                   : ['ok' => false, 'error' => '페이스북이 연동되지 않았어요. (설정 → 채널 연동)'];
        // 페북은 게시물 id로 바로가기 주소를 만든다.
        if (!empty($r['ok']) && !empty($r['id'])) { $r['permalink'] = 'https://www.facebook.com/' . $r['id']; }
        $record('facebook', '페이스북', $r);
    }
    // 스레드.
    if (in_array('threads', $targets, true)) {
        $tried = true;
        require_once __DIR__ . '/lib_threads.php';
        $cred = get_channel($uid, 'threads');
        // 사진을 메타 CDN(fbcdn) 경유로 올리기 위해 페북 인증정보도 같이 넘긴다.
        $fbCredForImg = get_channel($uid, 'facebook');
        $r = $cred ? threads_publish($content, (string) $imagePath, $cred, $fbCredForImg)
                   : ['ok' => false, 'error' => '스레드가 연동되지 않았어요. (설정 → 채널 연동)'];
        $record('threads', '스레드', $r);
    }
    // 유튜브 (영상 전용 — 올린 영상을 그대로 업로드, 세로·짧으면 쇼츠).
    if (in_array('youtube', $targets, true)) {
        $tried = true;
        require_once __DIR__ . '/lib_youtube.php';
        $cred = get_channel($uid, 'youtube');
        $r = $cred ? youtube_publish($content, (string) $imagePath, $cred)
                   : ['ok' => false, 'error' => '유튜브가 연동되지 않았어요. (설정 → 채널 연동)'];
        $record('youtube', '유튜브', $r);
    }
    // 네이버 밴드.
    if (in_array('band', $targets, true)) {
        $tried = true;
        require_once __DIR__ . '/lib_band.php';
        $cred = get_channel($uid, 'band');
        $r = $cred ? band_publish($content, (string) $imagePath, $cred)
                   : ['ok' => false, 'error' => '밴드가 연동되지 않았어요. (설정 → 채널 연동)'];
        $record('band', '밴드', $r);
    }

    // ── 발행 결과에 따라 글 상태 갱신 ──
    // 하나라도 실패하면 'failed', 모두 성공하면 'published'.
    $finalStatus = !$tried ? 'scheduled' : ($anyFail ? 'failed' : 'published');
    try {
        $pdo->prepare('UPDATE sns_posts SET status = :s WHERE id = :id')
            ->execute([':s' => $finalStatus, ':id' => $postId]);
    } catch (Throwable $e) { /* 상태 갱신 실패는 치명적이지 않으므로 무시 */ }

    // ── 성공한 발행은 기록(sns_published)에 남긴다 — 내역 페이지의 바로가기용.
    try {
        $stPub = $pdo->prepare(
            'INSERT INTO sns_published (user_id, post_id, platform, media_id, permalink, published_at)
             VALUES (:u, :pid, :p, :m, :l, NOW())
             ON CONFLICT (platform, media_id) DO NOTHING'
        );
        foreach ($results as $res) {
            if ($res['ok'] && $res['id'] !== '') {
                $stPub->execute([':u' => $uid, ':pid' => $postId, ':p' => $res['key'], ':m' => $res['id'], ':l' => $res['permalink']]);
            }
        }
    } catch (Throwable $e) { /* 기록 실패는 무시(테이블 없을 수 있음) */ }

    // ── 결과를 flash 메시지로 담아 목록(posts.php)으로 이동 ──
    // 왜: 이 앱은 "발행 → 목록에서 결과·바로가기 확인" 흐름(사이드바 디자인 유지).
    //     자세한 플랫폼별 성공/실패·바로가기는 posts.php 목록에서 보여준다.
    $okCount = 0; $labels = [];
    foreach ($results as $res) {
        if ($res['ok']) { $okCount++; }
        $labels[] = $res['label'] . ' ' . ($res['ok'] ? '✓' : '✗');
    }
    $kind = (!$tried || $anyFail) ? ($okCount > 0 ? 'warn' : 'err') : 'ok';
    $_SESSION['flash'] = $kind . ':' . ($results ? implode(' · ', $labels) : '발행 대상이 없었어요.');
    header('Location: posts.php');
    exit;
}

// ── 예약·반복 글: 저장 완료 → 목록으로 ──
// 왜: '지금'이 아니면 크론(예약 실행기)이 정해진 시각에 맞춰 발행하므로,
//     여기서는 저장 완료만 알리고 목록(posts.php)에서 확인하게 한다.
$_SESSION['flash'] = 'ok:예약이 저장됐어요. 정한 시각에 자동으로 올라가요.';
header('Location: posts.php');
exit;