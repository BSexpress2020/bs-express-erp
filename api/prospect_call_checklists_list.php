<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_call_checklists_list.php
require_once __DIR__ . '/../includes/functions.php';
requireApiLogin();
header('Content-Type: application/json');

try {
    $pdo = getPDO();
    $data = null;

    // --- จุดแก้ไข ---
    // 1. ตรวจสอบว่ามีการส่ง 'id' มาใน URL หรือไม่
    if (isset($_GET['id']) && !empty($_GET['id'])) {
        // ถ้ามี id: ดึงข้อมูลแค่รายการเดียว
        $id = $_GET['id'];
        
        // 2. ใช้ Prepared Statement เพื่อความปลอดภัย (ป้องกัน SQL Injection)
        $sql = "SELECT id, category, topic, description, image FROM prospect_call_checklists WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        
        // 3. ดึงข้อมูลแค่แถวเดียว
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

    } else {
        // ถ้าไม่มี id: ดึงข้อมูลทุกรายการ (เหมือนเดิม)
        $stmt = $pdo->query('SELECT id, category, topic, description, image FROM prospect_call_checklists ORDER BY category, id');
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    echo json_encode(['success' => true, 'data' => $data]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}