-- QR Menu Database Schema
-- Bu dosyayı MAMP'taki phpMyAdmin ile import edebilirsiniz

CREATE DATABASE IF NOT EXISTS qr_menu_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE qr_menu_db;

-- Test tablosu (veritabanı bağlantısını test etmek için)
CREATE TABLE IF NOT EXISTS test_table (
    id INT AUTO_INCREMENT PRIMARY KEY,
    test_message VARCHAR(100) DEFAULT 'Database connection successful',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Test verisi ekle
INSERT INTO test_table (test_message) VALUES ('Veritabanı bağlantısı başarılı');

-- Kullanıcı testi
SELECT 'Database created successfully' as message;
