# QR Menu API Endpoints

## Base URL
```
http://localhost:8080
```

## Authentication
Tüm korumalı endpoint'ler için Header'da JWT token gereklidir:
```
Authorization: Bearer YOUR_JWT_TOKEN
```

## Admin Bilgileri
- **Username:** admin
- **Password:** admin

---

## 🔐 Authentication Endpoints

### Login
```
POST /auth/login
Content-Type: application/json

{
  "username": "admin",
  "password": "admin"
}
```

**Başarılı Response (200):**
```json
{
  "message": "Giriş başarılı",
  "data": {
    "user": {...},
    "token": "jwt_token_here"
  }
}
```

**Hata Response'ları:**
- **404** - Kullanıcı bulunamadı: 
  ```json
  {"message": "Kullanıcı bulunamadı", "data": {"error_code": "user_not_found"}}
  ```
- **401** - Yanlış şifre: 
  ```json
  {"message": "Geçersiz şifre", "data": {"error_code": "invalid_password"}}
  ```
- **403** - Pasif hesap: 
  ```json
  {"message": "Hesabınız pasif durumda. Lütfen yönetici ile iletişime geçin", "data": {"error_code": "account_inactive"}}
  ```

---

## 📷 Image Upload Endpoints

### Upload Category Image
```
POST /categories/{id}/upload-image
Authorization: Bearer TOKEN
Content-Type: multipart/form-data

Form Data:
- image: Image file (JPG, PNG, GIF, WEBP - Max 5MB)
```

**Response:**
```json
{
  "message": "Kategori resmi yüklendi",
  "data": {
    "file_path": "uploads/categories/categories_1_1755807195.jpg",
    "file_url": "http://localhost:8080/uploads/categories/categories_1_1755807195.jpg"
  }
}
```

### Upload Product Image
```
POST /products/{id}/upload-image
Authorization: Bearer TOKEN
Content-Type: multipart/form-data

Form Data:
- image: Image file (JPG, PNG, GIF, WEBP - Max 5MB)
```

### Upload Variation Image
```
POST /variations/{id}/upload-image
Authorization: Bearer TOKEN
Content-Type: multipart/form-data

Form Data:
- image: Image file (JPG, PNG, GIF, WEBP - Max 5MB)
```

### Get Upload Information
```
GET /upload/info
```

**Response:**
```json
{
  "message": "Upload bilgileri",
  "data": {
    "types": ["image/jpeg", "image/png", "image/gif", "image/webp"],
    "extensions": ["jpg", "jpeg", "png", "gif", "webp"],
    "max_size": 5242880,
    "max_size_mb": 5
  }
}
```

**Image Upload Features:**
- 📁 **Organized Storage**: `uploads/categories/`, `uploads/products/`, `uploads/variations/`
- 🔄 **Auto Replacement**: Old images are automatically deleted when new ones are uploaded
- 📐 **Auto Resize**: Images larger than 1200x1200 are automatically resized
- 🗂️ **File Naming**: `{type}_{record_id}_{timestamp}.{extension}`
- 🔒 **Security**: Only image files allowed, PHP execution blocked
- 📊 **Audit Logging**: All image changes are logged

---

## 👥 User Management Endpoints

### Get All Users (Admin Only)
```
GET /users
Authorization: Bearer TOKEN
```

### Get User by ID
```
GET /users/{id}
Authorization: Bearer TOKEN
```

### Create User (Admin Only)
```
POST /users
Authorization: Bearer TOKEN
Content-Type: application/json

{
  "username": "newuser",
  "email": "user@example.com",
  "password": "password123",
  "full_name": "User Full Name",
  "role": "ana_hesap|yonetici_hesap"
}
```

### Update User
```
PUT /users/{id}
Authorization: Bearer TOKEN
Content-Type: application/json

{
  "full_name": "Updated Name",
  "role": "yonetici_hesap"
}
```

### Deactivate User (Soft Delete) - Ana Hesap Only
```
PATCH /users/{id}/deactivate
Authorization: Bearer TOKEN
```

