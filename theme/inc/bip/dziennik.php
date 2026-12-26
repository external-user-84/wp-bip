<?php
/**
 * Dziennik zdarzeń (§ 16 rozporządzenia w sprawie BIP): automatyczny zapis zmian treści informacji publicznych
 * oraz prób dokonania zmian przez osoby nieuprawnione (nieudane logowania, odmowy dostępu, błędne tokeny).
 * Administrator przegląda go w panelu: BIP → Dziennik zdarzeń (oraz podsumowanie w Kokpicie).
 *
 * Tabela: {prefix}bip_dziennik. Wpisy starsze niż ustawiony okres są usuwane codziennie.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

const WP_BIP_LOG_DB_VERSION = 1;

function wp_bip_log_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'bip_dziennik';
}

/**
 * Utworzenie lub aktualizacja tabeli (także bez przełączania motywu, np. w podglądzie).
 */
function wp_bip_log_install(): void {
	if ( (int) get_option( 'wp_bip_log_db' ) === WP_BIP_LOG_DB_VERSION ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = wp_bip_log_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created datetime NOT NULL,
			level varchar(10) NOT NULL DEFAULT 'info',
			event varchar(40) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_login varchar(60) NOT NULL DEFAULT '',
			ip varchar(45) NOT NULL DEFAULT '',
			object_type varchar(20) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			message text NOT NULL,
			PRIMARY KEY  (id),
			KEY created (created),
			KEY event (event),
			KEY level (level)
		) {$charset};"
	);
	update_option( 'wp_bip_log_db', WP_BIP_LOG_DB_VERSION, false );
}
add_action( 'admin_init', 'wp_bip_log_install' );
add_action( 'after_switch_theme', 'wp_bip_log_install' );

/**
 * Zapis zdarzenia.
 *
 * @param string $level info | warning (próby nieuprawnione) | change (zmiany treści).
 */
function wp_bip_log( string $event, string $message, string $level = 'info', string $object_type = '', int $object_id = 0, ?WP_User $user = null ): void {
	global $wpdb;
	if ( (int) get_option( 'wp_bip_log_db' ) !== WP_BIP_LOG_DB_VERSION ) {
		wp_bip_log_install();
	}
	$user = $user ?? wp_get_current_user();
	// Próby bez zalogowania: najwyżej 30 wpisów na godzinę z jednej puli adresów (potem jeden wpis zbiorczy) -
	// skrypt wysyłający tysiące żądań nie zapcha bazy.
	if ( 'warning' === $level && ! ( $user && $user->exists() && is_user_logged_in() ) ) {
		$n = wp_bip_counter_incr( 'log_anon|' . wp_bip_client_ip_bucket(), HOUR_IN_SECONDS );
		if ( $n > 31 ) {
			return;
		}
		if ( 31 === $n ) {
			$event   = 'log_throttled';
			$message = __( 'Kolejne próby z tego adresu w tej godzinie nie są zapisywane (ponad 30 wpisów).', 'wp-bip' );
		}
	}
	$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_bip_log_table(),
		array(
			'created'     => current_time( 'mysql', true ),
			'level'       => $level,
			'event'       => substr( $event, 0, 40 ),
			'user_id'     => $user ? (int) $user->ID : 0,
			'user_login'  => $user && $user->exists() ? $user->user_login : '',
			'ip'          => substr( wp_bip_client_ip(), 0, 45 ),
			'object_type' => $object_type,
			'object_id'   => $object_id,
			'message'     => mb_substr( wp_strip_all_tags( $message ), 0, 500 ),
		)
	);
}

/*
 * Logowanie i konta.
 */
