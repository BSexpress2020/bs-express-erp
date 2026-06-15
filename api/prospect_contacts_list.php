<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_contacts_list.php

header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';

try {
    $pdo = getPDO();
    // ดึงรายชื่อผู้ติดต่อที่ไม่ซ้ำกันและไม่เป็นค่าว่าง
    $stmt = $pdo->query("SELECT DISTINCT contact_name FROM prospect_customers WHERE contact_name IS NOT NULL AND contact_name != '' ORDER BY contact_name ASC");
    $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'data' => $contacts]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not fetch contacts.']);
}
