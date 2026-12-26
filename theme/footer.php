<?php
/**
 * Stopka: stałe menu ze stronami wymaganymi (inc/bip/odnosniki.php) i prawa autorskie.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

$wp_bip_footer_links = wp_bip_footer_links();
?>
<footer class="bip-footer" id="stopka" tabindex="-1">
	<?php if ( $wp_bip_footer_links ) : ?>
		<div class="bip-footer__menu">
			<div class="container">
				<nav aria-label="<?php esc_attr_e( 'Menu w stopce', 'wp-bip' ); ?>">
					<?php wp_bip_render_links( $wp_bip_footer_links, 'menu_stopki', 'bip-footer-nav' ); ?>
				</nav>
			</div>
		</div>
	<?php endif; ?>
	<div class="bip-footer__info">
		<div class="container">
			<p class="mb-0">
				&copy; <?php echo esc_html( wp_bip_podmiot() ); ?> <?php echo esc_html( wp_date( 'Y' ) ); ?>
			</p>
		</div>
	</div>
</footer>

<a href="#" class="bip-totop" data-bip-totop hidden>
	<?php echo wp_bip_icon( 'gora' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
	<span class="visually-hidden"><?php esc_html_e( 'Przewiń do góry strony', 'wp-bip' ); ?></span>
</a>
<?php wp_footer(); ?>
</body>
</html>
