<?php
/**
 * save_profile.php — 프로필 저장 (온보딩 + 설정 공용)
 * 왜 공용: 처음 만들 때나 나중에 수정할 때나 저장 로직은 같으므로.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/catalog.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: compose.php');
    exit;
}

$biz   = trim($_POST['biz_type'] ?? '');
$store = trim($_POST['store_name'] ?? '');
$tone  = trim($_POST['default_tone'] ?? '친근');
$intro = trim($_POST['intro'] ?? '');

// 검사: 업종은 정해진 목록 안의 값만, 가게명은 필수.
if (!isset($CATALOG[$biz]))           { exit('잘못된 업종입니다.'); }
if (!in_array($tone, $TONES, true))   { $tone = '친근'; }
if ($store === '')                    { exit('가게 이름을 입력해주세요.'); }

// 처음이면 INSERT, 있으면 UPDATE (1인 1프로필).
$pdo = db();
$pdo->prepare(
    'INSERT INTO sns_profiles (user_id, biz_type, store_name, default_tone, intro)
     VALUES (:uid, :biz, :store, :tone, :intro)
     ON CONFLICT (user_id) DO UPDATE SET biz_type=EXCLUDED.biz_type, store_name=EXCLUDED.store_name,
        default_tone=EXCLUDED.default_tone, intro=EXCLUDED.intro'
)->execute([
    ':uid' => $_SESSION['user_id'], ':biz' => $biz, ':store' => $store,
    ':tone' => $tone, ':intro' => ($intro !== '' ? $intro : null),
]);

// 설정에서 왔으면 설정으로, 온보딩에서 왔으면 글작성으로.
$to = (($_POST['from'] ?? '') === 'settings') ? 'settings.php?saved=1' : 'compose.php';
header('Location: ' . $to);
exit;
