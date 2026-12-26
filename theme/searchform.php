<?php
/**
 * Wyszukiwarka. Pole w nagłówku ma stały identyfikator (cel skrótu „Przejdź do wyszukiwarki”).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

$wp_bip_search_id = did_action( 'wp_bip_search_form' ) ? wp_unique_id( 'bip-szukaj-' ) : 'bip-szukaj';
do_action( 'wp_bip_search_form' );
?>
<form role="search" method="get" class="bip-search" action="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( $args['aria_label'] ?? __( 'Wyszukiwarka', 'wp-bip' ) ); ?>">
	<label for="<?php echo esc_attr( $wp_bip_search_id ); ?>" class="visually-hidden"><?php esc_html_e( 'Wpisz szukaną frazę', 'wp-bip' ); ?></label>
	<div class="input-group">
		<input type="search" id="<?php echo esc_attr( $wp_bip_search_id ); ?>" class="form-control" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php esc_attr_e( 'Wpisz szukaną frazę', 'wp-bip' ); ?>" maxlength="200" autocomplete="off" enterkeyhint="search">
		<button class="btn btn-primary" type="submit"><?php esc_html_e( 'Szukaj', 'wp-bip' ); ?> <?php echo wp_bip_icon( 'szukaj' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
	</div>
</form>
