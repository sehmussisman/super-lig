<?php
/**
 * Sayfa başı: <head> ve site üst şeridi.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;

$superlig_archive_url = get_post_type_archive_link( 'takim' );
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#0B1220">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<a class="skip-link" href="#icerik"><?php esc_html_e( 'İçeriğe atla', 'superlig' ); ?></a>

<header class="site-header">
	<div class="container site-header__inner">
		<a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php esc_attr_e( 'SL Süper Lig Atlası — ana sayfa', 'superlig' ); ?>">
			<span class="brand__mark" aria-hidden="true">SL</span>
			<span class="brand__name"><?php esc_html_e( 'Süper Lig Atlası', 'superlig' ); ?></span>
		</a>
		<nav class="site-nav" aria-label="<?php esc_attr_e( 'Ana menü', 'superlig' ); ?>">
			<ul>
				<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>" <?php echo is_front_page() ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Harita', 'superlig' ); ?></a></li>
				<?php if ( $superlig_archive_url ) : ?>
					<li><a href="<?php echo esc_url( $superlig_archive_url ); ?>" <?php echo ( is_post_type_archive( 'takim' ) || is_singular( 'takim' ) ) ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Kulüpler', 'superlig' ); ?></a></li>
				<?php endif; ?>
			</ul>
		</nav>
	</div>
</header>
