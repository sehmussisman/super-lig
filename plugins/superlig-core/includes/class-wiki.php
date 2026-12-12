<?php
/**
 * Wikipedia / Wikidata içe aktarma: teknik direktör, başkan, tarihçe özeti, kupa sayıları ve yılları,
 * sezon transferleri.
 *
 * - Sadece WP-CLI ("wp superlig wiki"), yöneticinin düğmesi ve haftalık WP-Cron çalıştırır. Sayfa açılışında ASLA.
 * - Her değer kaynağıyla (sayfa adresi + tarih) saklanır; metinler CC BY-SA 4.0 atfıyla gösterilir.
 * - Bir adım hata verirse o adımın eski verisi korunur, diğer adımlar sürer.
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wikipedia içe aktarıcı.
 */
class Superlig_Wiki {

	/** Kimliksiz, genel istemci adı (kişisel bilgi yok). */
	const UA = 'SuperligAtlasi/0.2 (WordPress; egitim projesi)';

	/** Haftalık cron kancası. */
	const HOOK = 'superlig_wiki_weekly';

	/** Durum kaydı seçeneği. */
	const LOG = 'sl_wiki_log';

	/**
	 * Türkçe transfer sayfasında kendi bölümü boş olan kulüplerin sağlayıcı kimlikleri (kadro karşılaştırması için).
	 */
	const EMPTY_SECTIONS = 'sl_wiki_empty_transfer_sections';

	/**
	 * Kadro karşılaştırmasında kullanılan sürüm farkı adresleri (atıf için).
	 */
	const SQUAD_DIFFS = 'sl_wiki_squad_diffs';

	/**
	 * Kancalar.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action(
			'init',
			static function () {
				if ( ! wp_next_scheduled( self::HOOK ) ) {
					wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::HOOK );
				}
			},
			31
		);
	}

	/**
	 * Tüm adımları çalıştırır.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function run(): array {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$done   = array();
		$errors = array();
		$steps  = array(
			'baglantilar' => 'sitelinks',
			'bilgi_kutusu' => 'infobox',
			'tarihce'     => 'history',
			'kupalar'     => 'honours',
			'transferler' => 'transfers',
			'transferler_en' => 'transfers_en',
			'kadro_karsilastirma' => 'transfers_squad',
		);
		foreach ( $steps as $label => $method ) {
			try {
				$done[] = $label . ': ' . self::$method();
			} catch ( Throwable $e ) {
				// Yalnızca adım adı ve kısa neden (URL yok).
				$errors[] = $label . ': ' . ( $e instanceof Superlig_Provider_Exception ? $e->getMessage() : 'hata' );
			}
		}
		$log                 = (array) get_option( self::LOG, array() );
		$log['last_run']     = gmdate( 'c' );
		$log['errors']       = $errors;
		if ( ! $errors ) {
			$log['last_success'] = gmdate( 'c' );
		}
		update_option( self::LOG, $log, false );
		if ( class_exists( 'Superlig_REST' ) ) {
			Superlig_REST::flush_cache();
		}
		return array(
			'ok'      => ! $errors,
			'message' => implode( ' · ', array_merge( $done, $errors ) ),
		);
	}

	/* ===================== HTTP ===================== */

