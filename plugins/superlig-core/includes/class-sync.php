<?php
/**
 * Senkronizasyon: sağlayıcıdan çek → doğrula → özel tablolara yaz.
 *
 * Kurallar:
 * - Dış istek SADECE WP-Cron'da veya yöneticinin "Şimdi senkronize et" düğmesinde/WP-CLI'de yapılır.
 * - Hata olursa hiçbir şey silinmez; son başarılı veri kalır.
 * - Aynı anda iki senkronizasyon çalışmaz (add_option ile atomik, süreli kilit).
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Senkronizasyon motoru.
 */
class Superlig_Sync {

	const HOOK      = 'superlig_cron_tick';
	const LOCK      = 'superlig_sync_lock';
	const LOCK_TTL  = 10 * MINUTE_IN_SECONDS;
	const LOG       = 'sl_sync_log';
	const FIX_EVERY = 3 * HOUR_IN_SECONDS;  // Fikstür/sonuç.
	const SQD_EVERY = DAY_IN_SECONDS;       // Kadro ve oyuncu istatistiği.

	/**
	 * Kancalar.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'tick' ) );
		add_action( 'init', array( __CLASS__, 'ensure_schedule' ), 30 );
	}

	/**
	 * Saatlik görev yoksa zamanla (eklenti zaten etkinken de çalışsın diye).
	 *
	 * @return void
	 */
	public static function ensure_schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	/**
	 * Etkin sağlayıcı.
	 *
	 * @return Superlig_Provider
	 */
	public static function provider(): Superlig_Provider {
		return new Superlig_Provider_Espn();
	}

	/**
	 * Saatlik karar: "şimdi ne yapmalıyım?"
	 * Puan durumu her saat; fikstür 3 saatte bir; kadro günde bir.
	 *
	 * @return void
	 */
	public static function tick(): void {
		$log  = self::log();
		$now  = time();
		$jobs = array( 'standings' );
		if ( $now - (int) ( $log['fixtures_at'] ?? 0 ) >= self::FIX_EVERY ) {
			$jobs[] = 'fixtures';
		}
		if ( $now - (int) ( $log['squads_at'] ?? 0 ) >= self::SQD_EVERY ) {
			$jobs[] = 'squads';
		}
		self::run( $jobs );
	}

	/**
	 * İşleri çalıştırır.
	 *
	 * @param string[] $jobs standings | fixtures | squads.
	 * @return array{ok:bool,message:string}
	 */
	public static function run( array $jobs = array( 'standings', 'fixtures', 'squads' ) ): array {
		// Atomik kilit: add_option, seçenek zaten varsa false döner.
		if ( ! add_option( self::LOCK, time() + self::LOCK_TTL, '', false ) ) {
			if ( (int) get_option( self::LOCK ) > time() ) {
				return array( 'ok' => false, 'message' => __( 'Başka bir senkronizasyon sürüyor.', 'superlig' ) );
			}
			update_option( self::LOCK, time() + self::LOCK_TTL, false ); // Süresi dolmuş (çökmüş) kilit.
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Uzun ama sınırlı iş.
		}

		$provider = self::provider();
		$log      = self::log();
		$done     = array();

		try {
			$team_ids = array();

			if ( in_array( 'standings', $jobs, true ) || empty( $log['team_ids'] ) ) {
				$data = $provider->standings();
				self::validate_standings( $data );
				self::write_standings( $provider->id(), $data );
				update_option( 'superlig_active_season', $data['season'] );
				$team_ids          = array_column( $data['rows'], 'team_id' );
				$log['team_ids']   = $team_ids;
				$log['teams']      = $provider->teams();
				$log['standings_at'] = time();
				$done[]            = 'puan durumu';
			}
			$team_ids = $team_ids ? $team_ids : (array) $log['team_ids'];

			if ( in_array( 'fixtures', $jobs, true ) ) {
				$count = 0;
				foreach ( $team_ids as $tid ) {
					$count += self::write_fixtures( $provider->id(), $provider->team_fixtures( (string) $tid ) );
				}
				$log['fixtures_at'] = time();
				$done[]             = sprintf( '%d maç', $count );
			}

			if ( in_array( 'squads', $jobs, true ) ) {
				$count = 0;
				foreach ( $team_ids as $tid ) {
					$count += self::write_squad( $provider->id(), (string) $tid, $provider->squad( (string) $tid ) );
				}
				$log['squads_at'] = time();
				$done[]           = sprintf( '%d oyuncu', $count );
			}

			$log['provider_label'] = $provider->label();
			$log['last_success']   = gmdate( 'c' );
			$log['last_error']     = null;
			$result                = array( 'ok' => true, 'message' => implode( ', ', $done ) );
		} catch ( Superlig_Provider_Exception $e ) {
			// Sadece uç adı ve HTTP kodu kaydedilir.
			$log['last_error'] = array(
				'endpoint' => $e->endpoint,
				'code'     => $e->getCode(),
				'reason'   => $e->getMessage(),
				'time'     => gmdate( 'c' ),
			);
			$result            = array(
				'ok'      => false,
				'message' => sprintf( 'Hata: %s (HTTP %d). Eski veri korundu.', $e->endpoint, $e->getCode() ),
			);
		} finally {
			delete_option( self::LOCK );
		}

		update_option( self::LOG, $log, false );
		Superlig_REST::flush_cache();
		return $result;
	}

