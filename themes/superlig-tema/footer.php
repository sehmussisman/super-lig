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
			<li><?php esc_html_e( 'Puan durumu, maçlar ve kadrolar: ESPN (resmi olmayan herkese açık uçlar). Sunucumuz veriyi saatlik çeker; tarayıcınız ESPN’e bağlanmaz.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Kulüp kuruluş yılları ve stadyum koordinatları: Wikidata (CC0). Kapasiteler: Wikipedia, TFF stat sayfaları referanslı. Kulüp renkleri: Türkçe Wikipedia bilgi kutuları. Bu bilgiler resmi kaynaklarla doğrulanmaktadır.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'İl sınırları: alpers/Turkey-Maps-GeoJSON (Apache-2.0). 3D harita: MapLibre GL (BSD-3), altlık OpenFreeMap © OpenStreetMap katkıcıları (ODbL). Uydu görüntüsü © Esri, Maxar, Earthstar Geographics; arazi yüksekliği AWS Terrain Tiles. Harita karoları OpenFreeMap, Esri ve AWS sunucularından yüklendiği için IP adresiniz bu sunuculara iletilir. Fontlar: Inter ve Barlow Condensed (SIL OFL 1.1).', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Kulüp armaları yerine kulüp renkli monogramlar kullanılır.', 'superlig' ); ?></li>
		</ul>
	</div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