**Açıklama:** Kullanıcıyı pasif yapar (is_active = 0). Kullanıcı veritabanında kalır ama giriş yapamaz.

### Activate User - Ana Hesap Only
```
PATCH /users/{id}/activate
Authorization: Bearer TOKEN
```

**Açıklama:** Pasif kullanıcıyı tekrar aktif yapar (is_active = 1). Kullanıcı tekrar giriş yapabilir.

### Delete User Permanently (Hard Delete) - Ana Hesap Only
```
DELETE /users/{id}/permanent
Authorization: Bearer TOKEN
```

**Açıklama:** Kullanıcıyı tamamen siler. Bu işlem geri alınamaz! Audit log'da kayıt tutulur.

---

## 📂 Category Management Endpoints

### Get All Categories (Tree Structure)
```
GET /categories
Authorization: Bearer TOKEN (optional)
```

**Behavior:**
- **Without token (Public)**: Only active categories
- **With Admin token**: All categories (active + inactive)
- **With Regular token**: Only active categories

**Admin Response Example:**
```json
{
  "message": "Tüm kategoriler listelendi (admin)",
  "data": [
    {
      "id": 1,
      "name": "İçecekler",
      "is_active": 1,
      // ... other fields
    },
    {
      "id": 2,
      "name": "Pasif Kategori",
      "is_active": 0,
      // ... other fields
    }
  ]
}
```

### Get Main Categories Only
```
GET /categories/main
```

### Get Subcategories
```
GET /categories/{parent_id}/subcategories
```

### Get Category by ID
```
GET /categories/{id}
```

### Create Category (Admin/Manager)
```
POST /categories
Authorization: Bearer TOKEN
Content-Type: application/json

{
  "name": "Kategori Adı",
  "description": "Kategori açıklaması",
  "image_url": "http://example.com/image.jpg",
  "show_image": true,
  "parent_id": null
}
```

**Not:** `sort_order` alanı otomatik olarak atanır ve frontend'den gönderilmesi gerekmez.

### Update Category (Admin/Manager)
```
PUT /categories/{id}
Authorization: Bearer TOKEN
Content-Type: application/json

{
  "name": "Güncellenmiş Ad",
  "description": "Güncellenmiş açıklama",
  "is_active": 1
}
```

**Özel Davranışlar:**
- **is_active = 1**: Parent kontrolü yapar (parent pasif ise hata döndürür)
- **is_active = 0**: Alt kategorileri ve ürünleri otomatik pasif yapar (cascade)
- **description**: Boş string (`""`) gönderilebilir

### Activate Category
```
PATCH /categories/{id}/activate
Authorization: Bearer TOKEN
```

**Açıklama:** Pasif kategoriyi aktif yapar (is_active = 1). Parent kontrolü yapar (parent pasif ise hata döndürür).

**Hata Response (Parent Pasif):**
```json
{
  "message": "Kategori aktif yapılamadı: Üst kategori aktif olmadan bu kategoriyi aktif edemezsiniz. Önce üst kategoriyi aktif yapın."
}
```

### Deactivate Category  
```
PATCH /categories/{id}/deactivate
Authorization: Bearer TOKEN
```

**Açıklama:** Kategoriyi pasif yapar (is_active = 0). Alt kategorileri ve ürünleri de otomatik olarak pasif yapar (cascade).

### Activate Category with Children (Toptan Aktif Yapma)
```
PATCH /categories/{id}/activate-with-children
Authorization: Bearer TOKEN
```

**Açıklama:** Kategoriyi ve tüm alt kategorilerini/ürünlerini toptan aktif yapar.

**Davranış:**
- Ana kategoriyi aktif yapar (is_active = 1)
- Tüm alt kategorileri recursive olarak aktif yapar
- Tüm ürünleri aktif yapar (is_available = 1)
- Parent kontrolü yapar (parent pasif ise hata döndürür)

**Başarılı Response:**
```json
{
  "message": "Kategori ve tüm alt kategoriler/ürünler aktif yapıldı"
}
```

