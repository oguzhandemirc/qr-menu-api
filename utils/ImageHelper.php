<?php
/**
 * Image Helper - Resim yükleme ve yönetimi
 */

class ImageHelper {
    
    private static $uploadDir = __DIR__ . '/../uploads/';
    private static $maxFileSize = 5 * 1024 * 1024; // 5MB
    private static $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    private static $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    
    /**
     * Resim yükle
     * 
     * @param array $file $_FILES array'den gelen dosya
     * @param string $type Dosya türü: 'categories', 'products', 'variations'
     * @param int $recordId Kayıt ID'si
     * @return array Sonuç array'i
     */
    public static function uploadImage($file, $type, $recordId) {
        try {
            // Dosya kontrolü
            if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('Dosya yükleme hatası');
            }
            
            // Dosya boyutu kontrolü
            if ($file['size'] > self::$maxFileSize) {
                throw new Exception('Dosya boyutu çok büyük (max 5MB)');
            }
            
            // Dosya türü kontrolü
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            if (!in_array($mimeType, self::$allowedTypes)) {
                throw new Exception('Geçersiz dosya türü. Sadece JPG, PNG, GIF, WEBP dosyaları kabul edilir');
            }
            
            // Dosya uzantısı kontrolü
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, self::$allowedExtensions)) {
                throw new Exception('Geçersiz dosya uzantısı');
            }
            
            // Klasör kontrolü ve oluşturma
            $targetDir = self::$uploadDir . $type . '/';
            if (!file_exists($targetDir)) {
                mkdir($targetDir, 0755, true);
            }
            
            // Dosya adı oluştur
            $fileName = $type . '_' . $recordId . '_' . time() . '.' . $extension;
            $targetPath = $targetDir . $fileName;
            
            // Eski dosyayı sil (varsa)
            self::deleteOldImage($type, $recordId);
            
            // Dosyayı taşı
            if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                throw new Exception('Dosya taşıma hatası');
            }
            
            // Resim boyutunu optimize et
            self::optimizeImage($targetPath, $mimeType);
            
            // Relatif path döndür
            $relativePath = 'uploads/' . $type . '/' . $fileName;
            
            return [
                'success' => true,
                'file_path' => $relativePath,
                'file_name' => $fileName,
                'file_size' => filesize($targetPath),
                'mime_type' => $mimeType
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Eski resmi sil
     */
    private static function deleteOldImage($type, $recordId) {
        $targetDir = self::$uploadDir . $type . '/';
        $pattern = $targetDir . $type . '_' . $recordId . '_*';
        
        foreach (glob($pattern) as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
    
    /**
     * Resimi sil
     */
    public static function deleteImage($filePath) {
        if (empty($filePath)) {
            return true;
        }
        
        $fullPath = __DIR__ . '/../' . $filePath;
        
        if (file_exists($fullPath) && is_file($fullPath)) {
            return unlink($fullPath);
        }
        
        return true;
    }
    
    /**
     * Resim optimizasyonu
     */
    private static function optimizeImage($filePath, $mimeType) {
        // Maksimum boyutlar
        $maxWidth = 1200;
        $maxHeight = 1200;
        $quality = 85;
        
        list($width, $height) = getimagesize($filePath);
        
        // Yeniden boyutlandırma gerekli mi?
        if ($width <= $maxWidth && $height <= $maxHeight) {
            return;
        }
        
        // Orantılı boyut hesapla
        $ratio = min($maxWidth / $width, $maxHeight / $height);
        $newWidth = intval($width * $ratio);
        $newHeight = intval($height * $ratio);
        
        // Yeni resim oluştur
        $newImage = imagecreatetruecolor($newWidth, $newHeight);
        
        // Şeffaflık korunması (PNG için)
        if ($mimeType === 'image/png') {
            imagealphablending($newImage, false);
            imagesavealpha($newImage, true);
            $transparent = imagecolorallocatealpha($newImage, 255, 255, 255, 127);
            imagefill($newImage, 0, 0, $transparent);
        }
        
        // Orijinal resmi yükle
        switch ($mimeType) {
            case 'image/jpeg':
                $sourceImage = imagecreatefromjpeg($filePath);
                break;
            case 'image/png':
                $sourceImage = imagecreatefrompng($filePath);
                break;
            case 'image/gif':
                $sourceImage = imagecreatefromgif($filePath);
                break;
            case 'image/webp':
                $sourceImage = imagecreatefromwebp($filePath);
                break;
            default:
                return;
        }
        
        // Yeniden boyutlandır
        imagecopyresampled($newImage, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        
        // Kaydet
        switch ($mimeType) {
            case 'image/jpeg':
                imagejpeg($newImage, $filePath, $quality);
                break;
            case 'image/png':
                imagepng($newImage, $filePath);
                break;
            case 'image/gif':
                imagegif($newImage, $filePath);
                break;
            case 'image/webp':
                imagewebp($newImage, $filePath, $quality);
                break;
        }
        
        // Belleği temizle
        imagedestroy($newImage);
        imagedestroy($sourceImage);
    }
    
    /**
     * Dosya URL'si oluştur
     */
    public static function getImageUrl($filePath) {
        if (empty($filePath)) {
            return null;
        }
        
        // Base URL'i al (örnek için localhost kullanıyoruz)
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8080';
        $baseUrl = $protocol . '://' . $host;
        
        return $baseUrl . '/' . $filePath;
    }
    
    /**
     * Desteklenen dosya türleri
     */
    public static function getAllowedTypes() {
        return [
            'types' => self::$allowedTypes,
            'extensions' => self::$allowedExtensions,
            'max_size' => self::$maxFileSize,
            'max_size_mb' => round(self::$maxFileSize / 1024 / 1024, 1)
        ];
    }
}
?>
