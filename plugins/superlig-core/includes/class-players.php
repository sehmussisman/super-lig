<?php
/**
 * Oyuncu profilleri (Wikidata + Wikimedia Commons): fotoğraf, doğum tarihi, kariyer geçmişi.
 *
 * - Yalnızca WP-CLI ("wp superlig oyuncular"), panel düğmesi ve haftalık cron çalıştırır.
 * - Fotoğraflar yalnızca serbest lisanslı Commons dosyalarıdır; fotoğrafçı + lisans atfıyla saklanır,
 *   bir kez indirilip uploads/superlig/oyuncular/ altında yerelden sunulur (ziyaretçi Wikimedia'ya gitmez).
 * - Eşleştirme: önce kulübün Wikidata oyuncu listesi (ad + takma adlar), sonra ad araması;
 *   aramada aday yalnızca futbolcuysa VE (kulüp kaydı varsa YA DA doğum yılı ESPN yaşıyla tutuyorsa) kabul edilir.
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Oyuncu profili içe aktarıcı.
 */
class Superlig_Players {

	const UA   = 'SuperligAtlasi/0.2 (WordPress; egitim projesi)';
	const HOOK = 'superlig_players_weekly';

	/**
	 * Kancalar.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'superlig_players_once', array( __CLASS__, 'run' ) );
		add_action(
			'init',
			static function () {
				if ( ! wp_next_scheduled( self::HOOK ) ) {
					wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'weekly', self::HOOK );
				}
			},
			32
		);
	}

	/* ===================== HTTP ===================== */

	/**
	 * JSON GET (yeniden denemeli).
	 *
	 * @param string $url Adres (yalnızca izinli Wikimedia sunucuları).
	 * @return array<string,mixed>
	 * @throws Superlig_Provider_Exception Hata.
	 */
	private static function get_json( string $url ): array {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( ! in_array( $host, array( 'query.wikidata.org', 'www.wikidata.org', 'commons.wikimedia.org' ), true ) ) {
			throw new Superlig_Provider_Exception( 'oyuncu', 0, 'izinsiz sunucu' );
		}
		for ( $try = 0; $try < 4; $try++ ) {
			$res  = wp_remote_get(
				$url,
				array(
					'timeout'    => 60,
					'user-agent' => self::UA,
					'headers'    => array( 'Accept' => 'application/sparql-results+json, application/json' ),
				)
			);
			$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
			if ( 200 === $code ) {
				$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
				if ( is_array( $data ) ) {
					usleep( 400000 );
					return $data;
				}
			}
			if ( $code >= 400 && $code < 500 && 429 !== $code ) {
				break;
			}
			sleep( min( 20, 3 * ( $try + 1 ) ) );
		}
		throw new Superlig_Provider_Exception( 'oyuncu', $code ?? 0, 'HTTP ' . ( $code ?? 0 ) );
	}

