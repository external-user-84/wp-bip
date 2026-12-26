<?php
/**
 * Template Name: Redakcja BIP
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

get_header();
wp_bip_layout_start();

while ( have_posts() ) :
	the_post();
	?>
	<article id="post-<?php the_ID(); ?>" <?php post_class( 'bip-doc' ); ?>>
		<h1 class="bip-doc__title"><?php the_title(); ?></h1>
		<div class="entry-content">
			<?php the_content(); ?>
			<?php echo wp_bip_redakcja_html(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</div>
	</article>
	<?php
	get_template_part( 'template-parts/metryczka', null, array( 'post' => get_post() ) );
endwhile;

wp_bip_layout_end();
get_footer();
