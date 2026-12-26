<?php
/**
 * Panel boczny: menu podmiotowe i przedmiotowe (na telefonie przenoszone do menu w nagłówku), informacje o jednostce, widżety.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;
?>
<aside class="bip-sidebar" aria-label="<?php esc_attr_e( 'Panel boczny', 'wp-bip' ); ?>">
	<div class="bip-sidebar__menus" data-bip-menus>
		<?php
		foreach ( array(
			'menu_podmiotowe'   => array( 'menu-podmiotowe', __( 'Menu podmiotowe', 'wp-bip' ) ),
			'menu_przedmiotowe' => array( 'menu-przedmiotowe', __( 'Menu przedmiotowe', 'wp-bip' ) ),
		) as $wp_bip_location => [ $wp_bip_id, $wp_bip_label ] ) :
			if ( ! has_nav_menu( $wp_bip_location ) ) {
				continue;
			}
			?>
			<nav class="bip-box" id="<?php echo esc_attr( $wp_bip_id ); ?>" aria-labelledby="<?php echo esc_attr( $wp_bip_id ); ?>-tytul" tabindex="-1">
				<h2 class="bip-box__title" id="<?php echo esc_attr( $wp_bip_id ); ?>-tytul"><?php echo esc_html( $wp_bip_label ); ?></h2>
				<?php wp_bip_menu( $wp_bip_location, array( 'items_wrap' => '<ul class="bip-nav">%3$s</ul>' ) ); ?>
			</nav>
		<?php endforeach; ?>
	</div>

	<?php $wp_bip_dane = wp_bip_dane_html(); ?>
	<?php if ( $wp_bip_dane ) : ?>
		<section class="bip-contact" aria-labelledby="bip-kontakt-tytul">
			<h2 class="bip-side-title bip-side-title--icon" id="bip-kontakt-tytul"><?php echo wp_bip_icon( 'informacje' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php esc_html_e( 'Informacje o jednostce', 'wp-bip' ); ?></h2>
			<?php echo $wp_bip_dane; // phpcs:ignore WordPress.Security.EscapeOutput -- escapowane w wp_bip_dane_html(). ?>
		</section>
	<?php endif; ?>

	<?php if ( is_active_sidebar( 'bip_sidebar_widgets' ) ) : ?>
		<div class="bip-widgets">
			<?php dynamic_sidebar( 'bip_sidebar_widgets' ); ?>
		</div>
	<?php endif; ?>
</aside>
