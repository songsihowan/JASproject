<?php
/**
 * health.php — 서버/PHP/DB 연결 한방 점검 (확인 후 삭제 권장)
 * 사용법: 앱 파일들과 같은 폴더(public_html)에 올린 뒤
 *        브라우저에서  사이트주소/health.php  접속.
 *  - 이 페이지가 "보고서"로 보이면 → PHP 실행 OK
 *  - 코드 글자가 그대로 보이거나 파일이 다운로드되면 → PHP 미실행(설정 필요)
 */
header('Content-Type: text/html; charset=utf-8');
echo "<meta charset='utf-8'><body style='font-family:sans-serif;line-height:1.7;padding:24px;max-width:640px'>";
echo "<h2>✅ PHP 실행됨 — 서버 점검</h2>";
echo "<p><b>PHP 버전:</b> " . phpversion() . "</p>";

// 필요한 확장 모듈 확인
$need = ['pdo_pgsql' => 'PostgreSQL 연결', 'curl' => 'API 호출', 'mbstring' => '한글 처리', 'gd' => '이미지 처리'];
echo "<p><b>확장 모듈:</b></p><ul>";
foreach ($need as $e => $desc) {
    $ok = extension_loaded($e);
    echo "<li>{$e} (" . htmlspecialchars($desc) . "): " . ($ok ? "✅ 있음" : "❌ <b>없음 → 설치 필요</b>") . "</li>";
}
echo "</ul>";

// DB 연결 + 테이블/행 수 확인
echo "<p><b>데이터베이스:</b></p>";
if (is_file(__DIR__ . '/db.php')) {
    try {
        require_once __DIR__ . '/db.php';
        $pdo = db();
        echo "<p>연결: ✅ <b>성공</b></p>";
        $tabs = $pdo->query(
            "SELECT table_name FROM information_schema.tables
             WHERE table_schema='public' AND table_name LIKE 'sns_%' ORDER BY table_name"
        )->fetchAll(PDO::FETCH_COLUMN);
        echo "<p>sns_ 테이블 <b>" . count($tabs) . "개</b>: " . htmlspecialchars(implode(', ', $tabs) ?: '없음 → setup_db_pg.sql 실행 필요') . "</p>";
        if ($tabs) {
            echo "<ul>";
            foreach (['sns_users', 'sns_profiles', 'sns_channels', 'sns_posts', 'sns_trend_posts'] as $t) {
                if (in_array($t, $tabs, true)) {
                    $n = $pdo->query("SELECT count(*) FROM {$t}")->fetchColumn();
                    echo "<li>{$t}: <b>{$n}</b>행</li>";
                }
            }
            echo "</ul>";
        }
    } catch (Throwable $e) {
        echo "<p>연결: ❌ <b>실패</b> — " . htmlspecialchars($e->getMessage()) . "</p>";
        echo "<p style='color:#a33'>→ config.php의 DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS 확인, 또는 DB·테이블 미생성.</p>";
    }
} else {
    echo "<p>db.php를 찾지 못함 — 앱 파일들과 같은 폴더에 두세요.</p>";
}

echo "<hr><p style='color:#888'>⚠️ 점검이 끝나면 보안을 위해 이 파일(health.php)을 <b>삭제</b>하세요.</p></body>";
