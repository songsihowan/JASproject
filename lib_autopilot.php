<?php
/**
 * lib_autopilot.php — "오토파일럿": 갤러리 사진을 골라 다음 발행을 미리 예약(예고)한다.
 *
 * 워커가 주기적으로 autopilot_tick()을 부른다.
 *  - 오토파일럿 켠 사용자마다, 앞으로 예정된 글이 없으면
 *  - 갤러리에서 대기 사진 1장 골라 → 캡션·카드 생성 → 다음 슬롯에 예약글 등록(=예고)
 *  - 발행이 끝난 예고는 갤러리에서 'posted'로 정리.
 * 실제 발행은 기존 워커(process_due_posts)가 그 시간에 처리한다.
 *
 * 프로필(가게명·업종·톤)은 sns_autopilot 행에 저장해 둔 값을 쓴다(설정 저장 시 복사 — CLI에서 세션 불필요).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib_gen.php';

/** days('daily' 또는 '1,3,5' 월=1..일=7) + time('HH:MM:SS') → 다음 미래 슬롯(KST) */
function ap_next_slot(string $days, string $time, ?DateTime $after = null): ?DateTime
{
    $tz = new DateTimeZone('Asia/Seoul');
    $after = $after ?: new DateTime('now', $tz);
    $parts = explode(':', $time);
    $hh = (int) ($parts[0] ?? 18); $mm = (int) ($parts[1] ?? 0);
    $allow = ($days === 'daily' || $days === '')
        ? [1, 2, 3, 4, 5, 6, 7]
        : array_values(array_filter(array_map('intval', explode(',', $days)), function ($d) { return $d >= 1 && $d <= 7; }));
    if (!$allow) { $allow = [1, 2, 3, 4, 5, 6, 7]; }
    $base = new DateTime($after->format('Y-m-d') . ' 00:00:00', $tz);
    for ($i = 0; $i < 21; $i++) {
        $cand = (clone $base)->modify("+$i day");
        $cand->setTime($hh, $mm, 0);
        if (in_array((int) $cand->format('N'), $allow, true) && $cand > $after) { return $cand; }
    }
    return null;
}

/** 워커가 매 주기 호출. 반환 ['log'=>[]] */
function autopilot_tick(PDO $pdo): array
{
    $log = [];
    try { $pdo->exec("SET TIME ZONE 'Asia/Seoul'"); } catch (Throwable $e) { /* 무시 */ }

    // 발행 끝난 예고 → 갤러리 'posted' 정리.
    try {
        $pdo->exec(
            "UPDATE sns_gallery g SET status='posted', posted_at=NOW()
               FROM sns_posts p
              WHERE g.post_id = p.id AND g.status='queued' AND p.status IN ('published','failed')"
        );
    } catch (Throwable $e) { /* 표 없으면 무시 */ }

    try {
        $users = $pdo->query("SELECT * FROM sns_autopilot WHERE enabled = true")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return ['log' => ['sns_autopilot 표를 못 읽음: ' . $e->getMessage()]];
    }

    $LOOKAHEAD = 3;  // 미리 준비해 보여줄 발행 개수(이번 며칠치).
    $tz = new DateTimeZone('Asia/Seoul');

    foreach ($users as $u) {
        $uid = (int) $u['user_id'];

        // 이미 예정된 미래 글들의 시간(중복 슬롯 방지 + 마지막 슬롯 파악).
        $st = $pdo->prepare("SELECT scheduled_at FROM sns_posts WHERE user_id = ? AND status='scheduled' AND scheduled_at > NOW() ORDER BY scheduled_at");
        $st->execute([$uid]);
        $future = $st->fetchAll(PDO::FETCH_COLUMN);
        $have = count($future);
        if ($have >= $LOOKAHEAD) { continue; } // 이미 충분히 준비됨.

        $prof = [
            'store_name' => $u['store_name'] ?? '',
            'biz_type'   => $u['biz_type'] ?? '',
            'tone'       => $u['tone'] ?? '깔끔',
            'intro'      => $u['intro'] ?? '',
        ];
        // 마지막 예정 시각(없으면 지금) 이후로 슬롯을 차례로 채운다.
        $last = $future ? new DateTime((string) end($future), $tz) : new DateTime('now', $tz);

        $imgMode = (string) ($u['image_mode'] ?? 'auto'); // gallery / auto / ai
        for ($k = $have; $k < $LOOKAHEAD; $k++) {
            $photo = null; $photoFull = ''; $allowAI = false;
            if ($imgMode === 'ai') {
                $allowAI = true;                              // 항상 AI 생성(사진 안 씀)
            } else {
                $g = $pdo->prepare("SELECT * FROM sns_gallery WHERE user_id = ? AND status='waiting' ORDER BY created_at ASC, id ASC LIMIT 1");
                $g->execute([$uid]);
                $photo = $g->fetch(PDO::FETCH_ASSOC);
                if ($photo) { $photoFull = __DIR__ . '/' . ltrim((string) $photo['image_path'], '/'); }
                elseif ($imgMode === 'auto') { $allowAI = true; } // 사진 없으면 AI로 채움
                else { break; }                              // gallery 모드인데 사진 없음 → 멈춤
            }

            $slot = ap_next_slot((string) ($u['days'] ?? 'daily'), (string) ($u['post_time'] ?? '18:00'), $last);
            if (!$slot) { break; }

            $r = ap_generate_post($photoFull, $prof, (string) ($u['style'] ?? 'clean'), __DIR__ . '/uploads', (string) ($u['focus'] ?? 'mix'), $allowAI);
            if (!$r['ok']) { $log[] = "uid $uid 생성 실패: " . ($r['error'] ?? ''); break; }

            // 3단계 검수 실패 → 1회 재생성, 그래도 안 되면 이 건은 건너뜀.
            if (empty($r['verified'])) {
                $r2 = ap_generate_post($photoFull, $prof, (string) ($u['style'] ?? 'clean'), __DIR__ . '/uploads', (string) ($u['focus'] ?? 'mix'), $allowAI);
                if (!empty($r2['ok']) && !empty($r2['verified'])) {
                    $r = $r2;
                } else {
                    $log[] = "uid $uid 검수 실패(" . ($r['reason'] ?? '') . ") → 건너뜀";
                    if ($photo) { $pdo->prepare("UPDATE sns_gallery SET status='skipped' WHERE id=?")->execute([$photo['id']]); }
                    continue;
                }
            }

            $img = ($r['card_rel'] !== '') ? $r['card_rel'] : ($photoFull !== '' && $photo ? (string) $photo['image_path'] : '');
            if ($img === '') { $log[] = "uid $uid 이미지 없음"; break; }

            try {
                $ins = $pdo->prepare(
                    "INSERT INTO sns_posts (user_id, content, image_path, scheduled_at, targets, status, repeat_rule)
                     VALUES (?,?,?,?,?, 'scheduled', 'none') RETURNING id"
                );
                $ins->execute([$uid, $r['caption'], $img, $slot->format('Y-m-d H:i:s'), (string) ($u['targets'] ?? 'instagram,facebook')]);
                $pid = (int) $ins->fetchColumn();
                if ($photo) { $pdo->prepare("UPDATE sns_gallery SET status='queued', post_id=? WHERE id=?")->execute([$pid, $photo['id']]); }
                $log[] = "uid $uid → 예고 #$pid (" . $slot->format('m-d H:i') . ($photo ? '' : ', AI') . ")";
                $last = $slot;
            } catch (Throwable $e) {
                $log[] = "uid $uid 예약 실패: " . $e->getMessage();
                break;
            }
        }
    }

    return ['log' => $log];
}
