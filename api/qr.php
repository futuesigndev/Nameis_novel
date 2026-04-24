<?php
// api/qr.php — เจน PromptPay Static QR (ใช้ Google Chart API ไม่ต้องติดตั้ง library)
require_once __DIR__ . '/../config.php';

$amount = round((float)($_GET['amount'] ?? 0), 2);
if ($amount <= 0 || $amount > 100000) {
    http_response_code(400);
    exit('Invalid amount');
}

// PromptPay payload builder (EMVCo QR standard)
function promptpay_payload(string $number, float $amount): string {
    $number = preg_replace('/[^0-9]/', '', $number);
    // แปลงเบอร์มือถือเป็น format 0066XXXXXXXXX
    if (strlen($number) === 10 && $number[0] === '0') {
        $number = '0066' . substr($number, 1);
    }
    $account = tag('00', '01') . tag('01', $number);
    $merchant_info = tag('29', $account);

    $payload = tag('00', '01')                   // Payload Format
             . tag('01', '12')                   // Point of Initiation (12=dynamic)
             . $merchant_info
             . tag('53', '764')                  // Currency: THB
             . tag('54', number_format($amount, 2, '.', ''))  // Amount
             . tag('58', 'TH')                   // Country
             . 'FFFF0000';                        // placeholder for CRC

    $payload = substr($payload, 0, -8);          // remove placeholder
    $payload .= tag('63', crc16($payload . '63' . '04')); // append CRC
    return $payload;
}

function tag(string $id, string $value): string {
    return $id . str_pad(strlen($value), 2, '0', STR_PAD_LEFT) . $value;
}

function crc16(string $data): string {
    $crc = 0xFFFF;
    for ($i = 0; $i < strlen($data); $i++) {
        $crc ^= ord($data[$i]) << 8;
        for ($j = 0; $j < 8; $j++) {
            if ($crc & 0x8000) $crc = ($crc << 1) ^ 0x1021;
            else                $crc <<= 1;
        }
        $crc &= 0xFFFF;
    }
    return strtoupper(dechex($crc));
}

$payload = promptpay_payload(PROMPTPAY_NUMBER, $amount);

// ใช้ Google Chart API เจน QR (ฟรี ไม่ต้องติดตั้ง library = เบาสุด)
$qr_url = 'https://chart.googleapis.com/chart?chs=300x300&cht=qr&chl=' . urlencode($payload) . '&choe=UTF-8';

// Proxy image กลับไปให้ browser (cache ด้วย)
$cache_time = 3600;
header('Content-Type: image/png');
header('Cache-Control: public, max-age=' . $cache_time);

$img = @file_get_contents($qr_url);
if ($img) {
    echo $img;
} else {
    // Fallback: redirect ไป Google Chart โดยตรง
    header('Location: ' . $qr_url);
}
