<?php
/**
 * Veri sağlayıcı arayüzü. Her sağlayıcı (ESPN, API-Football, ...) bunu uygular
 * ve veriyi AYNI normalize biçimde döndürür. Tema sağlayıcıyı hiç bilmez.
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sağlayıcı hatası: sadece uç adı ve HTTP kodu taşır (URL/anahtar ASLA).
 */
class Superlig_Provider_Exception extends Exception {

	/**
	 * Hatanın oluştuğu uç (ör. "standings").
	 *
	 * @var string
	 */
	public string $endpoint;

	/**
	 * Kurucu.
	 *
	 * @param string $endpoint Uç adı.
	 * @param int    $code     HTTP kodu (0 = bağlantı hatası).
	 * @param string $reason   Kısa neden.
	 */
	public function __construct( string $endpoint, int $code, string $reason = '' ) {
		$this->endpoint = $endpoint;
		parent::__construct( $reason, $code );
	}
}

/**
 * Sağlayıcı sözleşmesi.
 */
interface Superlig_Provider {

	/**
	 * Kısa kimlik, tablolardaki "provider" sütunu (ör. "espn").
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Ekranda yazan kaynak adı (ör. "ESPN").
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * Ligdeki takımlar: [ ['id','name','abbr'] ].
	 *
	 * @return array<int,array<string,string>>
	 */
	public function teams(): array;

	/**
	 * Puan durumu ve sezon: ['season' => '2026-27', 'rows' => [ ['team_id','rank','played','win','draw','loss','gf','ga','points','note','note_color'] ]].
	 *
	 * @return array{season:string,rows:array<int,array<string,mixed>>}
	 */
	public function standings(): array;

	/**
	 * Takımın lig maçları (oynanan + kalan): [ ['fixture_id','kickoff_utc','home_id','away_id','home_goals','away_goals','status','venue'] ].
	 *
	 * @param string $team_id Sağlayıcı takım kimliği.
	 * @return array<int,array<string,mixed>>
	 */
	public function team_fixtures( string $team_id ): array;

	/**
	 * Takım kadrosu ve sezon istatistikleri:
	 * [ ['player_id','name','age','nationality','position'(K/D/O/F),'number','apps','goals','assists','yellow','red'] ].
	 *
	 * @param string $team_id Sağlayıcı takım kimliği.
	 * @return array<int,array<string,mixed>>
	 */
	public function squad( string $team_id ): array;
}
