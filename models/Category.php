<?php
/**
 * Category Model - Kategori yönetimi (Ana ve Alt Kategoriler)
 */

class Category {
    private $db;
    
    public function __construct($database) {
        $this->db = $database->getConnection();
    }
    
    /**
     * Tüm kategorileri ağaç yapısında getir - sadece aktifler (public kullanım)
     */
    public function getAllCategoriesTree() {
        $sql = "SELECT c.*, 
                       creator.full_name as created_by_name,
                       updater.full_name as updated_by_name,
                       parent.name as parent_name
                FROM categories c
                LEFT JOIN users creator ON c.created_by = creator.id
                LEFT JOIN users updater ON c.updated_by = updater.id
                LEFT JOIN categories parent ON c.parent_id = parent.id
                WHERE c.is_active = 1
                ORDER BY c.parent_id ASC, c.sort_order ASC, c.name ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        
        $categories = $stmt->fetchAll();
        
        // Ağaç yapısına dönüştür
        return $this->buildCategoryTree($categories);
    }
    
    /**
     * Tüm kategorileri getir (aktif + pasif) - admin paneli için
     */
    public function getAllCategoriesAdmin() {
        $sql = "SELECT c.*, 
                       creator.full_name as created_by_name,
                       updater.full_name as updated_by_name,
                       parent.name as parent_name
                FROM categories c
                LEFT JOIN users creator ON c.created_by = creator.id
                LEFT JOIN users updater ON c.updated_by = updater.id
                LEFT JOIN categories parent ON c.parent_id = parent.id
                ORDER BY c.is_active DESC, c.parent_id ASC, c.sort_order ASC, c.name ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        
        $categories = $stmt->fetchAll();
        
        // Ağaç yapısına dönüştür (pasiflerle birlikte)
        return $this->buildCategoryTree($categories);
    }
    
