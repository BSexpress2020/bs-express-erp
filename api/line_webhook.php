<?php
// api/line_webhook.php
// Webhook ของ LINE Messaging API — รับ event จากกลุ่มสายส่ง
// หน้าที่: เมื่อมีรูปในกลุ่ม → ดึงรูป → Gemini ตรวจว่าเป็นมิเตอร์ไหม+อ่านเลข →
//          ถ้าใช่ เก็บเข้า odometer_queue (รอบัญชีตรวจในหน้า ค่าน้ำมัน(ไมล์))
// ความปลอดภัย: ตรวจ X-Line-Signature ด้วย channel secret ก่อนเชื่อถือ body
// หมายเหตุ: endpoint นี้ LINE เรียกแบบ server-to-server (ไม่มี session) — ไม่ใช้ api_guard
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/app_settings.php';
require_once __DIR__ . '/../includes/odometer_ai.php';

// ตอบ 200 ให้ LINE เสมอเมื่อจบ (กันการ retry) — งานหนักทำก่อนปิดท้าย
header('Content-Type: text/plain; charset=utf-8');

$token  = getAppSetting('line_channel_access_token', '');
$secret = getAppSetting('line_channel_secret', '');
if ($token === '' || $secret === '') {
    http_response_code(503);
    echo 'LINE OA ยังไม่ได้ตั้งค่า';
    exit;
}

$body      = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_LINE_SIGNATURE'] ?? '';
$expected  = base64_encode(hash_hmac('sha256', $body, $secret, true));
if ($signature === '' || !hash_equals($expected, $signature)) {
    http_response_code(401);
    echo 'ลายเซ็นไม่ถูกต้อง';
    exit;
}

$data   = json_decode($body, true);
$events = $data['events'] ?? [];
$targetGroup = getAppSetting('line_target_group_id', '');  // ว่าง = รับทุกแหล่ง

// ── DEBUG log ชั่วคราว (ลบออกได้หลังทดสอบเสร็จ) ──
function wlog(string $m): void {
    @file_put_contents(__DIR__ . '/../logs/line_webhook_debug.log',
        date('H:i:s') . ' ' . $m . "\n", FILE_APPEND);
}
wlog('=== webhook hit: ' . count($events) . ' events, targetGroup=[' . $targetGroup . '] ===');

