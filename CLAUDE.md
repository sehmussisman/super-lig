# CLAUDE.md — Süper Lig Atlası

Bu dosya her oturumda okunur. Buradaki kurallar proje boyunca HER görevde geçerlidir.
Ayrıntılı plan: `docs/Super Lig Atlasi Yol Haritasi v2.pdf`. Bu dosya ile PDF çelişirse **bu dosya** geçerlidir.

---

## A. Proje

- WordPress üzerinde bir Süper Lig tanıtım sitesi. Ana sayfa, illere ayrılmış etkileşimli bir Türkiye haritası.
  Her Süper Lig stadyumu gerçek koordinatında işaretli. Stadyuma tıklanınca kulübün sayfası açılır.
- Kulüp sayfasında 5 sekme: **Genel Bakış, Tarihçe & Başarılar, Kadro & İstatistik, Transferler, Fikstür & Form**.
  Sayfa kulübün renklerine bürünür.
- **Canlı veri:** puan durumu, fikstür, kadro, oyuncu istatistikleri, bu sezonun transferleri, teknik direktör (API veriyorsa).
- **Elle girilen veri:** kuruluş yılı, tarihçe, kupa sayıları, stadyum koordinatları, piyasa değerleri (kaynak ve tarihle), teknik direktör (API vermiyorsa).
- Geliştirici: Şehmus Şişman, Yazılım Mühendisliği öğrencisi. Açıklamalar **Türkçe, sade ve öğretici** olsun.
- **Plana aykırı bir şey yapmadan önce sor.**
- Ayrı bir oyuncu sayfası YOK. Oyuncu istatistiği kadro sekmesinde (kart + tablo) gösterilir.
- 3 tıklama ölçütü: haritadan bir oyuncunun istatistiğine 3 tıklamada ulaşılır; il yan panelinden doğrudan kulübe gidilebilir.

## B. Yapı

```
super-lig/                      (depo: C:\Users\USER\OneDrive\Belgeler\GitHub\super-lig)
├── CLAUDE.md · README.md · .gitignore · .gitattributes
├── docs/                       # PDF, prototip/, api-ornekleri/, ekran görüntüleri
├── plugins/superlig-core/      # VERİ
└── themes/superlig-tema/       # GÖRÜNÜM
```

- `plugins/superlig-core/` → 'takim' ve 'stadyum' CPT'leri, 'il' taksonomisi (81 il, plaka kodu term meta),
  özel tablolar, WP-Cron senkronizasyonu, REST uçları (`/wp-json/superlig/v1/...`), ayarlar sayfası, CSV içe aktarma.
- `themes/superlig-tema/` → klasik PHP tema, `assets/css/tokens.css`, Leaflet haritası, Chart.js grafikleri.
- Tema veriyi **SADECE** eklentinin REST uçlarından veya PHP yardımcı fonksiyonlarından okur.
  **Tarayıcı hiçbir zaman dış API'ye istek atmaz.**
- Veri sağlayıcıları `providers/` altında ortak bir arayüzü uygulayan adaptör sınıflarıdır.
  Sağlayıcı değişirse tema etkilenmez.
  - `Superlig_Provider_File`: `docs/api-ornekleri/` JSON'larını okur. **Geliştirme varsayılanı.** Kota harcamaz.
  - `Superlig_Provider_ApiFootball`: API-Football. Geliştirmede ücretsiz plan + eski sezon, yayında Pro.

## C. Kod kuralları

- PHP 8.1+, WordPress 6.5+, WordPress Coding Standards.
- Önekler: fonksiyon `superlig_` (temada `superlig_theme_`), sınıf `Superlig_`, sabit `SUPERLIG_`,
  tablo `{$wpdb->prefix}sl_`, text-domain `'superlig'`.
- Güvenlik zorunlu: çıktıda `esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`; girdide `sanitize_*`;
  formlarda nonce; panel işlemlerinde `current_user_can`; SQL'de `$wpdb->prepare`.
- JS/CSS sadece `wp_enqueue_*` ile ve sadece gereken sayfada yüklenir. Harici kütüphaneler
  `assets/vendor/` altında yerel kopya; CDN yok. Leaflet sadece ana sayfada (ve gerektiği yerde), Chart.js sadece kulüp sayfasında.
- Vanilla JS (ES2020), jQuery yok, derleme adımı yok.
- Kod yorumları ve panel etiketleri Türkçe; değişken ve fonksiyon adları İngilizce.
- Mevcut bir dosyayı değiştirirken sadece gereken kısmı değiştir; dosyayı baştan yazma.
- "Çalışıyor" demeden önce `php -l` ile sözdizimini kontrol et
  (`C:\Users\USER\AppData\Roaming\Local\lightning-services\php-8.3.37+4\bin\win64\php.exe`).

