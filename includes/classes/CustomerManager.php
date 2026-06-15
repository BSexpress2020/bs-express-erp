<?php
class CustomerManager {
    private $pdo;
    private $lastError;

    public function __construct() {
        $this->pdo = Database::getInstance()->getConnection();
    }

    public function getError() {
        return $this->lastError;
    }

    /**
     * ดึงข้อมูลลูกค้าทั้งหมดพร้อมการกรอง, จัดเรียง, และแบ่งหน้า
     */
    public function getAllCustomers(array $filters, int $page, int $limit): array
    {
        $offset = ($page - 1) * $limit;
        $searchTerm = $filters['search'] ?? '';
        $customerGroup = $filters['customer_group'] ?? 'all';
        $sortBy = $filters['sort_by'] ?? 'id';
        $sortOrder = strtoupper($filters['sort_order'] ?? 'DESC');

        if (!in_array($sortOrder, ['ASC', 'DESC'])) {
            $sortOrder = 'DESC';
        }
        $allowedSortColumns = ['id', 'branch_code', 'branch_name', 'contact_name', 'phone', 'customer_group'];
        if (!in_array($sortBy, $allowedSortColumns)) {
            $sortBy = 'id';
        }

        $baseSql = "FROM customers c WHERE 1=1";
        $params = [];

        if (!empty($searchTerm)) {
            $baseSql .= " AND (c.branch_code LIKE :search OR c.branch_name LIKE :search OR c.contact_name LIKE :search OR c.phone LIKE :search)";
            $params[':search'] = "%{$searchTerm}%";
        }

        if ($customerGroup !== 'all' && !empty($customerGroup)) {
            $baseSql .= " AND c.customer_group = :customer_group";
            $params[':customer_group'] = $customerGroup;
        }

        $totalStmt = $this->pdo->prepare("SELECT COUNT(DISTINCT c.id) " . $baseSql);
        $totalStmt->execute($params);
        $total = $totalStmt->fetchColumn();

        $dataSql = "
            SELECT c.*, 
                   (SELECT COUNT(*) FROM customer_locations WHERE customer_id = c.id) as location_count,
                   (SELECT province FROM customer_locations WHERE customer_id = c.id AND is_primary = 1 LIMIT 1) as primary_province
            " . $baseSql . " 
            ORDER BY c.{$sortBy} {$sortOrder} 
            LIMIT :limit OFFSET :offset";
        $dataStmt = $this->pdo->prepare($dataSql);

        foreach ($params as $key => &$val) {
            $dataStmt->bindParam($key, $val);
        }
        $dataStmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $dataStmt->bindParam(':offset', $offset, PDO::PARAM_INT);
        
        $dataStmt->execute();
        $customers = $dataStmt->fetchAll();

        return [
            'customers' => $customers,
            'total' => $total
        ];
    }

    /**
     * ดึงข้อมูลลูกค้า 1 ราย พร้อมกับที่อยู่ทั้งหมด
     */
    public function getCustomerById(int $id): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM customers WHERE id = ?");
        $stmt->execute([$id]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($customer) {
            $customer['locations'] = $this->getLocationsForCustomer($id);
        }
        return $customer ?: null;
    }

