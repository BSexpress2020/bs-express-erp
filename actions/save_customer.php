<?php
// actions/save_customer.php
require_once __DIR__ . '/../includes/functions.php';

// 1. ตรวจสอบความปลอดภัยและ Method
requireLogin();
$currentUser = getCurrentUser();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    // ถ้าไม่ใช่ POST ให้เด้งกลับ
    redirect(BASE_URL . 'pages/customers.php');
}

// 2. ดึงข้อมูลจาก $_POST (ไม่ใช่ JSON)
$customerData = $_POST;
$customer_id = isset($customerData['customer_id']) ? (int)$customerData['customer_id'] : 0;
$is_edit_mode = $customer_id > 0;

try {
    // 3. เรียกใช้ CustomerManager
    $customerManager = new CustomerManager();
    
    // (เราจะใช้เมธอด saveCustomer ที่คุณมีอยู่แล้ว)
    // $customerData คือ $_POST ทั้งหมด
    // $customer_id คือ ID ที่ส่งมาจาก hidden field
    // $currentUser['id'] คือ ID ของคนที่กำลัง login
    $savedCustomerId = $customerManager->saveCustomer($customerData, $customer_id, $currentUser['id']);

    if ($savedCustomerId) {
        $_SESSION['form_success_customer'] = 'บันทึกข้อมูลลูกค้าสำเร็จ';
        // บันทึกเสร็จ ให้เด้งกลับไปหน้าแก้ไข (เผื่อต้องเพิ่มที่อยู่ต่อ)
        redirect(BASE_URL . 'pages/edit_customer.php?id=' . $savedCustomerId);
    } else {
        throw new Exception('ไม่สามารถบันทึกข้อมูลลูกค้าลงฐานข้อมูลได้');
    }

} catch (Throwable $e) {
    // หากเกิดข้อผิดพลาด
    $_SESSION['form_error_customer'] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
    
    // ถ้าเกิด Error ให้อยู่หน้าเดิม
    if ($is_edit_mode) {
        redirect(BASE_URL . 'pages/edit_customer.php?id=' . $customer_id);
    } else {
        redirect(BASE_URL . 'pages/edit_customer.php');
    }
}
?>