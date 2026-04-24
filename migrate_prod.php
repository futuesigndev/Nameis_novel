<?php
// migrate_prod.php — Safe Production Migration
// รันครั้งเดียว แล้วลบทิ้งทันที!
// วิธีใช้: เปิด https://yourdomain.com/migrate_prod.php
require_once __DIR__ . '/config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit('Access denied'); }

$db  = db();
$log = [];

function run_sql(PDO $db, string $sql, string $label): void {
    global $log;
    try {
        $db->exec($sql);
        $log[] = ['ok', $label];
    } catch (PDOException $e) {
        // Duplicate column = ข้ามได้เลย (Error 1060)
        if ($e->getCode() == '42S21' || str_contains($e->getMessage(), 'Duplicate column')) {
            $log[] = ['skip', $label . ' (มีอยู่แล้ว — ข้าม)'];
        } else {
            $log[] = ['err', $label . ' ❌ ' . $e->getMessage()];
        }
    }
}

function col_exists(PDO $db, string $table, string $col): bool {
    $db_name = $db->query('SELECT DATABASE()')->fetchColumn();
    $r = $db->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_NAME=?");
    $r->execute([$db_name, $table, $col]);
    return (bool)$r->fetchColumn();
}

function table_exists(PDO $db, string $table): bool {
    $db_name = $db->query('SELECT DATABASE()')->fetchColumn();
    $r = $db->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?");
    $r->execute([$db_name, $table]);
    return (bool)$r->fetchColumn();
}

// ══════════════════════════════════════════════════════════
// STEP 1: สร้างตารางใหม่ที่ยังไม่มี
// ══════════════════════════════════════════════════════════

