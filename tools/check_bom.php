<?php
// check_bom.php
// ตรวจสอบและลบ BOM อัตโนมัติในไฟล์ .php ทุกไฟล์ในโฟลเดอร์และ subfolder

function has_bom($filename) {
    $fh = fopen($filename, 'rb');
    if (!$fh) return false;
    $bytes = fread($fh, 3);
    fclose($fh);
    return $bytes === "\xEF\xBB\xBF";
}

function remove_bom($filename) {
    $content = file_get_contents($filename);
    if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
        $content = substr($content, 3);
        file_put_contents($filename, $content);
        return true;
    }
    return false;
}

function scan_dir_bom($dir) {
    $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
    $bom_files = [];
    foreach ($rii as $file) {
        if ($file->isDir()) continue;
        if (strtolower($file->getExtension()) !== 'php') continue;
        if (has_bom($file->getPathname())) {
            $bom_files[] = $file->getPathname();
        }
    }
    return $bom_files;
}

$target_dir = __DIR__;
$bom_files = scan_dir_bom($target_dir);

if (empty($bom_files)) {
    echo "ไม่พบไฟล์ PHP ที่มี BOM ใน $target_dir\n";
} else {
    echo "พบไฟล์ PHP ที่มี BOM:\n";
    foreach ($bom_files as $f) {
        echo " - $f\n";
        if (remove_bom($f)) {
            echo "   => ลบ BOM เรียบร้อย\n";
        } else {
            echo "   => ไม่สามารถลบ BOM ได้\n";
        }
    }
    echo "\nเสร็จสิ้น! ไฟล์เหล่านี้ถูกลบ BOM แล้ว (บันทึกเป็น UTF-8 ไม่มี BOM)\n";
}