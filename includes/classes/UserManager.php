<?php
// includes/classes/UserManager.php

class UserManager {
    private $pdo;

    public function __construct() {
        $this->pdo = Database::getInstance()->getConnection();
    }

    public function getUserById(int $id, array $columns = ['*']): ?array {
        $column_list = implode(', ', $columns);
        $stmt = $this->pdo->prepare("SELECT $column_list FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    public function getUserByUsernameOrEmail(string $identifier): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$identifier, $identifier]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }
    
    public function findUserByUsernameOrEmail(string $username, string $email) {
        $sql = "SELECT * FROM users WHERE username = :username OR email = :email LIMIT 1";
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':username' => $username, ':email' => $email]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Find user error: " . $e->getMessage());
            return false;
        }
    }

    public function getAllUsers(string $searchTerm = '', int $page = 1, int $limit = 15): array {
        $params = [];
        $sql_where = '';
        if (!empty($searchTerm)) {
            $sql_where = "WHERE username LIKE :search OR full_name LIKE :search OR email LIKE :search";
            $params[':search'] = "%$searchTerm%";
        }

        $stmt_total = $this->pdo->prepare("SELECT COUNT(id) FROM users $sql_where");
        $stmt_total->execute($params);
        $total = (int) $stmt_total->fetchColumn();

        $sql = "SELECT * FROM users $sql_where ORDER BY created_at DESC";
        if ($limit > 0) {
            $offset = ($page - 1) * $limit;
            $sql .= " LIMIT :limit OFFSET :offset";
        }
        
        $stmt_data = $this->pdo->prepare($sql);
        
        if (!empty($searchTerm)) {
            $stmt_data->bindValue(':search', "%$searchTerm%");
        }
        if ($limit > 0) {
            $stmt_data->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt_data->bindValue(':offset', $offset, PDO::PARAM_INT);
        }
        
        $stmt_data->execute();
        $users = $stmt_data->fetchAll(PDO::FETCH_ASSOC);
        
        return ['users' => $users, 'total' => $total];
    }

    public function saveUser(array $data, ?int $id = null): array {
        $username = sanitize($data['username'] ?? '');
        $fullName = sanitize($data['full_name'] ?? '');
        $email = filter_var($data['email'] ?? '', FILTER_SANITIZE_EMAIL);
        $role = in_array($data['role'] ?? 'user', ['user', 'admin', 'driver']) ? $data['role'] : 'user';
        $isApproved = isset($data['is_approved']) && $data['is_approved'] == 1 ? 1 : 0;
        $password = $data['password'] ?? '';
        $passwordConfirm = $data['password_confirm'] ?? ($data['password'] ?? '');

        if (empty($username) || empty($fullName) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'กรุณากรอก Username, ชื่อ-นามสกุล และอีเมลให้ถูกต้อง'];
        }
        if ($id === null && empty($password)) {
             return ['success' => false, 'message' => 'กรุณากำหนดรหัสผ่านสำหรับผู้ใช้ใหม่'];
        }
        if (!empty($password)) {
            if (strlen($password) < 6) { return ['success' => false, 'message' => 'รหัสผ่านต้องมีความยาวอย่างน้อย 6 ตัวอักษร']; }
            if ($password !== $passwordConfirm) { return ['success' => false, 'message' => 'รหัสผ่านและการยืนยันรหัสผ่านไม่ตรงกัน']; }
        }

        $stmtCheckUser = $this->pdo->prepare("SELECT id FROM users WHERE username = :username" . ($id ? " AND id != :id" : ""));
        $paramsCheckUser = [':username' => $username];
        if ($id) $paramsCheckUser[':id'] = $id;
        $stmtCheckUser->execute($paramsCheckUser);
        if ($stmtCheckUser->fetch()) {
            return ['success' => false, 'message' => 'มี Username นี้อยู่ในระบบแล้ว'];
        }

        $stmtCheckEmail = $this->pdo->prepare("SELECT id FROM users WHERE email = :email" . ($id ? " AND id != :id" : ""));
        $paramsCheckEmail = [':email' => $email];
        if ($id) $paramsCheckEmail[':id'] = $id;
        $stmtCheckEmail->execute($paramsCheckEmail);
        if ($stmtCheckEmail->fetch()) {
            return ['success' => false, 'message' => 'มี Email นี้อยู่ในระบบแล้ว'];
        }

        try {
            if ($id) {
                $sql = "UPDATE users SET username = :username, full_name = :full_name, email = :email, role = :role, is_approved = :is_approved, updated_at = CURRENT_TIMESTAMP";
                $params = [
                    ':username' => $username, 
                    ':full_name' => $fullName, 
                    ':email' => $email, 
                    ':role' => $role, 
                    ':is_approved' => $isApproved, 
                    ':id' => $id
                ];
                if (!empty($password)) {
                    $sql .= ", password = :password";
                    $params[':password'] = password_hash($password, PASSWORD_DEFAULT);
                }
                $sql .= " WHERE id = :id";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
            } else {
                $sql = "INSERT INTO users (username, full_name, email, password, role, is_approved, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
                $stmt = $this->pdo->prepare($sql);
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt->execute([$username, $fullName, $email, $hashed_password, $role, $isApproved]);
            }
            return ['success' => true, 'message' => 'บันทึกข้อมูลสำเร็จ'];
        } catch (PDOException $e) {
            error_log("Save User Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $e->getMessage()];
        }
    }
    
