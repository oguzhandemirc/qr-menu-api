-- Ürün Varyasyonları Tablosu
-- Bu dosyayı MAMP'taki phpMyAdmin ile import edebilirsiniz

USE qr_menu_db;

-- Ürün varyasyonları tablosu
CREATE TABLE IF NOT EXISTS product_variations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    name VARCHAR(100) NOT NULL, -- Örn: "500ml", "1 Litre", "Büyük Boy"
    description TEXT, -- Varyasyon açıklaması
    current_price DECIMAL(10,2) NOT NULL,
    previous_price DECIMAL(10,2) NULL,
    size_info VARCHAR(50), -- Boyut bilgisi (500ml, 1L vb.)
    weight_info VARCHAR(50), -- Ağırlık bilgisi
    portion_info VARCHAR(50), -- Porsiyon bilgisi (1 kişilik, 2 kişilik vb.)
    is_default BOOLEAN DEFAULT FALSE, -- Ana ürün için varsayılan varyasyon
    is_available BOOLEAN DEFAULT TRUE,
    sort_order INT DEFAULT 0, -- Listeleme sırası
    image_url VARCHAR(255), -- Varyasyona özel resim
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by INT NOT NULL,
    updated_by INT NOT NULL,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX idx_product_id (product_id),
    INDEX idx_is_default (is_default),
    INDEX idx_sort_order (sort_order),
    INDEX idx_is_available (is_available)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mevcut ürünler için varsayılan varyasyon oluştur
INSERT INTO product_variations (product_id, name, description, current_price, previous_price, is_default, created_by, updated_by)
SELECT 
    id as product_id,
    '1 Porsiyon' as name,
    'Standart porsiyon' as description,
    current_price,
    previous_price,
    TRUE as is_default,
    created_by,
    updated_by
FROM products 
WHERE id IN (SELECT id FROM products WHERE is_available = 1);

-- Örnek varyasyonlar ekle (mevcut Köfte ürünü için)
INSERT INTO product_variations (product_id, name, description, current_price, previous_price, size_info, portion_info, sort_order, created_by, updated_by)
VALUES 
(1, 'Küçük Porsiyon', '2 adet köfte', 35.00, 30.00, NULL, '2 adet', 1, 1, 1),
(1, 'Büyük Porsiyon', '4 adet köfte', 65.00, 60.00, NULL, '4 adet', 2, 1, 1);

-- Limonata örneği için yeni ürün ve varyasyonları
INSERT INTO products (category_id, name, description, current_price, previous_price, created_by, updated_by)
VALUES (2, 'Limonata', 'Taze sıkılmış limonata', 200.00, NULL, 1, 1);

SET @limonata_id = LAST_INSERT_ID();

INSERT INTO product_variations (product_id, name, description, current_price, previous_price, size_info, sort_order, is_default, created_by, updated_by)
VALUES 
(@limonata_id, '1 Porsiyon (250ml)', 'Standart bardak limonata', 200.00, NULL, '250ml', 0, TRUE, 1, 1),
(@limonata_id, '500ml', 'Orta boy limonata', 300.00, NULL, '500ml', 1, FALSE, 1, 1),
(@limonata_id, '1 Litre', 'Büyük boy limonata', 500.00, NULL, '1L', 2, FALSE, 1, 1);

-- Audit log tablosuna varyasyon desteği eklendi (zaten mevcut yapı destekliyor)
-- Sadece table_name olarak 'product_variations' kullanacağız

SELECT 'Product variations table created successfully' as message;
