<?php
date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$currentUser = getCurrentUser();
$customerManager = $currentUser['managers']['customer'];

// --- 1. ตรวจสอบโหมด (Add/Edit) และดึงข้อมูล ---
$customer_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$is_edit_mode = $customer_id > 0;
$customer = null;
$locations = [];

if ($is_edit_mode) {
    $customerData = $customerManager->getCustomerWithLocations($customer_id);
    if ($customerData) {
        $customer = $customerData;
        $locations = $customerData['locations'] ?? [];
        $page_title = "แก้ไขข้อมูลลูกค้า: " . htmlspecialchars($customer['branch_name']);
    } else {
        // ถ้าไม่พบลูกค้า ให้ redirect หรือแสดงข้อผิดพลาด
        $_SESSION['form_error_customer'] = "ไม่พบข้อมูลลูกค้า ID: {$customer_id}";
        redirect(BASE_URL . 'pages/customers.php'); // สมมติว่ามีหน้ารายชื่อลูกค้า
    }
} else {
    $page_title = "เพิ่มลูกค้าใหม่";
}

// --- 2. ดึงข้อมูลสำหรับ Dropdowns ---
try {
    $pdo = Database::getInstance()->getConnection();
    $stmt = $pdo->query("SELECT DISTINCT customer_group FROM customers WHERE customer_group IS NOT NULL AND customer_group != '' ORDER BY customer_group");
    $customerGroups = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $customerGroups = [];
}

