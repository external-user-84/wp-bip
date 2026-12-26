<?php
/**
 * Konta redaktorów: blokowanie zamiast usuwania (zastępuje wtyczkę Block User Account – te same klucze meta,
 * więc istniejące blokady działają dalej) oraz ochrona przed zgadywaniem haseł.
 *
 * - Konta, które wprowadzały lub zmieniały informacje (są autorami wpisów, rewizji lub plików), nie mogą zostać usunięte:
 *   ich dane są częścią metryczek i rejestru zmian. Takie konto się blokuje.
 * - Blokada: user_status = deactive, opcjonalnie powód (user_status_message) i data wygaśnięcia (block_expiry_date).
 * - Po 5 nieudanych logowaniach z jednego adresu IP na dany login – 15 minut przerwy.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Czy konto jest zablokowane (wygasłe blokady są zdejmowane automatycznie).
 */
function wp_bip_user_blocked( int $user_id ): bool {
	if ( 'deactive' !== get_user_meta( $user_id, 'user_status', true ) ) {
		return false;
	}
	$expiry = (string) get_user_meta( $user_id, 'block_expiry_date', true );
	if ( '' !== $expiry ) {
		$until = date_create_immutable( $expiry, wp_timezone() );
		if ( $until && $until->getTimestamp() <= time() ) {
			wp_bip_user_unblock( $user_id );
			return false;
		}
	}
	return true;
}

function wp_bip_user_block( int $user_id, string $reason = '', string $expiry = '' ): void {
	update_user_meta( $user_id, 'user_status', 'deactive' );
	update_user_meta( $user_id, 'blocked_by', get_current_user_id() );
	update_user_meta( $user_id, 'blocked_date', current_time( 'mysql' ) );
	'' !== $reason ? update_user_meta( $user_id, 'user_status_message', $reason ) : delete_user_meta( $user_id, 'user_status_message' );
	'' !== $expiry ? update_user_meta( $user_id, 'block_expiry_date', $expiry ) : delete_user_meta( $user_id, 'block_expiry_date' );
	WP_Session_Tokens::get_instance( $user_id )->destroy_all();
	do_action( 'wp_bip_user_blocked', $user_id, $reason, $expiry );
}

function wp_bip_user_unblock( int $user_id ): void {
	foreach ( array( 'user_status', 'user_status_message', 'block_expiry_date', 'blocked_by', 'blocked_date' ) as $key ) {
		delete_user_meta( $user_id, $key );
	}
	do_action( 'wp_bip_user_unblocked', $user_id );
}

/**
 * Czy konto ma ślad w treściach BIP (wpisy, rewizje, pliki).
 */
function wp_bip_user_has_content( int $user_id ): bool {
	static $cache = array();
	if ( ! isset( $cache[ $user_id ] ) ) {
		global $wpdb;
		$cache[ $user_id ] = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->posts} WHERE post_author = %d AND post_status <> 'auto-draft' LIMIT 1", $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	return $cache[ $user_id ];
}

/*
 * Logowanie zablokowanego konta jest odrzucane (także przez hasła aplikacji i ciasteczka już wydanych sesji).
 */
add_filter(
	'authenticate',
	function ( $user ) {
		if ( $user instanceof WP_User && wp_bip_user_blocked( $user->ID ) ) {
			do_action( 'wp_bip_blocked_login', $user );
			return new WP_Error( 'wp_bip_blocked', __( '<strong>Błąd:</strong> to konto jest zablokowane. Skontaktuj się z administratorem BIP.', 'wp-bip' ) );
		}
		return $user;
	},
	99
);
add_filter(
	'determine_current_user',
	function ( $user_id ) {
		return $user_id && wp_bip_user_blocked( (int) $user_id ) ? false : $user_id;
	},
	99
);

/*
 * Zakaz usuwania kont, które mają treści w BIP.
 */