// system_settings
run_sql($db, "
CREATE TABLE IF NOT EXISTS system_settings (
    setting_key   VARCHAR(64) PRIMARY KEY,
    setting_value TEXT,
    description   VARCHAR(255),
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
", "CREATE TABLE system_settings");

run_sql($db, "
INSERT IGNORE INTO system_settings (setting_key, setting_value, description) VALUES
('default_text_price',  '1', 'ราคาเหรียญเริ่มต้นสำหรับอ่าน'),
('default_video_price', '2', 'ราคาเหรียญเริ่มต้นสำหรับดู'),
('default_both_price',  '3', 'ราคาเหรียญสำหรับทั้งอ่านและดู');
", "SEED system_settings");

// youtube_groups
run_sql($db, "
CREATE TABLE IF NOT EXISTS youtube_groups (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(100) NOT NULL,
    max_capacity INT UNSIGNED NOT NULL DEFAULT 50,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
", "CREATE TABLE youtube_groups");

// subscription_plans
run_sql($db, "
CREATE TABLE IF NOT EXISTS subscription_plans (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    tier          ENUM('premium','vip') NOT NULL,
    duration_days INT UNSIGNED NOT NULL,
    price         DECIMAL(10,2) NOT NULL,
    description   TEXT,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
", "CREATE TABLE subscription_plans");

// coin_packages
run_sql($db, "
CREATE TABLE IF NOT EXISTS coin_packages (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    coins      INT UNSIGNED NOT NULL,
    price      DECIMAL(10,2) NOT NULL,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
", "CREATE TABLE coin_packages");

// video_clips
run_sql($db, "
CREATE TABLE IF NOT EXISTS video_clips (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    series_id        INT UNSIGNED NOT NULL,
    title            VARCHAR(255) NOT NULL,
    description      TEXT NULL,
    youtube_video_id VARCHAR(64) NOT NULL,
    clip_date        DATE NOT NULL,
    sort_order       INT NOT NULL DEFAULT 0,
    is_published     TINYINT(1) NOT NULL DEFAULT 1,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_series_date (series_id, clip_date DESC),
    FOREIGN KEY (series_id) REFERENCES series(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
", "CREATE TABLE video_clips");

// ══════════════════════════════════════════════════════════
// STEP 2: เพิ่ม Column ที่ขาดในตารางเดิม
// ══════════════════════════════════════════════════════════

// series.content_type
if (!col_exists($db, 'series', 'content_type')) {
    run_sql($db,
        "ALTER TABLE series ADD COLUMN content_type ENUM('novel','video') NOT NULL DEFAULT 'novel' AFTER id",
        "ADD series.content_type");
} else {
    $log[] = ['skip', 'series.content_type (มีอยู่แล้ว)'];
}

// series.hosting_type
if (!col_exists($db, 'series', 'hosting_type')) {
    run_sql($db,
        "ALTER TABLE series ADD COLUMN hosting_type ENUM('youtube_group','embed_private') NOT NULL DEFAULT 'youtube_group' AFTER status",
        "ADD series.hosting_type");
} else {
    $log[] = ['skip', 'series.hosting_type (มีอยู่แล้ว)'];
}

// series.cover_image (อาจมีอยู่แล้ว)
if (!col_exists($db, 'series', 'cover_image')) {
    run_sql($db,
        "ALTER TABLE series ADD COLUMN cover_image VARCHAR(255) NULL AFTER description",
        "ADD series.cover_image");
} else {
    $log[] = ['skip', 'series.cover_image (มีอยู่แล้ว)'];
}

// members.yt_group_id
if (!col_exists($db, 'members', 'yt_group_id')) {
    run_sql($db,
        "ALTER TABLE members ADD COLUMN yt_group_id INT UNSIGNED NULL AFTER is_admin",
        "ADD members.yt_group_id");
} else {
    $log[] = ['skip', 'members.yt_group_id (มีอยู่แล้ว)'];
}

// members.yt_sync_status
if (!col_exists($db, 'members', 'yt_sync_status')) {
    run_sql($db,
        "ALTER TABLE members ADD COLUMN yt_sync_status ENUM('pending','synced','expired') NULL AFTER yt_group_id",
        "ADD members.yt_sync_status");
} else {
    $log[] = ['skip', 'members.yt_sync_status (มีอยู่แล้ว)'];
}

// episodes.episode_number เปลี่ยนจาก SMALLINT UNSIGNED เป็น INT (รองรับค่าติดลบ)
// ทำเฉพาะถ้า type ยังเป็น SMALLINT อยู่
$ep_type = $db->query("
    SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='episodes' AND COLUMN_NAME='episode_number'
")->fetchColumn();
if ($ep_type && strtoupper($ep_type) === 'SMALLINT') {
    run_sql($db,
        "ALTER TABLE episodes MODIFY COLUMN episode_number INT NOT NULL DEFAULT 0",
        "MODIFY episodes.episode_number → INT (รองรับบทนำติดลบ)");
} else {
    $log[] = ['skip', 'episodes.episode_number (เป็น INT อยู่แล้ว)'];
}

// payments.plan_id
if (!col_exists($db, 'payments', 'plan_id')) {
    run_sql($db,
        "ALTER TABLE payments ADD COLUMN plan_id INT UNSIGNED NULL AFTER payment_type",
        "ADD payments.plan_id");
} else {
    $log[] = ['skip', 'payments.plan_id (มีอยู่แล้ว)'];
}

// payments.package_id
if (!col_exists($db, 'payments', 'package_id')) {
    run_sql($db,
        "ALTER TABLE payments ADD COLUMN package_id INT UNSIGNED NULL AFTER plan_id",
        "ADD payments.package_id");
} else {
    $log[] = ['skip', 'payments.package_id (มีอยู่แล้ว)'];
}

// ══════════════════════════════════════════════════════════
// STEP 3: เพิ่ม Index ที่จำเป็น
// ══════════════════════════════════════════════════════════
run_sql($db, "
    ALTER TABLE members ADD INDEX idx_yt_sync (yt_group_id, yt_sync_status);
", "ADD INDEX members.idx_yt_sync");

// ══════════════════════════════════════════════════════════
// OUTPUT
// ══════════════════════════════════════════════════════════
$ok_count   = count(array_filter($log, fn($l)=>$l[0]==='ok'));
$skip_count = count(array_filter($log, fn($l)=>$l[0]==='skip'));
$err_count  = count(array_filter($log, fn($l)=>$l[0]==='err'));
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>Migration — NameIsNovel</title>
  <style>
    body { font-family: monospace; background: #0d1117; color: #e6edf3; padding: 2rem; }
    h1 { color: #58a6ff; margin-bottom: 1.5rem; }
    .step { padding: .4rem .8rem; margin-bottom: .35rem; border-radius: 4px; font-size: .9rem; }
    .ok   { background: rgba(63,185,80,.12);  color: #3fb950; border-left: 3px solid #3fb950; }
    .skip { background: rgba(139,148,158,.1); color: #8b949e; border-left: 3px solid #30363d; }
    .err  { background: rgba(220,53,69,.12);  color: #f85149; border-left: 3px solid #f85149; }
    .summary { margin-top: 2rem; padding: 1rem; border: 1px solid #30363d; border-radius: 8px; }
    .big { font-size: 1.5rem; font-weight: 700; }
    .warn { background: rgba(245,158,11,.15); border:1px solid rgba(245,158,11,.4); color:#f59e0b; padding:1rem; border-radius:8px; margin-top:1.5rem; }
  </style>
</head>
<body>
<h1>🔧 NameIsNovel — Production Migration</h1>
<?php foreach ($log as $l): ?>
  <div class="step <?= $l[0] ?>"><?= $l[0] === 'ok' ? '✅' : ($l[0]==='skip'?'⏭':'❌') ?> <?= htmlspecialchars($l[1]) ?></div>
<?php endforeach; ?>

<div class="summary">
  <div class="big" style="color:<?= $err_count>0?'#f85149':'#3fb950' ?>">
    <?= $err_count > 0 ? "⚠️ มี $err_count Error" : '✅ Migration สำเร็จ' ?>
  </div>
  <div style="margin-top:.5rem; color:#8b949e;">
    ✅ สำเร็จ: <?= $ok_count ?> &nbsp;|&nbsp;
    ⏭ ข้าม: <?= $skip_count ?> &nbsp;|&nbsp;
    ❌ Error: <?= $err_count ?>
  </div>
</div>

<div class="warn">
  ⚠️ <strong>ลบไฟล์นี้ออกจาก Server ทันทีหลังใช้งาน!</strong><br>
  <code>delete migrate_prod.php</code>
</div>

<p style="margin-top:1.5rem; color:#8b949e;">
  <a href="/Nameis_novel/admin/ad_index.php" style="color:#58a6ff;">← กลับ Admin Dashboard</a>
</p>
</body>
</html>
