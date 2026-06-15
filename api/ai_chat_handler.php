<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/ai_chat_handler.php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

ini_set('display_errors', 1);

// --- Security & Setup Checks ---
try {
    if (!defined('GEMINI_API_KEY') || empty(GEMINI_API_KEY)) {
        throw new Exception('Gemini API Key is not configured.', 500);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method.', 405);
    }
} catch (Exception $e) {
    http_response_code($e->getCode() > 0 ? $e->getCode() : 400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    exit;
}

// --- รับข้อความและไฟล์แนบ ---
$parts = [];
$user_message = '';

if (isset($_POST['message'])) {
    $user_message = trim($_POST['message']);
    if (!empty($user_message)) {
        $parts[] = ['text' => $user_message];
    }
}

// รองรับ JSON (กรณีไม่มีไฟล์แนบ)
if (empty($parts) && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
    $input = json_decode(file_get_contents('php://input'), true);
    $user_message = isset($input['message']) ? trim($input['message']) : '';
    if (!empty($user_message)) {
        $parts[] = ['text' => $user_message];
    }
}

// รองรับไฟล์แนบ (image/video/audio)
if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
    $file_tmp_path = $_FILES['file']['tmp_name'];
    $file_mime_type = mime_content_type($file_tmp_path);
    $file_data = base64_encode(file_get_contents($file_tmp_path));
    $parts[] = [
        'inlineData' => [
            'mimeType' => $file_mime_type,
            'data' => $file_data
        ]
    ];
    // ถ้าไม่มีข้อความมาเลย ให้ใส่ข้อความเริ่มต้น
    if (empty($user_message)) {
        $parts[] = ['text' => 'อธิบายสิ่งที่อยู่ในไฟล์นี้'];
    }
}

if (empty($parts)) {
    echo json_encode(['error' => 'ไม่มีข้อมูลสำหรับส่งให้ AI']);
    exit;
}

try {
    $apiKey = GEMINI_API_KEY;
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=" . $apiKey;
    $data = [
        "contents" => [
            ["parts" => $parts]
        ]
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 90);

    $apiResponse = curl_exec($ch);
    $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($curlError) throw new Exception('cURL Error: ' . $curlError, 500);
    if ($httpcode >= 400) {
        $errorDetails = json_decode($apiResponse, true);
        $errorMessage = $errorDetails['error']['message'] ?? 'An error occurred on the AI service.';
        throw new Exception("Gemini API Error (HTTP {$httpcode}): {$errorMessage}", $httpcode);
    }

    $responseData = json_decode($apiResponse, true);
    $replyText = $responseData['candidates'][0]['content']['parts'][0]['text'] ?? '';

    if (empty($replyText)) {
        throw new Exception('AI did not return a valid response.', 500);
    }

    echo json_encode(['reply' => $replyText]);

} catch (Exception $e) {
    http_response_code($e->getCode() >= 400 ? $e->getCode() : 500);
    echo json_encode(['error' => $e->getMessage()]);
}
exit;