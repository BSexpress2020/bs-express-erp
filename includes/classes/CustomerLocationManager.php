<?php
// includes/CustomerLocationManager.php

class CustomerLocationManager {
    private $pdo;

    public function __construct() {
        $this->pdo = Database::getInstance()->getConnection();
    }

    /**
     * ดึงที่อยู่ทั้งหมดของลูกค้า 1 ราย (มีอยู่แล้ว)
     */
    public function getLocationsForCustomer(int $customerId): array {
        $stmt = $this->pdo->prepare("SELECT * FROM customer_locations WHERE customer_id = ? ORDER BY is_primary DESC, id ASC");
        $stmt->execute([$customerId]);
        return $stmt->fetchAll();
    }
    
    /**
     * ดึงข้อมูลที่อยู่ 1 รายการด้วย ID
     */
    public function getLocationById(int $id): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM customer_locations WHERE id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * ดึงข้อมูลจุดเข้ารับทั้งหมดพร้อมข้อมูลลูกค้า (สำหรับแสดงในตาราง)
     */
    public function getAllLocations(array $filters = [], int $page = 1, int $limit = 20): array {
        $where = [];
        $params = [];
        
        // กรองตามลูกค้า
        if (!empty($filters['customer_id'])) {
            $where[] = "cl.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        
        // ค้นหา
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $where[] = "(cl.location_name LIKE ? OR cl.address LIKE ? OR c.branch_name LIKE ? OR c.branch_code LIKE ?)";
            $params = array_merge($params, ["%$search%", "%$search%", "%$search%", "%$search%"]);
        }
        
        // กรองตามจังหวัด
        if (!empty($filters['province'])) {
            $where[] = "cl.province = ?";
            $params[] = $filters['province'];
        }
        
        $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";
        
        // นับจำนวนทั้งหมด
        $countSql = "SELECT COUNT(*) as total FROM customer_locations cl 
                     LEFT JOIN customers c ON cl.customer_id = c.id 
                     $whereClause";
        $countStmt = $this->pdo->prepare($countSql);
        $countStmt->execute($params);
        $total = $countStmt->fetch()['total'];
        
        // คำนวณ offset
        $offset = ($page - 1) * $limit;
        
        // จัดเรียง
        $sortBy = $filters['sort_by'] ?? 'cl.id';
        $sortOrder = strtoupper($filters['sort_order'] ?? 'DESC');
        $allowedSortFields = ['cl.id', 'cl.location_name', 'c.branch_name', 'c.branch_code', 'cl.province', 'cl.created_at'];
        if (!in_array($sortBy, $allowedSortFields)) {
            $sortBy = 'cl.id';
        }
        
        // ดึงข้อมูล
        $sql = "SELECT cl.*, c.branch_name, c.branch_code, c.customer_group 
                FROM customer_locations cl 
                LEFT JOIN customers c ON cl.customer_id = c.id 
                $whereClause 
                ORDER BY $sortBy $sortOrder 
                LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $locations = $stmt->fetchAll();
        
        return [
            'locations' => $locations,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'total_pages' => ceil($total / $limit)
        ];
    }

    /**
     * บันทึกข้อมูลที่อยู่ (สร้างใหม่ หรือ อัปเดต)
     * @param array $data ข้อมูลที่อยู่
     * @param int|null $id ID ของที่อยู่ (ถ้าเป็น null คือการสร้างใหม่)
     * @return int|null ID ของที่อยู่ที่ถูกบันทึก
     */
    public function saveLocation(array $data, ?int $id): ?int {
        // เตรียมข้อมูลที่ต้องการบันทึก (ป้องกัน field ที่ไม่ต้องการ)
        $sql_data = [
            'customer_id'           => $data['customer_id'],
            'address'               => $data['address'],
            'location_name'         => $data['location_name'] ?? null,
            'location_contact_name' => $data['location_contact_name'] ?? null,
            'location_phone'        => $data['location_phone'] ?? null,
            'coordinates'           => $data['coordinates'] ?? null,
            'location_link'         => $data['location_link'] ?? null,
            'is_primary'            => (int)($data['is_primary'] ?? 0),
        ];

        try {
            // ถ้ามี is_primary = 1 มา, ต้องเคลียร์ค่า is_primary ของที่อยู่อื่นๆ ของลูกค้านี้ก่อน
            if ($sql_data['is_primary'] == 1) {
                $this->clearPrimaryFlag($sql_data['customer_id'], $id);
            }

            if ($id) { // --- อัปเดต (Update) ---
                $sql_data['id'] = $id;
                $sql_parts = [];
                foreach (array_keys($sql_data) as $key) {
                    if ($key !== 'id') { // ไม่ต้องอัปเดต id
                       $sql_parts[] = "{$key} = :{$key}";
                    }
                }
                $sql = "UPDATE customer_locations SET " . implode(', ', $sql_parts) . " WHERE id = :id";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($sql_data);
                return $id;

            } else { // --- สร้างใหม่ (Insert) ---
                $columns = implode(', ', array_keys($sql_data));
                $placeholders = ':' . implode(', :', array_keys($sql_data));
                $sql = "INSERT INTO customer_locations ({$columns}) VALUES ({$placeholders})";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($sql_data);
                return (int)$this->pdo->lastInsertId();
            }
        } catch (PDOException $e) {
            error_log("Save Location Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * ลบที่อยู่
     */
    public function deleteLocation(int $id): bool {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM customer_locations WHERE id = ?");
            return $stmt->execute([$id]);
        } catch (PDOException $e) {
            error_log("Delete Location Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * เคลียร์ค่า is_primary ของที่อยู่อื่นๆ ให้เป็น 0
     * เพื่อให้แน่ใจว่าจะมีที่อยู่หลักได้แค่ 1 อันต่อลูกค้า 1 คน
     * @param int $customerId ID ของลูกค้า
     * @param int|null $excludeLocationId ID ของที่อยู่ปัจจุบันที่จะไม่ถูกเคลียร์ค่า
     */
    private function clearPrimaryFlag(int $customerId, ?int $excludeLocationId = null): void {
        $sql = "UPDATE customer_locations SET is_primary = 0 WHERE customer_id = :customer_id";
        $params = [':customer_id' => $customerId];

        if ($excludeLocationId) {
            $sql .= " AND id != :exclude_id";
            $params[':exclude_id'] = $excludeLocationId;
        }
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }
}