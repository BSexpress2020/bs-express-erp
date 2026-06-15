<?php
// includes/UserManager.php
class UserManager {
    private $pdo;

    public function __construct() {
        $this->pdo = getPDO();
    }

    /**
     * Authenticate a user
     * @param string $usernameOrEmail Username or email
     * @param string $password Plain text password
     * @return array|string|bool User data array, 'not_approved' if not approved, false on failure
     */
    public function login($usernameOrEmail, $password) {
        $sql = "SELECT id, username, full_name, email, password as hashedPassword, role, is_approved
                FROM users WHERE (username = :identifier OR email = :identifier)";
        $stmt = $this->pdo->prepare($sql);
        try {
            $stmt->execute([':identifier' => $usernameOrEmail]);
            $user = $stmt->fetch();
            if ($user && password_verify($password, $user['hashedPassword'])) {
                if ($user['is_approved'] != 1) {
                    return 'not_approved';
                }
                unset($user['hashedPassword']);
                return $user;
            }
            return false;
        } catch (PDOException $e) {
            error_log("Login Exception (" . __METHOD__ . "): " . $e->getMessage());
            return false;
        }
    }

    /**
     * Register a new user
     * @param string $username Unique username
     * @param string $email Unique email address
     * @param string $password Plain text password
     * @param string $full_name User's full name
     * @param string $role User role (default: 'user')
     * @return int|string New user ID, 'exists' if user already exists, false on failure
     */
    public function registerUser($username, $email, $password, $full_name, $role = 'user') {
        $stmt_check = $this->pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt_check->execute([$username, $email]);
        if ($stmt_check->fetch()) { return 'exists'; }

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $sql = "INSERT INTO users (username, email, password, full_name, role, created_at, updated_at)
                VALUES (:username, :email, :password, :full_name, :role, :created_at, :updated_at)";
        $stmt = $this->pdo->prepare($sql);
        $current_time = date('Y-m-d H:i:s');
        try {
            $stmt->execute([
                ':username' => $username, ':email' => $email, ':password' => $hashedPassword,
                ':full_name' => $full_name, ':role' => $role,
                ':created_at' => $current_time, ':updated_at' => $current_time
            ]);
            return $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log("Register User Exception (" . __METHOD__ . "): " . $e->getMessage());
            return false;
        }
    }