add_action( 'wp_login', fn ( $login, $user ) => wp_bip_log( 'login', __( 'Zalogowanie do panelu.', 'wp-bip' ), 'info', 'user', $user->ID, $user ), 10, 2 );
add_action(
	'wp_logout',
	function ( $user_id ) {
		$user = get_userdata( (int) $user_id );
		wp_bip_log( 'logout', __( 'Wylogowanie.', 'wp-bip' ), 'info', 'user', (int) $user_id, $user ?: null );
	}
);
add_action(
	'wp_login_failed',
	function ( string $username, $error = null ) {
		/* translators: %s: login */
		wp_bip_log( 'login_failed', sprintf( __( 'Nieudane logowanie na login „%s”.', 'wp-bip' ), wp_bip_log_login( $username ) ), 'warning', 'user', 0, new WP_User() );
	},
	10,
	2
);
add_action( 'wp_bip_login_locked', fn ( $username ) => wp_bip_log( 'login_locked', sprintf( /* translators: %s: login */ __( 'Logowanie wstrzymane po zbyt wielu nieudanych próbach (login „%s”).', 'wp-bip' ), wp_bip_log_login( $username ) ), 'warning', 'user', 0, new WP_User() ) );

/**
 * Login z nieudanej próby do dziennika: istniejący - w całości (do 60 znaków), nieistniejący - zamaskowany.
 * Ludzie często wpisują hasło w pole loginu; nie może ono trafić jawnym tekstem do dziennika i eksportu CSV.
 */