**Hata Response (Parent Pasif):**
```json
{
  "message": "Kategori aktif yapılamadı: Üst kategori aktif olmadan bu kategoriyi aktif edemezsiniz. Önce üst kategoriyi aktif yapın."
}
```

### Deactivate Category with Children (Toptan Pasif Yapma)
```
PATCH /categories/{id}/deactivate-with-children
Authorization: Bearer TOKEN
```

**Açıklama:** Kategoriyi ve tüm alt kategorilerini/ürünlerini toptan pasif yapar.

**Davranış:**
- Ana kategoriyi pasif yapar (is_active = 0)
- Tüm alt kategorileri recursive olarak pasif yapar
- Tüm ürünleri pasif yapar (is_available = 0)

**Başarılı Response:**
```json
{
  "message": "Kategori ve tüm alt kategoriler/ürünler pasif yapıldı"
}
```

### Delete Category - Soft Delete (Admin Only)
```
DELETE /categories/{id}
Authorization: Bearer TOKEN
Content-Type: application/json

{
  "cascade": false  // optional, default: false
}
```

**Davranış:**
- **cascade = false (default)**: Alt kategorileri öksüz bırakır (parent_id = NULL), ürünleri de öksüz bırakır (category_id = NULL)
- **cascade = true**: Alt kategoriler ve ürünleri de pasif yapar (recursive)
- **Resim Silme**: Kategori resmi otomatik olarak silinir

**Response:**
```json
{
  "message": "Kategori pasif yapıldı, alt kategoriler öksüz bırakıldı (soft delete)"
}
```

**Cascade Response:**
```json
{
  "message": "Kategori ve tüm alt kategoriler/ürünler pasif yapıldı (cascade soft delete)"
}
```

### Permanent Delete Category - Hard Delete (Admin Only)  
```
DELETE /categories/{id}/permanent
Authorization: Bearer TOKEN
Content-Type: application/json

{
  "cascade": false  // optional, default: false
}
```

**Davranış:**
- **cascade = false (default)**: Alt kategorileri öksüz bırakır (parent_id = NULL), ürünleri de öksüz bırakır (category_id = NULL)
- **cascade = true**: Alt kategoriler ve ürünleri de tamamen siler (recursive)
- **Resim Silme**: Kategori resmi otomatik olarak silinir

**Response:**
```json
{
  "message": "Kategori tamamen silindi, alt kategoriler öksüz bırakıldı (hard delete)"
}
```

**Cascade Response:**
```json
{
  "message": "Kategori ve tüm alt kategoriler/ürünler tamamen silindi (cascade hard delete)"
}
```

---

## 🍽️ Product Management Endpoints

### Get All Products
```
GET /products
```

### Get Products by Category
```
GET /categories/{category_id}/products
```

### Get Product by ID
```
GET /products/{id}
```

### Create Product
```
POST /products
Authorization: Bearer TOKEN
Content-Type: application/json

{
  "category_id": 1,
  "name": "Ürün Adı",
  "description": "Ürün açıklaması",
  "current_price": 45.50,
  "previous_price": 40.00,
  "image_url": "http://example.com/product.jpg",
  "sort_order": 0
}
```

### Update Product
```
PUT /products/{id}
Authorization: Bearer TOKEN
Content-Type: application/json

{
  "current_price": 50.00,
  "description": "Güncellenmiş açıklama"
}
```

### Delete Product (Admin/Manager)
```
DELETE /products/{id}
Authorization: Bearer TOKEN
```

### Permanent Delete Product - Hard Delete (Admin Only)
```
DELETE /products/{id}/permanent
Authorization: Bearer TOKEN
```

**Açıklama:** Ürünü tamamen siler (hard delete). Ürün resmi de otomatik olarak silinir.

**Response:**
```json
{
  "message": "Ürün tamamen silindi"
}
```

### Get Product Price History (Admin/Manager)
```
GET /products/{id}/price-history
Authorization: Bearer TOKEN
```

---

## 🔄 Product Variation Management Endpoints

### Get All Products with Variations
```
GET /products-with-variations
```

### Get Products with Variations by Category
```
GET /categories/{category_id}/products-with-variations
```

