<?php
// pages/shipping_calculator.php
require_once __DIR__ . '/../includes/functions.php';

// ตรวจสอบสิทธิ์การเข้าใช้งาน
requireLogin();

$page_title = "คำนวณค่าขนส่ง (Shipping Calculator)";
$currentUser = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    
    <!-- CSS Dependencies -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">

    <style>
        body { background-color: #f4f6f9; }
        
        .calculator-wrapper-outer {
            /* จำกัดความกว้างสูงสุดเพื่อให้องค์ประกอบไม่ยืดจนเสียรูป; ปรับเป็น 900px ให้ใหญ่ขึ้น */
            max-width: 900px; 
            margin: 0 auto;
        }

        .calculator-container {
            background: white;
            border-radius: 0.5rem;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            overflow: hidden;
            position: relative;
        }

        .iframe-wrapper {
            position: relative;
            width: 100%;
            /* ไม่บังคับสัดส่วน 16:9 — ให้ JS ตั้งความสูงเต็มพื้นที่ที่คำนวณได้ */
            height: auto;
            max-height: none;
            background-color: #fff;
            overflow: hidden;
        }

        .iframe-wrapper iframe {
            width: 100%;
            height: 100%;
            border: none;
            display: block;
            z-index: 0;
        }

        /* Loading Placeholder (Optional) */
        .loading-placeholder {
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8f9fa;
            z-index: 1;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/../includes/_navbar.php'; ?>

    <div class="container-fluid p-4">
        <!-- Page Header -->
        <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
            <h1 class="h2"><i class="fas fa-calculator text-primary"></i> <?php echo htmlspecialchars($page_title); ?></h1>
            <div class="btn-toolbar mb-2 mb-md-0">
                <a href="index.php" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-arrow-left"></i> กลับหน้าหลัก
                </a>
            </div>
        </div>

        <!-- Calculator Content -->
        <div class="row justify-content-center">
            <div class="col-12">
                <div class="calculator-wrapper-outer">
                    <div class="calculator-container">
                        <div class="card-header bg-white py-3 px-4 border-bottom">
                            <h5 class="m-0 font-weight-bold text-dark text-center">
                                <i class="fas fa-shipping-fast me-2 text-success"></i> โปรแกรมคำนวณค่าขนส่ง
                            </h5>
                        </div>
                        
                        <div class="card-body p-0">
                            <div class="iframe-wrapper">
                                <!-- Loading Indicator -->
                                <div class="loading-placeholder" id="iframeLoader">
                                    <div class="text-center">
                                        <div class="spinner-border text-primary" role="status"></div>
                                        <p class="mt-2 text-muted">กำลังโหลดข้อมูล...</p>
                                    </div>
                                </div>

                                <!-- Embedded Google Looker Studio -->
                                <iframe id="shippingFrame" src="https://lookerstudio.google.com/embed/reporting/e3a52421-68c2-4858-a09e-caffeb354837/page/HcvhF" frameborder="0" style="border:0" allowfullscreen sandbox="allow-storage-access-by-user-activation allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        (function(){
            const iframe = document.getElementById('shippingFrame');
            const loader = document.getElementById('iframeLoader');
            const wrapper = document.querySelector('.iframe-wrapper');

            function computeAndSetMaxHeight(){
                if(!wrapper) return;
                const headerEl = document.querySelector('header') || document.querySelector('.navbar') || document.querySelector('nav') || document.querySelector('.card-header');
                const footerEl = document.querySelector('footer') || document.querySelector('.site-footer') || document.querySelector('.footer') || document.querySelector('#footer');

                const headerHeight = headerEl ? headerEl.getBoundingClientRect().height : 0;
                const footerHeight = footerEl ? footerEl.getBoundingClientRect().height : 0;
                const extra = 24; // เพิ่มช่องว่างเล็กน้อย

                const available = Math.max(200, window.innerHeight - headerHeight - footerHeight - extra);
                // ตั้งความสูงโดยตรงให้เต็มพื้นที่ที่คำนวณได้
                wrapper.style.height = available + 'px';
                wrapper.style.maxHeight = available + 'px';
            }

            // ตั้งค่าเมื่อโหลด DOM และเมื่อขนาดหน้าจอเปลี่ยน
            window.addEventListener('resize', computeAndSetMaxHeight);
            window.addEventListener('orientationchange', computeAndSetMaxHeight);
            document.addEventListener('DOMContentLoaded', computeAndSetMaxHeight);
            // run once now
            computeAndSetMaxHeight();

            // ซ่อน loader เมื่อ iframe โหลดเสร็จ
            if(iframe){
                iframe.addEventListener('load', function(){
                    if(loader) loader.style.display = 'none';
                });
            }
        })();
    </script>
</body>
</html>