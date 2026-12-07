USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN tagline_en VARCHAR(255) NULL AFTER tagline,
  ADD COLUMN tagline_zh VARCHAR(255) NULL AFTER tagline_en;

ALTER TABLE promos
  ADD COLUMN tag_en VARCHAR(100) NULL AFTER tag,
  ADD COLUMN tag_zh VARCHAR(100) NULL AFTER tag_en,
  ADD COLUMN title_en VARCHAR(180) NULL AFTER title,
  ADD COLUMN title_zh VARCHAR(180) NULL AFTER title_en,
  ADD COLUMN description_en TEXT NULL AFTER description,
  ADD COLUMN description_zh TEXT NULL AFTER description_en;

ALTER TABLE facilities
  ADD COLUMN title_en VARCHAR(180) NULL AFTER title,
  ADD COLUMN title_zh VARCHAR(180) NULL AFTER title_en,
  ADD COLUMN description_en TEXT NULL AFTER description,
  ADD COLUMN description_zh TEXT NULL AFTER description_en,
  ADD COLUMN label_en VARCHAR(100) NULL AFTER label,
  ADD COLUMN label_zh VARCHAR(100) NULL AFTER label_en;

ALTER TABLE gallery
  ADD COLUMN title_en VARCHAR(180) NULL AFTER title,
  ADD COLUMN title_zh VARCHAR(180) NULL AFTER title_en;

UPDATE settings
SET tagline = 'Menginap Lebih. Merasakan Lebih.',
    tagline_en = 'Stay More. Feel More.',
    tagline_zh = '住得更多，感受更多。'
WHERE id = 1 AND tagline = 'Stay More. Feel More.';

UPDATE promos SET
  tag_en = 'ROOM',
  tag_zh = '客房',
  title_en = 'Superior Room',
  title_zh = '高级客房',
  description_en = 'A comfortable room for your stay. Contact the hotel for amenities and availability.',
  description_zh = '舒适客房，满足您的入住需求。请联系酒店了解设施及房态。'
WHERE title = 'Superior Room';

UPDATE promos SET
  tag_en = 'ROOM',
  tag_zh = '客房',
  title_en = 'Deluxe Room',
  title_zh = '豪华客房',
  description_en = 'Find a room that suits your trip. Contact the hotel for amenities and availability.',
  description_zh = '选择适合您旅程的客房。请联系酒店了解设施及房态。'
WHERE title = 'Deluxe Room';

UPDATE promos SET
  tag_en = 'ROOM',
  tag_zh = '客房',
  title_en = 'Suite Room',
  title_zh = '套房',
  description_en = 'Enjoy a thoughtfully designed space for a comfortable stay. Contact the hotel for amenities and availability.',
  description_zh = '享受精心设计的舒适休憩空间。请联系酒店了解设施及房态。'
WHERE title = 'Suite Room';

UPDATE facilities SET
  title = 'Kamar Nyaman', title_en = 'Comfortable Rooms', title_zh = '舒适客房',
  description_en = 'Comfortable rooms to recharge after a busy day.',
  description_zh = '舒适的客房，让您在一天行程后尽情放松。',
  label = '01 / MENGINAP', label_en = '01 / STAY', label_zh = '01 / 入住'
WHERE title = 'Comfortable Rooms';

UPDATE facilities SET
  title = 'Restoran', title_en = 'Restaurant', title_zh = '餐厅',
  description_en = 'Food and drinks to make your day even better.',
  description_zh = '精选餐饮，为您的每一天增添美好。',
  label = '02 / MAKAN', label_en = '02 / DINE', label_zh = '02 / 餐饮'
WHERE title = 'Restaurant';

UPDATE facilities SET
  title = 'Rapat & Acara', title_en = 'Meeting & Events', title_zh = '会议与活动',
  description_en = 'Spaces for meetings, events, and business needs.',
  description_zh = '满足会议、活动及商务需求的空间。',
  label = '03 / TERHUBUNG', label_en = '03 / CONNECT', label_zh = '03 / 会议'
WHERE title = 'Meeting & Events';

UPDATE facilities SET
  title = 'Layanan Tamu', title_en = 'Guest Services', title_zh = '宾客服务',
  description_en = 'Our team is here to make your visit easier.',
  description_zh = '酒店团队随时为您提供协助，让旅程更加轻松。',
  label = '04 / LAYANAN', label_en = '04 / SERVICE', label_zh = '04 / 服务'
WHERE title = 'Guest Services';