### Get Variations by Product ID
```
GET /products/{product_id}/variations
```

### Get Variation by ID
```
GET /variations/{id}
```

### Create Product Variation
```
POST /products/{product_id}/variations
Authorization: Bearer TOKEN
Content-Type: application/json

{
  "name": "500ml",
  "description": "Orta boy",
  "current_price": 300.00,
  "previous_price": 250.00,
  "size_info": "500ml",
  "weight_info": "500g",
  "portion_info": "1 kişilik",
  "is_default": false,
  "sort_order": 1,
  "image_url": "http://example.com/variation.jpg"
}
```

**Gerekli Alanlar:** `name`, `current_price`

### Update Product Variation
```
PUT /variations/{id}
Authorization: Bearer TOKEN
Content-Type: application/json

{
  "current_price": 350.00,
  "previous_price": 300.00,
  "description": "Güncellenmiş açıklama"
}
```

### Delete Product Variation (Admin/Manager)
```
DELETE /variations/{id}
Authorization: Bearer TOKEN
```

**Not:** Varsayılan varyasyon (is_default=true) silinemez.

### Permanent Delete Product Variation - Hard Delete (Admin Only)
```
DELETE /variations/{id}/permanent
Authorization: Bearer TOKEN
```

**Açıklama:** Ürün varyasyonunu tamamen siler (hard delete). Varyasyon resmi de otomatik olarak silinir.

**Not:** Varsayılan varyasyon (is_default=true) silinemez.

**Response:**
```json
{
  "message": "Ürün varyasyonu tamamen silindi"
}
```

**Hata Response (Default Variation):**
```json
{
  "message": "Varsayılan varyasyon silinemez"
}
```

### Get Variation Price History (Admin/Manager)
```
GET /variations/{id}/price-history
Authorization: Bearer TOKEN
```

### Get Recent Variation Updates (Admin/Manager)
```
GET /audit/variations/recent
Authorization: Bearer TOKEN
```

---

## 📊 Audit & Monitoring Endpoints

### Get Recent Updates (Admin/Manager)
```
GET /audit/recent
Authorization: Bearer TOKEN
```

### Health Check
```
GET /health
```

### Database Test
```
GET /test-db
```

---

## 🔧 System Endpoints

### API Info
```
GET /
```

### Test Endpoint
```
GET /test
```

---

## 🎯 Kullanım Örnekleri

### 1. Admin Girişi ve Token Alma
```bash
curl -X POST "http://localhost:8080/auth/login" \
  -H "Content-Type: application/json" \
  -d '{"username":"admin","password":"admin"}'
```

### 2. Kategori Oluşturma
```bash
curl -X POST "http://localhost:8080/categories" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name":"Ana Yemekler","description":"Ana yemek kategorisi"}'
```

### 3. Ürün Ekleme
```bash
curl -X POST "http://localhost:8080/products" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"category_id":1,"name":"Köfte","current_price":45.50}'
```

### 4. Fiyat Güncelleme (Audit Log İçin)
```bash
curl -X PUT "http://localhost:8080/products/1" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"current_price":50.00}'
```

### 5. Ürün Varyasyonu Ekleme
```bash
curl -X POST "http://localhost:8080/products/2/variations" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name":"500ml","current_price":300.00,"size_info":"500ml"}'
```

### 6. Varyasyon Fiyat Güncelleme
```bash
curl -X PUT "http://localhost:8080/variations/8" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"current_price":350.00,"previous_price":300.00}'
```

### 7. Ürünleri Varyasyonlarıyla Getirme
```bash
curl "http://localhost:8080/products-with-variations"
```

---

## 🛡️ Güvenlik Özellikleri

- **JWT Authentication** - Token bazlı kimlik doğrulama
- **Role-based Access Control** - Rol bazlı yetkilendirme (admin, manager, editor)
- **Rate Limiting** - İstek sınırlaması (100/saat)
- **Input Sanitization** - Giriş verisi temizleme
- **Audit Logging** - Tüm değişikliklerin kaydı
- **CORS Support** - React frontend desteği
- **Security Headers** - XSS, Content-Type koruması

