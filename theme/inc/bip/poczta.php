<?php
/**
 * Ustawienia poczty e-mail (BIP → Ustawienia poczty e-mail): wysyłka przez serwer SMTP albo funkcję PHP mail(),
 * nadawca, wiadomość testowa z zapisem rozmowy z serwerem, błędy wysyłki w dzienniku i w panelu,
 * powiadomienia z diagnostyki bezpieczeństwa (wp_bip_sec_notify() w inc/bip/bezpieczenstwo.php).
 *
 * Wysyła wbudowany w WordPress PHPMailer (hook phpmailer_init) - bez dodatkowych bibliotek.
 * Hasło SMTP jest szyfrowane (wp_bip_seal()). Dane serwera można też podać stałymi w wp-config.php
 * (WP_BIP_SMTP_HOST, _PORT, _SECURE, _USER, _PASS, _FROM, _FROM_NAME) - wtedy pola są tylko do odczytu.
 *
 * Opcje: wp_bip_poczta (ustawienia), wp_bip_poczta_stan (ostatnia udana wysyłka, ostatni błąd, ostatni test).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

const WP_BIP_MAIL_OPTION = 'wp_bip_poczta';
const WP_BIP_MAIL_STATE  = 'wp_bip_poczta_stan';

function wp_bip_mail_defaults(): array {
	return array(
		'metoda'                    => 'mail',
		'host'                      => '',
		'port'                      => 587,
		'szyfrowanie'               => 'tls',
		'logowanie'                 => 1,
		'login'                     => '',
		'haslo'                     => '', // Zaszyfrowane.
		'weryfikacja'               => 1,
		'nadawca'                   => '',
		'nadawca_nazwa'             => '',
		'wymus_nadawce'             => 1,
		'odpowiedz'                 => '',
		'powiadomienia'             => 1,
		'powiadomienia_adres'       => '',
		'powiadomienia_ostrzezenia' => 1,
	);
}

/**
 * Pola, które można ustawić stałymi w wp-config.php.
 */
function wp_bip_mail_constants(): array {
	return array(
		'host'          => 'WP_BIP_SMTP_HOST',
		'port'          => 'WP_BIP_SMTP_PORT',
		'szyfrowanie'   => 'WP_BIP_SMTP_SECURE',
		'login'         => 'WP_BIP_SMTP_USER',
		'haslo'         => 'WP_BIP_SMTP_PASS',
		'nadawca'       => 'WP_BIP_SMTP_FROM',
		'nadawca_nazwa' => 'WP_BIP_SMTP_FROM_NAME',
	);
}

/**
 * Ustawienia do użycia: zapisane + stałe z wp-config.php. Hasło odszyfrowane (nigdy go nie wyświetlamy).
 * Dodatkowo: 'z_konfiguracji' (pola ze stałych), 'haslo_blad' (zapisanego hasła nie da się odczytać).
 */
function wp_bip_mail_settings( bool $refresh = false ): array {
	static $cache = null;
	if ( null !== $cache && ! $refresh ) {
		return $cache;
	}
	$s                   = wp_parse_args( (array) get_option( WP_BIP_MAIL_OPTION, array() ), wp_bip_mail_defaults() );
	$s['z_konfiguracji'] = array();
	$s['haslo_blad']     = false;
	if ( '' !== $s['haslo'] ) {
		$plain           = wp_bip_unseal( $s['haslo'], 'wp-bip-smtp' );
		$s['haslo_blad'] = null === $plain;
		$s['haslo']      = (string) $plain;
	}
	foreach ( wp_bip_mail_constants() as $key => $constant ) {
		if ( defined( $constant ) ) {
			$s[ $key ]             = 'port' === $key ? (int) constant( $constant ) : (string) constant( $constant );
			$s['z_konfiguracji'][] = $key;
		}
	}
	if ( in_array( 'host', $s['z_konfiguracji'], true ) ) {
		$s['metoda'] = 'smtp';
	}
	if ( in_array( 'haslo', $s['z_konfiguracji'], true ) ) {
		$s['haslo_blad'] = false;
	}
	return $cache = $s;
}

function wp_bip_mail_smtp(): bool {
	$s = wp_bip_mail_settings();
	return 'smtp' === $s['metoda'] && '' !== $s['host'];
}

/**
 * Adres nadawcy z ustawień (przy SMTP domyślnie login, jeśli jest adresem e-mail).
 */
function wp_bip_mail_from(): string {
	$s = wp_bip_mail_settings();
	if ( '' !== $s['nadawca'] ) {
		return $s['nadawca'];
	}
	return wp_bip_mail_smtp() && is_email( $s['login'] ) ? $s['login'] : '';
}

/**
 * Domena, z której faktycznie wychodzą wiadomości (do sprawdzenia SPF i DMARC).
 */
function wp_bip_mail_domain(): string {
	$from = wp_bip_mail_from();
	if ( '' === $from ) {
		$host = (string) wp_parse_url( network_home_url(), PHP_URL_HOST );
		$from = 'wordpress@' . preg_replace( '/^www\./', '', strtolower( $host ) );
	}
	return strtolower( substr( strrchr( $from, '@' ), 1 ) );
}

function wp_bip_mail_state(): array {
	return wp_parse_args(
		(array) get_option( WP_BIP_MAIL_STATE, array() ),
		array(
			'ok'   => 0,
			'blad' => array(),
			'test' => array(),
		)
	);
}

function wp_bip_mail_set_state( string $key, $value ): void {
	$state         = wp_bip_mail_state();
	$state[ $key ] = $value;
	update_option( WP_BIP_MAIL_STATE, $state, true );
}

/**
 * Czy ostatnia próba wysyłki się nie udała (błąd nowszy niż ostatnia udana wysyłka).
 */
function wp_bip_mail_failing(): bool {
	$state = wp_bip_mail_state();
	return ! empty( $state['blad']['time'] ) && (int) $state['blad']['time'] >= (int) $state['ok'];
}

/*
 * ===== Wysyłka =====
 */

add_filter(
	'wp_mail_from',
	function ( $from ) {
		$ours = wp_bip_mail_from();
		if ( '' === $ours ) {
			return $from;
		}
		// Bez wymuszenia zastępujemy tylko domyślny adres WordPressa (wordpress@domena).
		return wp_bip_mail_settings()['wymus_nadawce'] || str_starts_with( strtolower( (string) $from ), 'wordpress@' ) ? $ours : $from;
	},
	20
);

