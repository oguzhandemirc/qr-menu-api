# QR Menu API

Restaurant menülerini QR kod ile sunmak için geliştirilmiş PHP API projesi ve React admin paneli.

## Proje Yapısı

- **Backend:** PHP API (proje kök dizini)
- **Frontend:** React admin paneli (`frontend/` dizini)

## Kurulum

### Gereksinimler
- PHP 7.4+
- MySQL/MariaDB
- Node.js 16+ (frontend için)
- MAMP (local development için)
- Composer

### Backend Kurulum

1. Repository'yi klonlayın:
   ```bash
   git clone <repository-url>
   cd api-menu
   ```

2. PHP bağımlılıklarını yükleyin:
   ```bash
   composer install
   ```

3. Veritabanı yapılandırması:
   - `config/database.example.php` dosyasını `config/database.php` olarak kopyalayın
   - Veritabanı bilgilerinizi güncelleyin
   - `database.sql` dosyasını phpMyAdmin'de import edin

4. MAMP'ı başlatın ve API'yi test edin:
   - Ana endpoint: `http://localhost:8888/api-menu/`
   - DB test: `http://localhost:8888/api-menu/test-db`
   - Health check: `http://localhost:8888/api-menu/health`

### Frontend Kurulum

1. Frontend dizinine gidin:
   ```bash
   cd frontend
   ```

2. Bağımlılıkları yükleyin:
   ```bash
   npm install
   ```

3. Development server'ı başlatın:
   ```bash
   npm run dev
   ```

4. Admin paneli `http://localhost:5173` adresinde çalışacaktır

## API Endpoints

### Temel Endpoints
- `GET /` - API bilgileri
- `GET /test-db` - Veritabanı bağlantı testi
- `GET /health` - Sistem sağlık kontrolü

## Güvenlik Özellikleri

- PDO prepared statements
- Password hashing (Argon2ID)
- JWT authentication
- CSRF protection
- Rate limiting
- Input sanitization
- Security headers

## Klasör Yapısı

```
api-menu/
├── config/
│   ├── database.php         # Veritabanı bağlantısı
│   ├── database.example.php # Veritabanı config örneği
│   └── config.php           # Genel ayarlar
├── frontend/                # React admin paneli
│   ├── src/
│   ├── package.json
│   └── vite.config.js
├── models/                  # Veri modelleri
│   ├── Category.php
│   ├── Product.php
│   ├── ProductVariation.php
│   └── User.php
├── utils/                   # Yardımcı sınıflar
│   ├── SecurityHelper.php
│   └── ImageHelper.php
├── uploads/                 # Yüklenen dosyalar
│   ├── categories/
│   ├── products/
│   └── variations/
├── index.php               # Ana entry point
├── .htaccess              # Apache ayarları
├── database.sql           # Veritabanı şeması
├── composer.json          # PHP bağımlılıkları
└── .gitignore
```

## Önemli Notlar

- `config/database.php` dosyası git'e dahil edilmemiştir (güvenlik için)
- `uploads/` klasöründeki dosyalar git'e dahil edilmemiştir
- Production'da environment variables kullanın
- Frontend ve backend ayrı portlarda çalışır (CORS ayarları yapılmıştır)
