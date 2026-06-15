<?php

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date; // Import Date class
use PhpOffice\PhpSpreadsheet\Spreadsheet; // *** เพิ่ม: สำหรับสร้างไฟล์ Error
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;  // *** เพิ่ม: สำหรับสร้างไฟล์ Error
use PhpOffice\PhpSpreadsheet\Cell\Coordinate; // Import Coordinate class for column index resolution

class SalesOrderManager {
    private $pdo;
    private $lastError;

    public function __construct() {
        // ใช้ Database Singleton หรือ getPDO() ตามที่คุณตั้งค่าไว้
        // $this->pdo = Database::getInstance()->getConnection();
        $this->pdo = getPDO(); // สมมติว่ามีฟังก์ชัน getPDO() อยู่ใน functions.php
        if (!$this->pdo) {
            throw new Exception("Failed to get database connection in SalesOrderManager.");
        }
    }

    public function getError() {
        return $this->lastError;
    }

    /**
     * ดึงรายชื่อทีมที่ไม่ซ้ำกันจาก prospect_teams (ใช้สำหรับ Filter)
     * @return array Array of ['id' => team_id, 'name' => team_name]
     */
    public function getUniqueTeams(): array // เปลี่ยนชื่อฟังก์ชันให้ชัดเจนขึ้น
    {
        $sql = "SELECT DISTINCT id, name FROM prospect_teams WHERE name IS NOT NULL AND name != '' ORDER BY name ASC";
        try {
            $stmt = $this->pdo->query($sql);
            if ($stmt === false) {
                $errorInfo = $this->pdo->errorInfo();
                throw new PDOException("Query failed: " . ($errorInfo[2] ?? 'Unknown error'));
            }
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error fetching unique teams: " . $e->getMessage());
            $this->lastError = "Database error while fetching teams.";
            return [];
        }
    }


    /**
     * ดึงรายชื่อผู้ดูแลที่ไม่ซ้ำกันจากตาราง sales_orders
     * (สำหรับสร้าง dropdown filter)
     * @return array Array of caretaker names
     */
    public function getUniqueImportedCaretakers(): array
    {
        $sql = "SELECT DISTINCT caretaker FROM sales_orders WHERE caretaker IS NOT NULL AND caretaker != '' ORDER BY caretaker ASC";
        try {
            $stmt = $this->pdo->query($sql);
            if ($stmt === false) {
                $errorInfo = $this->pdo->errorInfo();
                throw new PDOException("Query failed: " . ($errorInfo[2] ?? 'Unknown error'));
            }
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            error_log("Error fetching unique imported caretakers: " . $e->getMessage());
            $this->lastError = "Database error while fetching caretakers.";
            return [];
        }
    }


