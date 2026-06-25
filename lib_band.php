<?php
/**
 * lib_band.php — 네이버 밴드에 글을 올리는 도구.
 *
 * 밴드 API 특징:
 *  - 성공 여부를 HTTP코드가 아니라 result_code(1=성공)로 알려줌.
 *  - 글쓰기는 텍스트(content) 중심. 사진 직접 첨부는 공식 글쓰기 API가 지원 안 함
 *    → 사진이 있으면 공개 URL을 글 끝에 붙여 링크 미리보기로 보이게 한다.
 *  - 밴드는 글만 올려도 됨(인스타와 달리 사진 필수 아님).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_meta.php'; // meta_http, meta_public_image 재사용

const BAND_API = 'https://openapi.band.us';

/** 밴드 응답에서 성공 여부 판단(result_code 1 = 성공). */
function band_ok(?array $d): bool
{
    return isset($d['result_code']) && (int) $d['result_code'] === 1;
}

/** 밴드 응답에서 오류 메시지 뽑기. */
function band_err(?array $d, string $raw): string
{
    if (isset($d['result_data']['message'])) { return $d['result_data']['message']; }
    if (isset($d['message'])) { return $d['message']; }
    return '밴드 오류(코드 ' . ($d['result_code'] ?? '?') . ') ' . mb_substr($raw, 0, 200);
}

/**
 * 밴드에 글을 올린다.
 * $creds = ['token'=>액세스토큰, 'account_id'=>band_key]
 * 반환: ['ok'=>bool, 'id'=>post_key, 'error'=>사유]
 */
function band_publish(string $content, string $imagePath, ?array $creds = null): array
{
    if (empty($creds['token']) || empty($creds['account_id'])) {
        return ['ok' => false, 'id' => '', 'error' => '밴드가 아직 연동되지 않았어요. (설정 → 채널 연동)'];
    }

    // 사진이 있으면 공개 URL을 글 끝에 덧붙여 미리보기로 보이게.
    // (밴드 글쓰기 API는 사진 다중첨부 미지원 → 여러 장이면 첫 장만 링크로)
    $body = $content;
    $first = trim(explode(',', $imagePath)[0] ?? '');
    if ($first !== '') {
        $pi = meta_public_image($first);
        if ($pi['ok']) { $body .= "\n\n" . $pi['url']; }
    }

    [$ok, $d, $raw] = meta_http('POST', BAND_API . '/v2.2/band/post/create', [
        'access_token' => $creds['token'],
        'band_key'     => $creds['account_id'],
        'content'      => $body,
        'do_push'      => 'false',
    ]);
    if (!band_ok($d)) {
        return ['ok' => false, 'id' => '', 'error' => '발행 실패: ' . band_err($d, $raw)];
    }
    return ['ok' => true, 'id' => $d['result_data']['post_key'] ?? '', 'error' => ''];
}

/**
 * 토큰으로 내가 가입한 밴드 목록을 가져온다.
 * 반환: [['band_key'=>..., 'name'=>...], ...]
 */
function band_list(string $token): array
{
    [$ok, $d] = meta_http('GET', BAND_API . '/v2.1/bands', ['access_token' => $token]);
    $out = [];
    foreach ($d['result_data']['bands'] ?? [] as $b) {
        $out[] = ['band_key' => $b['band_key'] ?? '', 'name' => $b['name'] ?? ''];
    }
    return $out;
}

/** 연동 점검(토큰 살아있는지 + 밴드 이름). */
function band_check(?array $creds = null): array
{
    if (empty($creds['token'])) {
        return ['ok' => false, 'name' => '', 'error' => '연동 정보 없음'];
    }
    [$ok, $d, $raw] = meta_http('GET', BAND_API . '/v2.1/bands', ['access_token' => $creds['token']]);
    if (!band_ok($d)) {
        return ['ok' => false, 'name' => '', 'error' => band_err($d, $raw)];
    }
    // 연동된 band_key의 이름 찾기.
    $name = $creds['name'] ?? '';
    foreach ($d['result_data']['bands'] ?? [] as $b) {
        if (($b['band_key'] ?? '') === ($creds['account_id'] ?? '')) { $name = $b['name'] ?? $name; break; }
    }
    return ['ok' => true, 'name' => $name, 'error' => ''];
}
