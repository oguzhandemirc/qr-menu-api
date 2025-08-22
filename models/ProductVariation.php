<?php
/**
 * ProductVariation Model - Ürün varyasyonları yönetimi
 */

class ProductVariation {
    private $db;
    
    public function __construct($database) {
        $this->db = $database->getConnection();
    }
    
    /**
     * Ürünün tüm varyasyonlarını getir
     */
    public function getVariationsByProductId($product_id) {
        $sql = "SELECT pv.*, 
                       p.name as product_name,
                       creator.full_name as created_by_name,
                       updater.full_name as updated_by_name
                FROM product_variations pv
                JOIN products p ON pv.product_id = p.id
                LEFT JOIN users creator ON pv.created_by = creator.id
                LEFT JOIN users updater ON pv.updated_by = updater.id
                WHERE pv.product_id = :product_id AND pv.is_available = 1
                ORDER BY pv.is_default DESC, pv.sort_order ASC, pv.current_price ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':product_id', $product_id);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Tüm ürünleri varyasyonlarıyla birlikte getir
     */
    public function getAllProductsWithVariations() {
        $sql = "SELECT p.*, 
                       c.name as category_name,
                       pc.full_name as created_by_name,
                       pu.full_name as updated_by_name
                FROM products p
                JOIN categories c ON p.category_id = c.id
                LEFT JOIN users pc ON p.created_by = pc.id
                LEFT JOIN users pu ON p.updated_by = pu.id
                WHERE p.is_available = 1 AND c.is_active = 1
                ORDER BY c.sort_order ASC, p.sort_order ASC, p.name ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        
        $products = $stmt->fetchAll();
        
        // Her ürün için varyasyonları ekle
        foreach ($products as &$product) {
            $product['variations'] = $this->getVariationsByProductId($product['id']);
        }
        
        return $products;
    }
    
    /**
     * Kategoriye göre ürünleri varyasyonlarıyla birlikte getir
     */
    public function getProductsWithVariationsByCategory($category_id) {
        $sql = "SELECT p.*, 
                       c.name as category_name,
                       pc.full_name as created_by_name,
                       pu.full_name as updated_by_name
                FROM products p
                JOIN categories c ON p.category_id = c.id
                LEFT JOIN users pc ON p.created_by = pc.id
                LEFT JOIN users pu ON p.updated_by = pu.id
                WHERE p.category_id = :category_id AND p.is_available = 1 AND c.is_active = 1
                ORDER BY p.sort_order ASC, p.name ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':category_id', $category_id);
        $stmt->execute();
        
        $products = $stmt->fetchAll();
        
        // Her ürün için varyasyonları ekle
        foreach ($products as &$product) {
            $product['variations'] = $this->getVariationsByProductId($product['id']);
        }
        
