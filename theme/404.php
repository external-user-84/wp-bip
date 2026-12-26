<?php
/**
 * Nie znaleziono strony.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

get_header();
wp_bip_layout_start();
?>
<h1 class="bip-doc__title"><?php esc_html_e( 'Nie znaleziono strony', 'wp-bip' ); ?></h1>
<p><?php esc_html_e( 'Strona, której szukasz, nie istnieje lub została przeniesiona. Skorzystaj z wyszukiwarki, menu albo mapy strony.', 'wp-bip' ); ?></p>
<?php get_search_form( array( 'aria_label' => __( 'Wyszukiwarka na stronie błędu', 'wp-bip' ) ) ); ?>
<p class="mt-3"><a class="btn btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Wróć na stronę główną', 'wp-bip' ); ?></a></p>
<?php
wp_bip_layout_end();
get_footer();
