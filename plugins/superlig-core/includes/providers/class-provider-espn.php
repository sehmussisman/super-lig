<?php
/**
 * ESPN adaptörü (anahtarsız, herkese açık uçlar).
 *
 * Kod docs/api-ornekleri/espn-*.json örneklerine göre yazıldı.
 * Not: Resmi/belgeli bir API değildir; biçim değişirse senkronizasyon hata kaydeder
 * ve site son başarılı veriyi göstermeye devam eder.
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * ESPN sağlayıcısı.
 */
class Superlig_Provider_Espn implements Superlig_Provider {

	const BASE   = 'https://site.api.espn.com/apis/';
	const LEAGUE = 'tur.1';

	/**
	 * Bölge açıklamalarının Türkçesi.
	 */
	const NOTES = array(
		'Champions League'             => 'Şampiyonlar Ligi',
		'Champions League qualifying'  => 'Şampiyonlar Ligi ön eleme',
		'Europa League'                => 'Avrupa Ligi',
		'Europa League qualifying'     => 'Avrupa Ligi ön eleme',
		'Conference League'            => 'Konferans Ligi',
		'Conference League qualifying' => 'Konferans Ligi ön eleme',
		'Relegated'                    => 'Düşme hattı',
		'Relegation'                   => 'Düşme hattı',
	);

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'espn';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'ESPN';
	}

	/**
	 * GET isteği + JSON çözme. Hata mesajına URL yazılmaz.
	 *
	 * @param string $endpoint Kayıt için uç adı.
	 * @param string $path     BASE'e göre yol.
	 * @return array<string,mixed>
	 * @throws Superlig_Provider_Exception Hata durumunda.
	 */
	private function get( string $endpoint, string $path ): array {
		// Geçici ağ hatasında bir kez daha dene.
		for ( $try = 0; $try < 2; $try++ ) {
			$response = wp_remote_get(
				self::BASE . $path,
				array(
					'timeout'    => 15,
					'user-agent' => 'SuperligAtlasi/' . SUPERLIG_VERSION . ' (WordPress)',
					'headers'    => array( 'Accept' => 'application/json' ),
				)
			);
			if ( ! is_wp_error( $response ) && (int) wp_remote_retrieve_response_code( $response ) < 500 ) {
				break;
			}
			sleep( 2 );
		}
		if ( is_wp_error( $response ) ) {
			throw new Superlig_Provider_Exception( $endpoint, 0, 'baglanti' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			throw new Superlig_Provider_Exception( $endpoint, $code, 'http' );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			throw new Superlig_Provider_Exception( $endpoint, $code, 'json' );
		}
		return $data;
	}

	/**
	 * {@inheritDoc}
	 */
	public function teams(): array {
		$data  = $this->get( 'teams', 'site/v2/sports/soccer/' . self::LEAGUE . '/teams' );
		$teams = array();
		foreach ( (array) ( $data['sports'][0]['leagues'][0]['teams'] ?? array() ) as $row ) {
			$t = $row['team'] ?? array();
			if ( empty( $t['id'] ) ) {
				continue;
			}
			$logo = '';
			foreach ( (array) ( $t['logos'] ?? array() ) as $l ) {
				if ( in_array( 'default', (array) ( $l['rel'] ?? array() ), true ) && str_starts_with( (string) ( $l['href'] ?? '' ), 'https://' ) ) {
					$logo = (string) $l['href'];
					break;
				}
			}
			$teams[] = array(
				'id'   => (string) $t['id'],
				'name' => (string) ( $t['displayName'] ?? '' ),
				'abbr' => (string) ( $t['abbreviation'] ?? '' ),
				'logo' => $logo,
			);
		}
		return $teams;
	}

	/**
	 * {@inheritDoc}
	 */
	public function standings(): array {
		$data  = $this->get( 'standings', 'v2/sports/soccer/' . self::LEAGUE . '/standings' );
		$block = $data['children'][0]['standings'] ?? array();
		$name  = (string) ( $block['seasonDisplayName'] ?? '' );
		$rows  = array();
		foreach ( (array) ( $block['entries'] ?? array() ) as $entry ) {
			$stats = array();
			foreach ( (array) ( $entry['stats'] ?? array() ) as $s ) {
				if ( isset( $s['name'] ) ) {
					$stats[ $s['name'] ] = $s['value'] ?? null;
				}
			}
			$note   = (string) ( $entry['note']['description'] ?? '' );
			$rows[] = array(
				'team_id'    => (string) ( $entry['team']['id'] ?? '' ),
				'rank'       => (int) ( $stats['rank'] ?? 0 ),
				'played'     => (int) ( $stats['gamesPlayed'] ?? 0 ),
				'win'        => (int) ( $stats['wins'] ?? 0 ),
				'draw'       => (int) ( $stats['ties'] ?? 0 ),
				'loss'       => (int) ( $stats['losses'] ?? 0 ),
				'gf'         => (int) ( $stats['pointsFor'] ?? 0 ),
				'ga'         => (int) ( $stats['pointsAgainst'] ?? 0 ),
				'points'     => (int) ( $stats['points'] ?? 0 ),
				'note'       => self::NOTES[ $note ] ?? $note,
				'note_color' => (string) ( sanitize_hex_color( (string) ( $entry['note']['color'] ?? '' ) ) ?? '' ),
			);
		}
		// "2026-27 Turkish Super Lig" → "2026-27".
		$season = preg_match( '/(\d{4}-\d{2})/', $name, $m ) ? $m[1] : '';
		return array(
			'season' => $season,
			'rows'   => $rows,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function team_fixtures( string $team_id ): array {
		$team_id = rawurlencode( $team_id );
		$base    = 'site/v2/sports/soccer/' . self::LEAGUE . '/teams/' . $team_id . '/schedule';
		$events  = array_merge(
			(array) ( $this->get( 'schedule', $base )['events'] ?? array() ),          // Oynananlar.
			(array) ( $this->get( 'schedule', $base . '?fixture=true' )['events'] ?? array() ) // Kalanlar.
		);
		$out = array();
		foreach ( $events as $e ) {
			if ( self::LEAGUE !== ( $e['league']['slug'] ?? '' ) ) {
				continue; // Sadece lig maçları.
			}
			$c    = $e['competitions'][0] ?? array();
			$home = null;
			$away = null;
			foreach ( (array) ( $c['competitors'] ?? array() ) as $comp ) {
				if ( 'home' === ( $comp['homeAway'] ?? '' ) ) {
					$home = $comp;
				} elseif ( 'away' === ( $comp['homeAway'] ?? '' ) ) {
					$away = $comp;
				}
			}
			if ( ! $home || ! $away || empty( $e['id'] ) ) {
				continue;
			}
			$completed = ! empty( $c['status']['type']['completed'] );
			$out[]     = array(
				'fixture_id'  => (string) $e['id'],
				'kickoff_utc' => gmdate( 'Y-m-d H:i:s', strtotime( (string) ( $e['date'] ?? 'now' ) ) ),
				'home_id'     => (string) ( $home['team']['id'] ?? '' ),
				'away_id'     => (string) ( $away['team']['id'] ?? '' ),
				'home_goals'  => $completed ? $this->score( $home ) : null,
				'away_goals'  => $completed ? $this->score( $away ) : null,
				'status'      => $this->status( (string) ( $c['status']['type']['name'] ?? '' ), $completed ),
				'venue'       => (string) ( $c['venue']['fullName'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * Skor alanı oynanmış maçta nesne ({value}), bazen düz metin olabilir.
	 *
	 * @param array<string,mixed> $competitor Takım bloğu.
	 * @return int|null
	 */
	private function score( array $competitor ): ?int {
		$s = $competitor['score'] ?? null;
		if ( is_array( $s ) && isset( $s['value'] ) ) {
			return (int) $s['value'];
		}
		return is_numeric( $s ) ? (int) $s : null;
	}

	/**
	 * Durum adını kısa koda çevirir.
	 *
	 * @param string $name      ESPN durum adı (STATUS_FULL_TIME ...).
	 * @param bool   $completed Bitti mi.
	 * @return string bitti | planli | canli | ertelendi | iptal
	 */
	private function status( string $name, bool $completed ): string {
		if ( $completed ) {
			return 'bitti';
		}
		if ( str_contains( $name, 'POSTPONED' ) ) {
			return 'ertelendi';
		}
		if ( str_contains( $name, 'CANCELED' ) || str_contains( $name, 'ABANDONED' ) ) {
			return 'iptal';
		}
		if ( 'STATUS_SCHEDULED' === $name || '' === $name ) {
			return 'planli';
		}
		return 'canli';
	}

	/**
	 * {@inheritDoc}
	 */
	public function squad( string $team_id ): array {
		$data = $this->get( 'roster', 'site/v2/sports/soccer/' . self::LEAGUE . '/teams/' . rawurlencode( $team_id ) . '/roster' );
		$pos  = array(
			'G' => 'K',
			'D' => 'D',
			'M' => 'O',
			'F' => 'F',
		);
		$out  = array();
		foreach ( (array) ( $data['athletes'] ?? array() ) as $a ) {
			if ( empty( $a['id'] ) ) {
				continue;
			}
			$stats = array();
			foreach ( (array) ( $a['statistics']['splits']['categories'] ?? array() ) as $cat ) {
				foreach ( (array) ( $cat['stats'] ?? array() ) as $s ) {
					$stats[ $s['name'] ?? '' ] = (int) ( $s['value'] ?? 0 );
				}
			}
			$out[] = array(
				'player_id'   => (string) $a['id'],
				'name'        => (string) ( $a['displayName'] ?? '' ),
				'age'         => isset( $a['age'] ) ? (int) $a['age'] : null,
				'nationality' => (string) ( $a['citizenship'] ?? '' ),
				'position'    => $pos[ $a['position']['abbreviation'] ?? '' ] ?? '',
				'number'      => is_numeric( $a['jersey'] ?? null ) ? (int) $a['jersey'] : null,
				'apps'        => $stats['appearances'] ?? 0,
				'goals'       => $stats['totalGoals'] ?? 0,
				'assists'     => $stats['goalAssists'] ?? 0,
				'yellow'      => $stats['yellowCards'] ?? 0,
				'red'         => $stats['redCards'] ?? 0,
			);
		}
		return $out;
	}
}
