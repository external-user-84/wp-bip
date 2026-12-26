<?php
/**
 * Drobne dostosowania panelu pod pracę redakcji BIP.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

// Nowi użytkownicy bez paska narzędzi na stronie (redaktor może go włączyć w profilu).
add_action( 'user_register', fn ( $user_id ) => update_user_meta( $user_id, 'show_admin_bar_front', 'false' ) );

/**
 * Strony wymagane oznaczone na liście stron.
 */
add_filter(
	'display_post_states',
	function ( array $states, WP_Post $post ) {
		if ( 'page' !== $post->post_type ) {
			return $states;
		}
		foreach ( array_keys( wp_bip_required_pages() ) as $key ) {
			$page = wp_bip_required_page( $key );
			if ( $page && $page->ID === $post->ID ) {
				$states['wp_bip'] = __( 'Strona wymagana BIP', 'wp-bip' );
				break;
			}
		}
		return $states;
	},
	10,
	2
);

/**
 * Kolumna „Metryczka” na listach wpisów i stron – od razu widać informacje bez kompletu danych.
 */
foreach ( array( 'post', 'page' ) as $wp_bip_type ) {
	add_filter(
		"manage_{$wp_bip_type}_posts_columns",
		function ( array $columns ) {
			$columns['wp_bip_metryczka'] = __( 'Metryczka', 'wp-bip' );
			return $columns;
		}
	);
	add_action(
		"manage_{$wp_bip_type}_posts_custom_column",
		function ( string $column, int $post_id ) {
			if ( 'wp_bip_metryczka' !== $column ) {
				return;
			}
			// Krótkie nazwy pól metryczki (pełne etykiety są w meta boksie).
			$short   = array(
				'bip_podmiot'             => __( 'podmiot', 'wp-bip' ),
				'bip_osoba_sporzadzajaca' => __( 'osoba odpowiedzialna', 'wp-bip' ),
				'bip_data_wytworzenia'    => __( 'data wytworzenia', 'wp-bip' ),
			);
			$missing = array();
			foreach ( wp_bip_metryczka_fields() as $field => [ $meta ] ) {
				if ( '' === (string) get_post_meta( $post_id, $meta, true ) ) {
					$missing[] = $short[ $field ] ?? $field;
				}
			}
			$details = $missing
				/* translators: %s: lista brakujących pól */
				? sprintf( __( 'brakuje: %s', 'wp-bip' ), implode( ', ', $missing ) )
				: __( 'metryczka kompletna', 'wp-bip' );

			// Dokument nieopublikowany: najpierw jego stan, pod spodem – czy metryczka jest gotowa do publikacji.
			// Klasy: wp-bip-status--draft, wp-bip-status--pending, wp-bip-status--future.
			$states = array(
				'draft'   => __( 'Szkic', 'wp-bip' ),
				'pending' => __( 'Oczekuje na publikację', 'wp-bip' ),
				'future'  => __( 'Zaplanowany', 'wp-bip' ),
			);
			$status = (string) get_post_status( $post_id );
			if ( isset( $states[ $status ] ) ) {
				echo '<span class="wp-bip-status wp-bip-status--' . esc_attr( $status ) . '">' . esc_html( $states[ $status ] ) . '</span>'
					. '<br><small class="wp-bip-status-note' . ( $missing ? ' wp-bip-status-note--warn' : '' ) . '">' . esc_html( $details ) . '</small>';
				return;
			}
			echo $missing
				? '<span class="wp-bip-status wp-bip-status--warn">' . esc_html__( 'Niekompletna', 'wp-bip' ) . '</span><br><small class="wp-bip-status-note wp-bip-status-note--warn">' . esc_html( $details ) . '</small>'
				: '<span class="wp-bip-status wp-bip-status--ok">' . esc_html__( 'Kompletna', 'wp-bip' ) . '</span>';
		},
		10,
		2
	);
}
unset( $wp_bip_type );
