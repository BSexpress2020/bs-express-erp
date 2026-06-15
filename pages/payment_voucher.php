<?php
require_once __DIR__ . '/../includes/functions.php';
requireLogin();
$page_title = "ใบสำคัญจ่าย";

$search_term = $_GET['search'] ?? '';

try {
    $db = new PDO('sqlite:' . DB_PATH);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $sql = "SELECT * FROM payment_vouchers";
    if (!empty($search_term)) {
        $sql .= " WHERE pv_code LIKE :search OR payee_name LIKE :search OR remark LIKE :search";
    }
    $sql .= " ORDER BY date DESC, id DESC";
    
    $stmt = $db->prepare($sql);
    if (!empty($search_term)) {
        $stmt->bindValue(':search', '%' . $search_term . '%', PDO::PARAM_STR);
    }
    $stmt->execute();
    $payment_vouchers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $items_stmt = $db->query("SELECT * FROM payment_voucher_items ORDER BY id ASC");
    $all_items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);
    $voucher_items = [];
    foreach ($all_items as $item) {
        $voucher_items[$item['voucher_id']][] = $item;
    }
} catch (Exception $e) {
    $payment_vouchers = [];
    $voucher_items = [];
    $_SESSION['form_error_pv'] = "เกิดข้อผิดพลาดในการเชื่อมต่อฐานข้อมูล: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบบัญชี</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-pusher" id="mainContentPusher">
        <div class="main-content-wrapper">
            <main class="container-fluid mt-4">
                <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2"><i class="fas fa-money-check-alt"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <button type="button" class="btn btn-success" id="addPVBtn">
                            <i class="fas fa-plus"></i> เพิ่มใบสำคัญจ่าย
                        </button>
                    </div>
                </div>

                <?php if (!empty($_SESSION['form_message_pv'])): ?>
                    <div class="alert alert-success"><?php echo $_SESSION['form_message_pv']; unset($_SESSION['form_message_pv']); ?></div>
                <?php endif; ?>
                <?php if (!empty($_SESSION['form_error_pv'])): ?>
                    <div class="alert alert-danger"><?php echo $_SESSION['form_error_pv']; unset($_SESSION['form_error_pv']); ?></div>
                <?php endif; ?>

                <div class="card mb-3">
                    <div class="card-body">
                        <form method="GET" class="row g-2 align-items-end">
                            <div class="col-md-10">
                                <label for="search" class="form-label">ค้นหา</label>
                                <input type="search" name="search" id="search" class="form-control" placeholder="ค้นหาจากเลขที่ใบสำคัญจ่าย, ผู้รับเงิน, หมายเหตุ..." value="<?php echo htmlspecialchars($search_term); ?>">
                            </div>
                            <div class="col-md-2 d-grid">
                                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> ค้นหา</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>ID</th>
                                        <th>เลขที่ใบสำคัญจ่าย</th>
                                        <th>วันที่</th>
                                        <th>ผู้รับเงิน</th>
                                        <th class="text-end">จำนวนเงิน</th>
                                        <th>สถานะ</th>
                                        <th class="text-center">ดำเนินการ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($payment_vouchers)): ?>
                                        <tr><td colspan="7" class="text-center p-4">ไม่มีข้อมูลใบสำคัญจ่าย<?php echo !empty($search_term) ? 'ที่ตรงกับคำค้นหา' : ''; ?></td></tr>
                                    <?php else: ?>
                                        <?php foreach ($payment_vouchers as $pv): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($pv['id']); ?></td>
                                                <td><?php echo htmlspecialchars($pv['pv_code']); ?></td>
                                                <td><?php echo htmlspecialchars(date_format(date_create($pv['date']), 'd/m/Y')); ?></td>
                                                <td><?php echo htmlspecialchars($pv['payee_name']); ?></td>
                                                <td class="text-end"><?php echo number_format($pv['total'], 2); ?></td>
                                                <td><span class="badge bg-<?php echo $pv['status']==='อนุมัติแล้ว'?'success':($pv['status']==='ยกเลิก'?'danger':'secondary'); ?>"><?php echo htmlspecialchars($pv['status']); ?></span></td>
                                                <td class="actions text-nowrap text-center">
                                                    <button type="button" class="btn btn-sm btn-info btn-view" data-idx="<?php echo $pv['id']; ?>" title="ดูรายละเอียด"><i class="fas fa-eye"></i></button>
                                                    <button type="button" class="btn btn-sm btn-warning btn-edit" data-idx="<?php echo $pv['id']; ?>" title="แก้ไข"><i class="fas fa-edit"></i></button>
                                                    <button type="button" class="btn btn-sm btn-danger btn-delete" data-idx="<?php echo $pv['id']; ?>" title="ลบ"><i class="fas fa-trash"></i></button>
                                                    <a href="../api/generate_pv_pdf.php?id=<?php echo $pv['id']; ?>" target="_blank" class="btn btn-sm btn-secondary" title="พิมพ์ใบสำคัญจ่าย (PDF)">
                                                        <i class="fas fa-print"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
            
            <div class="modal fade" id="pvDetailModal" tabindex="-1" aria-labelledby="pvDetailModalLabel" aria-hidden="true">
              <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                  <div class="modal-header">
                    <h5 class="modal-title" id="pvDetailModalLabel"><i class="fas fa-eye"></i> รายละเอียดใบสำคัญจ่าย</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                  </div>
                  <div class="modal-body" id="pvDetailBody">
                  </div>
                </div>
              </div>
            </div>

            <div class="modal fade" id="pvPrintModal" tabindex="-1" aria-labelledby="pvPrintModalLabel" aria-hidden="true">
              <div class="modal-dialog modal-xl modal-dialog-centered">
                <div class="modal-content">
                  <div class="modal-header">
                    <h5 class="modal-title" id="pvPrintModalLabel"><i class="fas fa-print"></i> พิมพ์ใบสำคัญจ่าย</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                  </div>
                  <div class="modal-body" id="pvPrintBody" style="background:#fff;">
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button>
                    <button type="button" class="btn btn-primary" id="btnPrintPV"><i class="fas fa-print"></i> พิมพ์</button>
                  </div>
                </div>
              </div>
            </div>

        </div>
    </div>

