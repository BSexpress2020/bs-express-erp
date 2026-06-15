<?php
/**
 * ไฟล์สำหรับเชื่อมต่อฐานข้อมูล (Database Connection)
 * สร้างฟังก์ชัน getPDO() เพื่อใช้ในการเชื่อมต่อ
 */

class CompatiblePDO extends PDO {
    #[\ReturnTypeWillChange]
    public function prepare($query, $options = []) {
        if (DB_TYPE === 'mysql') {
            $query = str_ireplace('COLLATE NOCASE', '', $query);
        }
        return parent::prepare($query, $options);
    }

    #[\ReturnTypeWillChange]
    public function query($query, $fetchMode = null, ...$params) {
        if (DB_TYPE === 'mysql') {
            $query = str_ireplace('COLLATE NOCASE', '', $query);
        }
        if ($fetchMode === null) {
            return parent::query($query);
        }
        return parent::query($query, $fetchMode, ...$params);
    }

    #[\ReturnTypeWillChange]
    public function exec($statement) {
        if (DB_TYPE === 'mysql') {
            $statement = str_ireplace('COLLATE NOCASE', '', $statement);
        }
        return parent::exec($statement);
    }
}

// สร้างตัวแปร $pdo นอกฟังก์ชันเพื่อให้ใช้ได้ครั้งเดียว (Singleton Pattern)
$pdo = null;

/**
 * ฟังก์ชันสำหรับเชื่อมต่อฐานข้อมูลและคืนค่า PDO object
 * * @return PDO|null คืนค่า PDO object หากเชื่อมต่อสำเร็จ หรือ null หากล้มเหลว
 */
function getPDO() {
    // ใช้ global $pdo เพื่ออ้างอิงถึงตัวแปรที่อยู่นอกฟังก์ชัน
    global $pdo;

    // ถ้ายังไม่เคยเชื่อมต่อ ให้ทำการเชื่อมต่อ
    if ($pdo === null) {
        // ตัวเลือกสำหรับ PDO เพื่อให้ทำงานได้ดีขึ้น
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // ให้โยน Exception เมื่อเกิด Error
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // ให้ผลลัพธ์เป็น Associative Array เสมอ
            PDO::ATTR_EMULATE_PREPARES   => false,                  // ใช้ Native Prepared Statements
        ];

        try {
            if (DB_TYPE === 'mysql') {
                // สำหรับ MySQL:
                $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
                $pdo = new CompatiblePDO($dsn, DB_USER, DB_PASS, $options);
            } else {
                // สำหรับ SQLite:
                $db_path = defined('DB_PATH') ? DB_PATH : (__DIR__ . '/../database/app_database.sqlite');
                $pdo = new CompatiblePDO("sqlite:" . $db_path, null, null, $options);
            }
        } catch (\PDOException $e) {
            // หากการเชื่อมต่อล้มเหลว ให้โยน Error ออกมา
            throw new \PDOException($e->getMessage(), (int)$e->getCode());
        }
    }

    // คืนค่า PDO object ที่เชื่อมต่อแล้ว
    return $pdo;
}