## D. Veri kuralları (ÇOK ÖNEMLİ)

- **Gerçek veri UYDURMA:** kuruluş yılı, kupa sayısı, stadyum koordinatı, kapasite, piyasa değeri,
  transfer bedeli, kulüp renkleri. Bunları Şehmus resmi kaynaklardan (TFF, kulüp siteleri, OpenStreetMap, Wikidata, KAP) girer.
- Test verisi gerekirse açıkça sahte isimler: "Örnek SK", "Test Stadyumu".
- API anahtarı sadece `wp-config.php`'deki `SUPERLIG_API_KEY` sabitinden okunur. Asla koda, repo'ya, JS'e,
  HTML'e yazılmaz, loglanmaz. Ayarlar sayfası yalnızca "Anahtar tanımlı / tanımsız" der.
- Dış API çağrıları sadece WP-Cron'da veya yöneticinin "Şimdi senkronize et" düğmesiyle yapılır; sayfa açılışında asla.
  Hiçbir REST ucu, hiçbir parametreyle dış API'yi tetiklemez.
- API hata verirse son başarılı veri gösterilir, eski veri silinmez.
- Her canlı veri bloğunda "Kaynak · Son güncelleme" yazar. Veri 24 saatten eskiyse uyarı rozeti (altın DEĞİL, ikon + metin).
- **API alan adlarını ve yanıt biçimini TAHMİN ETME.** Kod `docs/api-ornekleri/` içindeki örnek JSON'lara göre yazılır.

### Veri modeli kararları

- Tablolar: `sl_standings`, `sl_fixtures`, `sl_players`, `sl_transfers`, `sl_market_values`. Seçenek: `sl_sync_log`.
- Tablolarda `provider` + sağlayıcı kimliği tutulur. WP kulübüyle eşleştirme REST katmanında `api_team_id` meta ile yapılır.
- **Elle girilen veri ile API verisi ayrı:** piyasa değeri `sl_market_values` tablosunda (player_id, value, currency, source, date).
  Transferlerde `is_manual` / override sütunu. Senkronizasyon yalnızca API'nin sahip olduğu sütunları **upsert** eder.
- `sl_players` benzersiz anahtarı `(player_id, team_id, season)`; "takımdan ayrıldı" durumu var. Mevki normalize: K/D/O/F.
- `sl_fixtures`: maç saati UTC, durum (ertelendi, hükmen vb.), `updated_at`.
- `sl_standings`: bölge bilgisi ayarlardan (Avrupa sıraları, düşme sıraları).
- `sl_transfers`: `fee` (sayı) + `fee_currency`. API transfer kimliği vermiyorsa doğal anahtarın hash'i
  (player + date + team_in + team_out).
- `takim` meta'ya teknik direktör alanı. Kulübün ili stadyumdan türetilir. Takım–stadyum ilişkisi tek alan (geçici stadyum yok).
- Sezon biçimi tek tip; aktif sezon ayarı; kulüpte "bu sezon ligde" bayrağı. Düşen kulüp CPT'si silinmez, haritadan çıkar.
- `utf8mb4` (`$wpdb->get_charset_collate()`), sorgulanan alanlara indeks, şema sürümü.
- Zaman: veritabanında UTC, ekranda Europe/Istanbul.
- Piyasa değeri: hem CSV hem oyuncu bazında panel alanı. Eşleştirme **API oyuncu kimliğiyle**. CSV'deki ad ve kulüp
  sütunları sadece okunabilirlik içindir, eşleştirmede kullanılmaz.
- Takım eşleştirme: normalize ada göre **öneri** gösterilir, yönetici onaylamadan kaydedilmez. Eşleşmeyen API takımları ve
  eşleşmeyen WP kulüpleri ayrı listelerde.

### Senkronizasyon kararları

- Tek saatlik WP-Cron hook'u "şimdi ne yapmalıyım?" diye karar verir; iş kuyrukla parçalara bölünür (zaman aşımı yok).
- Kilit: `add_option` ile süreli (atomik). Devre dışı bırakınca `wp_clear_scheduled_hook`.
- Saatler Europe/Istanbul'a göre. Maç günü `sl_fixtures`'tan belirlenir.
- Sıklık: maç günü puan + fikstür saatte bir, diğer günler 6 saatte bir; oyuncu/kadro günde bir;
  transfer günde bir, **transfer döneminde günde iki** (dönem tarihleri ayarlardan).
