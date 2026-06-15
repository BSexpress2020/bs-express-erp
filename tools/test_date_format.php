<?php
// test_date_format.php - A simple script to test date formatting

// Include necessary files
require_once __DIR__ . '/includes/functions.php';

// Set content type to plain text for easier reading
header('Content-Type: text/plain');

echo "=== Date Format Test ===\n\n";

// Test 1: Create a DateTime object and format it both ways
$testDate = new DateTime('2024-07-24 15:30:00');
echo "Original date: " . $testDate->format('Y-m-d H:i:s') . "\n";
echo "Old format (d/m/Y H:i): " . $testDate->format('d/m/Y H:i') . "\n";
echo "New format (Y-m-d H:i): " . $testDate->format('Y-m-d H:i') . "\n\n";

// Test 2: Simulate the code from prospect_followup_list.php
echo "=== Simulating prospect_followup_list.php ===\n\n";

// Create a sample followup record
$followups = [
    [
        'id' => 1,
        'followup_status' => 'โทรติดตาม',
        'note' => 'ลูกค้าสนใจบริการ',
        'followup_datetime' => '2024-07-24 15:30:00'
    ]
];

// Apply the formatting (using the new format)
foreach ($followups as &$fu) {
    if (!empty($fu['followup_datetime'])) {
        $date = new DateTime($fu['followup_datetime']);
        $fu['followup_datetime'] = $date->format('Y-m-d H:i');
    }
}
unset($fu);

echo "Formatted followup data:\n";
print_r($followups);

// Test 3: JavaScript parsing simulation
echo "\n=== JavaScript Date Parsing Simulation ===\n\n";

echo "Old format (d/m/Y H:i): 24/07/2024 15:30\n";
echo "JavaScript parsing result: new Date('24/07/2024 15:30') => Invalid Date\n\n";

echo "New format (Y-m-d H:i): 2024-07-24 15:30\n";
echo "JavaScript parsing result: new Date('2024-07-24 15:30') => Valid Date object\n";
echo "When formatted with toLocaleString('th-TH'): 24/7/2567 15:30\n\n";

echo "=== Test Complete ===\n";