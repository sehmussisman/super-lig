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

// Sınıflar ve yardımcılar.
require_once SUPERLIG_PATH . 'includes/helpers.php';
require_once SUPERLIG_PATH . 'includes/class-post-types.php';
require_once SUPERLIG_PATH . 'includes/class-meta-fields.php';
require_once SUPERLIG_PATH . 'includes/class-db.php';
require_once SUPERLIG_PATH . 'includes/class-rest.php';
require_once SUPERLIG_PATH . 'includes/providers/interface-provider.php';
require_once SUPERLIG_PATH . 'includes/providers/class-provider-espn.php';
require_once SUPERLIG_PATH . 'includes/class-sync.php';
require_once SUPERLIG_PATH . 'includes/class-admin.php';
require_once SUPERLIG_PATH . 'includes/class-wiki.php';
require_once SUPERLIG_PATH . 'includes/class-infobox.php';
require_once SUPERLIG_PATH . 'includes/class-players.php';

Superlig_Post_Types::init();
Superlig_Meta_Fields::init();
Superlig_REST::init();
Superlig_Sync::init();
Superlig_Admin::init();
Superlig_Wiki::init();
Superlig_Players::init();

// Şema sürümü değiştiyse tabloları kur/güncelle (CPT kaydından SONRA, adres kuralları için).
add_action( 'init', array( 'Superlig_DB', 'maybe_upgrade' ), 20 );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once SUPERLIG_PATH . 'includes/class-cli.php';
	WP_CLI::add_command( 'superlig', 'Superlig_CLI' );
}

/**
 * Eklenti etkinleştirildiğinde çalışır: içerik türleri, tablolar ve iller.
 *
 * Faz 3'te cron görevi de burada zamanlanacak.
 *
 * @return void
 */
function superlig_activate(): void {
	Superlig_Post_Types::register();
	Superlig_DB::install();
	Superlig_Post_Types::seed_provinces();
	update_option( 'superlig_schema_version', Superlig_DB::SCHEMA_VERSION, false );
	flush_rewrite_rules( false );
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
	wp_clear_scheduled_hook( Superlig_Sync::HOOK );
	wp_clear_scheduled_hook( Superlig_Wiki::HOOK );
	wp_clear_scheduled_hook( Superlig_Players::HOOK );
	wp_clear_scheduled_hook( 'superlig_players_once' );
	flush_rewrite_rules( false );
}
register_deactivation_hook( SUPERLIG_FILE, 'superlig_deactivate' );