    /**
     * Ana kategorileri getir (parent_id = NULL)
     */
    public function getMainCategories() {
        $sql = "SELECT c.*, 
                       creator.full_name as created_by_name,
                       updater.full_name as updated_by_name
                FROM categories c
                LEFT JOIN users creator ON c.created_by = creator.id
                LEFT JOIN users updater ON c.updated_by = updater.id
                WHERE c.parent_id IS NULL AND c.is_active = 1
                ORDER BY c.sort_order ASC, c.name ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Alt kategorileri getir
     */
    public function getSubCategories($parent_id) {
        $sql = "SELECT c.*, 
                       creator.full_name as created_by_name,
                       updater.full_name as updated_by_name
                FROM categories c
                LEFT JOIN users creator ON c.created_by = creator.id
                LEFT JOIN users updater ON c.updated_by = updater.id
                WHERE c.parent_id = :parent_id AND c.is_active = 1
                ORDER BY c.sort_order ASC, c.name ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':parent_id', $parent_id);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
    
    /**
     * Kategoriyi ID ile getir
     */
    public function getCategoryById($id) {
        $sql = "SELECT c.*, 
                       creator.full_name as created_by_name,
                       updater.full_name as updated_by_name,
                       parent.name as parent_name
                FROM categories c
                LEFT JOIN users creator ON c.created_by = creator.id
                LEFT JOIN users updater ON c.updated_by = updater.id
                LEFT JOIN categories parent ON c.parent_id = parent.id
                WHERE c.id = :id";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        
        return $stmt->fetch();
    }
    
    /**
     * Yeni kategori ekle
     */
    public function createCategory($data, $created_by) {
        try {
            $this->db->beginTransaction();
            
            $sql = "INSERT INTO categories (name, description, image_url, show_image, parent_id, sort_order, created_by, updated_by) 
                    VALUES (:name, :description, :image_url, :show_image, :parent_id, :sort_order, :created_by, :updated_by)";
            
            $stmt = $this->db->prepare($sql);
            
            $image_url = $data['image_url'] ?? null;
            $show_image = $data['show_image'] ?? true;
            $parent_id = (!empty($data['parent_id'])) ? $data['parent_id'] : null;
            
            // Her zaman otomatik olarak en son sıra numarasını +1 yap (frontend'den gelen sort_order'ı yoksay)
            $sort_order = $this->getNextSortOrder($parent_id);
            
            $stmt->bindParam(':name', $data['name']);
            $description = $data['description'] ?? null;
            $stmt->bindParam(':description', $description);
            $stmt->bindParam(':image_url', $image_url);
            $stmt->bindParam(':show_image', $show_image);
            $stmt->bindParam(':parent_id', $parent_id);
            $stmt->bindParam(':sort_order', $sort_order);
            $stmt->bindParam(':created_by', $created_by);
            $stmt->bindParam(':updated_by', $created_by);
            
            $stmt->execute();
            $category_id = $this->db->lastInsertId();
            
            // Audit log
            $this->logAudit('categories', $category_id, 'CREATE', null, null, null, $created_by);
            
            $this->db->commit();
            return $category_id;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Kategoriyi güncelle
     */
    public function updateCategory($id, $data, $updated_by) {
        try {
            $this->db->beginTransaction();
            
            // Mevcut değerleri al (audit için)
            $old_category = $this->getCategoryById($id);
            
            $sql = "UPDATE categories SET ";
            $fields = [];
            $params = [':id' => $id, ':updated_by' => $updated_by];
            
            // is_active değişikliği kontrolü için
            $is_active_changed = false;
            $new_is_active = null;
            
            foreach ($data as $key => $value) {
                if (in_array($key, ['name', 'description', 'image_url', 'show_image', 'parent_id', 'sort_order', 'is_active'])) {
                    // undefined değerleri boş string yap
                    if ($value === null || $value === 'undefined') {
                        $value = '';
                    }
                    
                    // parent_id için özel işlem - boş string'i NULL yap
                    if ($key === 'parent_id' && empty($value)) {
                        $value = null;
                    }
                    
                    // is_active değişikliği kontrolü
                    if ($key === 'is_active' && isset($old_category[$key]) && $old_category[$key] != $value) {
                        $is_active_changed = true;
                        $new_is_active = $value;
                        
                        // Eğer aktif yapılıyorsa (0'dan 1'e) ve bu bir child kategori ise, parent kontrolü yap
                        if (($value == 1 || $value === '1' || $value === true) && $old_category['parent_id'] !== null) {
                            $parent_category = $this->getCategoryById($old_category['parent_id']);
                            if (!$parent_category) {
                                throw new Exception('Üst kategori bulunamadı');
                            }
                            
                            if ($parent_category['is_active'] == 0) {
                                throw new Exception('Üst kategori aktif olmadan bu kategoriyi aktif edemezsiniz. Önce üst kategoriyi aktif yapın.');
                            }
                        }
                    }
                    
                    $fields[] = "$key = :$key";
                    $params[":$key"] = $value;
                    
                    // Audit log
                    if (isset($old_category[$key]) && $old_category[$key] != $value) {
                        $this->logAudit('categories', $id, 'UPDATE', $key, $old_category[$key], $value, $updated_by);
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
            
            // Eğer is_active pasif yapıldıysa (1'den 0'a), cascade işlemi yap
            if ($is_active_changed && $new_is_active == 0) {
                $this->cascadeDeactivateSubcategories($id, $updated_by);
                $this->cascadeDeactivateProducts($id, $updated_by);
            }
            

            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Kategorilerin sıralamasını güncelle
     */
    public function updateCategoryOrder($orderData, $updated_by, $parent_id = null) {
        try {
            $this->db->beginTransaction();
            
            foreach ($orderData as $item) {
                if (!isset($item['id']) || !isset($item['sort_order'])) {
                    throw new Exception('Geçersiz sıralama verisi');
                }
                
                // Sadece belirtilen ID'yi güncelle
                $sql = "UPDATE categories SET sort_order = :sort_order, updated_by = :updated_by WHERE id = :id";
                
                $stmt = $this->db->prepare($sql);
                $stmt->bindParam(':sort_order', $item['sort_order']);
                $stmt->bindParam(':updated_by', $updated_by);
                $stmt->bindParam(':id', $item['id']);
                $stmt->execute();
                
                // Audit log
                $this->logAudit('categories', $item['id'], 'UPDATE', 'sort_order', 'previous', $item['sort_order'], $updated_by);
            }
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Kategori silindiğinde sıralamayı yeniden düzenle
     */
    public function reorderAfterDelete($parent_id = null) {
        $sql = "SELECT id FROM categories WHERE parent_id " . 
               ($parent_id === null ? "IS NULL" : "= :parent_id") . 
               " ORDER BY sort_order ASC, name ASC";
        
        $stmt = $this->db->prepare($sql);
        if ($parent_id !== null) {
            $stmt->bindParam(':parent_id', $parent_id);
        }
        $stmt->execute();
        
        $categories = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Sıralamayı yeniden düzenle
        foreach ($categories as $index => $category_id) {
            $new_sort_order = $index + 1;
            $sql = "UPDATE categories SET sort_order = :sort_order WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':sort_order', $new_sort_order);
            $stmt->bindParam(':id', $category_id);
            $stmt->execute();
        }
        
        return true;
    }
    
    /**
     * Kategoriyi sil (soft delete - pasife çek)
     * Alt kategorileri öksüz bırakır (parent_id = NULL yapar)
     */
    public function deleteCategory($id, $deleted_by, $cascade = false) {
        try {
            $this->db->beginTransaction();
            
            // Kategori bilgilerini al (resim silmek için)
            $category = $this->getCategoryById($id);
            if (!$category) {
                throw new Exception('Kategori bulunamadı');
            }
            
            if ($category['is_active'] == 0) {
                throw new Exception('Kategori zaten pasif durumda');
            }
            
            // Parent ID'yi sakla (sıralama yeniden düzenleme için)
            $parent_id = $category['parent_id'];
            
            if ($cascade) {
                // Cascade: Alt kategoriler ve ürünleri de pasif yap
                $this->cascadeDeactivateSubcategories($id, $deleted_by);
                $this->cascadeDeactivateProducts($id, $deleted_by);
            } else {
                // Alt kategorileri öksüz bırak (parent_id = NULL)
                $sql = "UPDATE categories SET parent_id = NULL, updated_by = :updated_by WHERE parent_id = :parent_id";
                $stmt = $this->db->prepare($sql);
                $stmt->bindParam(':parent_id', $id);
                $stmt->bindParam(':updated_by', $deleted_by);
                $stmt->execute();
                
                // Alt kategorilerin audit log'u
                if ($stmt->rowCount() > 0) {
                    $this->logAudit('categories', $id, 'ORPHAN_SUBCATEGORIES', 'parent_id', $id, 'NULL', $deleted_by);
                }
                
                // Ürünleri de öksüz bırak (category_id = NULL)
                $sql = "UPDATE products SET category_id = NULL, updated_by = :updated_by WHERE category_id = :category_id";
                $stmt = $this->db->prepare($sql);
                $stmt->bindParam(':category_id', $id);
                $stmt->bindParam(':updated_by', $deleted_by);
                $stmt->execute();
                
                // Ürünlerin audit log'u
                if ($stmt->rowCount() > 0) {
                    $this->logAudit('products', $id, 'ORPHAN_PRODUCTS', 'category_id', $id, 'NULL', $deleted_by);
                }
            }
            
            // Ana kategoriyi pasif yap
            $sql = "UPDATE categories SET is_active = 0, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':updated_by', $deleted_by);
            $stmt->execute();
            
            // Kategori resmini sil
            if ($category['image_url']) {
                require_once __DIR__ . '/../utils/ImageHelper.php';
                ImageHelper::deleteImage($category['image_url']);
            }
            
            // Audit log
            $this->logAudit('categories', $id, 'DELETE', 'is_active', '1', '0', $deleted_by);
            
            // Sıralamayı yeniden düzenle
            $this->reorderAfterDelete($parent_id);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Kategoriyi tamamen sil (hard delete)
     */
    public function permanentDeleteCategory($id, $deleted_by, $cascade = false) {
        try {
            $this->db->beginTransaction();
            
            // Kategori bilgilerini al (resim silmek için)
            $category = $this->getCategoryById($id);
            if (!$category) {
                throw new Exception('Kategori bulunamadı');
            }
            
            // Parent ID'yi sakla (sıralama yeniden düzenleme için)
            $parent_id = $category['parent_id'];
            
            if ($cascade) {
                // Cascade: Alt kategoriler ve ürünleri de tamamen sil
                $this->cascadePermanentDeleteSubcategories($id, $deleted_by);
                $this->cascadePermanentDeleteProducts($id, $deleted_by);
            } else {
                // Alt kategorileri öksüz bırak (parent_id = NULL)
                $sql = "UPDATE categories SET parent_id = NULL, updated_by = :updated_by WHERE parent_id = :parent_id";
                $stmt = $this->db->prepare($sql);
                $stmt->bindParam(':parent_id', $id);
                $stmt->bindParam(':updated_by', $deleted_by);
                $stmt->execute();
                
                // Ürünleri de öksüz bırak (category_id = NULL)
                $sql = "UPDATE products SET category_id = NULL, updated_by = :updated_by WHERE category_id = :category_id";
                $stmt = $this->db->prepare($sql);
                $stmt->bindParam(':category_id', $id);
                $stmt->bindParam(':updated_by', $deleted_by);
                $stmt->execute();
            }
            
            // Audit log önce ekle
            $this->logAudit('categories', $id, 'HARD_DELETE', 'kategori', 'exists', 'deleted', $deleted_by);
            
            // Kategori resmini sil
            if (!empty($category['image_url'])) {
                require_once __DIR__ . '/../utils/ImageHelper.php';
                ImageHelper::deleteImage($category['image_url']);
            }
            
            // Ana kategoriyi tamamen sil
            $sql = "DELETE FROM categories WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            
            // Sıralamayı yeniden düzenle
            $this->reorderAfterDelete($parent_id);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Alt kategorileri cascade ile tamamen sil
     */
    private function cascadePermanentDeleteSubcategories($parent_id, $deleted_by) {
        // Alt kategorileri bul (resim bilgisiyle birlikte)
        $sql = "SELECT id, image_url FROM categories WHERE parent_id = :parent_id";
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':parent_id', $parent_id);
        $stmt->execute();
        $subcategories = $stmt->fetchAll();
        
        foreach ($subcategories as $sub) {
            // Recursive: Alt kategorinin de alt kategorileri varsa onları da sil
            $this->cascadePermanentDeleteSubcategories($sub['id'], $deleted_by);
            $this->cascadePermanentDeleteProducts($sub['id'], $deleted_by);
            
            // Audit log
            $this->logAudit('categories', $sub['id'], 'CASCADE_HARD_DELETE', 'kategori', 'exists', 'deleted', $deleted_by);
            
            // Alt kategori resmini sil
            if (!empty($sub['image_url'])) {
                require_once __DIR__ . '/../utils/ImageHelper.php';
                ImageHelper::deleteImage($sub['image_url']);
            }
            
            // Bu alt kategoriyi tamamen sil
            $sql = "DELETE FROM categories WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $sub['id']);
            $stmt->execute();
        }
    }
    
    /**
     * Kategorinin ürünlerini cascade ile tamamen sil
     */
    private function cascadePermanentDeleteProducts($category_id, $deleted_by) {
        // Ürünleri bul ve sil (resim bilgisiyle birlikte)
        $sql = "SELECT id, image_url FROM products WHERE category_id = :category_id";
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':category_id', $category_id);
        $stmt->execute();
        $products = $stmt->fetchAll();
        
        foreach ($products as $product) {
            // Audit log
            $this->logAudit('products', $product['id'], 'CASCADE_HARD_DELETE', 'ürün', 'exists', 'deleted', $deleted_by);
            
            // Ürün resmini sil
            if (!empty($product['image_url'])) {
                require_once __DIR__ . '/../utils/ImageHelper.php';
                ImageHelper::deleteImage($product['image_url']);
            }
            
            // Ürünü tamamen sil
            $sql = "DELETE FROM products WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $product['id']);
            $stmt->execute();
        }
    }
    
    /**
     * Alt kategorileri cascade ile pasif yap
     */
    private function cascadeDeactivateSubcategories($parent_id, $deleted_by) {
        // Alt kategorileri bul
        $sql = "SELECT id FROM categories WHERE parent_id = :parent_id AND is_active = 1";
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':parent_id', $parent_id);
        $stmt->execute();
        $subcategories = $stmt->fetchAll();
        
        foreach ($subcategories as $sub) {
            // Recursive: Alt kategorinin de alt kategorileri varsa onları da pasif yap
            $this->cascadeDeactivateSubcategories($sub['id'], $deleted_by);
            $this->cascadeDeactivateProducts($sub['id'], $deleted_by);
            
            // Bu alt kategoriyi pasif yap
            $sql = "UPDATE categories SET is_active = 0, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $sub['id']);
            $stmt->bindParam(':updated_by', $deleted_by);
            $stmt->execute();
            
            // Audit log
            $this->logAudit('categories', $sub['id'], 'CASCADE_DELETE', 'is_active', '1', '0', $deleted_by);
        }
    }
    
    /**
     * Kategorinin ürünlerini cascade ile pasif yap
     */
    private function cascadeDeactivateProducts($category_id, $deleted_by) {
        // Kategorinin ürünlerini pasif yap (is_available = 0)
        $sql = "UPDATE products SET is_available = 0, updated_by = :updated_by WHERE category_id = :category_id AND is_available = 1";
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':category_id', $category_id);
        $stmt->bindParam(':updated_by', $deleted_by);
        $stmt->execute();
        
        // Audit log
        if ($stmt->rowCount() > 0) {
            $this->logAudit('products', $category_id, 'CASCADE_DELETE_PRODUCTS', 'is_available', '1', '0', $deleted_by);
        }
    }
    
    /**
     * Kategori ağacını oluştur
     */
    private function buildCategoryTree($categories) {
        $tree = [];
        $lookup = [];
        
        // Önce tüm kategorileri lookup array'ine ekle
        foreach ($categories as $category) {
            $category['children'] = [];
            $lookup[$category['id']] = $category;
        }
        
        // Ağaç yapısını oluştur
        foreach ($categories as $category) {
            if ($category['parent_id'] === null) {
                // Ana kategoriler için referans kullan
                $tree[] = &$lookup[$category['id']];
            } else {
                if (isset($lookup[$category['parent_id']])) {
                    // Child kategorileri parent'a referans olarak ekle
                    $lookup[$category['parent_id']]['children'][] = &$lookup[$category['id']];
                }
            }
        }
        
        return $tree;
    }
    
    /**
     * Kategoriyi aktif yap
     */
    public function activateCategory($id, $activated_by) {
        try {
            $this->db->beginTransaction();
            
            // Kategori bilgilerini al
            $category = $this->getCategoryById($id);
            if (!$category) {
                throw new Exception('Kategori bulunamadı');
            }
            
            // Eğer bu bir child kategori ise, parent kategorisinin aktif olup olmadığını kontrol et
            if ($category['parent_id'] !== null) {
                $parent_category = $this->getCategoryById($category['parent_id']);
                if (!$parent_category) {
                    throw new Exception('Üst kategori bulunamadı');
                }
                
                if ($parent_category['is_active'] == 0) {
                    throw new Exception('Üst kategori aktif olmadan bu kategoriyi aktif edemezsiniz. Önce üst kategoriyi aktif yapın.');
                }
            }
            
            $sql = "UPDATE categories SET is_active = 1, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':updated_by', $activated_by);
            $stmt->execute();
            
            // Audit log
            $this->logAudit('categories', $id, 'ACTIVATE', 'is_active', '0', '1', $activated_by);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Kategoriyi pasif yap (cascade ile alt kategoriler ve ürünler de pasif olur)
     */
    public function deactivateCategory($id, $deactivated_by) {
        try {
            $this->db->beginTransaction();
            
            // Alt kategorileri ve ürünleri cascade ile pasif yap
            $this->cascadeDeactivateSubcategories($id, $deactivated_by);
            $this->cascadeDeactivateProducts($id, $deactivated_by);
            
            // Ana kategoriyi pasif yap
            $sql = "UPDATE categories SET is_active = 0, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':updated_by', $deactivated_by);
            $stmt->execute();
            
            // Audit log
            $this->logAudit('categories', $id, 'DEACTIVATE', 'is_active', '1', '0', $deactivated_by);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Kategori resmini güncelle
     */
    public function updateCategoryImage($id, $image_path, $updated_by) {
        try {
            $this->db->beginTransaction();
            
            // Eski resmi al
            $old_category = $this->getCategoryById($id);
            $old_image = $old_category['image_url'] ?? null;
            
            $sql = "UPDATE categories SET image_url = :image_url, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':image_url', $image_path);
            $stmt->bindParam(':updated_by', $updated_by);
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            
            // Audit log
            $this->logAudit('categories', $id, 'UPDATE', 'image_url', $old_image, $image_path, $updated_by);
            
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
     * Kategoriyi ve tüm alt kategorilerini/ürünlerini toptan aktif yap
     */
    public function activateCategoryWithChildren($id, $activated_by) {
        try {
            $this->db->beginTransaction();
            
            // Kategori bilgilerini al
            $category = $this->getCategoryById($id);
            if (!$category) {
                throw new Exception('Kategori bulunamadı');
            }
            
            // Eğer bu bir child kategori ise, parent kategorisinin aktif olup olmadığını kontrol et
            if ($category['parent_id'] !== null) {
                $parent_category = $this->getCategoryById($category['parent_id']);
                if (!$parent_category) {
                    throw new Exception('Üst kategori bulunamadı');
                }
                
                if ($parent_category['is_active'] == 0) {
                    throw new Exception('Üst kategori aktif olmadan bu kategoriyi aktif edemezsiniz. Önce üst kategoriyi aktif yapın.');
                }
            }
            
            // Ana kategoriyi aktif yap
            $sql = "UPDATE categories SET is_active = 1, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':updated_by', $activated_by);
            $stmt->execute();
            
            // Alt kategorileri cascade ile aktif yap
            $this->cascadeActivateSubcategories($id, $activated_by);
            
            // Ürünleri cascade ile aktif yap
            $this->cascadeActivateProducts($id, $activated_by);
            
            // Audit log
            // $this->logAudit('categories', $id, 'ACT_W_CHILD', 'is_active', '0', '1', $activated_by);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Kategoriyi ve tüm alt kategorilerini/ürünlerini toptan pasif yap
     */
    public function deactivateCategoryWithChildren($id, $deactivated_by) {
        try {
            $this->db->beginTransaction();
            
            // Alt kategorileri cascade ile pasif yap
            $this->cascadeDeactivateSubcategories($id, $deactivated_by);
            
            // Ürünleri cascade ile pasif yap
            $this->cascadeDeactivateProducts($id, $deactivated_by);
            
            // Ana kategoriyi pasif yap
            $sql = "UPDATE categories SET is_active = 0, updated_by = :updated_by WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':updated_by', $deactivated_by);
            $stmt->execute();
            
            // Audit log
            // $this->logAudit('categories', $id, 'DEACT_W_CHILD', 'is_active', '1', '0', $deactivated_by);
            
            $this->db->commit();
            return true;
            
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
    /**
     * Alt kategorileri cascade ile aktif yap
     */
    private function cascadeActivateSubcategories($parent_id, $activated_by) {
        // Tüm alt kategorileri recursive olarak bul ve aktif yap
        $sql = "WITH RECURSIVE category_tree AS (
                    SELECT id, parent_id, is_active, 0 as level
                    FROM categories 
                    WHERE parent_id = :parent_id
                    
                    UNION ALL
                    
                    SELECT c.id, c.parent_id, c.is_active, ct.level + 1
                    FROM categories c
                    INNER JOIN category_tree ct ON c.parent_id = ct.id
                )
                SELECT id FROM category_tree WHERE is_active = 0";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':parent_id', $parent_id);
        $stmt->execute();
        $subcategories = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (!empty($subcategories)) {
            $placeholders = str_repeat('?,', count($subcategories) - 1) . '?';
            $sql = "UPDATE categories SET is_active = 1, updated_by = ? WHERE id IN ($placeholders)";
            $stmt = $this->db->prepare($sql);
            $params = array_merge([$activated_by], $subcategories);
            $stmt->execute($params);
            
            // Audit log for each subcategory
            // foreach ($subcategories as $sub_id) {
            //     $this->logAudit('categories', $sub_id, 'CASCADE_ACT', 'is_active', '0', '1', $activated_by);
            // }
        }
    }
    
    /**
     * Ürünleri cascade ile aktif yap
     */
    private function cascadeActivateProducts($category_id, $activated_by) {
        // Kategoriye ait tüm ürünleri bul ve aktif yap
        $sql = "WITH RECURSIVE category_tree AS (
                    SELECT id FROM categories WHERE id = :category_id
                    
                    UNION ALL
                    
                    SELECT c.id
                    FROM categories c
                    INNER JOIN category_tree ct ON c.parent_id = ct.id
                )
                SELECT p.id FROM products p
                INNER JOIN category_tree ct ON p.category_id = ct.id
                WHERE p.is_available = 0";
        
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':category_id', $category_id);
        $stmt->execute();
        $products = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (!empty($products)) {
            $placeholders = str_repeat('?,', count($products) - 1) . '?';
            $sql = "UPDATE products SET is_available = 1, updated_by = ? WHERE id IN ($placeholders)";
            $stmt = $this->db->prepare($sql);
            $params = array_merge([$activated_by], $products);
            $stmt->execute($params);
            
            // Audit log for each product
            // foreach ($products as $product_id) {
            //     $this->logAudit('products', $product_id, 'CASCADE_ACT', 'is_available', '0', '1', $activated_by);
            // }
        }
    }
    
    /**
     * Belirtilen parent_id için bir sonraki sort_order değerini al
     */
    private function getNextSortOrder($parent_id = null) {
        $sql = "SELECT MAX(sort_order) as max_sort_order FROM categories WHERE parent_id " . 
               ($parent_id === null ? "IS NULL" : "= :parent_id");
        
        $stmt = $this->db->prepare($sql);
        if ($parent_id !== null) {
            $stmt->bindParam(':parent_id', $parent_id);
        }
        $stmt->execute();
        
        $result = $stmt->fetch();
        $max_sort_order = $result['max_sort_order'] ?? 0;
        
        return $max_sort_order + 1;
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
