<?php
/**
 * Weryfikacja dwuetapowa (2FA) – kody jednorazowe TOTP (RFC 6238) z aplikacji uwierzytelniającej
 * oraz kody zapasowe. Zastępuje wtyczki typu Two Factor.
 *
 * - Każdy użytkownik włącza ją sam: Użytkownicy (Profil) → Weryfikacja dwuetapowa. Do czasu włączenia
 *   na każdym ekranie panelu widzi baner z zaleceniem.
 * - Logowanie: po poprawnym haśle WordPress nie tworzy sesji, tylko pyta o kod (15 minut, 5 prób; błędne kody
 *   liczą się do limitu nieudanych logowań). Kod z aplikacji działa jeden raz (ochrona przed powtórzeniem).
 * - Sekret jest zaszyfrowany kluczem z soli wp-config.php (sam zrzut bazy go nie ujawnia), kody zapasowe –
 *   zapisane jako skróty haseł, każdy działa raz.
 * - Utrata telefonu i kodów: inny administrator wyłącza weryfikację w profilu konta. W ostateczności
 *   stała WP_BIP_DISABLE_2FA w wp-config.php wyłącza ją dla wszystkich (diagnostyka bezpieczeństwa to pokazuje).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

const WP_BIP_2FA_META    = '_wp_bip_2fa';
const WP_BIP_2FA_CODES   = '_wp_bip_2fa_codes';
const WP_BIP_2FA_PENDING = '_wp_bip_2fa_pending';
const WP_BIP_2FA_LOGIN   = '_wp_bip_2fa_login';
const WP_BIP_2FA_TIMEOUT = 15 * MINUTE_IN_SECONDS;
const WP_BIP_QR_BYTES    = 213; // Kod QR wersji 10, poziom korekcji M, tryb bajtowy.

/**
 * Czy weryfikacja dwuetapowa działa (nie wyłączono jej awaryjnie stałą w wp-config.php).
 */
function wp_bip_2fa_available(): bool {
	return ! ( defined( 'WP_BIP_DISABLE_2FA' ) && WP_BIP_DISABLE_2FA );
}

function wp_bip_2fa_enabled( int $user_id ): bool {
	$data = get_user_meta( $user_id, WP_BIP_2FA_META, true );
	return is_array( $data ) && ! empty( $data['secret'] );
}

/**
 * Adres ekranu weryfikacji (Użytkownicy → … dla administratorów, Profil → … dla pozostałych).
 */
function wp_bip_2fa_url(): string {
	return add_query_arg( 'page', 'wp-bip-2fa', admin_url( current_user_can( 'edit_users' ) ? 'users.php' : 'profile.php' ) );
}

/*
 * Kryptografia: TOTP i kody zapasowe (sekret szyfruje wp_bip_seal() z inc/security.php).
 */
function wp_bip_base32( string $data ): string {
	$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	$bits     = '';
	foreach ( str_split( $data ) as $char ) {
		$bits .= str_pad( decbin( ord( $char ) ), 8, '0', STR_PAD_LEFT );
	}
	$out = '';
	foreach ( str_split( $bits, 5 ) as $chunk ) {
		$out .= $alphabet[ bindec( str_pad( $chunk, 5, '0' ) ) ];
	}
	return $out;
}

/**
 * Kod TOTP (6 cyfr, krok 30 s, HMAC-SHA1 – standard obsługiwany przez wszystkie aplikacje).
 */
function wp_bip_totp( string $secret, int $step ): string {
	$hash   = hash_hmac( 'sha1', pack( 'J', $step ), $secret, true );
	$offset = ord( $hash[19] ) & 0x0f;
	$value  = ( unpack( 'N', substr( $hash, $offset, 4 ) )[1] & 0x7fffffff ) % 1000000;
	return str_pad( (string) $value, 6, '0', STR_PAD_LEFT );
}

/**
 * Krok czasowy, dla którego kod jest poprawny (±30 s na różnicę zegarów), albo null.
 */
function wp_bip_totp_match( string $secret, string $code, int $after = 0 ): ?int {
	$code = preg_replace( '/\D/', '', $code );
	if ( 6 !== strlen( $code ) ) {
		return null;
	}
	$now = intdiv( time(), 30 );
	foreach ( array( $now, $now - 1, $now + 1 ) as $step ) {
		if ( $step > $after && hash_equals( wp_bip_totp( $secret, $step ), $code ) ) {
			return $step;
		}
	}
	return null;
}

/**
 * Sprawdzenie kodu z aplikacji dla konta z włączoną weryfikacją (kod działa raz).
 */
function wp_bip_2fa_check_totp( int $user_id, string $code ): bool {
	$data   = get_user_meta( $user_id, WP_BIP_2FA_META, true );
	$secret = is_array( $data ) ? wp_bip_unseal( (string) ( $data['secret'] ?? '' ), 'wp-bip-2fa' ) : null;
	if ( null === $secret ) {
		return false;
	}
	$step = wp_bip_totp_match( $secret, $code, (int) ( $data['step'] ?? 0 ) );
	if ( null === $step ) {
		return false;
	}
	// Atomowe „zajęcie” kroku czasu: ten sam kod wysłany równolegle przechodzi tylko raz.
	if ( 1 !== wp_bip_counter_incr( '2fa_step|' . $user_id . '|' . $step, 5 * MINUTE_IN_SECONDS ) ) {
		return false;
	}
	$data['step'] = $step;
	update_user_meta( $user_id, WP_BIP_2FA_META, $data );
	return true;
}