foreach ($events as $ev) {
    wlog('event type=' . ($ev['type'] ?? '?') . ' msgType=' . ($ev['message']['type'] ?? '?') . ' src=' . ($ev['source']['type'] ?? '?'));
    if (($ev['type'] ?? '') !== 'message') continue;
    if (($ev['message']['type'] ?? '') !== 'image') { wlog('  skip: ไม่ใช่รูป'); continue; }

    $groupId = $ev['source']['groupId'] ?? ($ev['source']['roomId'] ?? '');
    if ($targetGroup !== '' && $groupId !== $targetGroup) { wlog('  skip: groupId ไม่ตรง targetGroup'); continue; }

    $messageId = $ev['message']['id'] ?? '';
    $userId    = $ev['source']['userId'] ?? '';
    if ($messageId === '') { wlog('  skip: ไม่มี messageId'); continue; }

    try {
        // กันซ้ำ: ถ้า message นี้เคยเข้าคิวแล้ว ข้าม
        $dup = getPDO()->prepare('SELECT 1 FROM odometer_queue WHERE message_id = ?');
        $dup->execute([$messageId]);
        if ($dup->fetchColumn()) { wlog('  skip: ซ้ำ (msgId=' . $messageId . ')'); continue; }

        // ดึงรูปจาก LINE Content API
        [$bin, $mime] = lineFetchMessageContent($messageId, $token);
        wlog('  fetch image: ' . ($bin === null ? 'FAILED (null)' : (strlen($bin) . ' bytes, mime=' . $mime)));
        if ($bin === null) continue;

        $b64 = base64_encode($bin);
        $ai  = aiClassifyAndReadOdometer($mime ?: 'image/jpeg', $b64);
        wlog('  AI: ok=' . ($ai['ok'] ? '1' : '0') . ' is_meter=' . ($ai['is_meter'] ? '1' : '0') . ' reading=' . ($ai['reading'] ?? 'null') . ' err=' . ($ai['error'] ?? ''));

        // ไม่ใช่มิเตอร์ → ทิ้งทันที ไม่เก็บรูป (เช่น สลิป/สติกเกอร์)
        if (!$ai['ok'] || !$ai['is_meter']) { wlog('  skip: ทิ้ง (ok=' . ($ai['ok']?'1':'0') . ' is_meter=' . ($ai['is_meter']?'1':'0') . ')'); continue; }

        // จับคู่ผู้ส่ง → พนักงานสายส่ง (ถ้าเคยแมปไว้)
        $staffId     = null;
        $displayName = null;
        if ($userId !== '') {
            $m = getPDO()->prepare('SELECT delivery_staff_id, display_name FROM line_staff_map WHERE line_user_id = ?');
            $m->execute([$userId]);
            if ($row = $m->fetch(PDO::FETCH_ASSOC)) {
                $staffId     = $row['delivery_staff_id'] !== null ? (int)$row['delivery_staff_id'] : null;
                $displayName = $row['display_name'];
            }
            // ดึงชื่อใน LINE ของคนส่งมาแสดง (ถ้ายังไม่มีชื่อเก็บไว้)
            if ($displayName === null || $displayName === '') {
                $displayName = lineFetchProfileName($userId, $groupId, $token);
            }
        }

        $workDate = date('Y-m-d');

        // เดาต้น/ปลายตามลำดับเวลา: รูปแรกของคน+วันนี้ = ต้นทาง, ถัดไป = ปลายทาง (บัญชีแก้ได้)
        $kind = 'start';
        if ($staffId !== null) {
            $c = getPDO()->prepare(
                "SELECT COUNT(*) FROM odometer_queue
                 WHERE delivery_staff_id = ? AND work_date = ? AND status != 'rejected'"
            );
            $c->execute([$staffId, $workDate]);
            if ((int)$c->fetchColumn() > 0) $kind = 'end';
        } else {
            $kind = null; // ไม่รู้จักผู้ส่ง — ให้บัญชีระบุคน+ต้น/ปลายเอง
        }

        $dataUrl = 'data:' . ($mime ?: 'image/jpeg') . ';base64,' . $b64;
        getPDO()->prepare(
            "INSERT OR IGNORE INTO odometer_queue
                (message_id, line_user_id, line_display_name, group_id, delivery_staff_id,
                 image_data, reading, reading_kind, work_date, status)
             VALUES (?,?,?,?,?,?,?,?,?, 'pending')"
        )->execute([
            $messageId, $userId, $displayName, $groupId, $staffId,
            $dataUrl, $ai['reading'], $kind, $workDate,
        ]);
        wlog('  ✓ ENQUEUED ok (reading=' . ($ai['reading'] ?? 'null') . ', kind=' . ($kind ?? 'null') . ')');
    } catch (Throwable $e) {
        // บันทึก log เงียบๆ ไม่ให้ทั้ง batch ล้ม
        wlog('  ✗ EXCEPTION: ' . $e->getMessage());
        @error_log('[line_webhook] ' . $e->getMessage());
    }
}

http_response_code(200);
echo 'OK';

/** ดึงเนื้อหารูปจาก LINE Content API — คืน [binary|null, mime|null] */
function lineFetchMessageContent(string $messageId, string $token): array {
    $url = 'https://api-data.line.me/v2/bot/message/' . rawurlencode($messageId) . '/content';
    if (!function_exists('curl_init')) return [null, null];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $bin  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $mime = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'image/jpeg';
    $err  = curl_error($ch);
    curl_close($ch);
    if ($bin === false || $code !== 200) {
        if (function_exists('wlog')) wlog('    [fetch detail] http=' . $code . ' curlErr=[' . $err . '] body=' . substr((string)$bin, 0, 200));
        return [null, null];
    }
    return [$bin, explode(';', $mime)[0]];
}

/** ดึงชื่อโปรไฟล์ LINE ของผู้ส่ง — แชตกลุ่มใช้ member API, แชตเดี่ยวใช้ profile API คืน '' ถ้าไม่ได้ */
function lineFetchProfileName(string $userId, string $groupId, string $token): string {
    if (!function_exists('curl_init') || $userId === '') return '';
    $url = $groupId !== ''
        ? 'https://api.line.me/v2/bot/group/' . rawurlencode($groupId) . '/member/' . rawurlencode($userId)
        : 'https://api.line.me/v2/bot/profile/' . rawurlencode($userId);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false || $code !== 200) return '';
    $j = json_decode($resp, true);
    return is_array($j) ? (string)($j['displayName'] ?? '') : '';
}
