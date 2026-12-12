<?php
/**
 * Futbolcu bilgi kutusu okuyucusu (Türkçe "Futbolcu bilgi kutusu", İngilizce "Infobox football biography").
 *
 * Oyuncunun kendi Wikipedia maddesinden kulüp kariyeri (yıl, kulüp, maç, gol, kiralık), altyapı, milli takım,
 * boy, doğum yeri, mevki ve "şu anki kulüp" alanını okur. Önce Türkçe madde, kulüp satırı yoksa İngilizce madde.
 * Değerler yorumlanmaz, yalnızca ayrıştırılır; her sonuçta kaynak adresi ve erişim tarihi saklanır (CC BY-SA 4.0).
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bilgi kutusu ayrıştırıcısı.
 */
class Superlig_Infobox {

	/**
	 * Alan adları: [tr, en]. Türkçe maddelerde de İngilizce adlar görülebildiği için ikisi de denenir.
	 */
	const FIELDS = array(
		'yil'        => array( 'kulüpyıl', 'years' ),
		'kulup'      => array( 'kulüp', 'clubs' ),
		'mac'        => array( 'maç', 'caps' ),
		'gol'        => array( 'gol', 'goals' ),
		'a_yil'      => array( 'altyapıyıl', 'youthyears' ),
		'a_kulup'    => array( 'altyapıkulübü', 'youthclubs' ),
		'm_yil'      => array( 'milliyıl', 'nationalyears' ),
		'm_takim'    => array( 'millitakım', 'nationalteam' ),
		'm_mac'      => array( 'millimaç', 'nationalcaps' ),
		'm_gol'      => array( 'milligol', 'nationalgoals' ),
	);

	/**
	 * QID listesi → bilgi kutusu (Wikidata site bağlantılarıyla madde bulunur; tr yoksa/boşsa en).
	 *
	 * @param string[] $qids QID'ler.
	 * @return array<string,array<string,mixed>> QID → ayrıştırılmış bilgi.
	 */
	public static function from_qids( array $qids ): array {
		$qids  = array_values( array_unique( array_filter( $qids, static fn( $q ) => (bool) preg_match( '/^Q\d+$/', (string) $q ) ) ) );
		$links = array();
		foreach ( array_chunk( $qids, 50 ) as $chunk ) {
			$data = Superlig_Wiki::api(
				'www.wikidata.org',
				array(
					'action'     => 'wbgetentities',
					'ids'        => implode( '|', $chunk ),
					'props'      => 'sitelinks',
					'sitefilter' => 'trwiki|enwiki',
				)
			);
			foreach ( (array) ( $data['entities'] ?? array() ) as $qid => $e ) {
				$links[ $qid ] = array(
					'tr' => (string) ( $e['sitelinks']['trwiki']['title'] ?? '' ),
					'en' => (string) ( $e['sitelinks']['enwiki']['title'] ?? '' ),
				);
			}
		}
		$tr  = self::fetch( 'tr', array_filter( array_column( $links, 'tr' ) ) );
		$out = array();
		$need_en = array();
		foreach ( $links as $qid => $l ) {
			$box = '' !== $l['tr'] ? ( $tr[ $l['tr'] ] ?? null ) : null;
			if ( $box && $box['kulupler'] ) {
				$out[ $qid ] = $box;
			} elseif ( '' !== $l['en'] ) {
				$need_en[ $qid ] = $l['en'];
			}
		}
		$en = self::fetch( 'en', array_values( $need_en ) );
		foreach ( $need_en as $qid => $title ) {
			if ( ! empty( $en[ $title ]['kulupler'] ) ) {
				$out[ $qid ] = $en[ $title ];
			}
		}
		return $out;
	}

