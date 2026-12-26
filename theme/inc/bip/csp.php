<?php
/**
 * Zgłoszenia naruszeń Content-Security-Policy: przeglądarki odwiedzających zgłaszają, co na stronie zablokowała
 * polityka bezpieczeństwa (np. obrazek z adresu http, skrypt wstrzyknięty do treści, ramka spoza listy). Redakcja
 * widzi to w BIP → Bezpieczeństwo zamiast dowiadywać się od mieszkańców, że czegoś „nie widać”.
 *
 * - Odbiór: REST wp-bip/v1/csp (report-uri i Reporting API), bez IP i bez pełnych adresów – zablokowany adres
 *   skracany do serwera, strona do ścieżki.
 * - Jedna opcja, najwyżej 100 różnych zgłoszeń (dyrektywa + źródło); to samo zgłoszenie zapisywane najwyżej raz
 *   na godzinę (liczba = w ilu godzinach wystąpiło), starsze niż 30 dni wypadają. Zgłoszenia z dodatków przeglądarki
 *   (chrome-extension:…) są pomijane.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

const WP_BIP_CSP_OPTION = 'wp_bip_csp_raporty';

function wp_bip_csp_report_url(): string {
	return rest_url( 'wp-bip/v1/csp' );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'wp-bip/v1',
			'/csp',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_REST_Request $request ) {
					$type = strtolower( (string) strtok( (string) $request->get_header( 'content_type' ), ';' ) );
					if ( strlen( $request->get_body() ) > 16384 ) {
						return new WP_REST_Response( null, 413 );
					}
					if ( ! in_array( $type, array( 'application/csp-report', 'application/reports+json', 'application/json' ), true ) ) {
						return new WP_REST_Response( null, 415 );
					}
					// Najwyżej 20 zgłoszeń na godzinę z jednej puli adresów.
					if ( wp_bip_counter_incr( 'csp|' . wp_bip_client_ip_bucket(), HOUR_IN_SECONDS ) > 20 ) {
						return new WP_REST_Response( null, 429 );
					}
					$data = json_decode( $request->get_body(), true );
					// report-uri: { "csp-report": {…} }; Reporting API: [ { "type": "csp-violation", "body": {…} } ].
					$reports = isset( $data['csp-report'] ) ? array( $data['csp-report'] ) : array_column( array_filter( (array) $data, fn ( $r ) => 'csp-violation' === ( $r['type'] ?? '' ) ), 'body' );
					foreach ( array_slice( $reports, 0, 10 ) as $report ) {
						if ( is_array( $report ) ) {
							wp_bip_csp_store( $report );
						}
					}
					return new WP_REST_Response( null, 204 );
				},
			)
		);
	}
);

/**
 * Zapis jednego zgłoszenia.
 */
function wp_bip_csp_store( array $report ): void {
	$directive = sanitize_key( (string) ( $report['effective-directive'] ?? $report['effectiveDirective'] ?? $report['violated-directive'] ?? '' ) );
	$blocked   = (string) ( $report['blocked-uri'] ?? $report['blockedURL'] ?? '' );
	$document  = (string) ( $report['document-uri'] ?? $report['documentURL'] ?? '' );
	$page      = (string) wp_parse_url( $document, PHP_URL_PATH );
	// Tylko zgłoszenia ze stron tego serwisu (fałszywe zgłoszenia „z zewnątrz” nie dają fałszywych alarmów).
	if ( strtolower( (string) wp_parse_url( $document, PHP_URL_HOST ) ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
		return;
	}
	if ( '' === $directive || preg_match( '#^(chrome|moz|safari(-web)?|ms-browser)-extension#i', $blocked ) ) {
		return;
	}
	$host    = wp_parse_url( $blocked, PHP_URL_HOST );
	$blocked = $host ? wp_parse_url( $blocked, PHP_URL_SCHEME ) . '://' . $host : sanitize_key( mb_substr( $blocked, 0, 20 ) );
	$key     = mb_substr( $directive . ' ' . $blocked, 0, 200 );
	$all     = wp_bip_csp_reports();
	$row     = $all[ $key ] ?? array( 'n' => 0, 'last' => 0 );
	if ( time() - (int) $row['last'] < HOUR_IN_SECONDS ) {
		return;
	}
	if ( ! isset( $all[ $key ] ) && count( $all ) >= 100 ) {
		// Pełna lista: nowe zgłoszenie wypiera najstarsze jednorazowe; gdy takich brak – jest pomijane.
		$single = array_filter( $all, fn ( $r ) => (int) $r['n'] <= 1 );
		if ( ! $single ) {
			return;
		}
		uasort( $single, fn ( $a, $b ) => $a['last'] <=> $b['last'] );
		unset( $all[ array_key_first( $single ) ] );
	}
	$all[ $key ] = array(
		'directive' => $directive,
		'blocked'   => $blocked,
		'page'      => mb_substr( sanitize_text_field( rawurldecode( $page ) ), 0, 200 ),
		'n'         => (int) $row['n'] + 1,
		'last'      => time(),
	);
	update_option( WP_BIP_CSP_OPTION, $all, false );
}

/**
 * Zgłoszenia z ostatnich 30 dni, najnowsze na początku.
 */
function wp_bip_csp_reports(): array {
	$all = array_filter( (array) get_option( WP_BIP_CSP_OPTION, array() ), fn ( $r ) => is_array( $r ) && (int) ( $r['last'] ?? 0 ) > time() - 30 * DAY_IN_SECONDS );
	uasort( $all, fn ( $a, $b ) => $b['last'] <=> $a['last'] );
	return $all;
}

/**
 * Pozycja diagnostyki „Zablokowane przez CSP” (wektor 5).
 */
function wp_bip_csp_check(): array {
	$title   = __( 'Treści zablokowane przez CSP', 'wp-bip' );
	$reports = wp_bip_csp_reports();
	if ( ! $reports ) {
		return wp_bip_sec_item( 'csp_reports', 5, 'ok', $title, __( 'Przeglądarki odwiedzających nie zgłosiły w ostatnich 30 dniach żadnych zablokowanych treści.', 'wp-bip' ) );
	}
	$list = array();
	foreach ( array_slice( $reports, 0, 15 ) as $r ) {
		/* translators: 1: źródło, 2: dyrektywa, 3: strona, 4: data */
		$list[] = sprintf( __( '%1$s (%2$s) na stronie %3$s, ostatnio %4$s', 'wp-bip' ), $r['blocked'], $r['directive'], '' !== $r['page'] ? $r['page'] : '/', wp_bip_date( (int) $r['last'], true ) );
	}
	return wp_bip_sec_item(
		'csp_reports',
		5,
		'info',
		$title,
		/* translators: 1: liczba, 2: lista */
		sprintf( __( 'Treści zablokowane w przeglądarkach odwiedzających w ostatnich 30 dniach (różnych zgłoszeń: %1$d): %2$s.', 'wp-bip' ), count( $reports ), implode( '; ', $list ) ),
		array(
			__( 'frame-src – ramka z serwisu spoza listy: jeśli serwis jest zaufany, dopisz go w BIP → Ustawienia → „Serwisy, z których można osadzać ramki”.', 'wp-bip' ),
			__( 'img-src z adresem http:// – obrazek wstawiony z nieszyfrowanego adresu: wgraj go do biblioteki mediów albo użyj adresu https.', 'wp-bip' ),
			__( 'script-src z obcym serwerem – skrypt, którego motyw nie wstawia: sprawdź wtyczki i treść wskazanej strony (to może być ślad włamania).', 'wp-bip' ),
		)
	);
}
