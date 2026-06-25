<?php
/**
 * delete_post.php — 예약 글 삭제
 *
 * 하는 일: 사용자가 자기 예약 글을 지웁니다.
 * 왜 user_id를 같이 검사하나: 남의 글을 지우지 못하게 하기 위해(보안).
 *                          글 번호만 믿으면 다른 사람 글도 지울 수 있어서.
 */
require_once __DIR__ . '/db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if ($id > 0) {
    // 첨부 이미지가 있으면 파일도 함께 삭제 (디스크 정리).
    $find = db()->prepare('SELECT image_path FROM sns_posts WHERE id = ? AND user_id = ?');
    $find->execute([$id, $_SESSION['user_id']]);
    $row = $find->fetch();

    if ($row) {
        if (!empty($row['image_path'])) {
            $file = __DIR__ . '/' . $row['image_path'];
            if (is_file($file)) {
                @unlink($file);
            }
        }
        // 내 글만 삭제 (user_id 조건이 핵심 안전장치).
        $del = db()->prepare('DELETE FROM sns_posts WHERE id = ? AND user_id = ?');
        $del->execute([$id, $_SESSION['user_id']]);
    }
}

header('Location: posts.php');
exit;
