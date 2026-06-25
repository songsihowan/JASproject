<?php
/**
 * upload_one.php - 사진 "한 장"만 받아 uploads에 저장하고 경로를 돌려준다(JSON).
 *
 * 왜: 서버가 한 요청당 8MB까지만 받아서, 여러 장을 한 번에 보내면 막힌다.
 *     그래서 auto.php가 사진을 "한 장씩" 이 파일로 따로 올리고(각 요청이 작음),
 *     받은 경로들만 모아 auto_post.php(카드 생성)로 넘긴다.
 */
require_once __DIR__ . '/profile.php';
require_login();
header('Content-Type: application/json; charset=utf-8');

function jout(array $a): void { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jout(['ok' => false, 'error' => '잘못된 접근']); }
if (empty($_FILES['photo']['name'])) { jout(['ok' => false, 'error' => '사진이 없어요.']); }

$e = $_FILES['photo']['error'];
if ($e === UPLOAD_ERR_INI_SIZE || $e === UPLOAD_ERR_FORM_SIZE) {
    jout(['ok' => false, 'error' => '이 사진이 서버 한도(8MB)를 넘어요. 더 작은 사진으로 올려주세요.']);
}
if ($e !== UPLOAD_ERR_OK) { jout(['ok' => false, 'error' => '업로드 실패(코드 ' . $e . ')']); }

$ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) { jout(['ok' => false, 'error' => 'jpg·png·webp만 돼요.']); }
if ($_FILES['photo']['size'] > 50 * 1024 * 1024) { jout(['ok' => false, 'error' => '사진 한 장은 50MB 이하만요.']); }

$dir = __DIR__ . '/uploads';
if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
if (!is_dir($dir) || !is_writable($dir)) { jout(['ok' => false, 'error' => 'uploads 폴더 권한을 확인하세요.']); }

$name = 'orig_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
if (!move_uploaded_file($_FILES['photo']['tmp_name'], $dir . '/' . $name)) {
    jout(['ok' => false, 'error' => '사진 저장에 실패했어요.']);
}
@chmod($dir . '/' . $name, 0644);

jout(['ok' => true, 'path' => 'uploads/' . $name]);
