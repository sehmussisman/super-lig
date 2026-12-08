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
			<li><?php esc_html_e( 'Kulüp kuruluş yılları ve stadyum koordinatları: Wikidata (CC0). Kapasiteler: Wikipedia, TFF stat sayfaları referanslı. Kulüp renkleri: Türkçe Wikipedia bilgi kutuları. Bu bilgiler resmi kaynaklarla doğrulanmaktadır.', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'İl sınırları: alpers/Turkey-Maps-GeoJSON (Apache-2.0). Harita: Leaflet (BSD-2). Fontlar: Inter ve Barlow Condensed (SIL OFL 1.1).', 'superlig' ); ?></li>
			<li><?php esc_html_e( 'Kulüp armaları yerine kulüp renkli monogramlar kullanılır.', 'superlig' ); ?></li>
		</ul>
	</div>
</footer>

<div class="alt-panel" data-alt-panel hidden role="dialog" aria-label="<?php esc_attr_e( 'Kulüp kartı', 'superlig' ); ?>"></div>

<?php wp_footer(); ?>
</body>
</html>
