<?php
/**
 * lib_channels.php — 사용자별 SNS 연동 토큰을 읽고/쓰는 도구.
 *
 * 핵심: 발행 코드는 "이 사용자의 인스타 토큰 줘"만 물어보면 되고,
 *       그게 DB에 있으면 DB값을, 없으면 config 기본값(소유자용)을 돌려준다.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config.php';

/**
 * 사용자의 채널 인증정보를 가져온다.
 * 반환(연결됨): ['token'=>..., 'account_id'=>..., 'name'=>..., 'ig_id'=>..., 'page_id'=>..., 'source'=>'db'|'config']
 * 반환(없음):   null
 */
function get_channel(int $userId, string $platform): ?array
{
    // 1) DB에 저장된 연동(연동하기 버튼으로 연결한 것) 우선.
    $st = db()->prepare('SELECT * FROM sns_channels WHERE user_id = ? AND platform = ? LIMIT 1');
    $st->execute([$userId, $platform]);
    $row = $st->fetch();
    if ($row) {
        return [
            'token'      => $row['access_token'],
            'account_id' => $row['account_id'],
            'name'       => $row['account_name'] ?? '',
            'ig_id'      => $row['account_id'],
            'page_id'    => $row['account_id'],
            'source'     => 'db',
        ];
    }

    // 2) DB에 없으면 config.php 기본값(소유자 본인 계정)으로 폴백.
    if ($platform === 'instagram' && defined('META_IG_TOKEN') && META_IG_TOKEN !== '') {
        return [
            'token' => META_IG_TOKEN, 'account_id' => META_IG_USER_ID, 'name' => '기본 계정',
            'ig_id' => META_IG_USER_ID, 'page_id' => META_IG_USER_ID, 'source' => 'config',
        ];
    }
    if ($platform === 'facebook' && defined('FB_PAGE_TOKEN') && FB_PAGE_TOKEN !== '') {
        return [
            'token' => FB_PAGE_TOKEN, 'account_id' => FB_PAGE_ID, 'name' => '기본 페이지',
            'ig_id' => FB_PAGE_ID, 'page_id' => FB_PAGE_ID, 'source' => 'config',
        ];
    }
    return null;
}

/** 연결되어 있는지 간단 확인. */
function channel_connected(int $userId, string $platform): bool
{
    return get_channel($userId, $platform) !== null;
}

/**
 * 연동 저장(있으면 덮어쓰기). OAuth 콜백에서 호출.
 */
function save_channel(int $userId, string $platform, string $accountId, string $name, string $token, ?string $expiresAt): void
{
    $st = db()->prepare(
        'INSERT INTO sns_channels (user_id, platform, account_id, account_name, access_token, expires_at)
         VALUES (:uid, :pf, :aid, :nm, :tok, :exp)
         ON CONFLICT (user_id, platform) DO UPDATE SET
            account_id = EXCLUDED.account_id, account_name = EXCLUDED.account_name,
            access_token = EXCLUDED.access_token, expires_at = EXCLUDED.expires_at,
            connected_at = NOW()'
    );
    $st->execute([
        ':uid' => $userId, ':pf' => $platform, ':aid' => $accountId, ':nm' => $name, ':tok' => $token, ':exp' => $expiresAt,
    ]);
}

/** 연동 해제. */
function delete_channel(int $userId, string $platform): void
{
    $st = db()->prepare('DELETE FROM sns_channels WHERE user_id = ? AND platform = ?');
    $st->execute([$userId, $platform]);
}