    /**
     * Update user profile information
     * @param int $user_id User ID
     * @param string $full_name Updated full name
     * @param string $email Updated email address
     * @return bool|string True on success, false on failure, 'email_exists' if email is taken
     */
    public function updateProfile($user_id, $full_name, $email) {
        $stmt_check_email = $this->pdo->prepare("SELECT id FROM users WHERE email = :email AND id != :user_id");
        $stmt_check_email->execute([':email' => $email, ':user_id' => $user_id]);
        if ($stmt_check_email->fetch()) { return 'email_exists'; }

        $sql = "UPDATE users SET full_name = :full_name, email = :email, updated_at = :updated_at WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        try {
            if ($stmt->execute([':full_name' => $full_name, ':email' => $email, ':updated_at' => date('Y-m-d H:i:s'), ':id' => $user_id])) {
                $_SESSION['full_name'] = $full_name;
                $_SESSION['email'] = $email;
                return true;
            }
            return false;
        } catch (PDOException $e) {
            error_log("Update Profile Exception (" . __METHOD__ . "): " . $e->getMessage());
            return false;
        }
    }

    /**
     * Change user password
     * @param int $user_id User ID
     * @param string $old_password Current password (plain text)
     * @param string $new_password New password (plain text)
     * @return bool True on success, false on failure
     */
    public function changePassword($user_id, $old_password, $new_password) {
        $stmt_old_pass = $this->pdo->prepare("SELECT password as hashedPassword FROM users WHERE id = :id");
        $stmt_old_pass->execute([':id' => $user_id]);
        $user = $stmt_old_pass->fetch();
        if ($user && password_verify($old_password, $user['hashedPassword'])) {
            $new_hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $sql = "UPDATE users SET password = :new_password, updated_at = :updated_at WHERE id = :id";
            $stmt_update = $this->pdo->prepare($sql);
            try {
                return $stmt_update->execute([':new_password' => $new_hashed_password, ':updated_at' => date('Y-m-d H:i:s'), ':id' => $user_id]);
            } catch (PDOException $e) {
                error_log("Change Password Exception (" . __METHOD__ . "): " . $e->getMessage());
                return false;
            }
        }
        return false;
    }

    /**
     * Record the user's login time
     * @param int $user_id User ID
     * @return bool True on success, false on failure
     */
    public function recordLoginTime($user_id) {
        $sql = "UPDATE users SET last_login = :last_login WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        try {
            if ($stmt->execute([':last_login' => date('Y-m-d H:i:s'), ':id' => $user_id])) {
                $_SESSION['last_login'] = date('Y-m-d H:i:s');
                return true;
            }
            return false;
        } catch (PDOException $e) {
            error_log("Record Login Time Exception (" . __METHOD__ . "): " . $e->getMessage());
            return false;
        }
    }

    /**
     * Find a user by their ID
     * @param int $user_id User ID
     * @return array|bool Associative array of user data or false if not found
     */
    public function findUserById($user_id) {
        $stmt = $this->pdo->prepare("SELECT id, username, full_name, email, role, is_approved, created_at, last_login FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        return $stmt->fetch();
    }

    /**
     * Get all users with pagination and search
     * @param string $searchTerm Search term for username, name, email, or role
     * @param int $page Page number for pagination
     * @param int $perPage Number of users per page
     * @param string $orderBy Column to order by
     * @param string $orderDir Direction to order (ASC or DESC)
     * @return array Array containing 'users' and 'total' count
     */
    public function getAllUsers($searchTerm = '', $page = 1, $perPage = 10, $orderBy = 'created_at', $orderDir = 'DESC') {
        $offset = ($page - 1) * $perPage;
        if ($offset < 0) $offset = 0;

        $baseSql = "FROM users";
        $whereClause = "";
        $params = [];

        if (!empty($searchTerm)) {
            $whereClause = " WHERE (username LIKE :searchTerm OR full_name LIKE :searchTerm OR email LIKE :searchTerm OR role LIKE :searchTerm)";
            $params[':searchTerm'] = '%' . $searchTerm . '%';
        }

        $allowedOrderByColumns = ['id', 'username', 'full_name', 'email', 'role', 'created_at', 'last_login', 'is_approved'];
        if (!in_array(strtolower($orderBy), $allowedOrderByColumns)) $orderBy = 'created_at';
        if (!in_array(strtoupper($orderDir), ['ASC', 'DESC'])) $orderDir = 'DESC';

        $sql = "SELECT id, username, full_name, email, role, is_approved, created_at, last_login " . $baseSql . $whereClause .
               " ORDER BY " . $orderBy . " " . $orderDir . " LIMIT :limit OFFSET :offset";
        $countSql = "SELECT COUNT(*) " . $baseSql . $whereClause;

        $users = [];
        $totalUsers = 0;

        try {
            $stmt = $this->pdo->prepare($sql);
            if (!empty($searchTerm)) $stmt->bindValue(':searchTerm', $params[':searchTerm']);
            $stmt->bindValue(':limit', (int) $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', (int) $offset, PDO::PARAM_INT);
            $stmt->execute();
            $users = $stmt->fetchAll();

            $countStmt = $this->pdo->prepare($countSql);
            if (!empty($searchTerm)) $countStmt->bindValue(':searchTerm', $params[':searchTerm']);
            $countStmt->execute();
            $totalUsers = (int) $countStmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("GetAllUsers Exception (" . __METHOD__ . "): " . $e->getMessage());
        }

        return ['users' => $users, 'total' => $totalUsers];
    }

    /**
     * Approve a user account
     * @param int $userId User ID to approve
     * @return bool True on success, false on failure
     */
    public function approveUser($userId) {
        $sql = "UPDATE users SET is_approved = 1, updated_at = :updated_at WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        try {
            return $stmt->execute([':updated_at' => date('Y-m-d H:i:s'), ':id' => $userId]);
        } catch (PDOException $e) {
            error_log("ApproveUser Exception (" . __METHOD__ . "): " . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete a user account
     * @param int $userIdToDelete ID of user to delete
     * @param int $currentAdminId ID of the admin performing the deletion
     * @return bool|string True on success, false on failure, 'self_delete' if trying to delete self, 'last_admin' if trying to delete last admin
     */
    public function deleteUser($userIdToDelete, $currentAdminId) {
        if ($userIdToDelete == $currentAdminId) return 'self_delete';

        $stmt_check_admin = $this->pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin'");
        $stmt_check_admin->execute();
        $adminCount = (int) $stmt_check_admin->fetchColumn();

        $userToDelete = $this->findUserById($userIdToDelete);
        if ($userToDelete && $userToDelete['role'] === 'admin' && $adminCount <= 1) {
            return 'last_admin';
        }

        $sql = "DELETE FROM users WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        try {
            return $stmt->execute([':id' => $userIdToDelete]);
        } catch (PDOException $e) {
            error_log("DeleteUser Exception (" . __METHOD__ . "): " . $e->getMessage());
            return false;
        }
    }

    /**
     * ดึงจำนวนการแจ้งเตือนที่ยังไม่อ่านของผู้ใช้
     * @param int $user_id รหัสผู้ใช้
     * @return int จำนวนการแจ้งเตือนที่ยังไม่อ่าน หรือ 0 ถ้ามีข้อผิดพลาด
     */
    public function getUnreadNotificationCount($user_id) {
        $user_id = (int)$user_id;
        if ($user_id <= 0) {
            return 0;
        }

        $sql = "SELECT COUNT(id) as unread_count FROM notifications WHERE user_id = :user_id AND is_read = 0";
        $stmt = $this->pdo->prepare($sql);
        try {
            $stmt->execute([':user_id' => $user_id]);
            $result = $stmt->fetch();
            return $result ? (int)$result['unread_count'] : 0;
        } catch (PDOException $e) {
            error_log("Error getting unread notification count: " . $e->getMessage());
            return 0;
        }
    }
}
?>
