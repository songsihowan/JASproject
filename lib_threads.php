<?php
/**
 * lib_threads.php — 스레드(Threads)에 글/사진/영상을 발행.
 *
 * 인스타와 같은 메타 방식: "컨테이너 생성 → 발행" 2단계.
 *   1) POST graph.threads.net/v1.0/{user_id}/threads        (media_type + text + image_url/video_url)
 *   2) POST graph.threads.net/v1.0/{user_id}/threads_publish (creation_id)
 *
 * 사진은 인스타처럼 URL로 넘기므로, 메타가 우리 서버에서 못 가져오는 경우를 대비해
 * 방금 만든 fbcdn 우회(meta_image_via_fbcdn)를 그대로 재활용한다.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_meta.php'; // meta_http, meta_err, meta_public_image, meta_image_via_fbcdn 재사용

const THREADS_API = 'https://graph.threads.net/v1.0';

/**
 * 스레드에 발행한다.
 * $creds  = ['token'=>액세스토큰, 'account_id'=>스레드 사용자 ID]  (get_channel(uid,'threads'))
 * $fbCreds= 페북 페이지 인증정보(사진을 메타 CDN 경유로 올릴 때 사용, 없으면 서버 URL 폴백)
 * 반환: ['ok'=>bool, 'id'=>발행ID, 'error'=>사유, 'permalink'=>바로가기]
 */
function threads_publish(string $content, string $imagePath, ?array $creds = null, ?array $fbCreds = null): array
{
    if (empty($creds['token']) || empty($creds['account_id'])) {
        return ['ok' => false, 'id' => '', 'error' => '스레드가 아직 연동되지 않았어요. (설정 → 채널 연동)'];
    }
    $uid  = $creds['account_id']; // 스레드 사용자 ID
    $tok  = $creds['token'];
    $base = THREADS_API . '/' . $uid;

    // 첫 미디어 기준으로 종류 결정(스레드는 글만/사진1/영상1 기본 지원).
    $items   = array_values(array_filter(array_map('trim', explode(',', $imagePath))));
    $first   = $items[0] ?? '';
    $isVideo = $first !== '' && preg_match('/\.(mp4|mov|webm|m4v)$/i', $first);

    // ── 1) 컨테이너 생성 ──
    $params = ['text' => $content, 'access_token' => $tok];
    if ($first === '') {
        // 글만 발행(스레드는 텍스트 단독 OK).
        $params['media_type'] = 'TEXT';
    } elseif ($isVideo) {
        $pi = meta_public_image($first); // 영상도 공개 URL 필요
        if (!$pi['ok']) { return ['ok' => false, 'id' => '', 'error' => $pi['error']]; }
        $params['media_type'] = 'VIDEO';
        $params['video_url']  = $pi['url'];
    } else {
        // 사진 — fbcdn 우회 우선(인스타와 같은 "못 가져옴" 문제 대비), 실패 시 서버 URL.
        $imgUrl = '';
        if ($fbCreds) { $fb = meta_image_via_fbcdn($first, $fbCreds); if ($fb['ok']) { $imgUrl = $fb['url']; } }
        if ($imgUrl === '') {
            $pi = meta_public_image($first);
            if (!$pi['ok']) { return ['ok' => false, 'id' => '', 'error' => $pi['error']]; }
            $imgUrl = $pi['url'];
        }
        $params['media_type'] = 'IMAGE';
        $params['image_url']  = $imgUrl;
    }

    [$ok1, $d1, $raw1] = meta_http('POST', $base . '/threads', $params);
    if (!$ok1 || empty($d1['id'])) {
        return ['ok' => false, 'id' => '', 'error' => '컨테이너 생성 실패: ' . meta_err($d1, $raw1)];
    }
    $creationId = $d1['id'];

    // ── 2) 미디어가 있으면 "처리 완료"까지 잠깐 대기 ──
    // 왜: 준비 전에 발행하면 실패한다(인스타와 동일). 글만이면 바로 발행.
    if ($first !== '') {
        $maxTries = $isVideo ? 20 : 10;   // 영상 ~100초 / 사진 ~30초
        $wait     = $isVideo ? 5 : 3;
        $ready    = false;
        for ($i = 0; $i < $maxTries; $i++) {
            [$okS, $dS] = meta_http('GET', THREADS_API . '/' . $creationId, [
                'fields' => 'status', 'access_token' => $tok,
            ]);
            $sc = $dS['status'] ?? '';
            if ($sc === 'FINISHED') { $ready = true; break; }
            if ($sc === 'ERROR' || $sc === 'EXPIRED') {
                return ['ok' => false, 'id' => '', 'error' => '미디어 처리 중 오류(스레드). 다른 파일로 시도해주세요.'];
            }
            sleep($wait);
        }
        if (!$ready) {
            return ['ok' => false, 'id' => '', 'error' => '미디어 처리가 시간 안에 안 끝났어요. 잠시 후 다시 시도해주세요.'];
        }
    }

    // ── 3) 발행 ──
    [$ok2, $d2, $raw2] = meta_http('POST', $base . '/threads_publish', [
        'creation_id'  => $creationId,
        'access_token' => $tok,
    ]);
    if (!$ok2 || empty($d2['id'])) {
        return ['ok' => false, 'id' => '', 'error' => '발행 실패: ' . meta_err($d2, $raw2)];
    }

    // ── 4) 게시물 바로가기(permalink) ──
    $permalink = '';
    [$okL, $dL] = meta_http('GET', THREADS_API . '/' . $d2['id'], [
        'fields' => 'permalink', 'access_token' => $tok,
    ]);
    if ($okL && !empty($dL['permalink'])) { $permalink = $dL['permalink']; }

    return ['ok' => true, 'id' => $d2['id'], 'error' => '', 'permalink' => $permalink];
}
