<?php
/**
 * Sayfa başı: <head> ve site üst şeridi.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<?php /* Klavye ve ekran okuyucu kullanıcıları için: menüyü atlayıp içeriğe geç. Görsel stili Faz 1'de. */ ?>
<a class="skip-link" href="#icerik"><?php esc_html_e( 'İçeriğe atla', 'superlig' ); ?></a>

<header class="site-header">
	<a class="site-header__brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
		<?php bloginfo( 'name' ); ?>
	</a>
</header>
