<?php
require_once __DIR__ . '/../includes/functions.php';
requireLogin();
$page_title = "แผนที่ลูกค้า";

$customer_groups = ['CALLIN', 'Drop Point', 'GOSHIP', 'ONLINE', 'RC งานเข้ารับ', 'Sale Driver', 'TELESALE', 'WAREHOUSE (WH)', 'สาขาใต้ทางด่วน'];
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบจัดการ</title>
    
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/Leaflet.awesome-markers/2.0.2/leaflet.awesome-markers.css" />
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    
    <style>
        #customerMap { height: 75vh; width: 100%; border-radius: 0.375rem; border: 1px solid #dee2e6; }
        .leaflet-popup-content { min-width: 240px !important; }
        .leaflet-popup-content h6 { margin-bottom: 5px; font-weight: 600; font-size: 1.1rem; }
        .leaflet-popup-content p { margin: 2px 0; font-size: 0.9rem; }
        .legend { padding: 6px 8px; font: 14px/16px Arial, Helvetica, sans-serif; background: rgba(255,255,255,0.8); box-shadow: 0 0 15px rgba(0,0,0,0.2); border-radius: 5px; line-height: 24px; }
        .legend i { width: 18px; height: 18px; float: left; margin-right: 8px; opacity: 0.9; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>

    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">
            <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-map-marked-alt"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                <div class="d-flex align-items-center gap-2">
                    <label for="groupFilter" class="form-label mb-0 fw-bold">กลุ่มลูกค้า:</label>
                    <select class="form-select form-select-sm" id="groupFilter" style="width: 200px;">
                        <option value="all">ทั้งหมด</option>
                        <?php foreach ($customer_groups as $group): ?>
                            <option value="<?php echo htmlspecialchars($group); ?>"><?php echo htmlspecialchars($group); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div class="card">
                <div class="card-body">
                    <div id="customerMap">
                         <div class="d-flex justify-content-center align-items-center h-100">
                            <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Leaflet.awesome-markers/2.0.2/leaflet.awesome-markers.min.js"></script>
    
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        
        const groupStyles = {
            'CALLIN':{color:'red',icon:'phone'},'Drop Point':{color:'blue',icon:'box-open'},'GOSHIP':{color:'green',icon:'shipping-fast'},
            'ONLINE':{color:'orange',icon:'globe'},'RC งานเข้ารับ':{color:'purple',icon:'people-carry-box'},'Sale Driver':{color:'darkred',icon:'truck'},
            'TELESALE':{color:'cadetblue',icon:'headset'},'WAREHOUSE (WH)':{color:'darkblue',icon:'warehouse'},'สาขาใต้ทางด่วน':{color:'darkpurple',icon:'road'},
            'default':{color:'gray',icon:'question-circle'}
        };

        const map = L.map('customerMap').setView([13.7563, 100.5018], 6);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);

        const markersLayer = L.layerGroup().addTo(map);
        const filterDropdown = document.getElementById('groupFilter');
        const mapContainer = document.getElementById('customerMap');
        
        const legend = L.control({position: 'bottomright'});
        legend.onAdd = function (map) {
            const div = L.DomUtil.create('div', 'info legend');
            div.innerHTML += '<h6>คำอธิบายสัญลักษณ์</h6>';
            for (const group in groupStyles) {
                if (group !== 'default' && <?php echo json_encode($customer_groups); ?>.includes(group)) {
                    const style = groupStyles[group];
                    div.innerHTML += `<i style="background:${style.color}; border-radius: 50%;"></i> <strong>${group}</strong><br>`;
                }
            }
            return div;
        };
        legend.addTo(map);

        function updateMarkers(group = 'all') {
            markersLayer.clearLayers();
            const loadingIndicator = mapContainer.querySelector('.spinner-border')?.parentNode;
            if (loadingIndicator) loadingIndicator.style.display = 'flex';

            fetch(`<?php echo BASE_URL; ?>api/get_customer_locations.php?group=${group}`)
                .then(response => response.ok ? response.json() : Promise.reject('Network response was not ok'))
                .then(locations => {
                    if (loadingIndicator) loadingIndicator.style.display = 'none';
                    if (locations.error) { return console.error('API Error:', locations.error); }
                    
                    const markerBounds = [];
                    locations.forEach(loc => {
                        const style = groupStyles[loc.group] || groupStyles['default'];
                        const awesomeIcon = L.AwesomeMarkers.icon({
                            icon: style.icon, markerColor: style.color, prefix: 'fa', iconColor: 'white'
                        });
                        
                        const marker = L.marker([loc.lat, loc.lng], { icon: awesomeIcon });
                        
                        // --- UPDATED POPUP CONTENT ---
                        let navigateButton = '';
                        if (loc.link && loc.link.startsWith('http')) {
                            navigateButton = `<a href="${loc.link}" target="_blank" class="btn btn-primary btn-sm mt-2 w-100"><i class="fas fa-directions"></i> นำทาง</a>`;
                        }

                        const popupContent = `
                            <h6>${loc.branch_name}</h6>
                            <p class="mb-1"><strong>จุดเข้ารับ:</strong> ${loc.location_name || '<em>(ไม่มีชื่อ)</em>'}</p>
                            <p class="mb-1"><strong>ผู้ติดต่อ:</strong> ${loc.contact_name || '-'}</p>
                            <p class="mb-1"><strong>โทร:</strong> ${loc.phone || '-'}</p>
                            <p class="mb-1"><strong>ที่อยู่:</strong> ${loc.address || '-'}</p>
                            ${navigateButton}
                            <div class="text-center mt-2 border-top pt-1">
                                <a href="<?php echo BASE_URL; ?>pages/customers.php?action=edit&id=${loc.customer_id}"
                                   class="small" target="_blank"
                                   title="เปิดหน้าจัดการลูกค้า">จัดการลูกค้า</a>
                            </div>
                        `;
                        
                        marker.bindPopup(popupContent);
                        markersLayer.addLayer(marker);
                        markerBounds.push([loc.lat, loc.lng]);
                    });

                    if (markerBounds.length > 0) {
                        map.fitBounds(markerBounds, { padding: [50, 50] });
                    }
                })
                .catch(error => {
                    console.error('Failed to fetch locations:', error);
                    if (loadingIndicator) loadingIndicator.style.display = 'none';
                    alert('ไม่สามารถโหลดข้อมูลตำแหน่งได้');
                });
        }

        filterDropdown.addEventListener('change', () => updateMarkers(filterDropdown.value));
        updateMarkers();
    });
    </script>
</body>
</html>