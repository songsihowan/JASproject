<?php
/**
 * fb_callback.php — 페이스북 승인 후 돌아오는 곳.
 * 하는 일: code → 사용자 토큰 → 장기 사용자 토큰 → 내 페이지 목록 조회.
 *         페이지가 1개면 바로 저장, 여러 개면 고르는 화면을 보여준다.
 */
require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_meta.php';
require_once __DIR__ . '/lib_channels.php';
require_login();

function fb_fail(string $msg): void
{
    header('Location: connect.php?err=' . urlencode($msg));
    exit;
}

/**
 * 페이지를 최대한 끌어모은다.
 *  a) /me/accounts (직접 관리 페이지)
 *  b) /me/businesses → owned_pages / client_pages (비즈니스 소유 페이지)
 */
function collect_fb_pages(string $g, string $tok): array
{
    $out = [];

    [$ok, $d] = meta_http('GET', $g . '/me/accounts', ['fields' => 'id,name,access_token', 'limit' => 100, 'access_token' => $tok]);
    foreach ($d['data'] ?? [] as $pg) {
        if (!empty($pg['access_token'])) {
            $out[$pg['id']] = ['id' => $pg['id'], 'name' => $pg['name'] ?? '', 'access_token' => $pg['access_token']];
        }
    }

    [$okb, $db] = meta_http('GET', $g . '/me/businesses', ['fields' => 'id,name', 'limit' => 100, 'access_token' => $tok]);
    foreach ($db['data'] ?? [] as $biz) {
        foreach (['owned_pages', 'client_pages'] as $edge) {
            [$okp, $dp] = meta_http('GET', $g . '/' . $biz['id'] . '/' . $edge, ['fields' => 'id,name', 'limit' => 100, 'access_token' => $tok]);
            foreach ($dp['data'] ?? [] as $pg) {
                if (isset($out[$pg['id']])) { continue; }
                // 페이지 토큰을 따로 조회(이 엣지는 토큰을 안 줌).
                [$okt, $dt] = meta_http('GET', $g . '/' . $pg['id'], ['fields' => 'access_token,name', 'access_token' => $tok]);
                if (!empty($dt['access_token'])) {
                    $out[$pg['id']] = ['id' => $pg['id'], 'name' => $dt['name'] ?? ($pg['name'] ?? ''), 'access_token' => $dt['access_token']];
                }
            }
        }
    }
    return array_values($out);
}

/** 페이지를 못 찾았을 때 무엇이 왔는지 보여주는 진단 화면. */
function show_fb_diagnostic(string $g, string $tok): void
{
    [$okP, $dP] = meta_http('GET', $g . '/me/permissions', ['access_token' => $tok]);
    [$okA, $dA, $rawA] = meta_http('GET', $g . '/me/accounts', ['fields' => 'id,name', 'access_token' => $tok]);
    [$okB, $dB, $rawB] = meta_http('GET', $g . '/me/businesses', ['fields' => 'id,name', 'access_token' => $tok]);
    $granted = [];
    foreach ($dP['data'] ?? [] as $perm) { $granted[] = $perm['permission'] . '=' . $perm['status']; }
    header('Content-Type: text/html; charset=utf-8');
    echo '<meta charset="utf-8"><div style="font-family:sans-serif;max-width:680px;margin:30px auto;padding:0 16px;line-height:1.6">';
    echo '<h2>📘 페이지를 찾지 못했어요 — 진단</h2>';
    echo '<p>아래 내용을 캡처해서 보내주시면 정확히 잡아드릴게요.</p>';
    echo '<h3>받은 권한</h3><pre style="background:#f4f4f4;padding:12px;border-radius:8px;white-space:pre-wrap">' . htmlspecialchars(implode("\n", $granted) ?: '(없음)') . '</pre>';
    echo '<h3>/me/accounts 응답</h3><pre style="background:#f4f4f4;padding:12px;border-radius:8px;white-space:pre-wrap">' . htmlspecialchars(mb_substr($rawA, 0, 800)) . '</pre>';
    echo '<h3>/me/businesses 응답</h3><pre style="background:#f4f4f4;padding:12px;border-radius:8px;white-space:pre-wrap">' . htmlspecialchars(mb_substr($rawB, 0, 800)) . '</pre>';
    echo '<p><a href="connect.php">← 연동 화면으로</a></p></div>';
    exit;
}

