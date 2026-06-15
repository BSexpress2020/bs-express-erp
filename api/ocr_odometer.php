<?php
// api/ocr_odometer.php
// รับรูปมิเตอร์ไมล์ (base64) → เรียก Google Gemini อ่านเลข → คืน JSON {success, reading}
// ใช้ Gemini (โควต้าฟรี) — ตั้ง GEMINI_API_KEY ใน includes/config.local.php
// api_guard.php จัดการ login + CSRF ให้อัตโนมัติ
require_once __DIR__ . '/../includes/api_guard.php';

header('Content-Type: application/json; charset=utf-8');

// ── ต้องมี API key ก่อน ────────────────────────────────────────────────
if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') {
    echo json_encode([
        'success' => false,
        'error'   => 'ยังไม่ได้ตั้ง Gemini API key — เพิ่มบรรทัด define("GEMINI_API_KEY","...") ใน includes/config.local.php',
        'code'    => 'NO_KEY',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── อ่านรูปจาก POST (data URL หรือ base64 ล้วน) ───────────────────────
$dataUrl = (string)($_POST['image_data'] ?? '');
if ($dataUrl === '') {
    echo json_encode(['success' => false, 'error' => 'ไม่พบรูปภาพ'], JSON_UNESCAPED_UNICODE);
    exit;
}

$mime = 'image/jpeg';
if (preg_match('#^data:(image/[a-z0-9.+\-]+);base64,(.*)$#is', $dataUrl, $m)) {
    $mime = strtolower($m[1]);
    $b64  = $m[2];
} else {
    $b64 = $dataUrl; // สมมติเป็น base64 jpeg ล้วน
}
$b64 = trim($b64);
if (strlen($b64) > 14 * 1024 * 1024) { // ~10MB หลังถอดรหัส
    echo json_encode(['success' => false, 'error' => 'รูปใหญ่เกินไป'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (base64_decode($b64, true) === false) {
    echo json_encode(['success' => false, 'error' => 'รูปไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── เรียก Gemini generateContent ──────────────────────────────────────
$model = defined('GEMINI_OCR_MODEL') ? GEMINI_OCR_MODEL : 'gemini-2.5-flash';
$endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode(GEMINI_API_KEY);

$prompt = 'รูปนี้คือหน้าปัดเลขไมล์/ออโดมิเตอร์ของรถ อ่านเฉพาะ "ตัวเลขระยะทางสะสม" ที่แสดงบนหน้าปัด '
        . 'ตอบเป็น JSON เท่านั้น รูปแบบ {"reading": <จำนวนเต็ม ไม่มีจุดทศนิยม ไม่มีลูกน้ำ>} '
        . 'ถ้าอ่านไม่ออกหรือไม่แน่ใจให้ {"reading": null} ห้ามมีข้อความอธิบายอื่นใดนอก JSON';

$payload = [
    'contents' => [[
        'parts' => [
            ['text' => $prompt],
            ['inline_data' => ['mime_type' => $mime, 'data' => $b64]],
        ],
    ]],
    'generationConfig' => [
        'temperature'      => 0,
        'responseMimeType' => 'application/json',
    ],
];

[$resp, $httpCode, $netErr] = ocr_http_post($endpoint, json_encode($payload, JSON_UNESCAPED_UNICODE));

if ($resp === null) {
    echo json_encode(['success' => false, 'error' => 'เชื่อมต่อ Gemini ไม่สำเร็จ: ' . $netErr], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($httpCode !== 200) {
    $j   = json_decode($resp, true);
    $msg = $j['error']['message'] ?? ('HTTP ' . $httpCode);
    echo json_encode(['success' => false, 'error' => 'Gemini ผิดพลาด: ' . $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── แกะคำตอบ → ตัวเลข ─────────────────────────────────────────────────
$j    = json_decode($resp, true);
$text = $j['candidates'][0]['content']['parts'][0]['text'] ?? '';

$reading = null;
$parsed  = json_decode(trim($text), true);
if (is_array($parsed) && array_key_exists('reading', $parsed)) {
    $reading = $parsed['reading'];
} elseif (preg_match('/\d[\d,]*/', $text, $mm)) {
    $reading = str_replace(',', '', $mm[0]); // fallback ดึงตัวเลขแรก
}
if ($reading === null || $reading === '') {
    $reading = null;
} else {
    $digits  = preg_replace('/[^\d]/', '', (string) $reading); // ลบลูกน้ำ/จุด/ช่องว่าง
    $reading = $digits === '' ? null : (int) $digits;
}

echo json_encode(['success' => true, 'reading' => $reading], JSON_UNESCAPED_UNICODE);


// ── HTTP POST helper: ใช้ cURL ถ้ามี ไม่งั้น fallback file_get_contents ──
// คืน [body|null, httpCode, errMsg]
function ocr_http_post(string $url, string $body): array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        return $resp === false ? [null, 0, $err] : [$resp, $code, ''];
    }

    // fallback
    $ctx = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\n",
            'content'       => $body,
            'timeout'       => 30,
            'ignore_errors' => true,
        ],
    ]);
    $resp = @file_get_contents($url, false, $ctx);
    $code = 0;
    if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $hm)) {
        $code = (int) $hm[1];
    }
    return $resp === false ? [null, 0, 'file_get_contents ล้มเหลว (allow_url_fopen ปิด?)'] : [$resp, $code, ''];
}
