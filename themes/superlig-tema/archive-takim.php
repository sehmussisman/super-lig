<?php
/**
 * Kulüpler arşivi: /takim/
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;

get_header();

$superlig_teams = superlig_theme_has_core() ? superlig_get_teams() : array();
?>
<main id="icerik" class="section container">
	<span class="eyebrow"><?php echo esc_html( superlig_theme_has_core() ? superlig_active_season() : '' ); ?></span>
	<h1><?php esc_html_e( 'Kulüpler', 'superlig' ); ?></h1>
	<p class="hero__lead"><?php echo esc_html( sprintf( /* translators: %d: kulüp sayısı */ __( 'Bu sezon Süper Lig\'de mücadele eden %d kulüp.', 'superlig' ), count( $superlig_teams ) ) ); ?></p>

	<?php if ( empty( $superlig_teams ) ) : ?>
		<?php superlig_theme_empty( __( 'Henüz kulüp yok', 'superlig' ), __( 'Panelden kulüp ekleyin veya içe aktarma komutunu çalıştırın.', 'superlig' ) ); ?>
	<?php else : ?>
		<?php get_template_part( 'template-parts/kulup-izgara', null, array( 'teams' => $superlig_teams ) ); ?>
	<?php endif; ?>
</main>
<?php
get_footer();
