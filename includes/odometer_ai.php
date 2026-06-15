<?php
// includes/odometer_ai.php
// เรียก Google Gemini เพื่อ (1) ตรวจว่ารูปเป็นมิเตอร์เลขไมล์รถยนต์ไหม (2) ถ้าใช่ อ่านเลขระยะทางสะสม
// ใช้ร่วมกันได้ทั้ง api/ocr_odometer.php (อัปโหลดมือ) และ api/line_webhook.php (ดึงจาก LINE)
// คืน ['ok'=>bool, 'is_meter'=>bool, 'reading'=>int|null, 'error'=>string]

/**
 * @param string $mime เช่น 'image/jpeg'
 * @param string $b64  base64 ของรูป (ไม่มี data: prefix)
 */
function aiClassifyAndReadOdometer(string $mime, string $b64): array {
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') {
        return ['ok' => false, 'is_meter' => false, 'reading' => null,
                'error' => 'ยังไม่ได้ตั้ง GEMINI_API_KEY'];
    }

    $model = defined('GEMINI_OCR_MODEL') ? GEMINI_OCR_MODEL : 'gemini-2.5-flash';
    $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key="
              . urlencode(GEMINI_API_KEY);

    $prompt = 'ดูรูปนี้แล้วตอบเป็น JSON เท่านั้น รูปแบบ '
            . '{"is_meter": true|false, "reading": <จำนวนเต็มไม่มีจุด/ลูกน้ำ หรือ null>} '
            . 'โดย is_meter = true เฉพาะเมื่อรูปเป็นหน้าปัดเลขไมล์/ออโดมิเตอร์ของรถยนต์ '
            . '(ถ้าเป็นสลิปโอนเงิน รูปงาน สติกเกอร์ หรืออื่นๆ ให้ is_meter=false, reading=null) '
            . 'ถ้า is_meter=true ให้ reading = ตัวเลขระยะทางสะสมที่อ่านได้ (อ่านไม่ออกให้ null) '
            . 'ห้ามมีข้อความอื่นนอก JSON';

    $payload = [
        'contents' => [[
            'parts' => [
                ['text' => $prompt],
                ['inline_data' => ['mime_type' => $mime, 'data' => $b64]],
            ],
        ]],
        'generationConfig' => ['temperature' => 0, 'responseMimeType' => 'application/json'],
    ];

    [$resp, $code, $err] = odoAiHttpPost($endpoint, json_encode($payload, JSON_UNESCAPED_UNICODE));
    if ($resp === null) {
        return ['ok' => false, 'is_meter' => false, 'reading' => null,
                'error' => 'เชื่อมต่อ Gemini ไม่สำเร็จ: ' . $err];
    }
    if ($code !== 200) {
        $j = json_decode($resp, true);
        return ['ok' => false, 'is_meter' => false, 'reading' => null,
                'error' => 'Gemini ผิดพลาด: ' . ($j['error']['message'] ?? ('HTTP ' . $code))];
    }

    $j    = json_decode($resp, true);
    $text = $j['candidates'][0]['content']['parts'][0]['text'] ?? '';
    $parsed = json_decode(trim($text), true);

    $isMeter = is_array($parsed) ? (bool)($parsed['is_meter'] ?? false) : false;
    $reading = null;
    if (is_array($parsed) && array_key_exists('reading', $parsed) && $parsed['reading'] !== null) {
        $digits  = preg_replace('/[^\d]/', '', (string)$parsed['reading']);
        $reading = $digits === '' ? null : (int)$digits;
    }

    return ['ok' => true, 'is_meter' => $isMeter, 'reading' => $reading, 'error' => ''];
}

/** HTTP POST helper: ใช้ cURL ถ้ามี ไม่งั้น fallback file_get_contents — คืน [body|null, httpCode, errMsg] */
function odoAiHttpPost(string $url, string $body): array {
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
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        return $resp === false ? [null, 0, $err] : [$resp, $code, ''];
    }
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => "Content-Type: application/json\r\n",
        'content' => $body, 'timeout' => 30, 'ignore_errors' => true,
    ]]);
    $resp = @file_get_contents($url, false, $ctx);
    $code = 0;
    if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $hm)) {
        $code = (int)$hm[1];
    }
    return $resp === false ? [null, 0, 'file_get_contents ล้มเหลว'] : [$resp, $code, ''];
}
