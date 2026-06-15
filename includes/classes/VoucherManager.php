<?php

class VoucherManager {
    private $pdo;
    private $lastError;

    public function __construct() {
        $this->pdo = getPDO();
        if (!$this->pdo) {
            throw new Exception("Failed to get database connection in VoucherManager.");
        }
    }

    public function getLastError() {
        return $this->lastError;
    }

    /**
     * ดึงข้อมูลงานที่ยังไม่ถูกจัดกลุ่มเข้าใบคุม
     */
    public function getUnassignedJobs(array $filters): array {
        $editNo = $filters['edit_no'] ?? '';
        $unassignedCond = "(pj.control_number IS NULL OR pj.control_number = '' OR (pj.printed_status = 'รอสร้างใบคุม' AND pj.control_number NOT LIKE 'PK1-%' AND pj.control_number NOT LIKE 'PK3-%'))";

        $filterConds = [];
        $params = [];

        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $filterConds[] = "pj.job_date BETWEEN :start_date AND :end_date";
            $params[':start_date'] = $filters['start_date'];
            $params[':end_date'] = $filters['end_date'];
        }

        if (!empty($filters['job_type']) && $filters['job_type'] !== 'all') {
            $filterConds[] = "pj.job_type = :job_type";
            $params[':job_type'] = $filters['job_type'];
        }

        if (!empty($filters['customer_group']) && $filters['customer_group'] !== 'all') {
            $filterConds[] = "(pj.customer_group = :customer_group OR c.customer_group = :customer_group)";
            $params[':customer_group'] = $filters['customer_group'];
        }

        if (!empty($filters['search'])) {
            $filterConds[] = "(pj.branch_code LIKE :search 
                        OR pj.branch_name LIKE :search 
                        OR pj.contact_name LIKE :search 
                        OR pj.phone LIKE :search 
                        OR pj.address LIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        $sql = "
            SELECT 
                pj.*, 
                c.branch_name AS customer_branch_name, 
                cl.location_name AS loc_name,
                cl.address AS loc_address,
                cl.province AS loc_province,
                cl.district AS loc_district,
                cl.subdistrict AS loc_subdistrict
            FROM pickup_jobs pj
            LEFT JOIN customers c ON pj.customer_id = c.id
            LEFT JOIN customer_locations cl ON pj.pickup_location_id = cl.id
            WHERE pj.pickup_status != 'ยกเลิก' AND (
        ";

        if (!empty($filterConds)) {
            $sql .= " ( " . $unassignedCond . " AND " . implode(" AND ", $filterConds) . " ) ";
        } else {
            $sql .= $unassignedCond;
        }

        if (!empty($editNo)) {
            $sql .= " OR pj.control_number = :edit_no OR pj.control_number LIKE :edit_no_suffixed ";
            $params[':edit_no'] = $editNo;
            $params[':edit_no_suffixed'] = $editNo . '_%';
        }

        $sql .= " ) ORDER BY pj.job_date DESC, pj.id DESC";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("VoucherManager::getUnassignedJobs error: " . $e->getMessage());
            $this->lastError = $e->getMessage();
            return [];
        }
    }

