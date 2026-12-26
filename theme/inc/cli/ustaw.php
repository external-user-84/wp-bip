<?php
/**
 * WP BIP – polecenie `wp bip ustaw`: zmiana ustawień motywu z wiersza poleceń (BIP → Ustawienia bez przeglądarki).
 *   wp bip ustaw                                   – pokaż bieżące wartości
 *   wp bip ustaw admin_bez_tresci=0 pobieranie=0
 *   wp bip ustaw "ramki+=player.example.pl"        – dopisanie serwisu do listy ramek
 *   wp bip ustaw strona:dostepnosc=123             – wskazanie istniejącej strony jako strony wymaganej
 *     (klucze: redakcja, instrukcja, mapa, nieudostepnione, dostepnosc, rodo; 0 = usuń wskazanie)
 * Przyjmuje wyłącznie klucze z wp_bip_defaults(). Przełączniki: 0/1. Wartość przechodzi przez tę samą sanitizację co
 * formularz w panelu (wp_bip_sanitize_settings), więc nie da się zapisać nieprawidłowych danych.
 * Dołączane przez inc/wp-cli.php; zmienna $args to argumenty polecenia.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

( function ( array $cli_args ) {
	if ( ! function_exists( 'wp_bip_defaults' ) || ! function_exists( 'wp_bip_sanitize_settings' ) ) {
		echo "BŁĄD: motyw wp-bip nie jest aktywny.\n";
		exit( 1 );
	}
	$defaults = wp_bip_defaults();
	$current  = wp_parse_args( (array) get_option( WP_BIP_OPTION, array() ), $defaults );

	// Strony wymagane (stopka, nagłówek): strona:klucz=ID strony.
	$pages = array_filter( $cli_args, fn ( $a ) => str_starts_with( (string) $a, 'strona:' ) );
	if ( $pages ) {
		$defs = wp_bip_required_pages();
		$map  = (array) get_option( 'wp_bip_strony', array() );
		foreach ( $pages as $arg ) {
			if ( ! preg_match( '/^strona:([a-z]+)=(\d+)$/', $arg, $m ) || ! isset( $defs[ $m[1] ] ) ) {
				echo "BŁĄD: „{$arg}” – oczekiwane strona:KLUCZ=ID, klucze: ", implode( ', ', array_keys( $defs ) ), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
				exit( 1 );
			}
			$id = (int) $m[2];
			if ( 0 === $id ) {
				unset( $map[ $m[1] ] );
				continue;
			}
			$page = get_post( $id );
			if ( ! $page || 'page' !== $page->post_type || 'trash' === $page->post_status ) {
				echo "BŁĄD: #{$id} nie jest stroną (albo jest w koszu).\n"; // phpcs:ignore WordPress.Security.EscapeOutput
				exit( 1 );
			}
			$map[ $m[1] ] = $id;
			if ( 'publish' !== $page->post_status ) {
				echo "uwaga: strona #{$id} ma status „{$page->post_status}” – w stopce/nagłówku pojawi się dopiero po publikacji.\n"; // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
		update_option( 'wp_bip_strony', $map, false );
		$cli_args = array_values( array_diff( $cli_args, $pages ) );
		echo "Strony wymagane zapisane.\n";
	}

	if ( ! $cli_args ) {
		if ( $pages ) {
			return;
		}
		foreach ( $current as $k => $v ) {
			if ( is_array( $v ) ) {
				$v = wp_json_encode( $v, JSON_UNESCAPED_UNICODE );
			}
			printf( "%-17s %s\n", $k, str_replace( "\n", ' | ', (string) $v ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo "\nStrony wymagane:\n";
		foreach ( array_keys( wp_bip_required_pages() ) as $key ) {
			$page = wp_bip_required_page( $key );
			printf( "  strona:%-16s %s\n", $key, $page ? '#' . $page->ID . ' „' . $page->post_title . '” (' . $page->post_status . ') ' . get_permalink( $page ) : '(brak)' ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		return;
	}

	$new = $current;
	foreach ( $cli_args as $arg ) {
		if ( ! preg_match( '/^([a-z_]+)(\+?=)(.*)$/s', $arg, $m ) ) {
			echo "BŁĄD: niezrozumiały argument „{$arg}” (oczekiwane klucz=wartość).\n"; // phpcs:ignore WordPress.Security.EscapeOutput
			exit( 1 );
		}
		list( , $key, $op, $value ) = $m;
		if ( ! array_key_exists( $key, $defaults ) || 'redaktorzy' === $key ) {
			echo "BŁĄD: nieznany klucz „{$key}” (redaktorów zmienia się w panelu).\n"; // phpcs:ignore WordPress.Security.EscapeOutput
			exit( 1 );
		}
		if ( '+=' === $op ) {
			$new[ $key ] = trim( (string) $new[ $key ] . "\n" . $value );
		} elseif ( is_int( $defaults[ $key ] ) ) {
			$new[ $key ] = (int) $value;
		} else {
			$new[ $key ] = str_replace( '\n', "\n", $value );
		}
	}

	// Sanitizacja formularza obsługuje przełączniki jako „pole obecne = 1” – zamiana 0 na brak pola.
	$input = $new;
	foreach ( $defaults as $k => $v ) {
		if ( is_int( $v ) && in_array( $v, array( 0, 1 ), true ) && 'dziennik_dni' !== $k && empty( $input[ $k ] ) ) {
			unset( $input[ $k ] );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/template.php'; // add_settings_error() – komunikaty walidacji pól
	$clean = wp_bip_sanitize_settings( $input );
	foreach ( get_settings_errors( 'wp_bip' ) as $error ) {
		echo 'uwaga: ', wp_strip_all_tags( $error['message'] ), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	global $wp_filter;
	$hook  = 'sanitize_option_' . WP_BIP_OPTION;
	$saved = $wp_filter[ $hook ] ?? null;
	unset( $wp_filter[ $hook ] );
	update_option( WP_BIP_OPTION, $clean );
	if ( $saved ) {
		$wp_filter[ $hook ] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	}
	foreach ( $cli_args as $arg ) {
		$key = preg_replace( '/\+?=.*$/s', '', $arg );
		printf( "%-17s %s\n", $key, str_replace( "\n", ' | ', (string) ( is_array( $clean[ $key ] ) ? wp_json_encode( $clean[ $key ] ) : $clean[ $key ] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo "Zapisano.\n";
} )( $args ?? array() );
