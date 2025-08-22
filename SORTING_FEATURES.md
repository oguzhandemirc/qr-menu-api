# Kategori Sıralama Özellikleri

Bu dokümantasyon, kategori yönetim sistemindeki sıralama özelliklerini açıklar.

## Özellikler

### 1. Otomatik Sıralama
- Yeni kategori eklendiğinde otomatik olarak en son sıraya eklenir
- Kategori silindiğinde kalan kategorilerin sıralaması otomatik olarak yeniden düzenlenir
- Her kategori için benzersiz bir `sort_order` değeri atanır

### 2. Drag & Drop Sıralama
- Frontend'de kategoriler sürüklenip bırakılarak yeniden sıralanabilir
- Sıralama değişikliği anında backend'e kaydedilir
- Kullanıcı dostu arayüz ile kolay sıralama

### 3. Hiyerarşik Sıralama
- Ana kategoriler (parent_id = NULL) kendi aralarında sıralanır
- Alt kategoriler (parent_id != NULL) kendi parent'ları altında sıralanır
- Her seviye için ayrı sıralama sistemi
- Alt kategorilerin sıralaması parent_id parametresi ile backend'e gönderilir
- Backend'de parent_id kontrolü kaldırıldı, sadece ID bazlı güncelleme yapılır

## Backend API Endpoint'leri

### Sıralama Güncelleme
```
PATCH /categories/order
Authorization: Bearer <token>
Content-Type: application/json

# Ana kategoriler için
{
  "order": [
    {"id": 1, "sort_order": 1},
    {"id": 2, "sort_order": 2},
    {"id": 3, "sort_order": 3}
  ]
}

# Alt kategoriler için
{
  "order": [
    {"id": 4, "sort_order": 1},
    {"id": 5, "sort_order": 2}
  ],
  "parent_id": 1
}
```

### Kategori Listeleme (Sıralı)
```
GET /categories
```
Kategoriler `sort_order` alanına göre sıralı olarak döner.

## Frontend Özellikleri

### Drag & Drop Arayüzü
- `@dnd-kit/core` ve `@dnd-kit/sortable` kütüphaneleri kullanılır
- Sürüklenebilir kategori kartları
- Gerçek zamanlı sıralama güncellemesi
- Toast bildirimleri ile kullanıcı geri bildirimi

### Sıralama İşlevselliği
- Kategoriler sürüklenip bırakılarak yeniden sıralanabilir
- Sıralama değişikliği anında backend'e gönderilir
- Başarılı/başarısız işlemler için bildirimler

## Veritabanı Yapısı

### categories Tablosu
```sql
CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    image_url VARCHAR(255),
    show_image BOOLEAN DEFAULT TRUE,
    parent_id INT NULL,
    sort_order INT DEFAULT 0,  -- Sıralama alanı
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by INT NOT NULL,
    updated_by INT NOT NULL,
    FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX idx_parent_id (parent_id),
    INDEX idx_sort_order (sort_order)  -- Sıralama için index
);
```

## Kullanım Senaryoları

### 1. Yeni Kategori Ekleme
- Kategori eklendiğinde otomatik olarak en son sıraya eklenir
- `getNextSortOrder()` metodu ile bir sonraki sıra numarası hesaplanır

### 2. Kategori Silme
- Kategori silindiğinde `reorderAfterDelete()` metodu çağrılır
- Kalan kategorilerin sıralaması otomatik olarak yeniden düzenlenir

### 3. Manuel Sıralama
- Frontend'de drag & drop ile kategoriler yeniden sıralanabilir
- `updateCategoryOrder()` metodu ile backend'e kaydedilir

### 4. Hiyerarşik Sıralama
- Ana kategoriler ve alt kategoriler ayrı ayrı sıralanır
- Her seviye için ayrı `sort_order` değerleri
- Alt kategorilerin sıralaması parent_id parametresi ile backend'e gönderilir
- Frontend'de her alt kategori listesi kendi parent_id'si ile sıralama güncellemesi yapar
- Backend'de parent_id kontrolü kaldırıldı, sadece belirtilen ID'ler güncellenir

## Güvenlik

- Sıralama güncelleme işlemi için yetki kontrolü yapılır
- Sadece `ana_hesap` ve `yonetici_hesap` rolleri sıralama değiştirebilir
- Tüm değişiklikler audit log'da kaydedilir

## Hata Yönetimi

- Sıralama güncelleme başarısız olursa kullanıcıya hata mesajı gösterilir
- Database transaction'ları ile veri tutarlılığı sağlanır
- Rollback mekanizması ile hata durumunda veri kaybı önlenir

## Test Senaryoları

### Backend Testleri
1. Yeni kategori ekleme ve otomatik sıralama
2. Kategori silme ve sıralama yeniden düzenleme
3. Manuel sıralama güncelleme (ana kategoriler)
4. Manuel sıralama güncelleme (alt kategoriler)
5. Hiyerarşik sıralama kontrolü
6. Parent_id parametresi ile sıralama kontrolü

### Frontend Testleri
1. Drag & drop işlevselliği
2. Sıralama değişikliği sonrası liste yenileme
3. Hata durumunda kullanıcı bildirimi
4. Responsive tasarım kontrolü

## Gelecek Geliştirmeler

- Toplu sıralama güncelleme
- Sıralama geçmişi
- Sıralama şablonları
- Gelişmiş drag & drop animasyonları