	/**
	 * Kayıt (log) seçeneği.
	 *
	 * @return array<string,mixed>
	 */
	public static function log(): array {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Makullük kontrolü: eksik/bozuk veriyle tabloyu ezme.
	 *
	 * @param array{season:string,rows:array<int,array<string,mixed>>} $data Puan durumu.
	 * @return void
	 * @throws Superlig_Provider_Exception Veri makul değilse.
	 */
	private static function validate_standings( array $data ): void {
		$rows = $data['rows'];
		$n    = count( $rows );
		if ( '' === $data['season'] || $n < 10 || $n > 24 ) {
			throw new Superlig_Provider_Exception( 'standings', 200, 'makul-degil' );
		}
		$ranks = array_column( $rows, 'rank' );
		sort( $ranks );
		if ( range( 1, $n ) !== $ranks ) {
			throw new Superlig_Provider_Exception( 'standings', 200, 'sira-tutarsiz' );
		}
	}

	/**
	 * Puan durumunu transaction ile değiştirir (yarım tablo olmaz).
	 *
	 * @param string                                                    $provider Sağlayıcı.
	 * @param array{season:string,rows:array<int,array<string,mixed>>} $data     Veri.
	 * @return void
	 */
	private static function write_standings( string $provider, array $data ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'sl_standings';
		$now   = current_time( 'mysql', true );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'START TRANSACTION' );
		$wpdb->delete( $table, array( 'provider' => $provider, 'season' => $data['season'] ) );
		foreach ( $data['rows'] as $r ) {
			$ok = $wpdb->insert(
				$table,
				array(
					'provider'   => $provider,
					'season'     => $data['season'],
					'team_id'    => $r['team_id'],
					'rank_no'    => $r['rank'],
					'played'     => $r['played'],
					'win'        => $r['win'],
					'draw'       => $r['draw'],
					'loss'       => $r['loss'],
					'gf'         => $r['gf'],
					'ga'         => $r['ga'],
					'points'     => $r['points'],
					'note'       => mb_substr( (string) $r['note'], 0, 64 ),
					'note_color' => (string) $r['note_color'],
					'updated_at' => $now,
				),
				array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
			);
			if ( false === $ok ) {
				$wpdb->query( 'ROLLBACK' );
				throw new Superlig_Provider_Exception( 'standings-db', 0, 'yazma' );
			}
		}
		$wpdb->query( 'COMMIT' );
		// phpcs:enable
	}

