<?php
/**
 * Plugin Name:       Süper Lig Atlası – Çekirdek
 * Description:       Süper Lig Atlası'nın veri katmanı: kulüp ve stadyum içerik türleri, il taksonomisi, özel tablolar, senkronizasyon ve REST uçları.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Şehmus Şişman
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       superlig
 *
 * @package Superlig_Core
 */

// Dosyaya doğrudan erişimi engelle: sadece WordPress içinden yüklenebilir.
defined( 'ABSPATH' ) || exit;

// Eklenti sürümü. Önbellek kırma ve şema yükseltmelerinde kullanılır.
define( 'SUPERLIG_VERSION', '0.1.0' );

// Ana dosyanın tam yolu (etkinleştirme kancaları için).
define( 'SUPERLIG_FILE', __FILE__ );

// Eklenti klasörünün sunucudaki yolu (sonunda / ile).
define( 'SUPERLIG_PATH', plugin_dir_path( __FILE__ ) );

// Eklenti klasörünün adresi (sonunda / ile).
define( 'SUPERLIG_URL', plugin_dir_url( __FILE__ ) );

/**
 * Eklenti etkinleştirildiğinde çalışır.
 *
 * Faz 2'de özel tablolar burada kurulacak, Faz 3'te cron görevi burada zamanlanacak.
 *
 * @return void
 */
function superlig_activate(): void {
	// Şimdilik boş: iskelet.
}
register_activation_hook( SUPERLIG_FILE, 'superlig_activate' );

/**
 * Eklenti devre dışı bırakıldığında çalışır.
 *
 * Faz 3'te zamanlanmış görevler burada wp_clear_scheduled_hook ile temizlenecek.
 * Veriler SİLİNMEZ; silme işi uninstall.php'nin görevidir.
 *
 * @return void
 */
function superlig_deactivate(): void {
	// Şimdilik boş: iskelet.
}
register_deactivation_hook( SUPERLIG_FILE, 'superlig_deactivate' );
