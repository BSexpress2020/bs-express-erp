<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/marketing_content_save.php

// 1. ปิดการแสดง Error เพื่อ Debug (ป้องกัน HTML หลุดไปใน JSON)
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

// Log error
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/php_errors.log');

// 2. พยายามเพิ่มขีดจำกัด (หมายเหตุ: บรรทัดเหล่านี้อาจไม่มีผลถ้า Server ล็อกค่าไว้ใน php.ini)
@ini_set('upload_max_filesize', '500M');
@ini_set('post_max_size', '500M');
@ini_set('max_execution_time', '300');
@ini_set('memory_limit', '512M');

// 3. เริ่ม Buffer และล้าง Output
while (ob_get_level()) { ob_end_clean(); }
ob_start();

header('Content-Type: application/json; charset=utf-8');

try {
    // --- โหลดไฟล์และเชื่อมต่อฐานข้อมูล ---
    $basePath = __DIR__ . '/../includes';

    if (!file_exists("$basePath/config.php")) throw new Exception("ไม่พบไฟล์ config.php");
    require_once "$basePath/config.php";

    if (!file_exists("$basePath/db.php")) throw new Exception("ไม่พบไฟล์ db.php");
    require_once "$basePath/db.php";

    if (file_exists("$basePath/functions.php")) require_once "$basePath/functions.php";

    if (!class_exists('Database') && file_exists("$basePath/classes/Database.php")) {
        require_once "$basePath/classes/Database.php";
    }

    // สร้างตัวแปรเชื่อมต่อ
    $pdo = null;
    if (class_exists('Database')) {
        $pdo = Database::getInstance()->getConnection();
    } elseif (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $pdo = $GLOBALS['pdo'];
    } elseif (isset($pdo) && $pdo instanceof PDO) {
        $pdo = $pdo;
    }

    if (!$pdo) throw new Exception("ล้มเหลวในการเชื่อมต่อฐานข้อมูล");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // *** FIX: ตรวจสอบว่าข้อมูลหายเพราะไฟล์ใหญ่เกินไปหรือไม่ ***
    if (empty($_POST) && empty($_FILES) && isset($_SERVER['CONTENT_LENGTH']) && $_SERVER['CONTENT_LENGTH'] > 0) {
        $maxPostSize = ini_get('post_max_size');
        $maxUploadSize = ini_get('upload_max_filesize');
        throw new Exception("ไฟล์ที่อัปโหลดมีขนาดใหญ่เกินกว่าที่ Server รองรับ (Limit: $maxPostSize) ทำให้ข้อมูลสูญหาย กรุณาลดขนาดไฟล์หรือตั้งค่า php.ini ใหม่");
    }

    // --- รับค่าจากฟอร์ม ---
    $id = $_POST['id'] ?? '';
    $topic = trim($_POST['topic'] ?? '');
    $publishDate = $_POST['publish_date'] ?? date('Y-m-d');
    
    // ตรวจสอบค่าว่าง (Validation)
    if (empty($topic)) throw new Exception('กรุณาระบุหัวข้อคอนเทนต์ (ฟิลด์ topic ว่างเปล่า)');
    if (empty($publishDate)) throw new Exception('กรุณาระบุวันที่เผยแพร่');

    // รับค่าอื่นๆ
    $contentType = $_POST['content_type'] ?? 'post';
    $contentCategory = $_POST['content_category'] ?? '';
    $contentDetail = $_POST['content_detail'] ?? '';
    $contentLink = $_POST['content_link'] ?? '';
    $responsiblePerson = $_POST['responsible_person'] ?? '';
    $platform = $_POST['platform'] ?? '';
    $status = $_POST['status'] ?? 'draft';

    // Metrics
    $metricViews = (int)($_POST['metric_views'] ?? 0);
    $metricFollowers = (int)($_POST['metric_followers'] ?? 0);
    $metricComments = (int)($_POST['metric_comments'] ?? 0);
    $metricSaves = (int)($_POST['metric_saves'] ?? 0);
    $metricLikes = (int)($_POST['metric_likes'] ?? 0);
    $metricShares = (int)($_POST['metric_shares'] ?? 0);

    // --- จัดการไฟล์อัปโหลด ---
    $mediaUrl = null;
    
    // ดึง URL เดิมกรณีแก้ไข
    if (!empty($id)) {
        $stmt = $pdo->prepare("SELECT media_url FROM marketing_contents WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $mediaUrl = $row['media_url'] ?? null;
    }

    if (isset($_FILES['video_file']) && $_FILES['video_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        
        if ($_FILES['video_file']['error'] !== UPLOAD_ERR_OK) {
            $errCode = $_FILES['video_file']['error'];
            $msg = "Upload Error Code: $errCode";
            if ($errCode == UPLOAD_ERR_INI_SIZE || $errCode == UPLOAD_ERR_FORM_SIZE) {
                $msg = "ไฟล์มีขนาดใหญ่เกินไป";
            }
            throw new Exception($msg);
        }

        $uploadDir = __DIR__ . '/../uploads/marketing/';
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) throw new Exception("สร้างโฟลเดอร์ uploads ไม่ได้");
        }

        $fileName = $_FILES['video_file']['name'];
        $tmpName = $_FILES['video_file']['tmp_name'];
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        
        // Allowed extensions (รวมวิดีโอ)
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'mp4', 'mov', 'avi', 'webm', 'mkv'];
        if (!in_array($ext, $allowed)) throw new Exception("นามสกุลไฟล์ไม่รองรับ: $ext");

        $newFileName = uniqid() . '_' . time() . '.' . $ext;
        if (move_uploaded_file($tmpName, $uploadDir . $newFileName)) {
            $mediaUrl = '/uploads/marketing/' . $newFileName;
        } else {
            throw new Exception("ย้ายไฟล์ไม่สำเร็จ (Check folder permissions)");
        }
    }

    // --- บันทึกข้อมูล ---
    $timestamp = date('Y-m-d H:i:s');

    if (empty($id)) {
        // INSERT
        $sql = "INSERT INTO marketing_contents (
                    publish_date, content_type, content_category, topic, content_detail, 
                    content_link, media_url, responsible_person, platform, status,
                    metric_views, metric_followers, metric_comments, metric_saves, metric_likes, metric_shares,
                    created_at, updated_at
                ) VALUES (
                    :pd, :ct, :cc, :tp, :cd, :cl, :mu, :rp, :pf, :st,
                    :mv, :mf, :mc, :msa, :ml, :msh,
                    :cat, :uat
                )";
    } else {
        // UPDATE
        $sql = "UPDATE marketing_contents SET 
                    publish_date = :pd, content_type = :ct, content_category = :cc, topic = :tp, 
                    content_detail = :cd, content_link = :cl, media_url = :mu, 
                    responsible_person = :rp, platform = :pf, status = :st,
                    metric_views = :mv, metric_followers = :mf, metric_comments = :mc, 
                    metric_saves = :msa, metric_likes = :ml, metric_shares = :msh,
                    updated_at = :uat
                WHERE id = :id";
    }

    $stmt = $pdo->prepare($sql);
    
    // Bind Params
    $stmt->bindValue(':pd', $publishDate);
    $stmt->bindValue(':ct', $contentType);
    $stmt->bindValue(':cc', $contentCategory);
    $stmt->bindValue(':tp', $topic);
    $stmt->bindValue(':cd', $contentDetail);
    $stmt->bindValue(':cl', $contentLink);
    $stmt->bindValue(':mu', $mediaUrl);
    $stmt->bindValue(':rp', $responsiblePerson);
    $stmt->bindValue(':pf', $platform);
    $stmt->bindValue(':st', $status);
    
    $stmt->bindValue(':mv', $metricViews, PDO::PARAM_INT);
    $stmt->bindValue(':mf', $metricFollowers, PDO::PARAM_INT);
    $stmt->bindValue(':mc', $metricComments, PDO::PARAM_INT);
    $stmt->bindValue(':msa', $metricSaves, PDO::PARAM_INT);
    $stmt->bindValue(':ml', $metricLikes, PDO::PARAM_INT);
    $stmt->bindValue(':msh', $metricShares, PDO::PARAM_INT);
    
    $stmt->bindValue(':uat', $timestamp);
    if (empty($id)) {
        $stmt->bindValue(':cat', $timestamp);
    } else {
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    }

    $stmt->execute();

    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => true, 'message' => 'บันทึกข้อมูลเรียบร้อยแล้ว']);

} catch (Throwable $e) {
    if (ob_get_length()) ob_clean();
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'error' => $e->getMessage(),
        'debug' => "File: " . basename($e->getFile()) . " Line: " . $e->getLine()
    ]);
}
?>