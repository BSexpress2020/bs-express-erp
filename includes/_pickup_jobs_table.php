<!-- includes/_pickup_jobs_table.php -->
<div class="row mb-3" id="summaryDashboardContainer">
    <div class="col-lg-3 col-md-6 mb-3">
        <div class="card text-white bg-primary h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-card-title"><?php echo $summary['total']; ?></div>
                        <p class="card-text mb-0">รายการทั้งหมด</p>
                    </div>
                    <i class="fas fa-list-alt fa-3x opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-3 col-md-6 mb-3">
        <div class="card text-white bg-success h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-card-title"><?php echo $summary['completed']; ?></div>
                        <p class="card-text mb-0">สำเร็จแล้ว</p>
                    </div>
                    <i class="fas fa-check-circle fa-3x opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-3 col-md-6 mb-3">
        <div class="card text-white bg-warning h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-card-title"><?php echo $summary['pending']; ?></div>
                        <p class="card-text mb-0">รอ/กำลังทำ</p>
                    </div>
                    <i class="fas fa-hourglass-half fa-3x opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-3 col-md-6 mb-3">
        <div class="card text-white bg-danger h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-card-title"><?php echo $summary['issue']; ?></div>
                        <p class="card-text mb-0">มีปัญหา/ยกเลิก</p>
                    </div>
                    <i class="fas fa-exclamation-triangle fa-3x opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card" id="jobsTableContainer">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">ผลการค้นหา (<?php echo $summary['total']; ?> รายการ)</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>วันที่เข้ารับ</th>
                        <th>เลขที่ใบคุม</th>
                        <th>รหัสสาขา</th>
                        <th>ชื่อจุดเข้ารับพัสดุ</th>
                        <th>กลุ่มลูกค้า</th>
                        <th>พนักงานขับรถ</th>
                        <th>สถานะเข้ารับ</th>
                        <th>สถานะพิมพ์</th>
                        <th>สถานะใบคุม</th>
                        <th>สถานะเรียกรถ</th>
                        <th>พนักงานเรียกรถ</th>
                        <th>หมายเหตุ</th>
                        <th>ดำเนินการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($jobs)): ?>
                        <tr>
                            <td colspan="13" class="text-center p-4">ไม่พบข้อมูลตามเงื่อนไขที่กำหนด</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($jobs as $job): ?>
                            <tr>
                                <td><?php echo (new DateTime($job['job_date']))->format('d/m/Y'); ?></td>
                                <td><?php echo htmlspecialchars($job['control_number']); ?></td>
                                <td><strong><?php echo htmlspecialchars($job['branch_code']); ?></strong></td>
                                <td><?php echo htmlspecialchars($job['location_name'] ?: $job['branch_name']); ?></td>
                                <td><?php echo htmlspecialchars($job['customer_group']); ?></td>
                                <td><?php echo htmlspecialchars($job['driver_name']); ?></td>
                                <td>
                                    <span class="badge <?php
                                        $statusClasses = [
                                            'รอเช็ครถเข้ารับ' => 'bg-secondary',
                                            'รถเข้ารับแล้ว' => 'bg-success',
                                            'ลูกค้าเลื่อนรับ' => 'bg-warning text-dark',
                                            'ตัดรอบ' => 'bg-primary',
                                            'รถไม่เข้ารับ' => 'bg-danger',
                                            'ยกเลิก' => 'bg-dark',
                                            'มาส่งเอง' => 'bg-info text-dark'
                                        ];
                                        echo $statusClasses[$job['pickup_status']] ?? 'bg-light text-dark';
                                    ?>">
                                        <?php echo htmlspecialchars($job['pickup_status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?php
                                        $statusClasses = [
                                            'รอสร้างใบคุม' => 'bg-secondary',
                                            'สร้างใบคุมแล้ว' => 'bg-info text-dark',
                                            'มีรายการเพิ่ม' => 'bg-warning text-dark',
                                            'พิมพ์แล้ว' => 'bg-success'
                                        ];
                                        echo $statusClasses[$job['printed_status']] ?? 'bg-light text-dark';
                                    ?>">
                                        <?php echo htmlspecialchars($job['printed_status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?php
                                        $statusClasses = [
                                            'N/A' => 'bg-light text-dark',
                                            'Pending trip' => 'bg-secondary',
                                            'Start trip' => 'bg-primary',
                                            'End trip' => 'bg-success'
                                        ];
                                        echo $statusClasses[$job['control_sheet_status']] ?? 'bg-light text-dark';
                                    ?>">
                                        <?php echo htmlspecialchars($job['control_sheet_status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?php
                                        $statusClasses = [
                                            'No' => 'bg-secondary',
                                            'Called' => 'bg-success'
                                        ];
                                        echo $statusClasses[$job['call_request_status']] ?? 'bg-light text-dark';
                                    ?>">
                                        <?php echo $job['call_request_status'] === 'No' ? 'ยังไม่เรียก' : 'เรียกแล้ว'; ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($job['calling_staff_name']); ?></td>
                                <td class="text-truncate" style="max-width: 150px;" title="<?php echo htmlspecialchars($job['notes']); ?>"><?php echo htmlspecialchars($job['notes']); ?></td>
                                <td class="text-nowrap">
                                    <button type="button" class="btn btn-sm btn-info view-btn" data-id="<?php echo $job['id']; ?>" title="ดูรายละเอียด"><i class="fas fa-eye"></i></button>
                                    <button type="button" class="btn btn-sm btn-warning edit-btn" data-id="<?php echo $job['id']; ?>" title="แก้ไข"><i class="fas fa-edit"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