	/**
	 * Türkçe madde başlıkları → bilgi kutusu (kulüp satırı yoksa İngilizce dil bağlantısı denenir).
	 *
	 * @param string[] $titles Türkçe Wikipedia başlıkları.
	 * @return array<string,array<string,mixed>> Başlık → ayrıştırılmış bilgi.
	 */
	public static function from_tr_titles( array $titles ): array {
		$tr      = self::fetch( 'tr', $titles, true );
		$out     = array();
		$need_en = array();
		foreach ( $titles as $t ) {
			$box = $tr[ $t ] ?? null;
			if ( $box && $box['kulupler'] ) {
				$out[ $t ] = $box;
			} elseif ( $box && '' !== $box['en_baslik'] ) {
				$need_en[ $t ] = $box['en_baslik'];
			}
		}
		$en = self::fetch( 'en', array_values( $need_en ) );
		foreach ( $need_en as $t => $en_title ) {
			if ( ! empty( $en[ $en_title ]['kulupler'] ) ) {
				$out[ $t ] = $en[ $en_title ];
			}
		}
		return $out;
	}

	/**
	 * Maddeleri toplu indirir ve ayrıştırır (20'şerli, yönlendirmeler çözülür).
	 *
	 * @param string   $lang      tr | en.
	 * @param string[] $titles    Başlıklar.
	 * @param bool     $langlinks Türkçe maddelerin İngilizce karşılığını da al.
	 * @return array<string,array<string,mixed>> İstenen başlık → bilgi.
	 */
	private static function fetch( string $lang, array $titles, bool $langlinks = false ): array {
		$out = array();
		foreach ( array_chunk( array_values( array_unique( array_filter( $titles ) ) ), 20 ) as $chunk ) {
			$params = array(
				'action'    => 'query',
				'prop'      => 'revisions' . ( $langlinks ? '|langlinks' : '' ),
				'rvprop'    => 'content',
				'rvslots'   => 'main',
				'redirects' => '1',
				'titles'    => implode( '|', $chunk ),
			);
			if ( $langlinks ) {
				$params['lllang']  = 'en';
				$params['lllimit'] = 'max';
			}
			$data = Superlig_Wiki::api( $lang . '.wikipedia.org', $params );
			// İstenen başlık → son başlık (normalize + yönlendirme).
			$final = array_combine( $chunk, $chunk );
			foreach ( array( 'normalized', 'redirects' ) as $k ) {
				foreach ( (array) ( $data['query'][ $k ] ?? array() ) as $m ) {
					foreach ( $final as $asked => $now ) {
						if ( $now === $m['from'] ) {
							$final[ $asked ] = $m['to'];
						}
					}
				}
			}
			$pages = array();
			foreach ( (array) ( $data['query']['pages'] ?? array() ) as $p ) {
				$pages[ $p['title'] ] = $p;
			}
			foreach ( $final as $asked => $title ) {
				$p    = $pages[ $title ] ?? null;
				$text = (string) ( $p['revisions'][0]['slots']['main']['content'] ?? '' );
				if ( '' === $text ) {
					continue;
				}
				$box = self::parse( $text, $lang );
				if ( ! $box ) {
					continue;
				}
				$box['kaynak']    = 'https://' . $lang . '.wikipedia.org/wiki/' . rawurlencode( str_replace( ' ', '_', $title ) );
				$box['dil']       = $lang;
				$box['erisim']    = gmdate( 'Y-m-d' );
				$box['en_baslik'] = (string) ( $p['langlinks'][0]['title'] ?? '' );
				$out[ $asked ]    = $box;
			}
		}
		return $out;
	}

