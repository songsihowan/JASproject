<?php
/**
 * band_save.php — 밴드가 여러 개일 때 고른 밴드를 저장.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/lib_channels.php';
require_login();

$token = $_SESSION['band_token'] ?? '';
$bands = $_SESSION['band_list'] ?? [];
$idx   = isset($_POST['idx']) ? (int) $_POST['idx'] : -1;

if ($token === '' || !isset($bands[$idx])) {
    header('Location: connect.php?err=' . urlencode('밴드 선택 정보가 만료됐어요. 다시 연동해주세요.'));
    exit;
}
$b = $bands[$idx];
save_channel((int) $_SESSION['user_id'], 'band', $b['band_key'], $b['name'], $token, null);
unset($_SESSION['band_token'], $_SESSION['band_list']);

header('Location: connect.php?ok=band');
exit;
