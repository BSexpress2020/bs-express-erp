<?php

class AnalyticsManager
{
    private $db;
    private $user;

    public function __construct($db, $user)
    {
        $this->db = $db;
        $this->user = $user;
    }

    /**
     * [NEW FUNCTION]
     * ดึงรายชื่อ customer_group ที่มีทั้งหมด
     * @return array
     */
    public function getAvailableCustomerGroups()
    {
        try {
            $stmt = $this->db->query("SELECT DISTINCT customer_group FROM pickup_jobs WHERE customer_group IS NOT NULL AND customer_group != '' ORDER BY customer_group ASC");
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {
            error_log("AnalyticsManager Error: Could not fetch customer groups. " . $e->getMessage());
            return []; // Return empty array on failure
        }
    }


    /**
     * คำนวณข้อมูล RFM และแบ่งกลุ่มลูกค้าจากข้อมูลจริง
     * @param array $filters
     * @param int $page
     * @param int $limit
     * @return array
     */
    public function calculateRFM($filters, $page, $limit)
    {
        // 1. ดึงข้อมูลดิบ (Raw RFM Data) จากฐานข้อมูล

        // --- Build dynamic WHERE clause and parameters ---
        $params = [
            ':start_date' => $filters['start_date'],
            ':end_date' => $filters['end_date']
        ];
        $whereClause = "pj.job_date BETWEEN :start_date AND :end_date";

        // ADDED: Handle customer_group filter
        if (!empty($filters['customer_group']) && $filters['customer_group'] !== 'all') {
            $whereClause .= " AND pj.customer_group = :customer_group";
            $params[':customer_group'] = $filters['customer_group'];
        }
        // --- End dynamic build ---


        // **ปรับปรุง:** ตั้งค่า Monetary (M) ให้เป็น 0 ชั่วคราวตามคำขอ
        $sql = "
            SELECT
                c.id AS customer_id,
                c.branch_name,
                c.branch_code,
                MAX(pj.job_date) AS last_job_date,
                COUNT(DISTINCT pj.id) AS frequency_count,
                0 AS monetary_value
            FROM
                customers c
            JOIN
                pickup_jobs pj ON c.id = pj.customer_id
            WHERE
                $whereClause
            GROUP BY
                c.id, c.branch_name, c.branch_code
            HAVING 
                frequency_count > 0
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rawCustomers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rawCustomers)) {
            return ['customers' => [], 'segments' => [], 'total' => 0, 'totalPages' => 0];
        }

        // คำนวณ Recency (จำนวนวันที่ห่างจากวันล่าสุด)
        $baseDate = new DateTime($filters['end_date']);
        foreach ($rawCustomers as $key => $customer) {
            $lastDate = new DateTime($customer['last_job_date']);
            $rawCustomers[$key]['recency_days'] = $lastDate->diff($baseDate)->days;
        }

        // 2. ให้คะแนน (Scoring)
        $segments = (int)$filters['segments'];
        $scoredCustomers = $this->scoreRFM($rawCustomers, $segments);
        
        // 3. แบ่งกลุ่ม (Segmentation)
        $segmentedCustomers = [];
        foreach ($scoredCustomers as $customer) {
            $customer['rfm_score'] = "{$customer['r_score']}{$customer['f_score']}{$customer['m_score']}";
            $customer['segment'] = $this->getSegmentName($customer['r_score'], $customer['f_score'], $customer['m_score']);
            $segmentedCustomers[] = $customer;
        }

        // 4. สรุปผล (Summarize) สำหรับการ์ดแสดงผล
        $segmentSummary = $this->summarizeSegments($segmentedCustomers);
        
        // 5. กรองข้อมูล (Filtering) ตามช่องค้นหาและ Dropdown
        $filteredCustomers = $this->applyFilters($segmentedCustomers, $filters);

        // 6. จัดเรียงข้อมูล (Sorting)
        $sortedCustomers = $this->applySorting($filteredCustomers, $filters);
        
        $totalCustomers = count($sortedCustomers);

        // 7. แบ่งหน้า (Pagination)
        $offset = ($page - 1) * $limit;
        $paginatedCustomers = array_slice($sortedCustomers, $offset, $limit);

