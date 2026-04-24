<?php
require_once __DIR__ . '/config.php';
$plans = get_subscription_plans();
header('Content-Type: application/json');
echo json_encode($plans, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
