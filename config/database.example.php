<?php
/**
 * Veritabanı bağlantı ayarları - Örnek dosya
 * Bu dosyayı config/database.php olarak kopyalayın ve kendi değerlerinizi girin
 */

class Database {
    private $host = 'localhost';
    private $port = '3306'; // MAMP kullanıyorsanız 8889, standart MySQL için 3306
    private $db_name = 'your_database_name';
    private $username = 'your_username';
    private $password = 'your_password';
    private $charset = 'utf8mb4';
    private $pdo;

    public function getConnection() {
        if ($this->pdo === null) {
            try {
                // MAMP kullanıyorsanız socket path'i ekleyin
                // $socket = '/Applications/MAMP/tmp/mysql/mysql.sock';
                // $dsn = "mysql:host={$this->host};port={$this->port};dbname={$this->db_name};charset={$this->charset};unix_socket={$socket}";
                
                $dsn = "mysql:host={$this->host};port={$this->port};dbname={$this->db_name};charset={$this->charset}";
                
                $options = [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false, // Güvenlik için
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
                ];

                $this->pdo = new PDO($dsn, $this->username, $this->password, $options);
                
            } catch(PDOException $e) {
                error_log("Veritabanı bağlantı hatası: " . $e->getMessage());
                throw new Exception("Veritabanı bağlantısı kurulamadı");
            }
        }
        
        return $this->pdo;
    }

    public function closeConnection() {
        $this->pdo = null;
    }
}
?>