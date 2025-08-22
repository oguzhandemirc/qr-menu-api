<?php
/**
 * Product Model - Ürün yönetimi
 */

class Product {
    private $db;
    
    public function __construct($database) {
        $this->db = $database->getConnection();
    }
    
    /**
     * Tüm ürünleri getir
     */
    public function getAllProducts() {
        $sql = "SELECT p.*, 
                       c.name as category_name,
                       creator.full_name as created_by_name,
                       updater.full_name as updated_by_name
                FROM products p
                JOIN categories c ON p.category_id = c.id
                LEFT JOIN users creator ON p.created_by = creator.id
                LEFT JOIN users updater ON p.updated_by = updater.id
                WHERE p.is_available = 1 AND c.is_active = 1
                ORDER BY c.sort_order ASC, p.sort_order ASC, p.name ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Kategoriye göre ürünleri getir
     */
    public function getProductsByCategory($category_id) {
        $sql = "SELECT p.*, 
                       c.name as category_name,
                       creator.full_name as created_by_name,
                       updater.full_name as updated_by_name
                FROM products p
                JOIN categories c ON p.category_id = c.id
                LEFT JOIN users creator ON p.created_by = creator.id
                LEFT JOIN users updater ON p.updated_by = updater.id
                WHERE p.category_id = :category_id AND p.is_available = 1 AND c.is_active = 1
                ORDER BY p.sort_order ASC, p.name ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':category_id', $category_id);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Ürünü ID ile getir
     */
    public function getProductById($id) {
        $sql = "SELECT p.*, 
                       c.name as category_name,
                       creator.full_name as created_by_name,
                       updater.full_name as updated_by_name
                FROM products p
                JOIN categories c ON p.category_id = c.id
                LEFT JOIN users creator ON p.created_by = creator.id
                LEFT JOIN users updater ON p.updated_by = updater.id
                WHERE p.id = :id";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        
        return $stmt->fetch();
    }
    
    /**
     * Yeni ürün ekle
     */
    public function createProduct($data, $created_by) {
        try {
            $this->db->beginTransaction();
            
            $sql = "INSERT INTO products (category_id, name, description, current_price, previous_price, image_url, sort_order, created_by, updated_by) 
                    VALUES (:category_id, :name, :description, :current_price, :previous_price, :image_url, :sort_order, :created_by, :updated_by)";
            
            $stmt = $this->db->prepare($sql);
            
            $previous_price = $data['previous_price'] ?? null;
            $image_url = $data['image_url'] ?? null;
            $sort_order = $data['sort_order'] ?? 0;
            
            $stmt->bindParam(':category_id', $data['category_id']);
            $stmt->bindParam(':name', $data['name']);
            $stmt->bindParam(':description', $data['description']);
            $stmt->bindParam(':current_price', $data['current_price']);
            $stmt->bindParam(':previous_price', $previous_price);
            $stmt->bindParam(':image_url', $image_url);
            $stmt->bindParam(':sort_order', $sort_order);
            $stmt->bindParam(':created_by', $created_by);
            $stmt->bindParam(':updated_by', $created_by);
            
            $stmt->execute();
            $product_id = $this->db->lastInsertId();
            
            // Audit log
            $this->logAudit('products', $product_id, 'CREATE', null, null, null, $created_by);
            
            $this->db->commit();
            return $product_id;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Ürünü güncelle
     */
    public function updateProduct($id, $data, $updated_by) {
        try {
            $this->db->beginTransaction();
            
            // Mevcut değerleri al (audit için)
            $old_product = $this->getProductById($id);
            
            $sql = "UPDATE products SET ";
            $fields = [];
            $params = [':id' => $id, ':updated_by' => $updated_by];
            
            foreach ($data as $key => $value) {
                if (in_array($key, ['category_id', 'name', 'description', 'current_price', 'previous_price', 'image_url', 'is_available', 'sort_order'])) {
                    $fields[] = "$key = :$key";
                    $params[":$key"] = $value;
                    
                    // Audit log - özellikle fiyat değişiklikleri için önemli
                    if (isset($old_product[$key]) && $old_product[$key] != $value) {
                        $this->logAudit('products', $id, 'UPDATE', $key, $old_product[$key], $value, $updated_by);
                        
                        // Fiyat değişikliği için özel log
                        if ($key === 'current_price') {
                            error_log("Ürün fiyat değişikliği - ID: $id, Eski: {$old_product[$key]}, Yeni: $value, Kullanıcı: $updated_by");
                        }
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
     * Ürünü sil (soft delete)
     */
    public function deleteProduct($id, $deleted_by) {
        try {
            $this->db->beginTransaction();
            
            $sql = "UPDATE products SET is_available = 0, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':updated_by', $deleted_by);
            $stmt->execute();
            
            // Audit log
            $this->logAudit('products', $id, 'DELETE', 'is_available', '1', '0', $deleted_by);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Ürün fiyat geçmişini getir
     */
    public function getProductPriceHistory($product_id) {
        $sql = "SELECT al.*, u.full_name as user_name
                FROM audit_logs al
                JOIN users u ON al.user_id = u.id
                WHERE al.table_name = 'products' 
                AND al.record_id = :product_id 
                AND al.field_name IN ('current_price', 'previous_price')
                ORDER BY al.created_at DESC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':product_id', $product_id);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * En son güncellemeleri getir
     */
    public function getRecentUpdates($limit = 10) {
        $sql = "SELECT al.*, u.full_name as user_name, p.name as product_name
                FROM audit_logs al
                JOIN users u ON al.user_id = u.id
                JOIN products p ON al.record_id = p.id
                WHERE al.table_name = 'products'
                ORDER BY al.created_at DESC
                LIMIT :limit";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Ürün resmini güncelle
     */
    public function updateProductImage($id, $image_path, $updated_by) {
        try {
            $this->db->beginTransaction();
            
            // Eski resmi al
            $old_product = $this->getProductById($id);
            $old_image = $old_product['image_url'] ?? null;
            
            $sql = "UPDATE products SET image_url = :image_url, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':image_url', $image_path);
            $stmt->bindParam(':updated_by', $updated_by);
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            
            // Audit log
            $this->logAudit('products', $id, 'UPDATE', 'image_url', $old_image, $image_path, $updated_by);
            
            // Eski resmi sil
            if ($old_image && $old_image !== $image_path) {
                require_once __DIR__ . '/../utils/ImageHelper.php';
                ImageHelper::deleteImage($old_image);
            }
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Ürünü tamamen sil (hard delete)
     */
    public function permanentDeleteProduct($id, $deleted_by) {
        try {
            $this->db->beginTransaction();
            
            // Ürün bilgilerini al (resim silmek için)
            $product = $this->getProductById($id);
            if (!$product) {
                throw new Exception('Ürün bulunamadı');
            }
            
            // Audit log önce ekle
            $this->logAudit('products', $id, 'HARD_DELETE', 'ürün', 'exists', 'deleted', $deleted_by);
            
            // Ürün resmini sil
            if (!empty($product['image_url'])) {
                require_once __DIR__ . '/../utils/ImageHelper.php';
                ImageHelper::deleteImage($product['image_url']);
            }
            
            // Ürünü tamamen sil
            $sql = "DELETE FROM products WHERE id = :id";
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