add_filter(
	'wp_mail_from_name',
	function ( $name ) {
		$s    = wp_bip_mail_settings();
		$ours = '' !== $s['nadawca_nazwa'] ? $s['nadawca_nazwa'] : wp_bip_podmiot();
		if ( '' === $ours ) {
			return $name;
		}
		return $s['wymus_nadawce'] || 'WordPress' === $name ? $ours : $name;
	},
	20
);

add_action(
	'phpmailer_init',
	function ( $phpmailer ) {
		$s = wp_bip_mail_settings();
		if ( wp_bip_mail_smtp() ) {
			$phpmailer->isSMTP();
			$phpmailer->Host        = $s['host'];
			$phpmailer->Port        = (int) $s['port'];
			$phpmailer->Timeout     = 15;
			$phpmailer->SMTPSecure  = 'ssl' === $s['szyfrowanie'] ? 'ssl' : ( 'tls' === $s['szyfrowanie'] ? 'tls' : '' );
			$phpmailer->SMTPAutoTLS = 'none' !== $s['szyfrowanie'];
			$phpmailer->SMTPAuth    = (bool) $s['logowanie'];
			if ( $s['logowanie'] ) {
				$phpmailer->Username = $s['login'];
				$phpmailer->Password = $s['haslo'];
			}
			if ( ! $s['weryfikacja'] ) {
				$phpmailer->SMTPOptions = array(
					'ssl' => array(
						'verify_peer'       => false,
						'verify_peer_name'  => false,
						'allow_self_signed' => true,
					),
				);
			}
			// Koperta (Return-Path) = nadawca - zgodność z SPF i DMARC.
			$phpmailer->Sender = $phpmailer->From;
		}
		if ( '' !== $s['odpowiedz'] && ! $phpmailer->getReplyToAddresses() ) {
			$phpmailer->addReplyTo( $s['odpowiedz'] );
		}
		// Wiadomość testowa: zapis rozmowy z serwerem SMTP.
		if ( isset( $GLOBALS['wp_bip_mail_debug'] ) ) {
			$phpmailer->SMTPDebug   = 3;
			$phpmailer->Debugoutput = function ( $line ) {
				$GLOBALS['wp_bip_mail_debug'][] = rtrim( (string) $line );
			};
		}
	}
);

add_action(
	'wp_mail_succeeded',
	function () {
		wp_bip_mail_set_state( 'ok', time() );
	}
);

add_action(
	'wp_mail_failed',
	function ( WP_Error $error ) {
		$data    = (array) $error->get_error_data();
		$subject = sanitize_text_field( (string) ( $data['subject'] ?? '' ) );
		$message = wp_bip_mail_mask( $error->get_error_message() );
		wp_bip_mail_set_state(
			'blad',
			array(
				'time'  => time(),
				'tresc' => $message,
				'temat' => $subject,
			)
		);
		do_action( 'wp_bip_mail_failed', $subject, $message );
	}
);

/**
 * Ukrycie hasła i loginu (także zakodowanych base64 w poleceniach AUTH) w komunikatach i zapisie rozmowy.
 */
function wp_bip_mail_mask( string $text ): string {
	$s       = wp_bip_mail_settings();
	$secrets = array_filter( array( $s['haslo'], base64_encode( $s['haslo'] ), base64_encode( "\0" . $s['login'] . "\0" . $s['haslo'] ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	return $secrets ? str_replace( $secrets, '[ukryte]', $text ) : $text;
}

/**
 * Zapis rozmowy z serwerem SMTP bez danych logowania: wszystko, co klient wysyła po poleceniu AUTH
 * aż do odpowiedzi serwera, jest zastępowane.
 *
 * @param string[] $lines
 */
function wp_bip_mail_mask_log( array $lines ): string {
	$out  = array();
	$auth = false;
	foreach ( $lines as $line ) {
		if ( preg_match( '/CLIENT -> SERVER:\s*AUTH\s+(\S+)/i', $line, $m ) ) {
			$auth  = true;
			$out[] = 'CLIENT -> SERVER: AUTH ' . $m[1] . ' [ukryte]';
			continue;
		}
		if ( $auth && str_contains( $line, 'CLIENT -> SERVER:' ) ) {
			$out[] = 'CLIENT -> SERVER: [ukryte]';
			continue;
		}
		if ( $auth && preg_match( '/SERVER -> CLIENT:\s*[245]\d\d\s/', $line ) && ! preg_match( '/SERVER -> CLIENT:\s*334/', $line ) ) {
			$auth = false;
		}
		$out[] = $line;
	}
	// Bez ścieżek serwera w komunikatach PHP.
	return wp_bip_mail_mask( str_replace( wp_normalize_path( ABSPATH ), '', implode( "\n", $out ) ) );
}

/**
 * Podpowiedź po polsku do typowych błędów wysyłki.
 */
function wp_bip_mail_hint( string $error, string $log = '' ): string {
	if ( ! wp_bip_mail_smtp() ) {
		return __( 'Funkcja PHP mail() nie przekazała wiadomości do serwera pocztowego - hosting mógł ją wyłączyć albo ograniczyć. Skonfiguruj wysyłkę przez serwer SMTP.', 'wp-bip' );
	}
	$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $error . "\n" . $log ) : strtolower( $error . "\n" . $log );
	// Komunikaty PHPMailera tłumaczy WordPress - porównujemy z oryginałem i tłumaczeniem (domena „default”).
	$has  = function ( array $needles ) use ( $text ): bool {
		foreach ( $needles as $needle ) {
			if ( '' !== trim( $needle ) && str_contains( $text, function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $needle ) ) : strtolower( trim( $needle ) ) ) ) {
				return true;
			}
		}
		return false;
	};
	$host = wp_bip_mail_settings()['host'];
	// phpcs:disable WordPress.WP.I18n.MissingArgDomain -- teksty z tłumaczeń WordPressa (class-wp-phpmailer.php).
	if ( $has( array( '5.7.139', 'smtpclientauthentication is disabled', 'basic authentication is disabled' ) ) ) {
		return __( 'Microsoft 365 nie pozwala tej skrzynce logować się hasłem przez SMTP (SMTP AUTH jest wyłączone dla organizacji lub skrzynki, a logowanie hasłem Microsoft wycofuje). Poproś administratora Microsoft 365 o włączenie uwierzytelnionego SMTP dla tej skrzynki albo użyj serwera poczty hostingu.', 'wp-bip' );
	}
	if ( $has( array( 'could not authenticate', 'authentication failed', 'username and password not accepted', 'invalid credentials', 'server -> client: 535', __( 'SMTP Error: Could not authenticate.' ) ) ) ) {
		return str_contains( $host, 'gmail' ) || str_contains( $host, 'google' )
			? __( 'Google odrzucił login lub hasło. Do SMTP Gmaila i Google Workspace potrzebne jest hasło aplikacji (Konto Google → Bezpieczeństwo → Weryfikacja dwuetapowa → Hasła aplikacji), a nie zwykłe hasło do konta.', 'wp-bip' )
			: __( 'Serwer odrzucił login lub hasło. Sprawdź dane - loginem jest zwykle pełny adres e-mail skrzynki.', 'wp-bip' );
	}
	if ( $has( array( 'certificate verify failed', 'peer certificate', 'ssl operation failed', 'wrong version number', 'crypto enabling', 'ssl routines' ) ) ) {
		return __( 'Nie udało się zestawić szyfrowanego połączenia. Sprawdź, czy rodzaj szyfrowania pasuje do portu (465 - SSL/TLS, 587 - STARTTLS) i czy nazwa serwera zgadza się z jego certyfikatem (np. nazwa z panelu hostingu zamiast mail.twojadomena.pl).', 'wp-bip' );
	}
	if ( $has( array( 'could not connect', 'connection refused', 'timed out', 'connection failed', 'network is unreachable', 'getaddrinfo', 'php_network', __( 'SMTP Error: Could not connect to SMTP host.' ), __( 'SMTP connect() failed.' ) ) ) ) {
		return __( 'Nie można połączyć się z serwerem. Sprawdź adres i port. Część hostingów blokuje połączenia wychodzące na porty pocztowe - zapytaj hosting albo spróbuj drugiego portu (465 lub 587).', 'wp-bip' );
	}
	if ( $has( array( 'sender address rejected', 'not owned', 'sendasdenied', 'not allowed to send', 'relay', '550 5.7', __( 'The following From address failed: ' ) ) ) ) {
		return __( 'Serwer nie pozwala wysyłać z tego adresu nadawcy. Ustaw adres nadawcy taki sam jak login (skrzynka, na którą się logujesz) albo nadaj skrzynce uprawnienie „Wyślij jako”.', 'wp-bip' );
	}
	if ( $has( array( 'invalid address', __( 'Invalid address: ' ) ) ) ) {
		return __( 'Nieprawidłowy adres e-mail nadawcy lub odbiorcy.', 'wp-bip' );
	}
	// phpcs:enable
	return '';
}

