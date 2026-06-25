<?php
/**
 * dbsetup.php — 갤러리·오토파일럿용 DB 표를 만든다(한 번만 열면 됨).
 * 브라우저로 …/dbsetup.php 를 열면 아래 표 2개가 생성된다. 끝나면 이 파일은 지워도 됨.
 */
require_once __DIR__ . '/profile.php';
require_login();
require_once __DIR__ . '/db.php';

header('Content-Type: text/plain; charset=utf-8');

$statements = [
    "갤러리 표 생성" => "
        CREATE TABLE IF NOT EXISTS sns_gallery (
          id SERIAL PRIMARY KEY,
          user_id INTEGER NOT NULL,
          image_path TEXT NOT NULL,
          status VARCHAR(16) NOT NULL DEFAULT 'waiting',
          post_id INTEGER,
          created_at TIMESTAMP DEFAULT NOW(),
          posted_at TIMESTAMP
        )",
    "갤러리 인덱스" => "CREATE INDEX IF NOT EXISTS idx_gallery_user ON sns_gallery(user_id, status)",
    "오토파일럿 표 생성" => "
        CREATE TABLE IF NOT EXISTS sns_autopilot (
          user_id INTEGER PRIMARY KEY,
          enabled BOOLEAN DEFAULT false,
          days VARCHAR(32) DEFAULT 'daily',
          post_time TIME DEFAULT '18:00',
          targets TEXT DEFAULT 'instagram,facebook',
          style VARCHAR(16) DEFAULT 'clean',
          focus VARCHAR(16) DEFAULT 'mix',
          image_mode VARCHAR(16) DEFAULT 'auto',
          store_name TEXT DEFAULT '',
          biz_type TEXT DEFAULT '',
          tone TEXT DEFAULT '',
          intro TEXT DEFAULT '',
          updated_at TIMESTAMP DEFAULT NOW()
        )",
    "기본방향(focus) 컬럼 보강" => "ALTER TABLE sns_autopilot ADD COLUMN IF NOT EXISTS focus VARCHAR(16) DEFAULT 'mix'",
    "이미지방식(image_mode) 컬럼 보강" => "ALTER TABLE sns_autopilot ADD COLUMN IF NOT EXISTS image_mode VARCHAR(16) DEFAULT 'auto'",
];

echo "=== 갤러리·오토파일럿 DB 표 만들기 ===\n\n";
$ok = true;
foreach ($statements as $label => $sql) {
    try {
        db()->exec($sql);
        echo "✅ {$label} — 완료\n";
    } catch (Throwable $e) {
        $ok = false;
        echo "❌ {$label} — 실패: " . $e->getMessage() . "\n";
    }
}

echo "\n";
echo $ok
    ? "🎉 표가 다 준비됐어요! 이제 왼쪽 메뉴 '갤러리·자동'으로 가서 써보세요.\n(이 dbsetup.php 파일은 지워도 됩니다.)\n"
    : "위에 ❌ 가 있으면 그 메시지를 알려주세요.\n";
