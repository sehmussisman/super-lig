<?php
/**
 * /hakkinda: veri kaynakları, lisanslar/atıflar ve ziyaretçi IP bildirimi.
 *
 * WordPress "hakkinda" kısa adlı sayfada bu şablonu kendiliğinden kullanır (page-{slug}.php).
 * Metin temada durur ki depoda sürümlensin; sayfanın panelde yazılan içeriği varsa en sona eklenir.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;

get_header();

$superlig_h_meta = superlig_theme_has_core() ? superlig_data_meta() : array( 'son_guncelleme' => null );
?>
<main id="icerik" class="section container">
	<article class="hakkinda">
		<span class="eyebrow"><?php esc_html_e( 'Süper Lig Atlası', 'superlig' ); ?></span>
		<h1><?php esc_html_e( 'Kaynaklar ve gizlilik', 'superlig' ); ?></h1>
		<p class="hero__lead"><?php esc_html_e( 'Bu sitedeki her bilginin nereden geldiği, hangi lisansla kullanıldığı ve sayfayı açtığınızda hangi sunuculara bağlandığınız.', 'superlig' ); ?></p>

		<?php if ( ! empty( $superlig_h_meta['son_guncelleme'] ) ) : ?>
			<p class="num"><?php echo esc_html( sprintf( /* translators: %s: tarih */ __( 'Canlı verinin son güncellemesi: %s', 'superlig' ), wp_date( 'j F Y H:i', strtotime( $superlig_h_meta['son_guncelleme'] ) ) ) ); ?></p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Ziyaretçi IP bildirimi', 'superlig' ); ?></h2>
		<p class="hakkinda__not"><?php esc_html_e( 'Ana sayfadaki ve kulüp sayfalarındaki harita karoları OpenFreeMap, Esri ve AWS sunucularından yüklenir. Bu nedenle haritalı bir sayfayı açtığınızda IP adresiniz bu üç sunucuya iletilir. Bunların dışındaki her şey (lig verisi, armalar, oyuncu fotoğrafları, fontlar) sunucumuzdan gelir; tarayıcınız ESPN’e veya Wikipedia’ya bağlanmaz. Oyuncu penceresindeki Transfermarkt bağlantısı yalnızca tıklarsanız o siteyi açar.', 'superlig' ); ?></p>

		<h2><?php esc_html_e( 'Canlı lig verisi', 'superlig' ); ?></h2>
		<ul>
			<li><?php esc_html_e( 'Puan durumu, maçlar, kadrolar ve oyuncu istatistikleri (gol, asist, kart): ESPN (resmi olmayan, herkese açık uçlar). Sunucumuz veriyi saatlik çeker. Her canlı veri bloğunun altında kaynak ve son güncelleme zamanı yazar; veri 24 saatten eskiyse uyarı gösterilir.', 'superlig' ); ?></li>
		</ul>

		<h2><?php esc_html_e( 'Kulüp bilgileri', 'superlig' ); ?></h2>
		<ul>
			<li><?php esc_html_e( 'Teknik direktör, başkan, kupa sayıları ve yılları, bu sezonun transferleri ve TFF harcama limitleri: Wikipedia (İngilizce ve Türkçe). Sunucumuz bu veriyi haftalık günceller; her bölümün altında kaynak sayfası ve erişim tarihi yazar.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Kulüp tarihçeleri Türkçe Wikipedia’dan alıntıdır ve CC BY-SA 4.0 lisansıyla kullanılır.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Kuruluş yılları: Wikidata (CC0). Kulüp renkleri: Türkçe Wikipedia bilgi kutuları. Kapasiteler: Wikipedia, TFF stat sayfaları referanslı.', 'superlig' ); ?></li>
			<?php if ( '1' === get_option( 'superlig_show_crests', '0' ) ) : ?>
				<li><?php esc_html_e( 'Kulüp armaları: Wikipedia bilgi kutularındaki dosyalar. Armalar kulüplerin tescilli markalarıdır ve yalnızca kulübü tanıtmak için gösterilir; bir kez indirilip sunucumuzdan sunulur. Arması olmayan kulüpte kulüp renkli monogram kullanılır.', 'superlig' ); ?></li>
			<?php else : ?>
				<li><?php esc_html_e( 'Kulüp armaları yerine kulüp renkli monogramlar kullanılır.', 'superlig' ); ?></li>
			<?php endif; ?>
		</ul>

		<h2><?php esc_html_e( 'Oyuncular', 'superlig' ); ?></h2>
		<ul>
			<li><?php esc_html_e( 'Doğum tarihleri ve kariyer geçmişleri: Wikidata (CC0).', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Fotoğraflar: Wikimedia Commons. Yalnızca serbest lisanslı fotoğraflar kullanılır; fotoğrafçı ve lisans her oyuncunun penceresinde yazar. Fotoğrafı olmayan oyuncu için baş harfler gösterilir.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Piyasa değerleri sitemizde tutulmaz; oyuncu penceresindeki bağlantı Transfermarkt’ın kendi sayfasını açar.', 'superlig' ); ?></li>
		</ul>

		<h2><?php esc_html_e( 'Harita', 'superlig' ); ?></h2>
		<ul>
			<li><?php esc_html_e( 'Harita motoru: MapLibre GL (BSD-3), sunucumuzdan yüklenir.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Uydu görünümü: © Esri, Maxar, Earthstar Geographics (Esri World Imagery).', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Arazi yüksekliği: AWS Terrain Tiles (açık veri).', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Yol ve yer adları ile “Harita” görünümü: OpenFreeMap, © OpenStreetMap katkıcıları (ODbL).', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Stadyum konumları: OpenStreetMap stadyum alanlarının merkezi (© OpenStreetMap katkıcıları, ODbL).', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'İl sınırları: alpers/Turkey-Maps-GeoJSON (Apache-2.0).', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Haritanın sağ altındaki (i) düğmesi o anki görünümün atfını gösterir.', 'superlig' ); ?></li>
		</ul>

		<h2><?php esc_html_e( 'Yazı tipleri ve kod', 'superlig' ); ?></h2>
		<ul>
			<li><?php esc_html_e( 'Inter ve Barlow Condensed (SIL OFL 1.1), sunucumuzdan yüklenir.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Hareket katmanı: GSAP (sunucumuzdan yüklenir).', 'superlig' ); ?></li>
		</ul>

		<h2><?php esc_html_e( 'Doğrulama', 'superlig' ); ?></h2>
		<p><?php esc_html_e( 'Elle girilen bilgiler (kuruluş yılı, renkler, kapasite, koordinat) resmi kaynaklarla doğrulanmaktadır. Kaynakta bulunmayan bir bilgi uydurulmaz; boş bırakılır.', 'superlig' ); ?></p>

		<?php
		while ( have_posts() ) :
			the_post();
			if ( '' !== trim( (string) get_the_content() ) ) {
				echo '<div class="hakkinda__ek">';
				the_content();
				echo '</div>';
			}
		endwhile;
		?>
	</article>
</main>
<?php
get_footer();
