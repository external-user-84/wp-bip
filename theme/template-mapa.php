<?php
/**
 * Template Name: Mapa strony
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

get_header();
wp_bip_layout_start();

while ( have_posts() ) :
	the_post();
	$wp_bip_cats  = wp_bip_sitemap_categories();
	$wp_bip_pages = wp_bip_sitemap_pages();
	?>
	<article id="post-<?php the_ID(); ?>" <?php post_class( 'bip-doc' ); ?>>
		<h1 class="bip-doc__title"><?php the_title(); ?></h1>
		<div class="entry-content">
			<?php the_content(); ?>
		</div>
		<div class="bip-sitemap">
			<?php if ( $wp_bip_cats ) : ?>
				<h2 class="bip-section-title"><?php esc_html_e( 'Działy i dokumenty', 'wp-bip' ); ?></h2>
				<?php echo $wp_bip_cats; // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php endif; ?>
			<?php if ( $wp_bip_pages ) : ?>
				<h2 class="bip-section-title"><?php esc_html_e( 'Strony', 'wp-bip' ); ?></h2>
				<?php echo $wp_bip_pages; // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php endif; ?>
		</div>
	</article>
	<?php
endwhile;

wp_bip_layout_end();
get_footer();