function wp_bip_log_login( string $username ): string {
	$username = mb_substr( $username, 0, 60 );
	if ( '' === $username || get_user_by( 'login', $username ) || ( is_email( $username ) && get_user_by( 'email', $username ) ) ) {
		return $username;
	}
	/* translators: 1: pierwsze dwa znaki, 2: liczba znaków */
	return sprintf( __( '%1$s… (nieistniejący, %2$d zn.)', 'wp-bip' ), mb_substr( $username, 0, 2 ), mb_strlen( $username ) );
}
add_action( 'wp_bip_reset_ignored', fn ( $why ) => wp_bip_log( 'reset_ignored', 'limit' === $why ? __( 'Odrzucono wniosek o reset hasła - limit wniosków z jednego adresu IP.', 'wp-bip' ) : __( 'Wniosek o reset hasła dla nieistniejącego konta.', 'wp-bip' ), 'warning', 'user', 0, new WP_User() ) );
add_action( 'wp_bip_blocked_login', fn ( $user ) => wp_bip_log( 'login_blocked', __( 'Próba logowania na zablokowane konto.', 'wp-bip' ), 'warning', 'user', $user->ID, new WP_User() ) );
add_action( 'wp_bip_user_blocked', fn ( $id ) => wp_bip_log( 'user_blocked', sprintf( /* translators: %s: użytkownik */ __( 'Zablokowano konto: %s.', 'wp-bip' ), wp_bip_user_name( $id ) ), 'info', 'user', $id ) );
add_action( 'wp_bip_user_unblocked', fn ( $id ) => wp_bip_log( 'user_unblocked', sprintf( /* translators: %s: użytkownik */ __( 'Odblokowano konto: %s.', 'wp-bip' ), wp_bip_user_name( $id ) ), 'info', 'user', $id ) );
add_action( 'user_register', fn ( $id ) => wp_bip_log( 'user_created', sprintf( /* translators: %s: użytkownik */ __( 'Utworzono konto: %s.', 'wp-bip' ), wp_bip_user_name( $id ) ), 'info', 'user', $id ) );
add_action( 'delete_user', fn ( $id ) => wp_bip_log( 'user_deleted', sprintf( /* translators: %s: użytkownik */ __( 'Usunięto konto: %s.', 'wp-bip' ), wp_bip_user_name( $id ) ), 'info', 'user', $id ) );
add_action(
	'set_user_role',
	function ( $id, $role, $old ) {
		if ( $old ) {
			/* translators: 1: użytkownik, 2: stare role, 3: nowa rola */
			wp_bip_log( 'user_role', sprintf( __( 'Zmiana roli konta %1$s: %2$s → %3$s.', 'wp-bip' ), wp_bip_user_name( $id ), implode( ', ', $old ), $role ), 'info', 'user', $id );
		}
	},
	10,
	3
);
add_action( 'wp_bip_2fa_enabled', fn ( $id ) => wp_bip_log( '2fa_enabled', __( 'Włączono weryfikację dwuetapową.', 'wp-bip' ), 'info', 'user', $id ) );
add_action( 'wp_bip_2fa_codes', fn ( $id ) => wp_bip_log( '2fa_codes', __( 'Utworzono nowe kody zapasowe weryfikacji dwuetapowej.', 'wp-bip' ), 'info', 'user', $id ) );
add_action(
	'wp_bip_2fa_disabled',
	function ( $id, $by ) {
		$message = $id === $by
			? __( 'Wyłączono weryfikację dwuetapową.', 'wp-bip' )
			/* translators: %s: użytkownik */
			: sprintf( __( 'Administrator wyłączył weryfikację dwuetapową konta: %s.', 'wp-bip' ), wp_bip_user_name( $id ) );
		wp_bip_log( '2fa_disabled', $message, 'info', 'user', $id );
	},
	10,
	2
);
add_action( 'wp_bip_2fa_failed', fn ( $user ) => wp_bip_log( '2fa_failed', sprintf( /* translators: %s: login */ __( 'Nieprawidłowy kod weryfikacji dwuetapowej (login „%s”).', 'wp-bip' ), $user->user_login ), 'warning', 'user', $user->ID, new WP_User() ) );
add_action( 'wp_bip_2fa_recovery_used', fn ( $id, $left ) => wp_bip_log( '2fa_recovery', sprintf( /* translators: %d: liczba kodów */ __( 'Logowanie kodem zapasowym (pozostało kodów: %d).', 'wp-bip' ), $left ), 'info', 'user', $id, get_userdata( $id ) ?: null ), 10, 2 );
add_action( 'wp_bip_mail_failed', fn ( $subject, $error ) => wp_bip_log( 'mail_failed', sprintf( /* translators: 1: temat, 2: błąd */ __( 'Nie wysłano wiadomości e-mail „%1$s”: %2$s', 'wp-bip' ), $subject, $error ), 'warning' ), 10, 2 );
add_action( 'wp_bip_mail_test', fn ( $ok, $error ) => wp_bip_log( 'mail_test', $ok ? __( 'Wysłano wiadomość testową z ustawień poczty e-mail.', 'wp-bip' ) : sprintf( /* translators: %s: błąd */ __( 'Wiadomość testowa nie została wysłana: %s', 'wp-bip' ), $error ), $ok ? 'info' : 'warning' ), 10, 2 );
add_action( 'wp_bip_mail_settings_saved', fn () => wp_bip_log( 'mail_settings', __( 'Zmieniono ustawienia poczty e-mail.', 'wp-bip' ), 'info' ) );
add_action( 'wp_bip_redirect_saved', fn ( $from, $to ) => wp_bip_log( 'redirect_saved', sprintf( /* translators: 1: stary adres, 2: nowy adres */ __( 'Przekierowanie: %1$s → %2$s.', 'wp-bip' ), $from, $to ), 'info' ), 10, 2 );
add_action( 'wp_bip_redirect_deleted', fn ( $from ) => wp_bip_log( 'redirect_deleted', sprintf( /* translators: %s: adres */ __( 'Usunięto przekierowanie z %s.', 'wp-bip' ), $from ), 'info' ) );
add_action( 'wp_bip_backup_failed', fn ( $error ) => wp_bip_log( 'backup_failed', sprintf( /* translators: %s: błąd */ __( 'Codzienna kopia bazy nie powiodła się: %s', 'wp-bip' ), $error ), 'warning' ) );
add_action( 'wp_bip_backup_done', fn ( $state ) => wp_bip_log( 'backup_done', sprintf( /* translators: 1: plik, 2: rozmiar */ __( 'Wykonano kopię bazy: %1$s (%2$s).', 'wp-bip' ), $state['file'], size_format( (int) $state['size'] ) ), 'info' ) );
add_action( 'wp_bip_security_notice_sent', fn ( $count ) => wp_bip_log( 'security_notice', sprintf( /* translators: %d: liczba */ __( 'Wysłano powiadomienie o nowych problemach bezpieczeństwa (%d).', 'wp-bip' ), $count ), 'info' ) );
add_action( 'wp_bip_security_fix', fn ( $title, $ok, $message ) => wp_bip_log( 'security_fix', sprintf( /* translators: 1: nazwa sprawdzenia, 2: wynik */ $ok ? __( 'Naprawa z diagnostyki bezpieczeństwa: %1$s. %2$s', 'wp-bip' ) : __( 'Nieudana naprawa z diagnostyki bezpieczeństwa: %1$s. %2$s', 'wp-bip' ), $title, $message ), $ok ? 'info' : 'warning' ), 10, 3 );
add_action( 'wp_bip_security_fix_undone', fn ( $title, $ok, $message ) => wp_bip_log( 'security_fix_undone', sprintf( /* translators: 1: nazwa sprawdzenia, 2: wynik */ $ok ? __( 'Cofnięto naprawę z diagnostyki bezpieczeństwa: %1$s. %2$s', 'wp-bip' ) : __( 'Nie udało się cofnąć naprawy z diagnostyki bezpieczeństwa: %1$s. %2$s', 'wp-bip' ), $title, $message ), $ok ? 'info' : 'warning' ), 10, 3 );
add_action( 'after_password_reset', fn ( $user ) => wp_bip_log( 'password_reset', __( 'Ustawiono nowe hasło (reset hasła).', 'wp-bip' ), 'info', 'user', $user->ID, $user ) );