---

## 🎭 Roller ve Yetkiler

### Ana Hesap
- **Kullanıcı Yönetimi** (tam CRUD yetkisi)
- Kategori/ürün/varyasyon yönetimi (tam yetki)
- Audit log görüntüleme
- Sistem yönetimi

### Yönetici Hesap
- **Sadece** Kategori/ürün/varyasyon CRUD işlemleri
- Audit log görüntüleme
- Kendi profil düzenleme
- **KULLANICI YÖNETİMİ YOK**

### 🗑️ Kullanıcı Silme İşlemleri

**Soft Delete (Pasif Yapma)**
- `PATCH /users/{id}/deactivate`
- Kullanıcı veritabanında kalır (is_active = 0)
- Giriş yapamaz ama veriler korunur
- Geri getirilebilir

**Activate (Aktif Yapma)**
- `PATCH /users/{id}/activate`
- Pasif kullanıcıyı tekrar aktif yapar (is_active = 1)
- Kullanıcı tekrar giriş yapabilir
- **Soft delete'in tersi**

**Hard Delete (Tamamen Silme)**
- `DELETE /users/{id}/permanent`
- Kullanıcı tamamen silinir
- **GERİ ALINAMAZ!**
- Audit log'da tam kayıt tutulur
- Audit log foreign key constraint artık SET NULL

---

## 📈 Audit Log Sistemi

Tüm CRUD işlemleri otomatik olarak kaydedilir:
- **CREATE** - Yeni kayıt oluşturma
- **UPDATE** - Alan bazında değişiklik takibi
- **DELETE** - Soft delete işlemleri

Özellikle fiyat değişiklikleri detaylı şekilde loglanır.

---

## 🔄 Ürün Varyasyonları Sistemi

### Özellikler
- **Hiyerarşik Yapı** - Her ürün birden fazla varyasyona sahip olabilir
- **Boyut/Porsiyon Bilgileri** - size_info, weight_info, portion_info alanları
- **Fiyat Takibi** - Her varyasyon için ayrı şimdiki/önceki fiyat
- **Varsayılan Varyasyon** - is_default ile ana varyasyon belirleme
- **Sıralama** - sort_order ile özel sıralama
- **Audit Logging** - Tüm varyasyon değişiklikleri takip ediliyor

### Kullanım Senaryosu
```
Limonata (Ana Ürün - 200 TL)
├── 1 Porsiyon (250ml) - 200 TL [Varsayılan]
├── 500ml - 300 TL  
├── 1 Litre - 500 TL
└── 2 Litre - 750 TL
```

### Frontend Entegrasyonu
1. Ana ürün listesinde varsayılan varyasyon gösterilir
2. Ürüne tıklandığında tüm varyasyonlar açılır
3. Her varyasyon için ayrı fiyat ve açıklama
4. Boyut/porsiyon bilgileri görsel olarak sunulabilir

---

## 🆕 Yeni Özellikler (Güncelleme: 22.08.2025)

### 🔄 Cascade İşlemleri

#### **Parent Kategori Kontrolü**
- Child kategoriler, parent kategorileri aktif olmadan aktif yapılamaz
- `PATCH /categories/{id}/activate` ve `PUT /categories/{id}` endpoint'lerinde parent kontrolü
- Hata mesajı: "Üst kategori aktif olmadan bu kategoriyi aktif edemezsiniz. Önce üst kategoriyi aktif yapın."

#### **Toptan Aktif/Pasif Yapma**
- **`PATCH /categories/{id}/activate-with-children`**: Kategoriyi ve tüm alt kategorilerini/ürünlerini toptan aktif yapar
- **`PATCH /categories/{id}/deactivate-with-children`**: Kategoriyi ve tüm alt kategorilerini/ürünlerini toptan pasif yapar
- Recursive işlem: Tüm alt kategoriler ve ürünler otomatik olarak işlenir

#### **Cascade Pasif Yapma (Mevcut)**
- `PATCH /categories/{id}/deactivate` ve `PUT /categories/{id}` ile `is_active: 0` gönderildiğinde
- Alt kategoriler ve ürünler otomatik olarak pasif yapılır