function wp_bip_2fa_normalize_recovery( string $code ): string {
	return strtolower( (string) preg_replace( '/[^a-z0-9]/i', '', $code ) );
}

/**
 * Sprawdzenie i zużycie kodu zapasowego.
 */
function wp_bip_2fa_check_recovery( int $user_id, string $code ): bool {
	$code   = wp_bip_2fa_normalize_recovery( $code );
	$hashes = (array) get_user_meta( $user_id, WP_BIP_2FA_CODES, true );
	if ( 10 !== strlen( $code ) ) {
		return false;
	}
	foreach ( $hashes as $i => $hash ) {
		if ( is_string( $hash ) && wp_check_password( $code, $hash ) ) {
			if ( 1 !== wp_bip_counter_incr( '2fa_rec|' . $user_id . '|' . md5( $hash ), DAY_IN_SECONDS ) ) {
				return false; // ten sam kod zapasowy wysłany równolegle – działa tylko raz
			}
			unset( $hashes[ $i ] );
			update_user_meta( $user_id, WP_BIP_2FA_CODES, array_values( $hashes ) );
			do_action( 'wp_bip_2fa_recovery_used', $user_id, count( $hashes ) );
			return true;
		}
	}
	return false;
}

/**
 * Nowe kody zapasowe (10 × 10 znaków bez myląco podobnych, np. 0/o, 1/l). Zwraca je do jednorazowego pokazania.
 *
 * @return string[]
 */
function wp_bip_2fa_new_recovery( int $user_id ): array {
	$chars  = 'abcdefghjkmnpqrstuvwxyz23456789';
	$codes  = array();
	$hashes = array();
	for ( $i = 0; $i < 10; $i++ ) {
		$code = '';
		for ( $j = 0; $j < 10; $j++ ) {
			$code .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
		}
		$codes[]  = substr( $code, 0, 5 ) . '-' . substr( $code, 5 );
		$hashes[] = wp_hash_password( $code );
	}
	update_user_meta( $user_id, WP_BIP_2FA_CODES, $hashes );
	return $codes;
}

function wp_bip_2fa_recovery_left( int $user_id ): int {
	return count( array_filter( (array) get_user_meta( $user_id, WP_BIP_2FA_CODES, true ) ) );
}

function wp_bip_2fa_disable( int $user_id ): void {
	delete_user_meta( $user_id, WP_BIP_2FA_META );
	delete_user_meta( $user_id, WP_BIP_2FA_CODES );
	delete_user_meta( $user_id, WP_BIP_2FA_PENDING );
	delete_user_meta( $user_id, WP_BIP_2FA_LOGIN );
}

/**
 * Kod QR jako SVG (dane w kodzie: adres otpauth:// dla aplikacji uwierzytelniającej).
 */
function wp_bip_qr_svg( string $data, string $label ): string {
	if ( ! class_exists( '\Mpdf\QrCode\QrCode' ) && is_readable( WP_BIP_DIR . '/vendor/autoload.php' ) ) {
		require_once WP_BIP_DIR . '/vendor/autoload.php';
	}
	if ( ! class_exists( '\Mpdf\QrCode\QrCode' ) ) {
		return '';
	}
	// Pojemność kodu QR wersji 10 w trybie bajtowym (dane większych wersji usuwa scripts/trim-vendor.mjs):
	// poziom korekcji M, dla dłuższych danych L. Więcej się nie zmieści – zostaje klucz do przepisania.
	$length = strlen( $data );
	$level  = $length <= WP_BIP_QR_BYTES ? 'M' : ( $length <= 271 ? 'L' : '' );
	if ( '' === $level ) {
		return '';
	}
	try {
		$qr = new \Mpdf\QrCode\QrCode( $data, $level );
	} catch ( \Throwable $e ) {
		return '';
	}
	$size  = $qr->getQrSize();
	$final = $qr->getFinal();
	$path  = '';
	for ( $y = 0; $y < $size; $y++ ) {
		for ( $x = 0; $x < $size; $x++ ) {
			if ( empty( $final[ $x + $y * $size + 1 ] ) ) {
				continue;
			}
			$run = 1;
			while ( $x + $run < $size && ! empty( $final[ $x + $run + $y * $size + 1 ] ) ) {
				++$run;
			}
			$path .= "M{$x} {$y}h{$run}v1h-{$run}z";
			$x    += $run - 1;
		}
	}
	return '<svg class="wp-bip-qr" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $size . ' ' . $size . '" width="220" height="220" role="img" aria-label="' . esc_attr( $label ) . '" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' . esc_attr( $path ) . '"/></svg>';
}

/**
 * Adres otpauth:// dla aplikacji uwierzytelniającej. Nazwa wydawcy (podmiotu) występuje raz – w parametrze issuer –
 * a parametry domyślne (SHA1, 6 cyfr, 30 s) są pominięte, żeby adres zmieścił się w kodzie QR (WP_BIP_QR_BYTES).
 * Zbyt długa nazwa jest przycinana: polska litera po zakodowaniu zajmuje 6 bajtów. Nazwa: filtr wp_bip_2fa_issuer.
 */
