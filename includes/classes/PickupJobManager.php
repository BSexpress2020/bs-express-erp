<?php
class PickupJobManager {
    private $pdo;
    private $lastError;

    public function __construct() {
        $this->pdo = Database::getInstance()->getConnection();
    }

    public function getError() {
        return $this->lastError;
    }

    public function getJobById(int $id): ?array {
        $sql = "
            SELECT
                pj.*,
                c.branch_name, 
                c.branch_code, 
                c.customer_group,
                ds.full_name AS driver_name, 
                ds.nickname AS driver_nickname,
                u.full_name AS creator_name,
                COALESCE(cl.location_name, 'ที่อยู่หลัก') AS location_name,
                COALESCE(cl.location_contact_name, c.contact_name) AS contact_name,
                COALESCE(cl.location_phone, c.phone) AS phone,
                cl.address,
                cl.coordinates,
                cl.location_link,
                cl.subdistrict,
                cl.district,
                cl.province,
                cl.postal_code
            FROM pickup_jobs AS pj
            LEFT JOIN customers AS c ON pj.customer_id = c.id
            LEFT JOIN delivery_staff AS ds ON pj.delivery_staff_id = ds.id
            LEFT JOIN customer_locations AS cl ON pj.pickup_location_id = cl.id
            LEFT JOIN users AS u ON pj.created_by_user_id = u.id
            WHERE pj.id = :id
        ";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($job) {
            $job['print_logs'] = $this->getPrintLogsForJob($id);
        }

