<?php
/**
 * Strona główna z listą ostatnich wpisów (i domyślny szablon list).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

get_header();
wp_bip_layout_start();
?>
<h1 class="bip-list-title">
	<?php
	if ( is_home() && ! is_front_page() ) {
		single_post_title();
	} else {
		esc_html_e( 'Ostatnio dodane', 'wp-bip' );
		// Strzałka (obrócona w dół) wskazuje listę poniżej - dekoracyjna, ukryta przed czytnikami ekranu.
		echo wp_bip_icon( 'wdol', 'bip-icon--down' ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	?>
</h1>
<?php if ( have_posts() ) : ?>
	<div class="bip-entries">
		<?php
		while ( have_posts() ) {
			the_post();
			get_template_part( 'template-parts/entry' );
		}
		?>
	</div>
	<?php wp_bip_pagination(); ?>
<?php else : ?>
	<p><?php esc_html_e( 'Brak wpisów do wyświetlenia.', 'wp-bip' ); ?></p>
<?php endif; ?>
<?php
wp_bip_layout_end();
get_footer();