/*
 * Treści: publikacja, zmiana, wycofanie, kosz, usunięcie, przywrócenie wersji.
 */
add_action(
	'transition_post_status',
	function ( string $new, string $old, WP_Post $post ) {
		if ( ! in_array( $post->post_type, wp_bip_post_types(), true ) || wp_is_post_revision( $post ) || 'auto-draft' === $new ) {
			return;
		}
		$title = get_the_title( $post ) ?: __( '(bez tytułu)', 'wp-bip' );
		if ( 'publish' === $new && 'publish' !== $old ) {
			/* translators: %s: tytuł */
			wp_bip_log( 'post_published', sprintf( __( 'Opublikowano: „%s”.', 'wp-bip' ), $title ), 'change', $post->post_type, $post->ID );
		} elseif ( 'publish' === $old && 'trash' === $new ) {
			/* translators: %s: tytuł */
			wp_bip_log( 'post_trashed', sprintf( __( 'Przeniesiono do kosza opublikowaną informację: „%s”.', 'wp-bip' ), $title ), 'change', $post->post_type, $post->ID );
		} elseif ( 'publish' === $old && 'publish' !== $new ) {
			/* translators: 1: tytuł, 2: status */
			wp_bip_log( 'post_unpublished', sprintf( __( 'Wycofano z publikacji: „%1$s” (nowy status: %2$s).', 'wp-bip' ), $title, $new ), 'change', $post->post_type, $post->ID );
		}
	},
	20,
	3
);
add_action(
	'post_updated',
	function ( int $post_id, WP_Post $after, WP_Post $before ) {
		if ( 'publish' === $before->post_status && 'publish' === $after->post_status && in_array( $after->post_type, wp_bip_post_types(), true ) ) {
			/* translators: %s: tytuł */
			wp_bip_log( 'post_updated', sprintf( __( 'Zmieniono opublikowaną informację: „%s”.', 'wp-bip' ), get_the_title( $after ) ), 'change', $after->post_type, $post_id );
		}
	},
	20,
	3
);
add_action(
	'before_delete_post',
	function ( int $post_id, WP_Post $post ) {
		if ( in_array( $post->post_type, wp_bip_post_types(), true ) ) {
			/* translators: %s: tytuł */
			wp_bip_log( 'post_deleted', sprintf( __( 'Trwale usunięto: „%s”.', 'wp-bip' ), get_the_title( $post ) ), 'change', $post->post_type, $post_id );
		} elseif ( 'attachment' === $post->post_type ) {
			/* translators: %s: nazwa pliku */
			wp_bip_log( 'file_deleted', sprintf( __( 'Usunięto plik: %s.', 'wp-bip' ), wp_basename( (string) get_attached_file( $post_id ) ) ), 'change', 'attachment', $post_id );
		}
	},
	10,
	2
);
add_action(
	'wp_restore_post_revision',
	function ( int $post_id, int $revision_id ) {
		/* translators: 1: tytuł, 2: ID wersji */
		wp_bip_log( 'post_restored', sprintf( __( 'Przywrócono wersję #%2$d informacji „%1$s”.', 'wp-bip' ), get_the_title( $post_id ), $revision_id ), 'change', get_post_type( $post_id ), $post_id );
	},
	10,
	2
);
add_action(
	'add_attachment',
	function ( int $post_id ) {
		/* translators: %s: nazwa pliku */
		wp_bip_log( 'file_uploaded', sprintf( __( 'Dodano plik: %s.', 'wp-bip' ), wp_basename( (string) get_attached_file( $post_id ) ) ), 'change', 'attachment', $post_id );
	}
);