    public function login(string $identifier, string $password): array {
        if (empty($identifier) || empty($password)) {
            return ['success' => false, 'message' => 'กรุณากรอก Username และรหัสผ่าน'];
        }
        try {
            $user = $this->getUserByUsernameOrEmail($identifier);
            if (!$user) {
                return ['success' => false, 'message' => 'ไม่พบผู้ใช้นี้ในระบบ'];
            }
            if (!password_verify($password, $user['password'])) {
                return ['success' => false, 'message' => 'รหัสผ่านไม่ถูกต้อง'];
            }
            if ($user['is_approved'] != 1) {
                return ['success' => false, 'message' => 'บัญชีของคุณยังไม่ได้รับการอนุมัติ'];
            }
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $this->updateLastLogin($user['id']);
            return ['success' => true, 'message' => 'เข้าสู่ระบบสำเร็จ'];
        } catch (PDOException $e) {
            error_log("Login error: " . $e->getMessage());
            return ['success' => false, 'message' => 'เกิดข้อผิดพลาดกับระบบ กรุณาลองใหม่อีกครั้ง'];
        }
    }

    public function updateProfile(int $userId, string $fullName, string $email) {
        $stmt_check = $this->pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt_check->execute([$email, $userId]);
        if ($stmt_check->fetch()) {
            return 'email_exists';
        }

        try {
            $stmt_update = $this->pdo->prepare(
                "UPDATE users SET full_name = ?, email = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?"
            );
            return $stmt_update->execute([$fullName, $email, $userId]);
        } catch (PDOException $e) {
            error_log("Update Profile Error: " . $e->getMessage());
            return false;
        }
    }

    public function changePassword(int $userId, string $oldPassword, string $newPassword): bool {
        $user = $this->getUserById($userId, ['password']);
        if (!$user) {
            return false;
        }

        if (password_verify($oldPassword, $user['password'])) {
            $newHashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            try {
                $stmt = $this->pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                return $stmt->execute([$newHashedPassword, $userId]);
            } catch (PDOException $e) {
                error_log("Change Password Error: " . $e->getMessage());
                return false;
            }
        }
        return false;
    }

    public function approveUser(int $id): bool {
        $stmt = $this->pdo->prepare("UPDATE users SET is_approved = 1 WHERE id = ?");
        return $stmt->execute([$id]);
    }
    
    public function deleteUser(int $id_to_delete, int $current_user_id) {
        if ($id_to_delete === $current_user_id) {
            return 'self_delete';
        }
        try {
            $stmt = $this->pdo->prepare("DELETE FROM users WHERE id = ?");
            return $stmt->execute([$id_to_delete]);
        } catch (PDOException $e) {
            error_log("Delete User Error: " . $e->getMessage());
            return false;
        }
    }

    public function updateLastLogin(int $id): bool {
        $stmt = $this->pdo->prepare("UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function registerUser($username, $email, $password, $fullName) {
        $data = [
            'username' => $username,
            'email' => $email,
            'full_name' => $fullName,
            'password' => $password,
            'password_confirm' => $password,
            'role' => 'user',
            'is_approved' => 0
        ];
        $result = $this->saveUser($data);
        if ($result['success']) {
            return $this->pdo->lastInsertId();
        } elseif (isset($result['message']) && strpos($result['message'], 'อยู่ในระบบแล้ว') !== false) {
            return 'exists';
        } else {
            return false;
        }
    }

    public function getAvailableDriversForStaff(): array {
        $sql = "SELECT u.id, u.full_name, u.username 
                FROM users u
                WHERE u.role = 'driver' 
                  AND u.is_approved = 1
                  AND u.id NOT IN (SELECT user_id FROM delivery_staff WHERE user_id IS NOT NULL)
                ORDER BY u.full_name, u.username";
        try {
            $stmt = $this->pdo->query($sql);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Get Available Drivers Error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * อัปเดต URL รูปโปรไฟล์ของผู้ใช้ในฐานข้อมูล
     * @param int $id ID ของผู้ใช้
     * @param string $avatar_url URL ใหม่ของรูปโปรไฟล์
     * @return bool True ถ้าสำเร็จ, False ถ้าล้มเหลว
     */
    public function updateAvatar($id, $avatar_url) {
        try {
            $stmt = $this->pdo->prepare("UPDATE users SET avatar_url = ? WHERE id = ?");
            return $stmt->execute([$avatar_url, $id]);
        } catch (PDOException $e) {
            error_log("UserManager->updateAvatar Error: " . $e->getMessage());
            return false;
        }
    }
}
