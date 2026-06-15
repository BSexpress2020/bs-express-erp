<?php

class JobManager {
    private $db;
    private $user;

    public function __construct($db = null, $user = null) {
        $this->db = $db ?: Database::getInstance()->getConnection();
        $this->user = $user;
    }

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
                0.00 AS total,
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
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':customer_id', $customer_id, PDO::PARAM_INT);
            $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Get Jobs By Customer ID Error: " . $e->getMessage());
            return [];
        }
    }

    // --- ใส่ฟังก์ชันอื่นๆ ของ JobManager ที่คุณมีอยู่แล้วต่อจากตรงนี้ (เช่น getRFMData) ---

}