	/**
	 * Wikitext → bilgi kutusu verisi (bilgi kutusu yoksa null).
	 *
	 * @param string $text Madde wikitext'i.
	 * @param string $lang tr | en.
	 * @return array<string,mixed>|null
	 */
	public static function parse( string $text, string $lang ): ?array {
		$text = preg_replace( '#<ref[^>]*/>#is', '', $text );
		$text = preg_replace( '#<ref[^>]*>.*?</ref>#is', '', (string) $text );
		$text = preg_replace( '#<!--.*?-->#s', '', (string) $text );
		if ( ! preg_match( '/\{\{\s*(Futbolcu bilgi kutusu|Infobox football biography)/iu', (string) $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		$body = self::balanced( (string) $text, (int) $m[0][1] );
		$f    = self::params( $body );
		$get  = static function ( string $key, string $n = '' ) use ( $f ): string {
			foreach ( self::FIELDS[ $key ] as $name ) {
				if ( isset( $f[ $name . $n ] ) && '' !== trim( $f[ $name . $n ] ) ) {
					return trim( $f[ $name . $n ] );
				}
			}
			return '';
		};
		$one  = static function ( array $names ) use ( $f ): string {
			foreach ( $names as $n ) {
				if ( isset( $f[ $n ] ) && '' !== trim( $f[ $n ] ) ) {
					return trim( $f[ $n ] );
				}
			}
			return '';
		};

		$clubs = array();
		$youth = array();
		$nat   = array();
		for ( $i = 1; $i <= 40; $i++ ) {
			$c = $get( 'kulup', (string) $i );
			if ( '' !== $c ) {
				$clubs[] = self::stint( $get( 'yil', (string) $i ), $c, $get( 'mac', (string) $i ), $get( 'gol', (string) $i ) );
			}
			$a = $get( 'a_kulup', (string) $i );
			if ( '' !== $a ) {
				$youth[] = self::stint( $get( 'a_yil', (string) $i ), $a, '', '' );
			}
			$t = $get( 'm_takim', (string) $i );
			if ( '' !== $t ) {
				$nat[] = self::stint( $get( 'm_yil', (string) $i ), $t, $get( 'm_mac', (string) $i ), $get( 'm_gol', (string) $i ) );
			}
		}

		$current = $one( array( 'bulunduğukulüp', 'currentclub', 'current_club' ) );
		$cur_txt = Superlig_Wiki::clean( $current );
		$status  = '';
		if ( preg_match( '/emekli|futbolu bırak|retired/iu', $cur_txt ) ) {
			$status = 'emekli';
		} elseif ( preg_match( '/serbest|kulüpsüz|free agent|unattached|without club/iu', $cur_txt ) ) {
			$status = 'kulupsuz';
		}

		$height = null;
		$h      = $one( array( 'boyu', 'boy', 'height' ) );
		if ( preg_match( '/\bm\s*=\s*([12][.,]\d{1,2})/u', $h, $hm ) || preg_match( '/([12][.,]\d{2})\s*m\b/u', $h, $hm ) ) {
			$height = (float) str_replace( ',', '.', $hm[1] );
		} elseif ( preg_match( '/\bcm\s*=\s*(\d{3})/u', $h, $hm ) || preg_match( '/(\d{3})\s*cm/u', $h, $hm ) ) {
			$height = (int) $hm[1] / 100;
		}

		return array(
			'boy'        => $height && $height > 1.4 && $height < 2.2 ? round( $height, 2 ) : null,
			'dogum_yeri' => mb_substr( Superlig_Wiki::clean( $one( array( 'doğumyeri', 'birth_place' ) ) ), 0, 120 ),
			'mevki'      => mb_substr( Superlig_Wiki::clean( $one( array( 'pozisyon', 'position' ) ) ), 0, 80 ),
			'su_an'      => mb_substr( $cur_txt, 0, 120 ),
			'su_an_link' => self::link( $current ),
			'durum'      => $status,
			'kulupler'   => $clubs,
			'altyapi'    => $youth,
			'milli'      => $nat,
			'guncelleme' => mb_substr( Superlig_Wiki::clean( $one( array( 'güncelleme', 'club-update', 'pcupdate' ) ) ), 0, 40 ),
		);
	}

	/**
	 * Bir kariyer satırı: yıllar, kulüp adı/bağlantısı, kiralık, maç, gol.
	 *
	 * @param string $years Yıl hücresi.
	 * @param string $club  Kulüp hücresi.
	 * @param string $apps  Maç.
	 * @param string $goals Gol.
	 * @return array<string,mixed>
	 */
	private static function stint( string $years, string $club, string $apps, string $goals ): array {
		$y    = Superlig_Wiki::clean( $years );
		$bas  = null;
		$bit  = null;
		$open = false;
		if ( preg_match( '/(\d{4})\s*(?:([–\-—−])\s*(\d{4})?)?/u', $y, $m ) ) {
			$bas  = (int) $m[1];
			$bit  = isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : ( empty( $m[2] ) ? $bas : null );
			$open = ! empty( $m[2] ) && empty( $m[3] );
		}
		$name = Superlig_Wiki::clean( $club );
		$loan = (bool) preg_match( '/kiral|\bloan\b|→/iu', $name . ' ' . $club );
		$name = trim( preg_replace( '/^→\s*|\s*\((?:kiralık|loan)\)\s*$/iu', '', $name ) );
		$num  = static fn( string $s ): ?int => preg_match( '/^\D*?(\d{1,4})/', Superlig_Wiki::clean( $s ), $n ) ? (int) $n[1] : null;
		return array(
			'bas'     => $bas,
			'bit'     => $bit,
			'acik'    => $open,
			'kulup'   => mb_substr( $name, 0, 120 ),
			'link'    => self::link( $club ),
			'kiralik' => $loan,
			'mac'     => $num( $apps ),
			'gol'     => $num( $goals ),
		);
	}

	/**
	 * Hücredeki ilk [[bağlantı]] hedefi (bayrak şablonları atlanır).
	 *
	 * @param string $s Wikitext.
	 * @return string
	 */
	private static function link( string $s ): string {
		$s = preg_replace( '/\{\{[^{}]*\}\}/', '', $s );
		return preg_match( '/\[\[([^\]|#]+)/', (string) $s, $m ) ? trim( str_replace( '_', ' ', $m[1] ) ) : '';
	}

	/**
	 * "{{" ile başlayan şablonun tamamı (iç içe parantezler dengeli).
	 *
	 * @param string $s     Metin.
	 * @param int    $start Başlangıç ofseti.
	 * @return string
	 */
	private static function balanced( string $s, int $start ): string {
		$depth = 0;
		$len   = strlen( $s );
		for ( $i = $start; $i < $len - 1; $i++ ) {
			$two = $s[ $i ] . $s[ $i + 1 ];
			if ( '{{' === $two ) {
				++$depth;
				++$i;
			} elseif ( '}}' === $two ) {
				--$depth;
				++$i;
				if ( 0 === $depth ) {
					return substr( $s, $start + 2, $i - $start - 3 );
				}
			}
		}
		return substr( $s, $start + 2 );
	}

	/**
	 * Şablon gövdesi → parametreler (yalnızca en üst düzeydeki "|" ayırır).
	 *
	 * @param string $body Gövde.
	 * @return array<string,string>
	 */
	private static function params( string $body ): array {
		$parts = array();
		$buf   = '';
		$curly = 0;
		$square = 0;
		$len   = strlen( $body );
		for ( $i = 0; $i < $len; $i++ ) {
			$two = substr( $body, $i, 2 );
			if ( '{{' === $two ) {
				$curly++;
				$buf .= $two;
				$i++;
				continue;
			}
			if ( '}}' === $two ) {
				$curly--;
				$buf .= $two;
				$i++;
				continue;
			}
			if ( '[[' === $two ) {
				$square++;
				$buf .= $two;
				$i++;
				continue;
			}
			if ( ']]' === $two ) {
				$square--;
				$buf .= $two;
				$i++;
				continue;
			}
			if ( '|' === $body[ $i ] && 0 === $curly && 0 === $square ) {
				$parts[] = $buf;
				$buf     = '';
				continue;
			}
			$buf .= $body[ $i ];
		}
		$parts[] = $buf;
		$out     = array();
		foreach ( $parts as $p ) {
			$eq = strpos( $p, '=' );
			if ( false !== $eq ) {
				$out[ mb_strtolower( trim( substr( $p, 0, $eq ) ) ) ] = trim( substr( $p, $eq + 1 ) );
			}
		}
		return $out;
	}
}
