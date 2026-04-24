<?php
// admin/migrate_video_system.php — One-time migration: add video system
// เรียกใช้ครั้งเดียวแล้วลบทิ้ง
require_once __DIR__ . '/../config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit; }

$db  = db();
$log = [];

$steps = [

    // 1. เพิ่ม content_type ใน series
    "ALTER TABLE series ADD COLUMN IF NOT EXISTS content_type ENUM('novel','video') NOT NULL DEFAULT 'novel' AFTER id",

    // 2. เพิ่ม cover_image ใน series (ถ้ายังไม่มี)
    "ALTER TABLE series ADD COLUMN IF NOT EXISTS cover_image VARCHAR(255) NULL AFTER hosting_type",

    // 3. สร้างตาราง video_clips
    "CREATE TABLE IF NOT EXISTS video_clips (
        id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        series_id     INT UNSIGNED NOT NULL,
        title         VARCHAR(255) NOT NULL,
        description   TEXT NULL,
        youtube_video_id VARCHAR(64) NOT NULL,
        clip_date     DATE NOT NULL DEFAULT (CURDATE()),
        sort_order    INT NOT NULL DEFAULT 0,
        is_published  TINYINT(1) NOT NULL DEFAULT 1,
        created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_series_date (series_id, clip_date DESC),
        FOREIGN KEY (series_id) REFERENCES series(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

];

foreach ($steps as $i => $sql) {
    try {
        $db->exec($sql);
        $log[] = ['ok', "Step ".($i+1).": สำเร็จ"];
    } catch (PDOException $e) {
        $log[] = ['err', "Step ".($i+1)." ERROR: ".$e->getMessage()];
    }
}
?>
<!DOCTYPE html>
<html lang="th"><head><meta charset="UTF-8"><title>Migration</title>
<style>body{font-family:sans-serif;padding:2rem;background:#f5f5f5}.ok{color:green}.err{color:red}pre{background:#fff;padding:1rem;border-radius:8px;border:1px solid #ddd;}</style>
</head><body>
<h2>🔧 Video System Migration</h2>
<pre>
<?php foreach ($log as [$type,$msg]): ?>
<span class="<?= $type ?>">▸ <?= htmlspecialchars($msg) ?></span>
<?php endforeach; ?>
</pre>
<p><strong>✅ เสร็จแล้ว — ลบไฟล์ migrate_video_system.php ทิ้งได้เลยครับ</strong></p>
<a href="<?= SITE_URL ?>/admin/ad_index.php" style="background:#c9973a;color:#fff;padding:.75rem 1.5rem;border-radius:8px;text-decoration:none;">← กลับ Dashboard</a>
</body></html>