// --- 3. จัดการข้อความแจ้งเตือน (Alerts) ---
$form_error = $_SESSION['form_error_customer'] ?? '';
$form_success = $_SESSION['form_success_customer'] ?? '';
unset($_SESSION['form_error_customer'], $_SESSION['form_success_customer']);

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบจัดการ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>css/style.php" rel="stylesheet">
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">

            <form action="<?php echo BASE_URL; ?>actions/save_customer.php" method="POST">
                <input type="hidden" name="customer_id" value="<?php echo $customer_id; ?>">
                <?php // CSRF Token for security if you have it ?>
                
                <!-- Header -->
                <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2"><i class="fas fa-user-edit"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                    <div>
                        <a href="<?php echo $is_edit_mode ? (BASE_URL . 'pages/customer_details.php?id=' . $customer_id) : (BASE_URL . 'pages/customers.php'); ?>" class="btn btn-outline-secondary">
                            <i class="fas fa-times"></i> ยกเลิก
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> บันทึกข้อมูล
                        </button>
                    </div>
                </div>

                <?php if ($form_error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($form_error); ?></div>
                <?php endif; ?>
                <?php if ($form_success): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($form_success); ?></div>
                <?php endif; ?>

                <!-- Main Content Grid -->
                <div class="row">
                    <!-- Left Column: Main Details -->
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><i class="fas fa-id-card"></i> ข้อมูลหลักลูกค้า</div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-8 mb-3">
                                        <label for="branch_name" class="form-label">ชื่อสาขา/ลูกค้า <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="branch_name" name="branch_name" value="<?php echo htmlspecialchars($customer['branch_name'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label for="branch_code" class="form-label">รหัสสาขา</label>
                                        <input type="text" class="form-control" id="branch_code" name="branch_code" value="<?php echo htmlspecialchars($customer['branch_code'] ?? ''); ?>">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="customer_group" class="form-label">กลุ่มลูกค้า</label>
                                    <select class="form-select" id="customer_group" name="customer_group">
                                        <option value="">-- กรุณาเลือก --</option>
                                        <?php foreach($customerGroups as $group): ?>
                                            <option value="<?php echo htmlspecialchars($group); ?>" <?php echo (($customer['customer_group'] ?? '') == $group) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($group); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="contact_name" class="form-label">ผู้ติดต่อหลัก</label>
                                        <input type="text" class="form-control" id="contact_name" name="contact_name" value="<?php echo htmlspecialchars($customer['contact_name'] ?? ''); ?>">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="phone" class="form-label">เบอร์โทรหลัก</label>
                                        <input type="tel" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($customer['phone'] ?? ''); ?>">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="email" class="form-label">อีเมล</label>
                                    <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($customer['email'] ?? ''); ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="caretaker" class="form-label">ผู้ดูแล</label>
                                    <input type="text" class="form-control" id="caretaker" name="caretaker" value="<?php echo htmlspecialchars($customer['caretaker'] ?? $currentUser['full_name']); ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Locations -->
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-map-marker-alt"></i> ที่อยู่สำหรับเข้ารับพัสดุ</span>
                                <?php if ($is_edit_mode): ?>
                                    <button type="button" class="btn btn-sm btn-success" id="addLocationBtn">
                                        <i class="fas fa-plus"></i> เพิ่มที่อยู่ใหม่
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted small">บันทึกข้อมูลหลักก่อนเพื่อเพิ่มที่อยู่</span>
                                <?php endif; ?>
                            </div>
                            <div class="list-group list-group-flush" id="locationsList">
                                <?php if ($is_edit_mode && !empty($locations)): ?>
                                    <?php foreach ($locations as $loc): ?>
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
                                    <?php endforeach; ?>
                                <?php elseif ($is_edit_mode): ?>
                                    <div class="list-group-item text-center text-muted p-3" id="no-locations-msg">ยังไม่มีที่อยู่</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </main>
    </div>

    <!-- Location Modal -->
    <div class="modal fade" id="locationModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form id="locationForm">
                    <div class="modal-header">
                        <h5 class="modal-title" id="locationModalLabel"></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="location_id" id="location_id">
                        <input type="hidden" name="customer_id" value="<?php echo $customer_id; ?>">
                        
                        <div class="mb-3">
                            <label for="location_name" class="form-label">ชื่อเรียกที่อยู่ (เช่น โกดัง, ออฟฟิศ)</label>
                            <input type="text" class="form-control" id="location_name" name="location_name">
                        </div>
                        <div class="mb-3">
                            <label for="address" class="form-label">ที่อยู่ <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="address" name="address" rows="3" required></textarea>
                        </div>
                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <label for="province" class="form-label">จังหวัด</label>
                                <select class="form-control" id="province" name="province">
                                    <option value="">-- เลือกจังหวัด --</option>
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="district" class="form-label">อำเภอ</label>
                                <select class="form-control" id="district" name="district">
                                    <option value="">-- เลือกอำเภอ --</option>
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="subdistrict" class="form-label">ตำบล</label>
                                <select class="form-control" id="subdistrict" name="subdistrict">
                                    <option value="">-- เลือกตำบล --</option>
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="postal_code" class="form-label">รหัสไปรษณีย์</label>
                                <input type="text" class="form-control" id="postal_code" name="postal_code" readonly>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="location_contact_name" class="form-label">ผู้ติดต่อ ณ จุดนี้</label>
                                <input type="text" class="form-control" id="location_contact_name" name="location_contact_name">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="location_phone" class="form-label">เบอร์โทรติดต่อ</label>
                                <input type="tel" class="form-control" id="location_phone" name="location_phone">
                            </div>
                        </div>
                         <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="coordinates" class="form-label">พิกัด (Lat, Lng)</label>
                                <input type="text" class="form-control" id="coordinates" name="coordinates">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="location_link" class="form-label">ลิงก์ Google Maps</label>
                                <input type="url" class="form-control" id="location_link" name="location_link">
                            </div>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="is_primary" name="is_primary">
                            <label class="form-check-label" for="is_primary">
                                ตั้งเป็นที่อยู่หลัก
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" class="btn btn-primary" id="saveLocationBtn">บันทึก</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

<script>
$(document).ready(function() {
    toastr.options = { "positionClass": "toast-top-right", "progressBar": true };
    const locationModal = new bootstrap.Modal(document.getElementById('locationModal'));

    // Load provinces on page load
    loadProvinces();

    // Event listeners for cascading dropdowns
    $('#province').on('change', function() {
        const province = $(this).val();
        loadDistricts(province);
        $('#district').html('<option value="">-- เลือกอำเภอ --</option>');
        $('#subdistrict').html('<option value="">-- เลือกตำบล --</option>');
        $('#postal_code').val('');
    });

    $('#district').on('change', function() {
        const district = $(this).val();
        loadSubdistricts(district);
        $('#subdistrict').html('<option value="">-- เลือกตำบล --</option>');
        $('#postal_code').val('');
    });

    $('#subdistrict').on('change', function() {
        const selectedOption = $(this).find('option:selected');
        $('#postal_code').val(selectedOption.data('postal') || '');
    });

    // --- Add Location ---
    $('#addLocationBtn').on('click', function() {
        $('#locationModalLabel').text('เพิ่มที่อยู่ใหม่');
        $('#locationForm')[0].reset();
        $('#location_id').val('');
        $('#province').html('<option value="">-- เลือกจังหวัด --</option>');
        $('#district').html('<option value="">-- เลือกอำเภอ --</option>');
        $('#subdistrict').html('<option value="">-- เลือกตำบล --</option>');
        $('#postal_code').val('');
        loadProvinces();
        locationModal.show();
    });

    // --- Edit Location ---
    $('#locationsList').on('click', '.edit-location-btn', function() {
        const locationId = $(this).data('id');
        
        // Use AJAX to get location data
        $.ajax({
            url: `<?php echo BASE_URL; ?>api/get_location.php?id=${locationId}`,
            method: 'GET',
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    const loc = response.data;
                    $('#locationModalLabel').text('แก้ไขที่อยู่');
                    $('#location_id').val(loc.id);
                    $('#location_name').val(loc.location_name);
                    $('#address').val(loc.address);
                    $('#subdistrict').val(loc.subdistrict);
                    $('#district').val(loc.district);
                    $('#province').val(loc.province);
                    $('#postal_code').val(loc.postal_code);
                    $('#location_contact_name').val(loc.location_contact_name);
                    $('#location_phone').val(loc.location_phone);
                    $('#coordinates').val(loc.coordinates);
                    $('#location_link').val(loc.location_link);
                    $('#is_primary').prop('checked', loc.is_primary == 1);
                    // Populate address fields
                    $('#province').val(loc.province);
                    $('#district').val(loc.district);
                    $('#subdistrict').val(loc.subdistrict);
                    $('#postal_code').val(loc.postal_code);
                    // Load options
                    loadProvinces();
                    if (loc.province) loadDistricts(loc.province);
                    if (loc.district) loadSubdistricts(loc.district);
                    locationModal.show();
                } else {
                    toastr.error(response.error || 'ไม่สามารถดึงข้อมูลที่อยู่ได้');
                }
            },
            error: function() {
                toastr.error('เกิดข้อผิดพลาดในการเชื่อมต่อ');
            }
        });
    });

    // --- Save Location (Add/Edit) ---
    $('#locationForm').on('submit', function(e) {
        e.preventDefault();
        const formData = $(this).serialize();
        
        $.ajax({
            url: '<?php echo BASE_URL; ?>api/save_location.php',
            method: 'POST',
            data: formData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    toastr.success('บันทึกข้อมูลที่อยู่สำเร็จ');
                    locationModal.hide();
                    // Reload locations list to show changes
                    reloadLocations();
                } else {
                    toastr.error(response.error || 'ไม่สามารถบันทึกข้อมูลได้');
                }
            },
            error: function() {
                toastr.error('เกิดข้อผิดพลาดในการเชื่อมต่อ');
            }
        });
    });

    // --- Delete Location ---
    $('#locationsList').on('click', '.delete-location-btn', function() {
        if (!confirm('คุณแน่ใจหรือไม่ว่าต้องการลบที่อยู่นี้?')) {
            return;
        }
        
        const locationId = $(this).data('id');
        const listItem = $(this).closest('.list-group-item');

        $.ajax({
            url: '<?php echo BASE_URL; ?>api/delete_location.php',
            method: 'POST',
            data: { id: locationId },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    toastr.info('ลบที่อยู่เรียบร้อยแล้ว');
                    listItem.fadeOut(300, function() { $(this).remove(); });
                } else {
                    toastr.error(response.error || 'ไม่สามารถลบข้อมูลได้');
                }
            },
            error: function() {
                toastr.error('เกิดข้อผิดพลาดในการเชื่อมต่อ');
            }
        });
    });

    // Function to reload the locations list via AJAX
    function reloadLocations() {
        const customerId = <?php echo $customer_id; ?>;
        if (!customerId) return;

        $('#locationsList').html('<div class="list-group-item text-center p-3"><div class="spinner-border spinner-border-sm"></div></div>');

        $.ajax({
            url: `<?php echo BASE_URL; ?>api/get_locations_for_customer.php?customer_id=${customerId}`,
            method: 'GET',
            dataType: 'html',
            success: function(html) {
                $('#locationsList').html(html);
                if(!html.trim()){
                    $('#locationsList').html('<div class="list-group-item text-center text-muted p-3" id="no-locations-msg">ยังไม่มีที่อยู่</div>');
                }
            },
            error: function() {
                 $('#locationsList').html('<div class="list-group-item text-center text-danger p-3">ไม่สามารถโหลดข้อมูลได้</div>');
            }
        });
    }
});
</script>

