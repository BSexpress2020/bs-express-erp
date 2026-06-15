<?php
class NotificationManager {
    private $pdo;

    public function __construct() {
        $this->pdo = Database::getInstance()->getConnection();
    }

    public function getNotifications(int $userId, int $limit = 25, bool $onlyUnread = false): array {
        try {
            $sql = "SELECT * FROM notifications WHERE user_id = ?";
            if ($onlyUnread) {
                $sql .= " AND is_read = 0";
            }
            $sql .= " ORDER BY created_at DESC LIMIT ?";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(1, $userId, PDO::PARAM_INT);
            $stmt->bindValue(2, $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error getting notifications: " . $e->getMessage());
            return [];
        }
    }
    
    public function getUnreadNotificationCount(int $userId): int {
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(id) FROM notifications WHERE user_id = ? AND is_read = 0");
            $stmt->execute([$userId]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("Error counting unread notifications: " . $e->getMessage());
            return 0;
        }
    }

    public function markNotificationAsRead(int $notificationId, int $userId): bool {
        try {
            $stmt = $this->pdo->prepare("UPDATE notifications SET is_read = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?");
            return $stmt->execute([$notificationId, $userId]);
        } catch (PDOException $e) {
            error_log("Error marking notification as read: " . $e->getMessage());
            return false;
        }
    }
    
    public function markAllNotificationsAsRead(int $userId): bool {
        try {
            $stmt = $this->pdo->prepare("UPDATE notifications SET is_read = 1, updated_at = CURRENT_TIMESTAMP WHERE user_id = ? AND is_read = 0");
            return $stmt->execute([$userId]);
        } catch (PDOException $e) {
            error_log("Error marking all notifications as read: " . $e->getMessage());
            return false;
        }
    }

    public function create(array $data): bool {
        if (empty($data['user_id']) || empty($data['message'])) {
            return false;
        }

        return $this->createNotification(
            (int) $data['user_id'],
            $data['message'],
            $data['link'] ?? '#',
            $data['type'] ?? 'info'
        );
    }

    public function createNotification(int $userId, string $message, string $link = '#', string $type = 'info'): bool {
        try {
            $sql = "INSERT INTO notifications (user_id, message, link, type, is_read, created_at, updated_at) 
                    VALUES (?, ?, ?, ?, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([$userId, $message, $link, $type]);
        } catch (PDOException $e) {
            error_log("Error creating notification: " . $e->getMessage());
            return false;
        }
    }

    public function getNotificationById(int $notificationId): ?array {
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM notifications WHERE id = ?");
            $stmt->execute([$notificationId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (PDOException $e) {
            error_log("Error getting notification by id: " . $e->getMessage());
            return null;
        }
    }

    public function markAsRead(int $notificationId): bool {
        try {
            $stmt = $this->pdo->prepare("UPDATE notifications SET is_read = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            return $stmt->execute([$notificationId]);
        } catch (PDOException $e) {
            error_log("Error marking notification as read: " . $e->getMessage());
            return false;
        }
    }

    public function logActivity(string $action, string $details, ?int $userId = null): bool {
        // Implementation for logActivity if needed.
        return true; 
    }
}
