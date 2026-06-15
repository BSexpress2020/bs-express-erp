<?php
$files = [
  'database/app_database.sqlite',
  'app_database-สำเนา.sqlite',
  'database/archive/backup.sqlite',
  'database/archive/app_database - Copy.sqlite',
  'database/archive/app_database - Copy (2).sqlite',
];
foreach ($files as $f) {
  $path = __DIR__ . '/' . $f;
  echo "=== $f ===\n";
  if (!file_exists($path)) { echo "  (not found)\n"; continue; }
  try {
    $pdo = new PDO("sqlite:$path");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach (['กยศ','ช่วยงาน'] as $needle) {
      $n = 0;
      try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM chart_of_accounts WHERE description LIKE ? OR account_name LIKE ? OR account_group LIKE ?");
        $st->execute(["%$needle%","%$needle%","%$needle%"]);
        $n = (int)$st->fetchColumn();
      } catch (Throwable $e) { echo "  [$needle] err: ".$e->getMessage()."\n"; continue; }
      echo "  chart_of_accounts contains [$needle]: $n\n";
    }
    // also show จ่ายทุก 15 วัน descriptions
    $st = $pdo->query("SELECT account_code, description FROM chart_of_accounts WHERE type='ค่าแรง&เงินเดือน' AND account_group='จ่ายทุก 15 วัน' ORDER BY account_code");
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    echo "  จ่ายทุก 15 วัน items: ";
    echo implode(" / ", array_map(fn($r)=>$r['account_code'].":".$r['description'], $rows))."\n";
  } catch (Throwable $e) { echo "  open err: ".$e->getMessage()."\n"; }
}
