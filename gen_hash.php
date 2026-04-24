<?php
// สร้าง Admin password hash — ลบไฟล์นี้หลังใช้งานแล้ว!
$password = $_GET['p'] ?? 'changeMe2025!';
echo '<pre>';
echo "Password: " . htmlspecialchars($password) . "\n";
echo "Hash:     " . password_hash($password, PASSWORD_BCRYPT) . "\n";
echo "\nSQL:\nUPDATE members SET password_hash='[paste_hash_here]' WHERE email='admin@nameisnovel.com';\n";
echo '</pre>';
echo '<form>Password: <input name="p" value="'.htmlspecialchars($password).'"> <button>Generate</button></form>';
echo '<p style="color:red;font-weight:bold;">⚠️ ลบไฟล์นี้ทันทีหลังใช้!</p>';