	/**
	 * Maçları ekle/güncelle (upsert).
	 *
	 * @param string                          $provider Sağlayıcı.
	 * @param array<int,array<string,mixed>> $rows     Maçlar.
	 * @return int Yazılan maç sayısı.
	 */
	private static function write_fixtures( string $provider, array $rows ): int {
		global $wpdb;
		$table  = $wpdb->prefix . 'sl_fixtures';
		$season = superlig_active_season();
		$now    = current_time( 'mysql', true );
		$n      = 0;
		foreach ( $rows as $r ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Sabit tablo adı, değerler hazırlanmış.
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (provider, fixture_id, season, kickoff_utc, home_id, away_id, home_goals, away_goals, status, venue, updated_at)
					VALUES (%s, %s, %s, %s, %s, %s, NULLIF(%s,''), NULLIF(%s,''), %s, %s, %s)
					ON DUPLICATE KEY UPDATE kickoff_utc = VALUES(kickoff_utc), home_goals = VALUES(home_goals), away_goals = VALUES(away_goals),
					status = VALUES(status), venue = VALUES(venue), season = VALUES(season), updated_at = VALUES(updated_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$provider,
					$r['fixture_id'],
					$season,
					$r['kickoff_utc'],
					$r['home_id'],
					$r['away_id'],
					null === $r['home_goals'] ? '' : (string) $r['home_goals'],
					null === $r['away_goals'] ? '' : (string) $r['away_goals'],
					$r['status'],
					mb_substr( (string) $r['venue'], 0, 191 ),
					$now
				)
			);
			++$n;
		}
		return $n;
	}

	/**
	 * Kadroyu upsert eder; listede artık olmayanları "takımdan ayrıldı" işaretler.
	 *
	 * @param string                          $provider Sağlayıcı.
	 * @param string                          $team_id  Takım.
	 * @param array<int,array<string,mixed>> $players  Oyuncular.
	 * @return int
	 */
	private static function write_squad( string $provider, string $team_id, array $players ): int {
		global $wpdb;
		if ( empty( $players ) ) {
			return 0; // Boş yanıtla kadroyu silme.
		}
		$table  = $wpdb->prefix . 'sl_players';
		$season = superlig_active_season();
		$now    = current_time( 'mysql', true );
		foreach ( $players as $p ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (provider, player_id, team_id, season, name, age, nationality, position, number, apps, goals, assists, yellow, red, left_team, updated_at)
					VALUES (%s, %s, %s, %s, %s, NULLIF(%s,''), %s, %s, NULLIF(%s,''), %d, %d, %d, %d, %d, 0, %s)
					ON DUPLICATE KEY UPDATE name = VALUES(name), age = VALUES(age), nationality = VALUES(nationality), position = VALUES(position),
					number = VALUES(number), apps = VALUES(apps), goals = VALUES(goals), assists = VALUES(assists), yellow = VALUES(yellow),
					red = VALUES(red), left_team = 0, updated_at = VALUES(updated_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$provider,
					$p['player_id'],
					$team_id,
					$season,
					mb_substr( $p['name'], 0, 191 ),
					null === $p['age'] ? '' : (string) $p['age'],
					mb_substr( $p['nationality'], 0, 64 ),
					$p['position'],
					null === $p['number'] ? '' : (string) $p['number'],
					$p['apps'],
					$p['goals'],
					$p['assists'],
					$p['yellow'],
					$p['red'],
					$now
				)
			);
		}
		// Bu sefer gelmeyen oyuncular takımdan ayrılmıştır.
		$ids          = array_map( 'strval', array_column( $players, 'player_id' ) );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET left_team = 1 WHERE provider = %s AND team_id = %s AND season = %s AND player_id NOT IN ($placeholders)", array_merge( array( $provider, $team_id, $season ), $ids ) ) );
		return count( $players );
	}

	/**
	 * Takım eşleştirme önerisi: WP kulübü → sağlayıcı takımı (normalize ada göre).
	 * ÖNERİDİR; yönetici onaylamadan kaydedilmez.
	 *
	 * @param string                           $club_name WP kulüp adı.
	 * @param array<int,array<string,string>> $teams     Sağlayıcı takımları.
	 * @return string Önerilen takım kimliği veya ''.
	 */
	public static function suggest( string $club_name, array $teams ): string {
		$norm   = static function ( string $s ): array {
			$s = remove_accents( mb_strtolower( str_replace( array( 'İ', 'I', 'ı' ), array( 'i', 'i', 'i' ), $s ) ) );
			$s = preg_replace( '/[^a-z0-9 ]/', ' ', $s );
			return array_values( array_filter( explode( ' ', (string) $s ), static fn( $w ) => strlen( $w ) >= 4 && ! in_array( $w, array( 'spor', 'kulubu' ), true ) ) );
		};
		$mine   = $norm( $club_name );
		$best   = '';
		$best_s = 0;
		foreach ( $teams as $t ) {
			$score = 0;
			foreach ( $norm( $t['name'] ) as $w ) {
				foreach ( $mine as $m ) {
					if ( str_starts_with( $w, $m ) || str_starts_with( $m, $w ) ) {
						$score += min( strlen( $w ), strlen( $m ) );
					}
				}
			}
			if ( $score > $best_s ) {
				$best_s = $score;
				$best   = $t['id'];
			}
		}
		return $best;
	}
}
