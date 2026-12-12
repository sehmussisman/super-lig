<?php
/**
 * Kulüp profili: /takim/{slug}/ — kulüp renklerine bürünen hero + 5 erişilebilir sekme.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();

	$superlig_team = superlig_theme_has_core() ? superlig_get_team( get_the_ID() ) : null;
	if ( ! $superlig_team ) {
		superlig_theme_empty( __( 'Kulüp verisi yok', 'superlig' ), __( 'Süper Lig Atlası – Çekirdek eklentisi etkin değil.', 'superlig' ) );
		continue;
	}
	$superlig_stadium = $superlig_team['stadyum'];

	$superlig_tabs = array(
		'genel'       => __( 'Genel Bakış', 'superlig' ),
		'tarihce'     => __( 'Tarihçe & Başarılar', 'superlig' ),
		'istatistik'  => __( 'Kadro & İstatistik', 'superlig' ),
		'transferler' => __( 'Transferler', 'superlig' ),
		'fikstur'     => __( 'Fikstür & Form', 'superlig' ),
	);
	$superlig_api     = $superlig_team['api_id'];
	$superlig_matches = superlig_get_fixtures( $superlig_api );
	$superlig_played  = array_reverse( array_values( array_filter( $superlig_matches, static fn( $f ) => 'bitti' === $f['durum'] ) ) );
	$superlig_next    = array_values( array_filter( $superlig_matches, static fn( $f ) => in_array( $f['durum'], array( 'planli', 'canli', 'ertelendi' ), true ) ) );
	$superlig_squad   = superlig_get_squad( $superlig_api );
	$superlig_prof    = superlig_get_player_profiles( $superlig_api );
	$superlig_pos     = array(
		'K' => __( 'Kaleciler', 'superlig' ),
		'D' => __( 'Defans', 'superlig' ),
		'O' => __( 'Orta saha', 'superlig' ),
		'F' => __( 'Forvet', 'superlig' ),
	);
	$superlig_live_note = __( 'Bu bölüm canlı veriyle dolacak. Veri sağlayıcısı bağlandığında kadro, istatistikler, transferler ve fikstür otomatik olarak güncellenir; her bloğun altında kaynak ve son güncelleme zamanı yazar.', 'superlig' );
	?>
	<main id="icerik" style="<?php echo superlig_theme_club_style( $superlig_team ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr ile döner. ?>">

		<header class="kulup-hero">
			<span class="kulup-hero__serit" aria-hidden="true"></span>
			<p class="kulup-hero__dev" aria-hidden="true"><?php echo esc_html( $superlig_team['ad'] ); ?></p>
			<div class="container kulup-hero__inner">
				<div class="kulup-hero__kimlik belir">
					<span data-vt-sabit style="view-transition-name:kulup-rozet"><?php superlig_theme_badge( $superlig_team, 'buyuk' ); ?></span>
					<div>
						<p class="kulup-hero__ust"><?php echo esc_html( $superlig_stadium['il'] ?? '' ); ?><?php echo $superlig_team['kurulus_yili'] ? esc_html( ' · ' . sprintf( /* translators: %d: yıl */ __( 'Kuruluş %d', 'superlig' ), $superlig_team['kurulus_yili'] ) ) : ''; ?></p>
						<h1 class="kulup-hero__ad"><?php echo esc_html( $superlig_team['ad'] ); ?></h1>
						<?php if ( '' !== $superlig_team['teknik_direktor'] ) : ?>
							<p class="kulup-hero__td"><span><?php esc_html_e( 'Teknik direktör', 'superlig' ); ?></span> <?php echo esc_html( $superlig_team['teknik_direktor'] ); ?></p>
						<?php endif; ?>
						<?php if ( $superlig_team['bolge'] ) : ?>
							<p class="kulup-hero__bolge"><?php echo esc_html( $superlig_team['bolge'] ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<dl class="kulup-hero__rakam belir">
					<div><dt><?php esc_html_e( 'Sıra', 'superlig' ); ?></dt><dd class="num"><?php echo esc_html( $superlig_team['sira'] ? $superlig_team['sira'] . '.' : '—' ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Puan', 'superlig' ); ?></dt><dd class="num">
						<?php
						if ( null !== $superlig_team['puan'] ) {
							superlig_theme_counter( (int) $superlig_team['puan'] );
						} else {
							echo '—';
						}
						?>
					</dd></div>
					<div><dt><?php esc_html_e( 'Averaj', 'superlig' ); ?></dt><dd class="num"><?php echo esc_html( null !== $superlig_team['averaj'] ? ( $superlig_team['averaj'] > 0 ? '+' : '' ) . $superlig_team['averaj'] : '—' ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Form', 'superlig' ); ?></dt><dd><?php superlig_theme_form( $superlig_team['form'] ); ?></dd></div>
				</dl>
				<?php if ( $superlig_stadium && null !== $superlig_stadium['lat'] ) : ?>
					<figure class="kulup-hero__stad belir">
						<div class="stad-3d" data-stadyum-3d data-lat="<?php echo esc_attr( (string) $superlig_stadium['lat'] ); ?>" data-lng="<?php echo esc_attr( (string) $superlig_stadium['lng'] ); ?>" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: stadyum */ __( '%s, 3 boyutlu harita görünümü', 'superlig' ), $superlig_stadium['ad'] ) ); ?>"></div>
						<figcaption>
							<strong><?php echo esc_html( $superlig_stadium['ad'] ); ?></strong>
							<?php if ( ! empty( $superlig_stadium['kapasite'] ) ) : ?>
								<span class="num"><?php echo esc_html( sprintf( /* translators: %s: kapasite */ __( '%s kişilik', 'superlig' ), superlig_theme_number( (int) $superlig_stadium['kapasite'] ) ) ); ?></span>
							<?php endif; ?>
						</figcaption>
					</figure>
				<?php endif; ?>
			</div>
		</header>

		<div data-sekmeler>
			<div class="sekme-cubugu">
				<div class="container sekme-cubugu__ic">
					<?php // Yapışkan kimlik: hero geçilince arma + kısa ad (dekoratif). hareket-kulup.js açar; JS/GSAP yoksa gizli kalır. ?>
					<div class="sekme-kimlik" data-sekme-kimlik aria-hidden="true" hidden>
						<?php superlig_theme_badge( $superlig_team, 'kucuk' ); ?>
						<span class="sekme-kimlik__ad"><?php echo esc_html( $superlig_team['kisa_ad'] ); ?></span>
					</div>
					<div class="sekmeler" role="tablist" aria-label="<?php esc_attr_e( 'Kulüp bölümleri', 'superlig' ); ?>" hidden>
						<?php foreach ( $superlig_tabs as $superlig_id => $superlig_label ) : ?>
							<button type="button" class="sekme" role="tab" id="sekme-<?php echo esc_attr( $superlig_id ); ?>" aria-controls="<?php echo esc_attr( $superlig_id ); ?>" aria-selected="false" tabindex="-1"><?php echo esc_html( $superlig_label ); ?></button>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<div class="container">
				<!-- Genel Bakış -->
				<section class="sekme-paneli" id="genel" role="tabpanel" aria-labelledby="sekme-genel" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['genel'] ); ?></h2>
					<?php
					$superlig_facts = array_filter(
						array(
							__( 'Kuruluş', 'superlig' )        => $superlig_team['kurulus_yili'] ? (string) $superlig_team['kurulus_yili'] : '',
							__( 'Şehir', 'superlig' )          => $superlig_stadium['il'] ?? '',
							__( 'Stadyum', 'superlig' )        => $superlig_stadium['ad'] ?? '',
							__( 'Kapasite', 'superlig' )       => ! empty( $superlig_stadium['kapasite'] ) ? superlig_theme_number( (int) $superlig_stadium['kapasite'] ) : '',
							__( 'Açılış', 'superlig' )         => ! empty( $superlig_stadium['acilis'] ) ? (string) $superlig_stadium['acilis'] : '',
							__( 'Teknik direktör', 'superlig' ) => $superlig_team['teknik_direktor'],
							__( 'Başkan', 'superlig' )         => $superlig_team['baskan'],
							__( 'TFF harcama limiti (ilk devre)', 'superlig' ) => '' !== (string) get_post_meta( get_the_ID(), 'harcama_limiti', true ) ? superlig_theme_number( (int) get_post_meta( get_the_ID(), 'harcama_limiti', true ) ) . ' TL' : '',
							__( 'Ligdeki sıra', 'superlig' )   => $superlig_team['sira'] ? $superlig_team['sira'] . '.' : '',
						),
						static fn( $v ) => '' !== (string) $v
					);
					?>
					<dl class="bilgi">
						<?php foreach ( $superlig_facts as $superlig_k => $superlig_v ) : ?>
							<div><dt><?php echo esc_html( $superlig_k ); ?></dt><dd><?php echo esc_html( $superlig_v ); ?></dd></div>
						<?php endforeach; ?>
					</dl>
					<?php superlig_theme_cite( $superlig_team['td_kaynak'], __( 'Teknik direktör ve başkan', 'superlig' ) ); ?>
					<div class="mac-merkezi">
						<div>
							<h3 class="ara-baslik"><?php esc_html_e( 'Sıradaki maç', 'superlig' ); ?></h3>
							<?php get_template_part( 'template-parts/mac-listesi', null, array( 'maclar' => array_slice( $superlig_next, 0, 1 ), 'bos' => __( 'Planlanmış maç yok.', 'superlig' ) ) ); ?>
						</div>
						<div>
							<h3 class="ara-baslik"><?php esc_html_e( 'Son maç', 'superlig' ); ?></h3>
							<?php get_template_part( 'template-parts/mac-listesi', null, array( 'maclar' => array_slice( $superlig_played, 0, 1 ), 'takim' => $superlig_api, 'bos' => __( 'Henüz oynanmış maç yok.', 'superlig' ) ) ); ?>
						</div>
					</div>
					<h3 class="ara-baslik"><?php esc_html_e( 'Sezonun puan eğrisi', 'superlig' ); ?></h3>
					<?php superlig_theme_points_chart( $superlig_api ); ?>
					<p><?php superlig_theme_source_line(); ?></p>
				</section>

				<!-- Tarihçe & Başarılar -->
				<section class="sekme-paneli" id="tarihce" role="tabpanel" aria-labelledby="sekme-tarihce" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['tarihce'] ); ?></h2>
					<?php
					$superlig_cups = array(
						'lig'        => __( 'Süper Lig şampiyonluğu', 'superlig' ),
						'kupa'       => __( 'Türkiye Kupası', 'superlig' ),
						'super_kupa' => __( 'Süper Kupa', 'superlig' ),
					);
					?>
					<ul class="vitrin">
						<?php
						foreach ( $superlig_cups as $superlig_key => $superlig_cup_label ) :
							$superlig_count = (int) $superlig_team['kupalar'][ $superlig_key ];
							$superlig_years = $superlig_team['kupa_yillari'][ $superlig_key ];
							?>
							<li class="kupa<?php echo $superlig_count ? ' kupa--var' : ''; ?>">
								<span class="kupa__sayi num">
									<?php
									if ( $superlig_count ) {
										superlig_theme_counter( $superlig_count );
									} else {
										echo '0';
									}
									?>
								</span>
								<span class="kupa__ad"><?php echo esc_html( $superlig_cup_label ); ?></span>
								<?php if ( $superlig_years ) : ?>
									<ul class="kupa__yillar" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: kupa */ __( '%s yılları', 'superlig' ), $superlig_cup_label ) ); ?>">
										<?php foreach ( $superlig_years as $superlig_y ) : ?>
											<li class="num"><?php echo esc_html( $superlig_y ); ?></li>
										<?php endforeach; ?>
									</ul>
								<?php else : ?>
									<span class="kupa__not"><?php esc_html_e( 'Henüz kazanamadı', 'superlig' ); ?></span>
								<?php endif; ?>
								<?php superlig_theme_cite( $superlig_team['kupa_kaynak'][ $superlig_key ], '' ); ?>
							</li>
						<?php endforeach; ?>
					</ul>

					<?php if ( '' !== $superlig_team['tarihce'] || '' !== trim( get_the_content() ) ) : ?>
						<div class="tarihce">
							<h3 class="ara-baslik"><?php esc_html_e( 'Kulüp tarihi', 'superlig' ); ?></h3>
							<?php if ( '' !== trim( get_the_content() ) ) : ?>
								<div class="icerik"><?php the_content(); ?></div>
							<?php else : ?>
								<div class="icerik">
									<?php foreach ( array_filter( array_map( 'trim', explode( "\n", $superlig_team['tarihce'] ) ) ) as $superlig_par ) : ?>
										<p><?php echo esc_html( $superlig_par ); ?></p>
									<?php endforeach; ?>
								</div>
								<?php superlig_theme_cite( $superlig_team['tarihce_kaynak'], __( 'Metin', 'superlig' ), true ); ?>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</section>

				<!-- Kadro & İstatistik -->
				<section class="sekme-paneli" id="istatistik" role="tabpanel" aria-labelledby="sekme-istatistik" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['istatistik'] ); ?></h2>
					<?php if ( empty( $superlig_squad ) ) : ?>
						<?php superlig_theme_empty( __( 'Kadro: canlı veri bekleniyor', 'superlig' ), $superlig_live_note ); ?>
					<?php else : ?>
						<?php
						foreach ( $superlig_pos as $superlig_p_key => $superlig_p_label ) :
							$superlig_group = array_filter( $superlig_squad, static fn( $pl ) => $pl['position'] === $superlig_p_key );
							if ( ! $superlig_group ) {
								continue;
							}
							?>
							<h3 class="ara-baslik"><?php echo esc_html( $superlig_p_label ); ?> <span class="num">· <?php echo (int) count( $superlig_group ); ?></span></h3>
							<ul class="oyuncu-izgara">
								<?php foreach ( $superlig_group as $superlig_pl ) : ?>
									<?php $superlig_pf = $superlig_prof[ $superlig_pl['player_id'] ] ?? null; ?>
									<li>
										<button type="button" class="oyuncu" data-oyuncu="<?php echo esc_attr( $superlig_pl['player_id'] ); ?>" aria-haspopup="dialog">
											<span class="oyuncu__foto">
												<?php if ( $superlig_pf && '' !== $superlig_pf['foto'] ) : ?>
													<img src="<?php echo esc_url( $superlig_pf['foto'] ); ?>" alt="" loading="lazy" decoding="async" width="56" height="56">
												<?php else : ?>
													<span aria-hidden="true"><?php echo esc_html( mb_substr( $superlig_pl['name'], 0, 1 ) ); ?></span>
												<?php endif; ?>
												<?php if ( null !== $superlig_pl['number'] ) : ?>
													<span class="oyuncu__no num"><?php echo (int) $superlig_pl['number']; ?></span>
												<?php endif; ?>
											</span>
											<span class="oyuncu__ad"><?php echo esc_html( $superlig_pl['name'] ); ?></span>
											<span class="oyuncu__alt"><?php echo esc_html( trim( $superlig_pl['nationality'] . ( $superlig_pl['age'] ? ' · ' . $superlig_pl['age'] . ' ' . __( 'yaş', 'superlig' ) : '' ), ' ·' ) ); ?></span>
											<span class="oyuncu__ist num"><span title="<?php esc_attr_e( 'Maç', 'superlig' ); ?>"><?php echo (int) $superlig_pl['apps']; ?> M</span><span title="<?php esc_attr_e( 'Gol', 'superlig' ); ?>"><?php echo (int) $superlig_pl['goals']; ?> G</span><span title="<?php esc_attr_e( 'Asist', 'superlig' ); ?>"><?php echo (int) $superlig_pl['assists']; ?> A</span></span>
										</button>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endforeach; ?>

						<?php
						$superlig_payload = array();
						foreach ( $superlig_squad as $superlig_pl ) {
							$superlig_payload[ $superlig_pl['player_id'] ] = array(
								'ad'     => $superlig_pl['name'],
								'no'     => null !== $superlig_pl['number'] ? (int) $superlig_pl['number'] : null,
								'mevki'  => array( 'K' => __( 'Kaleci', 'superlig' ), 'D' => __( 'Defans', 'superlig' ), 'O' => __( 'Orta saha', 'superlig' ), 'F' => __( 'Forvet', 'superlig' ) )[ $superlig_pl['position'] ] ?? '',
								'yas'    => $superlig_pl['age'] ? (int) $superlig_pl['age'] : null,
								'uyruk'  => $superlig_pl['nationality'],
								'ist'    => array(
									'mac'     => (int) $superlig_pl['apps'],
									'gol'     => (int) $superlig_pl['goals'],
									'asist'   => (int) $superlig_pl['assists'],
									'sari'    => (int) $superlig_pl['yellow'],
									'kirmizi' => (int) $superlig_pl['red'],
								),
								'profil' => $superlig_prof[ $superlig_pl['player_id'] ] ?? null,
							);
						}
						?>
						<script type="application/json" id="oyuncu-verisi"><?php echo wp_json_encode( $superlig_payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ); ?></script>
						<dialog class="oyuncu-pencere" data-oyuncu-pencere aria-labelledby="oyuncu-pencere-ad"></dialog>

						<h3 class="ara-baslik"><?php esc_html_e( 'İstatistik tablosu', 'superlig' ); ?></h3>
						<div class="tablo-kap">
							<table class="puan istatistik" data-siralanabilir>
								<caption class="sr-only"><?php esc_html_e( 'Oyuncu istatistikleri; sütun başlığına basarak sıralayın.', 'superlig' ); ?></caption>
								<thead>
									<tr>
										<?php
										$superlig_cols = array(
											array( __( 'Oyuncu', 'superlig' ), 'metin', 'sol' ),
											array( __( 'Mevki', 'superlig' ), 'metin', '' ),
											array( __( 'Maç', 'superlig' ), 'sayi', '' ),
											array( __( 'Gol', 'superlig' ), 'sayi', '' ),
											array( __( 'Asist', 'superlig' ), 'sayi', '' ),
											array( __( 'Sarı', 'superlig' ), 'sayi', 'gizle-mobil' ),
											array( __( 'Kırmızı', 'superlig' ), 'sayi', 'gizle-mobil' ),
										);
										foreach ( $superlig_cols as $superlig_ci => $superlig_col ) :
											?>
											<th scope="col" class="<?php echo esc_attr( $superlig_col[2] ); ?>" data-sutun="<?php echo (int) $superlig_ci; ?>" data-tur="<?php echo esc_attr( $superlig_col[1] ); ?>"><button type="button" class="sirala"><?php echo esc_html( $superlig_col[0] ); ?></button></th>
										<?php endforeach; ?>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $superlig_squad as $superlig_pl ) : ?>
										<tr>
											<th scope="row" class="sol"><?php echo esc_html( $superlig_pl['name'] ); ?></th>
											<td data-deger="<?php echo esc_attr( (string) array_search( $superlig_pl['position'], array( 'K', 'D', 'O', 'F' ), true ) ); ?>"><?php echo esc_html( $superlig_pl['position'] ); ?></td>
											<td class="num"><?php echo (int) $superlig_pl['apps']; ?></td>
											<td class="num"><?php echo (int) $superlig_pl['goals']; ?></td>
											<td class="num"><?php echo (int) $superlig_pl['assists']; ?></td>
											<td class="num gizle-mobil"><?php echo (int) $superlig_pl['yellow']; ?></td>
											<td class="num gizle-mobil"><?php echo (int) $superlig_pl['red']; ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<p><?php superlig_theme_source_line(); ?></p>
					<?php endif; ?>
				</section>

				<!-- Transferler -->
				<section class="sekme-paneli" id="transferler" role="tabpanel" aria-labelledby="sekme-transferler" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['transferler'] ); ?></h2>
					<?php $superlig_tr = superlig_get_transfers( $superlig_api ); ?>
					<div class="mac-merkezi">
						<?php
						foreach ( array(
							'gelen' => __( 'Gelenler', 'superlig' ),
							'giden' => __( 'Gidenler', 'superlig' ),
						) as $superlig_dir => $superlig_dir_label ) :
							?>
							<div>
								<h3 class="ara-baslik"><?php echo esc_html( $superlig_dir_label ); ?> <span class="num">· <?php echo (int) count( $superlig_tr[ $superlig_dir ] ); ?></span></h3>
								<?php if ( empty( $superlig_tr[ $superlig_dir ] ) ) : ?>
									<p class="kaynak"><?php esc_html_e( 'Kaynak listede bu kulüp için bu yönde kayıtlı transfer yok.', 'superlig' ); ?></p>
								<?php else : ?>
									<ul class="transfer-listesi">
										<?php foreach ( $superlig_tr[ $superlig_dir ] as $superlig_t ) : ?>
											<li class="transfer transfer--<?php echo esc_attr( $superlig_dir ); ?>">
												<span class="transfer__ok" aria-hidden="true"><?php echo 'gelen' === $superlig_dir ? '↘' : '↗'; ?></span>
												<span class="transfer__govde">
													<span class="transfer__ad"><?php echo esc_html( $superlig_t['player_name'] ); ?><?php echo '' !== $superlig_t['player_nat'] ? ' <abbr class="transfer__ulke" title="' . esc_attr__( 'Uyruk (FIFA kodu)', 'superlig' ) . '">' . esc_html( $superlig_t['player_nat'] ) . '</abbr>' : ''; ?></span>
													<?php $superlig_other = 'gelen' === $superlig_dir ? $superlig_t['team_out_name'] : $superlig_t['team_in_name']; ?>
													<span class="transfer__kulup"><?php echo esc_html( ( 'gelen' === $superlig_dir ? __( 'Önceki kulüp: ', 'superlig' ) : __( 'Yeni kulüp: ', 'superlig' ) ) . ( '' !== (string) $superlig_other ? $superlig_other : __( 'kaynakta yok', 'superlig' ) ) ); ?></span>
												</span>
												<span class="transfer__bedel">
													<strong class="num"><?php echo esc_html( superlig_transfer_label( $superlig_t ) ); ?></strong>
													<?php if ( 'wikipedia_kadro' === $superlig_t['provider'] && '' !== $superlig_t['fee_source'] ) : ?>
														<small><a href="<?php echo esc_url( $superlig_t['fee_source'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'oyuncu maddesi', 'superlig' ); ?></a></small>
													<?php endif; ?>
													<?php if ( $superlig_t['transfer_date'] ) : ?>
														<small class="num"><?php echo esc_html( wp_date( 'j M Y', strtotime( $superlig_t['transfer_date'] . ' 12:00 UTC' ) ) ); ?></small>
													<?php endif; ?>
												</span>
											</li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
					<?php if ( '' !== $superlig_tr['kadro_fark'] ) : ?>
						<p class="kaynak kaynak--atif">
							<?php esc_html_e( '“Bedel bilinmiyor” satırları: kulübün Wikipedia kadro şablonunda sezon öncesi ile bugün arasındaki farktan bulundu, her biri oyuncunun kendi Wikipedia maddesindeki kariyer satırıyla doğrulandı.', 'superlig' ); ?>
							<a href="<?php echo esc_url( $superlig_tr['kadro_fark'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Sürüm farkı', 'superlig' ); ?></a>
						</p>
					<?php endif; ?>
					<?php foreach ( $superlig_tr['kaynaklar'] as $superlig_src ) : ?>
						<?php superlig_theme_cite( array( 'url' => $superlig_src, 'tarih' => '' ), __( 'Transferler', 'superlig' ) ); ?>
					<?php endforeach; ?>
				</section>

				<!-- Fikstür & Form -->
				<section class="sekme-paneli" id="fikstur" role="tabpanel" aria-labelledby="sekme-fikstur" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['fikstur'] ); ?></h2>
					<div class="mac-merkezi">
						<div>
							<h3 class="ara-baslik"><?php esc_html_e( 'Kalan maçlar', 'superlig' ); ?></h3>
							<?php get_template_part( 'template-parts/mac-listesi', null, array( 'maclar' => $superlig_next, 'bos' => __( 'Planlanmış maç yok.', 'superlig' ) ) ); ?>
						</div>
						<div>
							<h3 class="ara-baslik"><?php esc_html_e( 'Oynanan maçlar', 'superlig' ); ?></h3>
							<?php get_template_part( 'template-parts/mac-listesi', null, array( 'maclar' => $superlig_played, 'takim' => $superlig_api, 'bos' => __( 'Henüz oynanmış maç yok.', 'superlig' ) ) ); ?>
						</div>
					</div>
					<p><?php superlig_theme_source_line(); ?></p>
				</section>

				<?php if ( '' !== $superlig_team['kaynak'] || ! empty( $superlig_stadium['kaynak'] ) ) : ?>
					<p class="kaynak-notu">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: kulüp kaynağı, 2: koordinat kaynağı */
								__( 'Kaynak: %1$s · Stadyum koordinatı: %2$s', 'superlig' ),
								$superlig_team['kaynak'],
								$superlig_stadium['kaynak'] ?? '—'
							)
						);
						?>
					</p>
				<?php endif; ?>
			</div>
		</div>
	</main>
	<?php
endwhile;

get_footer();
