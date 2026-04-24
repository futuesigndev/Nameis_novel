<?php
require_once __DIR__ . '/config.php';

echo "<h1>🛠️ System Debug</h1>";

// 1. Check DB Connection
try {
    $db = db();
    echo "<p style='color:green;'>✅ Database: Connected!</p>";
    
    // 2. Check Data
    // 3. Check Table Structure
    $col = $db->query("SHOW COLUMNS FROM subscription_plans LIKE 'tier'")->fetch();
    echo "<p>📊 Tier Column Type: <strong>" . $col['Type'] . "</strong></p>";
    if (strpos($col['Type'], 'enum') !== false && strpos($col['Type'], 'master') === false) {
        echo "<p style='color:red;'>❌ ERROR: ตาราง subscription_plans ไม่รองรับค่า 'master' (ต้องรัน SQL เพื่อแก้ไข)</p>";
    }
} catch (Exception $e) {
    echo "<p style='color:red;'>❌ Database Error: " . $e->getMessage() . "</p>";
}

// 3. Check SITE_URL
echo "<p>🌐 SITE_URL: <code>" . SITE_URL . "</code></p>";
echo "<p>📂 Absolute Path: <code>" . __DIR__ . "</code></p>";

// 4. Check CSS Visibility
$css_path = __DIR__ . '/assets/css/main.css';
if (file_exists($css_path)) {
    echo "<p style='color:green;'>✅ CSS File: Found! (" . number_format(filesize($css_path)) . " bytes)</p>";
} else {
    echo "<p style='color:red;'>❌ CSS File: NOT FOUND at $css_path</p>";
}

echo "<hr><a href='index.php'>กลับหน้าแรก</a>";
?>