/*
 * Konfiguracja serwisu.
 */
add_action( 'activated_plugin', fn ( $plugin ) => wp_bip_log( 'plugin_activated', sprintf( /* translators: %s: wtyczka */ __( 'Włączono wtyczkę: %s.', 'wp-bip' ), $plugin ), 'info' ) );
add_action( 'deactivated_plugin', fn ( $plugin ) => wp_bip_log( 'plugin_deactivated', sprintf( /* translators: %s: wtyczka */ __( 'Wyłączono wtyczkę: %s.', 'wp-bip' ), $plugin ), 'info' ) );
add_action( 'switch_theme', fn ( $name ) => wp_bip_log( 'theme_switched', sprintf( /* translators: %s: motyw */ __( 'Zmieniono motyw na: %s.', 'wp-bip' ), $name ), 'info' ) );
// Aktualizacja motywu: wersja sprzed instalacji (upgrader_pre_install działa tylko dla pobranej i rozpakowanej
// paczki), wpis po zakończeniu - tylko gdy wersja w pliku faktycznie się zmieniła (WordPress woła
// upgrader_process_complete także po nieudanej aktualizacji).
add_filter(
	'upgrader_pre_install',
	function ( $ok, $extra ) {
		if ( ! empty( $extra['theme'] ) && is_string( $extra['theme'] ) ) {
			$GLOBALS['wp_bip_theme_versions'][ $extra['theme'] ] = (string) wp_get_theme( $extra['theme'] )->get( 'Version' );
		}
		return $ok;
	},
	10,
	2
);
add_action(
	'upgrader_process_complete',
	function ( $upgrader, $extra ) {
		if ( 'theme' !== ( $extra['type'] ?? '' ) || 'update' !== ( $extra['action'] ?? '' ) ) {
			return;
		}
		foreach ( (array) ( $GLOBALS['wp_bip_theme_versions'] ?? array() ) as $slug => $old ) {
			$new = (string) ( get_file_data( get_theme_root( $slug ) . '/' . $slug . '/style.css', array( 'Version' => 'Version' ) )['Version'] ?? '' );
			if ( '' !== $new && $new !== $old ) {
				/* translators: 1: motyw, 2: stara wersja, 3: nowa wersja */
				wp_bip_log( 'theme_updated', sprintf( __( 'Zaktualizowano motyw %1$s: %2$s → %3$s.', 'wp-bip' ), $slug, $old, $new ), 'info' );
			}
		}
		$GLOBALS['wp_bip_theme_versions'] = array();
	},
	10,
	2
);
add_action( 'wp_bip_update_rejected', fn ( $package, $version ) => wp_bip_log( 'update_rejected', sprintf( /* translators: 1: wersja, 2: adres paczki */ __( 'Odrzucono paczkę aktualizacji wp-bip %1$s - suma kontrolna nie zgadza się z opublikowaną (%2$s).', 'wp-bip' ), $version, $package ), 'warning' ), 10, 2 );
add_action( 'update_option_' . WP_BIP_OPTION, fn () => wp_bip_log( 'settings', __( 'Zmieniono ustawienia BIP.', 'wp-bip' ), 'info' ) );
add_action( 'wp_update_nav_menu', fn ( $menu_id ) => wp_bip_log( 'menu_updated', sprintf( /* translators: %s: menu */ __( 'Zmieniono menu: %s.', 'wp-bip' ), wp_get_nav_menu_object( $menu_id )->name ?? $menu_id ), 'change', 'menu', (int) $menu_id ) );