        return $job ?: null;
    }

    private function buildWhereClause(array $filters): array {
        $sqlWhere = "WHERE pj.job_date BETWEEN :start_date AND :end_date ";
        $params = [
            ':start_date' => $filters['start_date'],
            ':end_date'   => $filters['end_date']
        ];

        if (isset($filters['view'])) {
            if ($filters['view'] === 'active') {
                $sqlWhere .= " AND pj.pickup_status != 'ยกเลิก' ";
            } elseif ($filters['view'] === 'cancelled') {
                $sqlWhere .= " AND pj.pickup_status = 'ยกเลิก' ";
            }
        }

        if (!empty($filters['search'])) {
            $sqlWhere .= "AND (pj.branch_name LIKE :search OR pj.driver_name LIKE :search OR pj.control_number LIKE :search OR pj.branch_code LIKE :search) ";
            $params[':search'] = "%{$filters['search']}%";
        }
        $status_filters = [
            'pickup_status','printed_status','control_sheet_status','call_request_status'
        ];
        foreach ($status_filters as $column) {
            if (!empty($filters[$column]) && $filters[$column] !== 'all') {
                $sqlWhere .= "AND pj.{$column} = :{$column} ";
                $params[":{$column}"] = $filters[$column];
            }
        }

        // ตัวกรองตามตำบล อำเภอ จังหวัด
        if (!empty($filters['province'])) {
            $sqlWhere .= "AND cl.province LIKE :province ";
            $params[':province'] = "%{$filters['province']}%";
        }
        if (!empty($filters['district'])) {
            $sqlWhere .= "AND cl.district LIKE :district ";
            $params[':district'] = "%{$filters['district']}%";
        }
        if (!empty($filters['subdistrict'])) {
            $sqlWhere .= "AND cl.subdistrict LIKE :subdistrict ";
            $params[':subdistrict'] = "%{$filters['subdistrict']}%";
        }

        return [$sqlWhere, $params];
    }
    
    public function getAllJobs(array $filters, int $page = 1, int $limit = 20): array {
        $offset = ($page - 1) * $limit;
        [$sqlWhere, $params] = $this->buildWhereClause($filters);

        $sortBy = $filters['sort_by'] ?? 'job_date';
        $sortDir = strtoupper($filters['sort_dir'] ?? 'DESC');

        // อัปเดตการจับคู่คอลัมน์สำหรับการเรียงลำดับ
        $sortableColumns = [
            'job_date' => 'pj.job_date',
            'control_number' => 'pj.control_number',
            'branch_code' => 'pj.branch_code',
            'location_name' => 'COALESCE(cl.location_name, pj.branch_name)',
            'customer_group' => 'pj.customer_group',
            'driver_name' => 'pj.driver_name',
            'subdistrict' => 'cl.subdistrict',
            'district' => 'cl.district',
            'province' => 'cl.province',
            'postal_code' => 'cl.postal_code'
        ];

        $orderByColumn = $sortableColumns[$sortBy] ?? $sortableColumns['job_date'];
        
        if ($sortDir !== 'ASC' && $sortDir !== 'DESC') {
            $sortDir = 'DESC';
        }

        $orderByClause = "ORDER BY {$orderByColumn} {$sortDir}, pj.created_at DESC";

        $sql = "
            SELECT pj.*, cl.location_name, cl.subdistrict, cl.district, cl.province, cl.postal_code, u.full_name AS creator_name
            FROM pickup_jobs AS pj
            LEFT JOIN customer_locations AS cl ON pj.pickup_location_id = cl.id
            LEFT JOIN users AS u ON pj.created_by_user_id = u.id
            {$sqlWhere} 
            {$orderByClause}
            LIMIT :limit OFFSET :offset
        ";
        
        $stmt = $this->pdo->prepare($sql);
        
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        
        $stmt->execute();
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return ['jobs' => $jobs];
    }
    
    public function getJobSummary(array $filters): array {
        $summaryFilters = $filters;
        unset($summaryFilters['view']);
        
        [$sqlWhere, $params] = $this->buildWhereClause($summaryFilters);
        $sql = "
            SELECT
                COUNT(pj.id) AS total,
                SUM(CASE WHEN pj.pickup_status = 'รถเข้ารับแล้ว' THEN 1 ELSE 0 END) AS completed,
                SUM(CASE WHEN pj.pickup_status IN ('รอเช็ครถเข้ารับ', 'ตัดรอบ') THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN pj.pickup_status IN ('ลูกค้าเลื่อนรับ', 'รถไม่เข้ารับ', 'ยกเลิก') THEN 1 ELSE 0 END) AS issue,
                SUM(COALESCE(pj.total_shipping_cost, 0)) AS shipping_total
            FROM pickup_jobs AS pj
            {$sqlWhere}
        ";
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $summary = $stmt->fetch(PDO::FETCH_ASSOC);
            return [
                'total'         => (int)($summary['total'] ?? 0),
                'completed'     => (int)($summary['completed'] ?? 0),
                'pending'       => (int)($summary['pending'] ?? 0),
                'issue'         => (int)($summary['issue'] ?? 0),
                'shipping_total' => (float)($summary['shipping_total'] ?? 0.0)
            ];
        } catch (PDOException $e) {
            error_log("Get Job Summary Error: " . $e->getMessage());
            return ['total' => 0, 'completed' => 0, 'pending' => 0, 'issue' => 0];
        }
    }

    public function getDriverJobSummary(array $filters): array {
        $sqlWhere = "WHERE pj.job_date BETWEEN :start_date AND :end_date ";
        $params = [
            ':start_date' => $filters['start_date'],
            ':end_date'   => $filters['end_date']
        ];

        $sqlWhere .= " AND pj.pickup_status = 'รถเข้ารับแล้ว' ";
        $sqlWhere .= " AND pj.driver_name IS NOT NULL AND pj.driver_name != '' ";

        $sql = "
            SELECT 
                pj.driver_name, 
                COUNT(pj.id) as job_count
            FROM 
                pickup_jobs AS pj
            {$sqlWhere}
            GROUP BY 
                pj.driver_name
            ORDER BY 
                job_count DESC
        ";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Get Driver Job Summary Error: " . $e->getMessage());
            return [];
        }
    }

    public function getCustomerGroupSummary(array $filters): array {
        $sqlWhere = "WHERE pj.job_date BETWEEN :start_date AND :end_date ";
        $params = [
            ':start_date' => $filters['start_date'],
            ':end_date'   => $filters['end_date']
        ];

        $sqlWhere .= " AND pj.customer_group IS NOT NULL AND pj.customer_group != '' ";

        $sql = "
            SELECT 
                pj.customer_group, 
                COUNT(pj.id) as job_count
            FROM 
                pickup_jobs AS pj
            {$sqlWhere}
            GROUP BY 
                pj.customer_group
            ORDER BY 
                job_count DESC
        ";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Get Customer Group Summary Error: " . $e->getMessage());
            return [];
        }
    }

    public function saveJob(array $data, ?int $id, int $userId): ?int {
        if (isset($data['control_number'])) {
            $data['control_number'] = trim($data['control_number']);
        }
        $controlNumber = !empty($data['control_number']) ? $data['control_number'] : null;

        if ($controlNumber !== null) {
            $sql_check = "SELECT id FROM pickup_jobs WHERE control_number = :control_number";
            $params_check = [':control_number' => $controlNumber];
            if ($id) {
                $sql_check .= " AND id != :id";
                $params_check[':id'] = $id;
            }
            $stmt_check = $this->pdo->prepare($sql_check);
            $stmt_check->execute($params_check);
            if ($stmt_check->fetch()) {
                $this->lastError = "เลขที่ใบคุม '{$controlNumber}' นี้มีอยู่แล้วในระบบ กรุณาใช้เลขอื่น";
                return null; 
            }
        }

        // ถ้ามีเลขใบคุมและเป็นรหัส PK1- หรือ PK3- ให้ระบบสร้างใบคุมเลขนั้นและเปิดเดินทริปได้ทันที
        $printedStatus = $data['printed_status'] ?? 'รอสร้างใบคุม';
        $controlSheetStatus = $data['control_sheet_status'] ?? 'N/A';
        if ($controlNumber !== null && (strpos($controlNumber, 'PK1-') === 0 || strpos($controlNumber, 'PK3-') === 0)) {
            if ($printedStatus === 'รอสร้างใบคุม') {
                $printedStatus = 'สร้างใบคุมแล้ว';
            }
            if ($controlSheetStatus === 'N/A' || empty($controlSheetStatus)) {
                $controlSheetStatus = 'Pending trip';
            }
        }

        $sql_data = [
            'job_date' => $data['job_date'], 
            'control_number' => $controlNumber,
            'customer_id' => $data['customer_id'], 'pickup_location_id' => $data['pickup_location_id'],
            'customer_group' => $data['customer_group'], 'branch_code' => $data['branch_code'],
            'branch_name' => $data['branch_name'], 'contact_name' => $data['contact_name'],
            'phone' => $data['phone'], 'address' => $data['address'],
            'location_link' => $data['location_link'], 'coordinates' => $data['coordinates'],
            'delivery_staff_id' => $data['delivery_staff_id'], 'driver_name' => $data['driver_name'],
            'driver_nickname' => $data['driver_nickname'], 'pickup_status' => $data['pickup_status'],
            'payment_status' => $data['payment_status'], 'printed_status' => $printedStatus,
            'control_sheet_status' => $controlSheetStatus, 'added_orders_count' => $data['added_orders_count'],
            'call_request_status' => $data['call_request_status'], 'calling_staff_name' => $data['calling_staff_name'],
            'sequence_point' => $data['sequence_point'], 'notes' => $data['notes'],
            'total_shipping_cost' => $data['total_shipping_cost'] ?? null,
        ];

        try {
            if ($id) { // --- UPDATE ---
                $sql_data['updated_at'] = date('Y-m-d H:i:s'); 
                $sql_parts = [];
                foreach ($sql_data as $key => $value) { $sql_parts[] = "{$key} = :{$key}"; }
                $sql = "UPDATE pickup_jobs SET " . implode(', ', $sql_parts) . " WHERE id = :id";
                $sql_data['id'] = $id;

                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($sql_data);
                return $id;
            } else { // --- INSERT ---
                $sql_data['created_by_user_id'] = $userId;
                $columns = implode(', ', array_keys($sql_data));
                $placeholders = ':' . implode(', :', array_keys($sql_data));
                $sql = "INSERT INTO pickup_jobs ({$columns}) VALUES ({$placeholders})";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($sql_data);
                return (int)$this->pdo->lastInsertId();
            }
        } catch (PDOException $e) {
            if ($e->getCode() == 23000 || strpos($e->getMessage(), 'UNIQUE constraint failed') !== false) {
                $this->lastError = "เลขที่ใบคุม '{$data['control_number']}' นี้มีอยู่แล้วในระบบ กรุณาใช้เลขอื่น";
            } else {
                $this->lastError = $e->getMessage();
            }
            error_log("Save Pickup Job Error: " . $e->getMessage());
            return null;
        }
    }
    
    public function getPrintLogsForJob(int $jobId): array {
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM pickup_logs WHERE job_id = :job_id ORDER BY printed_at DESC");
            $stmt->execute([':job_id' => $jobId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Get Print Logs Error: " . $e->getMessage());
            return [];
        }
    }

    public function savePrintLog(array $data): bool {
        $sql = "INSERT INTO pickup_logs 
                    (job_id, printed_at, job_date, product_type, quantity, shipping_cost, driver_contact_phone, driver_name, calling_staff_name, notes, address, contact_name, phone) 
                VALUES 
                    (:job_id, :printed_at, :job_date, :product_type, :quantity, :shipping_cost, :driver_contact_phone, :driver_name, :calling_staff_name, :notes, :address, :contact_name, :phone)";

        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                ':job_id' => $data['job_id'],
                ':printed_at' => date('Y-m-d H:i:s'),
                ':job_date' => $data['job_date'] ?? null,
                ':product_type' => $data['product_type'],
                ':quantity' => $data['quantity'],
                ':shipping_cost' => $data['shipping_cost'],
                ':driver_contact_phone' => $data['driver_contact_phone'],
                ':driver_name' => $data['driver_name'] ?? null,
                ':calling_staff_name' => $data['calling_staff_name'] ?? null,
                ':notes' => $data['notes'] ?? null,
                ':address' => $data['address'] ?? null,
                ':contact_name' => $data['contact_name'] ?? null,
                ':phone' => $data['phone'] ?? null,
            ]);
        } catch (PDOException $e) {
            $this->lastError = $e->getMessage();
            error_log("Save Print Log Error: " . $e->getMessage());
            return false;
        }
    }
    
    public function updateJobStatus(int $jobId, string $newStatus): bool
    {
        try {
            $sql = "UPDATE pickup_jobs SET pickup_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([$newStatus, $jobId]);
        } catch (PDOException $e) {
            error_log("Error in PickupJobManager::updateJobStatus: " . $e->getMessage());
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    public function assignDriver(int $jobId, int $driverId): bool
    {
        try {
            $driverStmt = $this->pdo->prepare("SELECT full_name, nickname FROM delivery_staff WHERE id = ?");
            $driverStmt->execute([$driverId]);
            $driver = $driverStmt->fetch(PDO::FETCH_ASSOC);

            if (!$driver) {
                $this->lastError = "Driver with ID {$driverId} not found.";
                return false;
            }

            $sql = "UPDATE pickup_jobs 
                    SET 
                        delivery_staff_id = ?, 
                        driver_name = ?, 
                        driver_nickname = ?, 
                        updated_at = CURRENT_TIMESTAMP 
                    WHERE id = ?";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([$driverId, $driver['full_name'], $driver['nickname'], $jobId]);
        } catch (PDOException $e) {
            error_log("Error in PickupJobManager::assignDriver: " . $e->getMessage());
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    public function deleteJob(int $id): bool {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM pickup_jobs WHERE id = ?");
            return $stmt->execute([$id]);
        } catch (PDOException $e) {
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    public function getAllJobsForExport(array $filters): array {
        [$sqlWhere, $params] = $this->buildWhereClause($filters);

        $sql = "
            SELECT 
                pj.job_date, pj.control_number, pj.branch_code, pj.branch_name,
                cl.location_name, pj.customer_group, pj.driver_name,
                pj.pickup_status, pj.printed_status, pj.control_sheet_status,
                pj.call_request_status, pj.calling_staff_name, pj.notes
            FROM pickup_jobs AS pj
            LEFT JOIN customer_locations AS cl ON pj.pickup_location_id = cl.id
            {$sqlWhere} 
            ORDER BY pj.job_date DESC, pj.created_at DESC
        ";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Export Jobs Error: " . $e->getMessage());
            return [];
        }
    }

    public function getJobsByIds(array $jobIds): array {
        if (empty($jobIds)) {
            return [];
        }
        
        $placeholders = implode(',', array_fill(0, count($jobIds), '?'));
        
        $sql = "
            SELECT 
                pj.*,
                c.branch_name,
                c.branch_code,
                c.customer_group,
                COALESCE(cl.location_name, 'ที่อยู่หลัก') AS location_name,
                COALESCE(cl.location_contact_name, c.contact_name) AS contact_name,
                COALESCE(cl.location_phone, c.phone) AS phone,
                cl.address,
                cl.coordinates,
                cl.location_link,
                ds.full_name as driver_name,
                ds.nickname as driver_nickname,
                u.full_name as creator_name
            FROM pickup_jobs pj
            LEFT JOIN customers c ON pj.customer_id = c.id
            LEFT JOIN customer_locations cl ON pj.pickup_location_id = cl.id
            LEFT JOIN delivery_staff ds ON pj.delivery_staff_id = ds.id
            LEFT JOIN users u ON pj.created_by_user_id = u.id
            WHERE pj.id IN ($placeholders)
            ORDER BY pj.job_date DESC, pj.id DESC
        ";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($jobIds);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Get Jobs By IDs Error: " . $e->getMessage());
            $this->lastError = $e->getMessage();
            return [];
        }
    }


    public function getJobUpdatesSince($timestamp, $filters = []) {
        return [];
    }

    public function updatePickupStatusForJobs(array $jobIds, string $newStatus): int {
        if (empty($jobIds)) {
            return 0;
        }
        $ids_placeholder = implode(',', array_fill(0, count($jobIds), '?'));
        $sql = "UPDATE pickup_jobs SET pickup_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id IN ($ids_placeholder)";
        $params = array_merge([$newStatus], $jobIds);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public function assignDriverToJobs(array $jobIds, int $driverId): int {
        if (empty($jobIds) || $driverId <= 0) {
            return 0;
        }

        $driverStmt = $this->pdo->prepare("SELECT full_name, nickname FROM delivery_staff WHERE id = ?");
        $driverStmt->execute([$driverId]);
        $driverDetails = $driverStmt->fetch(PDO::FETCH_ASSOC);

        if (!$driverDetails) {
            $this->lastError = "Driver with ID {$driverId} not found.";
            error_log($this->lastError);
            return 0;
        }

        $newDriverName = $driverDetails['full_name'];
        $newDriverNickname = $driverDetails['nickname'];

        $ids_placeholder = implode(',', array_fill(0, count($jobIds), '?'));
        
        $sql = "UPDATE pickup_jobs 
                SET 
                    delivery_staff_id = ?, 
                    driver_name = ?, 
                    driver_nickname = ?,
                    updated_at = CURRENT_TIMESTAMP 
                WHERE id IN ($ids_placeholder)";
        
        $params = array_merge([$driverId, $newDriverName, $newDriverNickname], $jobIds);
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    // --- NEW METHODS FOR RFM & CUSTOMER DETAILS ---

    /**
     * ดึงประวัติการเข้ารับพัสดุของลูกค้ารายเดียว
     * @param int $customer_id ID ของลูกค้า
     * @param int $limit จำนวนรายการล่าสุดที่ต้องการ
     * @return array ประวัติงาน
     */
    public function getJobsByCustomerId(int $customer_id, int $limit = 20): array {
        $sql = "
            SELECT 
                pj.job_date,
                pj.pickup_status,
                pj.total,
                ds.full_name as driver_name
            FROM 
                pickup_jobs pj
            LEFT JOIN 
                delivery_staff ds ON pj.delivery_staff_id = ds.id
            WHERE 
                pj.customer_id = :customer_id
            ORDER BY 
                pj.job_date DESC, pj.id DESC
            LIMIT :limit
        ";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->bindParam(':customer_id', $customer_id, PDO::PARAM_INT);
            $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Get Jobs By Customer ID Error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * ดึงและคำนวณข้อมูลดิบสำหรับ RFM Analysis
     * @param array $filters - ตัวกรองข้อมูล เช่น start_date, end_date, customer_group
     * @return array - รายชื่อลูกค้าพร้อมค่า recency_days, frequency_count, monetary_value
     */
    public function getRFMData(array $filters): array {
        $recency_expr = DB_TYPE === 'mysql'
            ? "DATEDIFF(:end_date, MAX(pj.job_date)) AS recency_days"
            : "CAST(JULIANDAY(:end_date) - JULIANDAY(MAX(pj.job_date)) AS INTEGER) AS recency_days";

        $sql = "
            SELECT
                c.id AS customer_id,
                c.branch_code,
                c.branch_name,
                c.customer_group,
                -- Recency: จำนวนวันที่ห่างจาก end_date ถึงวันเข้ารับล่าสุด
                {$recency_expr},
                -- Frequency: จำนวนครั้งที่เข้ารับทั้งหมดในช่วงเวลาที่กำหนด
                COUNT(pj.id) AS frequency_count,
                -- Monetary: ยอดเงินรวมทั้งหมด (ถ้ามี)
                COALESCE(SUM(pj.total), 0) AS monetary_value
            FROM
                pickup_jobs pj
            JOIN
                customers c ON pj.customer_id = c.id
            WHERE
                pj.job_date BETWEEN :start_date AND :end_date
        ";

        if (!empty($filters['customer_group']) && $filters['customer_group'] !== 'all') {
            $sql .= " AND c.customer_group = :customer_group ";
        }

        $sql .= " GROUP BY c.id, c.branch_code, c.branch_name, c.customer_group ";
        $sql .= " ORDER BY c.branch_name ";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->bindParam(':start_date', $filters['start_date']);
            $stmt->bindParam(':end_date', $filters['end_date']);
            
            if (!empty($filters['customer_group']) && $filters['customer_group'] !== 'all') {
                $stmt->bindParam(':customer_group', $filters['customer_group']);
            }

            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log("RFM Data Fetch Error: " . $e->getMessage());
            return [];
        }
    }
}