add_filter(
	'map_meta_cap',
	function ( array $caps, string $cap, int $user_id, array $args ) {
		if ( in_array( $cap, array( 'delete_user', 'remove_user' ), true ) && ! empty( $args[0] ) && wp_bip_user_has_content( (int) $args[0] ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	},
	10,
	4
);

/*
 * Lista użytkowników: kolumna „Status”, akcje „Zablokuj” / „Odblokuj”, akcje zbiorcze.
 */
add_filter(
	'manage_users_columns',
	function ( array $columns ) {
		$columns['wp_bip_status'] = __( 'Status konta', 'wp-bip' );
		return $columns;
	}
);
add_filter(
	'manage_users_custom_column',
	function ( $output, string $column, int $user_id ) {
		if ( 'wp_bip_status' !== $column ) {
			return $output;
		}
		if ( ! wp_bip_user_blocked( $user_id ) ) {
			return '<span class="wp-bip-status wp-bip-status--ok">' . esc_html__( 'Aktywne', 'wp-bip' ) . '</span>';
		}
		$html   = '<span class="wp-bip-status wp-bip-status--blocked">' . esc_html__( 'Zablokowane', 'wp-bip' ) . '</span>';
		$expiry = (string) get_user_meta( $user_id, 'block_expiry_date', true );
		if ( $expiry ) {
			/* translators: %s: data */
			$html .= '<br><small>' . esc_html( sprintf( __( 'do %s', 'wp-bip' ), wp_bip_date( $expiry, true ) ) ) . '</small>';
		}
		$reason = (string) get_user_meta( $user_id, 'user_status_message', true );
		if ( $reason ) {
			$html .= '<br><small>' . esc_html( $reason ) . '</small>';
		}
		return $html;
	},
	10,
	3
);
add_filter(
	'user_row_actions',
	function ( array $actions, WP_User $user ) {
		if ( get_current_user_id() === $user->ID || ! current_user_can( 'edit_user', $user->ID ) || ! current_user_can( 'promote_users' ) ) {
			return $actions;
		}
		$blocked = wp_bip_user_blocked( $user->ID );
		$url     = wp_nonce_url( add_query_arg( array( 'wp_bip_konto' => $blocked ? 'odblokuj' : 'zablokuj', 'user' => $user->ID ), admin_url( 'users.php' ) ), 'wp_bip_konto_' . $user->ID );
		/* translators: %s: nazwa użytkownika */
		$label = $blocked ? __( 'Odblokuj', 'wp-bip' ) : __( 'Zablokuj', 'wp-bip' );
		$actions['wp_bip_konto'] = '<a href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $label . ': ' . $user->display_name ) . '">' . esc_html( $label ) . '</a>';
		if ( wp_bip_user_has_content( $user->ID ) ) {
			unset( $actions['delete'], $actions['remove'] );
		}
		return $actions;
	},
	10,
	2
);
add_action(
	'load-users.php',
	function () {
		if ( empty( $_GET['wp_bip_konto'] ) || empty( $_GET['user'] ) ) {
			return;
		}
		$user_id = absint( $_GET['user'] );
		check_admin_referer( 'wp_bip_konto_' . $user_id );
		if ( get_current_user_id() === $user_id || ! current_user_can( 'edit_user', $user_id ) || ! current_user_can( 'promote_users' ) ) {
			wp_die( esc_html__( 'Brak uprawnień do zmiany statusu tego konta.', 'wp-bip' ), 403 );
		}
		if ( 'zablokuj' === $_GET['wp_bip_konto'] ) {
			wp_bip_user_block( $user_id );
			$msg = 'zablokowane';
		} else {
			wp_bip_user_unblock( $user_id );
			$msg = 'odblokowane';
		}
		wp_safe_redirect( add_query_arg( 'wp_bip_konto_msg', $msg, admin_url( 'users.php' ) ) );
		exit;
	}
);
add_filter(
	'bulk_actions-users',
	function ( array $actions ) {
		if ( current_user_can( 'promote_users' ) ) {
			$actions['wp_bip_zablokuj'] = __( 'Zablokuj konta', 'wp-bip' );
			$actions['wp_bip_odblokuj'] = __( 'Odblokuj konta', 'wp-bip' );
		}
		return $actions;
	}
);
add_filter(
	'handle_bulk_actions-users',
	function ( string $redirect, string $action, array $ids ) {
		if ( ! in_array( $action, array( 'wp_bip_zablokuj', 'wp_bip_odblokuj' ), true ) || ! current_user_can( 'promote_users' ) ) {
			return $redirect;
		}
		foreach ( array_map( 'absint', $ids ) as $id ) {
			if ( get_current_user_id() === $id || ! current_user_can( 'edit_user', $id ) ) {
				continue;
			}
			'wp_bip_zablokuj' === $action ? wp_bip_user_block( $id ) : wp_bip_user_unblock( $id );
		}
		return add_query_arg( 'wp_bip_konto_msg', 'wp_bip_zablokuj' === $action ? 'zablokowane' : 'odblokowane', $redirect );
	},
	10,
	3
);
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || 'users' !== $screen->id ) {
			return;
		}
		$msg = sanitize_key( $_GET['wp_bip_konto_msg'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'zablokowane' === $msg ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Konto zablokowane. Aktywne sesje zostały zakończone.', 'wp-bip' ) . '</p></div>';
		} elseif ( 'odblokowane' === $msg ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Konto odblokowane.', 'wp-bip' ) . '</p></div>';
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Konta osób, które wprowadzały lub zmieniały informacje w BIP, nie mogą być usunięte (ich dane są w metryczkach i rejestrze zmian). Zamiast usuwać – zablokuj konto.', 'wp-bip' ) . '</p></div>';
	}
);

/*
 * Profil użytkownika: blokada z powodem i datą wygaśnięcia (tylko dla administratorów, nie na własnym koncie).
 */
function wp_bip_user_profile_block( WP_User $user ): void {
	if ( get_current_user_id() === $user->ID || ! current_user_can( 'promote_users' ) ) {
		return;
	}
	$blocked = wp_bip_user_blocked( $user->ID );
	$expiry  = (string) get_user_meta( $user->ID, 'block_expiry_date', true );
	$expiry  = $expiry ? wp_date( 'Y-m-d\TH:i', (int) strtotime( $expiry ) ) : '';
	wp_nonce_field( 'wp_bip_profile_block', 'wp_bip_profile_block_nonce' );
	?>
	<h2><?php esc_html_e( 'Blokada konta', 'wp-bip' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Status', 'wp-bip' ); ?></th>
			<td><label><input type="checkbox" name="wp_bip_blocked" value="1" <?php checked( $blocked ); ?>> <?php esc_html_e( 'Konto zablokowane (brak możliwości logowania)', 'wp-bip' ); ?></label></td>
		</tr>
		<tr>
			<th scope="row"><label for="wp-bip-block-reason"><?php esc_html_e( 'Powód blokady', 'wp-bip' ); ?></label></th>
			<td><input type="text" class="regular-text" id="wp-bip-block-reason" name="wp_bip_block_reason" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, 'user_status_message', true ) ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wp-bip-block-expiry"><?php esc_html_e( 'Blokada do', 'wp-bip' ); ?></label></th>
			<td>
				<input type="datetime-local" id="wp-bip-block-expiry" name="wp_bip_block_expiry" value="<?php echo esc_attr( $expiry ); ?>" aria-describedby="wp-bip-block-expiry-opis">
				<p class="description" id="wp-bip-block-expiry-opis"><?php esc_html_e( 'Puste pole – blokada bezterminowa.', 'wp-bip' ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}
add_action( 'edit_user_profile', 'wp_bip_user_profile_block' );
add_action(
	'edit_user_profile_update',
	function ( int $user_id ) {
		if ( ! isset( $_POST['wp_bip_profile_block_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['wp_bip_profile_block_nonce'] ) ), 'wp_bip_profile_block' ) ) {
			return;
		}
		if ( get_current_user_id() === $user_id || ! current_user_can( 'promote_users' ) ) {
			return;
		}
		if ( empty( $_POST['wp_bip_blocked'] ) ) {
			if ( wp_bip_user_blocked( $user_id ) ) {
				wp_bip_user_unblock( $user_id );
			}
			return;
		}
		$expiry = sanitize_text_field( wp_unslash( $_POST['wp_bip_block_expiry'] ?? '' ) );
		$expiry = $expiry ? str_replace( 'T', ' ', $expiry ) . ':00' : '';
		wp_bip_user_block( $user_id, sanitize_text_field( wp_unslash( $_POST['wp_bip_block_reason'] ?? '' ) ), $expiry );
	}
);

/*
 * Ochrona przed zgadywaniem haseł (transienty, bez dodatkowych tabel):
 * - 5 nieudanych prób na 15 minut dla pary IP + login (zgadywanie hasła do jednego konta),
 * - 20 nieudanych prób na 15 minut z jednego IP dla dowolnych loginów (credential stuffing).
 * Blokada dotyczy wyłącznie adresu IP atakującego – nie da się nią odciąć prawowitego użytkownika. Adresy IPv6
 * liczą się pulami /64 (jedno łącze dostaje zwykle całą pulę – inaczej każda próba mogłaby iść z innego adresu).
 */
const WP_BIP_LOGIN_LIMIT    = 5;
const WP_BIP_LOGIN_IP_LIMIT = 20;

// wp_bip_client_ip() i wp_bip_client_ip_bucket() – inc/security.php (zaufani pośrednicy, PROXY_REMOTE_ADDR).

function wp_bip_login_key( string $login ): string {
	return 'wp_bip_login_' . md5( wp_bip_client_ip_bucket() . '|' . strtolower( $login ) );
}

function wp_bip_login_ip_key(): string {
	return 'wp_bip_login_ip_' . md5( wp_bip_client_ip_bucket() );
}

/** Czy para IP + login albo samo IP przekroczyły limit nieudanych prób. */
function wp_bip_login_locked( string $username ): bool {
	return wp_bip_counter_get( wp_bip_login_key( $username ) ) >= WP_BIP_LOGIN_LIMIT
		|| wp_bip_counter_get( wp_bip_login_ip_key() ) >= WP_BIP_LOGIN_IP_LIMIT;
}

add_filter(
	'authenticate',
	function ( $user, $username ) {
		if ( ! wp_bip_option( 'limit_logowania' ) || '' === (string) $username ) {
			return $user;
		}
		if ( wp_bip_login_locked( (string) $username ) ) {
			// Do dziennika tylko pierwsza odmowa w oknie blokady (kolejne próby nie zapychają bazy).
			if ( 1 === wp_bip_counter_incr( 'login_locked_log|' . wp_bip_client_ip_bucket(), 15 * MINUTE_IN_SECONDS ) ) {
				do_action( 'wp_bip_login_locked', (string) $username );
			}
			return new WP_Error( 'wp_bip_locked', __( '<strong>Błąd:</strong> zbyt wiele nieudanych prób logowania. Spróbuj ponownie za 15 minut.', 'wp-bip' ) );
		}
		return $user;
	},
	100, // Po sprawdzeniu hasła przez WordPress (priorytet 20) – inaczej poprawne hasło omijałoby blokadę.
	2
);
/**
 * Zliczenie nieudanej próby (błędne hasło albo błędny kod weryfikacji dwuetapowej).
 */
function wp_bip_login_register_failure( string $username ): void {
	if ( ! wp_bip_option( 'limit_logowania' ) ) {
		return;
	}
	foreach ( array( wp_bip_login_key( $username ), wp_bip_login_ip_key() ) as $key ) {
		wp_bip_counter_incr( $key, 15 * MINUTE_IN_SECONDS );
	}
}
add_action( 'wp_login_failed', 'wp_bip_login_register_failure' );
add_action(
	'wp_login',
	function ( string $username, WP_User $user ) {
		wp_bip_counter_delete( wp_bip_login_key( $username ) );
		// Data ostatniego logowania – diagnostyka bezpieczeństwa wskazuje nieużywane konta.
		update_user_meta( $user->ID, 'wp_bip_last_login', time() );
	},
	10,
	2
);

/*
 * Reset hasła: ta sama odpowiedź („sprawdź e-mail”) bez względu na to, czy konto istnieje (brak enumeracji kont),
 * oraz najwyżej 3 wnioski na 15 minut z jednego IP (ochrona przed zasypywaniem skrzynek wiadomościami).
 */
add_action(
	'lostpassword_post',
	function ( WP_Error $errors, $user_data ) {
		// Tylko publiczny formularz na wp-login.php (wysyłanie linku przez administratora z panelu działa jak dotąd).
		if ( 'wp-login.php' !== ( $GLOBALS['pagenow'] ?? '' ) || $errors->get_error_code() === 'empty_username' ) {
			return;
		}
		// Najwyżej 3 wnioski na 15 minut z jednej puli adresów i 3 na godzinę dla jednego konta.
		$count      = wp_bip_counter_incr( 'reset|' . wp_bip_client_ip_bucket(), 15 * MINUTE_IN_SECONDS ) - 1;
		$user_count = $user_data ? wp_bip_counter_incr( 'reset_user|' . $user_data->ID, HOUR_IN_SECONDS ) - 1 : 0;
		if ( ! $user_data || $count >= 3 || $user_count >= 3 ) {
			do_action( 'wp_bip_reset_ignored', $user_data ? 'limit' : 'unknown' );
			wp_safe_redirect( add_query_arg( 'checkemail', 'confirm', wp_login_url() ) );
			exit;
		}
	},
	10,
	2
);

// Jednolity komunikat błędu logowania (bez podpowiedzi, czy istnieje dany login).
add_filter(
	'login_errors',
	function ( $error ) {
		global $errors;
		$codes = is_wp_error( $errors ) ? $errors->get_error_codes() : array();
		if ( array_intersect( $codes, array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
			return __( '<strong>Błąd:</strong> nieprawidłowy login lub hasło.', 'wp-bip' );
		}
		return $error;
	}
);