### 🗑️ Hard Delete İyileştirmeleri

#### **Otomatik Resim Silme**
- **Kategoriler**: 
  - `DELETE /categories/{id}` (soft delete) - Kategori resmi otomatik silinir
  - `DELETE /categories/{id}/permanent` (hard delete) - Kategori resmi otomatik silinir
- **Ürünler**: `DELETE /products/{id}/permanent` - Ürün resmi otomatik silinir  
- **Varyasyonlar**: `DELETE /variations/{id}/permanent` - Varyasyon resmi otomatik silinir
- Cascade işlemlerinde tüm alt kategorilerin ve ürünlerin resimleri de silinir

#### **Yeni Hard Delete Endpoint'leri**
- `DELETE /products/{id}/permanent` - Ürün tamamen silme
- `DELETE /variations/{id}/permanent` - Varyasyon tamamen silme (varsayılan varyasyon korunur)

### 📝 Form İyileştirmeleri

#### **Boş Açıklama Desteği**
- Kategori açıklaması artık boş string (`""`) olarak gönderilebilir
- Frontend'te `undefined` yerine boş string gönderilmesi gerekli
- Backend'te `null` ve `'undefined'` değerleri otomatik olarak boş string'e çevrilir

### 🔧 Teknik İyileştirmeler

#### **Category Tree Yapısı**
- `buildCategoryTree()` fonksiyonu düzeltildi
- Child kategoriler artık doğru şekilde görüntülenir
- PHP referans (`&`) kullanımı ile tree yapısı korunur

#### **Audit Log Optimizasyonu**
- Yeni action türleri eklendi: `ACT_W_CHILD`, `DEACT_W_CHILD`, `CASCADE_ACT`
- Audit log action alanı uzunluğu sınırı nedeniyle kısaltıldı

#### **Otomatik Sıra Numarası Sistemi**
- Kategori oluşturulurken `sort_order` otomatik olarak atanır
- Frontend'den `sort_order` gönderilmesi gerekmez (yoksayılır)
- Her parent kategori için ayrı sıra numarası hesaplanır
- Sıralama: `ORDER BY parent_id ASC, sort_order ASC, name ASC`

### 📊 Test Senaryoları

#### **Parent Kontrol Testi**
```bash
# 1. Ana kategori oluştur
curl -X POST "http://localhost:8080/categories" \
  -H "Authorization: Bearer TOKEN" \
  -d '{"name":"Parent","description":"Ana kategori"}'

# 2. Child kategori oluştur  
curl -X POST "http://localhost:8080/categories" \
  -H "Authorization: Bearer TOKEN" \
  -d '{"name":"Child","description":"Child kategori","parent_id":1}'

# 3. Ana kategoriyi pasif yap
curl -X PATCH "http://localhost:8080/categories/1/deactivate" \
  -H "Authorization: Bearer TOKEN"

# 4. Child kategoriyi aktif yapmaya çalış (HATA)
curl -X PATCH "http://localhost:8080/categories/2/activate" \
  -H "Authorization: Bearer TOKEN"
```

#### **Toptan Aktif/Pasif Testi**
```bash
# 1. Toptan aktif yapma
curl -X PATCH "http://localhost:8080/categories/1/activate-with-children" \
  -H "Authorization: Bearer TOKEN"

# 2. Toptan pasif yapma
curl -X PATCH "http://localhost:8080/categories/1/deactivate-with-children" \
  -H "Authorization: Bearer TOKEN"
```

#### **Hard Delete Testi**
```bash
# 1. Cascade hard delete
curl -X DELETE "http://localhost:8080/categories/1/permanent" \
  -H "Authorization: Bearer TOKEN" \
  -d '{"cascade":true}'

# 2. Ürün hard delete
curl -X DELETE "http://localhost:8080/products/1/permanent" \
  -H "Authorization: Bearer TOKEN"

# 3. Varyasyon hard delete
curl -X DELETE "http://localhost:8080/variations/1/permanent" \
  -H "Authorization: Bearer TOKEN"
```
