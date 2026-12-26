<?php
/**
 * Aktualizacje motywu z bip.com.pl.
 *
 * WordPress pyta o aktualizacje motywów tylko wordpress.org. Nagłówek „Update URI: https://bip.com.pl/”
 * w style.css sprawia, że wordpress.org pomija ten motyw (nikt nie podsunie „aktualizacji” cudzego motywu
 * o tej samej nazwie katalogu), a WordPress woła filtr `update_themes_bip.com.pl` – tu odpowiadamy danymi
 * z pliku wersji na bip.com.pl. Dalej działa zwykły mechanizm WordPressa: komunikat o nowej wersji,
 * przycisk „Zaktualizuj”, automatyczne aktualizacje.
 *
 * - Zapytania (plik wersji i pobranie paczki) nie zawierają adresu serwisu: własny User-Agent zamiast
 *   domyślnego „WordPress/x; adres strony”.
 * - Paczka musi leżeć w https://bip.com.pl/pobierz/, a przed rozpakowaniem sprawdzamy jej sumę SHA-256
 *   z pliku wersji – uszkodzony albo podmieniony plik nie zostanie zainstalowany.
 * - Wyłączenie: define( 'WP_BIP_DISABLE_UPDATE_CHECK', true ); w wp-config.php (wtedy motyw nie łączy się
 *   z bip.com.pl wcale, a o nowych wersjach trzeba dowiadywać się z https://bip.com.pl/zmiany/).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

const WP_BIP_UPDATE_URL     = 'https://bip.com.pl/api/wersja.json';
const WP_BIP_UPDATE_PACKAGE = 'https://bip.com.pl/pobierz/';
const WP_BIP_UPDATE_OPTION  = 'wp_bip_aktualizacja';

/**
 * Czy sprawdzanie aktualizacji jest włączone.
 */
function wp_bip_update_enabled(): bool {
	return ! ( defined( 'WP_BIP_DISABLE_UPDATE_CHECK' ) && WP_BIP_DISABLE_UPDATE_CHECK );
}

/**
 * Odpowiedź na pytanie WordPressa o aktualizację motywu z nagłówkiem Update URI na bip.com.pl.
 *
 * @param array|false $update     Dane aktualizacji (domyślnie false).
 * @param array       $theme_data Nagłówki motywu.
 * @param string      $stylesheet Katalog motywu.
 * @return array|false
 */
function wp_bip_update_check( $update, $theme_data, $stylesheet ) {
	if ( ! wp_bip_update_enabled() || get_template() !== $stylesheet ) {
		return $update; // Tylko katalog, z którego działa ten motyw (także jako nadrzędny).
	}
	$data = wp_bip_update_fetch();
	if ( null === $data ) {
		return $update;
	}
	return array(
		'theme'        => $stylesheet,
		'version'      => $data['version'],
		'url'          => $data['url'],
		'package'      => $data['package'],
		'requires'     => $data['requires'],
		'requires_php' => $data['requires_php'],
		'tested'       => $data['tested'],
	);
}
add_filter( 'update_themes_bip.com.pl', 'wp_bip_update_check', 10, 3 );

/**
 * Pobiera i sprawdza plik wersji z bip.com.pl. Zapamiętuje paczkę i jej sumę do weryfikacji przy pobieraniu.
 *
 * @return array{version:string,package:string,sha256:string,url:string,requires:string,requires_php:string,tested:string}|null
 */
function wp_bip_update_fetch(): ?array {
	$response = wp_safe_remote_get(
		WP_BIP_UPDATE_URL,
		array(
			'timeout'     => wp_doing_cron() ? 15 : 5,
			'redirection' => 0,
			'user-agent'  => 'wp-bip/' . WP_BIP_VERSION,
			'headers'     => array( 'Accept' => 'application/json' ),
		)
	);
	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return null;
	}
	$raw = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $raw ) ) {
		return null;
	}
	$data = array(
		'version'      => (string) ( $raw['version'] ?? '' ),
		'package'      => (string) ( $raw['package'] ?? '' ),
		'sha256'       => strtolower( (string) ( $raw['sha256'] ?? '' ) ),
		'url'          => (string) ( $raw['url'] ?? '' ),
		'requires'     => (string) ( $raw['requires'] ?? '' ),
		'requires_php' => (string) ( $raw['requires_php'] ?? '' ),
		'tested'       => (string) ( $raw['tested'] ?? '' ),
	);
	if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $data['version'] )
		|| ! preg_match( '/^[a-f0-9]{64}$/', $data['sha256'] )
		|| ! preg_match( '~^' . preg_quote( WP_BIP_UPDATE_PACKAGE, '~' ) . 'wp-bip-\d+\.\d+\.\d+\.zip$~', $data['package'] ) ) {
		return null;
	}
	if ( ! str_starts_with( $data['url'], 'https://bip.com.pl/' ) ) {
		$data['url'] = 'https://bip.com.pl/zmiany/';
	}
	foreach ( array( 'requires', 'requires_php', 'tested' ) as $key ) {
		if ( ! preg_match( '/^\d+(\.\d+){0,2}$/', $data[ $key ] ) ) {
			$data[ $key ] = '';
		}
	}
	update_option(
		WP_BIP_UPDATE_OPTION,
		array(
			'version' => $data['version'],
			'package' => $data['package'],
			'sha256'  => $data['sha256'],
			'checked' => time(),
		),
		false
	);
	return $data;
}