<script>
function loadProvinces() {
    const select = document.getElementById('province');
    if (!select) return;
    fetch('<?php echo BASE_URL; ?>api/get_provinces.php')
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                select.innerHTML = '<option value="">-- เลือกจังหวัด --</option>';
                data.data.forEach(prov => {
                    const option = document.createElement('option');
                    option.value = prov.name;
                    option.textContent = prov.name;
                    select.appendChild(option);
                });
            }
        });
}

function loadDistricts(province) {
    if (!province) return;
    const select = document.getElementById('district');
    fetch(`<?php echo BASE_URL; ?>api/get_districts.php?province=${encodeURIComponent(province)}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                select.innerHTML = '<option value="">-- เลือกอำเภอ --</option>';
                data.data.forEach(dist => {
                    const option = document.createElement('option');
                    option.value = dist.name;
                    option.textContent = dist.name;
                    select.appendChild(option);
                });
            }
        });
}

function loadSubdistricts(district) {
    if (!district) return;
    const select = document.getElementById('subdistrict');
    fetch(`<?php echo BASE_URL; ?>api/get_subdistricts.php?district=${encodeURIComponent(district)}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                select.innerHTML = '<option value="">-- เลือกตำบล --</option>';
                data.data.forEach(sub => {
                    const option = document.createElement('option');
                    option.value = sub.name;
                    option.textContent = sub.name;
                    option.dataset.postal = sub.postal_code || '';
                    select.appendChild(option);
                });
            }
        });
}
</script>

</body>
</html>
