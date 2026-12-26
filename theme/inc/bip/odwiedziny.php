<?php
/**
 * Licznik odwiedzin informacji. Zliczanie po stronie przeglądarki (navigator.sendBeacon do REST API),
 * więc działa także z pamięcią podręczną stron i pomija większość botów. Ta sama karta liczy się raz
 * (sessionStorage), a z jednego adresu ta sama informacja - raz na godzinę (wp_bip_visit_first()).
 * Bez ciasteczek i bez zapisywania adresów IP. Adres licznika w stronie jest podpisany (wp_bip_visit_sig()).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'wp-bip/v1',
			'/odwiedziny/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array( 'sanitize_callback' => 'absint' ),
				),
				'callback'            => function ( WP_REST_Request $request ) {
					$id   = (int) $request['id'];
					$post = get_post( $id );
					if ( ! wp_bip_option( 'licznik' ) || ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, wp_bip_post_types(), true ) || post_password_required( $post ) ) {
						return new WP_Error( 'wp_bip_odwiedziny', 'Brak informacji.', array( 'status' => 404 ) );
					}
					// Podpis z adresu w stronie (z ostatnich 8 dni - strony bywają tyle w pamięci podręcznej) - licznika
					// nie da się wołać „z palca” bez pobrania strony.
					$sig   = (string) $request->get_param( 'p' );
					$valid = false;
					for ( $d = 0; $d <= 8 && ! $valid; $d++ ) {
						$valid = hash_equals( wp_bip_visit_sig( $id, $d ), $sig );
					}
					if ( ! $valid ) {
						return array( 'odwiedziny' => (int) get_post_meta( $id, '_bip_odwiedziny', true ) );
					}
					return array( 'odwiedziny' => wp_bip_visit_first( $id ) ? wp_bip_count_visit( $id ) : (int) get_post_meta( $id, '_bip_odwiedziny', true ) );
				},
			)
		);
	}
);

/**
 * Czy to pierwsze w tej godzinie wejście z tego adresu (IPv6 - pula /64) na tę informację. Powtórzone żądania,
 * np. pętla nabijająca licznik, kończą się odczytem bez zapisu do bazy; po 300 różnych informacjach w godzinę
 * (przeglądanie przez robota) adres przestaje być liczony. Adresu IP nie zapisujemy - klucz to skrót z solą.
 */
function wp_bip_visit_first( int $post_id ): bool {
	// IPv6 - pula /48 (przydział jednego łącza), żeby jedno łącze nie dawało tysięcy „różnych” odwiedzających.
	$key  = 'wp_bip_odw_' . substr( wp_hash( wp_bip_client_ip_bucket( 48 ) . '|' . gmdate( 'YmdH' ) ), 0, 24 );
	$seen = get_transient( $key );
	$seen = is_array( $seen ) ? $seen : array();
	if ( in_array( $post_id, $seen, true ) || count( $seen ) >= 300 ) {
		return false;
	}
	// Najwyżej 5000 nowych odwiedzających na godzinę (tyle wierszy w tabeli opcji) - zalew z wielu adresów
	// zatrzymuje liczenie do następnej godziny zamiast zapychać bazę.
	if ( ! $seen && wp_bip_counter_incr( 'odw_new|' . gmdate( 'YmdH' ), HOUR_IN_SECONDS ) > (int) apply_filters( 'wp_bip_visit_hourly_cap', 5000 ) ) {
		return false;
	}
	$seen[] = $post_id;
	set_transient( $key, $seen, HOUR_IN_SECONDS );
	return true;
}

/**
 * Atomowe zwiększenie licznika.
 */
function wp_bip_count_visit( int $post_id ): int {
	global $wpdb;
	$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS UNSIGNED) + 1 WHERE post_id = %d AND meta_key = '_bip_odwiedziny'", $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $updated ) {
		add_post_meta( $post_id, '_bip_odwiedziny', 1, true );
	}
	wp_cache_delete( $post_id, 'post_meta' );
	return (int) get_post_meta( $post_id, '_bip_odwiedziny', true );
}

/**
 * Atrybut dla skryptu motywu - adres licznika bieżącej informacji.
 */
function wp_bip_visit_attr( WP_Post $post ): string {
	if ( ! wp_bip_option( 'licznik' ) || is_preview() || wp_bip_current_revision() ) {
		return '';
	}
	return ' data-bip-visit="' . esc_url( add_query_arg( 'p', wp_bip_visit_sig( $post->ID, 0 ), rest_url( 'wp-bip/v1/odwiedziny/' . $post->ID ) ) ) . '"';
}

/** Podpis adresu licznika: HMAC(ID + dzień), przyjmowany przez 8 dni. */
function wp_bip_visit_sig( int $post_id, int $days_ago ): string {
	return substr( hash_hmac( 'sha256', $post_id . '|' . gmdate( 'Ymd', time() - $days_ago * DAY_IN_SECONDS ), wp_salt( 'nonce' ) ), 0, 16 );
}
