<?php
/**
 * QR Menu API - Ana entry point
 */

session_start();

// Config dosyalarını dahil et
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'utils/SecurityHelper.php';
require_once 'utils/ImageHelper.php';

// Model dosyalarını dahil et
require_once 'models/User.php';
require_once 'models/Category.php';
require_once 'models/Product.php';
require_once 'models/ProductVariation.php';

// Request method ve URI'yi al
$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Query parameter'dan URI al (htaccess çalışmıyorsa)
if (isset($_GET['uri'])) {
    $uri = $_GET['uri'];
}

// Debug için URI'yi loglayalım
error_log("Requested URI: " . $uri);

// Rate limiting kontrolü
$clientIP = $_SERVER['REMOTE_ADDR'];
if (!SecurityHelper::checkRateLimit($clientIP, 100, 3600)) { // 100 request/hour
    sendResponse(429, null, 'Çok fazla istek. Lütfen daha sonra tekrar deneyin.');
}

// Authentication helper
function requireAuth() {
    $headers = getallheaders();
    $token = null;
    
    if (isset($headers['Authorization'])) {
        $auth_header = $headers['Authorization'];
        if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
            $token = $matches[1];
        }
    }
    
    if (!$token) {
        sendResponse(401, null, 'Token gerekli');
    }
    
    $payload = SecurityHelper::validateJWT($token);
    if (!$payload) {
        sendResponse(401, null, 'Geçersiz token');
    }
    
    return $payload;
}

// JSON input helper
function getJsonInput() {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        sendResponse(400, null, 'Geçersiz JSON');
    }
    
    return SecurityHelper::sanitizeInput($data);
}

