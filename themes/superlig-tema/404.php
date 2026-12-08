<?php
/**
 * Bulunamadı sayfası.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="icerik" class="yok-sayfa container">
	<span class="yok-sayfa__kod" aria-hidden="true">404</span>
	<h1><?php esc_html_e( 'Ofsayt!', 'superlig' ); ?></h1>
	<p class="hero__lead" style="margin-inline:auto"><?php esc_html_e( 'Aradığınız sayfa sahada değil. Kulüp ligden ayrılmış ya da adres yanlış yazılmış olabilir.', 'superlig' ); ?></p>
	<p>
		<a class="dugme" style="flex:0 0 auto" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Haritaya dön', 'superlig' ); ?></a>
	</p>
	<?php if ( get_post_type_archive_link( 'takim' ) ) : ?>
		<p><a href="<?php echo esc_url( get_post_type_archive_link( 'takim' ) ); ?>"><?php esc_html_e( 'Tüm kulüpleri gör', 'superlig' ); ?></a></p>
	<?php endif; ?>
</main>
<?php
get_footer();
