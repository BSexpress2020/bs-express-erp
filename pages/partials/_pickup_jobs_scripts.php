<script>
    document.addEventListener('DOMContentLoaded', function () {
        toastr.options = {
            "closeButton": true, "progressBar": true, "positionClass": "toast-top-right",
            "timeOut": "5000", "extendedTimeOut": "1000",
        };

        // NEW FEATURE: Initialize Flatpickr Date Range
        flatpickr("#date_range", {
            mode: "range",
            dateFormat: "Y-m-d",
            altInput: true,
            altFormat: "d/m/Y",
            locale: "th", // ภาษาไทย
            defaultDate: [
                document.getElementById('start_date').value,
                document.getElementById('end_date').value
            ],
            onChange: function(selectedDates, dateStr, instance) {
                // อัปเดตค่าไปยัง hidden input เมื่อมีการเลือกครบ 2 วัน
                if (selectedDates.length === 2) {
                    const startDate = instance.formatDate(selectedDates[0], "Y-m-d");
                    const endDate = instance.formatDate(selectedDates[1], "Y-m-d");
                    document.getElementById('start_date').value = startDate;
                    document.getElementById('end_date').value = endDate;
                } else if (selectedDates.length === 1) {
                    // ถ้ายกเลิกเหลือวันเดียว ให้ถือว่าเริ่มและจบในวันเดียวกัน
                    const singleDate = instance.formatDate(selectedDates[0], "Y-m-d");
                    document.getElementById('start_date').value = singleDate;
                    document.getElementById('end_date').value = singleDate;
                }
            }
        });

        const jobModal = new bootstrap.Modal(document.getElementById('jobModal'), { backdrop: 'static' });
        const viewModal = new bootstrap.Modal(document.getElementById('viewJobModal'));
        const prePrintModal = new bootstrap.Modal(document.getElementById('prePrintModal'));
        const jobForm = document.getElementById('jobForm');
        const saveNewCustomerBtn = document.getElementById('saveNewCustomerBtn');
        const saveMainJobBtn = document.getElementById('submitJobBtn');
        const newCustomerTabBtnContainer = document.getElementById('newCustomerTabBtnContainer');
        let selectedCustomerData = null;

        const selectAllCheckbox = document.getElementById('selectAllCheckbox');
        const bulkActionsCard = document.getElementById('bulkActionsCard');
        const bulkActionForm = document.getElementById('bulkActionForm');
        const bulkActionSelect = document.getElementById('bulkAction');
        const bulkActionValueContainer = document.getElementById('bulkActionValueContainer');
        const selectedCountSpan = document.getElementById('selectedCount');
        const bulkJobIdsInput = document.getElementById('bulkJobIds');
        
        const mainInfoTab = document.getElementById('main-info-tab');
        const newCustomerTab = document.getElementById('new-customer-tab');
        const newCustomerPane = document.getElementById('new-customer-pane');
        const newCustomerInputs = newCustomerPane.querySelectorAll('input, textarea, select');
        const customerSearchInput = document.getElementById('customer_search');

        if (mainInfoTab) {
            mainInfoTab.addEventListener('shown.bs.tab', function () {
                newCustomerInputs.forEach(input => input.disabled = true);
                if (!jobForm.elements.id.value) {
                    customerSearchInput.disabled = false;
                    if (selectedCustomerData && selectedCustomerData.branch_name) {
                        $('#customer_search').val(selectedCustomerData.branch_name);
                    }
                }
            });
        }

        if (newCustomerTab) {
            newCustomerTab.addEventListener('shown.bs.tab', function () {
                newCustomerInputs.forEach(input => input.disabled = false);
                customerSearchInput.disabled = true;
                clearCustomerFields();
                $('#customer_search').val('');
            });
        }

        const newCustomerGroupSelect = document.getElementById('new_customer_group');
        const newBranchCodeInput = document.getElementById('new_branch_code');
        if (newCustomerGroupSelect && newBranchCodeInput) {
            newCustomerGroupSelect.addEventListener('change', function() {
                if (this.value === 'RC งานเข้ารับ') {
                    newBranchCodeInput.value = 'กำลังค้นหารหัส...';
                    newBranchCodeInput.disabled = true;
                    fetch('<?php echo BASE_URL; ?>api/get_next_rc_code.php')
                        .then(response => response.ok ? response.json() : Promise.reject('Network error'))
                        .then(data => {
                            if (data.success) {
                                newBranchCodeInput.value = data.next_code;
                            } else {
                                newBranchCodeInput.value = 'เกิดข้อผิดพลาด';
                                toastr.error(data.error || 'ไม่สามารถสร้างรหัสสาขาได้');
                            }
                        })
                        .catch(error => {
                            newBranchCodeInput.value = 'เกิดข้อผิดพลาด';
                            toastr.error('ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์เพื่อสร้างรหัสได้');
                        })
                        .finally(() => {
                            newBranchCodeInput.disabled = false;
                        });
                } else {
                    newBranchCodeInput.value = '';
                }
            });
        }

        function clearLocationFields() {
            jobForm.elements.contact_name.value = '';
            jobForm.elements.phone.value = '';
            jobForm.elements.address.value = '';
            jobForm.elements.subdistrict.value = '';
            jobForm.elements.district.value = '';
            jobForm.elements.province.value = '';
            jobForm.elements.postal_code.value = '';
            jobForm.elements.location_link.value = '';
            jobForm.elements.coordinates.value = '';
            if (jobForm.elements.location_name_display) {
                jobForm.elements.location_name_display.value = '';
            }
        }

        function clearCustomerFields() {
            jobForm.elements.customer_id.value = '';
            jobForm.elements.branch_name.value = '';
            jobForm.elements.branch_code.value = '';
            jobForm.elements.customer_group.value = '';
            const locationDropdown = jobForm.elements.pickup_location_id;
            locationDropdown.innerHTML = '<option value="">-- กรุณาเลือกสาขาก่อน --</option>';
            locationDropdown.disabled = true;
            selectedCustomerData = null;
            clearLocationFields();
        }
        
        function updateBulkActionUI() {
            const selectedCheckboxes = document.querySelectorAll('.job-checkbox:checked');
            const count = selectedCheckboxes.length;

            if (count > 0) {
                bulkActionsCard.style.display = 'block';
                selectedCountSpan.textContent = `เลือก ${count} รายการ`;
            } else {
                bulkActionsCard.style.display = 'none';
            }

            const totalCheckboxes = document.querySelectorAll('.job-checkbox').length;
            selectAllCheckbox.checked = (count > 0 && count === totalCheckboxes);
        }

        function populateLocationDropdown(locations, selectedLocationId = null) {
            const locationDropdown = jobForm.elements.pickup_location_id;
            locationDropdown.innerHTML = '<option value="">-- กรุณาเลือกจุดเข้ารับ --</option>';
            if (locations && locations.length > 0) {
                locations.forEach(loc => {
                    let addressParts = [loc.address || ''];
                    if (loc.subdistrict) addressParts.push('ตำบล ' + loc.subdistrict);
                    if (loc.district) addressParts.push('อำเภอ ' + loc.district);
                    if (loc.province) addressParts.push('จังหวัด ' + loc.province);
                    if (loc.postal_code) addressParts.push('รหัสไปรษณีย์ ' + loc.postal_code);
                    const fullAddress = addressParts.filter(p => p.trim()).join(', ');
                    const optionText = `${loc.location_name || 'ที่อยู่หลัก'} (${fullAddress.substring(0, 80)}${fullAddress.length > 80 ? '...' : ''})`;
                    locationDropdown.add(new Option(optionText, loc.id));
                });
                locationDropdown.disabled = false;

                if (selectedLocationId && locations.some(l => l.id == selectedLocationId)) {
                    locationDropdown.value = selectedLocationId;
                } else {
                    let locationToSelect = locations.find(l => l.is_primary == 1);
                    if (locationToSelect) {
                        locationDropdown.value = locationToSelect.id;
                    }
                }
                locationDropdown.dispatchEvent(new Event('change'));
            } else {
                locationDropdown.disabled = true;
                locationDropdown.innerHTML = '<option value="">ไม่มีจุดเข้ารับ</option>';
                clearLocationFields();
            }
        }

        function setupModal(mode, data = {}) {
            jobForm.reset();
            clearCustomerFields();
            
            document.getElementById('jobModalLabel').textContent = mode === 'add' ? 'เพิ่มรายการเข้ารับ' : 'แก้ไขรายการเข้ารับ';
            new bootstrap.Tab(document.querySelector('#jobTab button:first-child')).show();
            
            customerSearchInput.disabled = false;
            newCustomerInputs.forEach(input => input.disabled = true);

            if (mode === 'add') {
                if (newCustomerTabBtnContainer) newCustomerTabBtnContainer.style.display = 'block';
            } else {
                if (newCustomerTabBtnContainer) newCustomerTabBtnContainer.style.display = 'none';
            }

            if (mode === 'add') {
                jobForm.elements.job_date.value = '<?php echo htmlspecialchars($filters['start_date']); ?>';
                jobForm.elements.calling_staff_name.value = '';
                jobForm.elements.pickup_location_id.disabled = true; 
            } else if (mode === 'edit') {
                selectedCustomerData = data; 
                jobForm.elements.id.value = data.id || '';
                jobForm.elements.job_date.value = data.job_date || '';
                document.getElementById('customer_search').value = data.branch_name || '';
                document.getElementById('driver_search').value = data.driver_name || '';
                document.getElementById('branch_name').value = data.branch_name || '';
                document.getElementById('driver_name').value = data.driver_name || '';
                jobForm.elements.notes.value = data.notes || '';
                jobForm.elements.total_shipping_cost.value = data.total_shipping_cost || '';
                jobForm.elements.pickup_status.value = data.pickup_status || 'รอเช็ครถเข้ารับ';
                jobForm.elements.payment_status.value = data.payment_status || 'Unchecked';
                jobForm.elements.printed_status.value = data.printed_status || 'รอสร้างใบคุม';
                jobForm.elements.control_sheet_status.value = data.control_sheet_status || 'N/A';
                jobForm.elements.control_number.value = data.control_number || '';
                jobForm.elements.added_orders_count.value = data.added_orders_count || 0;
                jobForm.elements.sequence_point.value = data.sequence_point || '';
                jobForm.elements.call_request_status.value = data.call_request_status || 'No';
                jobForm.elements.calling_staff_name.value = data.calling_staff_name || '';
                populateLocationDropdown(data.locations, data.pickup_location_id);
                jobForm.elements.customer_id.value = data.customer_id || '';
                jobForm.elements.delivery_staff_id.value = data.delivery_staff_id || '';
                jobForm.elements.branch_code.value = data.branch_code || '';
                jobForm.elements.customer_group.value = data.customer_group || '';
                jobForm.elements.driver_nickname.value = data.driver_nickname || '';
            }
        }

        // --- NEW FEATURE 2: สร้างฟังก์ชันแสดงผล Modal Detail (เพิ่ม Google Maps iframe) ---
        function generateJobDetailsHTML(data) {
            const createBadge = (status, type) => {
                let className = 'bg-light text-dark', displayText = status || '-';
                const statusMap = {
                    'pickup': { 'รอเช็ครถเข้ารับ': 'bg-secondary', 'รถเข้ารับแล้ว': 'bg-success', 'ลูกค้าเลื่อนรับ': 'bg-warning text-dark', 'ตัดรอบ': 'bg-primary', 'รถไม่เข้ารับ': 'bg-danger', 'ยกเลิก': 'bg-dark', 'มาส่งเอง': 'bg-info text-dark' },
                    'print': { 'รอสร้างใบคุม': 'bg-secondary', 'สร้างใบคุมแล้ว': 'bg-info text-dark', 'มีรายการเพิ่ม': 'bg-warning text-dark', 'พิมพ์แล้ว': 'bg-success' },
                    'control': { 'N/A': 'bg-light text-dark', 'Pending trip': 'bg-secondary', 'Start trip': 'bg-primary', 'End trip': 'bg-success' },
                    'call': { 'No': 'bg-secondary', 'Called': 'bg-success' }
                };
                if (statusMap[type]) {
                    className = statusMap[type][status] || className;
                    if (type === 'call') {
                        displayText = status === 'No' ? 'ยังไม่เรียก' : (status === 'Called' ? 'เรียกแล้ว' : '-');
                    }
                }
                return `<span class="badge fs-6 ${className}">${displayText}</span>`;
            };

            let extraDetails = '';
            if (data.photo_path) { extraDetails += `<div class='mb-2'><strong>ภาพถ่าย:</strong><br><img src='${data.photo_path}' alt='ภาพถ่าย' style='max-width:100%;max-height:200px;border:1px solid #ccc;border-radius:6px;'></div>`; }
            if (data.amount !== undefined && data.amount !== null) { extraDetails += `<div class='mb-2'><strong>จำนวน:</strong> ${data.amount}</div>`; }
            if (data.total !== undefined && data.total !== null) { extraDetails += `<div class='mb-2'><strong>ยอดเงิน:</strong> ${parseFloat(data.total).toLocaleString('th-TH', {minimumFractionDigits:2})} บาท</div>`; }
            if (data.signature_path) { extraDetails += `<div class='mb-2'><strong>ลายเซ็นลูกค้า:</strong><br><img src='${data.signature_path}' alt='ลายเซ็น' style='max-width:300px;max-height:120px;border:1px solid #ccc;background:#fff;border-radius:6px;'></div>`; }

            let printLogsHtml = '';
            if (data.print_logs && data.print_logs.length > 0) {
                printLogsHtml += '<ul class="list-group">';
                data.print_logs.forEach(log => {
                    const printedAt = new Date(log.printed_at).toLocaleString('th-TH');
                    printLogsHtml += `
                        <li class="list-group-item">
                            <p class="mb-1"><strong>พิมพ์เมื่อ:</strong> ${printedAt} โดย ${log.calling_staff_name || '-'}</p>
                            <small class="text-muted">
                                <strong>ประเภท:</strong> ${log.product_type || '-'} | 
                                <strong>จำนวน:</strong> ${log.quantity || '-'} | 
                                <strong>ค่าส่ง:</strong> ${log.shipping_cost ? parseFloat(log.shipping_cost).toFixed(2) : '0.00'} | 
                                <strong>เบอร์ติดต่อ พขร.:</strong> ${log.driver_contact_phone || '-'}
                            </small>
                        </li>
                    `;
                });
                printLogsHtml += '</ul>';
            } else {
                printLogsHtml += '<p class="text-muted"><em>ยังไม่มีประวัติการพิมพ์</em></p>';
            }

            // เตรียมโค้ด Google Maps Iframe หากมีพิกัด
            let mapHtml = '';
            if (data.coordinates && data.coordinates.includes(',')) {
                const coords = data.coordinates.split(',');
                const lat = coords[0].trim();
                const lng = coords[1].trim();
                mapHtml = `
                    <div class="mt-3 rounded overflow-hidden shadow-sm border">
                        <iframe width="100%" height="250" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" 
                            src="https://maps.google.com/maps?q=${lat},${lng}&hl=th&z=15&output=embed">
                        </iframe>
                    </div>`;
            }

            return `
                <ul class="nav nav-tabs" id="viewJobTab" role="tablist">
                    <li class="nav-item" role="presentation"><button class="nav-link active" id="view-main-tab" data-bs-toggle="tab" data-bs-target="#view-main-pane">ข้อมูลหลัก</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" id="view-status-tab" data-bs-toggle="tab" data-bs-target="#view-status-pane">สถานะและหมายเหตุ</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" id="view-pickup-details-tab" data-bs-toggle="tab" data-bs-target="#view-pickup-details-pane">รายละเอียดเข้ารับ</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" id="view-print-history-tab" data-bs-toggle="tab" data-bs-target="#view-print-history-pane">ประวัติการพิมพ์</button></li>
                </ul>
                <div class="tab-content pt-3" id="viewJobTabContent">
                    <div class="tab-pane fade show active" id="view-main-pane">
                        <div class="row">
                            <div class="col-md-6">
                                <h5><i class="fas fa-building text-primary"></i> ข้อมูลลูกค้า</h5>
                                <p><strong>ชื่อสาขา/ลูกค้า:</strong> ${data.branch_name || '-'}</p>
                                <p><strong>รหัสสาขา:</strong> ${data.branch_code || '-'}</p>
                                <p><strong>กลุ่ม:</strong> ${data.customer_group || '-'}</p>
                            </div>
                            <div class="col-md-6">
                                <h5><i class="fas fa-truck text-info"></i> ข้อมูลพนักงาน</h5>
                                <p><strong>คนขับ:</strong> ${data.driver_name || '-'} (${data.driver_nickname || '-'})</p>
                                <p><strong>วันที่เข้ารับ:</strong> ${data.job_date ? new Date(data.job_date).toLocaleDateString('th-TH', { year: 'numeric', month: 'long', day: 'numeric' }) : '-'}</p>
                            </div>
                        </div>
                        <hr>
                        <h5><i class="fas fa-map-marker-alt text-success"></i> ข้อมูลจุดเข้ารับ</h5>
                        <p><strong>ชื่อจุดเข้ารับ:</strong> ${data.location_name || '<em>(ที่อยู่หลัก)</em>'}</p>
                        <p><strong>ผู้ติดต่อ:</strong> ${data.contact_name || '-'}</p>
                        <p><strong>เบอร์โทร:</strong> ${data.phone || '-'}</p>
                        <p><strong>ที่อยู่:</strong><br>${data.address ? data.address.replace(/\n/g, '<br>') : '<em>ไม่มีข้อมูล</em>'}</p>
                        ${(() => {
                            let addressParts = [];
                            if (data.subdistrict) addressParts.push('ตำบล ' + data.subdistrict);
                            if (data.district) addressParts.push('อำเภอ ' + data.district);
                            if (data.province) addressParts.push('จังหวัด ' + data.province);
                            if (data.postal_code) addressParts.push('รหัสไปรษณีย์ ' + data.postal_code);
                            return addressParts.length > 0 ? `<p><strong>ข้อมูลภูมิศาสตร์:</strong> ${addressParts.join(', ')}</p>` : '';
                        })()}
                        <p>
                            <strong>Location:</strong> 
                            ${data.location_link ? `<a href="${data.location_link}" target="_blank" class="btn btn-sm btn-outline-primary ms-1"><i class="fas fa-map-marked-alt"></i> เปิดในแผนที่</a>` : '-'} 
                            <span class="ms-3"><strong>พิกัด:</strong> ${data.coordinates || '-'}</span>
                        </p>
                        ${mapHtml}
                    </div>
                    <div class="tab-pane fade" id="view-status-pane">
                        <h5><i class="fas fa-tasks text-secondary"></i> สถานะต่างๆ</h5>
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item d-flex justify-content-between align-items-center"><span><i class="fas fa-box-open fa-fw me-2 text-muted"></i>สถานะเข้ารับ</span> ${createBadge(data.pickup_status, 'pickup')}</li>
                            <li class="list-group-item d-flex justify-content-between align-items-center"><span><i class="fas fa-print fa-fw me-2 text-muted"></i>สถานะพิมพ์</span> ${createBadge(data.printed_status, 'print')}</li>
                            <li class="list-group-item d-flex justify-content-between align-items-center"><span><i class="fas fa-file-contract fa-fw me-2 text-muted"></i>สถานะใบคุม</span> ${createBadge(data.control_sheet_status, 'control')}</li>
                            <li class="list-group-item d-flex justify-content-between align-items-center"><span><i class="fas fa-phone-volume fa-fw me-2 text-muted"></i>สถานะเรียกรถ</span> ${createBadge(data.call_request_status, 'call')}</li>
                            <li class="list-group-item"><strong>พนักงานเรียกรถ:</strong> ${data.calling_staff_name || '-'}</li>
                            <li class="list-group-item"><strong>ผู้เพิ่มรายการ:</strong> ${data.creator_name || '-'}</li>
                            <li class="list-group-item d-flex justify-content-between align-items-center"><span><i class="fas fa-money-bill-wave fa-fw me-2 text-success"></i><strong>ยอดค่าขนส่ง:</strong></span> <strong class="text-success fs-5">${data.total_shipping_cost ? parseFloat(data.total_shipping_cost).toLocaleString('th-TH', {minimumFractionDigits:2}) + ' ฿' : '-'}</strong></li>
                        </ul>
                        <hr>
                        <h5><i class="fas fa-comment-alt text-muted"></i> หมายเหตุ</h5>
                        <p class="bg-light p-3 rounded text-break">${data.notes ? data.notes.replace(/\n/g, '<br>') : '<em>ไม่มี</em>'}</p>
                    </div>
                    <div class="tab-pane fade" id="view-pickup-details-pane">
                        <h5><i class="fas fa-camera text-muted"></i> รายละเอียดการเข้ารับ</h5>
                        <div class="bg-light p-3 rounded mb-3">${extraDetails || '<em>ไม่มีข้อมูลเพิ่มเติม</em>'}</div>
                    </div>
                    <div class="tab-pane fade" id="view-print-history-pane">${printLogsHtml}</div>
                </div>
            `;
        }

        $('#customer_search').autocomplete({
            serviceUrl: '<?php echo BASE_URL; ?>api/search_customers.php',
            dataType: 'json',
            deferRequestBy: 300,
            formatResult: function (suggestion, currentValue) {
                const branchCode = suggestion.data.branch_code ? `<strong class="text-primary">[${suggestion.data.branch_code}]</strong>` : '';
                const customerGroup = suggestion.data.customer_group ? `<span class="text-muted ms-2">(${suggestion.data.customer_group})</span>` : '';
                return `${branchCode} ${suggestion.value} ${customerGroup}`;
            },
            onSelect: function(suggestion) {
                selectedCustomerData = suggestion.data;
                jobForm.elements.customer_id.value = selectedCustomerData.id;
                jobForm.elements.branch_name.value = selectedCustomerData.branch_name;
                jobForm.elements.branch_code.value = selectedCustomerData.branch_code;
                jobForm.elements.customer_group.value = selectedCustomerData.customer_group;
                populateLocationDropdown(selectedCustomerData.locations);
                
                newCustomerInputs.forEach(input => input.disabled = true);
                new bootstrap.Tab(mainInfoTab).show();
            },
            onInvalidateSelection: clearCustomerFields
        });

        $('#driver_search').autocomplete({
            serviceUrl: '<?php echo BASE_URL; ?>api/search_delivery_staff.php',
            dataType: 'json',
            deferRequestBy: 300,
            onSelect: function(suggestion) {
                jobForm.elements.delivery_staff_id.value = suggestion.data.id;
                jobForm.elements.driver_name.value = suggestion.value;
                jobForm.elements.driver_nickname.value = suggestion.data.nickname;

                document.getElementById('calling_staff_name').value = '<?php echo htmlspecialchars($currentUser['full_name']); ?>';
                document.getElementById('call_request_status').value = 'Called';

                const pickupStatusSelect = document.getElementById('pickup_status');
                if (pickupStatusSelect.value === 'ตัดรอบ') {
                    pickupStatusSelect.value = 'รอเช็ครถเข้ารับ';
                    toastr.info('สถานะถูกเปลี่ยนเป็น "รอเช็ครถเข้ารับ"');
                }
            }
        });

        const pickupStatusSelect = document.getElementById('pickup_status');
        if (pickupStatusSelect) {
            pickupStatusSelect.addEventListener('change', function() {
                if (this.value === 'ตัดรอบ') {
                    document.getElementById('driver_search').value = '';
                    document.getElementById('delivery_staff_id').value = '';
                    document.getElementById('driver_name').value = '';
                    document.getElementById('driver_nickname').value = '';
                    document.getElementById('call_request_status').value = 'No';
                    document.getElementById('calling_staff_name').value = '';
                    toastr.warning('ข้อมูลคนขับถูกล้างออก เนื่องจากสถานะเป็น "ตัดรอบ"');
                }
            });
        }
        
        const controlNumberInput = document.getElementById('control_number');
        const printedStatusSelect = document.getElementById('printed_status');
        const controlSheetStatusSelect = document.getElementById('control_sheet_status');

        if (controlNumberInput && printedStatusSelect && controlSheetStatusSelect) {
            controlNumberInput.addEventListener('input', function() {
                const controlNumberValue = this.value.trim();
                const currentPrintedStatus = printedStatusSelect.value;
                const currentControlSheetStatus = controlSheetStatusSelect.value;

                if (controlNumberValue !== '' && currentPrintedStatus === 'รอสร้างใบคุม') {
                    printedStatusSelect.value = 'สร้างใบคุมแล้ว';
                    toastr.info('สถานะพิมพ์ถูกเปลี่ยนเป็น "สร้างใบคุมแล้ว"');
                    
                    if (currentControlSheetStatus === 'N/A') {
                        controlSheetStatusSelect.value = 'Pending trip';
                        toastr.info('สถานะใบคุมถูกเปลี่ยนเป็น "Pending trip"');
                    }
                } 
                else if (controlNumberValue === '' && currentPrintedStatus === 'สร้างใบคุมแล้ว') {
                    printedStatusSelect.value = 'รอสร้างใบคุม';
                    toastr.warning('สถานะพิมพ์กลับเป็น "รอสร้างใบคุม"');

                    if (currentControlSheetStatus === 'Pending trip') {
                         controlSheetStatusSelect.value = 'N/A';
                         toastr.warning('สถานะใบคุมกลับเป็น "N/A"');
                    }
                }
            });
        }

        document.getElementById('addJobBtn').addEventListener('click', () => {
            setupModal('add');
            jobModal.show();
        });

        saveNewCustomerBtn.addEventListener('click', async function() {
            const button = this;
            const spinner = button.querySelector('.spinner-border');
            button.disabled = true;
            if (spinner) spinner.style.display = 'inline-block';
            
            try {
                const payload = {
                    customer: {
                        branch_name: document.getElementById('new_branch_name').value,
                        branch_code: document.getElementById('new_branch_code').value,
                        contact_name: document.getElementById('new_contact_name').value,
                        phone: document.getElementById('new_phone').value,
                        email: document.getElementById('new_email').value,
                        tax_id: document.getElementById('new_tax_id').value,
                        customer_group: document.getElementById('new_customer_group').value,
                        caretaker: document.getElementById('new_caretaker').value
                    },
                    location: {
                        location_name: document.getElementById('new_location_name').value,
                        address: document.getElementById('new_address').value,
                        location_contact_name: document.getElementById('new_location_contact_name').value,
                        location_phone: document.getElementById('new_location_phone').value,
                        coordinates: document.getElementById('new_coordinates').value,
                        location_link: document.getElementById('new_location_link').value,
                        subdistrict: document.getElementById('new_subdistrict').value,
                        district: document.getElementById('new_district').value,
                        province: document.getElementById('new_province').value,
                        postal_code: document.getElementById('new_postal_code').value,
                        is_primary: 1
                    }
                };
                if (!payload.customer.branch_name || !payload.location.address) { throw new Error('กรุณากรอกชื่อลูกค้าและที่อยู่ให้ครบถ้วน'); }

                const response = await fetch('<?php echo BASE_URL; ?>api/create_full_customer.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
                const result = await response.json();
                if (!result.success) { throw new Error(result.error || 'ไม่สามารถบันทึกข้อมูลลูกค้าได้'); }
                
                toastr.success('บันทึกลูกค้าใหม่สำเร็จ! ระบบจะเลือกข้อมูลนี้ให้');

                const finalCustomerResponse = await fetch(`<?php echo BASE_URL; ?>api/get_customer.php?id=${result.id}`);
                if (!finalCustomerResponse.ok) { throw new Error('ไม่สามารถดึงข้อมูลลูกค้าที่เพิ่งสร้างกลับมาได้'); }
                
                let newCustomerData = await finalCustomerResponse.json();
                $('#customer_search').val(newCustomerData.branch_name);
                selectedCustomerData = newCustomerData;
                jobForm.elements.customer_id.value = newCustomerData.id;
                jobForm.elements.branch_code.value = newCustomerData.branch_code;
                jobForm.elements.customer_group.value = newCustomerData.customer_group;
                jobForm.elements.branch_name.value = newCustomerData.branch_name;
                populateLocationDropdown(newCustomerData.locations);
                new bootstrap.Tab(document.getElementById('main-info-tab')).show();

            } catch (error) {
                toastr.error('เกิดข้อผิดพลาด: ' + error.message);
            } finally {
                button.disabled = false;
                if (spinner) spinner.style.display = 'none';
            }
        });

        document.querySelector('.table-responsive')?.addEventListener('click', function(e) {
            const editBtn = e.target.closest('.edit-btn');
            if (editBtn) {
                const jobId = editBtn.dataset.id;
                const originalHtml = editBtn.innerHTML;
                editBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                editBtn.disabled = true;

                fetch(`<?php echo BASE_URL; ?>api/get_pickup_job_details.php?id=${jobId}`)
                    .then(res => res.ok ? res.json() : res.json().then(err => Promise.reject(new Error(err.error || 'ไม่สามารถดึงข้อมูลงานได้'))))
                    .then(jobData => {
                        if (!jobData || !jobData.customer_id) throw new Error('ข้อมูลงานไม่สมบูรณ์ หรือไม่พบรหัสลูกค้า');
                        return fetch(`<?php echo BASE_URL; ?>api/get_customer.php?id=${jobData.customer_id}`)
                            .then(res => res.ok ? res.json() : res.json().then(err => Promise.reject(new Error(err.error || 'ไม่สามารถดึงข้อมูลลูกค้าได้'))))
                            .then(customerData => {
                                const finalData = { ...jobData, locations: customerData.locations || [] };
                                setupModal('edit', finalData);
                                jobModal.show();
                            });
                    })
                    .catch(err => toastr.error('เกิดข้อผิดพลาด: ' + err.message))
                    .finally(() => {
                        editBtn.innerHTML = originalHtml;
                        editBtn.disabled = false;
                    });
            }
            
            const viewBtn = e.target.closest('.view-btn');
            if (viewBtn) {
                const jobId = viewBtn.dataset.id;
                const viewModalBody = document.getElementById('viewJobModalBody');
                const originalHtml = viewBtn.innerHTML;
                
                viewBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                viewBtn.disabled = true;

                document.getElementById('openPrePrintModalBtn').onclick = () => {
                    viewModal.hide();
                    setTimeout(() => {
                        document.getElementById('prePrintJobId').value = jobId;
                        prePrintModal.show();
                    }, 250);
                };
                
                viewModalBody.innerHTML = `<div class="text-center p-5"><div class="spinner-border text-primary"></div></div>`;
                viewModal.show();
                
                fetch(`<?php echo BASE_URL; ?>api/get_pickup_job.php?id=${jobId}`)
                    .then(res => res.ok ? res.json() : Promise.reject(new Error('ไม่สามารถดึงข้อมูลได้')))
                    .then(data => {
                        if (!data) throw new Error('ไม่พบข้อมูลรายการนี้');
                        viewModalBody.innerHTML = generateJobDetailsHTML(data);
                    })
                    .catch(err => viewModalBody.innerHTML = `<p class="text-danger text-center p-4">${err.message}</p>`)
                    .finally(() => {
                        viewBtn.innerHTML = originalHtml;
                        viewBtn.disabled = false;
                    });
            }
        });

        jobForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const customerSearchInput = document.getElementById('customer_search');
            const locationDropdown = document.getElementById('pickup_location_id');
            const customerSearchWasDisabled = customerSearchInput.disabled;
            const locationDropdownWasDisabled = locationDropdown.disabled;
            customerSearchInput.disabled = false;
            locationDropdown.disabled = false;
            
            const spinner = saveMainJobBtn.querySelector('.spinner-border');
            saveMainJobBtn.disabled = true;
            if (spinner) spinner.style.display = 'inline-block';
            
            const formData = new FormData(jobForm);
            const locationName = document.getElementById('location_name_display').value || document.getElementById('branch_name').value;
            customerSearchInput.disabled = customerSearchWasDisabled;
            locationDropdown.disabled = locationDropdownWasDisabled;

            fetch('<?php echo BASE_URL; ?>api/save_pickup_job.php', { method: 'POST', body: formData })
                .then(response => response.ok ? response.json() : response.json().then(err => Promise.reject(new Error(err.error || `Server error`))))
                .then(result => {
                    if (result.success) {
                        jobModal.hide();
                        toastr.success(result.message || `บันทึกข้อมูลสำหรับ <b>${locationName}</b> สำเร็จ`);
                        setTimeout(() => window.location.reload(), 1500);
                    } else {
                        toastr.error('เกิดข้อผิดพลาด: ' + (result.error || 'ไม่สามารถบันทึกข้อมูลได้'));
                    }
                })
                .catch(error => toastr.error(error.message || 'เกิดข้อผิดพลาดในการเชื่อมต่อ'))
                .finally(() => {
                    saveMainJobBtn.disabled = false;
                    if(spinner) spinner.style.display = 'none';
                });
        });

        jobForm.elements.pickup_location_id.addEventListener('change', function() {
            const selectedLocationId = this.value;
            if (!selectedLocationId || !selectedCustomerData || !selectedCustomerData.locations) {
                clearLocationFields();
                return;
            }
            const selectedLocation = selectedCustomerData.locations.find(loc => loc.id == selectedLocationId);
            if (selectedLocation) {
                document.getElementById('location_name_display').value = selectedLocation.location_name || 'ที่อยู่หลัก';
                jobForm.elements.contact_name.value = selectedLocation.location_contact_name || selectedCustomerData.contact_name || '';
                jobForm.elements.phone.value = selectedLocation.location_phone || selectedCustomerData.phone || '';
                jobForm.elements.address.value = selectedLocation.address || '';
                jobForm.elements.subdistrict.value = selectedLocation.subdistrict || '';
                jobForm.elements.district.value = selectedLocation.district || '';
                jobForm.elements.province.value = selectedLocation.province || '';
                jobForm.elements.postal_code.value = selectedLocation.postal_code || '';
                if (jobForm.elements.location_link) jobForm.elements.location_link.value = selectedLocation.location_link || '';
                if (jobForm.elements.coordinates) jobForm.elements.coordinates.value = selectedLocation.coordinates || '';
            } else {
                clearLocationFields();
            }
        });

        selectAllCheckbox.addEventListener('change', function() {
            document.querySelectorAll('.job-checkbox').forEach(checkbox => { checkbox.checked = this.checked; });
            updateBulkActionUI();
        });

        document.getElementById('pickup-jobs-tbody').addEventListener('change', function(e) {
            if (e.target && e.target.classList.contains('job-checkbox')) {
                updateBulkActionUI();
            }
        });

        // --- NEW FEATURE 1: ปรับปรุงการจัดการ Bulk Action ให้รองรับการพิมพ์ทีละหลายรายการ ---
        bulkActionSelect.addEventListener('change', function() {
            const action = this.value;
            bulkActionValueContainer.innerHTML = '';
            bulkActionValueContainer.style.display = 'none';
            if (action === 'change_pickup_status') {
                const statusSelect = `<select id="bulkValue" name="value" class="form-select" required><option value="รอเช็ครถเข้ารับ">รอเช็ครถเข้ารับ</option><option value="รถเข้ารับแล้ว">รถเข้ารับแล้ว</option><option value="ลูกค้าเลื่อนรับ">ลูกค้าเลื่อนรับ</option><option value="ตัดรอบ">ตัดรอบ</option><option value="รถไม่เข้ารับ">รถไม่เข้ารับ</option><option value="ยกเลิก">ยกเลิก</option><option value="มาส่งเอง">มาส่งเอง</option></select>`;
                bulkActionValueContainer.innerHTML = statusSelect;
                bulkActionValueContainer.style.display = 'block';
            } else if (action === 'assign_driver') {
                const driverInput = `<input type="text" id="bulkDriverSearch" class="form-control" placeholder="พิมพ์ชื่อคนขับ..." required><input type="hidden" id="bulkValue" name="value" required>`;
                bulkActionValueContainer.innerHTML = driverInput;
                bulkActionValueContainer.style.display = 'block';
                $('#bulkDriverSearch').autocomplete({
                    serviceUrl: '<?php echo BASE_URL; ?>api/search_delivery_staff.php',
                    dataType: 'json',
                    deferRequestBy: 300,
                    onSelect: function(suggestion) { document.getElementById('bulkValue').value = suggestion.data.id; },
                    onInvalidateSelection: function() { document.getElementById('bulkValue').value = ''; }
                });
            } else if (action === 'export_selected' || action === 'bulk_print') {
                bulkActionValueContainer.style.display = 'none';
            }
        });

        bulkActionForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const selectedIds = Array.from(document.querySelectorAll('.job-checkbox:checked')).map(cb => cb.value);
            if (selectedIds.length === 0) { toastr.warning('กรุณาเลือกอย่างน้อย 1 รายการ'); return; }
            
            const action = bulkActionSelect.value;
            
            // ส่งออก Excel
            if (action === 'export_selected') {
                const queryString = new URLSearchParams({ job_ids: selectedIds.join(',') });
                window.open('<?php echo BASE_URL; ?>actions/export_selected_jobs.php?' + queryString, '_blank');
                toastr.success('กำลังส่งออกรายการที่เลือก...');
                return;
            }

            // พิมพ์ทีละหลายรายการ (Bulk Print)
            if (action === 'bulk_print') {
                document.getElementById('prePrintJobId').value = selectedIds.join(',');
                prePrintModal.show();
                return; // หยุดการทำงานแบบปกติ แล้วไปทำต่อที่ prePrintForm
            }
            
            if (!this.checkValidity()) { toastr.warning('กรุณากรอกข้อมูลให้ครบถ้วน'); this.reportValidity(); return; }
            bulkJobIdsInput.value = selectedIds.join(',');
            const formData = new FormData(this);
            const submitButton = this.querySelector('button[type="submit"]');
            submitButton.disabled = true;
            submitButton.innerHTML = '<span class="spinner-border spinner-border-sm"></span> กำลังดำเนินการ...';
            
            fetch('<?php echo BASE_URL; ?>api/bulk_update_jobs.php', { method: 'POST', body: formData })
                .then(response => response.json())
                .then(result => {
                    if (result.success) {
                        toastr.success(result.message || 'ดำเนินการสำเร็จ!');
                        setTimeout(() => window.location.reload(), 1500);
                    } else {
                        toastr.error('เกิดข้อผิดพลาด: ' + (result.error || 'ไม่สามารถดำเนินการได้'));
                    }
                })
                .catch(error => toastr.error('เกิดข้อผิดพลาดในการเชื่อมต่อกับเซิร์ฟเวอร์'))
                .finally(() => {
                    submitButton.disabled = false;
                    submitButton.innerHTML = '<i class="fas fa-check"></i> ยืนยัน';
                });
        });

        <?php if($showModalOnError): ?>
        const oldData = <?php echo json_encode($form_values); ?>;
        setupModal(oldData.id ? 'edit' : 'add', oldData);
        jobModal.show();
        <?php endif; ?>

        document.getElementById('limitSelect').addEventListener('change', function() {
            const currentUrl = new URL(window.location.href);
            currentUrl.searchParams.set('limit', this.value);
            currentUrl.searchParams.set('page', '1'); 
            window.location.href = currentUrl.toString();
        });

        // --- NEW FEATURE 1 (ต่อ): อัปเกรดฟังก์ชันบันทึกประวัติการพิมพ์ให้รองรับแบบกลุ่ม ---
        const prePrintForm = document.getElementById('prePrintForm');
        prePrintForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const rawIds = document.getElementById('prePrintJobId').value;
            const jobIds = rawIds.split(','); // แยก ID ที่ถูกคั่นด้วยเครื่องหมายจุลภาค
            
            const submitBtn = prePrintForm.querySelector('button[type="submit"]');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> กำลังประมวลผล...';

            let successCount = 0;
            let errorCount = 0;

            // ส่งข้อมูลไปเซฟ Log สำหรับทุก ID ที่เลือก (กรณีเลือกหลายรายการ)
            for (const jId of jobIds) {
                const formData = new FormData(prePrintForm);
                formData.set('job_id', jId.trim()); // เซ็ตค่า job_id เพื่อไปให้ API

                try {
                    const response = await fetch('<?php echo BASE_URL; ?>api/save_print_log.php', { method: 'POST', body: formData });
                    const result = await response.json();
                    if (result.success) { successCount++; } else { errorCount++; }
                } catch (error) {
                    errorCount++;
                }
            }

            if (successCount > 0) {
                if (jobIds.length > 1) {
                    toastr.success(`บันทึกประวัติการพิมพ์สำเร็จ ${successCount} รายการ`);
                } else {
                    toastr.success('บันทึกข้อมูลการพิมพ์สำเร็จ');
                }
                
                // คืนค่า id กลับเป็นชุดเดิมที่มีเครื่องหมายจุลภาค เพื่อให้หน้า PHP ปลายทางรับไปใช้งานต่อได้
                document.getElementById('prePrintJobId').value = rawIds;
                
                prePrintForm.submit(); // ส่งให้ฟอร์มทำงานแบบปกติ (เปิดหน้าต่างใหม่)
                prePrintModal.hide();
            }
            
            if (errorCount > 0) {
                toastr.error(`เกิดข้อผิดพลาดในการบันทึกประวัติ ${errorCount} รายการ`);
            }

            // รีเซ็ตปุ่ม
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-print"></i> ดำเนินการพิมพ์';
        });

        document.querySelectorAll('.quick-date-filter').forEach(btn => {
            btn.addEventListener('click', function() {
                const days = parseInt(this.dataset.days);
                const today = new Date();
                const targetDate = new Date(today);
                targetDate.setDate(today.getDate() - days);
                
                const dateStr = targetDate.toISOString().split('T')[0];
                const todayStr = today.toISOString().split('T')[0];
                
                const currentUrl = new URL(window.location.href);
                currentUrl.searchParams.set('start_date', dateStr);
                currentUrl.searchParams.set('end_date', todayStr);
                currentUrl.searchParams.set('page', '1'); 
                
                window.location.href = currentUrl.toString();
            });
        });

        document.getElementById('quickDateTomorrow')?.addEventListener('click', function() {
            const today = new Date();
            const tomorrow = new Date(today);
            tomorrow.setDate(today.getDate() + 1);
            
            const tomorrowStr = tomorrow.toISOString().split('T')[0];
            
            const currentUrl = new URL(window.location.href);
            currentUrl.searchParams.set('start_date', tomorrowStr);
            currentUrl.searchParams.set('end_date', tomorrowStr);
            currentUrl.searchParams.set('page', '1');
            
            window.location.href = currentUrl.toString();
        });

        document.getElementById('clearDateFilter')?.addEventListener('click', function() {
            const currentUrl = new URL(window.location.href);
            currentUrl.searchParams.set('start_date', '');
            currentUrl.searchParams.set('end_date', '');
            currentUrl.searchParams.set('page', '1');
            
            window.location.href = currentUrl.toString();
        });

        let autoRefreshInterval = null;
        let autoRefreshEnabled = false;

        document.getElementById('autoRefreshToggle')?.addEventListener('click', function() {
            autoRefreshEnabled = !autoRefreshEnabled;
            const statusSpan = document.getElementById('autoRefreshStatus');
            
            if (autoRefreshEnabled) {
                statusSpan.textContent = 'ON';
                this.classList.remove('btn-outline-info');
                this.classList.add('btn-info', 'text-white');
                
                autoRefreshInterval = setInterval(() => {
                    if (document.querySelectorAll('.job-checkbox:checked').length > 0) {
                        return;
                    }

                    const refreshUrl = new URL(window.location.href);
                    refreshUrl.searchParams.set('ajax', 'table_only');

                    fetch(refreshUrl.toString(), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(response => response.text())
                    .then(html => {
                        const tbody = document.getElementById('pickup-jobs-tbody');
                        if (tbody) {
                            tbody.innerHTML = html; 
                            toastr.info('ข้อมูลอัพเดทแล้ว', '', { timeOut: 1000 });
                            
                            setTimeout(() => {
                                applyQuickActionsToRows();
                                updateBulkActionUI();
                            }, 100);
                        }
                    })
                    .catch(err => console.error('Auto refresh error:', err));
                }, 30000);
                
                toastr.success('เปิด Auto Refresh (30 วินาที)');
            } else {
                statusSpan.textContent = 'OFF';
                this.classList.remove('btn-info', 'text-white');
                this.classList.add('btn-outline-info');
                
                if (autoRefreshInterval) {
                    clearInterval(autoRefreshInterval);
                    autoRefreshInterval = null;
                }
                toastr.info('ปิด Auto Refresh');
            }
        });

        window.quickUpdateStatus = function(jobId, newStatus) {
            if (!confirm(`ต้องการเปลี่ยนสถานะเป็น "${newStatus}" ใช่หรือไม่?`)) {
                return;
            }
            
            const formData = new FormData();
            formData.append('csrf_token', '<?php echo generateCsrfToken(); ?>');
            formData.append('action', 'change_pickup_status');
            formData.append('job_ids', jobId);
            formData.append('value', newStatus);
            
            fetch('<?php echo BASE_URL; ?>api/bulk_update_jobs.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    toastr.success('อัพเดทสถานะสำเร็จ');
                    setTimeout(() => window.location.reload(), 1000);
                } else {
                    toastr.error('เกิดข้อผิดพลาด: ' + (result.error || ''));
                }
            })
            .catch(error => {
                toastr.error('เกิดข้อผิดพลาดในการเชื่อมต่อ');
                console.error('Error:', error);
            });
        };

        function applyQuickActionsToRows() {
            document.querySelectorAll('#pickup-jobs-tbody tr[data-job-id]').forEach(row => {
                const jobId = row.dataset.jobId;
                const pickupStatus = row.dataset.pickupStatus;
                const actionCell = row.querySelector('td:last-child');
                
                if (actionCell && jobId && pickupStatus !== 'รถเข้ารับแล้ว' && pickupStatus !== 'ยกเลิก' && !actionCell.querySelector('.quick-action-btn')) {
                    const quickCompleteBtn = document.createElement('button');
                    quickCompleteBtn.className = 'btn btn-sm btn-success quick-action-btn me-1';
                    quickCompleteBtn.innerHTML = '<i class="fas fa-check"></i>';
                    quickCompleteBtn.title = 'รถเข้ารับแล้ว';
                    quickCompleteBtn.onclick = function(e) {
                        e.stopPropagation();
                        quickUpdateStatus(jobId, 'รถเข้ารับแล้ว');
                    };
                    
                    actionCell.insertBefore(quickCompleteBtn, actionCell.firstChild);
                }
            });
        }
        
        setTimeout(applyQuickActionsToRows, 100);

        document.querySelectorAll('.column-toggle').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const columnIndex = parseInt(this.dataset.column);
                const table = document.getElementById('jobsTable');
                const rows = table.querySelectorAll('tr');
                
                rows.forEach(row => {
                    const cell = row.children[columnIndex];
                    if (cell) {
                        cell.style.display = this.checked ? '' : 'none';
                    }
                });
            });
        });

        document.addEventListener('keydown', function(e) {
            const activeElement = document.activeElement;
            const isInputFocused = activeElement && (
                activeElement.tagName === 'INPUT' || 
                activeElement.tagName === 'TEXTAREA' || 
                activeElement.tagName === 'SELECT' ||
                activeElement.isContentEditable
            );
            
            if (e.ctrlKey && e.altKey && (e.key === 's' || e.key === 'S' || e.code === 'KeyS')) {
                e.preventDefault();
                const searchInput = document.getElementById('search');
                if (searchInput) {
                    searchInput.focus();
                    searchInput.select();
                    toastr.info('พร้อมค้นหา', '', { timeOut: 1000 });
                }
                return;
            }
            
            if (isInputFocused) return;
            
            if (e.ctrlKey && e.altKey && (e.key === 'n' || e.key === 'N' || e.code === 'KeyN')) {
                e.preventDefault();
                const addBtn = document.getElementById('addJobBtn');
                if (addBtn) {
                    addBtn.click();
                    toastr.info('เปิดฟอร์มเพิ่มรายการ', '', { timeOut: 1000 });
                }
                return;
            }
            
            if (e.ctrlKey && e.altKey && (e.key === 'f' || e.key === 'F' || e.code === 'KeyF')) {
                e.preventDefault();
                const filterCollapse = document.getElementById('filterCollapse');
                if (filterCollapse) {
                    const bsCollapse = bootstrap.Collapse.getOrCreateInstance(filterCollapse);
                    bsCollapse.toggle();
                    toastr.info('สลับตัวกรอง', '', { timeOut: 1000 });
                }
                return;
            }
        });

        const importForm = document.getElementById('importShippingForm');
        if (importForm) {
            importForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const submitBtn = document.getElementById('importSubmitBtn');
                const spinner = submitBtn.querySelector('.spinner-border');
                submitBtn.disabled = true;
                if (spinner) spinner.style.display = 'inline-block';

                const formData = new FormData(importForm);
                fetch('<?php echo BASE_URL; ?>api/import_shipping_costs.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(result => {
                    const importResult = document.getElementById('importResult');
                    const importSummary = document.getElementById('importSummary');
                    const importErrors = document.getElementById('importErrors');
                    if (result.success) {
                        importSummary.innerHTML = `นำเข้า ${result.updated} รายการ จาก ${result.total_rows} แถว (พบตรง ${result.matched})`;
                        if (result.errors && result.errors.length > 0) {
                            importErrors.innerHTML = '<ul class="list-group">' + result.errors.map(err => `<li class="list-group-item list-group-item-danger"><strong>${err.control_number || ''}</strong>: ${err.reason || JSON.stringify(err)}</li>`).join('') + '</ul>';
                        } else {
                            importErrors.innerHTML = '<div class="text-success">ไม่มีข้อผิดพลาด</div>';
                        }
                        importResult.style.display = 'block';
                        toastr.success(result.message || 'นำเข้าข้อมูลสำเร็จ');
                        if (result.updated && result.updated > 0) {
                            setTimeout(() => window.location.reload(), 1500);
                        }
                    } else {
                        toastr.error(result.error || 'ไม่สามารถนำเข้าได้');
                    }
                })
                .catch(err => {
                    toastr.error('เกิดข้อผิดพลาดในการเชื่อมต่อ: ' + (err.message || ''));
                })
                .finally(() => {
                    submitBtn.disabled = false;
                    if (spinner) spinner.style.display = 'none';
                });
            });

            const importModalEl = document.getElementById('importShippingModal');
            importModalEl.addEventListener('hidden.bs.modal', function () {
                importForm.reset();
                document.getElementById('importResult').style.display = 'none';
                document.getElementById('importSummary').innerHTML = '';
                document.getElementById('importErrors').innerHTML = '';
            });
        }

        function loadNewCustomerProvinces() {
            const select = document.getElementById('new_province');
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
                })
                .catch(err => console.error('Error loading provinces:', err));
        }

        function loadNewCustomerDistricts(province) {
            if (!province) return;
            const select = document.getElementById('new_district');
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
                })
                .catch(err => console.error('Error loading districts:', err));
        }

        function loadNewCustomerSubdistricts(district) {
            if (!district) return;
            const select = document.getElementById('new_subdistrict');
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
                })
                .catch(err => console.error('Error loading subdistricts:', err));
        }

        document.getElementById('new_province').addEventListener('change', function() {
            const province = this.value;
            document.getElementById('new_district').innerHTML = '<option value="">-- เลือกอำเภอ --</option>';
            document.getElementById('new_subdistrict').innerHTML = '<option value="">-- เลือกตำบล --</option>';
            document.getElementById('new_postal_code').value = '';
            if (province) {
                loadNewCustomerDistricts(province);
            }
        });

        document.getElementById('new_district').addEventListener('change', function() {
            const district = this.value;
            document.getElementById('new_subdistrict').innerHTML = '<option value="">-- เลือกตำบล --</option>';
            document.getElementById('new_postal_code').value = '';
            if (district) {
                loadNewCustomerSubdistricts(district);
            }
        });

        document.getElementById('new_subdistrict').addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            const postalCode = selectedOption ? selectedOption.dataset.postal || '' : '';
            document.getElementById('new_postal_code').value = postalCode;
        });

        document.getElementById('jobModal').addEventListener('shown.bs.modal', function() {
            loadNewCustomerProvinces();
        });

        // --- NEW: ซ่อนเมนูด้านบน (กระดิ่ง, รีเฟรช) อัตโนมัติก่อนพิมพ์ ---
        window.addEventListener('beforeprint', function() {
            const mainWrapper = document.querySelector('.main-content-wrapper');
            if(mainWrapper) {
                // กวาดหา Navbar ที่อยู่เหนือเนื้อหาหลักแล้วซ่อนทิ้งตอนพิมพ์
                let prev = mainWrapper.previousElementSibling;
                while(prev) {
                    if (prev.tagName !== 'SCRIPT' && prev.tagName !== 'STYLE') {
                        prev.classList.add('print-hide');
                    }
                    prev = prev.previousElementSibling;
                }
            }
        });
    });
</script>
