<?php
/**
 * Wyniki wyszukiwania.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

get_header();
wp_bip_layout_start();

global $wp_query;
$wp_bip_found = (int) $wp_query->found_posts;
?>
<h1 class="bip-doc__title"><?php esc_html_e( 'Wyniki wyszukiwania:', 'wp-bip' ); ?> <span class="bip-query">„<?php echo esc_html( get_search_query( false ) ); ?>”</span></h1>
<p class="bip-search-count" role="status">
	<?php
	if ( $wp_bip_found ) {
		/* translators: %s: liczba wyników */
		printf( esc_html( _n( 'Znaleziono %s wynik.', 'Znaleziono %s wyników.', $wp_bip_found, 'wp-bip' ) ), esc_html( number_format_i18n( $wp_bip_found ) ) );
	} else {
		esc_html_e( 'Nie znaleziono informacji pasujących do zapytania.', 'wp-bip' );
	}
	?>
</p>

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
	<p><?php esc_html_e( 'Spróbuj użyć innych lub mniej szczegółowych słów albo skorzystaj z mapy strony.', 'wp-bip' ); ?></p>
	<?php get_search_form( array( 'aria_label' => __( 'Wyszukaj ponownie', 'wp-bip' ) ) ); ?>
<?php endif; ?>
<?php
wp_bip_layout_end();
get_footer();
