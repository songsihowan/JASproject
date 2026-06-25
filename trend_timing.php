<?php
/**
 * trend_timing.php — 해시태그 수집의 각 단계가 몇 초 걸리는지 측정.
 *  어느 호출에서 타임아웃이 나는지 범인을 잡는 진단 페이지.
 *  사용: trend_timing.php?tag=카페   (로그인 필요)
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/lib_meta.php';
require_once __DIR__ . '/lib_channels.php';
require_login();

// 출력 즉시 흘려보내기(브라우저가 한 줄씩 받게) — 게이트웨이 전에 단서 확보.
@ini_set('output_buffering', '0');
@ini_set('zlib.output_compression', '0');
while (ob_get_level() > 0) { ob_end_flush(); }
header('Content-Type: text/html; charset=utf-8');

echo "<meta charset='utf-8'><div style='font-family:sans-serif;max-width:680px;margin:24px auto;padding:0 16px;line-height:1.7'>";
echo "<h2>⏱ 해시태그 수집 단계별 시간</h2>";
flush();

$uid  = (int) $_SESSION['user_id'];
$tag  = trim($_GET['tag'] ?? '카페');
$cred = get_channel($uid, 'ig_biz');

function step(string $label, callable $fn): void
{
    echo "<div>· {$label} … ";
    flush();
    $t = microtime(true);
    $info = $fn();
    $sec = round(microtime(true) - $t, 1);
    $color = $sec > 10 ? '#c0392b' : ($sec > 5 ? '#b8860b' : '#1d7a4d');
    echo "<b style='color:{$color}'>{$sec}초</b> <span style='color:#888'>{$info}</span></div>";
    flush();
}

if (!$cred) {
    echo "<p style='color:#c0392b'>ig_biz 연동 없음 — trend_debug.php 먼저 확인하세요.</p></div>";
    exit;
}

$g = 'https://graph.facebook.com/' . META_GRAPH_VER;
$hid = '';

step("① 해시태그 ID 검색 (ig_hashtag_search)", function () use ($g, $cred, $tag, &$hid) {
    [$ok, $d, $raw] = meta_http('GET', $g . '/ig_hashtag_search', ['user_id' => $cred['account_id'], 'q' => $tag, 'access_token' => $cred['token']]);
    $hid = $d['data'][0]['id'] ?? '';
    return $hid !== '' ? "ID 받음" : ("실패: " . meta_err($d, $raw));
});

if ($hid !== '') {
    foreach (['recent_media', 'top_media'] as $edge) {
        step("② $edge 게시물 20개", function () use ($g, $cred, $hid, $edge) {
            [$ok, $d, $raw] = meta_http('GET', $g . '/' . $hid . '/' . $edge, [
                'user_id' => $cred['account_id'], 'fields' => 'id,caption,like_count,comments_count,permalink,timestamp', 'limit' => 20, 'access_token' => $cred['token'],
            ]);
            $n = count($d['data'] ?? []);
            return $n > 0 ? "$n건 받음" : ("0건/실패: " . meta_err($d, $raw));
        });
    }
    // 댓글 조회(분석 단계의 무거운 부분) 1건 테스트.
    step("③ 게시물 1개 댓글 조회", function () use ($g, $cred, $hid) {
        [$ok, $d] = meta_http('GET', $g . '/' . $hid . '/top_media', ['user_id' => $cred['account_id'], 'fields' => 'id', 'limit' => 1, 'access_token' => $cred['token']]);
        $mid = $d['data'][0]['id'] ?? '';
        if ($mid === '') { return '대상 글 없음'; }
        [$ok2, $d2, $raw2] = meta_http('GET', $g . '/' . $mid . '/comments', ['fields' => 'text', 'limit' => 10, 'access_token' => $cred['token']]);
        return '댓글 ' . count($d2['data'] ?? []) . '개';
    });
}

echo "<p style='margin-top:16px;color:#555'>가장 빨간(느린) 줄이 범인이에요. 이 화면을 캡처해주세요.</p></div>";
