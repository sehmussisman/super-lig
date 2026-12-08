<?php
/**
 * Yedek şablon: daha özel bir şablon bulunamadığında WordPress bunu kullanır.
 *
 * Asıl sayfalar (front-page.php, single-takim.php ...) ilgili fazlarda eklenecek.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>

<main id="icerik" class="site-main">
	<?php if ( have_posts() ) : ?>
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
				<h2><a href="<?php echo esc_url( get_permalink() ); ?>"><?php the_title(); ?></a></h2>
				<?php the_excerpt(); ?>
			</article>
		<?php endwhile; ?>
	<?php else : ?>
		<p><?php esc_html_e( 'Henüz içerik yok.', 'superlig' ); ?></p>
	<?php endif; ?>
</main>

<?php
get_footer();
