<?php
/**
 * Krytyczne błędy PHP (te, po których WordPress pokazuje „Na stronie wystąpił błąd krytyczny”) zapisywane do pliku
 * poza katalogiem publicznym: wp_bip_private_dir() + /bledy-php.log (dziennik serwera bywa niedostępny albo
 * rotowany co noc). Bez danych odwiedzających - data, metoda, adres strony, komunikat, plik i wiersz.
 * Plik większy niż 1 MB jest przenoszony do bledy-php.log.1. Ostatnie błędy widać w BIP → Bezpieczeństwo.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

function wp_bip_php_error_log(): string {
	$dir = wp_bip_private_dir();
	return '' !== $dir ? $dir . '/bledy-php.log' : '';
}

add_filter(
	'wp_php_error_message',
	function ( $message, $error ) {
		$file = wp_bip_php_error_log();
		if ( '' === $file ) {
			return $message;
		}
		if ( is_file( $file ) && filesize( $file ) > MB_IN_BYTES ) {
			@rename( $file, $file . '.1' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
		$where = str_replace( ABSPATH, '', (string) ( $error['file'] ?? '' ) ) . ':' . (int) ( $error['line'] ?? 0 );
		$text  = str_replace( array( "\n", ABSPATH ), array( "\n  ", '' ), (string) ( $error['message'] ?? '' ) );
		$line  = sprintf(
			"[%s] %s %s\n  %s\n",
			gmdate( 'Y-m-d H:i:s' ) . ' UTC',
			preg_replace( '/[^A-Z]/', '', strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'CLI' ) ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			mb_substr( preg_replace( '/[\x00-\x1F\x7F]/', '', (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ), 0, 300 ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			// Komunikat PHP zwykle zawiera już plik i wiersz - dopisywane tylko wtedy, gdy ich brak.
			str_contains( $text, $where ) ? $text : $text . ' (' . $where . ')'
		);
		@error_log( $line, 3, $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DevelopmentFunctions
		return $message;
	},
	10,
	2
);

/**
 * Pozycja diagnostyki „Błędy krytyczne PHP” (wektor 9): błędy z ostatnich 7 dni.
 */
function wp_bip_php_errors_check(): array {
	$title = __( 'Błędy krytyczne PHP', 'wp-bip' );
	$file  = wp_bip_php_error_log();
	if ( '' === $file ) {
		return wp_bip_sec_item( 'php_errors', 9, 'info', $title, __( 'Zapis błędów krytycznych wyłączony - brak katalogu poza katalogiem publicznym serwisu (zob. „Kopie zapasowe”).', 'wp-bip' ) );
	}
	$recent = array();
	$text   = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( preg_match_all( '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}) UTC\] [A-Z]* (\S*)\n  (.+)$/m', $text, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $row ) {
			if ( strtotime( $row[1] . ' UTC' ) > time() - 7 * DAY_IN_SECONDS ) {
				$recent[] = $row;
			}
		}
	}
	if ( ! $recent ) {
		return wp_bip_sec_item( 'php_errors', 9, 'ok', $title, __( 'Brak błędów krytycznych w ostatnich 7 dniach.', 'wp-bip' ) );
	}
	$last = end( $recent );
	return wp_bip_sec_item(
		'php_errors',
		9,
		'warning',
		$title,
		sprintf(
			/* translators: 1: liczba, 2: data, 3: adres, 4: komunikat */
			__( 'Błędów krytycznych w ostatnich 7 dniach: %1$d. Ostatni %2$s (strona %3$s): %4$s', 'wp-bip' ),
			count( $recent ),
			wp_bip_date( (int) strtotime( $last[1] . ' UTC' ), true ),
			'' !== $last[2] ? $last[2] : '/',
			mb_substr( $last[3], 0, 300 )
		),
		array(
			/* translators: %s: ścieżka pliku */
			sprintf( __( 'Pełna lista: %s. Błąd w pliku wtyczki - zaktualizuj lub wyłącz wtyczkę; błąd w motywie - zgłoś go dostawcy motywu.', 'wp-bip' ), $file ),
		)
	);
}