<div class="modal fade" id="paymentVoucherModal" tabindex="-1" aria-labelledby="paymentVoucherModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">
      <form id="paymentVoucherForm" autocomplete="off">
        <div class="modal-header">
          <h5 class="modal-title" id="paymentVoucherModalLabel"><i class="fas fa-money-check-alt"></i> <span id="modalTitle">เพิ่มใบสำคัญจ่าย</span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label for="pv_code" class="form-label">เลขที่ใบสำคัญจ่าย <span class="text-danger">*</span></label>
              <!-- [แก้ไข] เพิ่ม readonly เพื่อป้องกันการแก้ไข -->
              <input type="text" class="form-control" id="pv_code" name="pv_code" required readonly>
            </div>
            <div class="col-md-6">
              <label for="pv_date" class="form-label">วันที่ <span class="text-danger">*</span></label>
              <input type="date" class="form-control" id="pv_date" name="pv_date" required>
            </div>
            <div class="col-md-8">
              <label for="payee" class="form-label">ผู้รับเงิน <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="payee" name="payee" required>
            </div>
            <div class="col-md-4">
              <label for="payee_idcard" class="form-label">เลขบัตรประชาชน</label>
              <input type="text" class="form-control" id="payee_idcard" name="payee_idcard">
            </div>
            <div class="col-md-12">
              <label for="payee_address" class="form-label">ที่อยู่ผู้รับเงิน</label>
              <input type="text" class="form-control" id="payee_address" name="payee_address">
            </div>
            <div class="col-md-12">
              <label for="remark" class="form-label">หมายเหตุ</label>
              <textarea class="form-control" id="remark" name="remark" rows="2"></textarea>
            </div>
            <div class="col-md-12">
              <label class="form-label">รายการจ่ายย่อย <span class="text-danger">*</span></label>
              <div class="table-responsive">
                <table class="table table-bordered" id="itemsTable">
                    <thead class="table-light">
                    <tr>
                        <th style="width: 120px;">จำนวน</th>
                        <th>รายละเอียด</th>
                        <th style="width: 150px;">หน่วยละ</th>
                        <th style="width: 150px;">จำนวนเงิน</th>
                        <th style="width: 50px;"></th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                    <tfoot>
                        <tr class="table-light">
                            <td colspan="3" class="text-end fw-bold">ยอดรวมสุทธิ</td>
                            <td id="grandTotalCell" class="text-end fw-bold">0.00</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
              </div>
              <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="addItemRow"><i class="fas fa-plus"></i> เพิ่มรายการ</button>
            </div>
            <div class="col-md-6">
              <label for="status" class="form-label">สถานะ</label>
              <select class="form-select" id="status" name="status">
                <option value="รอตรวจสอบ">รอตรวจสอบ</option>
                <option value="อนุมัติแล้ว">อนุมัติแล้ว</option>
                <option value="ยกเลิก">ยกเลิก</option>
              </select>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <input type="hidden" id="pv_id" name="pv_id">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
          <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> บันทึก</button>
        </div>
      </form>
    </div>
  </div>
</div>

            <?php include __DIR__ . '/../includes/_footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.js"></script>
<script>
const paymentVouchers = <?php echo json_encode($payment_vouchers); ?>;
const voucherItems = <?php echo json_encode($voucher_items); ?>;
const paymentVoucherModal = new bootstrap.Modal(document.getElementById('paymentVoucherModal'));

