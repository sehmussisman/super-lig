<?php
/**
 * Özel tablolar: dbDelta ile kurulum ve şema sürümü.
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Veritabanı şeması.
 */
class Superlig_DB {

	/**
	 * Şema sürümü. Tablo yapısı değişince artırılır.
	 */
	const SCHEMA_VERSION = '6';

	/**
	 * Kayıtlı şema sürümü eskiyse tabloları kurar/günceller ve adresleri yeniler.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'superlig_schema_version' ) === self::SCHEMA_VERSION ) {
			return;
		}
		self::install();
		Superlig_Post_Types::seed_provinces();
		flush_rewrite_rules( false );
		update_option( 'superlig_schema_version', self::SCHEMA_VERSION, false );
	}

	/**
	 * Tabloları oluşturur. dbDelta mevcut tabloyu bozmadan farkları uygular.
	 *
	 * Not: dbDelta biçime çok duyarlıdır; her alan ayrı satırda,
	 * "PRIMARY KEY" sonrası iki boşluk olmalıdır.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate(); // utf8mb4.
		$p       = $wpdb->prefix . 'sl_';

		$sql = array();

		// Puan durumu: sağlayıcı + sezon + takım başına bir satır.
		$sql[] = "CREATE TABLE {$p}standings (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  provider varchar(32) NOT NULL,
  season varchar(9) NOT NULL,
  team_id varchar(32) NOT NULL,
  rank_no smallint(5) unsigned NOT NULL DEFAULT 0,
  played smallint(5) unsigned NOT NULL DEFAULT 0,
  win smallint(5) unsigned NOT NULL DEFAULT 0,
  draw smallint(5) unsigned NOT NULL DEFAULT 0,
  loss smallint(5) unsigned NOT NULL DEFAULT 0,
  gf smallint(5) unsigned NOT NULL DEFAULT 0,
  ga smallint(5) unsigned NOT NULL DEFAULT 0,
  points smallint(6) NOT NULL DEFAULT 0,
  form varchar(10) NOT NULL DEFAULT '',
  note varchar(64) NOT NULL DEFAULT '',
  note_color varchar(7) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY provider_season_team (provider,season,team_id),
  KEY season_rank (season,rank_no)
) $charset;";

		// Fikstür: saatler UTC.
		$sql[] = "CREATE TABLE {$p}fixtures (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  provider varchar(32) NOT NULL,
  fixture_id varchar(32) NOT NULL,
  season varchar(9) NOT NULL,
  round varchar(64) NOT NULL DEFAULT '',
  kickoff_utc datetime NOT NULL,
  home_id varchar(32) NOT NULL,
  away_id varchar(32) NOT NULL,
  home_goals tinyint(3) unsigned DEFAULT NULL,
  away_goals tinyint(3) unsigned DEFAULT NULL,
  status varchar(16) NOT NULL DEFAULT '',
  venue varchar(191) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY provider_fixture (provider,fixture_id),
  KEY season_kickoff (season,kickoff_utc),
  KEY home_id (home_id),
  KEY away_id (away_id)
) $charset;";

		// Oyuncular: (oyuncu, takım, sezon) benzersiz; sezon içi transferde iki satır olabilir.
		$sql[] = "CREATE TABLE {$p}players (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  provider varchar(32) NOT NULL,
  player_id varchar(32) NOT NULL,
  team_id varchar(32) NOT NULL,
  season varchar(9) NOT NULL,
  name varchar(191) NOT NULL,
  age tinyint(3) unsigned DEFAULT NULL,
  nationality varchar(64) NOT NULL DEFAULT '',
  position char(1) NOT NULL DEFAULT '',
  number tinyint(3) unsigned DEFAULT NULL,
  apps smallint(5) unsigned NOT NULL DEFAULT 0,
  minutes int(10) unsigned NOT NULL DEFAULT 0,
  goals smallint(5) unsigned NOT NULL DEFAULT 0,
  assists smallint(5) unsigned NOT NULL DEFAULT 0,
  yellow smallint(5) unsigned NOT NULL DEFAULT 0,
  red smallint(5) unsigned NOT NULL DEFAULT 0,
  rating decimal(4,2) DEFAULT NULL,
  left_team tinyint(1) NOT NULL DEFAULT 0,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY provider_player_team_season (provider,player_id,team_id,season),
  KEY team_season (team_id,season)
) $charset;";

		// Transferler: kimlik yoksa transfer_key = doğal anahtarın sha1 hash'i.
		$sql[] = "CREATE TABLE {$p}transfers (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  provider varchar(32) NOT NULL,
  transfer_key char(40) NOT NULL,
  player_id varchar(32) NOT NULL DEFAULT '',
  player_name varchar(191) NOT NULL,
  player_nat char(3) NOT NULL DEFAULT '',
  transfer_date date DEFAULT NULL,
  team_in varchar(32) NOT NULL DEFAULT '',
  team_out varchar(32) NOT NULL DEFAULT '',
  team_in_name varchar(191) NOT NULL DEFAULT '',
  team_out_name varchar(191) NOT NULL DEFAULT '',
  type varchar(16) NOT NULL DEFAULT '',
  fee decimal(14,2) DEFAULT NULL,
  fee_currency char(3) NOT NULL DEFAULT '',
  fee_text varchar(64) NOT NULL DEFAULT '',
  fee_source varchar(191) NOT NULL DEFAULT '',
  season varchar(9) NOT NULL,
  is_manual tinyint(1) NOT NULL DEFAULT 0,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY provider_transfer (provider,transfer_key),
  KEY season_date (season,transfer_date),
  KEY team_in (team_in),
  KEY team_out (team_out)
) $charset;";

		// Piyasa değerleri: ELLE girilir; senkronizasyon bu tabloya dokunmaz.
		$sql[] = "CREATE TABLE {$p}player_profiles (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  provider varchar(32) NOT NULL,
  player_id varchar(32) NOT NULL,
  qid varchar(16) NOT NULL DEFAULT '',
  tm_id varchar(16) NOT NULL DEFAULT '',
  birth_date date DEFAULT NULL,
  photo varchar(191) NOT NULL DEFAULT '',
  photo_credit varchar(255) NOT NULL DEFAULT '',
  photo_license varchar(64) NOT NULL DEFAULT '',
  photo_license_url varchar(191) NOT NULL DEFAULT '',
  photo_page varchar(255) NOT NULL DEFAULT '',
  career longtext NULL,
  details longtext NULL,
  match_method varchar(16) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY provider_player (provider,player_id),
  KEY qid (qid)
) $charset;";

		$sql[] = "CREATE TABLE {$p}market_values (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  provider varchar(32) NOT NULL,
  player_id varchar(32) NOT NULL,
  value decimal(14,2) NOT NULL,
  currency char(3) NOT NULL DEFAULT 'EUR',
  source varchar(191) NOT NULL,
  value_date date NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY provider_player_date (provider,player_id,value_date)
) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}

	/**
	 * Tüm özel tabloların adları (uninstall için).
	 *
	 * @return string[]
	 */
	public static function tables(): array {
		global $wpdb;
		$p = $wpdb->prefix . 'sl_';
		return array( $p . 'standings', $p . 'fixtures', $p . 'players', $p . 'transfers', $p . 'market_values', $p . 'player_profiles' );
	}
}