	/**
	 * SPARQL sorgusu.
	 *
	 * @param string $q Sorgu.
	 * @return array<int,array<string,string>> Satırlar (değişken → değer).
	 */
	private static function sparql( string $q ): array {
		$data = self::get_json( 'https://query.wikidata.org/sparql?format=json&query=' . rawurlencode( $q ) );
		$rows = array();
		foreach ( (array) ( $data['results']['bindings'] ?? array() ) as $b ) {
			$row = array();
			foreach ( $b as $k => $v ) {
				$row[ $k ] = (string) ( $v['value'] ?? '' );
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * Ad karşılaştırma anahtarı: aksansız, küçük harf, yalnızca harf.
	 *
	 * @param string $s Ad.
	 * @return string
	 */
	public static function norm( string $s ): string {
		$s = str_replace( array( 'ı', 'İ', 'ş', 'Ş', 'ğ', 'Ğ' ), array( 'i', 'I', 's', 'S', 'g', 'G' ), $s );
		return strtolower( preg_replace( '/[^a-z]/i', '', remove_accents( $s ) ) );
	}

	/**
	 * Gevşek anahtar: ilk adın baş harfi + soyad.
	 *
	 * @param string $s Ad.
	 * @return string
	 */
	private static function loose( string $s ): string {
		$parts = preg_split( '/\s+/', trim( $s ) );
		if ( count( $parts ) < 2 ) {
			return self::norm( $s );
		}
		return substr( self::norm( $parts[0] ), 0, 1 ) . '_' . self::norm( end( $parts ) );
	}

	/* ===================== Ana akış ===================== */

	/**
	 * Tüm kulüpler için profilleri günceller. Her kulüp bitince yazılır (yarıda kalırsa ilerleme korunur).
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function run(): array {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$n      = 0;
		$photos = 0;
		$total  = 0;
		$errors = array();

		foreach ( get_posts( array( 'post_type' => 'takim', 'post_status' => 'publish', 'posts_per_page' => 100 ) ) as $club ) {
			$qid = (string) get_post_meta( $club->ID, 'wikidata', true );
			$api = (string) get_post_meta( $club->ID, 'api_team_id', true );
			if ( ! preg_match( '/^Q\d+$/', $qid ) || '' === $api ) {
				continue;
			}
			$squad  = superlig_get_squad( $api );
			$total += count( $squad );
			try {
				$matched = self::match_club( $squad, $qid );
				$details = array();
				foreach ( array_chunk( array_values( array_unique( array_column( $matched, 0 ) ) ), 40 ) as $chunk ) {
					$details += self::details( $chunk );
				}
				$ph      = self::photos( array_filter( array_column( $details, 'image', 'qid' ) ) );
				// Oyuncunun Wikipedia bilgi kutusu: kulüp kulüp kariyer (maç/gol), altyapı, milli takım, boy, doğum yeri.
				$boxes   = Superlig_Infobox::from_qids( array_keys( $details ) );
				$n      += self::save( $matched, $details, $ph, $boxes );
				$photos += count( $ph );
			} catch ( Superlig_Provider_Exception $e ) {
				$errors[] = $club->post_title;
			}
			if ( defined( 'WP_CLI' ) && WP_CLI ) {
				WP_CLI::log( sprintf( '%s: %d/%d', $club->post_title, isset( $matched ) ? count( $matched ) : 0, count( $squad ) ) );
			}
		}

		update_option(
			'sl_players_log',
			array(
				'last_run' => gmdate( 'c' ),
				'matched'  => $n,
				'total'    => $total,
				'photos'   => $photos,
				'errors'   => $errors,
			),
			false
		);
		Superlig_REST::flush_cache();
		return array(
			'ok'      => ! $errors,
			'message' => sprintf( '%d/%d oyuncu eşleşti, %d fotoğraf%s', $n, $total, $photos, $errors ? ' · hata: ' . implode( ', ', $errors ) : '' ),
		);
	}

	/**
	 * Kadroyu Wikidata ile eşleştirir.
	 *
	 * @param array<int,array<string,mixed>> $squad    ESPN kadrosu.
	 * @param string                         $club_qid Kulüp.
	 * @return array<string,array{0:string,1:string}> player_id → [QID, yöntem].
	 * @throws Superlig_Provider_Exception Kulüp listesi alınamazsa.
	 */
	private static function match_club( array $squad, string $club_qid ): array {
		$index   = self::club_index( $club_qid );
		$matched = array();
		$cands   = array();
		foreach ( $squad as $pl ) {
			$k = self::norm( $pl['name'] );
			$l = self::loose( $pl['name'] );
			if ( isset( $index['full'][ $k ] ) ) {
				$matched[ $pl['player_id'] ] = array( $index['full'][ $k ], 'kulup' );
			} elseif ( isset( $index['loose'][ $l ] ) && 1 === count( $index['loose'][ $l ] ) ) {
				$matched[ $pl['player_id'] ] = array( $index['loose'][ $l ][0], 'kulup~' );
			} else {
				$ids = self::candidates( (string) $pl['name'] );
				if ( $ids ) {
					$cands[ $pl['player_id'] ] = array( $ids, (int) $pl['age'] );
				}
			}
		}
		if ( ! $cands ) {
			return $matched;
		}
		// Tüm adaylar tek sorguda doğrulanır: futbolcu olmalı VE (kulüp kaydı VEYA doğum yılı yaşla tutmalı).
		$check     = self::validate( array_values( array_unique( array_merge( ...array_column( $cands, 0 ) ) ) ), $club_qid );
		$this_year = (int) wp_date( 'Y' );
		foreach ( $cands as $pid => [ $ids, $age ] ) {
			foreach ( $ids as $id ) {
				if ( ! isset( $check[ $id ] ) ) {
					continue;
				}
				[ $club_ok, $born ] = $check[ $id ];
				$age_ok             = $age > 0 && $born > 0 && abs( ( $this_year - $born ) - $age ) <= 1;
				if ( $club_ok || $age_ok ) {
					$matched[ $pid ] = array( $id, 'arama' );
					break;
				}
			}
		}
		return $matched;
	}

	/**
	 * Profilleri yazar (fotoğraf alınamadıysa eski fotoğraf korunur).
	 *
	 * @param array<string,array{0:string,1:string}> $matched Eşleşmeler.
	 * @param array<string,array<string,mixed>>      $details Ayrıntılar.
	 * @param array<string,array<string,string>>     $photos  Fotoğraflar.
	 * @param array<string,array<string,mixed>>      $boxes   QID → bilgi kutusu (Superlig_Infobox).
	 * @return int Yazılan satır.
	 */
	private static function save( array $matched, array $details, array $photos, array $boxes = array() ): int {
		global $wpdb;
		$table    = $wpdb->prefix . 'sl_player_profiles';
		$provider = superlig_provider_id();
		$now      = current_time( 'mysql', true );
		$n        = 0;
		foreach ( $matched as $player_id => [ $qid, $method ] ) {
			$d = $details[ $qid ] ?? null;
			if ( ! $d ) {
				continue;
			}
			$ph = $photos[ $qid ] ?? array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (provider, player_id, qid, tm_id, birth_date, photo, photo_credit, photo_license, photo_license_url, photo_page, career, details, match_method, updated_at)
					VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
					ON DUPLICATE KEY UPDATE qid = VALUES(qid), tm_id = VALUES(tm_id), birth_date = VALUES(birth_date),
					photo = IF(VALUES(photo) = '', photo, VALUES(photo)), photo_credit = IF(VALUES(photo) = '', photo_credit, VALUES(photo_credit)),
					photo_license = IF(VALUES(photo) = '', photo_license, VALUES(photo_license)), photo_license_url = IF(VALUES(photo) = '', photo_license_url, VALUES(photo_license_url)),
					photo_page = IF(VALUES(photo) = '', photo_page, VALUES(photo_page)), career = VALUES(career), details = IF(VALUES(details) = '', details, VALUES(details)), match_method = VALUES(match_method), updated_at = VALUES(updated_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$provider,
					(string) $player_id,
					$qid,
					$d['tm'],
					$d['dob'] ? $d['dob'] : null,
					$ph['file'] ?? '',
					mb_substr( $ph['credit'] ?? '', 0, 255 ),
					mb_substr( $ph['license'] ?? '', 0, 64 ),
					mb_substr( $ph['license_url'] ?? '', 0, 191 ),
					mb_substr( $ph['page'] ?? '', 0, 255 ),
					wp_json_encode( $d['career'] ),
					isset( $boxes[ $qid ] ) ? (string) wp_json_encode( $boxes[ $qid ] ) : '',
					$method,
					$now
				)
			);
			++$n;
		}
		return $n;
	}

	/**
	 * Kulübün Wikidata'daki tüm oyuncuları (geçmiş dahil): ad/takma ad → QID.
	 *
	 * @param string $club_qid Kulüp.
	 * @return array{full:array<string,string>,loose:array<string,string[]>}
	 */
	private static function club_index( string $club_qid ): array {
		$rows = self::sparql(
			'SELECT DISTINCT ?p ?name WHERE {
				?p p:P54/ps:P54 wd:' . $club_qid . ' ; wdt:P31 wd:Q5 .
				{ ?p rdfs:label ?name } UNION { ?p skos:altLabel ?name }
				FILTER( LANG(?name) IN ("tr","en","mul") )
			}'
		);
		$full  = array();
		$loose = array();
		foreach ( $rows as $r ) {
			$qid = substr( strrchr( $r['p'], '/' ), 1 );
			$full[ self::norm( $r['name'] ) ] = $qid;
			$l                                = self::loose( $r['name'] );
			if ( ! in_array( $qid, $loose[ $l ] ?? array(), true ) ) {
				$loose[ $l ][] = $qid;
			}
		}
		return array(
			'full'  => $full,
			'loose' => $loose,
		);
	}

	/**
	 * Ad araması: Wikidata'daki ilk 5 aday.
	 *
	 * @param string $name ESPN adı.
	 * @return string[] QID listesi.
	 */
	private static function candidates( string $name ): array {
		try {
			$data = self::get_json( 'https://www.wikidata.org/w/api.php?' . http_build_query( array( 'action' => 'wbsearchentities', 'search' => $name, 'language' => 'en', 'type' => 'item', 'limit' => 5, 'format' => 'json' ) ) );
		} catch ( Superlig_Provider_Exception $e ) {
			return array();
		}
		$ids = array_column( (array) ( $data['search'] ?? array() ), 'id' );
		return array_values( array_filter( $ids, static fn( $i ) => is_string( $i ) && preg_match( '/^Q\d+$/', $i ) ) );
	}

	/**
	 * Adayları tek sorguda doğrular: yalnızca futbolcular döner.
	 *
	 * @param string[] $ids      Adaylar.
	 * @param string   $club_qid Kulüp.
	 * @return array<string,array{0:bool,1:int}> QID → [kulüp kaydı var mı, doğum yılı].
	 */
	private static function validate( array $ids, string $club_qid ): array {
		$out = array();
		foreach ( array_chunk( $ids, 150 ) as $chunk ) {
			try {
				$rows = self::sparql(
					'SELECT ?p (SAMPLE(?dob) AS ?d) (SAMPLE(?c) AS ?club) WHERE {
						VALUES ?p { ' . implode( ' ', array_map( static fn( $i ) => 'wd:' . $i, $chunk ) ) . ' }
						?p wdt:P106 wd:Q937857 .
						OPTIONAL { ?p wdt:P569 ?dob }
						OPTIONAL { ?p p:P54/ps:P54 ?c . FILTER(?c = wd:' . $club_qid . ') }
					} GROUP BY ?p'
				);
			} catch ( Superlig_Provider_Exception $e ) {
				continue;
			}
			foreach ( $rows as $r ) {
				$out[ substr( strrchr( $r['p'], '/' ), 1 ) ] = array( ! empty( $r['club'] ), isset( $r['d'] ) ? (int) substr( $r['d'], 0, 4 ) : 0 );
			}
		}
		return $out;
	}

