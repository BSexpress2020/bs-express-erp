<?php
// api/line_test_connection.php
// ทดสอบว่า Channel access token ที่บันทึกไว้ใช้ได้จริง — เรียก LINE GET /v2/bot/info
require_once __DIR__ . '/../includes/api_guard.php';      // login + CSRF
require_once __DIR__ . '/../includes/app_settings.php';

header('Content-Type: application/json; charset=utf-8');

$token = getAppSetting('line_channel_access_token', '');
if ($token === '') {
    echo json_encode(['success' => false, 'error' => 'ยังไม่ได้บันทึก Channel access token'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!function_exists('curl_init')) {
    echo json_encode(['success' => false, 'error' => 'เซิร์ฟเวอร์ไม่มี cURL'], JSON_UNESCAPED_UNICODE);
    exit;
}

$ch = curl_init('https://api.line.me/v2/bot/info');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_CONNECTTIMEOUT => 10,
]);
$resp = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_error($ch);
curl_close($ch);

if ($resp === false) {
    echo json_encode(['success' => false, 'error' => 'เชื่อมต่อ LINE ไม่สำเร็จ: ' . $err], JSON_UNESCAPED_UNICODE);
    exit;
}
$j = json_decode($resp, true);
if ($code !== 200) {
    echo json_encode(['success' => false, 'error' => 'token ใช้ไม่ได้: ' . ($j['message'] ?? ('HTTP ' . $code))], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'success'    => true,
    'bot_name'   => $j['displayName'] ?? '',
    'premium_id' => $j['premiumId'] ?? ($j['basicId'] ?? ''),
], JSON_UNESCAPED_UNICODE);