    /**
     * ดึงรายชื่อคนขับทั้งหมดสำหรับ Dropdown
     */
    public function getDrivers(): array {
        try {
            $stmt = $this->pdo->query("SELECT id, full_name, nickname, phone, license_plate FROM delivery_staff ORDER BY full_name ASC");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("VoucherManager::getDrivers error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * ค้นหาเลขที่ใบคุมถัดไปในระบบ
     */
    public function generateVoucherNumber(string $type, string $dateStr): string {
        // Normalize date to YYYYMMDD
        $formattedDate = date('Ymd', strtotime($dateStr));
        $prefix = $type . '-' . $formattedDate . '-';

        try {
            // หาเลขรันจาก pickup_jobs
            $stmt1 = $this->pdo->prepare("
                SELECT control_number 
                FROM pickup_jobs 
                WHERE control_number LIKE :prefix 
                ORDER BY control_number DESC 
                LIMIT 1
            ");
            $stmt1->execute([':prefix' => $prefix . '%']);
            $maxVoucherJobs = $stmt1->fetchColumn();

            // หาเลขรันจาก sales_orders
            $stmt2 = $this->pdo->prepare("
                SELECT locked_by_voucher 
                FROM sales_orders 
                WHERE locked_by_voucher LIKE :prefix 
                ORDER BY locked_by_voucher DESC 
                LIMIT 1
            ");
            $stmt2->execute([':prefix' => $prefix . '%']);
            $maxVoucherOrders = $stmt2->fetchColumn();

            $maxSeq = 0;

            if ($maxVoucherJobs) {
                $parts = explode('-', $maxVoucherJobs);
                $seq = (int)end($parts);
                if ($seq > $maxSeq) $maxSeq = $seq;
            }

            if ($maxVoucherOrders) {
                $parts = explode('-', $maxVoucherOrders);
                $seq = (int)end($parts);
                if ($seq > $maxSeq) $maxSeq = $seq;
            }

            $nextSeq = $maxSeq + 1;
            return $prefix . sprintf('%03d', $nextSeq);

        } catch (PDOException $e) {
            error_log("VoucherManager::generateVoucherNumber error: " . $e->getMessage());
            // Fallback ในกรณีที่เกิด Error
            return $prefix . '001';
        }
    }

    /**
     * สร้างใบคุมและผูกรายการงาน
     */
    public function createVoucher(string $voucherNo, array $jobIds, int $driverId, string $tripDate): bool {
        if (empty($jobIds)) {
            $this->lastError = "ไม่มีการเลือกรายการงาน";
            return false;
        }

        try {
            $this->pdo->beginTransaction();

            // ดึงข้อมูลคนขับ
            $driverStmt = $this->pdo->prepare("SELECT full_name, nickname, phone FROM delivery_staff WHERE id = ?");
            $driverStmt->execute([$driverId]);
            $driver = $driverStmt->fetch(PDO::FETCH_ASSOC);

            if (!$driver) {
                throw new Exception("ไม่พบข้อมูลพนักงานขับรถ ID: {$driverId}");
            }

            $driverName = $driver['full_name'];
            $driverNickname = $driver['nickname'];
            $driverPhone = $driver['phone'];

            // เตรียม Placeholders สำหรับ ID
            $placeholders = implode(',', array_fill(0, count($jobIds), '?'));

            // 1. อัปเดตตาราง pickup_jobs (ใส่ Suffix เพื่อเลี่ยง UNIQUE constraint)
            $idx = 1;
            foreach ($jobIds as $jobId) {
                $jobVoucherNo = $voucherNo . '_' . $idx;
                $sqlJobs = "
                    UPDATE pickup_jobs 
                    SET 
                        control_number = ?, 
                        control_sheet_status = 'Pending trip', 
                        printed_status = 'สร้างใบคุมแล้ว', 
                        delivery_staff_id = ?, 
                        driver_name = ?, 
                        driver_nickname = ?, 
                        job_date = ?,
                        updated_at = CURRENT_TIMESTAMP 
                    WHERE id = ?
                ";
                $stmtJobs = $this->pdo->prepare($sqlJobs);
                $stmtJobs->execute([$jobVoucherNo, $driverId, $driverName, $driverNickname, $tripDate, $jobId]);
                $idx++;
            }

            // 2. หา sales_order_id ที่เกี่ยวข้อง เพื่ออัปเดตตาราง sales_orders
            $sqlFindOrders = "SELECT sales_order_id FROM pickup_jobs WHERE id IN ($placeholders) AND sales_order_id IS NOT NULL";
            $stmtFindOrders = $this->pdo->prepare($sqlFindOrders);
            $stmtFindOrders->execute($jobIds);
            $orderIds = $stmtFindOrders->fetchAll(PDO::FETCH_COLUMN);

            if (!empty($orderIds)) {
                $orderPlaceholders = implode(',', array_fill(0, count($orderIds), '?'));
                $sqlOrders = "
                    UPDATE sales_orders 
                    SET 
                        locked_by_voucher = ?, 
                        latest_voucher = ?, 
                        latest_driver = ?, 
                        latest_driver_phone = ? 
                    WHERE id IN ($orderPlaceholders)
                ";
                $stmtOrders = $this->pdo->prepare($sqlOrders);
                $paramsOrders = array_merge([$voucherNo, $voucherNo, $driverName, $driverPhone], $orderIds);
                $stmtOrders->execute($paramsOrders);
            }

            $this->pdo->commit();
            return true;

        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log("VoucherManager::createVoucher error: " . $e->getMessage());
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    /**
     * ดึงรายการใบคุมทั้งหมด
     */
    public function getAllVouchers(array $filters): array {
        $sql = "
            SELECT 
                CASE WHEN INSTR(pj.control_number, '_') > 0 THEN SUBSTR(pj.control_number, 1, INSTR(pj.control_number, '_') - 1) ELSE pj.control_number END AS control_number,
                pj.job_date,
                pj.driver_name,
                pj.driver_nickname,
                pj.control_sheet_status,
                COUNT(pj.id) AS total_jobs,
                SUM(COALESCE(pj.total_shipping_cost, 0)) AS total_cost
            FROM pickup_jobs pj
            WHERE pj.control_number IS NOT NULL 
              AND pj.control_number != ''
              AND (pj.printed_status != 'รอสร้างใบคุม' OR pj.control_number LIKE 'PK1-%' OR pj.control_number LIKE 'PK3-%')
        ";
        $params = [];

        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $sql .= " AND pj.job_date BETWEEN :start_date AND :end_date";
            $params[':start_date'] = $filters['start_date'];
            $params[':end_date'] = $filters['end_date'];
        }

        if (!empty($filters['driver_name']) && $filters['driver_name'] !== 'all') {
            $sql .= " AND pj.driver_name = :driver_name";
            $params[':driver_name'] = $filters['driver_name'];
        }

        if (!empty($filters['control_sheet_status']) && $filters['control_sheet_status'] !== 'all') {
            $sql .= " AND pj.control_sheet_status = :control_sheet_status";
            $params[':control_sheet_status'] = $filters['control_sheet_status'];
        }

        if (!empty($filters['voucher_type']) && $filters['voucher_type'] !== 'all') {
            if ($filters['voucher_type'] === 'PK1') {
                $sql .= " AND pj.control_number LIKE 'PK1-%'";
            } elseif ($filters['voucher_type'] === 'PK3') {
                $sql .= " AND pj.control_number LIKE 'PK3-%'";
            }
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (pj.control_number LIKE :search OR pj.driver_name LIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        $sql .= " GROUP BY CASE WHEN INSTR(pj.control_number, '_') > 0 THEN SUBSTR(pj.control_number, 1, INSTR(pj.control_number, '_') - 1) ELSE pj.control_number END ORDER BY pj.job_date DESC, control_number DESC";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("VoucherManager::getAllVouchers error: " . $e->getMessage());
            $this->lastError = $e->getMessage();
            return [];
        }
    }

    /**
     * ดึงรายละเอียดใบคุมรวมทั้งงานทั้งหมดข้างใน
     */
    public function getVoucherDetails(string $voucherNo): ?array {
        try {
            // ดึงข้อมูลหลัก
            $sqlHeader = "
                SELECT 
                    CASE WHEN INSTR(pj.control_number, '_') > 0 THEN SUBSTR(pj.control_number, 1, INSTR(pj.control_number, '_') - 1) ELSE pj.control_number END AS control_number,
                    pj.job_date,
                    pj.delivery_staff_id,
                    pj.driver_name,
                    pj.driver_nickname,
                    pj.control_sheet_status,
                    ds.phone AS driver_phone,
                    ds.license_plate AS driver_license_plate
                FROM pickup_jobs pj
                LEFT JOIN delivery_staff ds ON pj.delivery_staff_id = ds.id
                WHERE pj.control_number = ? OR pj.control_number LIKE ?
                LIMIT 1
            ";
            $stmtHeader = $this->pdo->prepare($sqlHeader);
            $stmtHeader->execute([$voucherNo, $voucherNo . '_%']);
            $header = $stmtHeader->fetch(PDO::FETCH_ASSOC);

            if (!$header) {
                return null;
            }

            // ดึงข้อมูลงานในใบคุม
            $sqlItems = "
                SELECT 
                    pj.*,
                    c.branch_name AS customer_branch_name,
                    c.phone AS customer_phone,
                    cl.address AS loc_address,
                    cl.location_contact_name AS loc_contact,
                    cl.location_phone AS loc_phone,
                    so.tracking_no AS order_tracking_no,
                    so.order_no AS order_no,
                    so.cod_amount AS order_cod_amount,
                    so.receiver_name AS order_receiver,
                    so.receiver_phone AS order_receiver_phone,
                    so.receiver_address AS order_receiver_address
                FROM pickup_jobs pj
                LEFT JOIN customers c ON pj.customer_id = c.id
                LEFT JOIN customer_locations cl ON pj.pickup_location_id = cl.id
                LEFT JOIN sales_orders so ON pj.sales_order_id = so.id
                WHERE pj.control_number = ? OR pj.control_number LIKE ?
                ORDER BY pj.sequence_point ASC, pj.id ASC
            ";
            $stmtItems = $this->pdo->prepare($sqlItems);
            $stmtItems->execute([$voucherNo, $voucherNo . '_%']);
            $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

            return [
                'header' => $header,
                'items' => $items
            ];

        } catch (PDOException $e) {
            error_log("VoucherManager::getVoucherDetails error: " . $e->getMessage());
            $this->lastError = $e->getMessage();
            return null;
        }
    }

    /**
     * อัปเดตสถานะของใบคุม (ทริป)
     */
    public function updateVoucherStatus(string $voucherNo, string $newStatus): bool {
        $allowedStatuses = ['Pending trip', 'Start trip', 'End trip', 'Finish trip'];
        if (!in_array($newStatus, $allowedStatuses)) {
            $this->lastError = "สถานะไม่ถูกต้อง";
            return false;
        }

        try {
            $this->pdo->beginTransaction();

            // 1. อัปเดตใน pickup_jobs
            $stmtJobs = $this->pdo->prepare("
                UPDATE pickup_jobs 
                SET control_sheet_status = ?, updated_at = CURRENT_TIMESTAMP 
                WHERE control_number = ? OR control_number LIKE ?
            ");
            $stmtJobs->execute([$newStatus, $voucherNo, $voucherNo . '_%']);

            // 2. ถ้าสถานะเป็น 'End trip' ให้เช็คล็อกสำหรับงานจัดส่ง/รับ หรือปรับสถานะอื่นๆ ถ้าจำเป็น
            // (ขึ้นอยู่กับระบบคนขับ เช่น ถ้าจัดส่งในทริปเสร็จแล้ว)
            // สำหรับความสมบูรณ์เราสามารถปล่อยให้สอดคล้องกันได้
            
            $this->pdo->commit();
            return true;
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log("VoucherManager::updateVoucherStatus error: " . $e->getMessage());
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    /**
     * ยกเลิก/สลายใบคุม
     */
    public function dissolveVoucher(string $voucherNo): bool {
        try {
            $this->pdo->beginTransaction();

            // 1. ล้างข้อมูลใน sales_orders (สำหรับออเดอร์ที่ถูกล็อกด้วยใบคุมนี้)
            $stmtOrders = $this->pdo->prepare("
                UPDATE sales_orders 
                SET 
                    locked_by_voucher = NULL,
                    latest_voucher = NULL,
                    latest_driver = NULL,
                    latest_driver_phone = NULL
                WHERE locked_by_voucher = ?
            ");
            $stmtOrders->execute([$voucherNo]);

            // 2. ล้างข้อมูลใน pickup_jobs
            $stmtJobs = $this->pdo->prepare("
                UPDATE pickup_jobs 
                SET 
                    control_number = NULL,
                    control_sheet_status = NULL,
                    printed_status = 'รอสร้างใบคุม',
                    delivery_staff_id = NULL,
                    driver_name = NULL,
                    driver_nickname = NULL,
                    updated_at = CURRENT_TIMESTAMP
                WHERE control_number = ? OR control_number LIKE ?
            ");
            $stmtJobs->execute([$voucherNo, $voucherNo . '_%']);

            $this->pdo->commit();
            return true;
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log("VoucherManager::dissolveVoucher error: " . $e->getMessage());
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    /**
     * อัปเดต/แก้ไขรายละเอียดของใบคุม
     */
    public function updateVoucher(string $voucherNo, array $jobIds, int $driverId, string $tripDate): bool {
        if (empty($jobIds)) {
            $this->lastError = "ไม่มีการเลือกรายการงาน";
            return false;
        }

        try {
            $this->pdo->beginTransaction();

            // ดึงข้อมูลคนขับ
            $driverStmt = $this->pdo->prepare("SELECT full_name, nickname, phone FROM delivery_staff WHERE id = ?");
            $driverStmt->execute([$driverId]);
            $driver = $driverStmt->fetch(PDO::FETCH_ASSOC);

            if (!$driver) {
                throw new Exception("ไม่พบข้อมูลพนักงานขับรถ ID: {$driverId}");
            }

            $driverName = $driver['full_name'];
            $driverNickname = $driver['nickname'];
            $driverPhone = $driver['phone'];

            // 1. ดึงรายการงานเดิมที่อยู่ในใบคุมนี้
            $oldJobsStmt = $this->pdo->prepare("SELECT id, sales_order_id FROM pickup_jobs WHERE control_number = ? OR control_number LIKE ?");
            $oldJobsStmt->execute([$voucherNo, $voucherNo . '_%']);
            $oldJobs = $oldJobsStmt->fetchAll(PDO::FETCH_ASSOC);

            $oldJobIds = array_map(function($j) { return (int)$j['id']; }, $oldJobs);
            $removedJobIds = array_diff($oldJobIds, $jobIds);

            // ชั่วคราว: ตั้งค่า control_number ในงานเดิมทั้งหมดของใบคุมนี้เป็น NULL เพื่อป้องกันข้อผิดพลาด UNIQUE constraint
            // เนื่องจากตอนรันอัปเดตแบบ row-by-row อาจเกิดการทับซ้อนของเลขรหัสใบคุมเดิมชั่วคราวได้
            if (!empty($oldJobIds)) {
                $placeholdersOld = implode(',', array_fill(0, count($oldJobIds), '?'));
                $nullifyStmt = $this->pdo->prepare("UPDATE pickup_jobs SET control_number = NULL WHERE id IN ($placeholdersOld)");
                $nullifyStmt->execute($oldJobIds);
            }

            // 2. ถ้ามีงานที่ถูกถอดออก ให้รีเซ็ตค่าสถานะ
            if (!empty($removedJobIds)) {
                $placeholders = implode(',', array_fill(0, count($removedJobIds), '?'));
                
                // ค้นหา sales_order_id ของงานที่จะโดนถอด
                $findOrdersStmt = $this->pdo->prepare("SELECT sales_order_id FROM pickup_jobs WHERE id IN ($placeholders) AND sales_order_id IS NOT NULL");
                $findOrdersStmt->execute($removedJobIds);
                $removedOrderIds = $findOrdersStmt->fetchAll(PDO::FETCH_COLUMN);

                if (!empty($removedOrderIds)) {
                    $orderPlaceholders = implode(',', array_fill(0, count($removedOrderIds), '?'));
                    $clearOrdersStmt = $this->pdo->prepare("
                        UPDATE sales_orders 
                        SET 
                            locked_by_voucher = NULL, 
                            latest_voucher = NULL, 
                            latest_driver = NULL, 
                            latest_driver_phone = NULL 
                        WHERE id IN ($orderPlaceholders) AND locked_by_voucher = ?
                    ");
                    $clearOrdersStmt->execute(array_merge($removedOrderIds, [$voucherNo]));
                }

                // ล้างเลขใบคุมใน pickup_jobs
                $clearJobsStmt = $this->pdo->prepare("
                    UPDATE pickup_jobs 
                    SET 
                        control_number = NULL, 
                        control_sheet_status = NULL, 
                        printed_status = 'รอสร้างใบคุม', 
                        delivery_staff_id = NULL, 
                        driver_name = NULL, 
                        driver_nickname = NULL,
                        updated_at = CURRENT_TIMESTAMP 
                    WHERE id IN ($placeholders)
                ");
                $clearJobsStmt->execute($removedJobIds);
            }

            // 3. อัปเดตงานทั้งหมดที่ถูกเลือกให้อยู่ในใบคุม
            $idx = 1;
            foreach ($jobIds as $jobId) {
                $jobVoucherNo = $voucherNo . '_' . $idx;

                // เช็คสถานะปัจจุบันของงานเพื่อคงสถานะไว้
                $checkStatusStmt = $this->pdo->prepare("SELECT control_sheet_status FROM pickup_jobs WHERE id = ?");
                $checkStatusStmt->execute([$jobId]);
                $currentStatus = $checkStatusStmt->fetchColumn();

                if (empty($currentStatus) || $currentStatus === 'N/A') {
                    $currentStatus = 'Pending trip';
                }

                $sqlJobs = "
                    UPDATE pickup_jobs 
                    SET 
                        control_number = ?, 
                        control_sheet_status = ?,
                        printed_status = 'สร้างใบคุมแล้ว', 
                        delivery_staff_id = ?, 
                        driver_name = ?, 
                        driver_nickname = ?, 
                        job_date = ?,
                        updated_at = CURRENT_TIMESTAMP 
                    WHERE id = ?
                ";
                $stmtJobs = $this->pdo->prepare($sqlJobs);
                $stmtJobs->execute([$jobVoucherNo, $currentStatus, $driverId, $driverName, $driverNickname, $tripDate, $jobId]);
                $idx++;
            }

            // 4. ผูกและอัปเดต sales_orders ใหม่สำหรับทุกงาน
            $newPlaceholders = implode(',', array_fill(0, count($jobIds), '?'));
            $sqlFindOrders = "SELECT sales_order_id FROM pickup_jobs WHERE id IN ($newPlaceholders) AND sales_order_id IS NOT NULL";
            $stmtFindOrders = $this->pdo->prepare($sqlFindOrders);
            $stmtFindOrders->execute($jobIds);
            $newOrderIds = $stmtFindOrders->fetchAll(PDO::FETCH_COLUMN);

            if (!empty($newOrderIds)) {
                $orderPlaceholders = implode(',', array_fill(0, count($newOrderIds), '?'));
                $sqlOrders = "
                    UPDATE sales_orders 
                    SET 
                        locked_by_voucher = ?, 
                        latest_voucher = ?, 
                        latest_driver = ?, 
                        latest_driver_phone = ? 
                    WHERE id IN ($orderPlaceholders)
                ";
                $stmtOrders = $this->pdo->prepare($sqlOrders);
                $paramsOrders = array_merge([$voucherNo, $voucherNo, $driverName, $driverPhone], $newOrderIds);
                $stmtOrders->execute($paramsOrders);
            }

            $this->pdo->commit();
            return true;

        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log("VoucherManager::updateVoucher error: " . $e->getMessage());
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    /**
     * ดึงชื่อคนขับทั้งหมดสำหรับตัวกรอง
     */
    public function getUniqueDrivers(): array {
        try {
            $stmt = $this->pdo->query("
                SELECT DISTINCT driver_name 
                FROM pickup_jobs 
                WHERE driver_name IS NOT NULL AND driver_name != '' 
                ORDER BY driver_name ASC
            ");
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            error_log("VoucherManager::getUniqueDrivers error: " . $e->getMessage());
            return [];
        }
    }
}
