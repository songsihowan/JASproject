<?php
/**
 * gallery_add.php — 갤러리에 사진 "한 장" 추가(JSON 응답).
 * upload_one.php와 같은 방식(한 장씩 → 8MB 한도 우회)으로 받아 sns_gallery에 'waiting'으로 기록.
 */
require_once __DIR__ . '/profile.php';
require_login();
require_once __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');

function gout(array $a): void { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { gout(['ok' => false, 'error' => '잘못된 접근']); }
if (empty($_FILES['photo']['name'])) { gout(['ok' => false, 'error' => '사진이 없어요.']); }

$e = $_FILES['photo']['error'];
if ($e === UPLOAD_ERR_INI_SIZE || $e === UPLOAD_ERR_FORM_SIZE) { gout(['ok' => false, 'error' => '이 사진이 서버 한도를 넘어요. 더 작은 사진으로.']); }
if ($e !== UPLOAD_ERR_OK) { gout(['ok' => false, 'error' => '업로드 실패(코드 ' . $e . ')']); }

$ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) { gout(['ok' => false, 'error' => 'jpg·png·webp만 돼요.']); }
if ($_FILES['photo']['size'] > 50 * 1024 * 1024) { gout(['ok' => false, 'error' => '사진 한 장은 50MB 이하만요.']); }

$dir = __DIR__ . '/uploads';
if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
if (!is_dir($dir) || !is_writable($dir)) { gout(['ok' => false, 'error' => 'uploads 폴더 권한을 확인하세요.']); }

$name = 'gal_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
if (!move_uploaded_file($_FILES['photo']['tmp_name'], $dir . '/' . $name)) { gout(['ok' => false, 'error' => '사진 저장에 실패했어요.']); }
@chmod($dir . '/' . $name, 0644);

$uid = (int) $_SESSION['user_id'];
try {
    db()->prepare("INSERT INTO sns_gallery (user_id, image_path, status) VALUES (?,?, 'waiting')")
        ->execute([$uid, 'uploads/' . $name]);
} catch (Throwable $ex) {
    gout(['ok' => false, 'error' => '갤러리 기록 실패(테이블 확인): ' . $ex->getMessage()]);
}

gout(['ok' => true, 'path' => 'uploads/' . $name]);