        return $products;
    }
    
    /**
     * Varyasyonu ID ile getir
     */
    public function getVariationById($id) {
        $sql = "SELECT pv.*, 
                       p.name as product_name,
                       creator.full_name as created_by_name,
                       updater.full_name as updated_by_name
                FROM product_variations pv
                JOIN products p ON pv.product_id = p.id
                LEFT JOIN users creator ON pv.created_by = creator.id
                LEFT JOIN users updater ON pv.updated_by = updater.id
                WHERE pv.id = :id";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        
        return $stmt->fetch();
    }
    
    /**
     * Yeni varyasyon ekle
     */
    public function createVariation($data, $created_by) {
        try {
            $this->db->beginTransaction();
            
            $sql = "INSERT INTO product_variations (product_id, name, description, current_price, previous_price, size_info, weight_info, portion_info, is_default, sort_order, image_url, created_by, updated_by) 
                    VALUES (:product_id, :name, :description, :current_price, :previous_price, :size_info, :weight_info, :portion_info, :is_default, :sort_order, :image_url, :created_by, :updated_by)";
            
            $stmt = $this->db->prepare($sql);
            
            $description = $data['description'] ?? null;
            $previous_price = $data['previous_price'] ?? null;
            $size_info = $data['size_info'] ?? null;
            $weight_info = $data['weight_info'] ?? null;
            $portion_info = $data['portion_info'] ?? null;
            $is_default = isset($data['is_default']) ? (int)$data['is_default'] : 0;
            $sort_order = $data['sort_order'] ?? 0;
            $image_url = $data['image_url'] ?? null;
            
            $stmt->bindParam(':product_id', $data['product_id']);
            $stmt->bindParam(':name', $data['name']);
            $stmt->bindParam(':description', $description);
            $stmt->bindParam(':current_price', $data['current_price']);
            $stmt->bindParam(':previous_price', $previous_price);
            $stmt->bindParam(':size_info', $size_info);
            $stmt->bindParam(':weight_info', $weight_info);
            $stmt->bindParam(':portion_info', $portion_info);
            $stmt->bindParam(':is_default', $is_default);
            $stmt->bindParam(':sort_order', $sort_order);
            $stmt->bindParam(':image_url', $image_url);
            $stmt->bindParam(':created_by', $created_by);
            $stmt->bindParam(':updated_by', $created_by);
            
            $stmt->execute();
            $variation_id = $this->db->lastInsertId();
            
            // Eğer bu varsayılan varyasyon ise, diğerlerini varsayılan olmaktan çıkar
            if ($is_default) {
                $this->updateDefaultVariation($data['product_id'], $variation_id);
            }
            
            // Audit log
            $this->logAudit('product_variations', $variation_id, 'CREATE', null, null, null, $created_by);
            
            $this->db->commit();
            return $variation_id;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Varyasyonu güncelle
     */
    public function updateVariation($id, $data, $updated_by) {
        try {
            $this->db->beginTransaction();
            
            // Mevcut değerleri al (audit için)
            $old_variation = $this->getVariationById($id);
            
            $sql = "UPDATE product_variations SET ";
            $fields = [];
            $params = [':id' => $id, ':updated_by' => $updated_by];
            
            foreach ($data as $key => $value) {
                if (in_array($key, ['name', 'description', 'current_price', 'previous_price', 'size_info', 'weight_info', 'portion_info', 'is_default', 'is_available', 'sort_order', 'image_url'])) {
                    $fields[] = "$key = :$key";
                    $params[":$key"] = $value;
                    
                    // Audit log - özellikle fiyat değişiklikleri için önemli
                    if (isset($old_variation[$key]) && $old_variation[$key] != $value) {
                        $this->logAudit('product_variations', $id, 'UPDATE', $key, $old_variation[$key], $value, $updated_by);
                        
                        // Fiyat değişikliği için özel log
                        if ($key === 'current_price') {
                            error_log("Varyasyon fiyat değişikliği - ID: $id, Eski: {$old_variation[$key]}, Yeni: $value, Kullanıcı: $updated_by");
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
            
            // Eğer varsayılan varyasyon güncellendiyse, diğerlerini varsayılan olmaktan çıkar
            if (isset($data['is_default']) && $data['is_default']) {
                $this->updateDefaultVariation($old_variation['product_id'], $id);
            }
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Varyasyonu sil (soft delete)
     */
    public function deleteVariation($id, $deleted_by) {
        try {
            $this->db->beginTransaction();
            
            $variation = $this->getVariationById($id);
            
            if ($variation['is_default']) {
                throw new Exception('Varsayılan varyasyon silinemez. Önce başka bir varyasyonu varsayılan yapın.');
            }
            
            $sql = "UPDATE product_variations SET is_available = 0, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':updated_by', $deleted_by);
            $stmt->execute();
            
            // Audit log
            $this->logAudit('product_variations', $id, 'DELETE', 'is_available', '1', '0', $deleted_by);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Varsayılan varyasyonu güncelle
     */
    private function updateDefaultVariation($product_id, $new_default_id) {
        // Önce tüm varyasyonları varsayılan olmaktan çıkar
        $sql = "UPDATE product_variations SET is_default = 0 WHERE product_id = :product_id";
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':product_id', $product_id);
        $stmt->execute();
        
        // Yeni varsayılanı ayarla
        $sql = "UPDATE product_variations SET is_default = 1 WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':id', $new_default_id);
        $stmt->execute();
    }
    
    /**
     * Varyasyon fiyat geçmişini getir
     */
    public function getVariationPriceHistory($variation_id) {
        $sql = "SELECT al.*, u.full_name as user_name, pv.name as variation_name, p.name as product_name
                FROM audit_logs al
                JOIN users u ON al.user_id = u.id
                JOIN product_variations pv ON al.record_id = pv.id
                JOIN products p ON pv.product_id = p.id
                WHERE al.table_name = 'product_variations' 
                AND al.record_id = :variation_id 
                AND al.field_name IN ('current_price', 'previous_price')
                ORDER BY al.created_at DESC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':variation_id', $variation_id);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Son varyasyon güncellemelerini getir
     */
    public function getRecentVariationUpdates($limit = 10) {
        $sql = "SELECT al.*, u.full_name as user_name, pv.name as variation_name, p.name as product_name
                FROM audit_logs al
                JOIN users u ON al.user_id = u.id
                JOIN product_variations pv ON al.record_id = pv.id
                JOIN products p ON pv.product_id = p.id
                WHERE al.table_name = 'product_variations'
                ORDER BY al.created_at DESC
                LIMIT :limit";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Varyasyon resmini güncelle
     */
    public function updateVariationImage($id, $image_path, $updated_by) {
        try {
            $this->db->beginTransaction();
            
            // Eski resmi al
            $old_variation = $this->getVariationById($id);
            $old_image = $old_variation['image_url'] ?? null;
            
            $sql = "UPDATE product_variations SET image_url = :image_url, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':image_url', $image_path);
            $stmt->bindParam(':updated_by', $updated_by);
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            
            // Audit log
            $this->logAudit('product_variations', $id, 'UPDATE', 'image_url', $old_image, $image_path, $updated_by);
            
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
     * Varyasyonu tamamen sil (hard delete)
     */
    public function permanentDeleteVariation($id, $deleted_by) {
        try {
            $this->db->beginTransaction();
            
            // Varyasyon bilgilerini al (resim silmek için)
            $variation = $this->getVariationById($id);
            if (!$variation) {
                throw new Exception('Varyasyon bulunamadı');
            }
            
            if ($variation['is_default']) {
                throw new Exception('Varsayılan varyasyon tamamen silinemez. Önce başka bir varyasyonu varsayılan yapın.');
            }
            
            // Audit log önce ekle
            $this->logAudit('product_variations', $id, 'HARD_DELETE', 'varyasyon', 'exists', 'deleted', $deleted_by);
            
            // Varyasyon resmini sil
            if (!empty($variation['image_url'])) {
                require_once __DIR__ . '/../utils/ImageHelper.php';
                ImageHelper::deleteImage($variation['image_url']);
            }
            
            // Varyasyonu tamamen sil
            $sql = "DELETE FROM product_variations WHERE id = :id";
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
