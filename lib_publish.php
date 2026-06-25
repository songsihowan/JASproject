<?php
/**
 * lib_publish.php - 예약 발행 "공용 로직".
 * cron.php(외부 트리거)와 worker.php(서버 내부 상시 실행)가 똑같이 이 함수를 쓴다.
 *
 *  - publish_targets()   : 한 글을 대상 SNS들에 실제 발행.
 *  - process_due_posts() : 시간이 된 예약 글들을 찾아 발행하고 상태를 갱신(반복이면 재예약).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib_channels.php';
require_once __DIR__ . '/lib_meta.php';

/** 한 글을 모든 대상에 발행. 반환 [anyOk, anyFail, results[]] */
function publish_targets(int $uid, string $content, ?string $imagePath, array $targets): array
{
    $results = []; $anyOk = false; $anyFail = false;
    $img = (string) $imagePath;

    $rec = function (string $key, array $r) use (&$results, &$anyOk, &$anyFail) {
        $ok = !empty($r['ok']);
        $results[] = ['key' => $key, 'ok' => $ok, 'id' => $r['id'] ?? '', 'permalink' => $r['permalink'] ?? '', 'error' => $r['error'] ?? ''];
        if ($ok) { $anyOk = true; } else { $anyFail = true; }
    };

    if (in_array('instagram', $targets, true)) {
        $cred = get_channel($uid, 'instagram');
        $fbForImg = get_channel($uid, 'facebook'); // 사진 메타 CDN 경유용
        $r = $cred ? meta_publish_instagram($content, $img, $cred, $fbForImg) : ['ok' => false, 'error' => '인스타그램 미연동'];
        $rec('instagram', $r);
    }
    if (in_array('facebook', $targets, true)) {
        $cred = get_channel($uid, 'facebook');
        $r = $cred ? fb_publish_page($content, $img, $cred) : ['ok' => false, 'error' => '페이스북 미연동'];
        if (!empty($r['ok']) && !empty($r['id'])) { $r['permalink'] = 'https://www.facebook.com/' . $r['id']; }
        $rec('facebook', $r);
    }
    if (in_array('threads', $targets, true)) {
        require_once __DIR__ . '/lib_threads.php';
        $cred = get_channel($uid, 'threads');
        $fbForImg = get_channel($uid, 'facebook');
        $r = $cred ? threads_publish($content, $img, $cred, $fbForImg) : ['ok' => false, 'error' => '스레드 미연동'];
        $rec('threads', $r);
    }
    if (in_array('youtube', $targets, true)) {
        require_once __DIR__ . '/lib_youtube.php';
        $cred = get_channel($uid, 'youtube');
        $r = $cred ? youtube_publish($content, $img, $cred) : ['ok' => false, 'error' => '유튜브 미연동'];
        $rec('youtube', $r);
    }
    if (in_array('band', $targets, true)) {
        if (is_file(__DIR__ . '/lib_band.php')) {
            require_once __DIR__ . '/lib_band.php';
            $cred = get_channel($uid, 'band');
            $r = ($cred && function_exists('band_publish')) ? band_publish($content, $img, $cred) : ['ok' => false, 'error' => '밴드 미연동'];
        } else {
            $r = ['ok' => false, 'error' => '밴드 모듈 없음'];
        }
        $rec('band', $r);
    }

    return [$anyOk, $anyFail, $results];
}

/**
 * 시간이 된 예약 글들을 처리(발행). 반환 ['processed'=>건수, 'log'=>줄들].
 * - 중복 실행 방지: 글을 'publishing'으로 먼저 선점(claim).
 * - 반복(daily/weekly): 다음 회차로 재예약. 아니면 published/failed로 확정.
 */
function process_due_posts(PDO $pdo, int $limit = 20): array
{
    $log = []; $processed = 0;

    // 시간대 정렬: 예약 시간은 한국시간(KST)으로 저장되므로 NOW()도 KST로 맞춘다.
    // (이걸 안 하면 DB가 UTC라 예약이 ~9시간 늦게 발행됨)
    try { $pdo->exec("SET TIME ZONE 'Asia/Seoul'"); } catch (Throwable $e) { /* 무시 */ }

    try {
        $due = $pdo->query(
            "SELECT id, user_id, content, image_path, targets, repeat_rule
               FROM sns_posts
              WHERE status = 'scheduled' AND scheduled_at <= NOW()
              ORDER BY scheduled_at ASC
              LIMIT " . (int) $limit
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return ['processed' => 0, 'log' => ['DB 조회 실패: ' . $e->getMessage()]];
    }
    if (!$due) { return ['processed' => 0, 'log' => []]; }

    foreach ($due as $post) {
        $id  = (int) $post['id'];
        $uid = (int) $post['user_id'];

        // 선점: 다른 실행이 같은 글을 못 집게.
        $claim = $pdo->prepare("UPDATE sns_posts SET status='publishing' WHERE id=:id AND status='scheduled'");
        $claim->execute([':id' => $id]);
        if ($claim->rowCount() === 0) { continue; }

        $targets = array_values(array_filter(array_map('trim', explode(',', (string) $post['targets']))));
        [$anyOk, $anyFail, $results] = publish_targets($uid, (string) $post['content'], $post['image_path'], $targets);

        // 성공 기록.
        try {
            $stPub = $pdo->prepare(
                'INSERT INTO sns_published (user_id, post_id, platform, media_id, permalink, published_at)
                 VALUES (:u,:pid,:p,:m,:l,NOW()) ON CONFLICT (platform, media_id) DO NOTHING'
            );
            foreach ($results as $r) {
                if ($r['ok'] && $r['id'] !== '') {
                    $stPub->execute([':u' => $uid, ':pid' => $id, ':p' => $r['key'], ':m' => $r['id'], ':l' => $r['permalink']]);
                }
            }
        } catch (Throwable $e) { /* 기록 실패 무시 */ }

        // 상태 갱신.
        $repeat = $post['repeat_rule'] ?? 'none';
        if (in_array($repeat, ['daily', 'weekly'], true)) {
            $next = date('Y-m-d H:i:s', strtotime($repeat === 'daily' ? '+1 day' : '+1 week'));
            $pdo->prepare("UPDATE sns_posts SET status='scheduled', scheduled_at=:n WHERE id=:id")->execute([':n' => $next, ':id' => $id]);
        } else {
            $pdo->prepare('UPDATE sns_posts SET status=:s WHERE id=:id')->execute([':s' => $anyFail ? 'failed' : 'published', ':id' => $id]);
        }

        $processed++;
        $marks = array_map(function ($r) { return $r['key'] . ($r['ok'] ? 'O' : 'X'); }, $results);
        $log[] = '#' . $id . ' [' . implode(' ', $marks) . ']' . ($anyFail ? ' (일부/전체 실패)' : '');
    }

    return ['processed' => $processed, 'log' => $log];
}
