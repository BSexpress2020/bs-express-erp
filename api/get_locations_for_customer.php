<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_locations_for_customer.php
require_once __DIR__ . '/../includes/functions.php';

// ไม่จำเป็นต้อง login ก็ได้ถ้าหน้านี้ใช้แค่แสดงผล
// หรือถ้าต้องการความปลอดภัย ให้ uncomment บรรทัดนี้
// requireLogin(); 

$customer_id = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : 0;

if ($customer_id === 0) {
    echo '<div class="list-group-item text-center text-danger p-3">Invalid Customer ID</div>';
    exit;
}

try {
    $pdo = Database::getInstance()->getConnection();
    $stmt = $pdo->prepare("SELECT * FROM customer_locations WHERE customer_id = ? ORDER BY is_primary DESC, id ASC");
    $stmt->execute([$customer_id]);
    $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($locations)) {
        echo '<div class="list-group-item text-center text-muted p-3" id="no-locations-msg">ยังไม่มีที่อยู่</div>';
        exit;
    }

    // วนลูปสร้าง HTML กลับไปให้ AJAX
    foreach ($locations as $loc):
?>
        <div class="list-group-item" data-location-id="<?php echo $loc['id']; ?>">
            <div class="d-flex w-100 justify-content-between">
                <h6 class="mb-1">
                    <?php echo htmlspecialchars($loc['location_name'] ?: 'ที่อยู่หลัก'); ?>
                    <?php if ($loc['is_primary']): ?>
                        <span class="badge bg-primary ms-2">Primary</span>
                    <?php endif; ?>
                </h6>
                <div>
                    <button type="button" class="btn btn-sm btn-outline-warning edit-location-btn" data-id="<?php echo $loc['id']; ?>"><i class="fas fa-edit"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-danger delete-location-btn" data-id="<?php echo $loc['id']; ?>"><i class="fas fa-trash"></i></button>
                </div>
            </div>
            <p class="mb-1 small text-muted"><?php echo htmlspecialchars($loc['address']); ?><br><?php echo htmlspecialchars($loc['subdistrict'] ? 'ตำบล ' . $loc['subdistrict'] : '') . ' ' . htmlspecialchars($loc['district'] ? 'อำเภอ ' . $loc['district'] : '') . ' ' . htmlspecialchars($loc['province'] ? 'จังหวัด ' . $loc['province'] : '') . ' ' . htmlspecialchars($loc['postal_code'] ? 'รหัสไปรษณีย์ ' . $loc['postal_code'] : ''); ?></p>
        </div>
<?php
require_once __DIR__ . '/../includes/api_guard.php';
    endforeach;

} catch (PDOException $e) {
    echo '<div class="list-group-item text-center text-danger p-3">ไม่สามารถโหลดข้อมูลได้: ' . $e->getMessage() . '</div>';
}
?>