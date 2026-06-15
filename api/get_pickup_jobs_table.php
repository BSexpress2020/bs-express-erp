<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_pickup_jobs_table.php
require_once __DIR__ . '/../includes/functions.php';
requireLogin(); // เฉพาะแอดมินเท่านั้น

$pdo = Database::getInstance()->getConnection();
$stmt = $pdo->query(
    "SELECT pj.*, cl.location_name, cl.subdistrict, cl.district, cl.province, cl.postal_code, ds.full_name AS driver_name
     FROM pickup_jobs AS pj
     LEFT JOIN customer_locations AS cl ON pj.pickup_location_id = cl.id
     LEFT JOIN delivery_staff AS ds ON pj.delivery_staff_id = ds.id
     ORDER BY pj.job_date DESC, pj.sequence_point ASC, pj.created_at ASC"
);
$jobs = $stmt->fetchAll();

foreach ($jobs as $job) {
    $isDone = ($job['pickup_status'] === 'รถเข้ารับแล้ว');
    $isIssue = in_array($job['pickup_status'], ['ลูกค้าเลื่อนรับ', 'รถไม่เข้ารับ', 'ยกเลิก']);
    $row_class = $isDone ? 'table-success' : ($isIssue ? 'table-danger' : '');
    echo "<tr class='$row_class'>";
    echo "<td>" . htmlspecialchars($job['job_date'] ?? '') . "</td>";
    echo "<td>" . htmlspecialchars(($job['location_name'] ?? '') ?: ($job['branch_name'] ?? '')) . "</td>";
    echo "<td>" . htmlspecialchars($job['address'] ?? '') . "</td>";
    echo "<td>" . htmlspecialchars($job['contact_name'] ?? '') . "</td>";
    echo "<td>" . htmlspecialchars($job['phone'] ?? '') . "</td>";
    echo "<td>" . htmlspecialchars($job['driver_name'] ?? '') . "</td>";
    echo "<td>" . htmlspecialchars($job['pickup_status'] ?? '') . "</td>";
    echo "</tr>";
}