- Ücretsiz plan (100/gün, %80'de dur): puan/fikstür yalnızca maç penceresinde; oyuncu/kadro/transfer **rotasyonla**
  (her gece ~3 takım). Ücretli planda aynı mantık, daha sık.
- Makullük kontrolü (ör. puan satırı sayısı = takım sayısı); geçmezse yazma. Yazma transaction ile, yarım tablo olmaz.
- Hata kayıtlarına yalnızca uç adı ve HTTP kodu yazılır (URL, başlık, anahtar ASLA).
- Hata senaryoları: API kapalı/zaman aşımı, 200 ama boş/hatalı gövde, kısmi başarı, kota bitti, anahtar geçersiz,
  sezon değişti, düşen/çıkan takım → hepsinde eski veri korunur, panelde durum gösterilir.

### Görseller

- Varsayılan: kulüp renkli **monogram rozet**. Oyuncu fotoğrafı yalnızca **Wikimedia Commons'taki serbest lisanslı** dosya
  (Wikidata P18) ise gösterilir: bir kez indirilir (`uploads/superlig/oyuncular/{QID}.jpg`), fotoğrafçı + lisans atfıyla.
  Commons'ta yoksa baş harf monogramı (Şehmus onayı 2026-12-09; başka kaynaktan fotoğraf YOK).
- Ayarlarda "Armaları göster" (varsayılan kapalı). Açılırsa armalar bir kez indirilip yerelde önbelleğe alınır;
  ziyaretçi sağlayıcının sunucusuna gitmez. Dış görsel URL'lerinde yalnızca https.

### Güvenlik kararları

- Leaflet ipuçları/kartları `textContent` ile DOM öğeleri kurularak yapılır (HTML string YOK).
- Renk metaları `sanitize_hex_color`'dan geçer (satır içi `--club-1` CSS enjeksiyonuna karşı).
- "Şimdi senkronize et": nonce + `manage_options`.
- REST önbellek anahtarı yalnızca doğrulanmış parametrelerden oluşur.
- CSV içe aktarma: MIME ve boyut kontrolü, satır satır sanitize, formül enjeksiyonu (`= + - @`) temizliği.

## E. Tasarım kuralları ("tasarımcı edasıyla")

- Üst düzey ürün tasarımcısı gibi düşün: şablon gibi değil, karakteri olan ve veriyi güzel gösteren bir lig atlası.
- Konsept **"Gece maçı"**. Renkler: zemin `#0B1220`, yüzey `#14213D`, vurgu kırmızısı `#E30A17`, kupa altını `#F5B700`,
  çim yeşili `#16A34A`, metin `#E2E8F0`, **ikincil metin `#94A3B8`**. Kırmızı sadece vurgu içindir.
- `--accent` (site vurgusu) ile `--state-loss` (mağlubiyet/düşme) **ayrı token**. Galibiyet ve kulüp yeşili de ayrışır.
- Tipografi: başlıklarda Space Grotesk veya Barlow Condensed, metinde Inter, sayılarda `tabular-nums`. Fontlar woff2, yerelde, alt kümelenmiş.
- Renk, boşluk, yazı boyutu ve köşe değerleri **SADECE** `tokens.css` değişkenlerinden gelir; sabit değer yazılmaz.
- Boşluk ölçeği 4'ün katları (4-8-12-16-24-32-48-64). Tip ölçeği 1.250.
  **Öneri (Faz 1'de kesinleşir):** 13 / 16 / 20 / 25 / 31 / 39 / 49 / 61 px (PDF'teki 14 ölçek dışıydı).
  Köşe: 4 / 8 / 12 / 16 px + tam yuvarlak (PDF'teki 14 px yerine kartlarda 12 veya 16).
- Gölge yerine 1 px kenarlık + iç ışıltı.
- **Hareket.** Etkileşim geri bildirimi (hover, odak, düğme, sekme, panel) `--dur-1` / `--dur-2` (150–250 ms) ve `--ease-out`;
  `prefers-reduced-motion` açıksa kapalı. İstisnalar (Şehmus onayı 2026-12-11):
  1. Kaydırmaya bağlı (scrub) animasyonlarda süre yoktur; ilerleme kaydırma konumundan gelir, easing `none`.
     GSAP yumuşatması `--scrub-smooth` (en çok 0.6 s).
  2. Bölüm/sahne girişleri `--dur-3` (600 ms) + `--ease-cine`; ardışık öğelerde gecikme `--stagger` (40 ms);
     bir giriş zincirinin toplamı `--dur-chain-max` (900 ms) değerini geçmez.
  3. Sayaçlar `--dur-count` (1200 ms). Sayfa geçişleri (View Transitions) `--dur-3`.
  4. İçerik ilk boyamada DOM'da ve okunur; animasyon yalnızca süsler. Hiçbir animasyon kullanıcıyı 600 ms'den fazla bekletmez.
  5. Yalnızca `transform` ve `opacity` animasyonu (clip-path, width, top vb. animasyonu YOK). Tek istisna: sergide zeminin
     `--dur-3` süreli düz renk geçişi.
  6. Kaydırma dinleyicisi yalnızca ScrollTrigger; `pin` ve `normalizeScroll` KULLANILMAZ (sabitleme CSS sticky).
     `gsap.matchMedia()` ile masaüstü / mobil (<768 px: hafif) / azaltılmış hareket ayrılır. Azaltılmış harekette scrub,
     sabitleme ve girişler kapalı; içerik son durumunda.
  7. GSAP easing'leri `tokens.css`'teki `cubic-bezier` değerlerinden CustomEase ile üretilir; JS'e süre/easing yazılmaz.
  8. **Harita önceliklidir:** GSAP/ScrollTrigger `.sahne` ve içindeki hiçbir öğeyi, `[data-harita]`, `[data-stadyum-3d]`
     ve ebeveynlerini hedeflemez; bunlara transform, will-change, filter eklenmez. `map.resize()` çağrılmaz.
     Harita davranışı değişirse animasyon geri alınır. Ana sayfada hareket sergiden itibaren başlar.
- Mobil öncelikli. Kırılım noktaları 480 / 768 / 1024 / 1280 px.
- Yasaklar: mor gradyan, rastgele emoji, jenerik stok görsel, **kulüp renkleri arasında gradyan**.

### Kontrast tablosu (WCAG, hesaplanmış)

| Ön plan | Zemin #0B1220 | Yüzey #14213D | Kullanım |
|---|---|---|---|
| Metin #E2E8F0 | 15.19 | 12.96 | ✅ her yerde |
| İkincil #94A3B8 | 7.30 | 6.23 | ✅ ikincil metin |
| Altın #F5B700 | 10.39 | 8.87 | ✅ |
| Yeşil #16A34A | 5.68 | 4.85 | ✅ sınırda |
| Kırmızı #E30A17 | 3.85 | 3.29 | ❌ normal metin; yalnızca ≥24px kalın başlık veya metin dışı öğe |
| Gri #64748B | 3.93 | 3.36 | ❌ KULLANMA |

Diğer: kırmızı zemin + beyaz metin 4.86 ✅ · yeşil zemin + beyaz metin 3.30 ❌ (koyu metin kullan) ·
altın + beyaz 1.80 ❌ · kırmızı/yeşil yan yana 1.47 ❌.

### Yasak kombinasyonlar

- Kırmızı metin koyu zeminde (büyük kalın başlık hariç).
- Yeşil zeminde beyaz metin.
- Kırmızı ile yeşilin yan yana, tek başına anlam taşıması (form noktalarında G/B/M harfi ve şekil zorunlu).
- Altın ile beyaz.
- Koyu kulüp renklerinin (lacivert, siyah, bordo) zemin üzerinde çizgi/metin olarak kullanılması.
- Eski veri uyarısında kupa altını; mağlubiyet/düşmede site vurgu kırmızısı.

### Kulüp renk kuralları

1. Kulüp rengi üzerindeki metin otomatik seçilir: `#FFF` ve `#0B1220`'den kontrastı yüksek olan; 4.5 altındaysa düz yüzey üzerine yazılır.
2. `--club-accent` otomatik: koyu zemine karşı ≥3:1 olan (renk_1 / renk_2); ikisi de değilse renk_1'in açık tonu.
3. Sarı-lacivert: lacivert yalnızca dolgu; vurgu ve çizgi sarı; lacivert üzerine beyaz, sarı üzerine koyu metin.
4. Kırmızı-beyaz: kulüp sayfasında site kırmızısı susar, tek vurgu kulüp rengi; beyaz sadece halka ve ince çizgi.
5. Yeşil-beyaz: galibiyet bilgisi harf + ikonla da verilir; kulüp yeşili üzerine koyu metin.
6. Siyah-beyaz ve koyu kulüpler: işaret her zaman renk_2 halkası + 1px açık dış çizgi.
7. Benzer renkli kulüpler: yakın görünümde işaret içinde 2–3 harflik monogram. Renk tek başına kimlik taşımaz.
8. Gradyan yok; düz bloklar ve şerit.

### Erişilebilirlik

- Kontrast en az 4.5:1 (metin dışı öğe 3:1). Görünür odak halkası. Renk tek başına anlam taşımaz.
- Harita ve sekmeler klavyeyle kullanılabilir (tablist + ok tuşları + URL hash). Tablolarda `<th scope>`.

### Durumlar (her ekranda düşünülür)

Boş (sezon başı sıfır tablo, "henüz transfer yok", "bu bilgi henüz doğrulanmadı", koordinat eksik, monogram) ·
Yükleniyor (iskelet, yükseklik önceden ayrılmış) · Hata ("Tekrar dene", eski veri rozeti) · 404 (kulüp yok, geçersiz sekme hash'i) ·
noscript · uzun metin (uzun kulüp/oyuncu/sponsor adları taşmaz) · arama sonuçsuz.

## F. Harita

- **MapLibre GL 5.x (UMD, yerel kopya) + OpenFreeMap vektör karoları (OSM)**, gerçek bina yükseklikleriyle 3D (Şehmus onayı 2026-12-09; Leaflet kaldırıldı).
  Karolar yalnızca görsel altlıktır; ziyaretçinin IP'si OpenFreeMap'e gider, bu `/hakkinda` sayfasında yazar.
  **Güncelleme (Şehmus: "en kalitelisini seç, ücret/hesap olmasın"):** uydu görüntüsü **Esri World Imagery** (anahtarsız,
  ticari olmayan kullanım, atıf zorunlu) + arazi **AWS Terrain Tiles** (Terrarium DEM, açık veri) + gökyüzü/sis. Yakında
  vektör bina blokları kaybolur, gerçek fotoğraf görünür. IP'nin Esri ve AWS'ye de gittiği `/hakkinda` sayfasında yazar.
  Proje ticarileşirse Esri koşulları yeniden değerlendirilmeli.
  **Google Haritalar havası (2026-12-09):** iki mod — "Uydu" (tam parlak uydu + beyaz yol/yer adları, varsayılan) ve
  "Harita" (OpenFreeMap Liberty stili); sol alttaki düğmeyle seçilir, tercih `localStorage`'da. Genel görünüm düz ve kuzey yukarıda;
  arazi yalnızca genel görünümde, stadyum yakın planında kapalı (yüksek rakımlı şehirlerde kamera sıçramasın).
  Stadyum koordinatları OpenStreetMap stadyum alanının merkezinden (`koordinat_kaynagi`).
  Üstüne 81 ilin GeoJSON'u (`assets/geo/tr-iller.geojson`). İl–taksonomi eşleşmesi plaka koduyla.
- Takımı olan iller vurgulu, olmayanlar sönük. İl üzerine gelince ipucunda il adı ve takım sayısı.
  İle tıklayınca `fitBounds` (400 ms), yan panelde o ilin kulüpleri (doğrudan kulübe bağlantılı).
- Stadyum işareti kulübün renginde, ikinci renkte halkalı. Lider takımda nabız animasyonu.
- **Genel görünümde birden çok kulübü olan ilde "İstanbul · N" rozeti**; yakınlaşınca gerçek işaretler.
  Çakışan işaretler **deterministik kaydırma** + gerçek noktaya ince çizgi (rastgele spiderfy yok).
- Hover'da mini kart (kulüp, stadyum, kapasite, sıra, puan, son 5 maç); tıklayınca kulüp sayfası.
- **Mobil:** ülke oranına göre harita yüksekliği, altında liste; 44×44 px dokunma alanı; mini kart yerine alttan açılan panel
  (1. dokunuş panel, 2. dokunuş sayfa); tek parmakla sayfa kaydırılır, iki parmakla harita gezilir.
- Klavye: işaretler odaklanabilir, `aria-label`'lı, Enter ile açılır.
- Veri `/wp-json/superlig/v1/harita` adresinden tek istekte gelir.
- Haritanın altında canlı istatistik kartları, puan durumu özeti, kulüp ızgarası: **sunucuda HTML**, haritasız da tam kullanılabilir.
- **Alt bilgi (Şehmus onayı 2026-12-11):** kaynak listesi alt bilgide YOK. Alt bilgide yalnızca sezon/hafta, puan lideri,
  sıradaki maç, son veri güncellemesi, kulüplere hızlı bağlantı ızgarası ve küçük "Kaynaklar ve gizlilik" bağlantısı.
  Bütün kaynaklar, lisans/atıflar ve ziyaretçi IP bildirimi `/hakkinda` sayfasında (`page-hakkinda.php`, metin temada).
  Haritanın kendi (i) atfı harita üzerinde kalır.
- Performans: ilk ekran sunucuda HTML; harita yüksekliği önceden ayrılır (CLS 0); GeoJSON ertelenerek yüklenir; fontlar preload.

## G. Çalışma şekli

- Fazlara sırayla ilerle. Her fazın başında oluşturulacak/değişecek dosyaları **ağaç şeklinde** göster. Onay bekle.
- Bir seferde tek alt görev. Her alt görevin sonunda:
  1. ne değişti,
  2. nasıl test edilir (panelde hangi ekran, hangi URL, ne görülmeli),
  3. önerilen commit mesajı: **Türkçe başlık (Summary) + açıklama (Description)**.
- **Git:** Claude asla `git commit` / `push` çalıştırmaz, dal açmaz. Şehmus commit'leri **GitHub Desktop**'tan atar.
  **Dal yok:** bütün iş doğrudan `main` dalında yapılır (PDF'teki "faz başına dal" kuralı kaldırıldı).
  Riskli bir fazda dal açmak gerekirse Claude önerir, karar Şehmus'undur.
  Önerilen mesajlara **Co-Authored-By veya herhangi bir Claude/AI imzası EKLENMEZ.**
- Bir faz bitince DUR. "devam" denmeden sonraki faza geçme.

### Ortam

- LocalWP sitesi `superlig` → `C:\Users\USER\Local Sites\superlig\app\public` (OneDrive dışında). Adres: `http://superlig.local`.
- WordPress 7.2, PHP 8.3.37, MySQL 8.4.0, WP-CLI 2.12. Dil tr_TR, saat dilimi Europe/Istanbul, kalıcı bağlantı `/%postname%/`.
- Eklenti ve tema siteye **directory junction** ile bağlı. Junction kaldırmak için yalnızca `rmdir` (ASLA `rmdir /s`).
- WP-CLI komutları LocalWP'nin "Open site shell" penceresinde çalışır.
- Depo OneDrive'da: klasör "Her zaman bu cihazda tut" olmalı; büyük git işlemlerinde OneDrive duraklatılabilir.

## MVP durumu (2026-12-09)

Teslim baskısı nedeniyle Şehmus'un onayıyla fazlar sıkıştırıldı; tasarımda **B yönü (TV maç grafiği)** seçildi,
iki prototip yapılmadı. Bitenler: CPT + il taksonomisi + meta kutuları, 5 özel tablo (dbDelta, şema sürümü),
`/harita`, `/puan-durumu`, `/takim/{id}` REST uçları (10 dk önbellek), `wp superlig ice-aktar` komutu,
harita ana sayfası, kulüp profili (5 sekme), kulüpler arşivi, 404.
Gerçek veri: `plugins/superlig-core/data/kulupler.json` — 2026-27 kulüpleri, stadyum koordinatları (Wikidata P625),
kapasite (Wikipedia/TFF), kuruluş yılı (Wikidata), renkler (tr.wikipedia bilgi kutusu). **Şehmus doğrulayacak.**
**Güncelleme (aynı gün, Şehmus onayı):** Veri sağlayıcısı **ESPN** (anahtarsız, resmi olmayan uçlar, `tur.1`):
`Superlig_Provider_Espn`, saatlik WP-Cron, `wp superlig senkronize` / `eslestir`, Ayarlar → Süper Lig Atlası ekranı
(durum, "Şimdi senkronize et", takım eşleştirme). Örnek JSON'lar `docs/api-ornekleri/espn-*.json`. ESPN transfer vermez.
Tema: 3D sahne ana sayfası (puan bandı, kayan sonuçlar, kulüp çekmecesi, sinematik uçuş), canlı kulüp sayfası
(3D stadyum, puan grafiği SVG, kadro + sıralanabilir tablo, fikstür), View Transitions.
**Wikipedia içe aktarma** (`Superlig_Wiki`, `wp superlig wiki`, haftalık cron, panelde düğme): teknik direktör + başkan
(en bilgi kutusu), tarihçe (tr giriş, CC BY-SA atıflı), Süper Lig / Türkiye Kupası / Süper Kupa sayı ve yılları (en tabloları),
sezon transferleri + TFF harcama limitleri (tr "{sezon} Süper Lig transferleri"); ikinci transfer kaynağı en
"List of Turkish football transfers summer {yıl}" (+ winter): yalnızca sezon içinde (1 Haz–31 May) tarihli ve Türkçe
sayfada olmayan satırlar eklenir (sayfa 2026-12-12 itibarıyla büyük ölçüde geçen sezondan kopya). Türkçe sayfada kendi
bölümü boş kulüpler için üçüncü yol: "{Kulüp} kadrosu" şablonunun 31 Mayıs öncesi son sürümü ile güncel sürümü karşılaştırılır
(yalnızca ADAY listesi). Her aday oyuncunun kendi Wikipedia bilgi kutusuyla doğrulanır (`Superlig_Infobox`): katılanın
bu kulüpteki dönemi sezonun ilk yılında başlamalı (geldiği kulüp = önceki satır), ayrılanın başka kulüpte o yıl başlayan
dönemi olmalı ya da buradaki dönemi o yıl kapanmış olmalı (emekli/kulüpsüz yalnızca bilgi kutusu öyle diyorsa).
Doğrulanamayan aday yazılmaz. Bedel "Bedel bilinmiyor", satırda oyuncu maddesine bağlantı. Şablonun eski sürümleri güncel
tutulmayabildiği için doğrulama ŞART (2026-12-12: 109 adayın 54'ü doğrulandı).
**Oyuncu kartları (şema 6):** `sl_player_profiles.details` = oyuncunun Wikipedia bilgi kutusu (kulüp kulüp yıl/maç/gol,
kiralık, altyapı, milli takım, boy, doğum yeri, mevki); pencerede tablo + CC BY-SA atfı, yoksa Wikidata kariyeri.
Piyasa değeri yine yalnızca Transfermarkt bağlantısı. Elle transfer girişi yok (Şehmus). Her değer kaynak adresi + tarihle saklanır.
**Armalar açık** (Şehmus onayı): Wikipedia bilgi kutusundaki dosya bir kez indirilip `uploads/superlig/logos/{post_id}.png`.
(ESPN logo sunucusu bu ağdan TLS hatası verdiği için kullanılmadı.) Piyasa değeri için ücretsiz/yasal kaynak yok: değer kopyalanmaz; oyuncu penceresinde Wikidata P2446 kimliğiyle
Transfermarkt'ın kendi sayfasına bağlantı verilir. **Oyuncu profilleri** (`Superlig_Players`, `sl_player_profiles`, şema 5,
`wp superlig oyuncular`, haftalık cron, panelde düğme): Wikidata'dan doğum tarihi, kariyer (P54 + P580/P582), Commons fotoğrafı.
Eşleştirme önce kulübün Wikidata oyuncu listesi, sonra ad araması (futbolcu + kulüp kaydı veya yaş tutmalı).
**Kaydırmaya bağlı hareket (2026-12-09, Şehmus'un örnek videosu):** ana sayfada "Kulüp sergisi" (`template-parts/sergi.php`,
`assets/js/sergi.js`): sabitlenen sahne, armalar yay üzerinde döner, zemin aktif kulübün DÜZ rengine geçer (gradyan yok),
arkada dev içi boş kulüp adı. Kulüp sayfasında CSS `animation-timeline` (desteklemeyen tarayıcıda hareketsiz).
Hareket azaltılmışsa veya JS yoksa yatay kaydırılan düz kart listesi.
**GSAP hareket katmanı (2026-12-11):** GSAP 3.15 yerelde (`assets/vendor/gsap/`), çekirdek `hareket.js`
(matchMedia: masaüstü / mobil / azaltılmış, CustomEase token'lardan, harita kapsayıcıları yasak liste). Sahneler:
sayaçlar, bölüm başlıklarında kesim girişi, puan durumu girişi (`hareket-ana.js`: sıralı satırlar, bölge şeritleri,
lider çizgisi), Sergi 2.0 (`sergi.js`: ScrollTrigger scrub + yalnızca sticky aktifken snap, harf harf kulüp adı;
`SNAP` tek satırla kapatılır), kulüp sayfasında yapışkan kimlik (sekme çubuğundaki ayrı kopya; hero yalnızca okunur)
ve tarihçe yılları (`hareket-kulup.js`).
**Harita düzeltmeleri (2026-12-11):** il paneli açılmıyordu (`openProvince` değişken gölgelemesi); Uydu↔Harita
geçişinde arazi önce kapatılıyor, düğme yüklenirken pasif (`shaderPreludeCode` hatası); View Transitions sözleri
`pageswap`/`pagereveal`'da yakalanıyor; harita erişilebilirliği (atıf alt çizgisi, kulüp adıyla başlayan etiketler,
kayan şeritte 44×44 durdur/oynat düğmesi).
**Audit düzeltmeleri (2026-12-11):** sergi ve teknik direktör etiketlerinde kontrast (opacity kaldırıldı), gereksiz
ScrollTrigger.refresh ayıklandı, font-weight 800→700, logo aria-label, Leaflet CSS silindi, sekme çubuğu CLS'si ve
latin-ext font preload, sergi sahnesi `overflow: clip` (klavye odağı), Flip kaldırıldı, puan tablosu hizası,
seçim/kaydırma çubuğu renkleri. Erişilebilirlik Lighthouse 100 (yerel ölçüm).
Kalanlar: API-Football adaptörü (isteğe bağlı), `/transferler`, Avrupa başarıları satır ekleyici,
Chart.js grafiği, Faz 6.5 sayfaları, Faz 7 araçları, Faz 8. Bazı CSS ölçüleri (grid minmax, sabit px) henüz token değil.
- **Mobil iki parmak testi (H7):** yayına çıkınca gerçek telefonla yapılacak (geliştirme ortamında denenemedi).
- **Lighthouse:** yerel ölçümler çok dalgalı (gzip/HTTP2 yok); Performance ölçümü Faz 8'de yayındaki sunucuda yapılacak.
Audit'ten ertelenenler (2026-12-11):
- **P2-7 WebP armalar (eklenti tarafı):** 256 px PNG armalar 28–64 px alanlarda gösteriliyor (Lighthouse ~550–720 KB kazanç).
  `superlig-core` armayı indirirken 64 ve 128 px WebP kopyalarını da üretsin, tema `srcset` ile seçsin.
- **P3-10 token olmayan ölçüler:** ~118 sabit px/rem değer (grid `minmax`, sabit genişlikler) tokens.css'e taşınacak.
- **View Transitions konsol mesajı:** `InvalidStateError: Transition was aborted … opt-in disabled` yalnızca
  otomasyon aracının / adres çubuğunun başlattığı gezinmede görülen zararsız tarayıcı mesajı; sayfa normal açılır.
  `pageswap`/`pagereveal` koruyucusu (functions.php) bu durumu kapsamıyor; genel hata yakalayıcı eklenmeyecek.
- **Ana sayfa CLS (~0.03–0.07):** MapLibre'nin sağ alt kontrol kutusundan; harita kapsamında, dokunulmadı.

## Fazlar

| Faz | Kapsam | Bitti ölçütü |
|---|---|---|
| 0 Kurulum | LocalWP, junction, docs/, CLAUDE.md, .gitignore, .gitattributes, README taslağı, boş eklenti ve tema | Eklenti ve tema etkin, `php -l` temiz, ilk commit GitHub'da |
| 1 Tasarım yönü | `docs/prototip/yon-a.html` (veri gazeteciliği) ve `yon-b.html` (TV maç grafiği): Leaflet + GeoJSON, 4–5 sahte takım, hover, yakınlaşma, mobil | Seçilen yönün ekran görüntüsü `docs/`'ta, `tokens.css` kesin, fontlar yerelde |
| 2 Veri yapısı | CPT'ler, il taksonomisi (`data/iller.json`), meta kutuları (renk, stadyum ilişkisi, Avrupa başarıları JSON + JS satır ekleyici, teknik direktör), dbDelta tablolar + indeks, şema sürümü, uninstall.php. **ACF yok, saf kod.** | "Örnek SK" ve "Test Stadyumu" kaydedilip okunuyor, tablolar var, kaldırınca iz kalmıyor |
| 3 Senkronizasyon | Provider arayüzü, dosya sağlayıcısı (varsayılan) + API-Football adaptörü, cron, bütçe + rotasyon, kilit, hata kaydı, eşleştirme ekranı, ayarlar, "Şimdi senkronize et", piyasa değeri CSV (önizlemeli) + panel alanı | Tablolar dolu, son senkronizasyon ve kalan istek görünüyor, eşleşmeyenler listeleniyor, bozuk veride eski veri korunuyor |
| 4 REST API | `/harita`, `/takim/{id}`, `/puan-durumu`, `/transferler`; meta {kaynak, son_guncelleme}; 10 dk transient; senkron sonrası temizlik; parametre doğrulama | Düzgün JSON, geçersiz parametrede 400, senkron sonrası taze veri |
| 5 Harita ana sayfası | front-page.php + harita.js, F bölümünün tamamı, iskelet ve hata durumu | Stadyum → doğru kulüp; mobil ve klavye çalışıyor; JS kapalıyken alt bölüm kullanılabilir |
| 6 Kulüp profili | Kulüp renkli hero, erişilebilir sekmeler, kupa vitrini, kadro + sıralanabilir tablo, transferler, Chart.js puan grafiği | 4 farklı renk çiftli test kulübünde tüm sekmeler dolu ve kontrast kuralları tutuyor |
| 6.5 Ek sayfalar | `/puan-durumu`, `/stadyum`, `/transferler`, `/lig-tarihi`, `/hakkinda` (form + KVKK), `/takim` filtreleri, `/ara?q=` (en az 2 karakter, sınırlı sonuç; kulüp + oyuncu) | Her sayfa tüm durumlarıyla çalışıyor, form nonce'lu, arama kurallara uyuyor |
| 7 İçerik desteği | "Veri eksikleri" ekranı, nokta-poligon testi, CSV şablonu, kaynak sütunlu kontrol listesi. **Veriyi Claude girmez.** | Yanlış ildeki koordinat yakalanıyor, eksikler doğru sayılıyor |
| 8 Kalite ve yayın | Güvenlik, dayanıklılık, erişilebilirlik, performans, kod kalitesi denetimi (önce rapor, sonra her düzeltme ayrı commit); hosting seçimi + taşıma; gerçek cron; README | Site yayında, Lighthouse Performance ≥85 / Accessibility ≥95, teslim kontrol listesi tamam |
