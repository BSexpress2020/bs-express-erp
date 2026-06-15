<?php
require_once __DIR__ . '/../includes/api_guard.php';
// File: /api/customer_checklist_status_save.php

header('Content-Type: application/json');
require_once __DIR__ . '/../includes/db.php'; // ** ตรวจสอบ path นี้ให้ถูกต้อง **

$response = [
    'success' => false,
    'error' => 'Invalid request data.'
];

if (isset($_POST['customer_id'], $_POST['checklist_id'], $_POST['is_checked'])) {
    try {
        $customer_id = (int)$_POST['customer_id'];
        $checklist_id = (int)$_POST['checklist_id'];
        $is_checked = (int)$_POST['is_checked'];

        if ($customer_id <= 0 || $checklist_id <= 0 || !in_array($is_checked, [0, 1])) {
             throw new Exception('Invalid input data.');
        }

        $pdo = getPDO();
        
        // UPSERT command for SQLite: INSERT or UPDATE if the record already exists.
        $sql = "
            INSERT INTO customer_checklist_status (customer_id, checklist_id, is_checked, updated_at)
            VALUES (:customer_id, :checklist_id, :is_checked, datetime('now','localtime'))
            ON CONFLICT(customer_id, checklist_id) DO UPDATE SET
                is_checked = excluded.is_checked,
                updated_at = excluded.updated_at;
        ";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'customer_id' => $customer_id,
            'checklist_id' => $checklist_id,
            'is_checked' => $is_checked
        ]);

        $response['success'] = true;
        unset($response['error']);
        $response['message'] = 'Checklist status updated successfully.';

    } catch (Exception $e) {
        http_response_code(500);
        $response['error'] = 'Database Error: ' . $e->getMessage();
    }
} else {
    http_response_code(400);
}

echo json_encode($response);