/*
 * Próby nieuprawnione: odmowa dostępu do ekranu panelu, nieważny token bezpieczeństwa.
 */
add_action( 'admin_page_access_denied', fn () => wp_bip_log( 'access_denied', sprintf( /* translators: %s: adres */ __( 'Odmowa dostępu do ekranu panelu: %s.', 'wp-bip' ), sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ) ), 'warning' ) );
add_action(
	'check_admin_referer',
	function ( $action, $result ) {
		if ( false === $result ) {
			/* translators: %s: akcja */
			wp_bip_log( 'nonce_failed', sprintf( __( 'Nieważny token bezpieczeństwa (akcja: %s).', 'wp-bip' ), (string) $action ), 'warning' );
		}
	},
	10,
	2
);
add_action(
	'check_ajax_referer',
	function ( $action, $result ) {
		if ( false === $result ) {
			/* translators: %s: akcja */
			wp_bip_log( 'nonce_failed', sprintf( __( 'Nieważny token bezpieczeństwa AJAX (akcja: %s).', 'wp-bip' ), (string) $action ), 'warning' );
		}
	},
	10,
	2
);

/*
 * Retencja: codzienne usuwanie starych wpisów.
 */
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'wp_bip_log_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wp_bip_log_cleanup' );
		}
	}
);
add_action(
	'wp_bip_log_cleanup',
	function () {
		global $wpdb;
		$days  = max( 30, (int) wp_bip_option( 'dziennik_dni' ) );
		$table = wp_bip_log_table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore
		// Adresy IP prób bez zalogowania po 90 dniach skracane (IPv4 bez ostatniego oktetu, IPv6 do /48) - RODO.
		$old = gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET ip = CONCAT(SUBSTRING_INDEX(ip, '.', 3), '.0') WHERE level = 'warning' AND user_id = 0 AND created < %s AND ip LIKE %s AND ip NOT LIKE %s", $old, '%.%.%.%', '%.0' ) ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET ip = CONCAT(SUBSTRING_INDEX(ip, ':', 3), '::/48') WHERE level = 'warning' AND user_id = 0 AND created < %s AND ip LIKE %s AND ip NOT LIKE %s", $old, '%:%', '%/48' ) ); // phpcs:ignore
		// Twardy limit wielkości: najwyżej 200 000 wpisów - nadmiar usuwany od najstarszych prób nieuprawnionych.
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore
		$max   = (int) apply_filters( 'wp_bip_log_max_rows', 200000 );
		if ( $count > $max ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE level = 'warning' ORDER BY id ASC LIMIT %d", $count - $max ) ); // phpcs:ignore
		}
		if ( function_exists( 'wp_bip_counters_cleanup' ) ) {
			wp_bip_counters_cleanup();
		}
	}
);

/**
 * Nazwy zdarzeń i poziomów do ekranu dziennika.
 */
function wp_bip_log_levels(): array {
	return array(
		'warning' => __( 'Próba nieuprawniona', 'wp-bip' ),
		'change'  => __( 'Zmiana treści', 'wp-bip' ),
		'info'    => __( 'Zdarzenie', 'wp-bip' ),
	);
}

/*
 * Ekran: BIP → Dziennik zdarzeń (z filtrem i eksportem CSV).
 */
add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'wp-bip', __( 'Dziennik zdarzeń', 'wp-bip' ), __( 'Dziennik zdarzeń', 'wp-bip' ), 'manage_options', 'wp-bip-dziennik', 'wp_bip_log_page' );
	}
);

/**
 * Warunki filtrowania z adresu.
 *
 * @return array{0:string,1:array}
 */
