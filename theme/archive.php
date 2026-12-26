<?php
/**
 * Archiwum: dział (kategoria), tag, data. Dział bez własnych wpisów pokazuje działy podrzędne.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

get_header();
wp_bip_layout_start();

if ( is_category() ) {
	$wp_bip_term  = get_queried_object();
	$wp_bip_names = array_map( 'get_cat_name', array_reverse( get_ancestors( $wp_bip_term->term_id, 'category' ) ) );
	$wp_bip_names[] = $wp_bip_term->name;
	/* translators: %s: ścieżka działu */
	$wp_bip_title = sprintf( __( 'Ostatnio dodane w dziale %s', 'wp-bip' ), implode( ' › ', $wp_bip_names ) );
} else {
	$wp_bip_title = wp_strip_all_tags( get_the_archive_title() );
}
?>
<h1 class="bip-list-title"><?php echo esc_html( $wp_bip_title ); ?></h1>
<?php if ( is_category() && category_description() ) : ?>
	<div class="bip-term-description"><?php echo wp_kses_post( category_description() ); ?></div>
<?php endif; ?>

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
	<?php
	$wp_bip_children = is_category() ? get_categories(
		array(
			'parent'     => get_queried_object_id(),
			'hide_empty' => false,
		)
	) : array();
	?>
	<?php if ( $wp_bip_children ) : ?>
		<div class="bip-subcategories">
			<h2 class="bip-subcategories__title"><?php esc_html_e( 'W tym dziale nie ma żadnych wpisów. Sprawdź działy podrzędne:', 'wp-bip' ); ?></h2>
			<ul class="bip-subcategories__list">
				<?php foreach ( $wp_bip_children as $wp_bip_child ) : ?>
					<li><a class="btn btn-outline-secondary btn-sm" href="<?php echo esc_url( get_category_link( $wp_bip_child ) ); ?>"><?php echo esc_html( $wp_bip_child->name ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php else : ?>
		<p class="bip-notice"><?php esc_html_e( 'Brak wpisów w tym dziale.', 'wp-bip' ); ?></p>
	<?php endif; ?>
<?php endif; ?>
<?php
wp_bip_layout_end();
get_footer();
