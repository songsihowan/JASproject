<?php
/**
 * fb_save_page.php — 페이지가 여러 개일 때, 사용자가 고른 페이지를 저장.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/lib_meta.php';
require_once __DIR__ . '/lib_channels.php';
require_login();

$pages = $_SESSION['fb_pages'] ?? [];
$idx   = isset($_POST['idx']) ? (int) $_POST['idx'] : -1;

if (!isset($pages[$idx])) {
    header('Location: connect.php?err=' . urlencode('페이지 선택 정보가 만료됐어요. 다시 연동해주세요.'));
    exit;
}
$pg = $pages[$idx];
save_channel((int) $_SESSION['user_id'], 'facebook', (string) $pg['id'], $pg['name'] ?? '', $pg['access_token'], null);
// 페이지에 연결된 인스타 비즈니스 계정도 트렌드 수집용으로 저장.
$userTok = $_SESSION['fb_user_token'] ?? '';
if ($userTok !== '') { fb_save_ig_biz((int) $_SESSION['user_id'], (string) $pg['id'], $userTok); }
unset($_SESSION['fb_pages'], $_SESSION['fb_user_token']);

header('Location: connect.php?ok=facebook');
exit;