    /**
     * ดึงข้อมูลลูกค้าด้วยรหัสสาขา
     */
    public function getCustomerByBranchCode(string $branchCode): ?array {
        if (empty($branchCode)) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT * FROM customers WHERE branch_code = ?");
        $stmt->execute([$branchCode]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    /**
     * บันทึกข้อมูลหลักของลูกค้า (เวอร์ชันปรับปรุงการจัดการ Error)
     * @return int The saved customer ID.
     * @throws Exception if saving fails, containing the actual database error.
     */
    public function saveCustomer(array $data, ?int $id, int $userId): int {
        $sql_data = [
            'branch_code' => empty($data['branch_code']) ? null : $data['branch_code'],
            'branch_name' => $data['branch_name'],
            'customer_group' => $data['customer_group'] ?? null,
            'contact_name' => $data['contact_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null, 
            'tax_id' => $data['tax_id'] ?? null, 
            'caretaker' => $data['caretaker'] ?? null,
            'referrer_channel' => $data['referrer_channel'] ?? null,
            'details' => $data['details'] ?? null,
            'franchise_package' => $data['franchise_package'] ?? null,
        ];

        try {
            if (!empty($sql_data['branch_code'])) {
                $sql_check = "SELECT id FROM customers WHERE branch_code = :branch_code";
                $params_check = [':branch_code' => $sql_data['branch_code']];
                if ($id) {
                    $sql_check .= " AND id != :id";
                    $params_check[':id'] = $id;
                }
                $stmt_check = $this->pdo->prepare($sql_check);
                $stmt_check->execute($params_check);
                if ($stmt_check->fetch()) {
                    throw new Exception('รหัสสาขา "' . htmlspecialchars($sql_data['branch_code']) . '" มีอยู่ในระบบแล้ว');
                }
            }

            if ($id) { // Update
                $sql_parts = [];
                foreach ($sql_data as $key => $value) {
                    $sql_parts[] = "{$key} = :{$key}";
                }
                $sql = "UPDATE customers SET " . implode(', ', $sql_parts) . " WHERE id = :id";
                $sql_data['id'] = $id;

                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($sql_data);
                return $id;
            } else { // Insert
                $sql_data['created_by_user_id'] = $userId;
                $sql_data['entry_date'] = date('Y-m-d'); // Set entry date on creation
                
                $columns = implode(', ', array_keys($sql_data));
                $placeholders = ':' . implode(', :', array_keys($sql_data));
                $sql = "INSERT INTO customers ({$columns}) VALUES ({$placeholders})";
                
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($sql_data);
                return (int)$this->pdo->lastInsertId();
            }
        } catch (PDOException $e) {
            throw new Exception("Database Error: " . $e->getMessage());
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * [NEW] สร้างลูกค้าพร้อมที่อยู่แรกใน Transaction เดียว
     */
    public function createCustomerWithFirstLocation(array $customerData, array $locationData, int $userId): ?int {
        $this->pdo->beginTransaction();
        try {
            // 1. Save the customer
            $customerId = $this->saveCustomer($customerData, null, $userId);
            if (!$customerId) {
                throw new Exception("Failed to save customer main details.");
            }

            // 2. Save the location with the new customer ID
            $locationData['customer_id'] = $customerId;
            if (!$this->saveLocation($locationData)) {
                throw new Exception("Failed to save customer's first location.");
            }
            
            $this->pdo->commit();
            return $customerId;

        } catch (Exception $e) {
            $this->pdo->rollBack();
            error_log("Create Full Customer Error: " . $e->getMessage());
            // Re-throw the exception to be caught by the API endpoint
            throw $e;
        }
    }

    /**
     * ลบข้อมูลลูกค้า
     */
    public function deleteCustomer(int $id): bool {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM customers WHERE id = ?");
            return $stmt->execute([$id]);
        } catch (PDOException $e) {
            error_log("Delete Customer Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * ดึงข้อมูลที่อยู่ทั้งหมดของลูกค้า
     */
    public function getLocationsForCustomer(int $customerId): array {
        $stmt = $this->pdo->prepare("SELECT * FROM customer_locations WHERE customer_id = ? ORDER BY is_primary DESC, id ASC");
        $stmt->execute([$customerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * บันทึกข้อมูลที่อยู่ (Location) - (เวอร์ชันปรับปรุง)
     */
    public function saveLocation(array $data): bool {
        if (empty($data['customer_id']) || empty($data['address'])) {
            return false;
        }

        $params = [
            'customer_id' => $data['customer_id'],
            'location_name' => $data['location_name'] ?? null,
            'address' => $data['address'],
            'location_contact_name' => $data['location_contact_name'] ?? null,
            'location_phone' => $data['location_phone'] ?? null,
            'location_link' => $data['location_link'] ?? null,
            'coordinates' => $data['coordinates'] ?? null,
            'is_primary' => $data['is_primary'] ?? 0,
            'subdistrict' => $data['subdistrict'] ?? null,
            'district' => $data['district'] ?? null,
            'province' => $data['province'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
        ];

        try {
            if (!empty($data['id'])) { // Update
                $params['id'] = $data['id'];
                $sql = "UPDATE customer_locations SET 
                                customer_id = :customer_id, 
                                location_name = :location_name, 
                                address = :address, 
                                location_contact_name = :location_contact_name,
                                location_phone = :location_phone,
                                location_link = :location_link, 
                                coordinates = :coordinates, 
                                is_primary = :is_primary,
                                subdistrict = :subdistrict,
                                district = :district,
                                province = :province,
                                postal_code = :postal_code
                            WHERE id = :id";
            } else { // Insert
                $sql = "INSERT INTO customer_locations 
                                (customer_id, location_name, address, location_contact_name, location_phone, location_link, coordinates, is_primary, subdistrict, district, province, postal_code) 
                            VALUES 
                                (:customer_id, :location_name, :address, :location_contact_name, :location_phone, :location_link, :coordinates, :is_primary, :subdistrict, :district, :province, :postal_code)";
            }
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);

        } catch (PDOException $e) {
            error_log("Save Location Error: " . $e->getMessage());
            return false;
        }
    }

    // --- ฟังก์ชันใหม่ที่เพิ่มเข้ามา ---

    /**
     * ดึงข้อมูลลูกค้า 1 ราย พร้อมกับที่อยู่ (locations) ทั้งหมดที่เกี่ยวข้อง
     * @param int $id ID ของลูกค้า
     * @return array|false ข้อมูลลูกค้า หรือ false ถ้าไม่พบ
     */
    public function getCustomerWithLocations(int $id) {
        // 1. ดึงข้อมูลหลักของลูกค้า
        $stmt = $this->pdo->prepare("SELECT * FROM customers WHERE id = ?");
        $stmt->execute([$id]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$customer) {
            return false;
        }

        // 2. ดึงที่อยู่ทั้งหมดของลูกค้ารายนี้
        $stmt = $this->pdo->prepare("SELECT * FROM customer_locations WHERE customer_id = ? ORDER BY is_primary DESC, location_name ASC");
        $stmt->execute([$id]);
        $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 3. นำ Array ที่อยู่ไปใส่ในข้อมูลลูกค้า
        $customer['locations'] = $locations;

        return $customer;
    }

    /**
     * คำนวณสถิติที่สำคัญของลูกค้ารายเดียว
     * @param int $id ID ของลูกค้า
     * @return array สถิติของลูกค้า
     */
    public function getCustomerStats(int $id): array {
        $recency_expr = DB_TYPE === 'mysql'
            ? "TIMESTAMPDIFF(DAY, MAX(job_date), NOW()) AS recency_days"
            : "CAST(JULIANDAY('now', 'localtime') - JULIANDAY(MAX(job_date)) AS INTEGER) AS recency_days";

        $sql = "
            SELECT
                -- Recency: จำนวนวันที่ห่างจากวันปัจจุบันถึงวันเข้ารับล่าสุด
                {$recency_expr},
                -- Total Jobs: จำนวนงานทั้งหมด
                COUNT(id) AS total_jobs,
                -- Total Value: ยอดเงินรวมทั้งหมด
                COALESCE(SUM(total), 0) AS total_value
            FROM
                pickup_jobs
            WHERE
                customer_id = :customer_id
        ";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':customer_id' => $id]);
            $stats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // ถ้าลูกค้ายังไม่เคยมีงานเลย, fetch จะคืนค่า null, ดังนั้นเราต้องตั้งค่า default ให้
            if (empty($stats) || $stats['total_jobs'] == 0) {
                return [
                    'recency_days' => null,
                    'total_jobs' => 0,
                    'total_value' => 0.0,
                ];
            }
            
            return $stats;
        } catch (PDOException $e) {
            error_log("Customer Stats Error: " . $e->getMessage());
            return [
                'recency_days' => 'N/A',
                'total_jobs' => 'N/A',
                'total_value' => 'N/A',
            ];
        }
    }

        // --- ฟังก์ชันใหม่ที่เพิ่มเข้ามาสำหรับหน้า create_job.php ---

    /**
     * ดึงรายชื่อผู้ดูแล (caretaker) ที่ไม่ซ้ำกันทั้งหมด
     * @return array รายชื่อผู้ดูแล
     */
    public function getUniqueCaretakers(): array {
        try {
            $sql = "SELECT DISTINCT caretaker 
                    FROM customers 
                    WHERE caretaker IS NOT NULL AND caretaker != '' 
                    ORDER BY caretaker ASC";
            $stmt = $this->pdo->query($sql);
            return $stmt->fetchAll(PDO::FETCH_COLUMN); // คืนค่าเป็น Array [ "ชื่อ A", "ชื่อ B" ]
        } catch (PDOException $e) {
            error_log("Get Unique Caretakers Error: " . $e->getMessage());
            return []; // คืนค่า Array ว่างถ้ามีปัญหา
        }
    }

    /**
     * ดึงข้อมูลที่อยู่หลัก (Primary Location) ของลูกค้า
     * @param int $customerId ID ของลูกค้า
     * @return array|null ข้อมูลที่อยู่ หรือ null ถ้าไม่พบ
     */
    public function getPrimaryLocation(int $customerId): ?array {
        try {
            $sql = "SELECT * FROM customer_locations 
                    WHERE customer_id = :customer_id AND is_primary = 1
                    LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':customer_id' => $customerId]);
            $location = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($location) {
                return $location;
            }

            // ถ้าไม่มีที่อยู่หลัก, ให้ดึงที่อยู่แรกสุดที่เจอแทน
            $sql_any = "SELECT * FROM customer_locations 
                        WHERE customer_id = :customer_id
                        ORDER BY id ASC
                        LIMIT 1";
            $stmt_any = $this->pdo->prepare($sql_any);
            $stmt_any->execute([':customer_id' => $customerId]);
            $any_location = $stmt_any->fetch(PDO::FETCH_ASSOC);
            
            return $any_location ?: null; // คืนค่าที่อยู่แรกที่เจอ หรือ null ถ้าไม่มีเลย

        } catch (PDOException $e) {
            error_log("Get Primary Location Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * ดึงกลุ่มลูกค้าที่ไม่ซ้ำกันทั้งหมดจากฐานข้อมูล
     * @return array รายชื่อกลุ่มลูกค้า
     */
    public function getUniqueCustomerGroups(): array {
        try {
            $sql = "SELECT DISTINCT customer_group 
                    FROM customers 
                    WHERE customer_group IS NOT NULL AND customer_group != '' 
                    ORDER BY customer_group ASC";
            $stmt = $this->pdo->query($sql);
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            error_log("Get Unique Customer Groups Error: " . $e->getMessage());
            return [];
        }
    }
}

