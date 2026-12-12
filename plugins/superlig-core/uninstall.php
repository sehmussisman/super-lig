<?php
/**
 * Eklenti SİLİNDİĞİNDE (devre dışı bırakınca değil) çalışır: bütün izleri temizler.
 *
 * @package Superlig_Core
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Özel tablolar.
foreach ( array( 'standings', 'fixtures', 'players', 'transfers', 'market_values' ) as $name ) {
	$table = $wpdb->prefix . 'sl_' . $name;
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Sabit tablo adı.
}

// Kulüp ve stadyum yazıları (meta'larıyla birlikte).
foreach ( array( 'takim', 'stadyum' ) as $type ) {
	$ids = get_posts(
		array(
			'post_type'      => $type,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
}

// İl terimleri. Taksonomi bu aşamada kayıtlı olmayabilir; doğrudan tablodan siliyoruz.
$term_ids = $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'il' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
foreach ( $term_ids as $term_id ) {
	$wpdb->delete( $wpdb->termmeta, array( 'term_id' => (int) $term_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $term_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->delete( $wpdb->term_taxonomy, array( 'term_id' => (int) $term_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $term_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

// Önbellek ve ayarlar.
foreach ( (array) get_option( 'superlig_rest_cache_keys', array() ) as $key ) {
	delete_transient( $key );
}
foreach ( array( 'superlig_schema_version', 'superlig_active_season', 'superlig_rest_cache_keys', 'sl_sync_log', 'sl_wiki_log', 'sl_wiki_empty_transfer_sections', 'sl_wiki_squad_diffs' ) as $option ) {
	delete_option( $option );
}
