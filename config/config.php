<?php
/**
 * Genel konfigürasyon ayarları
 */

// Hata raporlama (production'da kapatılmalı)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Zaman dilimi
date_default_timezone_set('Europe/Istanbul');

// CORS ayarları (React frontend için)
header('Access-Control-Allow-Origin: *'); // Şimdilik herkese açık
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS, PATCH');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept, Origin');
header('Access-Control-Allow-Credentials: true');
header('Content-Type: application/json; charset=UTF-8');

// Preflight requests için
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Güvenlik headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');

// API sabitler
define('API_VERSION', 'v1');
define('JWT_SECRET', 'your_jwt_secret_key_here_change_this'); // Production'da güvenli bir key kullanın
define('JWT_EXPIRY', 3600); // 1 saat

// Dosya upload ayarları
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB
define('UPLOAD_PATH', __DIR__ . '/../uploads/');

// QR kod ayarları
define('QR_SIZE', 300);
define('QR_MARGIN', 10);

// Response helper function
function sendResponse($status_code, $data = null, $message = null) {
    http_response_code($status_code);
    
    $response = [];
    if ($message) $response['message'] = $message;
    if ($data !== null) $response['data'] = $data;
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit();
}

// Error handler
function handleError($message, $status_code = 500) {
    error_log($message);
    sendResponse($status_code, null, $message);
}
?>
