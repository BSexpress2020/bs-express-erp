<?php
class DeliveryStaffManager {
    private $pdo;

    public function __construct() {
        $this->pdo = Database::getInstance()->getConnection();
    }

    public function getStaffById(int $id): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM delivery_staff WHERE id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        // ดึงข้อมูล user ที่เชื่อมโยง (driver) ถ้ามี
        if ($result && !empty($result['user_id'])) {
            $userManager = new UserManager();
            $user = $userManager->getUserById((int)$result['user_id'], ['id', 'full_name', 'username']);
            $result['user'] = $user;
        }
        return $result ?: null;
    }

    public function getAllStaff(string $searchTerm = '', int $page = 1, int $limit = 15, string $status = ''): array {
        $offset = ($page - 1) * $limit;
        $sqlWhere = '';
        $params = [];
        $conditions = [];
        
        if (!empty($searchTerm)) {
            $conditions[] = "(full_name LIKE :search OR nickname LIKE :search OR phone LIKE :search OR license_plate LIKE :search)";
            $params[':search'] = "%$searchTerm%";
        }
        
        if (!empty($status) && $status !== 'all') {
            $conditions[] = "linked_status = :status";
            $params[':status'] = $status;
        }
        
        if (!empty($conditions)) {
            $sqlWhere = "WHERE " . implode(' AND ', $conditions);
        }

        $stmtTotal = $this->pdo->prepare("SELECT COUNT(id) FROM delivery_staff $sqlWhere");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();
        
        $sql = "SELECT * FROM delivery_staff $sqlWhere ORDER BY created_at DESC LIMIT :limit OFFSET :offset";
        $stmt = $this->pdo->prepare($sql);
        
        // Bind search parameter if provided
        if (!empty($searchTerm)) {
            $stmt->bindValue(':search', "%$searchTerm%");
        }
        
        // Bind status parameter if provided
        if (!empty($status) && $status !== 'all') {
            $stmt->bindValue(':status', $status);
        }
        
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $staff = $stmt->fetchAll();
        // ดึงข้อมูล user ที่เชื่อมโยง (driver) ถ้ามี
        $userManager = new UserManager();
        foreach ($staff as &$row) {
            if (!empty($row['user_id'])) {
                $row['user'] = $userManager->getUserById((int)$row['user_id'], ['id', 'full_name', 'username']);
            }
        }
        unset($row);
        return ['staff' => $staff, 'total' => $total];
    }

    public function saveStaff(array $data, ?int $id, int $userId): bool {
        try {
            if ($id) { // Update
                // ตรวจสอบสถานะการเชื่อมโยงบัญชี
                $linked_status = !empty($data['user_id']) ? 'linked' : 'unlinked';
                $sql = "UPDATE delivery_staff SET full_name = ?, nickname = ?, staff_type = ?, phone = ?, license_plate = ?, photo = ?, user_id = ?, linked_status = ? WHERE id = ?";
                $stmt = $this->pdo->prepare($sql);
                return $stmt->execute([
                    $data['full_name'], $data['nickname'], $data['staff_type'],
                    $data['phone'], $data['license_plate'], $data['photo'],
                    !empty($data['user_id']) ? $data['user_id'] : null,
                    $linked_status,
                    $id
                ]);
            } else { // Add
                $linked_status = !empty($data['user_id']) ? 'linked' : 'unlinked';
                $sql = "INSERT INTO delivery_staff (full_name, nickname, staff_type, phone, license_plate, photo, user_id, linked_status, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $this->pdo->prepare($sql);
                return $stmt->execute([
                    $data['full_name'], $data['nickname'], $data['staff_type'],
                    $data['phone'], $data['license_plate'], $data['photo'],
                    !empty($data['user_id']) ? $data['user_id'] : null,
                    $linked_status,
                    $userId
                ]);
            }
        } catch (PDOException $e) {
            error_log("Save Delivery Staff Error: " . $e->getMessage());
            return false;
        }
    }

    public function deleteStaff(int $id): bool {
        try {
            $staff = $this->getStaffById($id);
            if ($staff && !empty($staff['photo'])) {
                $photo_path = UPLOAD_DIR_DELIVERY_STAFF . $staff['photo'];
                if (file_exists($photo_path)) {
                    unlink($photo_path);
                }
            }
            $stmt = $this->pdo->prepare("DELETE FROM delivery_staff WHERE id = ?");
            return $stmt->execute([$id]);
        } catch (PDOException $e) {
            error_log("Delete Delivery Staff Error: " . $e->getMessage());
            return false;
        }
    }
}