	/**
	 * MediaWiki API isteği.
	 *
	 * @param string               $host   tr.wikipedia.org | en.wikipedia.org | www.wikidata.org.
	 * @param array<string,string> $params Parametreler.
	 * @return array<string,mixed>
	 * @throws Superlig_Provider_Exception Ağ veya biçim hatasında.
	 */
	public static function api( string $host, array $params ): array {
		$allowed = array( 'tr.wikipedia.org', 'en.wikipedia.org', 'www.wikidata.org' );
		if ( ! in_array( $host, $allowed, true ) ) {
			throw new Superlig_Provider_Exception( 'wiki', 0, 'izinsiz sunucu' );
		}
		$params['format']        = 'json';
		$params['formatversion'] = '2';
		$url                     = 'https://' . $host . '/w/api.php?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		// Hız sınırı (429) veya geçici hata: Retry-After kadar bekleyip en fazla 4 kez dene.
		for ( $try = 0; $try < 4; $try++ ) {
			$res = wp_remote_get(
				$url,
				array(
					'timeout'    => 20,
					'user-agent' => self::UA,
				)
			);
			$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
			if ( 429 !== $code && $code < 500 && 0 !== $code ) {
				break;
			}
			$wait = is_wp_error( $res ) ? 2 : (int) wp_remote_retrieve_header( $res, 'retry-after' );
			sleep( min( 15, max( 2, $wait, 2 ** ( $try + 1 ) ) ) );
		}
		if ( is_wp_error( $res ) ) {
			throw new Superlig_Provider_Exception( 'wiki', 0, 'bağlantı hatası' );
		}
		if ( 200 !== $code ) {
			throw new Superlig_Provider_Exception( 'wiki', $code, 'HTTP ' . $code );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) || isset( $data['error'] ) ) {
			throw new Superlig_Provider_Exception( 'wiki', $code, 'geçersiz yanıt' );
		}
		usleep( 800000 ); // Nazik olalım (Wikipedia hız sınırı).
		return $data;
	}

	/**
	 * Sayfaların wikitext'i (redirect çözülmüş). Anahtar: istenen başlık.
	 *
	 * @param string   $host   Sunucu.
	 * @param string[] $titles Başlıklar.
	 * @return array<string,array{title:string,text:string}>
	 */
	private static function wikitext( string $host, array $titles ): array {
		$out = array();
		foreach ( array_chunk( array_values( array_unique( $titles ) ), 20 ) as $chunk ) {
			$data = self::api(
				$host,
				array(
					'action'    => 'query',
					'prop'      => 'revisions',
					'rvprop'    => 'content',
					'rvslots'   => 'main',
					'redirects' => '1',
					'titles'    => implode( '|', $chunk ),
				)
			);
			$map = self::title_map( $data['query'] ?? array(), $chunk );
			foreach ( (array) ( $data['query']['pages'] ?? array() ) as $page ) {
				if ( ! empty( $page['missing'] ) || empty( $page['revisions'][0]['slots']['main']['content'] ) ) {
					continue;
				}
				foreach ( $map[ $page['title'] ] ?? array( $page['title'] ) as $asked ) {
					$out[ $asked ] = array(
						'title' => $page['title'],
						'text'  => (string) $page['revisions'][0]['slots']['main']['content'],
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Son başlık → istenen başlıklar (normalize + redirect zinciri).
	 *
	 * @param array<string,mixed> $query  API "query" bloğu.
	 * @param string[]            $asked  İstenen başlıklar.
	 * @return array<string,string[]>
	 */
	private static function title_map( array $query, array $asked ): array {
		$step = array();
		foreach ( array_merge( (array) ( $query['normalized'] ?? array() ), (array) ( $query['redirects'] ?? array() ) ) as $r ) {
			$step[ $r['from'] ] = $r['to'];
		}
		$map = array();
		foreach ( $asked as $a ) {
			$t     = $a;
			$guard = 0;
			while ( isset( $step[ $t ] ) && $guard++ < 5 ) {
				$t = $step[ $t ];
			}
			$map[ $t ][] = $a;
		}
		return $map;
	}

	/**
	 * Başlıkları kanonik hale getirir (redirect çözümü). İstenen → kanonik.
	 *
	 * @param string   $host   Sunucu.
	 * @param string[] $titles Başlıklar.
	 * @return array<string,string>
	 */
	private static function canonical( string $host, array $titles ): array {
		$out = array();
		foreach ( array_chunk( array_values( array_unique( array_filter( $titles ) ) ), 50 ) as $chunk ) {
			$data = self::api(
				$host,
				array(
					'action'    => 'query',
					'redirects' => '1',
					'titles'    => implode( '|', $chunk ),
				)
			);
			foreach ( self::title_map( $data['query'] ?? array(), $chunk ) as $final => $asked ) {
				foreach ( $asked as $a ) {
					$out[ $a ] = $final;
				}
			}
		}
		return $out;
	}

	/* ===================== Wikitext temizleme ===================== */

	/**
	 * Wikitext → düz metin (kaynakça, şablon, bağlantı, biçim temizliği).
	 *
	 * @param string $s Wikitext.
	 * @return string
	 */
	public static function clean( string $s ): string {
		$s = preg_replace( '#<ref[^>]*/>#is', '', $s );
		$s = preg_replace( '#<ref[^>]*>.*?</ref>#is', '', $s );
		$s = preg_replace( '#<!--.*?-->#s', '', $s );
		$s = preg_replace( '#<sup[^>]*>.*?</sup>#is', '', $s );
		// İç içe şablonları içten dışa sil.
		$guard = 0;
		while ( preg_match( '/\{\{[^{}]*\}\}/', $s ) && $guard++ < 10 ) {
			$s = preg_replace( '/\{\{[^{}]*\}\}/', '', $s );
		}
		$s = preg_replace( '/\[\[(?:[^\]|]*\|)?([^\]]*)\]\]/', '$1', $s );
		$s = preg_replace( "/'{2,}/", '', $s );
		$s = wp_strip_all_tags( (string) $s );
		$s = html_entity_decode( $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $s ) );
	}

	/**
	 * Hücredeki ilk [[bağlantı]] hedefi.
	 *
	 * @param string $s Wikitext.
	 * @return string
	 */
	private static function first_link( string $s ): string {
		$s = preg_replace( '/\{\{flag[^{}]*\}\}/i', '', $s );
		return preg_match( '/\[\[([^\]|#]+)/', $s, $m ) ? trim( str_replace( '_', ' ', $m[1] ) ) : '';
	}

	/**
	 * Kulüp adı → karşılaştırma anahtarı: küçük harf, Türkçe harfler sadeleşir, kulüp ekleri atılır.
	 * "Amed SFK", "Amedspor", "Amed Sportif Faaliyetler" → "amed". Yalnızca BAĞLANTISIZ düz metin için
	 * yedek olarak kullanılır (bağlantılar zaten yönlendirme çözümüyle eşleşir).
	 *
	 * @param string $name Ad.
	 * @return string
	 */
	public static function club_key( string $name ): string {
		$s = mb_strtolower( preg_replace( '/\s*\(.*?\)/u', '', $name ), 'UTF-8' );
		$s = strtr( $s, array( 'ı' => 'i', 'i̇' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c', 'â' => 'a', 'î' => 'i', 'û' => 'u' ) );
		$s = preg_replace( '/\b(sportif faaliyetler|spor kulubu|futbol kulubu|futbol takimi|a\.?s\.?|s\.?f\.?k\.?|j\.?k\.?|f\.?k\.?|s\.?k\.?)(?=\s|$)/u', ' ', $s );
		$s = preg_replace( '/[^a-z0-9]+/', '', (string) $s );
		return (string) preg_replace( '/spor$/', '', $s );
	}

	/**
	 * Bir wikitable'ı satır/hücre dizisine çevirir. Başlık satırları atlanır.
	 *
	 * @param string $text  Sayfa wikitext'i.
	 * @param string $after Tablo bu metinden SONRAKİ ilk tablo.
	 * @param bool   $all   true ise o noktadan sonraki tüm tablolar.
	 * @return array<int,string[]>
	 */
	private static function table( string $text, string $after, bool $all = false ): array {
		$pos = '' === $after ? 0 : strpos( $text, $after );
		if ( false === $pos ) {
			return array();
		}
		$rows = array();
		while ( false !== ( $start = strpos( $text, '{|', $pos ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			$end = strpos( $text, "\n|}", $start );
			if ( false === $end ) {
				break;
			}
			$body = substr( $text, $start, $end - $start );
			foreach ( preg_split( '/\n\|-[^\n]*/', $body ) as $chunk ) {
				$cells = array();
				foreach ( explode( "\n", $chunk ) as $line ) {
					if ( '' === $line || str_starts_with( $line, '{|' ) || str_starts_with( $line, '|+' ) ) {
						continue;
					}
					if ( str_starts_with( $line, '!' ) ) {
						continue 2; // Başlık satırı.
					}
					if ( str_starts_with( $line, '|' ) ) {
						foreach ( explode( '||', substr( $line, 1 ) ) as $part ) {
							$cells[] = self::strip_attr( $part );
						}
					} elseif ( $cells ) {
						$cells[ count( $cells ) - 1 ] .= "\n" . $line;
					}
				}
				if ( $cells ) {
					$rows[] = $cells;
				}
			}
			if ( ! $all ) {
				break;
			}
			$pos = $end + 3;
		}
		return $rows;
	}

	/**
	 * Hücre başındaki öznitelikleri (align=center | …) atar.
	 *
	 * @param string $cell Hücre.
	 * @return string
	 */
	private static function strip_attr( string $cell ): string {
		if ( preg_match( '/^\s*(?:scope|align|style|class|rowspan|colspan|data-sort-value|width|bgcolor)\s*=[^|\[\]{}]*\|(?!\|)(.*)$/s', $cell, $m ) ) {
			return $m[1];
		}
		return $cell;
	}

	/* ===================== Kulüp eşleştirme ===================== */

	/**
	 * Kulüpler: post ID → [wikidata, enwiki, trwiki].
	 *
	 * @return array<int,array{qid:string,en:string,tr:string,api:string}>
	 */
	private static function clubs(): array {
		$out = array();
		foreach ( get_posts( array( 'post_type' => 'takim', 'post_status' => 'publish', 'posts_per_page' => 100 ) ) as $p ) {
			$out[ $p->ID ] = array(
				'qid' => (string) get_post_meta( $p->ID, 'wikidata', true ),
				'en'  => (string) get_post_meta( $p->ID, 'enwiki', true ),
				'tr'  => (string) get_post_meta( $p->ID, 'trwiki', true ),
				'api' => (string) get_post_meta( $p->ID, 'api_team_id', true ),
			);
		}
		return $out;
	}

	/**
	 * Adım 1: Wikidata'dan enwiki / trwiki sayfa adları.
	 *
	 * @return string
	 */
	private static function sitelinks(): string {
		$clubs = array_filter( self::clubs(), static fn( $c ) => preg_match( '/^Q\d+$/', $c['qid'] ) );
		$qids  = array_column( $clubs, 'qid' );
		$n     = 0;
		foreach ( array_chunk( $qids, 40 ) as $chunk ) {
			$data = self::api(
				'www.wikidata.org',
				array(
					'action'     => 'wbgetentities',
					'ids'        => implode( '|', $chunk ),
					'props'      => 'sitelinks',
					'sitefilter' => 'enwiki|trwiki',
				)
			);
			foreach ( $clubs as $post_id => $c ) {
				$e = $data['entities'][ $c['qid'] ]['sitelinks'] ?? null;
				if ( ! $e ) {
					continue;
				}
				if ( ! empty( $e['enwiki']['title'] ) ) {
					update_post_meta( $post_id, 'enwiki', sanitize_text_field( $e['enwiki']['title'] ) );
				}
				if ( ! empty( $e['trwiki']['title'] ) ) {
					update_post_meta( $post_id, 'trwiki', sanitize_text_field( $e['trwiki']['title'] ) );
				}
				++$n;
			}
		}
		return $n . ' kulüp';
	}

	/**
	 * Adım 2: İngilizce bilgi kutusundan teknik direktör ve başkan.
	 *
	 * @return string
	 */
	private static function infobox(): string {
		$clubs = array_filter( self::clubs(), static fn( $c ) => '' !== $c['en'] );
		$pages = self::wikitext( 'en.wikipedia.org', array_column( $clubs, 'en' ) );
		$today  = wp_date( 'Y-m-d' );
		$n      = 0;
		$images = array();
		foreach ( $clubs as $post_id => $c ) {
			$text = $pages[ $c['en'] ]['text'] ?? '';
			if ( '' === $text ) {
				continue;
			}
			$fields = array(
				'teknik_direktor' => array( 'manager', 'head coach', 'headcoach', 'coach' ),
				'baskan'          => array( 'chairman', 'president', 'owner' ),
			);
			if ( preg_match( '/^\|\s*(?:image|logo)\s*=\s*(?:\[\[)?(?:File:|Image:)?([^|\]\n<]+\.(?:svg|png))/mi', $text, $im ) ) {
				$images[ $post_id ] = 'File:' . trim( $im[1] );
			}
			foreach ( $fields as $meta => $keys ) {
				foreach ( $keys as $k ) {
					if ( preg_match( '/^\|[ 	]*' . preg_quote( $k, '/' ) . '[ 	]*=[ 	]*(.+)$/mi', $text, $m ) ) {
						$val = self::clean( $m[1] );
						$val = trim( preg_replace( '/\s*\((?:interim|caretaker)\)\s*/i', ' (geçici)', $val ) );
						if ( '' !== $val && mb_strlen( $val ) < 80 ) {
							update_post_meta( $post_id, $meta, sanitize_text_field( $val ) );
							update_post_meta( $post_id, $meta . '_kaynak', esc_url_raw( 'https://en.wikipedia.org/wiki/' . rawurlencode( str_replace( ' ', '_', $pages[ $c['en'] ]['title'] ) ) ) . '|' . $today );
							if ( 'teknik_direktor' === $meta ) {
								++$n;
							}
						}
						break;
					}
				}
			}
		}
		$logos = self::logos( $images );
		return $n . ' teknik direktör, ' . $logos . ' arma';
	}

	/**
	 * Armaları Wikimedia'dan bir kez indirip uploads/superlig/logos/{post_id}.png olarak saklar.
	 * Ziyaretçi Wikimedia'ya gitmez. Yalnızca https + upload.wikimedia.org, PNG doğrulaması, en fazla 2 MB.
	 *
	 * @param array<int,string> $images Post ID → "File:…" başlığı.
	 * @return int
	 */
	private static function logos( array $images ): int {
		if ( ! $images ) {
			return 0;
		}
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'superlig/logos/';
		if ( ! wp_mkdir_p( $dir ) ) {
			return 0;
		}
		$info = array();
		foreach ( array_chunk( array_values( array_unique( $images ) ), 20 ) as $chunk ) {
			$data = self::api(
				'en.wikipedia.org',
				array(
					'action'      => 'query',
					'prop'        => 'imageinfo',
					'iiprop'      => 'url',
					'iiurlwidth'  => '256',
					'redirects'   => '1',
					'titles'      => implode( '|', $chunk ),
				)
			);
			$map = self::title_map( $data['query'] ?? array(), $chunk );
			foreach ( (array) ( $data['query']['pages'] ?? array() ) as $page ) {
				$ii = $page['imageinfo'][0] ?? null;
				if ( ! $ii ) {
					continue;
				}
				foreach ( $map[ $page['title'] ] ?? array( $page['title'] ) as $asked ) {
					$info[ $asked ] = array( (string) ( $ii['thumburl'] ?? $ii['url'] ?? '' ), (string) ( $ii['descriptionurl'] ?? '' ) );
				}
			}
		}
		$n = 0;
		foreach ( $images as $post_id => $file ) {
			[ $url, $desc ] = $info[ $file ] ?? array( '', '' );
			if ( ! str_starts_with( $url, 'https://' ) || ! in_array( wp_parse_url( $url, PHP_URL_HOST ), array( 'upload.wikimedia.org', 'thumb.wikimedia.org' ), true ) ) {
				continue;
			}
			$res = wp_remote_get( $url, array( 'timeout' => 20, 'user-agent' => self::UA, 'limit_response_size' => 2097152 ) );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				continue; // Eski dosya korunur.
			}
			$body = (string) wp_remote_retrieve_body( $res );
			$img  = @getimagesizefromstring( $body ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $img || IMAGETYPE_PNG !== $img[2] ) {
				continue;
			}
			file_put_contents( $dir . (int) $post_id . '.png', $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			update_post_meta( $post_id, 'arma_kaynak', esc_url_raw( $desc ) );
			update_post_meta( $post_id, 'arma_surum', (string) time() );
			++$n;
			usleep( 300000 );
		}
		return $n;
	}

	/**
	 * Adım 3: Türkçe Wikipedia giriş bölümü (tarihçe özeti). Türkçe sayfa yoksa İngilizce.
	 *
	 * @return string
	 */
	private static function history(): string {
		$n = 0;
		foreach ( array( 'tr' => 'tr.wikipedia.org', 'en' => 'en.wikipedia.org' ) as $lang => $host ) {
			$clubs = array_filter(
				self::clubs(),
				static fn( $c ) => '' !== $c[ $lang ] && ( 'tr' === $lang || '' === $c['tr'] )
			);
			if ( ! $clubs ) {
				continue;
			}
			foreach ( array_chunk( $clubs, 15, true ) as $chunk ) {
				$titles = array_column( $chunk, $lang );
				$data   = self::api(
					$host,
					array(
						'action'      => 'query',
						'prop'        => 'extracts',
						'exintro'     => '1',
						'explaintext' => '1',
						'exlimit'     => 'max',
						'redirects'   => '1',
						'titles'      => implode( '|', $titles ),
					)
				);
				$map   = self::title_map( $data['query'] ?? array(), $titles );
				$texts = array();
				foreach ( (array) ( $data['query']['pages'] ?? array() ) as $page ) {
					foreach ( $map[ $page['title'] ] ?? array( $page['title'] ) as $asked ) {
						$texts[ $asked ] = array( $page['title'], (string) ( $page['extract'] ?? '' ) );
					}
				}
				foreach ( $chunk as $post_id => $c ) {
					[ $title, $extract ] = $texts[ $c[ $lang ] ] ?? array( '', '' );
					$extract             = trim( (string) $extract );
					if ( mb_strlen( $extract ) < 80 ) {
						continue;
					}
					update_post_meta( $post_id, 'tarihce', sanitize_textarea_field( $extract ) );
					update_post_meta( $post_id, 'tarihce_dil', $lang );
					update_post_meta( $post_id, 'tarihce_kaynak', esc_url_raw( 'https://' . $host . '/wiki/' . rawurlencode( str_replace( ' ', '_', $title ) ) ) . '|' . wp_date( 'Y-m-d' ) );
					++$n;
				}
			}
		}
		return $n . ' tarihçe';
	}

	/**
	 * Adım 4: Lig, kupa ve süper kupa sayıları + yılları (Wikipedia kulüp performans tabloları).
	 *
	 * @return string
	 */
	private static function honours(): string {
		$sources = array(
			'lig'        => array( 'List of Turkish football champions', '===Performance since 1959===', 3 ),
			'kupa'       => array( 'Turkish Cup', '== Performance by club ==', 5 ),
			'super_kupa' => array( 'Turkish Super Cup', '==Performances==', 4 ),
		);
		$metas = array(
			'lig'        => 'lig_sampiyonlugu',
			'kupa'       => 'kupa_sampiyonlugu',
			'super_kupa' => 'super_kupa',
		);
		$pages = self::wikitext( 'en.wikipedia.org', array_column( $sources, 0 ) );
		$clubs = array_filter( self::clubs(), static fn( $c ) => '' !== $c['en'] );
		$canon = self::canonical( 'en.wikipedia.org', array_column( $clubs, 'en' ) );
		$total = 0;
		foreach ( $sources as $key => [ $page, $marker, $years_col ] ) {
			$text = $pages[ $page ]['text'] ?? '';
			$rows = '' !== $text ? self::table( $text, $marker ) : array();
			if ( count( $rows ) < 3 ) {
				throw new Superlig_Provider_Exception( 'wiki', 200, $key . ' tablosu okunamadı' );
			}
			$found = array();
			foreach ( $rows as $cells ) {
				$link = self::first_link( $cells[0] ?? '' );
				if ( '' === $link || ! isset( $cells[1] ) ) {
					continue;
				}
				$wins  = preg_match( '/\d+/', self::strip_attr( $cells[1] ), $m ) ? (int) $m[0] : 0;
				$years = array();
				if ( isset( $cells[ $years_col ] ) && preg_match_all( '/\b(?:19|20)\d{2}\b/', self::clean( $cells[ $years_col ] ), $ym ) ) {
					$years = array_values( array_unique( $ym[0] ) );
				}
				$found[ $link ] = array( $wins, $years );
			}
			$found_canon = self::canonical( 'en.wikipedia.org', array_keys( $found ) );
			$by_canon    = array();
			foreach ( $found as $link => $v ) {
				$by_canon[ $found_canon[ $link ] ?? $link ] = $v;
			}
			$src = esc_url_raw( 'https://en.wikipedia.org/wiki/' . rawurlencode( str_replace( ' ', '_', $page ) ) ) . '|' . wp_date( 'Y-m-d' );
			foreach ( $clubs as $post_id => $c ) {
				[ $wins, $years ] = $by_canon[ $canon[ $c['en'] ] ?? $c['en'] ] ?? array( 0, array() );
				update_post_meta( $post_id, $metas[ $key ], (string) $wins );
				update_post_meta( $post_id, $metas[ $key ] . '_yillari', implode( ',', $years ) );
				update_post_meta( $post_id, $metas[ $key ] . '_kaynak', $src );
				$total += $wins;
			}
		}
		return $total . ' kupa';
	}

	/**
	 * Adım 5: Sezon transferleri + TFF harcama limitleri
	 * (Türkçe Wikipedia "{sezon} Süper Lig transferleri": kulüp başına Gelenler / Gidenler tabloları).
	 *
	 * @return string
	 */
	private static function transfers(): string {
		global $wpdb;
		$title = superlig_active_season() . ' Süper Lig transferleri';
		$pages = self::wikitext( 'tr.wikipedia.org', array( $title ) );
		$text  = $pages[ $title ]['text'] ?? '';
		if ( '' === $text ) {
			throw new Superlig_Provider_Exception( 'wiki', 200, 'transfer sayfası yok' );
		}
		$src = 'https://tr.wikipedia.org/wiki/' . rawurlencode( str_replace( ' ', '_', $pages[ $title ]['title'] ) );

		// Bizim kulüpler: kanonik trwiki başlığı → [post_id, api].
		$clubs = array_filter( self::clubs(), static fn( $c ) => '' !== $c['tr'] );
		$canon = self::canonical( 'tr.wikipedia.org', array_column( $clubs, 'tr' ) );
		$ours  = array();
		foreach ( $clubs as $post_id => $c ) {
			$ours[ $canon[ $c['tr'] ] ?? $c['tr'] ] = array( $post_id, $c['api'] );
		}

		// Bölümler: "== [[Kulüp|Ad]] ==".
		$sections = array();
		$parts = preg_split( '/^==\s*(\[\[[^\]]+\]\])\s*==\s*$/m', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		$rows  = array();
		$links = array();
		for ( $k = 1; $k + 1 < count( $parts ); $k += 2 ) { // phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall
			$club = self::first_link( $parts[ $k ] );
			$sections[] = $club;
			$links[]    = $club;
			$body = preg_replace( '/<!--.*?-->/s', '', $parts[ $k + 1 ] );
			preg_match_all( '/\{\|.*?\n\|\}/s', $body, $tables );
			foreach ( $tables[0] as $tbl ) {
				$dir = str_contains( $tbl, '!Gelenler' ) ? 'gelen' : ( str_contains( $tbl, '!Gidenler' ) ? 'giden' : '' );
				if ( '' === $dir ) {
					continue;
				}
				foreach ( preg_split( '/\n\|-[^\n]*/', $tbl ) as $chunk ) {
					$cells = array();
					foreach ( explode( "\n", $chunk ) as $line ) {
						if ( str_starts_with( $line, '!' ) || str_starts_with( $line, '{|' ) ) {
							continue 2;
						}
						if ( str_starts_with( $line, '|' ) ) {
							foreach ( explode( '||', substr( $line, 1 ) ) as $part ) {
								$cells[] = self::strip_attr( $part );
							}
						} elseif ( $cells ) {
							$cells[ count( $cells ) - 1 ] .= "\n" . $line;
						}
					}
					if ( count( $cells ) < 3 ) {
						continue;
					}
					$player = self::clean( $cells[0] );
					if ( '' === $player ) {
						continue;
					}
					$other   = self::first_link( $cells[2] );
					$rows[]  = array(
						'club'  => $club,
						'dir'   => $dir,
						'player' => $player,
						'nat'   => preg_match( '/\{\{bayraksimge\|([A-Z]{3})/', $cells[0], $nm ) ? $nm[1] : '',
						'fee'   => self::clean( $cells[1] ),
						'other' => $other,
						'oname' => self::clean( $cells[2] ),
					);
					$links[] = $club;
					$links[] = $other;
				}
			}
		}
		if ( count( $rows ) < 50 ) {
			throw new Superlig_Provider_Exception( 'wiki', 200, 'transfer tablosu okunamadı' );
		}
		$lc = self::canonical( 'tr.wikipedia.org', $links );

		// Kendi bölümü boş olan kulüpler (adım 7 bunlar için kadro karşılaştırması yapar).
		$filled = array_flip( array_column( $rows, 'club' ) );
		$empty  = array();
		foreach ( $sections as $sec ) {
			if ( ! isset( $filled[ $sec ] ) ) {
				$empty[] = ( $ours[ $lc[ $sec ] ?? $sec ] ?? array( 0, '' ) )[1];
			}
		}
		update_option( self::EMPTY_SECTIONS, array_values( array_filter( $empty ) ), false );

		$table = $wpdb->prefix . 'sl_transfers';
		$now   = current_time( 'mysql', true );
		$names = array();
		$alias = array();
		foreach ( $clubs as $post_id => $c ) {
			$names[ $c['api'] ] = get_the_title( $post_id );
			foreach ( array( get_the_title( $post_id ), $c['tr'] ) as $nm ) {
				if ( '' !== self::club_key( $nm ) ) {
					$alias[ self::club_key( $nm ) ] = array( $post_id, $c['api'] );
				}
			}
		}
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// Bu kaynaktan gelen eski satırları yenileriyle değiştir (elle girilenlere dokunma).
		$wpdb->query( "DELETE FROM {$table} WHERE provider IN ('wikipedia','wikipedia_tr') AND is_manual = 0" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n = 0;
		foreach ( $rows as $r ) {
			[ , $club_api ] = $ours[ $lc[ $r['club'] ] ?? $r['club'] ] ?? array( 0, '' );
			if ( '' === $club_api ) {
				continue;
			}
			[ , $other_api ] = $ours[ $lc[ $r['other'] ] ?? $r['other'] ] ?? ( '' === $r['other'] ? ( $alias[ self::club_key( $r['oname'] ) ] ?? array( 0, '' ) ) : array( 0, '' ) );
			$in       = 'gelen' === $r['dir'] ? $club_api : $other_api;
			$out      = 'gelen' === $r['dir'] ? $other_api : $club_api;
			$in_name  = '' !== $in ? ( $names[ $in ] ?? '' ) : $r['oname'];
			$out_name = '' !== $out ? ( $names[ $out ] ?? '' ) : $r['oname'];
			[ $type, $fee ] = self::fee_tr( $r['fee'] );
			$key            = sha1( $r['player'] . '|' . $in_name . '|' . $out_name );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (provider, transfer_key, player_id, player_name, player_nat, transfer_date, team_in, team_out, team_in_name, team_out_name, type, fee, fee_currency, fee_text, fee_source, season, is_manual, updated_at)
					VALUES ('wikipedia_tr', %s, '', %s, %s, NULL, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, 0, %s)
					ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$key,
					mb_substr( $r['player'], 0, 191 ),
					$r['nat'],
					$in,
					$out,
					mb_substr( $in_name, 0, 191 ),
					mb_substr( $out_name, 0, 191 ),
					$type,
					$fee,
					null === $fee ? '' : 'EUR',
					mb_substr( $r['fee'], 0, 64 ),
					mb_substr( $src, 0, 191 ),
					superlig_active_season(),
					$now
				)
			);
			++$n;
		}
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// TFF harcama limitleri (sayfanın başındaki ilk tablo).
		$limits = 0;
		foreach ( self::table( $text, '' ) as $cells ) {
			$link = self::first_link( $cells[0] ?? '' );
			$val  = preg_replace( '/\D/', '', self::clean( $cells[1] ?? '' ) );
			[ $post_id ] = $ours[ $lc[ $link ] ?? ( self::canonical( 'tr.wikipedia.org', array( $link ) )[ $link ] ?? $link ) ] ?? array( 0 );
			if ( $post_id && strlen( $val ) > 6 ) {
				update_post_meta( $post_id, 'harcama_limiti', $val );
				update_post_meta( $post_id, 'harcama_limiti_kaynak', esc_url_raw( $src ) . '|' . wp_date( 'Y-m-d' ) );
				++$limits;
			}
		}
		return $n . ' transfer, ' . $limits . ' harcama limiti';
	}

	/**
	 * Adım 6: İkinci transfer kaynağı — İngilizce Wikipedia "List of Turkish football transfers summer {yıl}"
	 * (ve varsa "winter {sezon}"). Yalnızca Türkçe sayfada OLMAYAN transferler eklenir
	 * (aynı oyuncu + aynı Süper Lig kulübü Türkçe kaynakta varsa atlanır). Elle girilen satırlara dokunulmaz.
	 *
	 * @return string
	 * @throws Superlig_Provider_Exception Sayfa yoksa veya tablo okunamazsa (eski satırlar korunur).
	 */
	private static function transfers_en(): string {
		global $wpdb;
		$season = superlig_active_season();
		$year   = (int) substr( $season, 0, 4 );
		$titles = array(
			'List of Turkish football transfers summer ' . $year,
			'List of Turkish football transfers winter ' . $year . '–' . substr( (string) ( $year + 1 ), -2 ),
		);
		$pages  = self::wikitext( 'en.wikipedia.org', $titles );

		// Bizim kulüpler: kanonik enwiki başlığı → [post_id, api]; ayrıca ad anahtarı yedeği.
		$clubs = array_filter( self::clubs(), static fn( $c ) => '' !== $c['en'] );
		$canon = self::canonical( 'en.wikipedia.org', array_column( $clubs, 'en' ) );
		$ours  = array();
		$alias = array();
		$names = array();
		foreach ( $clubs as $post_id => $c ) {
			$ours[ $canon[ $c['en'] ] ?? $c['en'] ] = array( $post_id, $c['api'] );
			$names[ $c['api'] ]                     = get_the_title( $post_id );
			foreach ( array( get_the_title( $post_id ), $c['en'] ) as $nm ) {
				if ( '' !== self::club_key( $nm ) ) {
					$alias[ self::club_key( $nm ) ] = array( $post_id, $c['api'] );
				}
			}
		}

		$rows    = array();
		$links   = array();
		$srcs    = array();
		$outside = 0;
		$parsed  = 0;
		$from    = strtotime( $year . '-06-01 00:00 UTC' );
		$until   = strtotime( ( $year + 1 ) . '-05-31 23:59 UTC' );
		foreach ( $titles as $title ) {
			$text = $pages[ $title ]['text'] ?? '';
			if ( '' === $text ) {
				continue;
			}
			$src = 'https://en.wikipedia.org/wiki/' . rawurlencode( str_replace( ' ', '_', $pages[ $title ]['title'] ) );
			$text = preg_replace( '/<!--.*?-->/s', '', $text );
			preg_match_all( '/\{\|.*?\n\|\}/s', $text, $tables );
			foreach ( $tables[0] as $tbl ) {
				if ( ! preg_match( '/Moving from/i', $tbl ) ) {
					continue;
				}
				$carry_date = '';
				$carry_left = 0;
				foreach ( preg_split( '/\n\|-[^\n]*/', $tbl ) as $chunk ) {
					$cells = array();
					$raw   = array();
					foreach ( explode( "\n", $chunk ) as $line ) {
						if ( str_starts_with( $line, '!' ) || str_starts_with( $line, '{|' ) ) {
							continue 2;
						}
						if ( str_starts_with( $line, '|' ) ) {
							foreach ( explode( '||', substr( $line, 1 ) ) as $part ) {
								$raw[]   = $part;
								$cells[] = self::strip_attr( $part );
							}
						} elseif ( $cells ) {
							$cells[ count( $cells ) - 1 ] .= "\n" . $line;
						}
					}
					// Tarih hücresi "rowspan=N" ile birden çok satırı kapsar: alttaki satırlarda 4 hücre olur, tarih devralınır.
					if ( 5 <= count( $cells ) ) {
						$carry_left = preg_match( '/rowspan\s*=\s*"?(\d+)/i', $raw[0], $rs ) ? (int) $rs[1] - 1 : 0;
						$carry_date = $cells[0];
					} elseif ( 4 === count( $cells ) ) {
						array_unshift( $cells, $carry_left > 0 ? $carry_date : '' );
						$carry_left = max( 0, $carry_left - 1 );
					}
					if ( count( $cells ) < 5 ) {
						continue;
					}
					$player = self::clean( $cells[1] );
					if ( '' === $player ) {
						continue;
					}
					++$parsed;
					$date = self::clean( $cells[0] );
					$ts   = '' !== $date ? strtotime( $date . ' 12:00 UTC' ) : false;
					// Sayfada geçmiş sezondan kalan satırlar var: yalnızca bu sezonun içinde tarihli satırlar (1 Haziran – 31 Mayıs).
					if ( ! $ts || $ts < $from || $ts > $until ) {
						++$outside;
						continue;
					}
					$rows[] = array(
						'player' => $player,
						'nat'    => preg_match( '/\{\{(?:flagicon|flagg\|[a-z]+)\|([A-Z]{3})/', $cells[1], $nm ) ? $nm[1] : '',
						'date'   => gmdate( 'Y-m-d', $ts ),
						'from'   => self::first_link( $cells[2] ),
						'fname'  => self::clean( $cells[2] ),
						'to'     => self::first_link( $cells[3] ),
						'tname'  => self::clean( $cells[3] ),
						'fee'    => self::clean( $cells[4] ),
						'src'    => $src,
					);
					$links[] = self::first_link( $cells[2] );
					$links[] = self::first_link( $cells[3] );
				}
			}
			$srcs[] = $src;
		}
		if ( ! $srcs ) {
			throw new Superlig_Provider_Exception( 'wiki', 200, 'ingilizce transfer sayfası yok' );
		}
		// Makullük: tablo okunabildi mi (filtreden ÖNCE). Filtre sonrası az satır kalması hata değildir.
		if ( $parsed < 50 ) {
			throw new Superlig_Provider_Exception( 'wiki', 200, 'ingilizce transfer tablosu okunamadı' );
		}
		$lc   = self::canonical( 'en.wikipedia.org', array_values( array_filter( array_unique( $links ) ) ) );
		$club = static function ( string $link, string $text ) use ( $ours, $lc, $alias ): string {
			if ( '' !== $link ) {
				return ( $ours[ $lc[ $link ] ?? $link ] ?? array( 0, '' ) )[1];
			}
			return ( $alias[ self::club_key( $text ) ] ?? array( 0, '' ) )[1];
		};

		// Türkçe kaynakta olanlar: normalize oyuncu adı + bizim kulüp.
		$table = $wpdb->prefix . 'sl_transfers';
		$have  = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT player_name, team_in, team_out FROM {$table} WHERE season = %s AND provider <> 'wikipedia_en'", $season ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( array( $r['team_in'], $r['team_out'] ) as $api ) {
				if ( '' !== (string) $api ) {
					$have[ self::person_key( $r['player_name'] ) . '|' . $api ] = true;
				}
			}
		}

		$now  = current_time( 'mysql', true );
		$n    = 0;
		$skip = 0;
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$table} WHERE provider = 'wikipedia_en' AND is_manual = 0" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $rows as $r ) {
			$in  = $club( $r['to'], $r['tname'] );
			$out = $club( $r['from'], $r['fname'] );
			if ( '' === $in && '' === $out ) {
				continue; // Süper Lig kulübü yok (eşleşmeyen satır).
			}
			$pk = self::person_key( $r['player'] );
			if ( ( '' !== $in && isset( $have[ $pk . '|' . $in ] ) ) || ( '' !== $out && isset( $have[ $pk . '|' . $out ] ) ) ) {
				++$skip;
				continue;
			}
			$in_name        = '' !== $in ? ( $names[ $in ] ?? '' ) : $r['tname'];
			$out_name       = '' !== $out ? ( $names[ $out ] ?? '' ) : $r['fname'];
			[ $type, $fee ] = self::fee_en( $r['fee'] );
			// Tarih yoksa gerçek NULL (prepare null'ı boş metne çevirirdi). Değer gmdate('Y-m-d') çıktısı, yine de hazırlanır.
			$date_sql = null === $r['date'] ? 'NULL' : $wpdb->prepare( '%s', $r['date'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (provider, transfer_key, player_id, player_name, player_nat, transfer_date, team_in, team_out, team_in_name, team_out_name, type, fee, fee_currency, fee_text, fee_source, season, is_manual, updated_at)
					VALUES ('wikipedia_en', %s, '', %s, %s, " . $date_sql . ", %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, 0, %s)
					ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					sha1( 'en|' . $r['player'] . '|' . $in_name . '|' . $out_name ),
					mb_substr( $r['player'], 0, 191 ),
					$r['nat'],
					$in,
					$out,
					mb_substr( $in_name, 0, 191 ),
					mb_substr( $out_name, 0, 191 ),
					$type,
					$fee,
					null === $fee ? '' : 'EUR',
					mb_substr( $r['fee'], 0, 64 ),
					mb_substr( $r['src'], 0, 191 ),
					$season,
					$now
				)
			);
			$have[ $pk . '|' . ( '' !== $in ? $in : $out ) ] = true;
			++$n;
		}
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $n . ' ek transfer (' . $skip . ' tanesi Türkçe kaynakta zaten vardı, ' . $outside . ' satır tarihsiz veya sezon dışı)';
	}

	/**
	 * Adım 7: Türkçe transfer sayfasında kendi bölümü BOŞ olan kulüpler için kadro karşılaştırması.
	 *
	 * Kulübün Türkçe Wikipedia kadro şablonunun sezon başından önceki son sürümü (31 Mayıs) ile güncel sürümü
	 * karşılaştırılır: yeni sürümde olup eskide olmayan "katılan", eskide olup yenide olmayan "ayrılan" yazılır.
	 * Bedel ve tarih bilinmez (fee_text "Kadro karşılaştırması"); karşı kulüp yalnızca doğrulanabiliyorsa yazılır:
	 * ayrılan oyuncu şu an başka bir Süper Lig kulübünün kadrosundaysa o kulüp, katılanın Wikidata kariyerinde
	 * bu sezon başlayan dönemden önceki kulüp. Diğer kaynaklarda zaten olan oyuncu atlanır. Kaynak: iki sürümün fark adresi.
	 *
	 * @return string
	 */
	private static function transfers_squad(): string {
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 600 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Oyuncu maddeleri tek tek indirilir.
		}
		$empty  = array_filter( (array) get_option( self::EMPTY_SECTIONS, array() ) );
		$table  = $wpdb->prefix . 'sl_transfers';
		$season = superlig_active_season();
		$year   = (int) substr( $season, 0, 4 );
		$clubs  = self::clubs();
		$by_api = array();
		foreach ( $clubs as $post_id => $c ) {
			if ( '' !== $c['api'] ) {
				$by_api[ $c['api'] ] = array( $post_id, $c );
			}
		}

		// Kulüp kadrolarındaki (ESPN) oyuncular: ad anahtarı → kulüp (ayrılanın yeni kulübünü doğrulamak için).
		$now_in = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT name, team_id FROM {$wpdb->prefix}sl_players WHERE season = %s AND left_team = 0", $season ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$now_in[ self::person_key( $r['name'] ) ] = (string) $r['team_id'];
		}

		$rows       = array();
		$done       = array();
		$diffs      = array();
		$unverified = 0;
		$alias      = array();
		foreach ( $clubs as $pid => $cc ) {
			foreach ( array( get_the_title( $pid ), $cc['tr'], $cc['en'] ) as $nm ) {
				if ( '' !== self::club_key( (string) $nm ) && '' !== $cc['api'] ) {
					$alias[ self::club_key( (string) $nm ) ] = array( $pid, $cc['api'] );
				}
			}
		}
		foreach ( $empty as $api ) {
			if ( ! isset( $by_api[ $api ] ) || '' === $by_api[ $api ][1]['tr'] ) {
				continue;
			}
			[ $post_id, $c ] = $by_api[ $api ];
			// Kadro şablonunun adı kulüp maddesinden ({{… kadrosu}}); yoksa "{madde} kadrosu".
			$article  = self::wikitext( 'tr.wikipedia.org', array( $c['tr'] ) )[ $c['tr'] ]['text'] ?? '';
			$template = preg_match( '/\{\{\s*([^{}|\n]+? kadrosu)\s*[|}]/u', $article, $m ) ? trim( $m[1] ) : preg_replace( '/\s*\(.*?\)/', '', $c['tr'] ) . ' kadrosu';
			$title    = 'Şablon:' . $template;
			$old      = self::revision( $title, gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $year . '-05-31 23:59:59 UTC' ) ) );
			$new      = self::revision( $title, '' );
			if ( ! $old || ! $new || $old['id'] === $new['id'] ) {
				continue;
			}
			$a = self::squad_names( $old['text'] );
			$b = self::squad_names( $new['text'] );
			if ( count( $a ) < 11 || count( $b ) < 11 ) {
				continue; // Makul bir kadro değil: yazma.
			}
			$src_diff = 'https://tr.wikipedia.org/w/index.php?title=' . rawurlencode( str_replace( ' ', '_', $title ) ) . '&diff=' . $new['id'] . '&oldid=' . $old['id'];
			// Aday listesi (kadro farkı) → oyuncunun kendi maddesiyle doğrulama.
			$cands = array();
			foreach ( array_diff_key( $b, $a ) as $pk => $p ) {
				$cands[] = array( 'gelen', $pk, $p );
			}
			foreach ( array_diff_key( $a, $b ) as $pk => $p ) {
				$cands[] = array( 'giden', $pk, $p );
			}
			$boxes = Superlig_Infobox::from_tr_titles( array_values( array_filter( array_map( static fn( $x ) => $x[2]['link'], $cands ) ) ) );
			$keys  = array_flip( array_filter( array_map( array( __CLASS__, 'club_key' ), array( get_the_title( $post_id ), $c['tr'], $c['en'] ) ) ) );
			$is_us = static fn( array $s ): bool => isset( $keys[ self::club_key( $s['kulup'] ) ] ) || ( '' !== $s['link'] && isset( $keys[ self::club_key( $s['link'] ) ] ) );
			foreach ( $cands as [ $dir, $pk, $p ] ) {
				$box = '' !== $p['link'] ? ( $boxes[ $p['link'] ] ?? null ) : null;
				if ( ! $box ) {
					++$unverified;
					continue;
				}
				$st = $box['kulupler'];
				$v  = 'gelen' === $dir ? self::verify_in( $st, $is_us, $year ) : self::verify_out( $st, $is_us, $year, $box['durum'] );
				if ( ! $v ) {
					++$unverified;
					continue;
				}
				[ $other, $loan ] = $v;
				// Maddede gittiği kulüp yoksa: oyuncu şu an başka bir Süper Lig kulübünün ESPN kadrosunda mı?
				if ( 'giden' === $dir && '' === $other && isset( $now_in[ $pk ] ) && $now_in[ $pk ] !== $api && isset( $by_api[ $now_in[ $pk ] ] ) ) {
					$other = get_the_title( $by_api[ $now_in[ $pk ] ][0] );
				}
				$other_api        = ( $alias[ self::club_key( $other ) ] ?? array( 0, '' ) )[1];
				$other_api        = $other_api === $api ? '' : $other_api;
				$rows[]           = array(
					$p['name'],
					$pk,
					'gelen' === $dir ? $api : $other_api,
					'gelen' === $dir ? $other_api : $api,
					$other,
					$box['kaynak'],
					$loan ? 'kiralik' : 'diger',
				);
			}
			$diffs[ $api ] = $src_diff;
			$done[] = get_the_title( $post_id );
		}

		// Diğer kaynaklarda zaten olanlar.
		$have = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT player_name, team_in, team_out FROM {$table} WHERE season = %s AND provider <> 'wikipedia_kadro'", $season ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( array( $r['team_in'], $r['team_out'] ) as $x ) {
				if ( '' !== (string) $x ) {
					$have[ self::person_key( $r['player_name'] ) . '|' . $x ] = true;
				}
			}
		}

		$now = current_time( 'mysql', true );
		$n   = 0;
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$table} WHERE provider = 'wikipedia_kadro' AND is_manual = 0" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $rows as [ $name, $pk, $in, $out, $other_name, $src, $type ] ) {
			if ( ( '' !== $in && isset( $have[ $pk . '|' . $in ] ) ) || ( '' !== $out && isset( $have[ $pk . '|' . $out ] ) ) ) {
				continue;
			}
			$in_name  = '' !== $in ? get_the_title( $by_api[ $in ][0] ) : $other_name;
			$out_name = '' !== $out ? get_the_title( $by_api[ $out ][0] ) : $other_name;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (provider, transfer_key, player_id, player_name, player_nat, transfer_date, team_in, team_out, team_in_name, team_out_name, type, fee, fee_currency, fee_text, fee_source, season, is_manual, updated_at)
					VALUES ('wikipedia_kadro', %s, '', %s, '', NULL, %s, %s, %s, %s, %s, NULL, '', %s, %s, %s, 0, %s)
					ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					sha1( 'kadro|' . $pk . '|' . $in . '|' . $out ),
					mb_substr( $name, 0, 191 ),
					$in,
					$out,
					mb_substr( $in_name, 0, 191 ),
					mb_substr( $out_name, 0, 191 ),
					$type,
					'Bedel bilinmiyor',
					mb_substr( $src, 0, 191 ),
					$season,
					$now
				)
			);
			++$n;
		}
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( self::SQUAD_DIFFS, $diffs, false );
		return $n . ' doğrulanmış kadro değişikliği, ' . $unverified . ' aday doğrulanamadı (' . ( $done ? implode( ', ', $done ) : 'boş bölüm yok' ) . ')';
	}

	/**
	 * Bir sayfanın verilen andan önceki son sürümü ('' = güncel): kimlik + metin.
	 *
	 * @param string $title Başlık.
	 * @param string $before ISO zaman ya da ''.
	 * @return array{id:int,text:string}|null
	 */
	private static function revision( string $title, string $before ): ?array {
		$params = array(
			'action'  => 'query',
			'prop'    => 'revisions',
			'rvprop'  => 'ids|content',
			'rvslots' => 'main',
			'rvlimit' => '1',
			'titles'  => $title,
		);
		if ( '' !== $before ) {
			$params['rvstart'] = $before;
			$params['rvdir']   = 'older';
		}
		$data = self::api( 'tr.wikipedia.org', $params );
		foreach ( (array) ( $data['query']['pages'] ?? array() ) as $page ) {
			$rev = $page['revisions'][0] ?? null;
			if ( $rev && ! empty( $rev['slots']['main']['content'] ) ) {
				return array(
					'id'   => (int) $rev['revid'],
					'text' => (string) $rev['slots']['main']['content'],
				);
			}
		}
		return null;
	}

	/**
	 * Kadro şablonundaki oyuncular ({ad=[[…]], …} biçimi): ad anahtarı → ad. Kiralık verilenler bölümü sayılmaz.
	 *
	 * @param string $text Şablon wikitext'i.
	 * @return array<string,array{name:string,link:string}>
	 */
	private static function squad_names( string $text ): array {
		$text = preg_replace( '/<!--.*?-->/s', '', $text );
		$text = preg_split( '/kiral[ıi]k (?:verilen|gönderilen)|\|\s*kiralık_/iu', (string) $text )[0];
		$out  = array();
		preg_match_all( '/\{\s*ad\s*=\s*([^,}]+)/u', (string) $text, $m );
		foreach ( $m[1] as $raw ) {
			$name = self::clean( $raw );
			if ( '' !== $name ) {
				$out[ self::person_key( $name ) ] = array(
					'name' => $name,
					'link' => self::first_link( $raw ),
				);
			}
		}
		return $out;
	}

	/**
	 * Katılan doğrulaması: bu kulüpteki dönem sezonun ilk yılında başlamış olmalı.
	 * Dönüş: [geldiği kulüp (listede bir önceki satır), kiralık mı] ya da null.
	 *
	 * @param array<int,array<string,mixed>> $st    Kulüp satırları (madde sırasıyla).
	 * @param callable                       $is_us Satır bu kulüp mü.
	 * @param int                            $year  Sezonun ilk yılı.
	 * @return array{0:string,1:bool}|null
	 */
	private static function verify_in( array $st, callable $is_us, int $year ): ?array {
		foreach ( $st as $i => $s ) {
			if ( $is_us( $s ) && (int) $s['bas'] === $year ) {
				$prev = $st[ $i - 1 ] ?? null;
				return array( $prev ? (string) $prev['kulup'] : '', (bool) $s['kiralik'] );
			}
		}
		return null;
	}

	/**
	 * Ayrılan doğrulaması: başka bir kulüpte sezonun ilk yılında başlayan dönem varsa oraya gitmiştir;
	 * yoksa bu kulüpteki dönem o yıl kapanmışsa ayrılmıştır (gittiği yer: emekli / kulüpsüz bilgisi ya da bilinmiyor).
	 * Madde hâlâ "bu kulüpte devam ediyor" diyorsa doğrulanamaz.
	 *
	 * @param array<int,array<string,mixed>> $st     Kulüp satırları.
	 * @param callable                       $is_us  Satır bu kulüp mü.
	 * @param int                            $year   Sezonun ilk yılı.
	 * @param string                         $status emekli | kulupsuz | ''.
	 * @return array{0:string,1:bool}|null
	 */
	private static function verify_out( array $st, callable $is_us, int $year, string $status ): ?array {
		$ours = array_keys( array_filter( $st, $is_us ) );
		if ( ! $ours ) {
			return null;
		}
		$last = $st[ end( $ours ) ];
		foreach ( $st as $s ) {
			if ( ! $is_us( $s ) && (int) $s['bas'] === $year && (int) $s['bas'] >= (int) $last['bas'] ) {
				return array( (string) $s['kulup'], (bool) $s['kiralik'] );
			}
		}
		$closed = ! $last['acik'] && (int) $last['bit'] === $year;
		if ( 'emekli' === $status ) {
			return array( __( 'Futbolu bıraktı', 'superlig' ), false );
		}
		if ( $closed ) {
			return array( 'kulupsuz' === $status ? __( 'Kulüpsüz', 'superlig' ) : '', false );
		}
		return null;
	}

	/**
	 * Oyuncu adı → karşılaştırma anahtarı (aksan, büyük/küçük harf ve noktalama farkı yok).
	 *
	 * @param string $name Ad.
	 * @return string
	 */
	private static function person_key( string $name ): string {
		$s = strtr( $name, array( 'ı' => 'i', 'İ' => 'I' ) );
		return (string) preg_replace( '/[^a-z]/', '', strtolower( remove_accents( $s ) ) );
	}

	/**
	 * İngilizce bedel metni: "€30.00m", "€500k", "Free", "Loan", "End of loan", "Undisclosed"…
	 *
	 * @param string $text Metin.
	 * @return array{0:string,1:?float}
	 */
	private static function fee_en( string $text ): array {
		$t   = strtolower( $text );
		$fee = null;
		if ( preg_match( '/€\s*([\d.,]+)\s*(m|k|million)?/iu', $text, $m ) ) {
			$num = (float) str_replace( ',', '', $m[1] );
			$mul = strtolower( $m[2] ?? '' );
			$fee = $num * ( in_array( $mul, array( 'm', 'million' ), true ) ? 1000000 : ( 'k' === $mul ? 1000 : 1 ) );
		}
		if ( str_contains( $t, 'end of loan' ) || str_contains( $t, 'loan return' ) || str_contains( $t, 'return from loan' ) ) {
			return array( 'kiralik_donus', null );
		}
		if ( str_contains( $t, 'loan' ) ) {
			return array( 'kiralik', $fee );
		}
		if ( null !== $fee && $fee > 0 ) {
			return array( 'bonservis', $fee );
		}
		if ( str_contains( $t, 'free' ) ) {
			return array( 'bedelsiz', null );
		}
		if ( str_contains( $t, 'undisclosed' ) ) {
			return array( 'aciklanmadi', null );
		}
		return array( 'diger', null );
	}

	/**
	 * Türkçe bedel metni: "€3.520.000", "Kiralama Bedeli €1.000.000", "Kiralıktı, geri döndü", "Bedelsiz"…
	 *
	 * @param string $text Metin.
	 * @return array{0:string,1:?float}
	 */
	private static function fee_tr( string $text ): array {
		$t   = mb_strtolower( $text );
		$fee = null;
		if ( preg_match( '/€\s*([\d.,]+)\s*(milyon|bin)?/u', $text, $m ) ) {
			$num = str_replace( array( '.', ',' ), array( '', '.' ), $m[1] );
			$fee = (float) $num * ( 'milyon' === ( $m[2] ?? '' ) ? 1000000 : ( 'bin' === ( $m[2] ?? '' ) ? 1000 : 1 ) );
		}
		if ( str_contains( $t, 'geri döndü' ) || str_contains( $t, 'dönüş' ) ) {
			return array( 'kiralik_donus', null );
		}
		if ( str_contains( $t, 'kiral' ) ) {
			return array( 'kiralik', $fee );
		}
		if ( null !== $fee && $fee > 0 ) {
			return array( 'bonservis', $fee );
		}
		if ( str_contains( $t, 'bedelsiz' ) || str_contains( $t, 'serbest' ) ) {
			return array( 'bedelsiz', null );
		}
		if ( str_contains( $t, 'açıklanmadı' ) ) {
			return array( 'aciklanmadi', null );
		}
		return array( 'diger', null );
	}
}
