<?php
/**
 * cron.php - 예약 발행 "외부 트리거"용 (한 번 호출하면 그 시점에 시간 된 글들을 발행).
 *
 * 내부 상시 실행을 쓸 거면 worker.php를 띄우면 되고(외부 호출 불필요),
 * 외부 무료 크론(cron-job.org 등)을 쓸 거면 이 주소를 주기적으로 호출하면 된다.
 *   예) */5 * * * *  또는 cron-job.org가 5분마다  https://도메인/cron.php?key=설정한키
 *
 * 보안: config.php 에 CRON_KEY 를 정해두면 ?key= 가 맞아야 실행된다(CLI는 항상 허용).
 * 실제 발행 로직은 lib_publish.php(worker.php와 공용)에 있다.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_publish.php';

header('Content-Type: text/plain; charset=utf-8');

if (PHP_SAPI !== 'cli') {
    if (defined('CRON_KEY') && CRON_KEY !== '' && (($_GET['key'] ?? '') !== CRON_KEY)) {
        http_response_code(403);
        echo "forbidden\n";
        exit;
    }
}

$r = process_due_posts(db());
echo '처리 ' . $r['processed'] . "건\n" . implode("\n", $r['log']) . "\n";
