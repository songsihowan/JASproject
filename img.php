<?php
/**
 * img.php — 업로드한 사진/영상을 "확실한 이미지 표시(Content-Type)"로 내보내는 전용 출구.
 *
 * 왜 필요한가:
 *   인스타그램은 사진을 "주소(URL)"로만 받아가는데, 그 주소가 진짜 이미지로 "표시"돼 있어야
 *   사진으로 인정한다. 어떤 서버는 .jpg 파일을 이미지가 아닌 엉뚱한 형식으로 내보내서
 *   ("Only photo or video can be accepted as media type") 발행이 막힌다.
 *   이 파일은 항상 올바른 Content-Type으로 "원본 그대로"를 내보내 그 문제를 없앤다.
 *
 * 쓰는 법: img.php?f=uploads/사진이름.jpg
 *
 * 보안: uploads 폴더 안의 파일만 허용한다(상위 폴더 접근·경로 조작 차단).
 */

// 1) 파라미터 정리.
$f = isset($_GET['f']) ? (string) $_GET['f'] : '';
$f = str_replace('\\', '/', $f);

// 2) 위험한 입력 차단: 빈 값 / 상위폴더(..) / 널바이트.
if ($f === '' || strpos($f, '..') !== false || strpos($f, "\0") !== false) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('bad request');
}

// 3) 반드시 uploads/ 안의 파일이어야 함.
$rel = ltrim($f, '/');
if (strpos($rel, 'uploads/') !== 0) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('forbidden');
}

// 4) 실제 경로가 정말로 uploads 폴더 안인지 한 번 더 확인(심볼릭/조작 방지).
$path    = __DIR__ . '/' . $rel;
$real    = realpath($path);
$baseDir = realpath(__DIR__ . '/uploads');
if ($real === false || $baseDir === false || strpos($real, $baseDir) !== 0 || !is_file($real)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('not found');
}

// 5) 확장자 → 올바른 Content-Type.
$ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
$types = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'mp4'  => 'video/mp4',
    'mov'  => 'video/quicktime',
    'webm' => 'video/webm',
    'm4v'  => 'video/x-m4v',
];
$ct = $types[$ext] ?? 'application/octet-stream';

// 6) 깨끗하게 원본 바이트만 내보낸다(리다이렉트·HTML 없이).
if (ob_get_level()) { ob_end_clean(); } // 혹시 모를 출력버퍼 비우기(이미지 깨짐 방지)
header('Content-Type: ' . $ct);
header('Content-Length: ' . filesize($real));
header('Cache-Control: public, max-age=3600');
header('X-Robots-Tag: all'); // 크롤러(인스타/페북)에게 "가져가도 됨" 명시
readfile($real);
exit;