function wp_bip_2fa_uri( WP_User $user, string $secret ): string {
	$base   = 'otpauth://totp/' . rawurlencode( $user->user_login ) . '?secret=' . wp_bip_base32( $secret ) . '&issuer=';
	$issuer = trim( (string) apply_filters( 'wp_bip_2fa_issuer', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $user ) );
	while ( '' !== $issuer && strlen( $base . rawurlencode( $issuer ) ) > WP_BIP_QR_BYTES ) {
		$issuer = trim( mb_substr( $issuer, 0, -1 ) );
	}
	return $base . rawurlencode( '' !== $issuer ? $issuer : 'BIP' );
}

/*
 * Logowanie: po poprawnym haśle – drugi krok zamiast sesji.
 */
add_filter(
	'authenticate',
	function ( $user ) {
		if ( ! $user instanceof WP_User || ! wp_bip_2fa_available() || ! wp_bip_2fa_enabled( $user->ID ) ) {
			return $user;
		}
		// Poza formularzem logowania (np. wp_signon() wywołane przez inny kod) – bez drugiego kroku nie ma sesji.
		if ( 'wp-login.php' !== ( $GLOBALS['pagenow'] ?? '' ) || empty( $_POST['log'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return new WP_Error( 'wp_bip_2fa_required', __( '<strong>Błąd:</strong> to konto wymaga weryfikacji dwuetapowej – zaloguj się przez formularz logowania.', 'wp-bip' ) );
		}
		$token = wp_generate_password( 40, false );
		update_user_meta(
			$user->ID,
			WP_BIP_2FA_LOGIN,
			array(
				'hash'    => hash_hmac( 'sha256', $token, wp_salt( 'nonce' ) ),
				'expires' => time() + WP_BIP_2FA_TIMEOUT,
				'tries'   => 0,
			)
		);
		// phpcs:disable WordPress.Security.NonceVerification
		wp_bip_2fa_login_form(
			$user,
			$token,
			array(
				'remember'    => ! empty( $_POST['rememberme'] ),
				'redirect_to' => isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : '',
				'interim'     => isset( $_REQUEST['interim-login'] ),
			)
		);
		// phpcs:enable
		exit;
	},
	200 // Po sprawdzeniu hasła (20), blokady konta (99) i limitu prób (100).
);

/**
 * Formularz drugiego kroku logowania.
 *
 * @param array{remember:bool,redirect_to:string,interim:bool} $state
 */
function wp_bip_2fa_login_form( WP_User $user, string $token, array $state, ?WP_Error $error = null ): void {
	$GLOBALS['interim_login'] = $state['interim'];
	nocache_headers();
	login_header( __( 'Weryfikacja dwuetapowa', 'wp-bip' ), '', $error );
	?>
	<form name="wp_bip_2fa" id="loginform" action="<?php echo esc_url( site_url( 'wp-login.php?action=wp_bip_2fa', 'login_post' ) ); ?>" method="post" autocomplete="off">
		<h2 class="wp-bip-2fa-title"><?php esc_html_e( 'Weryfikacja dwuetapowa', 'wp-bip' ); ?></h2>
		<p id="wp-bip-2fa-help"><?php esc_html_e( 'Otwórz aplikację uwierzytelniającą w telefonie i wpisz 6-cyfrowy kod widoczny przy tym serwisie.', 'wp-bip' ); ?></p>
		<p>
			<label for="wp-bip-2fa-code"><?php esc_html_e( 'Kod z aplikacji', 'wp-bip' ); ?></label>
			<input type="text" name="wp_bip_2fa_code" id="wp-bip-2fa-code" class="input" inputmode="numeric" autocomplete="one-time-code" maxlength="7" size="7" aria-describedby="wp-bip-2fa-help">
		</p>
		<details class="wp-bip-2fa-recovery">
			<summary><?php esc_html_e( 'Nie masz dostępu do telefonu? Użyj kodu zapasowego', 'wp-bip' ); ?></summary>
			<p>
				<label for="wp-bip-2fa-recovery"><?php esc_html_e( 'Kod zapasowy', 'wp-bip' ); ?></label>
				<input type="text" name="wp_bip_2fa_recovery" id="wp-bip-2fa-recovery" class="input" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="11">
			</p>
		</details>
		<p class="description">
			<?php
			/* translators: %d: liczba minut */
			echo esc_html( sprintf( __( 'Na wpisanie kodu masz %d minut. Po tym czasie wystarczy zalogować się ponownie.', 'wp-bip' ), (int) ( WP_BIP_2FA_TIMEOUT / MINUTE_IN_SECONDS ) ) );
			?>
		</p>
		<input type="hidden" name="wp_bip_2fa_user" value="<?php echo esc_attr( (string) $user->ID ); ?>">
		<input type="hidden" name="wp_bip_2fa_token" value="<?php echo esc_attr( $token ); ?>">
		<input type="hidden" name="rememberme" value="<?php echo $state['remember'] ? 'forever' : ''; ?>">
		<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $state['redirect_to'] ); ?>">
		<?php if ( $state['interim'] ) : ?>
			<input type="hidden" name="interim-login" value="1">
		<?php endif; ?>
		<p class="submit"><input type="submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Zaloguj się', 'wp-bip' ); ?>"></p>
	</form>
	<p id="nav"><a href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( 'Wróć do logowania', 'wp-bip' ); ?></a></p>
	<?php
	login_footer( 'wp-bip-2fa-code' );
}

/*
 * Drugi krok: wp-login.php?action=wp_bip_2fa.
 */
add_action(
	'login_form_wp_bip_2fa',
	function () {
		// phpcs:disable WordPress.Security.NonceVerification -- jednorazowy token logowania zamiast nonce (brak sesji).
		$user  = get_userdata( absint( $_POST['wp_bip_2fa_user'] ?? 0 ) );
		$token = (string) wp_unslash( $_POST['wp_bip_2fa_token'] ?? '' );
		$state = array(
			'remember'    => ! empty( $_POST['rememberme'] ),
			'redirect_to' => isset( $_POST['redirect_to'] ) && is_string( $_POST['redirect_to'] ) ? wp_unslash( $_POST['redirect_to'] ) : '',
			'interim'     => isset( $_REQUEST['interim-login'] ),
		);
		$code     = sanitize_text_field( wp_unslash( $_POST['wp_bip_2fa_code'] ?? '' ) );
		$recovery = sanitize_text_field( wp_unslash( $_POST['wp_bip_2fa_recovery'] ?? '' ) );
		// phpcs:enable
		$data = $user ? get_user_meta( $user->ID, WP_BIP_2FA_LOGIN, true ) : null;
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! $user || ! is_array( $data ) || '' === $token
			|| ! hash_equals( (string) $data['hash'], hash_hmac( 'sha256', $token, wp_salt( 'nonce' ) ) ) ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}
		$expired = (int) $data['expires'] < time();
		$locked  = wp_bip_option( 'limit_logowania' ) && wp_bip_login_locked( $user->user_login );
		if ( $expired || $locked ) {
			delete_user_meta( $user->ID, WP_BIP_2FA_LOGIN );
			$error = $expired
				? __( 'Czas na wpisanie kodu minął. Zaloguj się ponownie.', 'wp-bip' )
				: __( '<strong>Błąd:</strong> zbyt wiele nieudanych prób logowania. Spróbuj ponownie za 15 minut.', 'wp-bip' );
			$GLOBALS['interim_login'] = $state['interim'];
			login_header( __( 'Weryfikacja dwuetapowa', 'wp-bip' ), '', new WP_Error( 'wp_bip_2fa_expired', $error ) );
			echo '<p id="nav"><a href="' . esc_url( wp_login_url() ) . '">' . esc_html__( 'Zaloguj się', 'wp-bip' ) . '</a></p>';
			login_footer();
			exit;
		}

		// Licznik prób zwiększany atomowo PRZED sprawdzeniem kodu – równoległe żądania nie dostaną więcej niż 5 prób.
		$try = wp_bip_counter_incr( '2fa_tries|' . $user->ID . '|' . $data['hash'], 20 * MINUTE_IN_SECONDS );
		$ok  = $try <= 5 && ( ( '' !== $code && wp_bip_2fa_check_totp( $user->ID, $code ) ) || ( '' !== $recovery && wp_bip_2fa_check_recovery( $user->ID, $recovery ) ) );
		if ( ! $ok ) {
			$data['tries'] = max( (int) $data['tries'] + 1, $try );
			wp_bip_login_register_failure( $user->user_login );
			do_action( 'wp_bip_2fa_failed', $user );
			if ( $data['tries'] >= 5 ) {
				delete_user_meta( $user->ID, WP_BIP_2FA_LOGIN );
				$GLOBALS['interim_login'] = $state['interim'];
				login_header( __( 'Weryfikacja dwuetapowa', 'wp-bip' ), '', new WP_Error( 'wp_bip_2fa_tries', __( '<strong>Błąd:</strong> 5 razy wpisano nieprawidłowy kod. Zaloguj się ponownie.', 'wp-bip' ) ) );
				echo '<p id="nav"><a href="' . esc_url( wp_login_url() ) . '">' . esc_html__( 'Zaloguj się', 'wp-bip' ) . '</a></p>';
				login_footer();
				exit;
			}
			update_user_meta( $user->ID, WP_BIP_2FA_LOGIN, $data );
			wp_bip_2fa_login_form( $user, $token, $state, new WP_Error( 'wp_bip_2fa_invalid', __( '<strong>Błąd:</strong> nieprawidłowy albo już użyty kod. Sprawdź, czy zegar telefonu ustawia się automatycznie, i wpisz aktualny kod.', 'wp-bip' ) ) );
			exit;
		}

		delete_user_meta( $user->ID, WP_BIP_2FA_LOGIN );
		wp_set_auth_cookie( $user->ID, $state['remember'], is_ssl() );
		wp_set_current_user( $user->ID );
		do_action( 'wp_login', $user->user_login, $user );

		if ( $state['interim'] ) {
			$GLOBALS['interim_login'] = 'success';
			login_header( '', '<p class="message">' . esc_html__( 'Zalogowano.', 'wp-bip' ) . '</p>' );
			echo '</div>';
			do_action( 'login_footer' );
			echo '</body></html>';
			exit;
		}
		$requested   = $state['redirect_to'];
		$redirect_to = (string) apply_filters( 'login_redirect', '' !== $requested ? $requested : admin_url(), $requested, $user );
		if ( '' === $redirect_to || admin_url() === $redirect_to ) {
			$redirect_to = $user->has_cap( 'edit_posts' ) ? admin_url() : admin_url( 'profile.php' );
		}
		wp_safe_redirect( $redirect_to );
		exit;
	}
);

