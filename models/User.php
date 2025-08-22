<?php
/**
 * User Model - Kullanıcı yönetimi
 */

class User {
    private $db;
    
    public function __construct($database) {
        $this->db = $database->getConnection();
    }
    
    /**
     * Kullanıcı girişi - detaylı hata mesajları ile
     */
    public function login($username, $password) {
        // Önce kullanıcıyı bul (aktif/pasif fark etmez)
        $sql = "SELECT id, username, email, password_hash, full_name, role, is_active 
                FROM users 
                WHERE (username = :username OR email = :email)";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':username', $username);
        $stmt->bindParam(':email', $username);
        $stmt->execute();
        
        $user = $stmt->fetch();
        
        // Kullanıcı bulunamadı
        if (!$user) {
            return ['error' => 'user_not_found', 'message' => 'Kullanıcı bulunamadı'];
        }
        
        // Şifre kontrolü
        if (!SecurityHelper::verifyPassword($password, $user['password_hash'])) {
            return ['error' => 'invalid_password', 'message' => 'Geçersiz şifre'];
        }
        
        // Hesap pasif mi?
        if ($user['is_active'] == 0) {
            return ['error' => 'account_inactive', 'message' => 'Hesabınız pasif durumda. Lütfen yönetici ile iletişime geçin'];
        }
        
        // Başarılı giriş
        unset($user['password_hash']);
        return ['success' => true, 'user' => $user];
    }
    
    /**
     * Tüm kullanıcıları listele
     */
    public function getAllUsers() {
        $sql = "SELECT u.id, u.username, u.email, u.full_name, u.role, u.is_active, 
                       u.created_at, u.updated_at,
                       creator.full_name as created_by_name,
                       updater.full_name as updated_by_name
                FROM users u
                LEFT JOIN users creator ON u.created_by = creator.id
                LEFT JOIN users updater ON u.updated_by = updater.id
                ORDER BY u.created_at DESC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Kullanıcıyı ID ile getir
     */
    public function getUserById($id) {
        $sql = "SELECT id, username, email, full_name, role, is_active, created_at, updated_at
                FROM users WHERE id = :id";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        
        return $stmt->fetch();
    }
    
    /**
     * Yeni kullanıcı ekle
     */
    public function createUser($data, $created_by) {
        try {
            $this->db->beginTransaction();
            
            $sql = "INSERT INTO users (username, email, password_hash, full_name, role, created_by, updated_by) 
                    VALUES (:username, :email, :password_hash, :full_name, :role, :created_by, :updated_by)";
            
            $password_hash = SecurityHelper::hashPassword($data['password']);
            
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':username', $data['username']);
            $stmt->bindParam(':email', $data['email']);
            $stmt->bindParam(':password_hash', $password_hash);
            $stmt->bindParam(':full_name', $data['full_name']);
            $stmt->bindParam(':role', $data['role']);
            $stmt->bindParam(':created_by', $created_by);
            $stmt->bindParam(':updated_by', $created_by);
            
            $stmt->execute();
            $user_id = $this->db->lastInsertId();
            
            // Audit log
            $this->logAudit('users', $user_id, 'CREATE', null, null, null, $created_by);
            
            $this->db->commit();
            return $user_id;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Kullanıcıyı güncelle
     */
    public function updateUser($id, $data, $updated_by) {
        try {
            $this->db->beginTransaction();
            
            // Mevcut değerleri al (audit için)
            $old_user = $this->getUserById($id);
            
            $sql = "UPDATE users SET ";
            $fields = [];
            $params = [':id' => $id, ':updated_by' => $updated_by];
            
            foreach ($data as $key => $value) {
                if ($key === 'password' && !empty($value)) {
                    $fields[] = "password_hash = :password_hash";
                    $params[':password_hash'] = SecurityHelper::hashPassword($value);
                    
                    // Audit log for password change
                    $this->logAudit('users', $id, 'UPDATE', 'password_hash', '[HIDDEN]', '[HIDDEN]', $updated_by);
                    
                } elseif (in_array($key, ['username', 'email', 'full_name', 'role', 'is_active'])) {
                    $fields[] = "$key = :$key";
                    $params[":$key"] = $value;
                    
                    // Audit log
                    if (isset($old_user[$key]) && $old_user[$key] != $value) {
                        $this->logAudit('users', $id, 'UPDATE', $key, $old_user[$key], $value, $updated_by);
                    }
                }
            }
            
            if (empty($fields)) {
                throw new Exception('Güncellenecek alan bulunamadı');
            }
            
            $fields[] = "updated_by = :updated_by";
            $sql .= implode(', ', $fields) . " WHERE id = :id";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Kullanıcıyı pasif yap (soft delete)
     */
    public function deactivateUser($id, $deactivated_by) {
        try {
            $this->db->beginTransaction();
            
            $sql = "UPDATE users SET is_active = 0, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':updated_by', $deactivated_by);
            $stmt->execute();
            
            // Audit log
            $this->logAudit('users', $id, 'DEACTIVATE', 'is_active', '1', '0', $deactivated_by);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Kullanıcıyı aktif yap (reactivate)
     */
    public function activateUser($id, $activated_by) {
        try {
            $this->db->beginTransaction();
            
            $sql = "UPDATE users SET is_active = 1, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':updated_by', $activated_by);
            $stmt->execute();
            
            // Audit log
            $this->logAudit('users', $id, 'ACTIVATE', 'is_active', '0', '1', $activated_by);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Kullanıcıyı tamamen sil (hard delete)
     */
    public function deleteUserPermanently($id, $deleted_by) {
        try {
            $this->db->beginTransaction();
            
            // Önce kullanıcı bilgilerini al (audit için)
            $user = $this->getUserById($id);
            if (!$user) {
                throw new Exception('Kullanıcı bulunamadı');
            }
            
            // Audit log kaydı (silmeden önce)
            $this->logAudit('users', $id, 'HARD_DELETE', 'all_data', json_encode($user), null, $deleted_by);
            
            // Kullanıcıyı tamamen sil
            $sql = "DELETE FROM users WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Audit log kaydı
     */
    private function logAudit($table_name, $record_id, $action, $field_name, $old_value, $new_value, $user_id) {
        $sql = "INSERT INTO audit_logs (table_name, record_id, action, field_name, old_value, new_value, user_id) 
                VALUES (:table_name, :record_id, :action, :field_name, :old_value, :new_value, :user_id)";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':table_name', $table_name);
        $stmt->bindParam(':record_id', $record_id);
        $stmt->bindParam(':action', $action);
        $stmt->bindParam(':field_name', $field_name);
        $stmt->bindParam(':old_value', $old_value);
        $stmt->bindParam(':new_value', $new_value);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
    }
}
?>