/**
 * Pobranie paczki z bip.com.pl i sprawdzenie sumy SHA-256 przed rozpakowaniem.
 *
 * @param false|string|WP_Error $reply      Wynik innego filtra albo false.
 * @param string                $package    Adres paczki.
 * @param WP_Upgrader           $upgrader   Instalator WordPressa.
 * @param array                 $hook_extra Dodatkowe dane (np. 'theme' przy aktualizacji).
 * @return false|string|WP_Error
 */
function wp_bip_update_download( $reply, $package, $upgrader, $hook_extra = array() ) {
	if ( false !== $reply || ! is_string( $package ) || ! str_starts_with( $package, WP_BIP_UPDATE_PACKAGE ) ) {
		return $reply;
	}
	$known    = get_option( WP_BIP_UPDATE_OPTION );
	$is_ours  = is_array( $known ) && ( $known['package'] ?? '' ) === $package && ! empty( $known['sha256'] );
	$updating = get_template() === ( $hook_extra['theme'] ?? '' );
	if ( ! $is_ours ) {
		if ( ! $updating ) {
			return $reply; // Np. instalacja z adresu ZIP – zwykła ścieżka WordPressa.
		}
		delete_site_transient( 'update_themes' );
		return new WP_Error( 'wp_bip_update_unknown', __( 'Nie można potwierdzić paczki aktualizacji wp-bip. Sprawdź aktualizacje ponownie w Kokpit → Aktualizacje i spróbuj jeszcze raz.', 'wp-bip' ) );
	}

	$upgrader->skin->feedback( 'downloading_package', $package );
	$file = wp_bip_update_fetch_package( $package );
	if ( is_wp_error( $file ) ) {
		if ( 'wp_bip_update_gone' === $file->get_error_code() ) {
			delete_option( WP_BIP_UPDATE_OPTION );
			delete_site_transient( 'update_themes' ); // Następne wejście do panelu sprawdzi aktualną wersję.
			return $file;
		}
		return new WP_Error( 'download_failed', $upgrader->strings['download_failed'], $file->get_error_message() );
	}
	if ( ! hash_equals( $known['sha256'], (string) hash_file( 'sha256', $file ) ) ) {
		wp_delete_file( $file );
		delete_option( WP_BIP_UPDATE_OPTION );
		delete_site_transient( 'update_themes' );
		do_action( 'wp_bip_update_rejected', $package, (string) ( $known['version'] ?? '' ) );
		return new WP_Error( 'wp_bip_update_checksum', __( 'Pobrana paczka wp-bip ma inną sumę kontrolną niż opublikowana na bip.com.pl – aktualizacja została przerwana. Spróbuj ponownie za kilka minut. Jeśli błąd się powtarza, napisz na kontakt@bip.com.pl.', 'wp-bip' ) );
	}
	return $file;
}
add_filter( 'upgrader_pre_download', 'wp_bip_update_download', 10, 4 );

/**
 * Pobranie paczki do pliku tymczasowego – zamiast download_url(), które wysyła User-Agent z adresem serwisu
 * i podąża za przekierowaniami. Tu: User-Agent bez adresu, bez przekierowań (nieaktualna paczka na bip.com.pl
 * przekierowuje na stronę /pobierz/ – to znaczy „tej wersji już nie ma”, a nie „podmieniony plik”).
 *
 * @param string $package Adres paczki z https://bip.com.pl/pobierz/.
 * @return string|WP_Error Ścieżka pliku tymczasowego albo błąd.
 */
function wp_bip_update_fetch_package( string $package ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$file = wp_tempnam( 'wp-bip-aktualizacja.zip' );
	if ( ! $file ) {
		return new WP_Error( 'http_no_file', __( 'Nie można utworzyć pliku tymczasowego.', 'wp-bip' ) );
	}
	$response = wp_safe_remote_get(
		$package,
		array(
			'timeout'     => 300,
			'redirection' => 0,
			'stream'      => true,
			'filename'    => $file,
			'user-agent'  => 'wp-bip/' . WP_BIP_VERSION,
		)
	);
	$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	if ( 200 === $code ) {
		return $file;
	}
	wp_delete_file( $file );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	if ( ( $code >= 300 && $code < 400 ) || 404 === $code || 410 === $code ) {
		return new WP_Error( 'wp_bip_update_gone', __( 'Ta wersja wp-bip nie jest już do pobrania – w międzyczasie ukazała się nowsza. Odśwież stronę Kokpit → Aktualizacje i zaktualizuj ponownie.', 'wp-bip' ) );
	}
	/* translators: %d: kod odpowiedzi HTTP */
	return new WP_Error( 'http_' . $code, sprintf( __( 'Serwer bip.com.pl odpowiedział kodem %d.', 'wp-bip' ), $code ) );
}
