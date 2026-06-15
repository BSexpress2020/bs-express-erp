-- Insert districts for Bangkok
INSERT INTO districts (name, province_id) SELECT 'พระนคร', id FROM provinces WHERE name = 'กรุงเทพมหานคร';
INSERT INTO districts (name, province_id) SELECT 'ดุสิต', id FROM provinces WHERE name = 'กรุงเทพมหานคร';
INSERT INTO districts (name, province_id) SELECT 'หนองจอก', id FROM provinces WHERE name = 'กรุงเทพมหานคร';
INSERT INTO districts (name, province_id) SELECT 'บางรัก', id FROM provinces WHERE name = 'กรุงเทพมหานคร';
INSERT INTO districts (name, province_id) SELECT 'บางเขน', id FROM provinces WHERE name = 'กรุงเทพมหานคร';
INSERT INTO districts (name, province_id) SELECT 'บางกะปิ', id FROM provinces WHERE name = 'กรุงเทพมหานคร';
INSERT INTO districts (name, province_id) SELECT 'ปทุมวัน', id FROM provinces WHERE name = 'กรุงเทพมหานคร';
INSERT INTO districts (name, province_id) SELECT 'ป้อมปราบศัตรูพ่าย', id FROM provinces WHERE name = 'กรุงเทพมหานคร';
INSERT INTO districts (name, province_id) SELECT 'พระโขนง', id FROM provinces WHERE name = 'กรุงเทพมหานคร';
INSERT INTO districts (name, province_id) SELECT 'มีนบุรี', id FROM provinces WHERE name = 'กรุงเทพมหานคร';

-- Insert subdistricts for พระนคร
INSERT INTO subdistricts (name, district_id, postal_code) SELECT 'พระบรมมหาราชวัง', id, '10200' FROM districts WHERE name = 'พระนคร';
INSERT INTO subdistricts (name, district_id, postal_code) SELECT 'วังบูรพาภิรมย์', id, '10200' FROM districts WHERE name = 'พระนคร';
INSERT INTO subdistricts (name, district_id, postal_code) SELECT 'วัดราชบพิธ', id, '10200' FROM districts WHERE name = 'พระนคร';
INSERT INTO subdistricts (name, district_id, postal_code) SELECT 'สำราญราษฎร์', id, '10200' FROM districts WHERE name = 'พระนคร';
INSERT INTO subdistricts (name, district_id, postal_code) SELECT 'ศาลเจ้าพ่อเสือ', id, '10200' FROM districts WHERE name = 'พระนคร';

-- Insert subdistricts for ดุสิต
INSERT INTO subdistricts (name, district_id, postal_code) SELECT 'บางขุนพรหม', id, '10300' FROM districts WHERE name = 'ดุสิต';
INSERT INTO subdistricts (name, district_id, postal_code) SELECT 'วชิรพยาบาล', id, '10300' FROM districts WHERE name = 'ดุสิต';
INSERT INTO subdistricts (name, district_id, postal_code) SELECT 'สวนจิตรลดา', id, '10300' FROM districts WHERE name = 'ดุสิต';