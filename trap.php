<?php
// trap.php — Honeypot for catching bots
require_once __DIR__ . '/config.php';

$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$ban_file = __DIR__ . '/banned_ips.txt';

// อ่านรายชื่อ IP ที่โดนแบนอยู่แล้ว
$banned = file_exists($ban_file) ? file($ban_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

// ถ้ายังไม่เคยโดนแบน ให้เพิ่มเข้าไป
if (!in_array($ip, $banned)) {
    file_put_contents($ban_file, $ip . PHP_EOL, FILE_APPEND);
}

// โชว์ข้อความไล่บอท
http_response_code(403);
echo "<h1>🚫 403 Forbidden</h1><p>You have been permanently banned for scraping/bot behavior.</p>";
exit;