/*
 * ===== Ustawienia =====
 */

// Na „init”, nie „admin_init” - hasło jest szyfrowane także przy zapisie spoza panelu (np. wp-cli).
add_action(
	'init',
	function () {
		register_setting(
			'wp_bip_poczta',
			WP_BIP_MAIL_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => 'wp_bip_mail_sanitize',
				'default'           => wp_bip_mail_defaults(),
			)
		);
	}
);

foreach ( array( 'add_option_', 'update_option_' ) as $wp_bip_hook ) {
	add_action(
		$wp_bip_hook . WP_BIP_MAIL_OPTION,
		function () {
			wp_bip_mail_settings( true );
			do_action( 'wp_bip_mail_settings_saved' );
		}
	);
}
unset( $wp_bip_hook );

/**
 * Sanityzacja ustawień poczty. Puste pole hasła zachowuje zapisane hasło.
 *
 * @param mixed $input Dane z formularza.
 */
function wp_bip_mail_sanitize( $input ): array {
	$input = is_array( $input ) ? $input : array();
	$old   = wp_parse_args( (array) get_option( WP_BIP_MAIL_OPTION, array() ), wp_bip_mail_defaults() );
	$out   = $old;
	$error = function ( string $code, string $message ) {
		add_settings_error( WP_BIP_MAIL_OPTION, $code, $message );
	};

	$out['metoda']      = in_array( $input['metoda'] ?? '', array( 'mail', 'smtp' ), true ) ? $input['metoda'] : 'mail';
	$out['szyfrowanie'] = in_array( $input['szyfrowanie'] ?? '', array( 'ssl', 'tls', 'none' ), true ) ? $input['szyfrowanie'] : 'tls';
	$port               = (int) ( $input['port'] ?? 0 );
	$out['port']        = $port > 0 && $port < 65536 ? $port : ( 'ssl' === $out['szyfrowanie'] ? 465 : 587 );

	$host = strtolower( trim( sanitize_text_field( (string) ( $input['host'] ?? '' ) ) ) );
	$host = (string) preg_replace( '#^[a-z]+://#', '', $host );
	if ( '' === $host || preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$|^\[?[0-9a-f:.]+\]?$/', $host ) ) {
		$out['host'] = $host;
	} else {
		$error( 'host', __( 'Nieprawidłowy adres serwera SMTP - podaj samą nazwę serwera, np. smtp.gmail.com.', 'wp-bip' ) );
	}

	foreach ( array( 'logowanie', 'weryfikacja', 'wymus_nadawce', 'powiadomienia', 'powiadomienia_ostrzezenia' ) as $flag ) {
		$out[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
	}
	$out['login']         = trim( sanitize_text_field( (string) ( $input['login'] ?? '' ) ) );
	$out['nadawca_nazwa'] = trim( str_replace( array( "\r", "\n" ), ' ', sanitize_text_field( (string) ( $input['nadawca_nazwa'] ?? '' ) ) ) );

	// Hasło: nowe pole (nie jest wyświetlane), „usuń” albo bez zmian. Bez sanitize_text_field - hasło może zawierać dowolne znaki.
	$new = str_replace( array( "\r", "\n" ), '', (string) ( $input['haslo_nowe'] ?? '' ) );
	if ( ! empty( $input['haslo_usun'] ) ) {
		$out['haslo'] = '';
	} elseif ( '' !== $new ) {
		$out['haslo'] = wp_bip_seal( $new, 'wp-bip-smtp' );
	} elseif ( isset( $input['haslo'] ) && is_string( $input['haslo'] ) ) {
		$out['haslo'] = $input['haslo']; // Drugie wywołanie przy pierwszym zapisie opcji (add_option) - wartość już zaszyfrowana.
	}

	foreach ( array( 'nadawca', 'odpowiedz', 'powiadomienia_adres' ) as $field ) {
		$value = trim( (string) ( $input[ $field ] ?? '' ) );
		if ( '' === $value || is_email( $value ) ) {
			$out[ $field ] = '' === $value ? '' : sanitize_email( $value );
		} else {
			/* translators: %s: adres */
			$error( $field, sprintf( __( 'Nieprawidłowy adres e-mail: %s', 'wp-bip' ), $value ) );
		}
	}

	if ( 'smtp' === $out['metoda'] && ! defined( 'WP_BIP_SMTP_HOST' ) ) {
		if ( '' === $out['host'] ) {
			$out['metoda'] = $old['metoda'];
			$error( 'smtp', __( 'Podaj adres serwera SMTP - do tego czasu wiadomości są wysyłane dotychczasowym sposobem.', 'wp-bip' ) );
		} elseif ( $out['logowanie'] && ( '' === $out['login'] || ( '' === $out['haslo'] && ! defined( 'WP_BIP_SMTP_PASS' ) ) ) ) {
			$error( 'auth', __( 'Serwer wymaga logowania, a brakuje loginu lub hasła - wiadomości nie zostaną wysłane.', 'wp-bip' ) );
		}
	}
	return $out;
}

/*
 * ===== Ekran: BIP → Ustawienia poczty e-mail =====
 */

add_action(
	'admin_menu',
	function () {
		$hook = add_submenu_page( 'wp-bip', __( 'Ustawienia poczty e-mail', 'wp-bip' ), __( 'Ustawienia poczty e-mail', 'wp-bip' ), 'manage_options', 'wp-bip-poczta', 'wp_bip_mail_page' );
		if ( $hook ) {
			add_action( 'load-' . $hook, 'wp_bip_mail_handle' );
			add_action( 'load-' . $hook, fn () => add_action( 'admin_enqueue_scripts', 'wp_bip_enqueue_admin_script' ) );
		}
	}
);

/**
 * Wiadomość testowa (wynik z zapisem rozmowy przechowywany do wyświetlenia po przekierowaniu).
 */
function wp_bip_mail_handle(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['wp_bip_mail_test'] ) ) {
		return;
	}
	check_admin_referer( 'wp_bip_mail_test' );
	$to = sanitize_email( wp_unslash( (string) ( $_POST['wp_bip_mail_to'] ?? '' ) ) );
	if ( ! is_email( $to ) ) {
		set_transient( 'wp_bip_mail_test_' . get_current_user_id(), array( 'ok' => false, 'error' => __( 'Podaj prawidłowy adres odbiorcy wiadomości testowej.', 'wp-bip' ) ), 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'page', 'wp-bip-poczta', admin_url( 'admin.php' ) ) );
		exit;
	}
	$error                         = '';
	$catch                         = function ( WP_Error $e ) use ( &$error ) {
		$error = wp_bip_mail_mask( $e->get_error_message() );
	};
	$GLOBALS['wp_bip_mail_debug'] = array();
	add_action( 'wp_mail_failed', $catch );
	$smtp = wp_bip_mail_smtp();
	$ok   = wp_mail(
		$to,
		/* translators: %s: nazwa serwisu */
		sprintf( __( 'Wiadomość testowa - %s', 'wp-bip' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
		sprintf(
			/* translators: 1: adres serwisu, 2: sposób wysyłki, 3: data */
			__( "To jest wiadomość testowa z Biuletynu Informacji Publicznej %1\$s.\n\nSposób wysyłki: %2\$s.\nData wysłania: %3\$s.\n\nJeśli ją widzisz, wysyłka poczty z serwisu działa. Sprawdź też, czy nie trafiła do folderu ze spamem.", 'wp-bip' ),
			home_url( '/' ),
			$smtp ? sprintf( 'SMTP (%s:%d)', wp_bip_mail_settings()['host'], (int) wp_bip_mail_settings()['port'] ) : __( 'funkcja PHP mail()', 'wp-bip' ),
			wp_date( 'j F Y, H:i:s' )
		)
	);
	remove_action( 'wp_mail_failed', $catch );
	$log = wp_bip_mail_mask_log( (array) $GLOBALS['wp_bip_mail_debug'] );
	unset( $GLOBALS['wp_bip_mail_debug'] );

	wp_bip_mail_set_state(
		'test',
		array(
			'time'   => time(),
			'ok'     => $ok,
			'metoda' => $smtp ? 'smtp' : 'mail',
			'blad'   => $error,
		)
	);
	do_action( 'wp_bip_mail_test', $ok, $error );
	set_transient(
		'wp_bip_mail_test_' . get_current_user_id(),
		array(
			'ok'    => $ok,
			'to'    => $to,
			'error' => $error,
			'hint'  => $ok ? '' : wp_bip_mail_hint( $error, $log ),
			'log'   => $log,
		),
		10 * MINUTE_IN_SECONDS
	);
	wp_safe_redirect( add_query_arg( 'page', 'wp-bip-poczta', admin_url( 'admin.php' ) ) );
	exit;
}

function wp_bip_mail_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s      = wp_bip_mail_settings();
	$stored = wp_parse_args( (array) get_option( WP_BIP_MAIL_OPTION, array() ), wp_bip_mail_defaults() );
	$state  = wp_bip_mail_state();
	$name   = WP_BIP_MAIL_OPTION;
	$fixed  = $s['z_konfiguracji'];
	$test   = get_transient( 'wp_bip_mail_test_' . get_current_user_id() );
	if ( false !== $test ) {
		delete_transient( 'wp_bip_mail_test_' . get_current_user_id() );
	}
	$ro = fn ( string $key ) => in_array( $key, $fixed, true ) ? ' readonly aria-describedby="bip-poczta-stale"' : '';
	?>
	<div class="wrap wp-bip-mail">
		<h1><?php esc_html_e( 'Ustawienia poczty e-mail', 'wp-bip' ); ?></h1>
		<?php settings_errors(); ?>

		<?php if ( is_array( $test ) ) : ?>
			<div class="notice <?php echo $test['ok'] ? 'notice-success' : 'notice-error'; ?>" role="<?php echo $test['ok'] ? 'status' : 'alert'; ?>">
				<?php if ( $test['ok'] ) : ?>
					<?php /* translators: %s: adres */ ?>
					<p><strong><?php echo esc_html( sprintf( __( 'Wiadomość testowa została przekazana do wysyłki na adres %s.', 'wp-bip' ), $test['to'] ) ); ?></strong> <?php esc_html_e( 'Sprawdź skrzynkę odbiorcy (także folder ze spamem).', 'wp-bip' ); ?></p>
				<?php else : ?>
					<p><strong><?php esc_html_e( 'Nie udało się wysłać wiadomości testowej.', 'wp-bip' ); ?></strong> <?php echo esc_html( $test['error'] ); ?></p>
					<?php if ( ! empty( $test['hint'] ) ) : ?>
						<p><?php echo esc_html( $test['hint'] ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( ! empty( $test['log'] ) ) : ?>
					<details class="wp-bip-mail-log" <?php echo $test['ok'] ? '' : 'open'; ?>>
						<summary><?php esc_html_e( 'Zapis rozmowy z serwerem SMTP (bez hasła)', 'wp-bip' ); ?></summary>
						<pre class="wp-bip-sec-snippet"><code><?php echo esc_html( $test['log'] ); ?></code></pre>
					</details>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( $s['haslo_blad'] ) : ?>
			<div class="notice notice-error" role="alert"><p><?php esc_html_e( 'Zapisanego hasła SMTP nie da się odczytać - prawdopodobnie zmieniły się klucze bezpieczeństwa (sole) w wp-config.php. Wpisz hasło ponownie.', 'wp-bip' ); ?></p></div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Stan wysyłki', 'wp-bip' ); ?></h2>
		<ul class="wp-bip-mail-state">
			<li>
				<strong><?php esc_html_e( 'Sposób wysyłki:', 'wp-bip' ); ?></strong>
				<?php
				echo esc_html(
					wp_bip_mail_smtp()
						/* translators: 1: serwer, 2: port */
						? sprintf( __( 'serwer SMTP %1$s, port %2$d', 'wp-bip' ), $s['host'], (int) $s['port'] )
						: __( 'funkcja PHP mail() (serwer WWW hostingu)', 'wp-bip' )
				);
				?>
			</li>
			<li>
				<strong><?php esc_html_e( 'Ostatnia udana wysyłka:', 'wp-bip' ); ?></strong>
				<?php echo esc_html( $state['ok'] ? wp_date( 'j F Y, H:i', (int) $state['ok'] ) : __( 'brak danych', 'wp-bip' ) ); ?>
			</li>
			<?php if ( ! empty( $state['blad']['time'] ) ) : ?>
				<li class="<?php echo wp_bip_mail_failing() ? 'wp-bip-mail-state--error' : ''; ?>">
					<strong><?php esc_html_e( 'Ostatni błąd:', 'wp-bip' ); ?></strong>
					<?php
					/* translators: 1: data, 2: temat, 3: błąd */
					echo esc_html( sprintf( __( '%1$s - „%2$s”: %3$s', 'wp-bip' ), wp_date( 'j F Y, H:i', (int) $state['blad']['time'] ), $state['blad']['temat'], $state['blad']['tresc'] ) );
					?>
				</li>
			<?php endif; ?>
		</ul>

		<form method="post" action="options.php" novalidate>
			<?php settings_fields( 'wp_bip_poczta' ); ?>

			<h2><?php esc_html_e( 'Sposób wysyłki', 'wp-bip' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Wysyłaj przez', 'wp-bip' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Wysyłaj przez', 'wp-bip' ); ?></legend>
							<p><label><input type="radio" name="<?php echo esc_attr( $name ); ?>[metoda]" value="smtp" <?php checked( $s['metoda'], 'smtp' ); ?> <?php disabled( in_array( 'host', $fixed, true ) && 'smtp' !== $s['metoda'] ); ?>> <strong><?php esc_html_e( 'Serwer SMTP (zalecane)', 'wp-bip' ); ?></strong></label><br>
							<span class="description"><?php esc_html_e( 'Serwis loguje się do skrzynki pocztowej - jak program pocztowy. Wiadomości docierają pewniej i rzadziej trafiają do spamu.', 'wp-bip' ); ?></span></p>
							<p><label><input type="radio" name="<?php echo esc_attr( $name ); ?>[metoda]" value="mail" <?php checked( $s['metoda'], 'mail' ); ?> <?php disabled( in_array( 'host', $fixed, true ) ); ?>> <strong><?php esc_html_e( 'Funkcja PHP mail()', 'wp-bip' ); ?></strong></label><br>
							<span class="description"><?php esc_html_e( 'Wiadomości wysyła serwer WWW hostingu bez logowania do skrzynki. Działa bez konfiguracji, ale hosting może ją ograniczać, a wiadomości częściej trafiają do spamu.', 'wp-bip' ); ?></span></p>
						</fieldset>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Serwer SMTP', 'wp-bip' ); ?></h2>
			<p><?php esc_html_e( 'Dane serwera poczty wychodzącej znajdziesz w panelu hostingu przy koncie e-mail lub w instrukcji dostawcy poczty. Używane, gdy wybrano wysyłkę przez serwer SMTP.', 'wp-bip' ); ?></p>
			<?php if ( $fixed ) : ?>
				<p id="bip-poczta-stale" class="description"><?php esc_html_e( 'Część pól ustawiono stałymi w pliku wp-config.php - zmienisz je tylko tam.', 'wp-bip' ); ?></p>
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bip-smtp-host"><?php esc_html_e( 'Serwer SMTP', 'wp-bip' ); ?></label></th>
					<td><input type="text" class="regular-text code" id="bip-smtp-host" name="<?php echo esc_attr( $name ); ?>[host]" value="<?php echo esc_attr( $s['host'] ); ?>" placeholder="smtp.example.pl" autocomplete="off" spellcheck="false"<?php echo $ro( 'host' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>></td>
				</tr>
				<tr>
					<th scope="row"><label for="bip-smtp-szyfrowanie"><?php esc_html_e( 'Szyfrowanie', 'wp-bip' ); ?></label></th>
					<td>
						<select id="bip-smtp-szyfrowanie" name="<?php echo esc_attr( $name ); ?>[szyfrowanie]" aria-describedby="bip-smtp-szyfrowanie-opis"<?php echo in_array( 'szyfrowanie', $fixed, true ) ? ' disabled' : ''; ?>>
							<option value="tls" <?php selected( $s['szyfrowanie'], 'tls' ); ?>><?php esc_html_e( 'STARTTLS (zwykle port 587)', 'wp-bip' ); ?></option>
							<option value="ssl" <?php selected( $s['szyfrowanie'], 'ssl' ); ?>><?php esc_html_e( 'SSL/TLS (zwykle port 465)', 'wp-bip' ); ?></option>
							<option value="none" <?php selected( $s['szyfrowanie'], 'none' ); ?>><?php esc_html_e( 'Brak (niezalecane)', 'wp-bip' ); ?></option>
						</select>
						<?php if ( in_array( 'szyfrowanie', $fixed, true ) ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $name ); ?>[szyfrowanie]" value="<?php echo esc_attr( $s['szyfrowanie'] ); ?>">
						<?php endif; ?>
						<p class="description" id="bip-smtp-szyfrowanie-opis"><?php esc_html_e( 'Bez szyfrowania login, hasło i treść wiadomości przechodzą przez sieć jawnym tekstem.', 'wp-bip' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bip-smtp-port"><?php esc_html_e( 'Port', 'wp-bip' ); ?></label></th>
					<td><input type="number" min="1" max="65535" class="small-text" id="bip-smtp-port" name="<?php echo esc_attr( $name ); ?>[port]" value="<?php echo esc_attr( (string) $s['port'] ); ?>"<?php echo $ro( 'port' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Logowanie', 'wp-bip' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[logowanie]" value="1" <?php checked( $s['logowanie'], 1 ); ?>> <?php esc_html_e( 'Serwer wymaga logowania (prawie zawsze)', 'wp-bip' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="bip-smtp-login"><?php esc_html_e( 'Login', 'wp-bip' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="bip-smtp-login" name="<?php echo esc_attr( $name ); ?>[login]" value="<?php echo esc_attr( $s['login'] ); ?>" autocomplete="off" spellcheck="false" aria-describedby="bip-smtp-login-opis"<?php echo $ro( 'login' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
						<p class="description" id="bip-smtp-login-opis"><?php esc_html_e( 'Zwykle pełny adres e-mail skrzynki.', 'wp-bip' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bip-smtp-haslo"><?php esc_html_e( 'Hasło', 'wp-bip' ); ?></label></th>
					<td>
						<?php if ( in_array( 'haslo', $fixed, true ) ) : ?>
							<p><?php esc_html_e( 'Ustawione w wp-config.php.', 'wp-bip' ); ?></p>
						<?php else : ?>
							<input type="password" class="regular-text" id="bip-smtp-haslo" name="<?php echo esc_attr( $name ); ?>[haslo_nowe]" value="" autocomplete="new-password" spellcheck="false" aria-describedby="bip-smtp-haslo-opis">
							<p class="description" id="bip-smtp-haslo-opis">
								<?php
								echo esc_html(
									'' !== $stored['haslo']
										? __( 'Hasło jest zapisane (zaszyfrowane) i nie jest wyświetlane. Zostaw pole puste, aby go nie zmieniać.', 'wp-bip' )
										: __( 'Hasło jest zapisywane w bazie w postaci zaszyfrowanej. Gmail i Google Workspace wymagają hasła aplikacji, a nie hasła do konta.', 'wp-bip' )
								);
								?>
							</p>
							<?php if ( '' !== $stored['haslo'] ) : ?>
								<p><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[haslo_usun]" value="1"> <?php esc_html_e( 'Usuń zapisane hasło', 'wp-bip' ); ?></label></p>
							<?php endif; ?>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Certyfikat serwera', 'wp-bip' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[weryfikacja]" value="1" <?php checked( $s['weryfikacja'], 1 ); ?> aria-describedby="bip-smtp-weryfikacja-opis"> <?php esc_html_e( 'Sprawdzaj certyfikat serwera SMTP', 'wp-bip' ); ?></label>
						<p class="description" id="bip-smtp-weryfikacja-opis"><?php esc_html_e( 'Wyłącz tylko dla serwera z certyfikatem samopodpisanym w sieci wewnętrznej - bez sprawdzania połączenie można przechwycić.', 'wp-bip' ); ?></p>
					</td>
				</tr>
			</table>

			<details class="wp-bip-mail-presets">
				<summary><?php esc_html_e( 'Typowe ustawienia dostawców poczty', 'wp-bip' ); ?></summary>
				<table class="widefat striped">
					<caption class="screen-reader-text"><?php esc_html_e( 'Typowe ustawienia dostawców poczty', 'wp-bip' ); ?></caption>
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Dostawca', 'wp-bip' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Serwer, szyfrowanie, port', 'wp-bip' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Uwagi', 'wp-bip' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Akcje', 'wp-bip' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( array(
							array( 'Gmail / Google Workspace', 'smtp.gmail.com', 'tls', 587, __( 'Hasło aplikacji (wymaga weryfikacji dwuetapowej konta Google). Limit ok. 500 wiadomości na dobę (Workspace: 2000).', 'wp-bip' ) ),
							array( 'Microsoft 365 / Outlook', 'smtp.office365.com', 'tls', 587, __( 'Administrator musi włączyć uwierzytelnione SMTP dla skrzynki. Microsoft wycofuje logowanie hasłem przez SMTP - przy problemach użyj serwera poczty hostingu.', 'wp-bip' ) ),
							array( __( 'Poczta w hostingu', 'wp-bip' ), 'mail.' . wp_bip_mail_domain(), 'ssl', 465, __( 'Nazwa serwera bywa inna (np. nazwa serwera z panelu hostingu) - sprawdź w panelu przy koncie e-mail. Login: pełny adres skrzynki.', 'wp-bip' ) ),
						) as [ $label, $host, $enc, $port, $note ] ) :
							?>
							<tr>
								<th scope="row"><?php echo esc_html( $label ); ?></th>
								<td><code><?php echo esc_html( $host ); ?></code>, <?php echo esc_html( 'ssl' === $enc ? 'SSL/TLS' : 'STARTTLS' ); ?>, <?php echo esc_html( (string) $port ); ?></td>
								<td><?php echo esc_html( $note ); ?></td>
								<td>
									<?php if ( ! in_array( 'host', $fixed, true ) ) : ?>
										<button type="button" class="button-link" data-bip-smtp-host="<?php echo esc_attr( $host ); ?>" data-bip-smtp-enc="<?php echo esc_attr( $enc ); ?>" data-bip-smtp-port="<?php echo esc_attr( (string) $port ); ?>">
											<?php esc_html_e( 'Wstaw', 'wp-bip' ); ?><span class="screen-reader-text"> <?php echo esc_html( $label ); ?></span>
										</button>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="screen-reader-text" id="bip-smtp-status" role="status"></p>
			</details>

			<h2><?php esc_html_e( 'Nadawca wiadomości', 'wp-bip' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bip-mail-nadawca"><?php esc_html_e( 'Adres nadawcy', 'wp-bip' ); ?></label></th>
					<td>
						<input type="email" class="regular-text" id="bip-mail-nadawca" name="<?php echo esc_attr( $name ); ?>[nadawca]" value="<?php echo esc_attr( $s['nadawca'] ); ?>" aria-describedby="bip-mail-nadawca-opis"<?php echo $ro( 'nadawca' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
						<p class="description" id="bip-mail-nadawca-opis"><?php esc_html_e( 'Przy wysyłce przez SMTP zostaw puste albo wpisz adres skrzynki, na którą się logujesz - większość serwerów nie pozwala wysyłać z innego adresu. Domyślnie WordPress wysyła jako wordpress@domena.', 'wp-bip' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bip-mail-nazwa"><?php esc_html_e( 'Nazwa nadawcy', 'wp-bip' ); ?></label></th>
					<td><input type="text" class="regular-text" id="bip-mail-nazwa" name="<?php echo esc_attr( $name ); ?>[nadawca_nazwa]" value="<?php echo esc_attr( $s['nadawca_nazwa'] ); ?>" placeholder="<?php echo esc_attr( wp_bip_podmiot() ); ?>"<?php echo $ro( 'nadawca_nazwa' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Wymuszenie nadawcy', 'wp-bip' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[wymus_nadawce]" value="1" <?php checked( $s['wymus_nadawce'], 1 ); ?>> <?php esc_html_e( 'Zawsze używaj tego nadawcy (także gdy wtyczka lub WordPress poda inny)', 'wp-bip' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="bip-mail-odpowiedz"><?php esc_html_e( 'Adres do odpowiedzi', 'wp-bip' ); ?></label></th>
					<td>
						<input type="email" class="regular-text" id="bip-mail-odpowiedz" name="<?php echo esc_attr( $name ); ?>[odpowiedz]" value="<?php echo esc_attr( $s['odpowiedz'] ); ?>" aria-describedby="bip-mail-odpowiedz-opis">
						<p class="description" id="bip-mail-odpowiedz-opis"><?php esc_html_e( 'Opcjonalnie - np. sekretariat, gdy wiadomości wychodzą z adresu technicznego.', 'wp-bip' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Powiadomienia o bezpieczeństwie', 'wp-bip' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Powiadomienia', 'wp-bip' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Powiadomienia', 'wp-bip' ); ?></legend>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[powiadomienia]" value="1" <?php checked( $s['powiadomienia'], 1 ); ?> aria-describedby="bip-mail-powiadomienia-opis"> <?php esc_html_e( 'Wysyłaj wiadomość, gdy diagnostyka bezpieczeństwa wykryje nowe problemy krytyczne', 'wp-bip' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[powiadomienia_ostrzezenia]" value="1" <?php checked( $s['powiadomienia_ostrzezenia'], 1 ); ?>> <?php esc_html_e( '…oraz nowe ostrzeżenia', 'wp-bip' ); ?></label>
						</fieldset>
						<p class="description" id="bip-mail-powiadomienia-opis"><?php esc_html_e( 'Np. dostępna aktualizacja bezpieczeństwa WordPressa, PHP bez wsparcia, niedziałająca wysyłka poczty. Najwyżej jedna wiadomość na dobę, tylko o problemach, o których jeszcze nie powiadamiano.', 'wp-bip' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bip-mail-powiadomienia-adres"><?php esc_html_e( 'Adres powiadomień', 'wp-bip' ); ?></label></th>
					<td><input type="email" class="regular-text" id="bip-mail-powiadomienia-adres" name="<?php echo esc_attr( $name ); ?>[powiadomienia_adres]" value="<?php echo esc_attr( $s['powiadomienia_adres'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>"></td>
				</tr>
			</table>

			<?php submit_button( __( 'Zapisz ustawienia poczty', 'wp-bip' ) ); ?>
		</form>

		<h2 id="bip-mail-test-h"><?php esc_html_e( 'Wiadomość testowa', 'wp-bip' ); ?></h2>
		<form method="post" class="wp-bip-mail-test" aria-labelledby="bip-mail-test-h">
			<?php wp_nonce_field( 'wp_bip_mail_test' ); ?>
			<p><?php esc_html_e( 'Najpierw zapisz ustawienia. Test wysyła wiadomość zapisanymi ustawieniami; przy błędzie pokazuje zapis rozmowy z serwerem SMTP i podpowiedź.', 'wp-bip' ); ?></p>
			<p>
				<label for="bip-mail-to"><?php esc_html_e( 'Odbiorca', 'wp-bip' ); ?></label>
				<input type="email" class="regular-text" id="bip-mail-to" name="wp_bip_mail_to" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" autocomplete="email" required>
				<?php submit_button( __( 'Wyślij wiadomość testową', 'wp-bip' ), 'secondary', 'wp_bip_mail_test', false ); ?>
			</p>
		</form>
	</div>
	<?php
}

/*
 * Komunikat w panelu, gdy wysyłka poczty nie działa (do pierwszej udanej wysyłki).
 */
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! current_user_can( 'manage_options' ) || ! wp_bip_mail_failing() || ( $screen && 'bip_page_wp-bip-poczta' === $screen->id ) ) {
			return;
		}
		$error = wp_bip_mail_state()['blad'];
		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Wysyłka poczty e-mail z serwisu nie działa.', 'wp-bip' ) . '</strong> ';
		/* translators: 1: data, 2: temat, 3: błąd */
		echo esc_html( sprintf( __( 'Wiadomość z %1$s („%2$s”) nie została wysłana: %3$s', 'wp-bip' ), wp_date( 'j F Y, H:i', (int) $error['time'] ), $error['temat'], $error['tresc'] ) );
		echo ' <a href="' . esc_url( admin_url( 'admin.php?page=wp-bip-poczta' ) ) . '">' . esc_html__( 'Ustawienia poczty e-mail', 'wp-bip' ) . '</a></p></div>';
	}
);

/*
 * ===== Diagnostyka bezpieczeństwa =====
 */

/**
 * Sprawdzenie wysyłki poczty (lokalne, do wp_bip_sec_local_checks()).
 */
function wp_bip_mail_check(): array {
	$s     = wp_bip_mail_settings();
	$state = wp_bip_mail_state();
	$title = __( 'Wysyłka poczty e-mail', 'wp-bip' );
	$link  = '<a href="' . esc_url( admin_url( 'admin.php?page=wp-bip-poczta' ) ) . '">' . esc_html__( 'BIP → Ustawienia poczty e-mail', 'wp-bip' ) . '</a>';
	$test  = __( 'Wyślij wiadomość testową na tym samym ekranie i sprawdź, czy dotarła (także w folderze ze spamem).', 'wp-bip' );
	if ( $s['haslo_blad'] ) {
		return wp_bip_sec_item( 'mail', 10, 'critical', $title, __( 'Zapisanego hasła SMTP nie da się odczytać (zmieniły się klucze bezpieczeństwa w wp-config.php) - wiadomości nie są wysyłane.', 'wp-bip' ), array( sprintf( /* translators: %s: link */ __( 'Wpisz hasło ponownie w %s.', 'wp-bip' ), $link ), $test ) );
	}
	if ( wp_bip_mail_failing() ) {
		return wp_bip_sec_item(
			'mail',
			10,
			'critical',
			$title,
			/* translators: 1: data, 2: błąd */
			sprintf( __( 'Ostatnia wiadomość (%1$s) nie została wysłana: %2$s Reset hasła i powiadomienia nie docierają.', 'wp-bip' ), wp_date( 'j F Y, H:i', (int) $state['blad']['time'] ), $state['blad']['tresc'] ),
			array( sprintf( /* translators: %s: link */ __( 'Sprawdź dane serwera w %s.', 'wp-bip' ), $link ), $test )
		);
	}
	if ( ! wp_bip_mail_smtp() ) {
		return wp_bip_sec_item(
			'mail',
			10,
			'warning',
			$title,
			__( 'Wiadomości (reset hasła, powiadomienia o aktualizacjach i bezpieczeństwie) wysyła funkcja PHP mail() - bez logowania do skrzynki. Często trafiają do spamu albo nie docierają, a hosting może tę funkcję wyłączyć.', 'wp-bip' ),
			array(
				__( 'Załóż skrzynkę do wysyłki z serwisu (np. bip@twojadomena.pl) w hostingu lub u dostawcy poczty.', 'wp-bip' ),
				sprintf( /* translators: %s: link */ __( 'Wpisz dane serwera SMTP w %s i wybierz wysyłkę przez serwer SMTP.', 'wp-bip' ), $link ),
				$test,
			)
		);
	}
	if ( 'none' === $s['szyfrowanie'] && $s['logowanie'] && ! in_array( $s['host'], array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
		return wp_bip_sec_item( 'mail', 10, 'warning', $title, __( 'Połączenie z serwerem SMTP nie jest szyfrowane - login, hasło i treść wiadomości przechodzą przez sieć jawnym tekstem.', 'wp-bip' ), array( sprintf( /* translators: %s: link */ __( 'Wybierz szyfrowanie SSL/TLS (port 465) lub STARTTLS (port 587) w %s.', 'wp-bip' ), $link ), $test ) );
	}
	if ( ! $s['weryfikacja'] ) {
		return wp_bip_sec_item( 'mail', 10, 'warning', $title, __( 'Certyfikat serwera SMTP nie jest sprawdzany - połączenie (z hasłem do skrzynki) można przechwycić.', 'wp-bip' ), array( sprintf( /* translators: %s: link */ __( 'Włącz sprawdzanie certyfikatu w %s; jeśli test się nie powiedzie, użyj nazwy serwera zgodnej z certyfikatem (np. z panelu hostingu).', 'wp-bip' ), $link ) ) );
	}
	if ( ! $state['ok'] ) {
		return wp_bip_sec_item( 'mail', 10, 'info', $title, __( 'Wysyłka przez serwer SMTP jest ustawiona, ale żadna wiadomość nie została jeszcze wysłana.', 'wp-bip' ), array( $test ) );
	}
	return wp_bip_sec_item(
		'mail',
		10,
		'ok',
		$title,
		/* translators: 1: serwer, 2: data */
		sprintf( __( 'Wiadomości są wysyłane przez serwer SMTP %1$s z szyfrowaniem. Ostatnia udana wysyłka: %2$s.', 'wp-bip' ), $s['host'], wp_date( 'j F Y, H:i', (int) $state['ok'] ) )
	);
}

/**
 * Rekordy SPF i DMARC domeny nadawcy (sprawdzenie „z zewnątrz”, raz na dobę).
 */
function wp_bip_mail_dns_check(): array {
	$domain = wp_bip_mail_domain();
	$title  = __( 'SPF i DMARC domeny nadawcy', 'wp-bip' );
	if ( ! function_exists( 'dns_get_record' ) || '' === $domain ) {
		return wp_bip_sec_item( 'mail_dns', 10, 'unknown', $title, __( 'Serwer nie pozwala sprawdzić rekordów DNS.', 'wp-bip' ) );
	}
	$txt = function ( string $name ): ?array {
		$records = @dns_get_record( $name, DNS_TXT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- brak rekordu to nie błąd.
		return false === $records ? null : array_map( fn ( $r ) => (string) ( $r['txt'] ?? implode( '', (array) ( $r['entries'] ?? array() ) ) ), $records );
	};
	$spf_records = $txt( $domain );
	if ( null === $spf_records ) {
		return wp_bip_sec_item( 'mail_dns', 10, 'unknown', $title, __( 'Nie udało się odczytać rekordów DNS domeny.', 'wp-bip' ) );
	}
	$spf   = current( array_filter( $spf_records, fn ( $r ) => str_starts_with( strtolower( $r ), 'v=spf1' ) ) );
	$dmarc = current( array_filter( (array) $txt( '_dmarc.' . $domain ), fn ( $r ) => str_starts_with( strtolower( $r ), 'v=dmarc1' ) ) );
	if ( $spf && $dmarc ) {
		/* translators: 1: domena, 2: rekord SPF, 3: rekord DMARC */
		return wp_bip_sec_item( 'mail_dns', 10, 'ok', $title, sprintf( __( 'Domena %1$s ma rekordy SPF (%2$s) i DMARC (%3$s).', 'wp-bip' ), $domain, $spf, $dmarc ) );
	}
	$missing = array_filter( array( $spf ? '' : 'SPF', $dmarc ? '' : 'DMARC' ) );
	return wp_bip_sec_item(
		'mail_dns',
		10,
		'warning',
		$title,
		/* translators: 1: domena, 2: brakujące rekordy */
		sprintf( __( 'Domena %1$s, z której wychodzą wiadomości serwisu, nie ma rekordu %2$s. Serwery pocztowe (Gmail, Microsoft) odrzucają lub kierują do spamu wiadomości z takich domen, a ktoś może się pod nią podszywać.', 'wp-bip' ), $domain, implode( __( ' ani ', 'wp-bip' ), $missing ) ),
		array(
			__( 'W strefie DNS domeny (panel rejestratora lub hostingu) dodaj brakujące rekordy TXT - albo poproś o to hosting.', 'wp-bip' ),
			__( 'SPF wymienia serwery, które mogą wysyłać pocztę z domeny: dla poczty w hostingu - zgodnie z instrukcją hostingu, dla Google Workspace <code>include:_spf.google.com</code>, dla Microsoft 365 <code>include:spf.protection.outlook.com</code>.', 'wp-bip' ),
			__( 'DMARC zacznij od polityki <code>p=none</code> (tylko raporty), po kilku tygodniach zmień na <code>p=quarantine</code>.', 'wp-bip' ),
		),
		array(
			'dns' => ( $spf ? '' : $domain . ".  TXT  \"v=spf1 a mx ~all\"\n" ) . ( $dmarc ? '' : '_dmarc.' . $domain . '.  TXT  "v=DMARC1; p=none; rua=mailto:' . get_option( 'admin_email' ) . '"' ),
		)
	);
}