function wp_bip_log_where(): array {
	global $wpdb;
	// phpcs:disable WordPress.Security.NonceVerification
	$level = sanitize_key( $_GET['poziom'] ?? '' );
	$from  = sanitize_text_field( wp_unslash( $_GET['od'] ?? '' ) );
	$to    = sanitize_text_field( wp_unslash( $_GET['do'] ?? '' ) );
	$q     = sanitize_text_field( wp_unslash( $_GET['szukaj'] ?? '' ) );
	// phpcs:enable
	$where = array( '1=1' );
	$args  = array();
	if ( isset( wp_bip_log_levels()[ $level ] ) ) {
		$where[] = 'level = %s';
		$args[]  = $level;
	}
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
		$where[] = 'created >= %s';
		$args[]  = get_gmt_from_date( $from . ' 00:00:00' );
	}
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
		$where[] = 'created <= %s';
		$args[]  = get_gmt_from_date( $to . ' 23:59:59' );
	}
	if ( '' !== $q ) {
		$where[] = '(message LIKE %s OR user_login LIKE %s OR ip LIKE %s)';
		$like    = '%' . $wpdb->esc_like( $q ) . '%';
		array_push( $args, $like, $like, $like );
	}
	return array( implode( ' AND ', $where ), $args );
}

add_action(
	'admin_init',
	function () {
		if ( ( $_GET['page'] ?? '' ) !== 'wp-bip-dziennik' || empty( $_GET['csv'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		check_admin_referer( 'wp_bip_log_csv' );
		global $wpdb;
		[ $where, $args ] = wp_bip_log_where();
		$sql  = 'SELECT created, level, event, user_login, ip, message FROM ' . wp_bip_log_table() . " WHERE {$where} ORDER BY id DESC";
		$rows = $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_N ); // phpcs:ignore
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="dziennik-bip-' . wp_date( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'Data', 'Poziom', 'Zdarzenie', 'Użytkownik', 'IP', 'Opis' ), ';', '"', '' );
		foreach ( $rows as $row ) {
			$row[0] = get_date_from_gmt( $row[0] );
			// Komórka zaczynająca się od =, +, -, @ albo tabulatora byłaby w arkuszu formułą (treść pochodzi od użytkowników,
			// np. login albo tytuł dokumentu) - apostrof na początku każe traktować ją jako tekst.
			$row = array_map( fn ( $cell ) => preg_match( '/^[=+\-@\t\r]/', (string) $cell ) ? "'" . $cell : $cell, $row );
			fputcsv( $out, $row, ';', '"', '' ); // Bez znaku ucieczki - cudzysłowy podwajane (RFC 4180, Excel).
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
);

function wp_bip_log_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	global $wpdb;
	wp_bip_log_install();
	[ $where, $args ] = wp_bip_log_where();
	$per_page = 50;
	$paged    = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$table    = wp_bip_log_table();
	$count_q  = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
	$total    = (int) $wpdb->get_var( $args ? $wpdb->prepare( $count_q, $args ) : $count_q ); // phpcs:ignore
	$list_q   = "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
	$rows     = $wpdb->get_results( $wpdb->prepare( $list_q, array_merge( $args, array( $per_page, ( $paged - 1 ) * $per_page ) ) ) ); // phpcs:ignore
	$levels   = wp_bip_log_levels();
	// phpcs:disable WordPress.Security.NonceVerification
	$level = sanitize_key( $_GET['poziom'] ?? '' );
	$from  = sanitize_text_field( wp_unslash( $_GET['od'] ?? '' ) );
	$to    = sanitize_text_field( wp_unslash( $_GET['do'] ?? '' ) );
	$q     = sanitize_text_field( wp_unslash( $_GET['szukaj'] ?? '' ) );
	// phpcs:enable
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Dziennik zdarzeń BIP', 'wp-bip' ); ?></h1>
		<p><?php esc_html_e( 'Dziennik jest prowadzony automatycznie (§ 16 rozporządzenia w sprawie BIP). Administrator powinien go kontrolować w każdy dzień roboczy - szczególnie pozycje „Próba nieuprawniona”.', 'wp-bip' ); ?></p>
		<form method="get" class="wp-bip-log-filters">
			<input type="hidden" name="page" value="wp-bip-dziennik">
			<label for="wp-bip-log-level"><?php esc_html_e( 'Rodzaj', 'wp-bip' ); ?></label>
			<select id="wp-bip-log-level" name="poziom">
				<option value=""><?php esc_html_e( 'Wszystkie', 'wp-bip' ); ?></option>
				<?php foreach ( $levels as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $level, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label for="wp-bip-log-from"><?php esc_html_e( 'Od', 'wp-bip' ); ?></label>
			<input type="date" id="wp-bip-log-from" name="od" value="<?php echo esc_attr( $from ); ?>">
			<label for="wp-bip-log-to"><?php esc_html_e( 'Do', 'wp-bip' ); ?></label>
			<input type="date" id="wp-bip-log-to" name="do" value="<?php echo esc_attr( $to ); ?>">
			<label for="wp-bip-log-q"><?php esc_html_e( 'Szukaj', 'wp-bip' ); ?></label>
			<input type="search" id="wp-bip-log-q" name="szukaj" value="<?php echo esc_attr( $q ); ?>">
			<?php submit_button( __( 'Filtruj', 'wp-bip' ), 'secondary', '', false ); ?>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_filter( array( 'page' => 'wp-bip-dziennik', 'poziom' => $level, 'od' => $from, 'do' => $to, 'szukaj' => $q, 'csv' => 1 ) ), admin_url( 'admin.php' ) ), 'wp_bip_log_csv' ) ); ?>"><?php esc_html_e( 'Eksport CSV', 'wp-bip' ); ?></a>
		</form>
		<p>
			<?php
			/* translators: %s: liczba */
			printf( esc_html( _n( '%s zdarzenie', '%s zdarzeń', $total, 'wp-bip' ) ), esc_html( number_format_i18n( $total ) ) );
			?>
		</p>
		<table class="widefat striped">
			<caption class="screen-reader-text"><?php esc_html_e( 'Zdarzenia od najnowszego', 'wp-bip' ); ?></caption>
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Data', 'wp-bip' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Rodzaj', 'wp-bip' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Opis', 'wp-bip' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Użytkownik', 'wp-bip' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Adres IP', 'wp-bip' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'Brak zdarzeń.', 'wp-bip' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( wp_date( 'j F Y, H:i:s', (int) strtotime( $row->created . ' UTC' ) ) ); ?></td>
						<td><span class="wp-bip-log-level wp-bip-log-level--<?php echo esc_attr( $row->level ); ?>"><?php echo esc_html( $levels[ $row->level ] ?? $row->level ); ?></span></td>
						<td>
							<?php echo esc_html( $row->message ); ?>
							<?php if ( $row->object_id && in_array( $row->object_type, wp_bip_post_types(), true ) && get_post( (int) $row->object_id ) ) : ?>
								<a href="<?php echo esc_url( (string) get_edit_post_link( (int) $row->object_id ) ); ?>"><?php esc_html_e( 'Edytuj', 'wp-bip' ); ?></a>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $row->user_login ?: '-' ); ?></td>
						<td><?php echo esc_html( $row->ip ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$pages = (int) ceil( $total / $per_page );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( // phpcs:ignore WordPress.Security.EscapeOutput
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $paged,
					'total'   => $pages,
				)
			) . '</div></div>';
		}
		?>
	</div>
	<?php
}

/*
 * Kokpit: podsumowanie ostatnich 24 godzin.
 */
add_action(
	'wp_dashboard_setup',
	function () {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'wp_bip_log', __( 'BIP - dziennik zdarzeń (24 h)', 'wp-bip' ), 'wp_bip_log_widget' );
		}
	}
);

function wp_bip_log_widget(): void {
	global $wpdb;
	wp_bip_log_install();
	$since  = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
	$counts = $wpdb->get_results( $wpdb->prepare( 'SELECT level, COUNT(*) AS n FROM ' . wp_bip_log_table() . ' WHERE created >= %s GROUP BY level', $since ), OBJECT_K ); // phpcs:ignore
	echo '<ul>';
	foreach ( wp_bip_log_levels() as $key => $label ) {
		$n = isset( $counts[ $key ] ) ? (int) $counts[ $key ]->n : 0;
		echo '<li>' . esc_html( $label ) . ': <strong>' . esc_html( number_format_i18n( $n ) ) . '</strong></li>';
	}
	echo '</ul><p><a href="' . esc_url( admin_url( 'admin.php?page=wp-bip-dziennik' ) ) . '">' . esc_html__( 'Otwórz dziennik zdarzeń', 'wp-bip' ) . '</a></p>';
}