/*
 * Ekran: Użytkownicy (Profil) → Weryfikacja dwuetapowa.
 */
add_action(
	'admin_menu',
	function () {
		$hook = add_users_page( __( 'Weryfikacja dwuetapowa', 'wp-bip' ), __( 'Weryfikacja dwuetapowa', 'wp-bip' ), 'read', 'wp-bip-2fa', 'wp_bip_2fa_page' );
		if ( $hook ) {
			add_action( 'load-' . $hook, 'wp_bip_2fa_handle' );
		}
	}
);

/**
 * Wynik ostatniej akcji na ekranie (komunikat, kody zapasowe do pokazania).
 *
 * @return array{notice?:array{0:string,1:string},codes?:string[]}
 */
function wp_bip_2fa_result( ?array $set = null ): array {
	static $result = array();
	if ( null !== $set ) {
		$result = $set;
	}
	return $result;
}

function wp_bip_2fa_handle(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['wp_bip_2fa_action'] ) ) {
		return;
	}
	check_admin_referer( 'wp_bip_2fa' );
	$user   = wp_get_current_user();
	$action = sanitize_key( $_POST['wp_bip_2fa_action'] );
	$code   = sanitize_text_field( wp_unslash( $_POST['wp_bip_2fa_code'] ?? '' ) );

	switch ( $action ) {
		case 'start':
			if ( ! wp_bip_2fa_enabled( $user->ID ) ) {
				update_user_meta(
					$user->ID,
					WP_BIP_2FA_PENDING,
					array(
						'secret' => wp_bip_seal( random_bytes( 20 ), 'wp-bip-2fa' ),
						'time'   => time(),
					)
				);
			}
			break;

		case 'cancel':
			delete_user_meta( $user->ID, WP_BIP_2FA_PENDING );
			break;

		case 'confirm':
			$pending = get_user_meta( $user->ID, WP_BIP_2FA_PENDING, true );
			$secret  = is_array( $pending ) ? wp_bip_unseal( (string) $pending['secret'], 'wp-bip-2fa' ) : null;
			$step    = null !== $secret ? wp_bip_totp_match( $secret, $code ) : null;
			if ( null === $step ) {
				wp_bip_2fa_result( array( 'notice' => array( 'error', __( 'Kod jest nieprawidłowy. Sprawdź, czy w aplikacji dodano właściwy klucz i czy zegar telefonu ustawia się automatycznie, a potem wpisz aktualny kod.', 'wp-bip' ) ) ) );
				return;
			}
			update_user_meta(
				$user->ID,
				WP_BIP_2FA_META,
				array(
					'secret' => $pending['secret'],
					'since'  => time(),
					'step'   => $step,
				)
			);
			delete_user_meta( $user->ID, WP_BIP_2FA_PENDING );
			// Sesje otwarte przed włączeniem (np. na innym komputerze) przestają działać.
			WP_Session_Tokens::get_instance( $user->ID )->destroy_others( wp_get_session_token() );
			do_action( 'wp_bip_2fa_enabled', $user->ID );
			wp_bip_2fa_result(
				array(
					'notice' => array( 'success', __( 'Weryfikacja dwuetapowa jest włączona. Pozostałe sesje tego konta zostały zakończone.', 'wp-bip' ) ),
					'codes'  => wp_bip_2fa_new_recovery( $user->ID ),
				)
			);
			break;

		case 'codes':
			if ( ! wp_bip_2fa_check_totp( $user->ID, $code ) ) {
				wp_bip_2fa_result( array( 'notice' => array( 'error', __( 'Kod z aplikacji jest nieprawidłowy – nowe kody zapasowe nie zostały utworzone.', 'wp-bip' ) ) ) );
				return;
			}
			do_action( 'wp_bip_2fa_codes', $user->ID );
			wp_bip_2fa_result(
				array(
					'notice' => array( 'success', __( 'Utworzono nowe kody zapasowe. Poprzednie przestały działać.', 'wp-bip' ) ),
					'codes'  => wp_bip_2fa_new_recovery( $user->ID ),
				)
			);
			break;

		case 'disable':
			// Limit prób także tutaj (przechwycona sesja nie może zgadywać kodu bez końca).
			if ( wp_bip_counter_incr( '2fa_disable|' . $user->ID, 15 * MINUTE_IN_SECONDS ) > 5 ) {
				do_action( 'wp_bip_2fa_failed', $user );
				wp_bip_2fa_result( array( 'notice' => array( 'error', __( 'Zbyt wiele prób. Spróbuj ponownie za 15 minut.', 'wp-bip' ) ) ) );
				return;
			}
			if ( ! wp_bip_2fa_check_totp( $user->ID, $code ) && ! wp_bip_2fa_check_recovery( $user->ID, $code ) ) {
				do_action( 'wp_bip_2fa_failed', $user );
				wp_bip_2fa_result( array( 'notice' => array( 'error', __( 'Kod jest nieprawidłowy – weryfikacja dwuetapowa pozostaje włączona.', 'wp-bip' ) ) ) );
				return;
			}
			wp_bip_2fa_disable( $user->ID );
			do_action( 'wp_bip_2fa_disabled', $user->ID, $user->ID );
			wp_bip_2fa_result( array( 'notice' => array( 'warning', __( 'Weryfikacja dwuetapowa jest wyłączona. Do konta wystarczy teraz samo hasło.', 'wp-bip' ) ) ) );
			break;
	}
}

