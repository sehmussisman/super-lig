<?php
/**
 * Sayfa sonu: veri kaynakları ve lisanslar.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;
?>
<footer class="site-footer">
	<div class="container">
		<h2><?php esc_html_e( 'Veri kaynakları', 'superlig' ); ?></h2>
		<ul>
			<li><?php esc_html_e( 'Puan durumu, maçlar, kadrolar ve oyuncu istatistikleri (gol, asist, kart): ESPN (resmi olmayan herkese açık uçlar). Sunucumuz veriyi saatlik çeker; tarayıcınız ESPN’e bağlanmaz.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Teknik direktör, başkan, kupa sayıları ve yılları, bu sezonun transferleri ve TFF harcama limitleri: Wikipedia (İngilizce ve Türkçe). Kulüp tarihçeleri Türkçe Wikipedia’dan alıntıdır (CC BY-SA 4.0); her bölümün altında kaynak sayfası ve tarih yazar. Sunucumuz bu veriyi haftalık günceller.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Kulüp kuruluş yılları: Wikidata (CC0). Stadyum konumları: OpenStreetMap stadyum alanlarının merkezi (© OpenStreetMap katkıcıları, ODbL). Kapasiteler: Wikipedia, TFF stat sayfaları referanslı. Kulüp renkleri: Türkçe Wikipedia bilgi kutuları.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Oyuncu fotoğrafları, doğum tarihleri ve kariyer geçmişleri: Wikidata (CC0) ve Wikimedia Commons. Yalnızca serbest lisanslı fotoğraflar kullanılır; fotoğrafçı ve lisans her oyuncunun penceresinde yazar. Fotoğrafı olmayan oyuncular için baş harf gösterilir. Piyasa değerleri sitemizde tutulmaz; oyuncu penceresindeki bağlantı Transfermarkt’ın kendi sayfasını açar.', 'superlig' ); ?></li>
			<?php if ( '1' === get_option( 'superlig_show_crests', '0' ) ) : ?>
				<li><?php esc_html_e( 'Kulüp armaları: Wikipedia bilgi kutularındaki dosyalar. Armalar kulüplerin tescilli markalarıdır ve yalnızca kulübü tanıtmak için gösterilir; bir kez indirilip sunucumuzdan sunulur. Arması olmayan kulüpte kulüp renkli monogram kullanılır.', 'superlig' ); ?></li>
			<?php else : ?>
				<li><?php esc_html_e( 'Kulüp armaları yerine kulüp renkli monogramlar kullanılır.', 'superlig' ); ?></li>
			<?php endif; ?>
			<li><?php esc_html_e( 'Harita: MapLibre GL (BSD-3). Uydu görünümü © Esri, Maxar, Earthstar Geographics; arazi yüksekliği AWS Terrain Tiles; yol ve yer adları ile “Harita” görünümü OpenFreeMap © OpenStreetMap katkıcıları (ODbL). İl sınırları: alpers/Turkey-Maps-GeoJSON (Apache-2.0). Harita karoları OpenFreeMap, Esri ve AWS sunucularından yüklendiği için IP adresiniz bu sunuculara iletilir.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Fontlar: Inter ve Barlow Condensed (SIL OFL 1.1), sunucumuzdan yüklenir. Elle girilen bilgiler resmi kaynaklarla doğrulanmaktadır.', 'superlig' ); ?></li>
		</ul>
	</div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
