# Süper Lig Atlası

> **Taslak.** Bu README Faz 8'de tamamlanacak.

İllere ayrılmış, etkileşimli bir Türkiye haritasıyla açılan Süper Lig tanıtım sitesi.
Her stadyum gerçek koordinatında işaretli; işarete tıklayınca kulübün 5 sekmeli,
kulüp renklerine bürünen profili açılır. Puan durumu, fikstür, kadro, oyuncu
istatistikleri ve transferler sunucu tarafında senkronize edilen canlı veridir.

Ayrıntılı plan: [`docs/Super Lig Atlasi Yol Haritasi v2.pdf`](docs/Super%20Lig%20Atlasi%20Yol%20Haritasi%20v2.pdf)
Proje kuralları: [`CLAUDE.md`](CLAUDE.md)

## Depo yapısı

```
super-lig/
├── docs/                   # Yol haritası, prototipler, API örnek yanıtları
├── plugins/superlig-core/  # VERİ: CPT'ler, taksonomi, tablolar, senkronizasyon, REST
└── themes/superlig-tema/   # GÖRÜNÜM: klasik PHP tema, harita, sekmeler
```

## Gereksinimler

- PHP 8.1+ (geliştirme: 8.3)
- WordPress 6.5+ (geliştirme: 7.2)
- MySQL 8.0+ (geliştirme: 8.4)
- [LocalWP](https://localwp.com/) (yerel geliştirme için)

## Yerel kurulum (LocalWP)

1. LocalWP'de `superlig` adında bir site oluşturun (Custom: PHP 8.3, MySQL 8).
   Site yolu OneDrive **dışında** olmalı.
2. Site shell'de (siteye sağ tık → *Open site shell*):
   ```bat
   wp language core install tr_TR --activate
   wp option update timezone_string "Europe/Istanbul"
   wp rewrite structure "/%postname%/"
   ```
3. Eklenti ve temayı depodan siteye **directory junction** ile bağlayın (cmd.exe):
   ```bat
   cd /d "C:\Users\<kullanici>\Local Sites\superlig\app\public\wp-content"
   mklink /J "plugins\superlig-core" "<depo-yolu>\plugins\superlig-core"
   mklink /J "themes\superlig-tema"  "<depo-yolu>\themes\superlig-tema"
   ```
   > Junction'ı kaldırmak için yalnızca `rmdir "<bağlantı>"` kullanın.
   > `rmdir /s` bağlantının içindeki **asıl dosyaları** siler.
4. Panelden *Süper Lig Atlası – Çekirdek* eklentisini ve *Süper Lig Atlası* temasını etkinleştirin.

## API anahtarı

Anahtar **yalnızca** sitenin `wp-config.php` dosyasına yazılır, depoya asla girmez:

```php
define( 'SUPERLIG_API_KEY', '...' );
```

Geliştirmede varsayılan sağlayıcı, `docs/api-ornekleri/` klasöründeki JSON'ları okuyan
**dosya sağlayıcısıdır**; API kotası harcanmaz. *(Faz 3)*

## Senkronizasyon

*(Faz 3'te yazılacak: WP-Cron zamanlaması, "Şimdi senkronize et", istek bütçesi.)*

## Yol haritası durumu

| Faz | Konu | Durum |
|---|---|---|
| 0 | Kurulum | 🔄 Devam ediyor |
| 1 | Tasarım yönü | ⏳ |
| 2 | Veri yapısı | ⏳ |
| 3 | Senkronizasyon | ⏳ |
| 4 | REST API | ⏳ |
| 5 | Harita ana sayfası | ⏳ |
| 6 | Kulüp profili | ⏳ |
| 6.5 | Ek sayfalar ve arama | ⏳ |
| 7 | İçerik desteği | ⏳ |
| 8 | Kalite ve yayın | ⏳ |

## Veri kaynakları ve lisanslar

*(Faz 8'de tamamlanacak: API sağlayıcısı, il sınırları GeoJSON'u, Leaflet, Chart.js, fontlar.)*

## Geliştirici

Şehmus Şişman — Yazılım Mühendisliği öğrencisi
