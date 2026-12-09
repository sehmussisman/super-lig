<?php
/**
 * İstatistik lider listesi (gol / asist / kart). İlk sıradaki büyük kart, diğerleri satır.
 *
 * @package Superlig_Tema
 *
 * @var array $args { @type string $baslik, @type array $liste, @type string $alan goals|assists|kart, @type string $birim }
 */

defined( 'ABSPATH' ) || exit;

$superlig_list  = $args['liste'] ?? array();
$superlig_field = (string) ( $args['alan'] ?? 'goals' );
if ( ! $superlig_list ) {
	return;
}
$superlig_value = static function ( array $p ) use ( $superlig_field ): string {
	if ( 'kart' === $superlig_field ) {
		return sprintf( '%d S · %d K', (int) $p['yellow'], (int) $p['red'] );
	}
	return (string) (int) $p[ $superlig_field ];
};
?>
<article class="lider lider--<?php echo esc_attr( $superlig_field ); ?>">
	<h3 class="lider__baslik"><?php echo esc_html( $args['baslik'] ?? '' ); ?></h3>
	<ol class="lider__liste">
		<?php foreach ( $superlig_list as $superlig_i => $superlig_p ) : ?>
			<li class="lider__satir<?php echo 0 === $superlig_i ? ' lider__satir--bir' : ''; ?>" style="<?php echo $superlig_p['kulup'] ? superlig_theme_club_style( $superlig_p['kulup'] ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr ile döner. ?>">
				<span class="lider__sira num"><?php echo (int) $superlig_i + 1; ?></span>
				<?php if ( $superlig_p['kulup'] ) : ?>
					<?php superlig_theme_badge( $superlig_p['kulup'], 'mini' ); ?>
				<?php endif; ?>
				<span class="lider__govde">
					<span class="lider__ad"><?php echo esc_html( $superlig_p['name'] ); ?></span>
					<span class="lider__kulup"><?php echo esc_html( $superlig_p['kulup']['ad'] ?? '' ); ?></span>
				</span>
				<span class="lider__deger num"><?php echo esc_html( $superlig_value( $superlig_p ) ); ?><?php if ( '' !== ( $args['birim'] ?? '' ) ) : ?><small><?php echo esc_html( $args['birim'] ); ?></small><?php endif; ?></span>
			</li>
		<?php endforeach; ?>
	</ol>
</article>
