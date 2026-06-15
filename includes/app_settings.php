<?php
// includes/app_settings.php
// อ่าน/เขียนค่าตั้งค่าระบบแบบ key/value (ตาราง app_settings)
// ใช้เก็บข้อมูลลับของ LINE OA (channel access token / secret) ในฐานข้อมูล
require_once __DIR__ . '/db.php';

/**
 * อ่านค่าตั้งค่า 1 รายการ คืน $default ถ้าไม่พบ
 */
function getAppSetting(string $key, ?string $default = null): ?string {
    try {
        $st = getPDO()->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
        $st->execute([$key]);
        $val = $st->fetchColumn();
        return $val === false ? $default : $val;
    } catch (Throwable $e) {
        return $default;
    }
}

/**
 * บันทึก/อัปเดตค่าตั้งค่า 1 รายการ (upsert)
 */
function setAppSetting(string $key, ?string $value, ?int $userId = null): bool {
    try {
        getPDO()->prepare(
            "INSERT INTO app_settings (setting_key, setting_value, updated_at, updated_by)
             VALUES (?, ?, CURRENT_TIMESTAMP, ?)
             ON CONFLICT(setting_key) DO UPDATE SET
                setting_value = excluded.setting_value,
                updated_at    = CURRENT_TIMESTAMP,
                updated_by    = excluded.updated_by"
        )->execute([$key, $value, $userId]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** true ถ้าตั้งค่า LINE OA ครบ (มี token + secret) และเปิดใช้งาน */
function lineOaIsConfigured(): bool {
    return getAppSetting('line_channel_access_token', '') !== ''
        && getAppSetting('line_channel_secret', '') !== '';
}