	/**
	 * Fotoğraf dosyası, doğum tarihi ve kariyer (P54: takım, başlangıç, bitiş).
	 *
	 * @param string[] $qids Oyuncular.
	 * @return array<string,array{qid:string,image:string,dob:string,career:array<int,array<string,mixed>>}>
	 */
	private static function details( array $qids ): array {
		$values = implode( ' ', array_map( static fn( $q ) => 'wd:' . $q, $qids ) );
		$rows   = self::sparql(
			'SELECT ?p ?img ?dob ?tm ?team ?teamLabel ?start ?end ?nt WHERE {
				VALUES ?p { ' . $values . ' }
				OPTIONAL { ?p wdt:P18 ?img }
				OPTIONAL { ?p wdt:P2446 ?tm }
				OPTIONAL { ?p wdt:P569 ?dob }
				OPTIONAL {
					?p p:P54 ?st . ?st ps:P54 ?team .
					OPTIONAL { ?st pq:P580 ?start } OPTIONAL { ?st pq:P582 ?end }
					OPTIONAL { ?team wdt:P31 ?nt . FILTER(?nt IN (wd:Q6979593, wd:Q28140340, wd:Q23905105)) }
				}
				SERVICE wikibase:label { bd:serviceParam wikibase:language "tr,en". }
			}'
		);
		$out = array();
		foreach ( $rows as $r ) {
			$qid = substr( strrchr( $r['p'], '/' ), 1 );
			if ( ! isset( $out[ $qid ] ) ) {
				$out[ $qid ] = array(
					'qid'    => $qid,
					'image'  => '',
					'tm'     => '',
					'dob'    => '',
					'career' => array(),
				);
			}
			if ( ! empty( $r['tm'] ) && preg_match( '/^\d{1,12}$/', $r['tm'] ) ) {
				$out[ $qid ]['tm'] = $r['tm'];
			}
			if ( ! empty( $r['img'] ) ) {
				$out[ $qid ]['image'] = rawurldecode( substr( strrchr( $r['img'], '/' ), 1 ) );
			}
			if ( ! empty( $r['dob'] ) && preg_match( '/^(\d{4}-\d{2}-\d{2})/', $r['dob'], $m ) ) {
				$out[ $qid ]['dob'] = $m[1];
			}
			if ( ! empty( $r['team'] ) && ! empty( $r['teamLabel'] ) && ! preg_match( '/^Q\d+$/', $r['teamLabel'] ) ) {
				$key = $r['team'] . '|' . ( $r['start'] ?? '' );
				$out[ $qid ]['career'][ $key ] = array(
					'takim'  => sanitize_text_field( $r['teamLabel'] ),
					'bas'    => isset( $r['start'] ) ? (int) substr( $r['start'], 0, 4 ) : null,
					'bit'    => isset( $r['end'] ) ? (int) substr( $r['end'], 0, 4 ) : null,
					'milli'  => ! empty( $r['nt'] ) || (bool) preg_match( '/millî|milli|national/i', $r['teamLabel'] ),
				);
			}
		}
		foreach ( $out as $qid => $d ) {
			$career = array_values( $d['career'] );
			usort( $career, static fn( $a, $b ) => ( $a['bas'] ?? 9999 ) <=> ( $b['bas'] ?? 9999 ) );
			$out[ $qid ]['career'] = $career;
		}
		return $out;
	}

	/**
	 * Commons fotoğraflarını (lisans + fotoğrafçı) indirir: uploads/superlig/oyuncular/{qid}.jpg.
	 *
	 * @param array<string,string> $images QID → dosya adı.
	 * @return array<string,array<string,string>> QID → {file, credit, license, license_url, page}.
	 */
	private static function photos( array $images ): array {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'superlig/oyuncular/';
		if ( ! $images || ! wp_mkdir_p( $dir ) ) {
			return array();
		}
		$info = array();
		foreach ( array_chunk( $images, 40, true ) as $chunk ) {
			$titles = array_map( static fn( $f ) => 'File:' . $f, $chunk );
			try {
				$data = self::get_json(
					'https://commons.wikimedia.org/w/api.php?' . http_build_query(
						array(
							'action'        => 'query',
							'prop'          => 'imageinfo',
							'iiprop'        => 'url|extmetadata',
							'iiurlwidth'    => '320',
							'iiextmetadatafilter' => 'Artist|LicenseShortName|LicenseUrl',
							'titles'        => implode( '|', $titles ),
							'format'        => 'json',
							'formatversion' => '2',
						)
					)
				);
			} catch ( Superlig_Provider_Exception $e ) {
				continue;
			}
			$norm = array();
			foreach ( (array) ( $data['query']['normalized'] ?? array() ) as $nrm ) {
				$norm[ $nrm['to'] ] = $nrm['from'];
			}
			foreach ( (array) ( $data['query']['pages'] ?? array() ) as $page ) {
				$ii = $page['imageinfo'][0] ?? null;
				if ( ! $ii ) {
					continue;
				}
				$asked = $norm[ $page['title'] ] ?? $page['title'];
				$qid   = array_search( $asked, $titles, true );
				if ( false === $qid ) {
					continue;
				}
				$meta         = $ii['extmetadata'] ?? array();
				$info[ $qid ] = array(
					'url'         => (string) ( $ii['thumburl'] ?? '' ),
					'page'        => (string) ( $ii['descriptionurl'] ?? '' ),
					'credit'      => trim( wp_strip_all_tags( html_entity_decode( (string) ( $meta['Artist']['value'] ?? '' ), ENT_QUOTES, 'UTF-8' ) ) ),
					'license'     => (string) ( $meta['LicenseShortName']['value'] ?? '' ),
					'license_url' => (string) ( $meta['LicenseUrl']['value'] ?? '' ),
				);
			}
		}
		$out = array();
		foreach ( $info as $qid => $i ) {
			$host = (string) wp_parse_url( $i['url'], PHP_URL_HOST );
			if ( ! str_starts_with( $i['url'], 'https://' ) || ! in_array( $host, array( 'upload.wikimedia.org', 'thumb.wikimedia.org' ), true ) ) {
				continue;
			}
			$file = $dir . $qid . '.jpg';
			if ( ! file_exists( $file ) || filemtime( $file ) < time() - 60 * DAY_IN_SECONDS ) {
				$res = wp_remote_get( $i['url'], array( 'timeout' => 30, 'user-agent' => self::UA, 'limit_response_size' => 3145728 ) );
				if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
					continue;
				}
				$body = (string) wp_remote_retrieve_body( $res );
				$img  = @getimagesizefromstring( $body ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( ! $img || ! in_array( $img[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG ), true ) ) {
					continue;
				}
				file_put_contents( $file, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				usleep( 250000 );
			}
			$out[ $qid ] = array(
				'file'        => $qid . '.jpg',
				'credit'      => $i['credit'],
				'license'     => $i['license'],
				'license_url' => esc_url_raw( $i['license_url'] ),
				'page'        => esc_url_raw( $i['page'] ),
			);
		}
		return $out;
	}

	/**
	 * Kayıtlı profillerin yalnızca Transfermarkt kimliğini tamamlar (hızlı; ad araması yapmaz).
	 *
	 * @return int Güncellenen satır.
	 */
	public static function fill_tm(): int {
		global $wpdb;
		$table = $wpdb->prefix . 'sl_player_profiles';
		$qids  = $wpdb->get_col( "SELECT DISTINCT qid FROM {$table} WHERE qid <> ''" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n     = 0;
		foreach ( array_chunk( $qids, 80 ) as $chunk ) {
			$values = implode( ' ', array_map( static fn( $q ) => 'wd:' . preg_replace( '/[^Q0-9]/', '', $q ), $chunk ) );
			foreach ( self::sparql( 'SELECT ?p ?tm WHERE { VALUES ?p { ' . $values . ' } ?p wdt:P2446 ?tm . }' ) as $r ) {
				if ( preg_match( '/^\d{1,12}$/', $r['tm'] ) ) {
					$n += (int) $wpdb->update( $table, array( 'tm_id' => $r['tm'] ), array( 'qid' => substr( strrchr( $r['p'], '/' ), 1 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
			}
		}
		return $n;
	}
}