// --- [แก้ไข] โค้ดส่วนที่จัดการปุ่ม "เพิ่มใบสำคัญจ่าย" ---
document.getElementById('addPVBtn').addEventListener('click', function() {
    const btn = this;
    // แสดงสถานะกำลังโหลดบนปุ่มเพื่อ UX ที่ดี
    btn.disabled = true;
    btn.innerHTML = `<i class="fas fa-spinner fa-spin"></i> กำลังสร้างเลขที่...`;

    // เรียก API เพื่อขอเลขที่เอกสารใหม่
    fetch('../api/get_next_pv_code.php')
        .then(res => {
            if (!res.ok) {
                throw new Error('Network response was not ok');
            }
            return res.json();
        })
        .then(data => {
            if (data.success) {
                const form = document.getElementById('paymentVoucherForm');
                form.reset();
                document.getElementById('pv_id').value = '';
                
                // --- ตั้งค่าฟอร์มด้วยข้อมูลใหม่ ---
                document.getElementById('pv_code').value = data.next_pv_code; // ใส่เลขที่เอกสารอัตโนมัติ
                document.getElementById('pv_date').valueAsDate = new Date(); 
                setItemRows([]); // ล้างตารางรายการ
                
                document.getElementById('modalTitle').textContent = 'เพิ่มใบสำคัญจ่าย';
                paymentVoucherModal.show();
            } else {
                alert('ไม่สามารถสร้างเลขที่ใบสำคัญจ่ายได้: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error fetching next PV code:', error);
            alert('เกิดข้อผิดพลาดในการเชื่อมต่อกับเซิร์ฟเวอร์เพื่อขอเลขที่เอกสาร');
        })
        .finally(() => {
            // คืนค่าปุ่มกลับเป็นปกติ ไม่ว่าจะสำเร็จหรือล้มเหลว
            btn.disabled = false;
            btn.innerHTML = `<i class="fas fa-plus"></i> เพิ่มใบสำคัญจ่าย`;
        });
});

function updateGrandTotal() {
    let total = 0;
    document.querySelectorAll('#itemsTable tbody tr').forEach(tr => {
        const itemTotalInput = tr.querySelector('.item-total');
        total += parseFloat(itemTotalInput.value) || 0;
    });
    document.getElementById('grandTotalCell').textContent = total.toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function addItemRow(item = { qty: 1, description: '', unit_price: '', total: '' }) {
    const tbody = document.querySelector('#itemsTable tbody');
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td><input type="number" class="form-control form-control-sm item-qty" value="${item.qty}" min="1" required></td>
        <td><input type="text" class="form-control form-control-sm item-desc" value="${item.description}" required></td>
        <td><input type="number" class="form-control form-control-sm item-unit" value="${item.unit_price}" step="0.01" min="0" required></td>
        <td><input type="number" class="form-control form-control-sm item-total" value="${item.total}" step="0.01" readonly required></td>
        <td class="text-center"><button type="button" class="btn btn-sm btn-danger btn-remove-item"><i class="fas fa-trash"></i></button></td>
    `;
    tbody.appendChild(tr);

    const qtyInput = tr.querySelector('.item-qty');
    const unitInput = tr.querySelector('.item-unit');
    const totalInput = tr.querySelector('.item-total');

    function calculateRowTotal() {
        const qty = parseFloat(qtyInput.value) || 0;
        const unitPrice = parseFloat(unitInput.value) || 0;
        const rowTotal = qty * unitPrice;
        totalInput.value = rowTotal.toFixed(2);
        updateGrandTotal();
    }

    qtyInput.addEventListener('input', calculateRowTotal);
    unitInput.addEventListener('input', calculateRowTotal);
    
    if(item.unit_price) {
      calculateRowTotal();
    }

    tr.querySelector('.btn-remove-item').onclick = function() {
        tr.remove();
        updateGrandTotal();
    };
}

document.getElementById('addItemRow').addEventListener('click', () => {
    addItemRow();
});

function setItemRows(items) {
    const tbody = document.querySelector('#itemsTable tbody');
    tbody.innerHTML = '';
    if (items && items.length > 0) {
        items.forEach(it => addItemRow(it));
    }
    updateGrandTotal();
}

document.querySelectorAll('.btn-edit').forEach(btn => {
    btn.addEventListener('click', function() {
        const idx = parseInt(btn.dataset.idx);
        const pv = paymentVouchers.find(x => x.id == idx);
        if (!pv) return;
        
        document.getElementById('pv_id').value = pv.id;
        document.getElementById('pv_code').value = pv.pv_code;
        document.getElementById('pv_date').value = pv.date;
        document.getElementById('payee').value = pv.payee_name;
        document.getElementById('payee_idcard').value = pv.payee_idcard || '';
        document.getElementById('payee_address').value = pv.payee_address || '';
        document.getElementById('remark').value = pv.remark || '';
        document.getElementById('status').value = pv.status;
        
        setItemRows(voucherItems[pv.id]);
        
        document.getElementById('modalTitle').textContent = 'แก้ไขใบสำคัญจ่าย';
        paymentVoucherModal.show();
    });
});

document.getElementById('paymentVoucherForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const items = Array.from(document.querySelectorAll('#itemsTable tbody tr'));
    if (items.length === 0) {
        alert('กรุณาเพิ่มรายการจ่ายอย่างน้อย 1 รายการ');
        return;
    }

    const formData = new FormData(this);
    const itemData = items.map(tr => ({
        qty: tr.querySelector('.item-qty').value,
        description: tr.querySelector('.item-desc').value,
        unit_price: tr.querySelector('.item-unit').value
    }));
    formData.append('items', JSON.stringify(itemData));

    fetch('../api/payment_voucher_save.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(resp => {
            if (resp.success) {
                location.reload();
            } else {
                alert(resp.message || 'เกิดข้อผิดพลาดในการบันทึกข้อมูล');
            }
        })
        .catch(() => alert('เกิดข้อผิดพลาดในการเชื่อมต่อ'));
});

document.querySelectorAll('.btn-delete').forEach(btn => {
    btn.addEventListener('click', function() {
        if (confirm('ยืนยันการลบใบสำคัญจ่ายนี้? ข้อมูลที่เกี่ยวข้องทั้งหมดจะถูกลบออก')) {
            const idx = parseInt(btn.dataset.idx);
            fetch(`../api/payment_voucher_delete.php?id=${idx}`)
              .then(res => res.json())
              .then(resp => {
                  if (resp.success) {
                      location.reload();
                  } else {
                      alert(resp.message || 'ลบไม่สำเร็จ');
                  }
              })
              .catch(() => alert('เกิดข้อผิดพลาดในการเชื่อมต่อ'));
        }
    });
});

const pvDetailModal = new bootstrap.Modal(document.getElementById('pvDetailModal'));
document.querySelectorAll('.btn-view').forEach(function(btn){
  btn.addEventListener('click', function(){
    const idx = parseInt(btn.getAttribute('data-idx'));
    const pv = paymentVouchers.find(x => x.id == idx);
    if(!pv) return;
    let html = `
        <dl class="row">
            <dt class="col-sm-3">เลขที่ใบสำคัญจ่าย</dt><dd class="col-sm-9">${pv.pv_code}</dd>
            <dt class="col-sm-3">วันที่</dt><dd class="col-sm-9">${new Date(pv.date).toLocaleDateString('th-TH')}</dd>
            <dt class="col-sm-3">ผู้รับเงิน</dt><dd class="col-sm-9">${pv.payee_name}</dd>
            <dt class="col-sm-3">ที่อยู่</dt><dd class="col-sm-9">${pv.payee_address || '-'}</dd>
            <dt class="col-sm-3">เลขบัตรประชาชน</dt><dd class="col-sm-9">${pv.payee_idcard || '-'}</dd>
            <dt class="col-sm-3">สถานะ</dt><dd class="col-sm-9">${pv.status}</dd>
            <dt class="col-sm-3">หมายเหตุ</dt><dd class="col-sm-9">${pv.remark || '-'}</dd>
            <dt class="col-sm-3">ยอดรวม</dt><dd class="col-sm-9">${parseFloat(pv.total).toLocaleString('th-TH', {minimumFractionDigits: 2})} บาท</dd>
        </dl>
        <hr>
        <h5>รายการจ่าย</h5>
    `;

    const items = voucherItems[pv.id] || [];
    if(items.length > 0) {
      html += `<table class='table table-bordered table-sm'><thead><tr><th>จำนวน</th><th>รายละเอียด</th><th class="text-end">หน่วยละ</th><th class="text-end">จำนวนเงิน</th></tr></thead><tbody>`;
      items.forEach(it => {
        html += `<tr>
            <td class="text-center">${it.qty}</td>
            <td>${it.description}</td>
            <td class="text-end">${parseFloat(it.unit_price).toLocaleString('th-TH', {minimumFractionDigits: 2})}</td>
            <td class="text-end">${parseFloat(it.total).toLocaleString('th-TH', {minimumFractionDigits: 2})}</td>
        </tr>`;
      });
      html += `</tbody></table>`;
    } else {
        html += '<p>ไม่มีรายการจ่าย</p>';
    }
    document.getElementById('pvDetailBody').innerHTML = html;
    pvDetailModal.show();
  });
});
</script>
</body>
</html>