if (isset($_GET['error'])) {
    fb_fail('페이스북 연동을 취소했어요. (' . ($_GET['error_description'] ?? $_GET['error']) . ')');
}
if (empty($_GET['state']) || ($_GET['state'] !== ($_SESSION['fb_oauth_state'] ?? ''))) {
    fb_fail('보안 확인(state)에 실패했어요. 다시 시도해주세요.');
}
unset($_SESSION['fb_oauth_state']);

$code = $_GET['code'] ?? '';
if ($code === '') { fb_fail('인증 코드를 받지 못했어요.'); }

$redirect = preg_replace('#^http://#i', 'https://', rtrim(BASE_URL, '/')) . '/fb_callback.php';
$g = 'https://graph.facebook.com/' . META_GRAPH_VER;

// 1) code → 사용자 토큰.
[$ok, $d, $raw] = meta_http('GET', $g . '/oauth/access_token', [
    'client_id'     => META_APP_ID,
    'redirect_uri'  => $redirect,
    'client_secret' => META_APP_SECRET,
    'code'          => $code,
]);
$userTok = $d['access_token'] ?? '';
if ($userTok === '') { fb_fail('토큰 교환 실패: ' . meta_err($d, $raw)); }

// 2) 장기 사용자 토큰(여기서 뽑은 페이지 토큰은 만료 없음).
[$ok2, $d2] = meta_http('GET', $g . '/oauth/access_token', [
    'grant_type'        => 'fb_exchange_token',
    'client_id'         => META_APP_ID,
    'client_secret'     => META_APP_SECRET,
    'fb_exchange_token' => $userTok,
]);
$longUserTok = $d2['access_token'] ?? $userTok;

// 3) 페이지 목록 모으기(직접 관리 + 비즈니스 소유까지).
$pages = collect_fb_pages($g, $longUserTok);
if (!$pages) {
    // 못 찾으면 진단 화면을 보여준다(무엇이 왔는지 눈으로 확인).
    show_fb_diagnostic($g, $longUserTok);
}

// 4) 페이지가 1개면 바로 저장. (+ 페이지에 연결된 인스타 비즈니스 계정도 트렌드 수집용으로 저장)
if (count($pages) === 1) {
    $pg = $pages[0];
    save_channel((int) $_SESSION['user_id'], 'facebook', (string) $pg['id'], $pg['name'] ?? '', $pg['access_token'], null);
    fb_save_ig_biz((int) $_SESSION['user_id'], (string) $pg['id'], $longUserTok);
    header('Location: connect.php?ok=facebook');
    exit;
}

// 5) 여러 개면 고르게 한다. (토큰은 세션에 잠깐 보관 → 폼엔 인덱스만)
$_SESSION['fb_pages'] = $pages;
$_SESSION['fb_user_token'] = $longUserTok;
?>
<!DOCTYPE html>
<html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>페이지 선택</title>
<style>
  body{font-family:'Apple SD Gothic Neo',sans-serif;max-width:520px;margin:40px auto;padding:0 16px;color:#1a1a1a;}
  h1{font-size:19px;} .pg{display:flex;align-items:center;gap:10px;border:1px solid #ddd;border-radius:10px;padding:14px;margin-bottom:10px;}
  button{padding:8px 14px;border:0;border-radius:8px;background:#1877f2;color:#fff;font-weight:700;cursor:pointer;}
</style></head><body>
<h1>📘 어느 페이지에 발행할까요?</h1>
<p style="color:#666;font-size:14px;">연동할 페이스북 페이지를 하나 선택하세요.</p>
<?php foreach ($pages as $i => $pg): ?>
  <form method="post" action="fb_save_page.php" class="pg">
    <div style="flex:1;font-weight:600;"><?= htmlspecialchars($pg['name'] ?? '(이름 없음)') ?></div>
    <input type="hidden" name="idx" value="<?= (int) $i ?>">
    <button type="submit">이 페이지 연동</button>
  </form>
<?php endforeach; ?>
</body></html>