        return [
            'customers' => $paginatedCustomers,
            'segments' => $segmentSummary,
            'total' => $totalCustomers,
            'totalPages' => ceil($totalCustomers / $limit),
        ];
    }

    /**
     * ให้คะแนน R, F, M โดยแบ่งกลุ่มข้อมูล
     */
    private function scoreRFM(array $customers, int $numSegments): array
    {
        // แยกค่า R, F, M ออกมาเพื่อจัดเรียง
        $recency = array_column($customers, 'recency_days', 'customer_id');
        $frequency = array_column($customers, 'frequency_count', 'customer_id');
        $monetary = array_column($customers, 'monetary_value', 'customer_id');

        // เรียง Recency จากน้อยไปมาก (ยิ่งน้อยยิ่งดี)
        asort($recency);
        // เรียง Frequency และ Monetary จากมากไปน้อย (ยิ่งมากยิ่งดี)
        arsort($frequency);
        arsort($monetary);

        // สร้างตารางคะแนน
        $rScores = $this->calculateScores($recency, $numSegments, true); // Invert scoring for recency
        $fScores = $this->calculateScores($frequency, $numSegments);
        $mScores = $this->calculateScores($monetary, $numSegments);
        
        // นำคะแนนกลับไปใส่ใน Array หลัก
        foreach ($customers as $key => $customer) {
            $customerId = $customer['customer_id'];
            $customers[$key]['r_score'] = $rScores[$customerId] ?? 1;
            $customers[$key]['f_score'] = $fScores[$customerId] ?? 1;
            $customers[$key]['m_score'] = $mScores[$customerId] ?? 1;
        }
        
        return $customers;
    }

    /**
     * คำนวณคะแนนสำหรับแต่ละมิติ (R, F, M)
     */
    private function calculateScores(array $data, int $numSegments, bool $invert = false): array
    {
        $scores = [];
        $totalItems = count($data);
        if ($totalItems == 0) return [];

        // ถ้าทุกค่าเหมือนกันหมด (เช่น กรณี Monetary เป็น 0 ทั้งหมด) ให้คะแนนเท่ากันหมด
        if (count(array_unique($data)) === 1) {
            // ให้คะแนนสูงสุดสำหรับ R (น้อย = ดี) และ F, M (มาก = ดี)
            // สำหรับ R: น้อยคือดี -> ได้คะแนนสูงสุด
            // สำหรับ F,M: มากคือดี -> ได้คะแนนสูงสุด
            $score = $invert ? $numSegments : $numSegments; 

            foreach (array_keys($data) as $customerId) {
                $scores[$customerId] = $score;
            }
            return $scores;
        }

        $segmentSize = ceil($totalItems / $numSegments);
        $chunkedData = array_chunk(array_keys($data), $segmentSize, true);

        foreach ($chunkedData as $index => $customerIds) {
            if ($invert) {
                 // สำหรับ Recency: index 0 (ค่าน้อยสุด) ได้คะแนนสูงสุด ($numSegments)
                 $score = $numSegments - $index;
            } else {
                 // สำหรับ Frequency/Monetary: index 0 (ค่ามากสุด) ได้คะแนนสูงสุด ($numSegments)
                 $score = $numSegments - $index;
            }

            foreach ($customerIds as $customerId) {
                $scores[$customerId] = $score;
            }
        }
        return $scores;
    }

    /**
     * กำหนดชื่อกลุ่มจากคะแนน RFM ตามรูปภาพ
     * โดยสมมติว่า R, F, M มีค่า 1-5 (5 ดีที่สุด)
     */
    private function getSegmentName($r, $f, $m): string
    {
        // Champions: R สูง, F สูง (ส่งพัสดุล่าสุด, บ่อย)
        if ($r >= 4 && $f >= 4) return 'Champions';
        // Loyal: R กลาง-สูง, F กลาง-สูง (ส่งพัสดุค่อนข้างล่าสุด, ค่อนข้างบ่อย)
        if (($r >= 3 && $f >= 3) && !($r >=4 && $f >=4)) return 'Loyal';

        // Cannot Lose Them: R ต่ำ, F สูง (ไม่ส่งมานาน, แต่เคยส่งบ่อย)
        if ($r <= 2 && $f >= 4) return 'Cannot Lose Them';
        // At Risk: R ต่ำ, F กลาง (ไม่ส่งมานาน, เคยส่งปานกลาง)
        if ($r <= 2 && ($f >= 2 && $f <= 3)) return 'At Risk';
        // Hibernating: R ต่ำ, F ต่ำ (ไม่ส่งมานาน, ไม่ค่อยส่ง)
        if ($r <= 2 && $f <= 1) return 'Hibernating';


        // New Customers: R สูง, F ต่ำ (เพิ่งเริ่มส่ง, ยังไม่บ่อย)
        if ($r >= 4 && $f <= 1) return 'New Customers';
        // Promising: R กลาง, F กลาง (ส่งค่อนข้างล่าสุด, ส่งปานกลาง)
        if (($r >= 3 && $r <= 3) && ($f >= 2 && $f <= 3)) return 'Promising';
        // About To Sleep: R กลาง, F ต่ำ (ส่งเมื่อไม่นานมาก, แต่ไม่บ่อย และเริ่มห่าง)
        if (($r >= 3 && $r <= 3) && $f <= 1) return 'About To Sleep';


        // Need Attention: กลุ่มที่ยังไม่เข้าข่ายชัดเจน แต่ต้องการการดูแล
        return 'Need Attention';
    }

    /**
     * สรุปจำนวนลูกค้าในแต่ละกลุ่ม
     */
    private function summarizeSegments(array $customers): array
    {
        $summary = [];
        $allSegments = [];
        $colors = [
            'Champions' => 'primary', // Champions on top right, changed to primary for consistency
            'Loyal' => 'secondary',
            'Cannot Lose Them' => 'danger',
            'At Risk' => 'warning',
            'Hibernating' => 'dark',
            'New Customers' => 'success', // New Customers on bottom right, changed to success
            'Promising' => 'info',
            'About To Sleep' => 'light text-dark',
            'Need Attention' => 'secondary',
        ];

        foreach ($customers as $customer) {
            $segmentName = $customer['segment'];
            $key = strtolower(str_replace(' ', '_', $segmentName));
            if (!isset($summary[$key])) {
                $summary[$key] = ['count' => 0, 'color' => $colors[$segmentName] ?? 'secondary'];
            }
            $summary[$key]['count']++;
            if (!in_array($segmentName, $allSegments)) {
                $allSegments[] = $segmentName;
            }
        }
        sort($allSegments);
        $summary['all_segments'] = $allSegments;
        return $summary;
    }

    private function applyFilters(array $customers, array $filters): array
    {
        $filtered = $customers;

        if (!empty($filters['search'])) {
            $search = strtolower($filters['search']);
            $filtered = array_filter($filtered, function ($cust) use ($search) {
                return strpos(strtolower($cust['branch_name']), $search) !== false ||
                       strpos(strtolower($cust['branch_code']), $search) !== false;
            });
        }

        if ($filters['segment_filter'] !== 'all') {
            $segmentFilter = $filters['segment_filter'];
            $filtered = array_filter($filtered, function ($cust) use ($segmentFilter) {
                return $cust['segment'] === $segmentFilter;
            });
        }

        // หมายเหตุ: 'customer_group' filter ถูกจัดการใน SQL query หลักแล้ว (calculateRFM)
        // จึงไม่จำเป็นต้องกรองซ้ำในนี้

        return $filtered;
    }

    private function applySorting(array $customers, array $filters): array
    {
        $sortBy = $filters['sort_by'];
        $sortDir = $filters['sort_dir'] === 'asc' ? 1 : -1;

        usort($customers, function ($a, $b) use ($sortBy, $sortDir) {
            $valA = $a[$sortBy] ?? 0;
            $valB = $b[$sortBy] ?? 0;

            if ($valA == $valB) {
                return 0;
            }
            return ($valA < $valB) ? -$sortDir : $sortDir;
        });

        return $customers;
    }
}