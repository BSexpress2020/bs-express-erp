<?php
require_once __DIR__ . '/../includes/functions.php';
if (!isLoggedIn()) {
    header('Location: ' . BASE_URL . 'pages/login.php');
    exit;
}

$error = '';
$images = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pdf_file'])) {
    $pdfFile = $_FILES['pdf_file'];
    if ($pdfFile['error'] === UPLOAD_ERR_OK) {
        $tmpPath = $pdfFile['tmp_name'];
        $ext = strtolower(pathinfo($pdfFile['name'], PATHINFO_EXTENSION));
        if ($ext === 'pdf') {
            if (class_exists('Imagick')) {
                $im = new Imagick();
                $im->setResolution(150, 150);
                $im->readImage($tmpPath);
                $numPages = $im->getNumberImages();
                foreach ($im as $i => $page) {
                    $page->setImageFormat('jpeg');
                    $imgData = $page->getImageBlob();
                    $imgBase64 = base64_encode($imgData);
                    $images[] = [
                        'data' => $imgBase64,
                        'filename' => 'page_' . ($i+1) . '.jpg'
                    ];
                }
                $im->clear();
                $im->destroy();
            } else {
                $error = 'เซิร์ฟเวอร์ยังไม่ได้ติดตั้ง Imagick PHP extension';
            }
        } else {
            $error = 'กรุณาเลือกไฟล์ PDF เท่านั้น';
        }
    } else {
        $error = 'เกิดข้อผิดพลาดในการอัปโหลดไฟล์';
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>แปลง PDF เป็นภาพ | ระบบจัดการ</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .pdf-upload-box { background: #f8fafd; border-radius: 10px; padding: 32px 24px; max-width: 480px; margin: 32px auto; box-shadow: 0 2px 12px rgba(33,150,243,0.07); }
        .alert-imagick { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; border-radius: 8px; padding: 18px 20px; margin: 32px auto; max-width: 520px; font-size: 1.08em; }
        .alert-imagick i { color: #ff9800; margin-right: 8px; }
        .alert-imagick code { background: #f5f5f5; padding: 2px 6px; border-radius: 4px; }
        .img-preview { margin: 18px 0; display: flex; flex-wrap: wrap; gap: 18px; }
        .img-preview img { max-width: 220px; border: 1px solid #eee; border-radius: 6px; box-shadow: 0 1px 6px rgba(0,0,0,0.07); }
        .download-btn { display: inline-block; margin-top: 8px; background: #2196f3; color: #fff; padding: 7px 18px; border-radius: 6px; text-decoration: none; font-size: 1em; }
        .download-btn:hover { background: #1769aa; }
    </style>
</head>
<body>
<?php include '../includes/_navbar.php'; ?>
<div class="main-content" style="padding:32px 12px;max-width:700px;margin:auto;">
    <h2><i class="fas fa-file-image"></i> แปลง PDF เป็นไฟล์ภาพ</h2>
    <?php if (class_exists('Imagick')): ?>
    <div class="pdf-upload-box">
        <form method="post" enctype="multipart/form-data">
            <label>เลือกไฟล์ PDF ที่ต้องการแปลงเป็นภาพ:</label><br>
            <input type="file" name="pdf_file" accept="application/pdf" required style="margin:12px 0;">
            <button type="submit" class="download-btn"><i class="fas fa-upload"></i> อัปโหลดและแปลง</button>
        </form>
        <?php if ($error): ?>
            <div style="color:#d32f2f;margin-top:14px;"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="alert-imagick">
        <i class="fas fa-exclamation-triangle"></i>
        <b>ไม่สามารถใช้งานฟีเจอร์นี้ได้</b><br>
        เซิร์ฟเวอร์ยังไม่ได้ติดตั้ง <b>Imagick PHP extension</b> หรือ <b>ImageMagick</b> ซึ่งจำเป็นสำหรับการแปลง PDF เป็นภาพ<br><br>
        <b>วิธีแก้ไข (Windows):</b><br>
        1. ตรวจสอบเวอร์ชัน PHP ที่ใช้งาน<br>
        2. ดาวน์โหลด <a href="https://windows.php.net/downloads/pecl/releases/imagick/" target="_blank">php_imagick.dll</a> ที่ตรงกับเวอร์ชัน PHP<br>
        3. ดาวน์โหลดและติดตั้ง <a href="https://imagemagick.org/script/download.php#windows" target="_blank">ImageMagick</a><br>
        4. คัดลอกไฟล์ <code>php_imagick.dll</code> ไปไว้ที่โฟลเดอร์ <code>ext</code> ของ PHP<br>
        5. เพิ่ม <code>extension=php_imagick.dll</code> ในไฟล์ <code>php.ini</code><br>
        6. รีสตาร์ท Web Server<br><br>
        <b>หลังติดตั้งเสร็จ ให้รีเฟรชหน้านี้อีกครั้ง</b>
    </div>
    <?php endif; ?>
    <?php if ($images): ?>
        <h3 style="margin-top:32px;">ผลลัพธ์:</h3>
        <div class="img-preview">
            <?php foreach ($images as $img): ?>
                <div style="text-align:center;">
                    <img src="data:image/jpeg;base64,<?php echo $img['data']; ?>" alt="PDF page" style="max-width:200px;display:block;">
                    <a href="data:image/jpeg;base64,<?php echo $img['data']; ?>" download="<?php echo $img['filename']; ?>" class="download-btn"><i class="fas fa-download"></i> ดาวน์โหลด</a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
