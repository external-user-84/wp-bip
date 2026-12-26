<?php
/**
 * Pozycja na liście wpisów (strona główna, dział, wyszukiwarka).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

$wp_bip_excerpt = post_password_required() ? '' : trim( (string) get_post_field( 'post_excerpt', get_the_ID() ) );
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'bip-entry' ); ?>>
	<h2 class="bip-entry__title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
	<p class="bip-entry__meta">
		<?php echo wp_bip_time( get_post()->post_date ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php if ( 'page' === get_post_type() ) : ?>
			<span class="bip-entry__type"><?php esc_html_e( 'Strona', 'wp-bip' ); ?></span>
		<?php endif; ?>
	</p>
	<?php if ( '' !== $wp_bip_excerpt ) : ?>
		<p class="bip-entry__excerpt"><?php echo esc_html( wp_strip_all_tags( $wp_bip_excerpt ) ); ?></p>
	<?php endif; ?>
	<p class="bip-entry__more">
		<a class="btn btn-warning btn-sm" href="<?php the_permalink(); ?>"><?php esc_html_e( 'Czytaj całość', 'wp-bip' ); ?><span class="visually-hidden">: <?php the_title(); ?></span></a>
	</p>
</article>
