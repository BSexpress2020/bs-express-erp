<?php
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$page_title = 'รายการซื้อประกันสินค้า';
$search = $_GET['search'] ?? '';
try {
    $db = getPDO();
    $sql = "SELECT * FROM insurance_purchases";
    if (!empty($search)) {
        $sql .= " WHERE ins_code LIKE :s OR customer_name LIKE :s OR parcel_number LIKE :s";
    }
    $sql .= " ORDER BY date DESC, id DESC";
    $stmt = $db->prepare($sql);
    if (!empty($search)) $stmt->execute([':s' => '%' . $search . '%']); else $stmt->execute();
    $purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $itemsStmt = $db->query('SELECT * FROM insurance_items ORDER BY id ASC');
    $all_items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
    $purchase_items = [];
    foreach ($all_items as $it) $purchase_items[$it['purchase_id']][] = $it;
} catch (Exception $e) {
    $purchases = [];
    $purchase_items = [];
    $_SESSION['form_error_ins'] = 'เกิดข้อผิดพลาดในการเชื่อมต่อฐานข้อมูล: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-pusher" id="mainContentPusher">
        <div class="main-content-wrapper">
            <main class="container-fluid mt-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h1 class="h3"><i class="fas fa-shield-alt"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                    <div>
                        <button id="addInsBtn" class="btn btn-success"><i class="fas fa-plus"></i> เพิ่มรายการซื้อประกัน</button>
                    </div>
                </div>

                <?php if (!empty($_SESSION['form_message_ins'])): ?><div class="alert alert-success"><?php echo $_SESSION['form_message_ins']; unset($_SESSION['form_message_ins']); ?></div><?php endif; ?>
                <?php if (!empty($_SESSION['form_error_ins'])): ?><div class="alert alert-danger"><?php echo $_SESSION['form_error_ins']; unset($_SESSION['form_error_ins']); ?></div><?php endif; ?>

                <div class="card mb-3">
                    <div class="card-body">
                        <form method="GET" class="row g-2 align-items-end">
                            <div class="col-md-10">
                                <label for="search" class="form-label">ค้นหา</label>
                                <input id="search" name="search" class="form-control" placeholder="ค้นหาจากเลขที่เอกสาร, ชื่อลูกค้า, เลขพัสดุ" value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-2 d-grid">
                                <button class="btn btn-primary">ค้นหา</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>ID</th>
                                        <th>เลขที่</th>
                                        <th>วันที่</th>
                                        <th>ลูกค้า</th>
                                        <th class="text-end">จำนวนเงิน</th>
                                        <th>สถานะ</th>
                                        <th class="text-center">ดำเนินการ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php if (empty($purchases)): ?>
                                    <tr><td colspan="7" class="text-center p-4">ไม่มีข้อมูล</td></tr>
                                <?php else: ?>
                                    <?php foreach ($purchases as $p): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($p['id']); ?></td>
                                            <td><?php echo htmlspecialchars($p['ins_code']); ?></td>
                                            <td><?php echo htmlspecialchars(date_format(date_create($p['date']), 'd/m/Y')); ?></td>
                                            <td><?php echo htmlspecialchars($p['customer_name']); ?></td>
                                            <td class="text-end"><?php echo number_format($p['total'], 2); ?></td>
                                            <td><span class="badge bg-<?php echo $p['status']==='อนุมัติแล้ว'?'success':'secondary'; ?>"><?php echo htmlspecialchars($p['status']); ?></span></td>
                                            <td class="text-center">
                                                <a href="<?php echo BASE_URL; ?>pages/insurance_receipt_preview.php?id=<?php echo $p['id']; ?>" class="btn btn-sm btn-info" title="ดูตัวอย่าง"><i class="fas fa-eye"></i></a>
                                                <button class="btn btn-sm btn-warning btn-edit" data-id="<?php echo $p['id']; ?>"><i class="fas fa-edit"></i></button>
                                                <button class="btn btn-sm btn-danger btn-delete" data-id="<?php echo $p['id']; ?>"><i class="fas fa-trash"></i></button>
                                                <button type="button" class="btn btn-sm btn-secondary btn-print-trigger" data-id="<?php echo $p['id']; ?>" title="พิมพ์ PDF"><i class="fas fa-print"></i></button>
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
        </div>
    </div>

    <!-- Modal: Add/Edit -->
    <div class="modal fade" id="insModal" tabindex="-1">
      <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
          <form id="insForm">
            <div class="modal-header"><h5 class="modal-title"><i class="fas fa-shield-alt"></i> <span id="insModalTitle">เพิ่มรายการซื้อประกัน</span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
              <div class="row g-3">
                <div class="col-md-6"><label class="form-label">เลขที่เอกสาร</label><input type="text" id="ins_code" name="ins_code" class="form-control" readonly required></div>
                <div class="col-md-6"><label class="form-label">วันที่</label><input type="date" id="ins_date" name="date" class="form-control" required></div>
                <div class="col-md-6"><label class="form-label">ชื่อลูกค้า</label><input type="text" id="customer_name" name="customer_name" class="form-control" required></div>
                <div class="col-md-6"><label class="form-label">โทรศัพท์</label><input type="text" id="customer_phone" name="customer_phone" class="form-control"></div>
                <div class="col-md-12"><label class="form-label">ที่อยู่</label><input type="text" id="customer_address" name="customer_address" class="form-control"></div>
                <div class="col-md-6"><label class="form-label">เลขพัสดุ</label><input type="text" id="parcel_number" name="parcel_number" class="form-control"></div>
                <div class="col-md-4"><label class="form-label">น้ำหนัก (กก.)</label><input type="number" id="weight" name="weight" class="form-control" step="0.01" placeholder="0.00"></div>
                <div class="col-md-8"><label class="form-label">ประเภทสินค้า</label><select id="product_category" name="product_category" class="form-select"><option value="">- เลือกประเภท -</option><option value="package">กล่อง/พัสดุ</option><option value="furniture">เฟอร์นิเจอร์</option><option value="electronics">อิเล็กทรอนิกส์</option><option value="appliances">เครื่องใช้ไฟฟ้า</option><option value="sports">อุปกรณ์กีฬา</option><option value="other">อื่นๆ</option></select></div>

                <div class="col-md-12">
                  <label class="form-label">รายการ</label>
                  <div class="table-responsive"><table class="table table-bordered" id="insItemsTable"><thead class="table-light"><tr><th style="width:80px">จำนวน</th><th>รายละเอียด</th><th style="width:140px">มูลค่าสินค้า</th><th style="width:120px">อัตรา (%)</th><th style="width:140px">จำนวนเงิน</th><th style="width:50px"></th></tr></thead><tbody></tbody><tfoot><tr><td colspan="4" class="text-end fw-bold">ยอดรวม</td><td id="insGrandTotal" class="text-end fw-bold">0.00</td><td></td></tr></tfoot></table></div>
                  <div class="row g-2">
                    <div class="col-auto">
                      <button type="button" id="addInsItem" class="btn btn-sm btn-outline-primary"><i class="fas fa-plus"></i> เพิ่มรายการ</button>
                    </div>
                    <div class="col-auto">
                      <button type="button" id="autoCalcBtn" class="btn btn-sm btn-info"><i class="fas fa-calculator"></i> คำนวณอัตราอัตโนมัติ</button>
                    </div>
                  </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">วิธีการชำระเงิน</label>
                    <select id="payment_method" name="payment_method" class="form-select">
                        <option value="cash">เงินสด</option>
                        <option value="bank">โอนเงินธนาคาร</option>
                    </select>
                </div>
                <div class="col-md-4"><label class="form-label">สถานะ</label><select id="ins_status" name="status" class="form-select"><option>รอดำเนินการ</option><option>อนุมัติแล้ว</option><option>ยกเลิก</option></select></div>
              </div>
            </div>
            <div class="modal-footer"><input type="hidden" id="ins_id" name="ins_id"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button><button class="btn btn-primary" type="submit"><i class="fas fa-save"></i> บันทึก</button></div>
          </form>
        </div>
      </div>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
        <!-- Modal: Print Options (page root) -->
        <div class="modal fade" id="printModal" tabindex="-1">
            <div class="modal-dialog modal-sm modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header"><h5 class="modal-title">ตัวเลือกการพิมพ์</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="printMode" id="printModeOriginal" value="original" checked>
                            <label class="form-check-label" for="printModeOriginal">พิมพ์ต้นฉบับ (Original)</label>
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="radio" name="printMode" id="printModeBoth" value="both">
                            <label class="form-check-label" for="printModeBoth">พิมพ์ต้นฉบับและสำเนา (Original + Copy)</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="button" id="printConfirmBtn" class="btn btn-primary">พิมพ์</button>
                    </div>
                </div>
            </div>
        </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    const purchases = <?php echo json_encode($purchases); ?>;
    const purchaseItems = <?php echo json_encode($purchase_items); ?>;
    const insModal = new bootstrap.Modal(document.getElementById('insModal'));

    // Pricing table rules from the images
    const pricingRules = {
        'package': [
            { minWeight: 1, maxWeight: 30, rate: 3 },
            { minWeight: 31, maxWeight: 40, rate: 4 },
            { minWeight: 41, maxWeight: 50, rate: 5 },
            { minWeight: 51, maxWeight: 999999, rate: 7 }
        ],
        'furniture': [
            { minWeight: 1, maxWeight: 30, rate: 3 },
            { minWeight: 31, maxWeight: 40, rate: 4 },
            { minWeight: 41, maxWeight: 50, rate: 5 },
            { minWeight: 51, maxWeight: 999999, rate: 7 }
        ],
        'electronics': [
            { minWeight: 1, maxWeight: 30, rate: 3 },
            { minWeight: 31, maxWeight: 40, rate: 4 },
            { minWeight: 41, maxWeight: 50, rate: 5 },
            { minWeight: 51, maxWeight: 999999, rate: 7 }
        ],
        'appliances': [
            { minWeight: 1, maxWeight: 30, rate: 3 },
            { minWeight: 31, maxWeight: 40, rate: 4 },
            { minWeight: 41, maxWeight: 50, rate: 5 },
            { minWeight: 51, maxWeight: 999999, rate: 7 }
        ],
        'sports': [
            { minWeight: 1, maxWeight: 30, rate: 3 },
            { minWeight: 31, maxWeight: 40, rate: 4 },
            { minWeight: 41, maxWeight: 50, rate: 5 },
            { minWeight: 51, maxWeight: 999999, rate: 7 }
        ],
        'other': [
            { minWeight: 1, maxWeight: 30, rate: 3 },
            { minWeight: 31, maxWeight: 40, rate: 4 },
            { minWeight: 41, maxWeight: 50, rate: 5 },
            { minWeight: 51, maxWeight: 999999, rate: 7 }
        ]
    };

    // Get rate based on weight and category
    function getInsuranceRate(weight, category) {
        if (!weight || weight <= 0 || !category) return 0;
        const rules = pricingRules[category] || [];
        const rule = rules.find(r => weight >= r.minWeight && weight <= r.maxWeight);
        return rule ? rule.rate : 0;
    }

    // Auto-calculate declared value based on pricing table
    function autoCalculateInsurance() {
        const weight = parseFloat(document.getElementById('weight').value) || 0;
        const category = document.getElementById('product_category').value;
        
        if (!weight || !category) {
            alert('กรุณากรอกน้ำหนักและเลือกประเภทสินค้าก่อน');
            return;
        }

        const rate = getInsuranceRate(weight, category);
        const rows = Array.from(document.querySelectorAll('#insItemsTable tbody tr'));
        
        if (rows.length === 0) {
            alert('กรุณาเพิ่มรายการอย่างน้อย 1 รายการ');
            return;
        }

        // Auto-fill rate for all items
        rows.forEach(tr => {
            const rateField = tr.querySelector('.it-rate');
            rateField.value = rate.toFixed(2);
            // Trigger calculation
            rateField.dispatchEvent(new Event('input'));
        });

        alert(`โปรแกรมกำหนดอัตราเบี้ยประกัน ${rate}% ตามน้ำหนัก ${weight} กก. และประเภท ${category} แล้ว`);
    }

    document.getElementById('addInsBtn').addEventListener('click', function(){
        const btn = this; btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังสร้างเลขที่...';
        fetch('<?php echo BASE_URL; ?>api/get_next_ins_code.php').then(r=>r.json()).then(data=>{
            if (data.success) {
                document.getElementById('insForm').reset();
                document.getElementById('ins_id').value = '';
                document.getElementById('ins_code').value = data.next_ins_code;
                document.getElementById('ins_date').valueAsDate = new Date();
                setInsItems([]);
                document.getElementById('insModalTitle').textContent = 'เพิ่มรายการซื้อประกัน';
                insModal.show();
            } else alert(data.message || 'ไม่สามารถสร้างเลขที่ได้');
        }).catch(()=>alert('เชื่อมต่อผิดพลาด')).finally(()=>{btn.disabled=false;btn.innerHTML='<i class="fas fa-plus"></i> เพิ่มรายการซื้อประกัน';});
    });

    function updateInsGrandTotal(){
        let total = 0; document.querySelectorAll('#insItemsTable tbody tr').forEach(tr=>{ const t = parseFloat(tr.querySelector('.it-total').value)||0; total += t; });
        document.getElementById('insGrandTotal').textContent = total.toLocaleString('th-TH',{minimumFractionDigits:2});
    }
    function addInsItemRow(item={qty:1,description:'',declared_value:'',rate:''}){
        const tbody = document.querySelector('#insItemsTable tbody'); const tr = document.createElement('tr');
        tr.innerHTML = `<td><input type="number" class="form-control form-control-sm it-qty" value="${item.qty}" min="1"></td><td><input class="form-control form-control-sm it-desc" value="${item.description}"></td><td><input type="number" step="0.01" class="form-control form-control-sm it-decl" value="${item.declared_value}"></td><td><input type="number" step="0.01" class="form-control form-control-sm it-rate" value="${item.rate}"></td><td><input type="number" step="0.01" class="form-control form-control-sm it-total" value="0.00" readonly></td><td class="text-center"><button type="button" class="btn btn-sm btn-danger it-remove"><i class="fas fa-trash"></i></button></td>`;
        tbody.appendChild(tr);
        const qty = tr.querySelector('.it-qty'), decl = tr.querySelector('.it-decl'), rate = tr.querySelector('.it-rate'), tot = tr.querySelector('.it-total');
        function calc(){ const q=parseFloat(qty.value)||0; const d=parseFloat(decl.value)||0; const r=parseFloat(rate.value)||0; const row = d*(r/100)*q; tot.value = row.toFixed(2); updateInsGrandTotal(); }
        qty.addEventListener('input',calc); decl.addEventListener('input',calc); rate.addEventListener('input',calc); calc();
        tr.querySelector('.it-remove').onclick = ()=>{ tr.remove(); updateInsGrandTotal(); };
    }
    document.getElementById('addInsItem').addEventListener('click', ()=> addInsItemRow());
    document.getElementById('autoCalcBtn').addEventListener('click', autoCalculateInsurance);
    function setInsItems(items){ const t=document.querySelector('#insItemsTable tbody'); t.innerHTML=''; if(items && items.length){ items.forEach(it=> addInsItemRow({qty:it.qty,description:it.description,declared_value:it.declared_value,rate:it.rate})); } updateInsGrandTotal(); }

    document.querySelectorAll('.btn-edit').forEach(b=> b.addEventListener('click', function(){ const id=this.dataset.id; const p = purchases.find(x=>x.id==id); if(!p) return; document.getElementById('ins_id').value=p.id; document.getElementById('ins_code').value=p.ins_code; document.getElementById('ins_date').value=p.date; document.getElementById('customer_name').value=p.customer_name; document.getElementById('customer_phone').value=p.customer_phone; document.getElementById('customer_address').value=p.customer_address; document.getElementById('parcel_number').value=p.parcel_number; document.getElementById('weight').value=p.weight||0; document.getElementById('product_category').value=p.product_category||''; document.getElementById('payment_method').value=p.payment_method||'cash'; document.getElementById('ins_status').value=p.status; setInsItems(purchaseItems[p.id]||[]); document.getElementById('insModalTitle').textContent='แก้ไขรายการซื้อประกัน'; insModal.show(); }));

    document.querySelectorAll('.btn-view').forEach(b=> b.addEventListener('click', function(){ const id=this.dataset.id; window.open('<?php echo BASE_URL; ?>api/generate_insurance_pdf.php?id='+id, '_blank'); }));

    // Print button triggers modal to select original or original+copy
    const printModalEl = document.getElementById('printModal');
    let printModal = null;
    if (printModalEl) printModal = new bootstrap.Modal(printModalEl);
    let currentPrintId = null;
    document.querySelectorAll('.btn-print-trigger').forEach(b=> b.addEventListener('click', function(){ console.log('print trigger clicked, id=', this.dataset.id); currentPrintId = this.dataset.id; if (printModal) printModal.show(); else { const url = '<?php echo BASE_URL; ?>api/generate_insurance_pdf.php?id=' + encodeURIComponent(currentPrintId) + '&mode=original'; window.open(url, '_blank'); } }));
    const printConfirmBtn = document.getElementById('printConfirmBtn');
    if (printConfirmBtn) {
        printConfirmBtn.addEventListener('click', function(){
            const modeEl = document.querySelector('input[name="printMode"]:checked');
            const mode = modeEl ? modeEl.value : 'original';
            if (!currentPrintId) { alert('ไม่พบรายการที่จะพิมพ์'); return; }
            const url = '<?php echo BASE_URL; ?>api/generate_insurance_pdf.php?id=' + encodeURIComponent(currentPrintId) + '&mode=' + encodeURIComponent(mode);
            console.log('opening pdf url', url);
            window.open(url, '_blank');
            if (printModal) printModal.hide();
        });
    }

    document.querySelectorAll('.btn-delete').forEach(b=> b.addEventListener('click', function(){ if(!confirm('ยืนยันการลบรายการนี้?')) return; const id=this.dataset.id; fetch('<?php echo BASE_URL; ?>api/insurance_purchase_delete.php?id='+id).then(r=>r.json()).then(j=>{ if(j.success) location.reload(); else alert(j.message||'ลบไม่สำเร็จ') }).catch(()=>alert('เชื่อมต่อผิดพลาด')); }));

    document.getElementById('insForm').addEventListener('submit', function(e){ e.preventDefault(); const rows = Array.from(document.querySelectorAll('#insItemsTable tbody tr')); if(rows.length===0){ alert('กรุณาเพิ่มรายการอย่างน้อย 1 รายการ'); return; } const items = rows.map(tr=>({ qty: tr.querySelector('.it-qty').value, description: tr.querySelector('.it-desc').value, declared_value: tr.querySelector('.it-decl').value, rate: tr.querySelector('.it-rate').value })); const fd = new FormData(this); fd.append('items', JSON.stringify(items)); fd.append('weight', document.getElementById('weight').value); fd.append('product_category', document.getElementById('product_category').value); fd.append('payment_method', document.getElementById('payment_method').value); fetch('<?php echo BASE_URL; ?>api/insurance_purchase_save.php', { method:'POST', body: fd }).then(r=>r.json()).then(j=>{ if(j.success){ location.reload(); } else alert(j.message||'บันทึกไม่สำเร็จ'); }).catch(()=>alert('เชื่อมต่อผิดพลาด')); });
    </script>
</body>
</html>
