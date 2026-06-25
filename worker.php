<?php
/**
 * worker.php - 서버 안에서 "24시간 상시 실행"되는 예약 발행 워커.
 *
 * php_server(php -S)처럼 백그라운드로 한 번 띄워두면, 60초마다 예약 글을 확인해 발행한다.
 * 외부 크론(cron-job.org)이 필요 없다. (cron.php와 같은 로직을 쓰되, 스스로 반복한다.)
 *
 * 띄우는 법(둘 중 하나):
 *   - 백그라운드: nohup php /home/songsh/app/worker.php >> /home/songsh/worker.log 2>&1 &
 *   - php_server를 띄우는 스크립트 옆에 위 한 줄을 추가하면 재부팅에도 같이 살아남음.
 *
 * 멈추는 법: 프로세스를 종료(kill)하면 됨. (lock 파일 덕에 두 개가 동시에 돌지 않음)
 */

if (PHP_SAPI !== 'cli') {
    // 웹으로 열면 무한 루프가 되어 멈추지 않으니 막는다(워커는 CLI 전용).
    http_response_code(403);
    exit("worker.php는 명령줄(php worker.php)로만 실행하세요.\n");
}

require_once __DIR__ . '/lib_publish.php';
require_once __DIR__ . '/lib_autopilot.php';

@set_time_limit(0);       // 무한 실행 허용
ignore_user_abort(true);
date_default_timezone_set('Asia/Seoul'); // 로그 시각도 한국시간으로

// --- 중복 실행 방지: 워커가 동시에 두 개 돌지 않게 잠금 ---
$lockPath = __DIR__ . '/uploads/.worker.lock';
$lock = @fopen($lockPath, 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "이미 다른 worker가 실행 중이에요.\n");
    exit(1);
}

$INTERVAL = 60; // 초. 더 촘촘히 하려면 30 등으로.
fwrite(STDOUT, '[worker] 시작 — ' . $INTERVAL . "초마다 예약을 확인합니다.\n");

while (true) {
    try {
        $r = process_due_posts(db());
        if ($r['processed'] > 0) {
            fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] 발행 ' . $r['processed'] . "건\n" . implode("\n", $r['log']) . "\n");
        }
    } catch (Throwable $e) {
        // 한 번 실패해도 루프는 계속(다음 주기에 재시도).
        fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] 발행오류: ' . $e->getMessage() . "\n");
    }

    // 오토파일럿: 다음 발행 예고를 미리 준비.
    try {
        $ar = autopilot_tick(db());
        if (!empty($ar['log'])) {
            fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] 오토파일럿: ' . implode(' / ', $ar['log']) . "\n");
        }
    } catch (Throwable $e) {
        fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] 오토파일럿오류: ' . $e->getMessage() . "\n");
    }

    sleep($INTERVAL);
}