// Router
try {
    // Ana route kontrolü
    if ($uri === '/' || $uri === '/api' || $uri === '/api/') {
        sendResponse(200, [
            'name' => 'QR Menu API',
            'version' => API_VERSION,
            'status' => 'active',
            'timestamp' => date('Y-m-d H:i:s')
        ], 'API çalışıyor');
    }
    
    // Basit test endpoint
    if ($uri === '/test' || $uri === '/api/test') {
        sendResponse(200, [
            'test' => 'success',
            'method' => $method,
            'uri' => $uri,
            'timestamp' => date('Y-m-d H:i:s')
        ], 'Test endpoint çalışıyor');
    }
    
    // Database connection test
    if ($uri === '/api/test-db' || $uri === '/test-db') {
        try {
            $database = new Database();
            $connection = $database->getConnection();
            
            // Test sorgusu
            $stmt = $connection->query("SELECT 1 as test");
            $result = $stmt->fetch();
            
            if ($result && $result['test'] == 1) {
                sendResponse(200, [
                    'database' => 'connected',
                    'test_query' => 'success'
                ], 'Veritabanı bağlantısı başarılı');
            } else {
                sendResponse(500, null, 'Veritabanı test sorgusu başarısız');
            }
        } catch (Exception $e) {
            sendResponse(500, null, 'Veritabanı bağlantı hatası: ' . $e->getMessage());
        }
    }
    
    // Health check
    if ($uri === '/api/health' || $uri === '/health') {
        sendResponse(200, [
            'status' => 'healthy',
            'timestamp' => date('Y-m-d H:i:s'),
            'uptime' => sys_getloadavg(),
            'memory_usage' => memory_get_usage(true)
        ], 'Sistem sağlıklı');
    }
    
    // Database instance
    $database = new Database();
    
    // AUTH ENDPOINTS
    // Login
    if ($uri === '/auth/login' && $method === 'POST') {
        $data = getJsonInput();
        
        if (empty($data['username']) || empty($data['password'])) {
            sendResponse(400, null, 'Kullanıcı adı ve şifre gerekli');
        }
        
        $userModel = new User($database);
        $result = $userModel->login($data['username'], $data['password']);
        
        // Başarılı giriş
        if (isset($result['success']) && $result['success']) {
            $user = $result['user'];
            $token = SecurityHelper::generateJWT([
                'user_id' => $user['id'],
                'username' => $user['username'],
                'role' => $user['role']
            ]);
            
            sendResponse(200, [
                'user' => $user,
                'token' => $token
            ], 'Giriş başarılı');
        } else {
            // Hata durumları - spesifik hata kodları ile
            $errorCode = $result['error'] ?? 'unknown_error';
            $message = $result['message'] ?? 'Bilinmeyen hata';
            
            switch ($errorCode) {
                case 'user_not_found':
                    sendResponse(404, ['error_code' => $errorCode], $message);
                    break;
                case 'invalid_password':
                    sendResponse(401, ['error_code' => $errorCode], $message);
                    break;
                case 'account_inactive':
                    sendResponse(403, ['error_code' => $errorCode], $message);
                    break;
                default:
                    sendResponse(500, ['error_code' => $errorCode], $message);
            }
        }
    }
    
    // USER MANAGEMENT ENDPOINTS
    // Get all users
    if ($uri === '/users' && $method === 'GET') {
        $auth = requireAuth();
        
        if ($auth['role'] !== 'ana_hesap') {
            sendResponse(403, null, 'Bu işlem için Ana Hesap yetkisi gerekli');
        }
        
        $userModel = new User($database);
        $users = $userModel->getAllUsers();
        sendResponse(200, $users, 'Kullanıcılar listelendi');
    }
    
    // Get user by ID
    if (preg_match('/^\/users\/(\d+)$/', $uri, $matches) && $method === 'GET') {
        $auth = requireAuth();
        $user_id = $matches[1];
        
        if ($auth['role'] !== 'ana_hesap' && $auth['user_id'] != $user_id) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        $userModel = new User($database);
        $user = $userModel->getUserById($user_id);
        
        if ($user) {
            sendResponse(200, $user, 'Kullanıcı bulundu');
        } else {
            sendResponse(404, null, 'Kullanıcı bulunamadı');
        }
    }
    
    // Create user
    if ($uri === '/users' && $method === 'POST') {
        $auth = requireAuth();
        
        if ($auth['role'] !== 'ana_hesap') {
            sendResponse(403, null, 'Bu işlem için Ana Hesap yetkisi gerekli');
        }
        
        $data = getJsonInput();
        
        $required_fields = ['username', 'email', 'password', 'full_name', 'role'];
        foreach ($required_fields as $field) {
            if (empty($data[$field])) {
                sendResponse(400, null, "Gerekli alan eksik: $field");
            }
        }
        
        $userModel = new User($database);
        $user_id = $userModel->createUser($data, $auth['user_id']);
        sendResponse(201, ['id' => $user_id], 'Kullanıcı oluşturuldu');
    }
    
    // Update user
    if (preg_match('/^\/users\/(\d+)$/', $uri, $matches) && $method === 'PUT') {
        $auth = requireAuth();
        $user_id = $matches[1];
        
        if ($auth['role'] !== 'ana_hesap' && $auth['user_id'] != $user_id) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        $data = getJsonInput();
        
        $userModel = new User($database);
        $userModel->updateUser($user_id, $data, $auth['user_id']);
        sendResponse(200, null, 'Kullanıcı güncellendi');
    }
    
    // Deactivate user (soft delete) - PATCH /users/{id}/deactivate
    if (preg_match('/^\/users\/(\d+)\/deactivate$/', $uri, $matches) && $method === 'PATCH') {
        $auth = requireAuth();
        $user_id = $matches[1];
        
        if ($auth['role'] !== 'ana_hesap') {
            sendResponse(403, null, 'Bu işlem için Ana Hesap yetkisi gerekli');
        }
        
        if ($auth['user_id'] == $user_id) {
            sendResponse(400, null, 'Kendi hesabınızı pasif yapamazsınız');
        }
        
        try {
            $userModel = new User($database);
            $userModel->deactivateUser($user_id, $auth['user_id']);
            sendResponse(200, null, 'Kullanıcı pasif yapıldı');
        } catch (Exception $e) {
            error_log("Deactivate user error: " . $e->getMessage());
            sendResponse(500, null, 'Kullanıcı pasif yapılamadı: ' . $e->getMessage());
        }
    }
    
    // Activate user - PATCH /users/{id}/activate
    if (preg_match('/^\/users\/(\d+)\/activate$/', $uri, $matches) && $method === 'PATCH') {
        $auth = requireAuth();
        $user_id = $matches[1];
        
        if ($auth['role'] !== 'ana_hesap') {
            sendResponse(403, null, 'Bu işlem için Ana Hesap yetkisi gerekli');
        }
        
        try {
            $userModel = new User($database);
            $userModel->activateUser($user_id, $auth['user_id']);
            sendResponse(200, null, 'Kullanıcı aktif yapıldı');
        } catch (Exception $e) {
            error_log("Activate user error: " . $e->getMessage());
            sendResponse(500, null, 'Kullanıcı aktif yapılamadı: ' . $e->getMessage());
        }
    }
    
    // Delete user permanently (hard delete) - DELETE /users/{id}/permanent
    if (preg_match('/^\/users\/(\d+)\/permanent$/', $uri, $matches) && $method === 'DELETE') {
        $auth = requireAuth();
        $user_id = $matches[1];
        
        if ($auth['role'] !== 'ana_hesap') {
            sendResponse(403, null, 'Bu işlem için Ana Hesap yetkisi gerekli');
        }
        
        if ($auth['user_id'] == $user_id) {
            sendResponse(400, null, 'Kendi hesabınızı silemezsiniz');
        }
        
        try {
            $userModel = new User($database);
            $userModel->deleteUserPermanently($user_id, $auth['user_id']);
            sendResponse(200, null, 'Kullanıcı tamamen silindi');
        } catch (Exception $e) {
            error_log("Delete user permanently error: " . $e->getMessage());
            sendResponse(500, null, 'Kullanıcı silinemedi: ' . $e->getMessage());
        }
    }
    
    // CATEGORY MANAGEMENT ENDPOINTS
    // Get all categories (tree structure)
    if ($uri === '/categories' && $method === 'GET') {
        $categoryModel = new Category($database);
        
        // Authorization header kontrolü
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        
        if (strpos($authHeader, 'Bearer ') === 0) {
            // Authenticated user - admin ise tüm kategorileri göster
            try {
                $auth = requireAuth();
                if (in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
                    // Admin kullanıcılar için pasif kategoriler de dahil
                    $categories = $categoryModel->getAllCategoriesAdmin();
                    sendResponse(200, $categories, 'Tüm kategoriler listelendi (admin)');
                } else {
                    // Normal kullanıcı için sadece aktifler
                    $categories = $categoryModel->getAllCategoriesTree();
                    sendResponse(200, $categories, 'Kategoriler listelendi');
                }
            } catch (Exception $e) {
                // Token geçersiz ise public görünüm
                $categories = $categoryModel->getAllCategoriesTree();
                sendResponse(200, $categories, 'Kategoriler listelendi');
            }
        } else {
            // Anonymous user - sadece aktif kategoriler
            $categories = $categoryModel->getAllCategoriesTree();
            sendResponse(200, $categories, 'Kategoriler listelendi');
        }
    }
    
    // Get main categories only
    if ($uri === '/categories/main' && $method === 'GET') {
        $categoryModel = new Category($database);
        $categories = $categoryModel->getMainCategories();
        sendResponse(200, $categories, 'Ana kategoriler listelendi');
    }
    
    // Get subcategories
    if (preg_match('/^\/categories\/(\d+)\/subcategories$/', $uri, $matches) && $method === 'GET') {
        $parent_id = $matches[1];
        
        $categoryModel = new Category($database);
        $categories = $categoryModel->getSubCategories($parent_id);
        sendResponse(200, $categories, 'Alt kategoriler listelendi');
    }
    
    // Get category by ID
    if (preg_match('/^\/categories\/(\d+)$/', $uri, $matches) && $method === 'GET') {
        $category_id = $matches[1];
        
        $categoryModel = new Category($database);
        $category = $categoryModel->getCategoryById($category_id);
        
        if ($category) {
            sendResponse(200, $category, 'Kategori bulundu');
        } else {
            sendResponse(404, null, 'Kategori bulunamadı');
        }
    }
    
    // Create category
    if ($uri === '/categories' && $method === 'POST') {
        $auth = requireAuth();
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        $data = getJsonInput();
        
        if (empty($data['name'])) {
            sendResponse(400, null, 'Kategori adı gerekli');
        }
        
        $categoryModel = new Category($database);
        $category_id = $categoryModel->createCategory($data, $auth['user_id']);
        sendResponse(201, ['id' => $category_id], 'Kategori oluşturuldu');
    }
    
    // Update category
    if (preg_match('/^\/categories\/(\d+)$/', $uri, $matches) && $method === 'PUT') {
        $auth = requireAuth();
        $category_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        $data = getJsonInput();
        
        $categoryModel = new Category($database);
        $categoryModel->updateCategory($category_id, $data, $auth['user_id']);
        sendResponse(200, null, 'Kategori güncellendi');
    }
    
    // Activate category - PATCH /categories/{id}/activate
    if (preg_match('/^\/categories\/(\d+)\/activate$/', $uri, $matches) && $method === 'PATCH') {
        $auth = requireAuth();
        $category_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        try {
            $categoryModel = new Category($database);
            $categoryModel->activateCategory($category_id, $auth['user_id']);
            sendResponse(200, null, 'Kategori aktif yapıldı');
        } catch (Exception $e) {
            error_log("Activate category error: " . $e->getMessage());
            sendResponse(500, null, 'Kategori aktif yapılamadı: ' . $e->getMessage());
        }
    }
    
    // Deactivate category - PATCH /categories/{id}/deactivate
    if (preg_match('/^\/categories\/(\d+)\/deactivate$/', $uri, $matches) && $method === 'PATCH') {
        $auth = requireAuth();
        $category_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        try {
            $categoryModel = new Category($database);
            $categoryModel->deactivateCategory($category_id, $auth['user_id']);
            sendResponse(200, null, 'Kategori pasif yapıldı');
        } catch (Exception $e) {
            error_log("Deactivate category error: " . $e->getMessage());
            sendResponse(500, null, 'Kategori pasif yapılamadı: ' . $e->getMessage());
        }
    }
    
    // Activate category with children - PATCH /categories/{id}/activate-with-children
    if (preg_match('/^\/categories\/(\d+)\/activate-with-children$/', $uri, $matches) && $method === 'PATCH') {
        $auth = requireAuth();
        $category_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        try {
            $categoryModel = new Category($database);
            $categoryModel->activateCategoryWithChildren($category_id, $auth['user_id']);
            sendResponse(200, null, 'Kategori ve tüm alt kategoriler/ürünler aktif yapıldı');
        } catch (Exception $e) {
            error_log("Activate category with children error: " . $e->getMessage());
            sendResponse(500, null, 'Kategori aktif yapılamadı: ' . $e->getMessage());
        }
    }
    
    // Deactivate category with children - PATCH /categories/{id}/deactivate-with-children
    if (preg_match('/^\/categories\/(\d+)\/deactivate-with-children$/', $uri, $matches) && $method === 'PATCH') {
        $auth = requireAuth();
        $category_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        try {
            $categoryModel = new Category($database);
            $categoryModel->deactivateCategoryWithChildren($category_id, $auth['user_id']);
            sendResponse(200, null, 'Kategori ve tüm alt kategoriler/ürünler pasif yapıldı');
        } catch (Exception $e) {
            error_log("Deactivate category with children error: " . $e->getMessage());
            sendResponse(500, null, 'Kategori pasif yapılamadı: ' . $e->getMessage());
        }
    }
    
    // Delete category (Admin Only)
    if (preg_match('/^\/categories\/(\d+)$/', $uri, $matches) && $method === 'DELETE') {
        $auth = requireAuth();
        $category_id = $matches[1];
        
        // API dokümantasyonuna göre kategori silme sadece Ana Hesap yetkisi ile yapılmalı
        if ($auth['role'] !== 'ana_hesap') {
            sendResponse(403, null, 'Bu işlem için Ana Hesap yetkisi gerekli');
        }
        
        try {
            $data = getJsonInput();
            $cascade = isset($data['cascade']) && ($data['cascade'] === true || $data['cascade'] === "1" || $data['cascade'] === 1);
            
            $categoryModel = new Category($database);
            $categoryModel->deleteCategory($category_id, $auth['user_id'], $cascade);
            
            if ($cascade) {
                sendResponse(200, null, 'Kategori ve tüm alt kategoriler/ürünler pasif yapıldı (cascade soft delete)');
            } else {
                sendResponse(200, null, 'Kategori pasif yapıldı, alt kategoriler öksüz bırakıldı (soft delete)');
            }
        } catch (Exception $e) {
            error_log("Delete category error: " . $e->getMessage());
            sendResponse(400, null, $e->getMessage());
        }
    }
    
    // Permanent delete category (Admin Only)
    if (preg_match('/^\/categories\/(\d+)\/permanent$/', $uri, $matches) && $method === 'DELETE') {
        $auth = requireAuth();
        $category_id = $matches[1];
        
        // API dokümantasyonuna göre kategori silme sadece Ana Hesap yetkisi ile yapılmalı
        if ($auth['role'] !== 'ana_hesap') {
            sendResponse(403, null, 'Bu işlem için Ana Hesap yetkisi gerekli');
        }
        
        try {
            $data = getJsonInput();
            $cascade = isset($data['cascade']) && ($data['cascade'] === true || $data['cascade'] === "1" || $data['cascade'] === 1);
            
            $categoryModel = new Category($database);
            $categoryModel->permanentDeleteCategory($category_id, $auth['user_id'], $cascade);
            
            if ($cascade) {
                sendResponse(200, null, 'Kategori ve tüm alt kategoriler/ürünler tamamen silindi (cascade hard delete)');
            } else {
                sendResponse(200, null, 'Kategori tamamen silindi, alt kategoriler öksüz bırakıldı (hard delete)');
            }
        } catch (Exception $e) {
            error_log("Permanent delete category error: " . $e->getMessage());
            sendResponse(400, null, $e->getMessage());
        }
    }
    
    // Update category order - PATCH /categories/order
    if ($uri === '/categories/order' && $method === 'PATCH') {
        $auth = requireAuth();
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        try {
            $data = getJsonInput();
            
            if (!isset($data['order']) || !is_array($data['order'])) {
                sendResponse(400, null, 'Sıralama verisi gerekli');
            }
            
            $parent_id = isset($data['parent_id']) ? $data['parent_id'] : null;
            
            $categoryModel = new Category($database);
            $categoryModel->updateCategoryOrder($data['order'], $auth['user_id'], $parent_id);
            sendResponse(200, null, 'Kategori sıralaması güncellendi');
        } catch (Exception $e) {
            error_log("Update category order error: " . $e->getMessage());
            sendResponse(500, null, 'Sıralama güncellenemedi: ' . $e->getMessage());
        }
    }
    
    // PRODUCT MANAGEMENT ENDPOINTS
    // Get all products
    if ($uri === '/products' && $method === 'GET') {
        $productModel = new Product($database);
        $products = $productModel->getAllProducts();
        sendResponse(200, $products, 'Ürünler listelendi');
    }
    
    // Get products by category
    if (preg_match('/^\/categories\/(\d+)\/products$/', $uri, $matches) && $method === 'GET') {
        $category_id = $matches[1];
        
        $productModel = new Product($database);
        $products = $productModel->getProductsByCategory($category_id);
        sendResponse(200, $products, 'Kategorideki ürünler listelendi');
    }
    
    // Get product by ID
    if (preg_match('/^\/products\/(\d+)$/', $uri, $matches) && $method === 'GET') {
        $product_id = $matches[1];
        
        $productModel = new Product($database);
        $product = $productModel->getProductById($product_id);
        
        if ($product) {
            sendResponse(200, $product, 'Ürün bulundu');
        } else {
            sendResponse(404, null, 'Ürün bulunamadı');
        }
    }
    
    // Create product
    if ($uri === '/products' && $method === 'POST') {
        $auth = requireAuth();
        
        $data = getJsonInput();
        
        $required_fields = ['category_id', 'name', 'current_price'];
        foreach ($required_fields as $field) {
            if (!isset($data[$field]) || $data[$field] === '') {
                sendResponse(400, null, "Gerekli alan eksik: $field");
            }
        }
        
        $productModel = new Product($database);
        $product_id = $productModel->createProduct($data, $auth['user_id']);
        sendResponse(201, ['id' => $product_id], 'Ürün oluşturuldu');
    }
    
    // Update product
    if (preg_match('/^\/products\/(\d+)$/', $uri, $matches) && $method === 'PUT') {
        $auth = requireAuth();
        $product_id = $matches[1];
        
        $data = getJsonInput();
        
        $productModel = new Product($database);
        $productModel->updateProduct($product_id, $data, $auth['user_id']);
        sendResponse(200, null, 'Ürün güncellendi');
    }
    
    // Delete product
    if (preg_match('/^\/products\/(\d+)$/', $uri, $matches) && $method === 'DELETE') {
        $auth = requireAuth();
        $product_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        $productModel = new Product($database);
        $productModel->deleteProduct($product_id, $auth['user_id']);
        sendResponse(200, null, 'Ürün silindi');
    }
    
    // Permanent delete product (Admin Only)
    if (preg_match('/^\/products\/(\d+)\/permanent$/', $uri, $matches) && $method === 'DELETE') {
        $auth = requireAuth();
        $product_id = $matches[1];
        
        if ($auth['role'] !== 'ana_hesap') {
            sendResponse(403, null, 'Bu işlem için Ana Hesap yetkisi gerekli');
        }
        
        try {
            $productModel = new Product($database);
            $productModel->permanentDeleteProduct($product_id, $auth['user_id']);
            sendResponse(200, null, 'Ürün tamamen silindi (hard delete)');
        } catch (Exception $e) {
            error_log("Permanent delete product error: " . $e->getMessage());
            sendResponse(400, null, $e->getMessage());
        }
    }
    
    // Get product price history
    if (preg_match('/^\/products\/(\d+)\/price-history$/', $uri, $matches) && $method === 'GET') {
        $auth = requireAuth();
        $product_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        $productModel = new Product($database);
        $history = $productModel->getProductPriceHistory($product_id);
        sendResponse(200, $history, 'Fiyat geçmişi listelendi');
    }
    
    // PRODUCT VARIATION MANAGEMENT ENDPOINTS
    // Get all products with variations
    if ($uri === '/products-with-variations' && $method === 'GET') {
        $variationModel = new ProductVariation($database);
        $products = $variationModel->getAllProductsWithVariations();
        sendResponse(200, $products, 'Ürünler varyasyonlarıyla birlikte listelendi');
    }
    
    // Get products with variations by category
    if (preg_match('/^\/categories\/(\d+)\/products-with-variations$/', $uri, $matches) && $method === 'GET') {
        $category_id = $matches[1];
        
        $variationModel = new ProductVariation($database);
        $products = $variationModel->getProductsWithVariationsByCategory($category_id);
        sendResponse(200, $products, 'Kategorideki ürünler varyasyonlarıyla birlikte listelendi');
    }
    
    // Get variations by product ID
    if (preg_match('/^\/products\/(\d+)\/variations$/', $uri, $matches) && $method === 'GET') {
        $product_id = $matches[1];
        
        $variationModel = new ProductVariation($database);
        $variations = $variationModel->getVariationsByProductId($product_id);
        sendResponse(200, $variations, 'Ürün varyasyonları listelendi');
    }
    
    // Get variation by ID
    if (preg_match('/^\/variations\/(\d+)$/', $uri, $matches) && $method === 'GET') {
        $variation_id = $matches[1];
        
        $variationModel = new ProductVariation($database);
        $variation = $variationModel->getVariationById($variation_id);
        
        if ($variation) {
            sendResponse(200, $variation, 'Varyasyon bulundu');
        } else {
            sendResponse(404, null, 'Varyasyon bulunamadı');
        }
    }
    
    // Create variation
    if (preg_match('/^\/products\/(\d+)\/variations$/', $uri, $matches) && $method === 'POST') {
        $auth = requireAuth();
        $product_id = $matches[1];
        
        $data = getJsonInput();
        $data['product_id'] = $product_id;
        
        $required_fields = ['name', 'current_price'];
        foreach ($required_fields as $field) {
            if (!isset($data[$field]) || $data[$field] === '') {
                sendResponse(400, null, "Gerekli alan eksik: $field");
            }
        }
        
        $variationModel = new ProductVariation($database);
        $variation_id = $variationModel->createVariation($data, $auth['user_id']);
        sendResponse(201, ['id' => $variation_id], 'Varyasyon oluşturuldu');
    }
    
    // Update variation
    if (preg_match('/^\/variations\/(\d+)$/', $uri, $matches) && $method === 'PUT') {
        $auth = requireAuth();
        $variation_id = $matches[1];
        
        $data = getJsonInput();
        
        $variationModel = new ProductVariation($database);
        $variationModel->updateVariation($variation_id, $data, $auth['user_id']);
        sendResponse(200, null, 'Varyasyon güncellendi');
    }
    
    // Delete variation
    if (preg_match('/^\/variations\/(\d+)$/', $uri, $matches) && $method === 'DELETE') {
        $auth = requireAuth();
        $variation_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        $variationModel = new ProductVariation($database);
        $variationModel->deleteVariation($variation_id, $auth['user_id']);
        sendResponse(200, null, 'Varyasyon silindi');
    }
    
    // Permanent delete variation (Admin Only)
    if (preg_match('/^\/variations\/(\d+)\/permanent$/', $uri, $matches) && $method === 'DELETE') {
        $auth = requireAuth();
        $variation_id = $matches[1];
        
        if ($auth['role'] !== 'ana_hesap') {
            sendResponse(403, null, 'Bu işlem için Ana Hesap yetkisi gerekli');
        }
        
        try {
            $variationModel = new ProductVariation($database);
            $variationModel->permanentDeleteVariation($variation_id, $auth['user_id']);
            sendResponse(200, null, 'Varyasyon tamamen silindi (hard delete)');
        } catch (Exception $e) {
            error_log("Permanent delete variation error: " . $e->getMessage());
            sendResponse(400, null, $e->getMessage());
        }
    }
    
    // Get variation price history
    if (preg_match('/^\/variations\/(\d+)\/price-history$/', $uri, $matches) && $method === 'GET') {
        $auth = requireAuth();
        $variation_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        $variationModel = new ProductVariation($database);
        $history = $variationModel->getVariationPriceHistory($variation_id);
        sendResponse(200, $history, 'Varyasyon fiyat geçmişi listelendi');
    }
    
    // Get recent variation updates
    if ($uri === '/audit/variations/recent' && $method === 'GET') {
        $auth = requireAuth();
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        $variationModel = new ProductVariation($database);
        $updates = $variationModel->getRecentVariationUpdates();
        sendResponse(200, $updates, 'Son varyasyon güncellemeleri listelendi');
    }
    
    // UPLOAD ENDPOINTS
    // Upload category image
    if (preg_match('/^\/categories\/(\d+)\/upload-image$/', $uri, $matches) && $method === 'POST') {
        $auth = requireAuth();
        $category_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        if (!isset($_FILES['image'])) {
            sendResponse(400, null, 'Resim dosyası gerekli');
        }
        
        $result = ImageHelper::uploadImage($_FILES['image'], 'categories', $category_id);
        
        if ($result['success']) {
            // Kategori tablosunu güncelle
            $categoryModel = new Category($database);
            $categoryModel->updateCategoryImage($category_id, $result['file_path'], $auth['user_id']);
            
            sendResponse(200, [
                'file_path' => $result['file_path'],
                'file_url' => ImageHelper::getImageUrl($result['file_path'])
            ], 'Kategori resmi yüklendi');
        } else {
            sendResponse(400, null, $result['error']);
        }
    }
    
    // Upload product image
    if (preg_match('/^\/products\/(\d+)\/upload-image$/', $uri, $matches) && $method === 'POST') {
        $auth = requireAuth();
        $product_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        if (!isset($_FILES['image'])) {
            sendResponse(400, null, 'Resim dosyası gerekli');
        }
        
        $result = ImageHelper::uploadImage($_FILES['image'], 'products', $product_id);
        
        if ($result['success']) {
            // Ürün tablosunu güncelle
            $productModel = new Product($database);
            $productModel->updateProductImage($product_id, $result['file_path'], $auth['user_id']);
            
            sendResponse(200, [
                'file_path' => $result['file_path'],
                'file_url' => ImageHelper::getImageUrl($result['file_path'])
            ], 'Ürün resmi yüklendi');
        } else {
            sendResponse(400, null, $result['error']);
        }
    }
    
    // Upload variation image
    if (preg_match('/^\/variations\/(\d+)\/upload-image$/', $uri, $matches) && $method === 'POST') {
        $auth = requireAuth();
        $variation_id = $matches[1];
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        if (!isset($_FILES['image'])) {
            sendResponse(400, null, 'Resim dosyası gerekli');
        }
        
        $result = ImageHelper::uploadImage($_FILES['image'], 'variations', $variation_id);
        
        if ($result['success']) {
            // Varyasyon tablosunu güncelle
            $variationModel = new ProductVariation($database);
            $variationModel->updateVariationImage($variation_id, $result['file_path'], $auth['user_id']);
            
            sendResponse(200, [
                'file_path' => $result['file_path'],
                'file_url' => ImageHelper::getImageUrl($result['file_path'])
            ], 'Varyasyon resmi yüklendi');
        } else {
            sendResponse(400, null, $result['error']);
        }
    }
    
    // Get upload info
    if ($uri === '/upload/info' && $method === 'GET') {
        $info = ImageHelper::getAllowedTypes();
        sendResponse(200, $info, 'Upload bilgileri');
    }
    
    // Get recent updates
    if ($uri === '/audit/recent' && $method === 'GET') {
        $auth = requireAuth();
        
        if (!in_array($auth['role'], ['ana_hesap', 'yonetici_hesap'])) {
            sendResponse(403, null, 'Bu işlem için yetki gerekli');
        }
        
        $productModel = new Product($database);
        $updates = $productModel->getRecentUpdates();
        sendResponse(200, $updates, 'Son güncellemeler listelendi');
    }
    
    // Route bulunamadı
    sendResponse(404, null, 'API endpoint bulunamadı');
    
} catch (Exception $e) {
    error_log("API Hatası: " . $e->getMessage());
    sendResponse(500, null, 'Sunucu hatası');
}
?>