    /**
     * ดึงข้อมูลยอดขายทั้งหมดพร้อมการกรอง, จัดเรียง, และแบ่งหน้า
     */
    public function getAllSalesOrders(array $filters, int $page, int $limit): array
    {
        $offset = ($page - 1) * $limit;
        $searchTerm = $filters['search'] ?? '';
        $customerGroup = $filters['customer_group'] ?? 'all';
        $caretakerFilter = $filters['caretaker'] ?? 'all'; // Filter caretaker in sales_orders
        $teamIdFilter = $filters['team_id'] ?? 'all'; // Filter team_id in sales_orders
        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;
        $sortBy = $filters['sort_by'] ?? 'order_date';
        $sortOrder = strtoupper($filters['sort_order'] ?? 'DESC');

        // Validate sort order and column
        if (!in_array($sortOrder, ['ASC', 'DESC'])) $sortOrder = 'DESC';
        $allowedSortColumns = ['id', 'order_date', 'customer_group', 'branch_code', 'branch_name', 'team_name', 'bill_count', 'item_count', 'shipping_cost', 'caretaker', 'area', 'service_type', 'order_type', 'created_at'];
        if (!in_array($sortBy, $allowedSortColumns)) $sortBy = 'order_date';
        // *** แก้ไข: sort_by=branch_name จะชี้ไปที่ so.branch_name ***
        $orderByColumn = ($sortBy === 'team_name') ? 'pt.name' : (($sortBy === 'branch_code' || $sortBy === 'customer_group') ? 'c.' . $sortBy : 'so.' . $sortBy);


        // Base SQL with JOINs
        $baseSql = "
            FROM sales_orders so
            LEFT JOIN customers c ON so.customer_id = c.id
            LEFT JOIN prospect_teams pt ON so.team_id = pt.id
            LEFT JOIN customer_locations cl ON c.id = cl.customer_id AND cl.is_primary = 1
            LEFT JOIN pickup_jobs pj ON so.id = pj.sales_order_id AND pj.job_type = 'delivery'
            WHERE 1=1
        ";
        $params = [];

        // Apply filters
        if (!empty($startDate)) {
            $baseSql .= " AND so.order_date >= :start_date";
            $params[':start_date'] = $startDate;
        }
        if (!empty($endDate)) {
            $baseSql .= " AND so.order_date <= :end_date";
            $params[':end_date'] = $endDate;
        }
        if (!empty($searchTerm)) {
            // *** แก้ไข: ค้นหาจาก so.branch_name (ที่นำเข้า) แทน c.branch_name ***
            $baseSql .= " AND (c.branch_code LIKE :search OR so.branch_name LIKE :search)";
            $params[':search'] = "%{$searchTerm}%";
        }
        if ($customerGroup !== 'all' && !empty($customerGroup)) {
            $baseSql .= " AND c.customer_group = :customer_group";
            $params[':customer_group'] = $customerGroup;
        }
        if ($caretakerFilter !== 'all' && !empty($caretakerFilter)) {
            $baseSql .= " AND so.caretaker = :caretaker";
            $params[':caretaker'] = $caretakerFilter;
        }
        if ($teamIdFilter !== 'all' && !empty($teamIdFilter)) {
            $baseSql .= " AND so.team_id = :team_id";
            $params[':team_id'] = $teamIdFilter;
        }


        // Count total rows matching filters
        try {
            $totalStmt = $this->pdo->prepare("SELECT COUNT(so.id) " . $baseSql);
            $totalStmt->execute($params);
            $total = (int)$totalStmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("Error counting sales orders: " . $e->getMessage() . " SQL: SELECT COUNT(so.id) " . $baseSql . " Params: " . json_encode($params));
            $this->lastError = "Database error while counting orders.";
            return ['orders' => [], 'total' => 0];
        }


        // Fetch data for the current page
        $dataSql = "
            SELECT so.*, c.customer_group, c.branch_code, 
                   pt.name AS team_name, cl.coordinates AS loc_coordinates,
                   pj.delivery_status AS active_delivery_status, pj.driver_name AS active_driver_name,
                   pj.id AS active_job_id
            " . $baseSql . " ORDER BY {$orderByColumn} {$sortOrder} LIMIT :limit OFFSET :offset";
        // *** หมายเหตุ: so.branch_name จะถูกดึงมาโดย so.* ***

        try {
            $dataStmt = $this->pdo->prepare($dataSql);

            foreach ($params as $key => $val) {
                if ($key === ':team_id') {
                    $dataStmt->bindValue($key, $val, PDO::PARAM_INT);
                } else {
                    $dataStmt->bindValue($key, $val);
                }
            }
            $dataStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);

            $dataStmt->execute();
            $orders = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($orders as &$order) {
                $order['team_name'] = $order['team_name'] ?? 'N/A';
                foreach ($order as $key => $value) {
                    if ($value === null && $key !== 'team_name') {
                        $order[$key] = '';
                    }
                }
            }
            unset($order);

            return [
                'orders' => $orders,
                'total' => $total
            ];
        } catch (PDOException $e) {
            error_log("Error fetching sales orders: " . $e->getMessage() . " SQL: " . $dataSql . " Params: " . json_encode(array_merge($params, [':limit' => $limit, ':offset' => $offset])));
            $this->lastError = "Database error while fetching orders.";
            return ['orders' => [], 'total' => 0];
        }
    }

    /**
     * ดึงข้อมูลสรุปยอด (สำหรับ Dashboard) โดยใช้ filter เดียวกัน
     */
    public function getSalesOrderSummary(array $filters): array
    {
        $searchTerm = $filters['search'] ?? '';
        $customerGroup = $filters['customer_group'] ?? 'all';
        $caretakerFilter = $filters['caretaker'] ?? 'all';
        $teamIdFilter = $filters['team_id'] ?? 'all';
        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;

        // Base SQL with JOINs (เหมือน getAllSalesOrders)
        $baseSql = "
            FROM sales_orders so
            LEFT JOIN customers c ON so.customer_id = c.id
            LEFT JOIN prospect_teams pt ON so.team_id = pt.id
            WHERE 1=1
        ";
        $params = [];

        // Apply filters (เหมือน getAllSalesOrders)
        if (!empty($startDate)) {
            $baseSql .= " AND so.order_date >= :start_date";
            $params[':start_date'] = $startDate;
        }
        if (!empty($endDate)) {
            $baseSql .= " AND so.order_date <= :end_date";
            $params[':end_date'] = $endDate;
        }
        if (!empty($searchTerm)) {
            // *** แก้ไข: ค้นหาจาก so.branch_name (ที่นำเข้า) แทน c.branch_name ***
            $baseSql .= " AND (c.branch_code LIKE :search OR so.branch_name LIKE :search)";
            $params[':search'] = "%{$searchTerm}%";
        }
        if ($customerGroup !== 'all' && !empty($customerGroup)) {
            $baseSql .= " AND c.customer_group = :customer_group";
            $params[':customer_group'] = $customerGroup;
        }
        if ($caretakerFilter !== 'all' && !empty($caretakerFilter)) {
            $baseSql .= " AND so.caretaker = :caretaker";
            $params[':caretaker'] = $caretakerFilter;
        }
        if ($teamIdFilter !== 'all' && !empty($teamIdFilter)) {
            $baseSql .= " AND so.team_id = :team_id";
            $params[':team_id'] = (int)$teamIdFilter; // Cast to int
        }

        // SQL for Summary
        $summarySql = "
            SELECT 
                COUNT(so.id) AS total_bill_count,
                COALESCE(SUM(so.quantity), 0) AS total_item_count,
                COALESCE(SUM(so.shipping_cost), 0.0) AS total_shipping_cost,
                COALESCE(SUM(so.cod_amount), 0.0) AS total_cod_amount
            " . $baseSql;

        try {
            $stmt = $this->pdo->prepare($summarySql);
            
            // *** START: แก้ไข: Bind parameters (ลบ Logic $stmt->executed ที่ผิด) ***
            // Bind team_id as INT if it exists
            if (array_key_exists(':team_id', $params)) {
                 $stmt->bindValue(':team_id', $params[':team_id'], PDO::PARAM_INT);
                 // Bind other params dynamically
                 foreach ($params as $key => $val) {
                     if ($key !== ':team_id' && $key !== ':search') {
                         $stmt->bindValue($key, $val);
                     }
                 }
            } else {
                 // Bind other params dynamically
                 foreach ($params as $key => $val) {
                     if ($key !== ':search') {
                        $stmt->bindValue($key, $val);
                     }
                 }
            }
            // Bind search param (if exists)
            if (array_key_exists(':search', $params)) {
                 $stmt->bindValue(':search', $params[':search']);
            }
            
            $stmt->execute();
            // *** END: แก้ไข: Bind parameters ***

            $summary = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Ensure types are correct
            return [
                'total_bill_count' => (int)$summary['total_bill_count'],
                'total_item_count' => (int)$summary['total_item_count'],
                'total_shipping_cost' => (float)$summary['total_shipping_cost'],
                'total_cod_amount' => (float)$summary['total_cod_amount'],
            ];

        } catch (PDOException $e) {
            error_log("Error fetching sales order summary: " . $e->getMessage() . " SQL: " . $summarySql . " Params: " . json_encode($params));
            $this->lastError = "Database error while fetching summary.";
            return [
                'total_bill_count' => 0,
                'total_item_count' => 0,
                'total_shipping_cost' => 0.0,
                'total_cod_amount' => 0.0,
            ];
        }
    }


    /**
     * นำเข้าข้อมูลยอดขายจากไฟล์ Excel
     * **แก้ไข: อ่าน team_name จาก Excel และหา team_id**
     * **แก้ไข: เพิ่ม Error Logging ละเอียดขึ้น**
     * **แก้ไข: เพิ่มการเก็บ Warnings และสร้างไฟล์ Excel ที่มีข้อผิดพลาด**
     * **แก้ไข: (ล่าสุด) บันทึก branch_name (คอลัมน์ D) ลงใน so.branch_name**
     */
    public function importSalesOrdersFromExcel(string $filePath, CustomerManager $customerManager, int $userId): int
    {
        $stmt = null;
        $failedRows = [];

        $_SESSION['import_warnings_sales_order'] = [];
        $_SESSION['import_error_file'] = null;

        try {
            $spreadsheet = IOFactory::load($filePath);
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestRow();
            $highestColumn = $sheet->getHighestColumn();
            $highestColumnIndex = Coordinate::columnIndexFromString($highestColumn);
            $importedCount = 0;

            if ($highestRow < 2) {
                throw new Exception("ไฟล์ Excel ไม่มีข้อมูล (ต้องมีอย่างน้อย 1 แถวข้อมูล)");
            }

            // Create Header for Error Report
            $header = [];
            for ($col = 1; $col <= $highestColumnIndex; $col++) {
                $colLetter = Coordinate::stringFromColumnIndex($col);
                $header[$colLetter] = $sheet->getCell($colLetter . '1')->getValue();
            }
            $errorColLetter = Coordinate::stringFromColumnIndex($highestColumnIndex + 1);
            $header[$errorColLetter] = 'สาเหตุที่นำเข้าไม่สำเร็จ';
            $failedRows[] = $header;

            $this->pdo->beginTransaction();

            $sql = "INSERT OR REPLACE INTO sales_orders (
                        tracking_no, shipper_provider, order_no, service_type, order_date, cutoff_date,
                        branch_group, current_storage, payment_type, ref_no, sales, branch_name,
                        sender_name, payment_term, payment_method, bs_bank_account, bs_bank, parcel_details,
                        weight, width, length, height, quantity, unit_price, unit_name, cod_amount,
                        cod_actual, commission_rate, order_total, voucher_total, dest_collect_amount,
                        net_profit, discount, current_loc, receiver_name, sender_phone, receiver_phone,
                        receiver_address_abbr, receiver_address, locked_by_voucher, delivered_date,
                        latest_voucher, latest_driver, latest_driver_phone, network_notes, province,
                        region, created_by, created_date,
                        
                        customer_id, team_id, caretaker, shipping_cost, created_by_user_id
                    ) VALUES (
                        :tracking_no, :shipper_provider, :order_no, :service_type, :order_date, :cutoff_date,
                        :branch_group, :current_storage, :payment_type, :ref_no, :sales, :branch_name,
                        :sender_name, :payment_term, :payment_method, :bs_bank_account, :bs_bank, :parcel_details,
                        :weight, :width, :length, :height, :quantity, :unit_price, :unit_name, :cod_amount,
                        :cod_actual, :commission_rate, :order_total, :voucher_total, :dest_collect_amount,
                        :net_profit, :discount, :current_loc, :receiver_name, :sender_phone, :receiver_phone,
                        :receiver_address_abbr, :receiver_address, :locked_by_voucher, :delivered_date,
                        :latest_voucher, :latest_driver, :latest_driver_phone, :network_notes, :province,
                        :region, :created_by, :created_date,
                        
                        :customer_id, :team_id, :caretaker, :shipping_cost, :created_by_user_id
                    )";
            $stmt = $this->pdo->prepare($sql);

            // Parser function for dates
            $parseDate = function($val) {
                if (empty($val)) return null;
                if (is_numeric($val)) {
                    try {
                        $dateTimeObject = Date::excelToDateTimeObject($val, new DateTimeZone('UTC'));
                        $dateTimeObject->setTimezone(new DateTimeZone('Asia/Bangkok'));
                        return $dateTimeObject->format('Y-m-d');
                    } catch (Exception $e) {
                        return null;
                    }
                }
                $val = trim($val);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) return $val;
                
                $datePart = explode(' ', $val)[0];
                $parts = explode('/', $datePart);
                if (count($parts) === 3) {
                    $p1 = (int)$parts[0];
                    $p2 = (int)$parts[1];
                    $p3 = (int)$parts[2];
                    if ($p3 > 2400) $p3 -= 543;
                    
                    if ($p1 > 12) {
                        $day = $p1;
                        $month = $p2;
                    } else {
                        $month = $p1;
                        $day = $p2;
                    }
                    return sprintf('%04d-%02d-%02d', $p3, $month, $day);
                }
                try {
                    $dt = new DateTime($val);
                    return $dt->format('Y-m-d');
                } catch (Exception $e) {
                    return null;
                }
            };

            for ($row = 2; $row <= $highestRow; $row++) {
                $rowData = [];
                for ($col = 1; $col <= $highestColumnIndex; $col++) {
                    $colLetter = Coordinate::stringFromColumnIndex($col);
                    $rowData[$colLetter] = $sheet->getCell($colLetter . $row)->getValue();
                }
                $rowData[$errorColLetter] = ''; // Error reason placeholder

                $errorReason = null;

                try {
                    // Extract columns (Col B is Tracking, Col M is สาขา, Col AX is Created date)
                    $trackingNo = isset($rowData['B']) ? trim($rowData['B']) : '';
                    $branchValue = isset($rowData['M']) ? trim($rowData['M']) : '';
                    $orderNo = isset($rowData['D']) ? trim($rowData['D']) : '';
                    $orderDateRaw = isset($rowData['F']) ? $rowData['F'] : null;
                    
                    if (empty($trackingNo)) {
                        $errorReason = "แถว {$row}: ไม่พบ 'Tracking' (คอลัมน์ B)";
                        throw new Exception($errorReason);
                    }

                    if (empty($branchValue)) {
                        $errorReason = "แถว {$row}: ไม่พบ 'สาขา' (คอลัมน์ M)";
                        throw new Exception($errorReason);
                    }

                    // Extract branch code from branchValue (e.g. "DP0624 (สาขา ตลาดคลองสี่เมืองใหม่)")
                    $branchCode = '';
                    if (preg_match('/^([A-Za-z0-9]+)/', $branchValue, $matches)) {
                        $branchCode = $matches[1];
                    }

                    if (empty($branchCode)) {
                        $errorReason = "แถว {$row}: ไม่สามารถแยก 'รหัสสาขา' จาก 'สาขา' ('{$branchValue}')";
                        throw new Exception($errorReason);
                    }

                    // Fetch Customer ID from Branch Code
                    $customer = $customerManager->getCustomerByBranchCode($branchCode);
                    if (!$customer || empty($customer['id'])) {
                        $errorReason = "แถว {$row}: ไม่พบลูกค้าที่มีรหัสสาขา '{$branchCode}' ในระบบ";
                        throw new Exception($errorReason);
                    }
                    $customerId = $customer['id'];

                    // Format dates
                    $orderDateFormatted = $parseDate($orderDateRaw);
                    if (empty($orderDateFormatted)) {
                        $errorReason = "แถว {$row}: รูปแบบ 'วันที่ออเดอร์' (คอลัมน์ F: '{$orderDateRaw}') ไม่ถูกต้อง";
                        throw new Exception($errorReason);
                    }

                    $cutoffDateFormatted = $parseDate($rowData['G']);
                    
                    // Resolve team_id from Sales column (Col L)
                    $sales = isset($rowData['L']) ? trim($rowData['L']) : '';
                    $teamId = null;
                    if (!empty($sales)) {
                        $stmtTeam = $this->pdo->prepare("
                            SELECT team_id 
                            FROM prospect_customers 
                            WHERE contact_name = ? AND team_id IS NOT NULL 
                            LIMIT 1
                        ");
                        $stmtTeam->execute([$sales]);
                        $teamId = $stmtTeam->fetchColumn() ?: null;
                    }

                    // Map order_total (Col AD) to shipping_cost
                    $orderTotal = is_numeric($rowData['AD']) ? (float)$rowData['AD'] : 0.0;

                    $params = [
                        ':tracking_no' => $trackingNo,
                        ':shipper_provider' => isset($rowData['C']) ? trim($rowData['C']) : null,
                        ':order_no' => $orderNo,
                        ':service_type' => isset($rowData['E']) ? trim($rowData['E']) : null,
                        ':order_date' => $orderDateFormatted,
                        ':cutoff_date' => $cutoffDateFormatted,
                        ':branch_group' => isset($rowData['H']) ? trim($rowData['H']) : null,
                        ':current_storage' => isset($rowData['I']) ? trim($rowData['I']) : null,
                        ':payment_type' => isset($rowData['J']) ? trim($rowData['J']) : null,
                        ':ref_no' => isset($rowData['K']) ? trim($rowData['K']) : null,
                        ':sales' => $sales,
                        ':branch_name' => $branchValue,
                        ':sender_name' => isset($rowData['N']) ? trim($rowData['N']) : null,
                        ':payment_term' => isset($rowData['O']) ? trim($rowData['O']) : null,
                        ':payment_method' => isset($rowData['P']) ? trim($rowData['P']) : null,
                        ':bs_bank_account' => isset($rowData['Q']) ? trim($rowData['Q']) : null,
                        ':bs_bank' => isset($rowData['R']) ? trim($rowData['R']) : null,
                        ':parcel_details' => isset($rowData['S']) ? trim($rowData['S']) : null,
                        ':weight' => is_numeric($rowData['T']) ? (float)$rowData['T'] : 0.0,
                        ':width' => is_numeric($rowData['U']) ? (float)$rowData['U'] : 0.0,
                        ':length' => is_numeric($rowData['V']) ? (float)$rowData['V'] : 0.0,
                        ':height' => is_numeric($rowData['W']) ? (float)$rowData['W'] : 0.0,
                        ':quantity' => is_numeric($rowData['X']) ? (int)$rowData['X'] : 0,
                        ':unit_price' => is_numeric($rowData['Y']) ? (float)$rowData['Y'] : 0.0,
                        ':unit_name' => isset($rowData['Z']) ? trim($rowData['Z']) : null,
                        ':cod_amount' => is_numeric($rowData['AA']) ? (float)$rowData['AA'] : 0.0,
                        ':cod_actual' => is_numeric($rowData['AB']) ? (float)$rowData['AB'] : 0.0,
                        ':commission_rate' => is_numeric($rowData['AC']) ? (float)$rowData['AC'] : 0.0,
                        ':order_total' => $orderTotal,
                        ':voucher_total' => is_numeric($rowData['AE']) ? (float)$rowData['AE'] : 0.0,
                        ':dest_collect_amount' => is_numeric($rowData['AF']) ? (float)$rowData['AF'] : 0.0,
                        ':net_profit' => is_numeric($rowData['AG']) ? (float)$rowData['AG'] : 0.0,
                        ':discount' => is_numeric($rowData['AH']) ? (float)$rowData['AH'] : 0.0,
                        ':current_loc' => isset($rowData['AI']) ? trim($rowData['AI']) : null,
                        ':receiver_name' => isset($rowData['AJ']) ? trim($rowData['AJ']) : null,
                        ':sender_phone' => isset($rowData['AK']) ? trim($rowData['AK']) : null,
                        ':receiver_phone' => isset($rowData['AL']) ? trim($rowData['AL']) : null,
                        ':receiver_address_abbr' => isset($rowData['AM']) ? trim($rowData['AM']) : null,
                        ':receiver_address' => isset($rowData['AN']) ? trim($rowData['AN']) : null,
                        ':locked_by_voucher' => isset($rowData['AO']) ? trim($rowData['AO']) : null,
                        ':delivered_date' => isset($rowData['AP']) ? trim($rowData['AP']) : null,
                        ':latest_voucher' => isset($rowData['AQ']) ? trim($rowData['AQ']) : null,
                        ':latest_driver' => isset($rowData['AR']) ? trim($rowData['AR']) : null,
                        ':latest_driver_phone' => isset($rowData['AS']) ? trim($rowData['AS']) : null,
                        ':network_notes' => isset($rowData['AT']) ? trim($rowData['AT']) : null,
                        ':province' => isset($rowData['AU']) ? trim($rowData['AU']) : null,
                        ':region' => isset($rowData['AV']) ? trim($rowData['AV']) : null,
                        ':created_by' => isset($rowData['AW']) ? trim($rowData['AW']) : null,
                        ':created_date' => isset($rowData['AX']) ? trim($rowData['AX']) : null,
                        
                        ':customer_id' => $customerId,
                        ':team_id' => $teamId,
                        ':caretaker' => $sales,
                        ':shipping_cost' => $orderTotal, // for scorecard
                        ':created_by_user_id' => $userId
                    ];

                    if (!$stmt->execute($params)) {
                        $errorInfo = $stmt->errorInfo();
                        $errorReason = "แถว {$row}: เกิดข้อผิดพลาดในการบันทึกข้อมูล SQL ({$errorInfo[2]})";
                        throw new Exception($errorReason);
                    }

                    // ซิงค์ข้อมูลงานจัดส่งอัตโนมัติ
                    $orderId = (int)$this->pdo->lastInsertId();
                    if ($orderId > 0) {
                        $this->syncDeliveryJobFromOrder($orderId);
                    }

                    $importedCount++;

                } catch (Exception $e) {
                    $rowData[$errorColLetter] = $errorReason ?: $e->getMessage();
                    $failedRows[] = $rowData;
                    $_SESSION['import_warnings_sales_order'][] = $rowData[$errorColLetter];
                }
            }

            $this->pdo->commit();

            if (count($failedRows) > 1) {
                try {
                    $errorFileName = $this->createErrorExcelFile($failedRows, $userId);
                    $_SESSION['import_error_file'] = $errorFileName;
                } catch (Exception $e) {
                    error_log("Failed to create error report Excel: " . $e->getMessage());
                    $_SESSION['import_warnings_sales_order'][] = "ไม่สามารถสร้างไฟล์ Excel รายการที่ล้มเหลวได้: " . $e->getMessage();
                }
            }

            return $importedCount;

        } catch (Exception $e) {
            if ($this->pdo && $this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log("General Exception during import: " . $e->getMessage());
            $_SESSION['import_warnings_sales_order'][] = "General error: " . $e->getMessage();
            throw $e;
        }
    }

    private function createErrorExcelFile(array $failedRows, int $userId): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        
        // เขียนข้อมูล (รวม Header)
        $rowIndex = 1;
        foreach ($failedRows as $row) {
            foreach ($row as $colKey => $cellValue) {
                $sheet->setCellValue($colKey . $rowIndex, $cellValue);
            }
            $rowIndex++;
        }

        // ตั้งค่าความกว้างอัตโนมัติ
        foreach (range('A', 'Z') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        foreach (range('A', 'Y') as $col) {
            $sheet->getColumnDimension('A' . $col)->setAutoSize(true);
        }

        // ตรวจสอบและสร้างโฟลเดอร์ uploads/temp
        $tempDir = __DIR__ . '/../uploads/temp/';
        if (!is_dir($tempDir)) {
            if (!mkdir($tempDir, 0775, true)) {
                throw new Exception("Failed to create temp directory: {$tempDir}");
            }
        }
        
        // ตั้งชื่อไฟล์
        $filename = 'sales_order_errors_' . $userId . '_' . date('Ymd_His') . '.xlsx';
        $fullPath = $tempDir . $filename;
        
        // บันทึกไฟล์
        $writer = new Xlsx($spreadsheet);
        $writer->save($fullPath);
        
        return $filename;
    }

    public function updateSalesOrder(int $orderId, array $data): bool {
        if ($orderId <= 0) {
            $this->lastError = "Invalid order ID provided.";
            return false;
        }

        try {
            $this->pdo->beginTransaction();

            // กำหนดฟิลด์ที่อนุญาตให้แก้ไข
            $fields = [
                'tracking_no', 'shipper_provider', 'order_no', 'service_type', 'order_date', 'cutoff_date',
                'branch_name', 'sender_name', 'sender_phone', 'receiver_name', 'receiver_phone', 'receiver_address', 'receiver_address_abbr',
                'weight', 'width', 'length', 'height', 'quantity', 'unit_price', 'unit_name', 'cod_amount', 'cod_actual',
                'commission_rate', 'order_total', 'voucher_total', 'dest_collect_amount', 'net_profit', 'discount',
                'current_loc', 'latest_driver', 'latest_driver_phone', 'network_notes', 'province', 'region', 'sales',
                'branch_group', 'current_storage', 'payment_type', 'payment_term', 'payment_method', 'bs_bank', 'bs_bank_account',
                'cod_bank', 'cod_bank_account',
                'locked_by_voucher', 'delivered_date', 'latest_voucher'
            ];

            $setSql = [];
            $params = [];

            // หา team_id & caretaker จาก sales (ผู้ขาย)
            if (isset($data['sales'])) {
                $salesName = trim($data['sales']);
                $setSql[] = "caretaker = :caretaker";
                $params[':caretaker'] = $salesName;

                $teamSql = "SELECT team_id FROM prospect_customers WHERE contact_name = :sales_name AND team_id IS NOT NULL LIMIT 1";
                $teamStmt = $this->pdo->prepare($teamSql);
                $teamStmt->execute([':sales_name' => $salesName]);
                $teamId = $teamStmt->fetchColumn() ?: null;
                
                $setSql[] = "team_id = :team_id";
                $params[':team_id'] = $teamId;
            }

            // หา customer_id จาก branch_name
            if (isset($data['branch_name'])) {
                $branchValue = trim($data['branch_name']);
                $branchCode = '';
                if (preg_match('/^([A-Za-z0-9]+)/', $branchValue, $matches)) {
                    $branchCode = $matches[1];
                }
                
                if (!empty($branchCode)) {
                    $custSql = "SELECT id FROM customers WHERE branch_code = :branch_code LIMIT 1";
                    $custStmt = $this->pdo->prepare($custSql);
                    $custStmt->execute([':branch_code' => $branchCode]);
                    $customerId = $custStmt->fetchColumn() ?: null;

                    $setSql[] = "customer_id = :customer_id";
                    $params[':customer_id'] = $customerId;
                }
            }

            // แมป order_total เข้า shipping_cost (ยอดขาย)
            if (isset($data['order_total'])) {
                $orderTotal = (float)$data['order_total'];
                $setSql[] = "shipping_cost = :shipping_cost";
                $params[':shipping_cost'] = $orderTotal;
            }

            // เพิ่มฟิลด์อื่นๆ
            foreach ($fields as $field) {
                if (array_key_exists($field, $data)) {
                    $setSql[] = "$field = :$field";
                    $params[":$field"] = $data[$field];
                }
            }

            if (empty($setSql)) {
                $this->lastError = "No valid fields to update.";
                throw new Exception($this->lastError);
            }

            $params[':id'] = $orderId;
            $sql = "UPDATE sales_orders SET " . implode(', ', $setSql) . " WHERE id = :id";
            
            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute($params);

            if (!$result) {
                $this->lastError = "ไม่สามารถแก้ไขข้อมูลยอดขายได้";
                throw new Exception($this->lastError);
            }

            // ซิงค์ข้อมูลงานจัดส่ง
            $this->syncDeliveryJobFromOrder($orderId);

            $this->pdo->commit();
            return true;

        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log("Error updating sales order (ID: {$orderId}): " . $e->getMessage());
            $this->lastError = $e->getMessage();
            throw $e;
        }
    }

    /**
     * ซิงค์ข้อมูลจาก sales_orders ไปยัง pickup_jobs (งานส่ง) อัตโนมัติ
     * @param int $orderId
     */
    public function syncDeliveryJobFromOrder(int $orderId): void {
        // ดึงรายละเอียดออเดอร์และพิกัดพิกัดของลูกค้า
        $stmt = $this->pdo->prepare("
            SELECT so.*, c.branch_code, c.branch_name AS cust_branch_name, 
                   cl.id AS location_id, cl.address AS loc_address, cl.coordinates AS loc_coordinates, 
                   cl.location_link AS loc_link, cl.location_contact_name AS loc_contact_name, cl.location_phone AS loc_phone
            FROM sales_orders so
            LEFT JOIN customers c ON so.customer_id = c.id
            LEFT JOIN customer_locations cl ON c.id = cl.customer_id AND cl.is_primary = 1
            WHERE so.id = ?
        ");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($order) {
            // ค้นหาว่าเคยมีงานส่ง (delivery) สำหรับ sales_order_id นี้ใน pickup_jobs หรือยัง
            $check = $this->pdo->prepare("SELECT id FROM pickup_jobs WHERE sales_order_id = ?");
            $check->execute([$orderId]);
            $existingJob = $check->fetch(PDO::FETCH_ASSOC);

            // เตรียมข้อมูลสำหรับบันทึก
            $address = !empty($order['receiver_address']) ? $order['receiver_address'] : ($order['loc_address'] ?? '');
            $contactName = !empty($order['receiver_name']) ? $order['receiver_name'] : ($order['loc_contact_name'] ?? '');
            $phone = !empty($order['receiver_phone']) ? $order['receiver_phone'] : ($order['loc_phone'] ?? '');
            $coordinates = $order['loc_coordinates'] ?? '';
            $locationLink = $order['loc_link'] ?? '';

            // ค้นหาคนขับรถในฐานข้อมูลจากชื่อ
            $driverId = null;
            $driverNickname = null;
            if (!empty($order['latest_driver'])) {
                $drvStmt = $this->pdo->prepare("SELECT id, nickname FROM delivery_staff WHERE full_name = ? LIMIT 1");
                $drvStmt->execute([$order['latest_driver']]);
                $drvRow = $drvStmt->fetch(PDO::FETCH_ASSOC);
                if ($drvRow) {
                    $driverId = $drvRow['id'];
                    $driverNickname = $drvRow['nickname'];
                }
            }

            // เลขที่ใบคุมพื้นฐาน
            $baseControlNo = !empty($order['locked_by_voucher']) ? $order['locked_by_voucher'] : (!empty($order['latest_voucher']) ? $order['latest_voucher'] : null);
            
            $controlNo = null;
            $printedStatus = 'รอสร้างใบคุม';
            $controlSheetStatus = null;

            if (!empty($baseControlNo)) {
                $printedStatus = 'สร้างใบคุมแล้ว';
                $controlSheetStatus = 'Pending trip';

                // เช็คว่างานนี้เคยมีเลขที่ใบคุมผูกอยู่และตรงกับ baseControlNo หรือไม่
                $existingJobControlNo = null;
                if ($existingJob) {
                    $cStmt = $this->pdo->prepare("SELECT control_number FROM pickup_jobs WHERE id = ?");
                    $cStmt->execute([$existingJob['id']]);
                    $existingJobControlNo = $cStmt->fetchColumn();
                }
                
                if ($existingJobControlNo && strpos($existingJobControlNo, $baseControlNo . '_') === 0) {
                    // ใช้เลขเดิมที่มี suffix อยู่แล้ว
                    $controlNo = $existingJobControlNo;
                } else {
                    // คำนวณหา suffix ตัวถัดไป
                    $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM pickup_jobs WHERE control_number LIKE ?");
                    $countStmt->execute([$baseControlNo . '_%']);
                    $existingCount = (int)$countStmt->fetchColumn();
                    $controlNo = $baseControlNo . '_' . ($existingCount + 1);
                }
            }

            if ($existingJob) {
                // อัปเดตข้อมูลงานส่งที่มีอยู่แล้ว
                $update = $this->pdo->prepare("
                    UPDATE pickup_jobs SET
                        job_date = :job_date,
                        customer_id = :customer_id,
                        pickup_location_id = :pickup_location_id,
                        customer_group = :customer_group,
                        branch_code = :branch_code,
                        branch_name = :branch_name,
                        contact_name = :contact_name,
                        phone = :phone,
                        address = :address,
                        location_link = :location_link,
                        coordinates = :coordinates,
                        total_shipping_cost = :total_shipping_cost,
                        control_number = :control_number,
                        driver_name = :driver_name,
                        driver_nickname = :driver_nickname,
                        delivery_staff_id = :delivery_staff_id,
                        printed_status = :printed_status,
                        control_sheet_status = :control_sheet_status
                    WHERE id = :job_id
                ");
                $update->execute([
                    ':job_date' => $order['order_date'],
                    ':customer_id' => $order['customer_id'] ?: null,
                    ':pickup_location_id' => $order['location_id'] ?: null,
                    ':customer_group' => $order['caretaker'] ?? '',
                    ':branch_code' => $order['branch_code'] ?? '',
                    ':branch_name' => $order['branch_name'] ?? $order['cust_branch_name'] ?? '',
                    ':contact_name' => $contactName,
                    ':phone' => $phone,
                    ':address' => $address,
                    ':location_link' => $locationLink,
                    ':coordinates' => $coordinates,
                    ':total_shipping_cost' => $order['shipping_cost'] ?? 0.0,
                    ':control_number' => $controlNo,
                    ':driver_name' => !empty($order['latest_driver']) ? $order['latest_driver'] : null,
                    ':driver_nickname' => $driverNickname,
                    ':delivery_staff_id' => $driverId,
                    ':printed_status' => $printedStatus,
                    ':control_sheet_status' => $controlSheetStatus,
                    ':job_id' => $existingJob['id']
                ]);
            } else {
                // เพิ่มงานส่งใหม่
                $insert = $this->pdo->prepare("
                    INSERT INTO pickup_jobs (
                        job_date, customer_id, pickup_location_id, customer_group, 
                        branch_code, branch_name, contact_name, phone, address, 
                        location_link, coordinates, job_type, delivery_status, sales_order_id, 
                        pickup_status, printed_status, total_shipping_cost,
                        control_number, driver_name, driver_nickname, delivery_staff_id, control_sheet_status
                    ) VALUES (
                        :job_date, :customer_id, :pickup_location_id, :customer_group, 
                        :branch_code, :branch_name, :contact_name, :phone, :address, 
                        :location_link, :coordinates, 'delivery', 'รอนำส่ง', :sales_order_id, 
                        'รอเช็ครถเข้ารับ', :printed_status, :total_shipping_cost,
                        :control_number, :driver_name, :driver_nickname, :delivery_staff_id, :control_sheet_status
                    )
                ");
                $insert->execute([
                    ':job_date' => $order['order_date'],
                    ':customer_id' => $order['customer_id'] ?: null,
                    ':pickup_location_id' => $order['location_id'] ?: null,
                    ':customer_group' => $order['caretaker'] ?? '',
                    ':branch_code' => $order['branch_code'] ?? '',
                    ':branch_name' => $order['branch_name'] ?? $order['cust_branch_name'] ?? '',
                    ':contact_name' => $contactName,
                    ':phone' => $phone,
                    ':address' => $address,
                    ':location_link' => $locationLink,
                    ':coordinates' => $coordinates,
                    ':sales_order_id' => $orderId,
                    ':printed_status' => $printedStatus,
                    ':total_shipping_cost' => $order['shipping_cost'] ?? 0.0,
                    ':control_number' => $controlNo,
                    ':driver_name' => !empty($order['latest_driver']) ? $order['latest_driver'] : null,
                    ':driver_nickname' => $driverNickname,
                    ':delivery_staff_id' => $driverId,
                    ':control_sheet_status' => $controlSheetStatus
                ]);
            }
        }
    }

    /**
     * ลบรายการยอดขายโดย ID และลบงานส่งที่เกี่ยวข้อง
     * @param int $orderId ID ของรายการยอดขาย
     * @return bool
     */
    public function deleteSalesOrder(int $orderId): bool {
        if ($orderId <= 0) {
            $this->lastError = "Invalid order ID provided.";
            return false;
        }

        try {
            $this->pdo->beginTransaction();
            
            // ลบงานส่งที่เกี่ยวข้องใน pickup_jobs
            $stmt1 = $this->pdo->prepare("DELETE FROM pickup_jobs WHERE sales_order_id = :id");
            $stmt1->execute([':id' => $orderId]);

            // ลบยอดขายใน sales_orders
            $stmt2 = $this->pdo->prepare("DELETE FROM sales_orders WHERE id = :id");
            $stmt2->execute([':id' => $orderId]);

            $this->pdo->commit();
            return true;
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log("Error deleting sales order (ID: {$orderId}): " . $e->getMessage());
            $this->lastError = $e->getMessage();
            throw $e;
        }
    }

    /**
     * คีย์ออเดอร์งานขนส่งแบบ Manual
     * @param array $header
     * @param array $parcels
     * @param int $userId
     * @param string $username
     * @return array ['success' => bool, 'message' => string, 'inserted_count' => int]
     */
    public function createManualOrders(array $header, array $parcels, int $userId, string $username): array {
        try {
            $this->pdo->beginTransaction();

            $orderNo = trim($header['order_no'] ?? '');
            $orderDate = trim($header['order_date'] ?? date('Y-m-d'));
            $cutoffDate = !empty($header['cutoff_date']) ? trim($header['cutoff_date']) : null;
            $customerId = (int)($header['customer_id'] ?? 0);
            $sales = trim($header['sales'] ?? '');
            $shipperProvider = trim($header['shipper_provider'] ?? 'BS');
            $serviceType = trim($header['service_type'] ?? 'Standard');
            $refNo = trim($header['ref_no'] ?? '');
            $paymentMethod = trim($header['payment_method'] ?? 'เงินสด');
            $paymentRefNo = trim($header['payment_ref_no'] ?? '');
            $networkNotes = trim($header['network_notes'] ?? '');

            $branchGroup = trim($header['branch_group'] ?? '');
            $currentStorage = trim($header['current_storage'] ?? '');
            $paymentType = trim($header['payment_type'] ?? '');
            $paymentTerm = trim($header['payment_term'] ?? '');
            $bsBank = trim($header['bs_bank'] ?? '');
            $bsBankAccount = trim($header['bs_bank_account'] ?? '');
            $codBank = trim($header['cod_bank'] ?? '');
            $codBankAccount = trim($header['cod_bank_account'] ?? '');
            $latestDriver = trim($header['latest_driver'] ?? '');
            $latestDriverPhone = trim($header['latest_driver_phone'] ?? '');

            // Sender Info
            $senderName = trim($header['sender_name'] ?? '');
            $senderPhone = trim($header['sender_phone'] ?? '');

            // Receiver Info
            $receiverName = trim($header['receiver_name'] ?? '');
            $receiverPhone = trim($header['receiver_phone'] ?? '');
            $receiverAddress = trim($header['receiver_address'] ?? '');
            $receiverProvince = trim($header['receiver_province'] ?? '');
            $receiverAddressAbbr = trim($header['receiver_address_abbr'] ?? '');

            if (empty($orderNo)) {
                throw new Exception("กรุณากรอกเลขที่ออเดอร์ (SO)");
            }
            if ($customerId <= 0) {
                throw new Exception("กรุณาเลือกลูกค้า/สาขา");
            }
            if (empty($parcels)) {
                throw new Exception("กรุณาเพิ่มรายการพัสดุอย่างน้อย 1 รายการ");
            }

            // ดึงข้อมูลลูกค้าเพื่อทำสาขา (branch_name) ในรูปแบบ DPxxxx
            $custStmt = $this->pdo->prepare("SELECT branch_code, branch_name FROM customers WHERE id = ?");
            $custStmt->execute([$customerId]);
            $customer = $custStmt->fetch(PDO::FETCH_ASSOC);
            if (!$customer) {
                throw new Exception("ไม่พบข้อมูลลูกค้าในระบบ");
            }

            $branchCode = $customer['branch_code'];
            $custBranchName = $customer['branch_name'];
            if (stripos($custBranchName, $branchCode) === 0) {
                $branchValue = $custBranchName;
            } else {
                $branchValue = $branchCode . ' (' . $custBranchName . ')';
            }

            // ค้นหา team_id จากผู้ขาย (Sales)
            $teamId = null;
            if (!empty($sales)) {
                $stmtTeam = $this->pdo->prepare("
                    SELECT team_id 
                    FROM prospect_customers 
                    WHERE contact_name = ? AND team_id IS NOT NULL 
                    LIMIT 1
                ");
                $stmtTeam->execute([$sales]);
                $teamId = $stmtTeam->fetchColumn() ?: null;
            }

            $sql = "INSERT INTO sales_orders (
                        tracking_no, shipper_provider, order_no, service_type, order_date, cutoff_date,
                        branch_group, current_storage, payment_type, ref_no, sales, branch_name,
                        sender_name, sender_phone, receiver_name, receiver_phone, receiver_address, receiver_address_abbr,
                        weight, width, length, height, quantity, unit_price, unit_name, cod_amount, cod_actual,
                        commission_rate, order_total, shipping_cost, discount, net_profit, dest_collect_amount,
                        customer_id, team_id, caretaker, created_by, created_date, created_by_user_id,
                        payment_method, payment_term, bs_bank, bs_bank_account, cod_bank, cod_bank_account, latest_voucher, network_notes, province,
                        latest_driver, latest_driver_phone, parcel_details
                    ) VALUES (
                        :tracking_no, :shipper_provider, :order_no, :service_type, :order_date, :cutoff_date,
                        :branch_group, :current_storage, :payment_type, :ref_no, :sales, :branch_name,
                        :sender_name, :sender_phone, :receiver_name, :receiver_phone, :receiver_address, :receiver_address_abbr,
                        :weight, :width, :length, :height, :quantity, :unit_price, :unit_name, :cod_amount, :cod_actual,
                        :commission_rate, :order_total, :shipping_cost, :discount, :net_profit, :dest_collect_amount,
                        :customer_id, :team_id, :caretaker, :created_by, :created_date, :created_by_user_id,
                        :payment_method, :payment_term, :bs_bank, :bs_bank_account, :cod_bank, :cod_bank_account, :latest_voucher, :network_notes, :province,
                        :latest_driver, :latest_driver_phone, :parcel_details
                    )";
            $stmt = $this->pdo->prepare($sql);

            $insertedCount = 0;
            $insertedIds = [];

            foreach ($parcels as $idx => $parcel) {
                $trackingNo = trim($parcel['tracking_no'] ?? '');
                $weight = (float)($parcel['weight'] ?? 0.0);
                $width = (float)($parcel['width'] ?? 0.0);
                $length = (float)($parcel['length'] ?? 0.0);
                $height = (float)($parcel['height'] ?? 0.0);
                $quantity = (int)($parcel['quantity'] ?? 1);
                $codAmount = (float)($parcel['cod_amount'] ?? 0.0);
                $codActual = (float)($parcel['cod_actual'] ?? 0.0);
                $orderTotal = (float)($parcel['order_total'] ?? 0.0);
                $unitPrice = (float)($parcel['unit_price'] ?? 0.0);
                $unitName = trim($parcel['unit_name'] ?? 'ชิ้น');
                $commissionRate = (float)($parcel['commission_rate'] ?? 0.0);
                $discount = (float)($parcel['discount'] ?? 0.0);
                $netProfit = (float)($parcel['net_profit'] ?? 0.0);
                $destCollectAmount = (float)($parcel['dest_collect_amount'] ?? 0.0);
                $parcelDetails = trim($parcel['parcel_details'] ?? '');
                $refTracking = trim($parcel['ref_tracking'] ?? '');

                if (empty($trackingNo)) {
                    throw new Exception("แถวที่ " . ($idx + 1) . ": กรุณากรอกรหัสพัสดุ (Tracking No)");
                }

                // เช็คความซ้ำซ้อนของ tracking_no
                $chk = $this->pdo->prepare("SELECT id FROM sales_orders WHERE tracking_no = ?");
                $chk->execute([$trackingNo]);
                if ($chk->fetch()) {
                    throw new Exception("รหัสพัสดุ '{$trackingNo}' มีอยู่ในระบบแล้ว");
                }

                // ประกอบ Ref Tracking เข้าไปในรายละเอียดพัสดุ
                $fullDetails = $parcelDetails;
                if (!empty($refTracking)) {
                    $fullDetails = "[Ref Trk: " . $refTracking . "] " . $fullDetails;
                }

                $params = [
                    ':tracking_no' => $trackingNo,
                    ':shipper_provider' => $shipperProvider,
                    ':order_no' => $orderNo,
                    ':service_type' => $serviceType,
                    ':order_date' => $orderDate,
                    ':cutoff_date' => $cutoffDate,
                    ':branch_group' => $branchGroup,
                    ':current_storage' => $currentStorage,
                    ':payment_type' => $paymentType,
                    ':ref_no' => $refNo,
                    ':sales' => $sales,
                    ':branch_name' => $branchValue,
                    ':sender_name' => $senderName,
                    ':sender_phone' => $senderPhone,
                    ':receiver_name' => $receiverName,
                    ':receiver_phone' => $receiverPhone,
                    ':receiver_address' => $receiverAddress,
                    ':receiver_address_abbr' => $receiverAddressAbbr,
                    ':weight' => $weight,
                    ':width' => $width,
                    ':length' => $length,
                    ':height' => $height,
                    ':quantity' => $quantity,
                    ':unit_price' => $unitPrice,
                    ':unit_name' => $unitName,
                    ':cod_amount' => $codAmount,
                    ':cod_actual' => $codActual,
                    ':commission_rate' => $commissionRate,
                    ':order_total' => $orderTotal,
                    ':shipping_cost' => $orderTotal,
                    ':discount' => $discount,
                    ':net_profit' => $netProfit,
                    ':dest_collect_amount' => $destCollectAmount,
                    ':customer_id' => $customerId,
                    ':team_id' => $teamId,
                    ':caretaker' => $sales,
                    ':created_by' => $username,
                    ':created_date' => date('Y-m-d H:i:s'),
                    ':created_by_user_id' => $userId,
                    ':payment_method' => $paymentMethod,
                    ':payment_term' => $paymentTerm,
                    ':bs_bank' => $bsBank,
                    ':bs_bank_account' => $bsBankAccount,
                    ':cod_bank' => $codBank,
                    ':cod_bank_account' => $codBankAccount,
                    ':latest_voucher' => $paymentRefNo,
                    ':network_notes' => $networkNotes,
                    ':province' => $receiverProvince,
                    ':latest_driver' => $latestDriver,
                    ':latest_driver_phone' => $latestDriverPhone,
                    ':parcel_details' => $fullDetails
                ];

                if (!$stmt->execute($params)) {
                    $errorInfo = $stmt->errorInfo();
                    throw new Exception("เกิดข้อผิดพลาดในการบันทึกพัสดุ '{$trackingNo}': {$errorInfo[2]}");
                }

                $orderId = (int)$this->pdo->lastInsertId();
                if ($orderId > 0) {
                    $insertedIds[] = $orderId;
                }
                $insertedCount++;
            }

            // ซิงค์ข้อมูลงานจัดส่งหลังจาก Insert สำเร็จทั้งหมด
            foreach ($insertedIds as $orderId) {
                $this->syncDeliveryJobFromOrder($orderId);
            }

            $this->pdo->commit();
            return [
                'success' => true,
                'message' => "คีย์ออเดอร์งานขนส่งสำเร็จ จำนวน {$insertedCount} รายการพัสดุ",
                'inserted_ids' => $insertedIds,
                'inserted_count' => $insertedCount
            ];

        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log("Manual Order Entry Error: " . $e->getMessage());
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'inserted_count' => 0
            ];
        }
    }

}