/**
 * Pole kodu z aplikacji (formularze na ekranie weryfikacji).
 */
function wp_bip_2fa_code_field( string $id, string $label, bool $recovery = false ): void {
	?>
	<p>
		<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><br>
		<input type="text" id="<?php echo esc_attr( $id ); ?>" name="wp_bip_2fa_code" class="regular-text wp-bip-2fa-input" <?php echo $recovery ? 'maxlength="11"' : 'inputmode="numeric" maxlength="7"'; ?> autocomplete="one-time-code" required>
	</p>
	<?php
}

function wp_bip_2fa_page(): void {
	$user    = wp_get_current_user();
	$result  = wp_bip_2fa_result();
	$enabled = wp_bip_2fa_enabled( $user->ID );
	$pending = get_user_meta( $user->ID, WP_BIP_2FA_PENDING, true );
	$secret  = ! $enabled && is_array( $pending ) && (int) $pending['time'] > time() - DAY_IN_SECONDS ? wp_bip_unseal( (string) $pending['secret'], 'wp-bip-2fa' ) : null;
	?>
	<div class="wrap wp-bip-2fa">
		<h1><?php esc_html_e( 'Weryfikacja dwuetapowa', 'wp-bip' ); ?></h1>
		<?php if ( ! empty( $result['notice'] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $result['notice'][0] ); ?>" role="<?php echo 'error' === $result['notice'][0] ? 'alert' : 'status'; ?>"><p><?php echo esc_html( $result['notice'][1] ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! wp_bip_2fa_available() ) : ?>
			<div class="notice notice-error"><p><?php esc_html_e( 'Weryfikacja dwuetapowa jest wyłączona dla całego serwisu stałą WP_BIP_DISABLE_2FA w pliku wp-config.php. Usuń tę stałą, gdy tylko odzyskasz dostęp do kont.', 'wp-bip' ); ?></p></div>
		<?php endif; ?>

		<?php if ( ! empty( $result['codes'] ) ) : ?>
			<section class="wp-bip-2fa-box wp-bip-2fa-box--codes" aria-labelledby="wp-bip-2fa-codes-h">
				<h2 id="wp-bip-2fa-codes-h"><?php esc_html_e( 'Kody zapasowe – zapisz je teraz', 'wp-bip' ); ?></h2>
				<p><?php esc_html_e( 'Każdy kod działa jeden raz i zastępuje kod z aplikacji, gdy nie masz telefonu (zgubienie, wymiana, rozładowanie). Wydrukuj je albo zapisz w menedżerze haseł i przechowuj w bezpiecznym miejscu. Po opuszczeniu tej strony nie będzie można ich ponownie wyświetlić.', 'wp-bip' ); ?></p>
				<ol class="wp-bip-2fa-codes">
					<?php foreach ( $result['codes'] as $recovery ) : ?>
						<li><code><?php echo esc_html( $recovery ); ?></code></li>
					<?php endforeach; ?>
				</ol>
				<p><button type="button" class="button" onclick="window.print()"><?php esc_html_e( 'Drukuj kody', 'wp-bip' ); ?></button></p>
			</section>
		<?php endif; ?>

		<?php if ( $enabled ) : ?>
			<?php
			$data = get_user_meta( $user->ID, WP_BIP_2FA_META, true );
			$left = wp_bip_2fa_recovery_left( $user->ID );
			?>
			<p class="wp-bip-2fa-state wp-bip-2fa-state--on">
				<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
				<?php
				/* translators: %s: data */
				echo esc_html( sprintf( __( 'Weryfikacja dwuetapowa jest włączona (od %s).', 'wp-bip' ), wp_date( 'j F Y', (int) ( $data['since'] ?? time() ) ) ) );
				?>
			</p>
			<p class="<?php echo $left <= 3 ? 'wp-bip-2fa-warn' : ''; ?>">
				<?php
				/* translators: %d: liczba kodów */
				echo esc_html( sprintf( _n( 'Pozostał %d kod zapasowy.', 'Pozostało kodów zapasowych: %d.', $left, 'wp-bip' ), $left ) );
				if ( $left <= 3 ) {
					echo ' ' . esc_html__( 'Utwórz nowe kody, zanim się skończą.', 'wp-bip' );
				}
				?>
			</p>

			<section class="wp-bip-2fa-box" aria-labelledby="wp-bip-2fa-new-h">
				<h2 id="wp-bip-2fa-new-h"><?php esc_html_e( 'Nowe kody zapasowe', 'wp-bip' ); ?></h2>
				<p><?php esc_html_e( 'Poprzednie kody przestaną działać.', 'wp-bip' ); ?></p>
				<form method="post">
					<?php wp_nonce_field( 'wp_bip_2fa' ); ?>
					<input type="hidden" name="wp_bip_2fa_action" value="codes">
					<?php wp_bip_2fa_code_field( 'wp-bip-2fa-code-new', __( 'Aktualny kod z aplikacji', 'wp-bip' ) ); ?>
					<?php submit_button( __( 'Utwórz nowe kody zapasowe', 'wp-bip' ), 'secondary', 'submit', false ); ?>
				</form>
			</section>

			<section class="wp-bip-2fa-box" aria-labelledby="wp-bip-2fa-off-h">
				<h2 id="wp-bip-2fa-off-h"><?php esc_html_e( 'Wyłączenie weryfikacji dwuetapowej', 'wp-bip' ); ?></h2>
				<p><?php esc_html_e( 'Niezalecane: do konta wystarczy wtedy samo hasło. Jeśli zmieniasz telefon – wyłącz weryfikację i od razu włącz ją ponownie na nowym urządzeniu.', 'wp-bip' ); ?></p>
				<form method="post">
					<?php wp_nonce_field( 'wp_bip_2fa' ); ?>
					<input type="hidden" name="wp_bip_2fa_action" value="disable">
					<?php wp_bip_2fa_code_field( 'wp-bip-2fa-code-off', __( 'Kod z aplikacji albo kod zapasowy', 'wp-bip' ), true ); ?>
					<?php submit_button( __( 'Wyłącz weryfikację dwuetapową', 'wp-bip' ), 'delete', 'submit', false ); ?>
				</form>
			</section>

		<?php elseif ( null !== $secret ) : ?>
			<?php $uri = wp_bip_2fa_uri( $user, $secret ); ?>
			<section class="wp-bip-2fa-box" aria-labelledby="wp-bip-2fa-setup-h">
				<h2 id="wp-bip-2fa-setup-h"><?php esc_html_e( 'Dodaj konto do aplikacji uwierzytelniającej', 'wp-bip' ); ?></h2>
				<ol class="wp-bip-2fa-steps">
					<li>
						<?php esc_html_e( 'W aplikacji wybierz dodanie konta i zeskanuj kod QR:', 'wp-bip' ); ?>
						<div class="wp-bip-2fa-qr">
							<?php echo wp_bip_qr_svg( $uri, __( 'Kod QR z kluczem weryfikacji dwuetapowej', 'wp-bip' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG budowany w motywie. ?>
						</div>
						<p>
							<?php esc_html_e( 'Nie możesz zeskanować kodu? Wpisz w aplikacji ten klucz (rodzaj: oparty na czasie):', 'wp-bip' ); ?><br>
							<code class="wp-bip-2fa-secret"><?php echo esc_html( trim( chunk_split( wp_bip_base32( $secret ), 4, ' ' ) ) ); ?></code>
						</p>
						<p><a href="<?php echo esc_url( $uri, array( 'otpauth' ) ); ?>"><?php esc_html_e( 'Otwórz w aplikacji na tym urządzeniu', 'wp-bip' ); ?></a></p>
					</li>
					<li>
						<form method="post">
							<?php wp_nonce_field( 'wp_bip_2fa' ); ?>
							<input type="hidden" name="wp_bip_2fa_action" value="confirm">
							<?php wp_bip_2fa_code_field( 'wp-bip-2fa-code-confirm', __( 'Wpisz 6-cyfrowy kod, który pokazała aplikacja', 'wp-bip' ) ); ?>
							<?php submit_button( __( 'Potwierdź i włącz', 'wp-bip' ), 'primary', 'submit', false ); ?>
						</form>
					</li>
				</ol>
				<form method="post">
					<?php wp_nonce_field( 'wp_bip_2fa' ); ?>
					<input type="hidden" name="wp_bip_2fa_action" value="cancel">
					<?php submit_button( __( 'Anuluj', 'wp-bip' ), 'link', 'submit', false ); ?>
				</form>
			</section>

		<?php else : ?>
			<p class="wp-bip-2fa-state wp-bip-2fa-state--off">
				<span class="dashicons dashicons-warning" aria-hidden="true"></span>
				<?php esc_html_e( 'Weryfikacja dwuetapowa jest wyłączona – do konta wystarczy samo hasło.', 'wp-bip' ); ?>
			</p>
			<p><?php esc_html_e( 'Po włączeniu przy logowaniu, oprócz hasła, wpisujesz kod z aplikacji w telefonie (zmienia się co 30 sekund). Ktoś, kto pozna Twoje hasło – np. z wycieku z innego serwisu albo z fałszywej wiadomości – nie zaloguje się bez Twojego telefonu. Przejęte konto redaktora pozwala zmieniać informacje publiczne w imieniu urzędu, dlatego weryfikację warto stosować na co dzień.', 'wp-bip' ); ?></p>
			<p><?php esc_html_e( 'Potrzebujesz bezpłatnej aplikacji uwierzytelniającej, np. Google Authenticator, Microsoft Authenticator, 2FAS, Aegis lub FreeOTP (telefon), albo menedżera haseł obsługującego kody TOTP (np. Bitwarden, KeePassXC).', 'wp-bip' ); ?></p>
			<form method="post">
				<?php wp_nonce_field( 'wp_bip_2fa' ); ?>
				<input type="hidden" name="wp_bip_2fa_action" value="start">
				<?php submit_button( __( 'Włącz weryfikację dwuetapową', 'wp-bip' ), 'primary', 'submit', false ); ?>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

/*
 * Baner na każdym ekranie panelu dla kont bez weryfikacji (bez możliwości zamknięcia).
 */
function wp_bip_2fa_nag_needed(): bool {
	$user = wp_get_current_user();
	return $user->exists() && wp_bip_2fa_available() && ! wp_bip_2fa_enabled( $user->ID );
}

function wp_bip_2fa_nag_text(): string {
	return __( 'Twoje konto nie ma włączonej weryfikacji dwuetapowej. Bardzo zalecamy jej włączenie i stosowanie na co dzień w pracy z BIP – samo hasło można wykraść lub odgadnąć, a przejęte konto pozwala zmieniać informacje publiczne.', 'wp-bip' );
}

add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! wp_bip_2fa_nag_needed() || ( $screen && str_ends_with( $screen->id, 'page_wp-bip-2fa' ) ) ) {
			return;
		}
		echo '<div class="notice notice-warning wp-bip-2fa-nag"><p><span class="dashicons dashicons-lock" aria-hidden="true"></span> <strong>' . esc_html__( 'Bezpieczeństwo konta:', 'wp-bip' ) . '</strong> ' . esc_html( wp_bip_2fa_nag_text() ) . '</p><p><a class="button button-primary" href="' . esc_url( wp_bip_2fa_url() ) . '">' . esc_html__( 'Włącz weryfikację dwuetapową', 'wp-bip' ) . '</a></p></div>';
	},
	1
);

// Edytor blokowy nie wyświetla admin_notices – ten sam komunikat jako stałe powiadomienie edytora.
add_action(
	'enqueue_block_editor_assets',
	function () {
		if ( ! wp_bip_2fa_nag_needed() ) {
			return;
		}
		wp_add_inline_script(
			'wp-notices',
			sprintf(
				'wp.domReady(function(){wp.data.dispatch("core/notices").createWarningNotice(%s,{id:"wp-bip-2fa",isDismissible:false,actions:[{label:%s,url:%s}]});});',
				wp_json_encode( wp_bip_2fa_nag_text() ),
				wp_json_encode( __( 'Włącz weryfikację dwuetapową', 'wp-bip' ) ),
				wp_json_encode( wp_bip_2fa_url() )
			)
		);
		wp_enqueue_script( 'wp-dom-ready' );
	}
);

/*
 * Profil: stan weryfikacji. Administrator może ją wyłączyć innemu kontu (utrata telefonu i kodów zapasowych).
 */
add_action(
	'show_user_profile',
	function ( WP_User $user ) {
		?>
		<h2><?php esc_html_e( 'Weryfikacja dwuetapowa', 'wp-bip' ); ?></h2>
		<p>
			<?php echo wp_bip_2fa_enabled( $user->ID ) ? esc_html__( 'Włączona.', 'wp-bip' ) : esc_html__( 'Wyłączona – bardzo zalecamy jej włączenie.', 'wp-bip' ); ?>
			<a href="<?php echo esc_url( wp_bip_2fa_url() ); ?>"><?php esc_html_e( 'Zarządzaj weryfikacją dwuetapową', 'wp-bip' ); ?></a>
		</p>
		<?php
	}
);
add_action(
	'edit_user_profile',
	function ( WP_User $user ) {
		$enabled = wp_bip_2fa_enabled( $user->ID );
		?>
		<h2><?php esc_html_e( 'Weryfikacja dwuetapowa', 'wp-bip' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Stan', 'wp-bip' ); ?></th>
				<td>
					<?php if ( ! $enabled ) : ?>
						<?php esc_html_e( 'Wyłączona. Włączyć ją może tylko właściciel konta (na swoim telefonie).', 'wp-bip' ); ?>
					<?php elseif ( current_user_can( 'edit_users' ) ) : ?>
						<?php wp_nonce_field( 'wp_bip_2fa_reset', 'wp_bip_2fa_reset_nonce' ); ?>
						<p><?php esc_html_e( 'Włączona.', 'wp-bip' ); ?></p>
						<label><input type="checkbox" name="wp_bip_2fa_reset" value="1"> <?php esc_html_e( 'Wyłącz weryfikację dwuetapową tego konta (np. po utracie telefonu i kodów zapasowych)', 'wp-bip' ); ?></label>
						<p class="description"><?php esc_html_e( 'Zrób to tylko po potwierdzeniu tożsamości właściciela konta. Zdarzenie trafi do dziennika.', 'wp-bip' ); ?></p>
					<?php else : ?>
						<?php esc_html_e( 'Włączona.', 'wp-bip' ); ?>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}
);
add_action(
	'edit_user_profile_update',
	function ( int $user_id ) {
		if ( empty( $_POST['wp_bip_2fa_reset'] ) || ! isset( $_POST['wp_bip_2fa_reset_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['wp_bip_2fa_reset_nonce'] ) ), 'wp_bip_2fa_reset' )
			|| ! current_user_can( 'edit_users' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		wp_bip_2fa_disable( $user_id );
		WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		do_action( 'wp_bip_2fa_disabled', $user_id, get_current_user_id() );
	}
);

/*
 * Lista użytkowników: kolumna „Weryfikacja dwuetapowa”.
 */
add_filter(
	'manage_users_columns',
	function ( array $columns ) {
		$columns['wp_bip_2fa'] = __( 'Weryfikacja dwuetapowa', 'wp-bip' );
		return $columns;
	}
);
add_filter(
	'manage_users_custom_column',
	function ( $output, string $column, int $user_id ) {
		if ( 'wp_bip_2fa' !== $column ) {
			return $output;
		}
		return wp_bip_2fa_enabled( $user_id )
			? '<span class="wp-bip-status wp-bip-status--ok">' . esc_html__( 'Włączona', 'wp-bip' ) . '</span>'
			: '<span class="wp-bip-status wp-bip-status--warn">' . esc_html__( 'Wyłączona', 'wp-bip' ) . '</span>';
	},
	10,
	3
);
