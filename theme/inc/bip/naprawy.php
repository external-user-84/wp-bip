<?php
/**
 * Przyciski naprawy w diagnostyce (BIP → Bezpieczeństwo).
 *
 * Przycisk mają tylko problemy, które motyw umie usunąć sam, sprawdzić wynik i w razie kłopotu cofnąć zmianę:
 * - ustawienia (limit logowań, czas przechowywania dziennika, rejestracja kont, kopia bazy),
 * - reguły serwera w uploads/.htaccess i w głównym pliku .htaccess (Apache, LiteSpeed),
 * - uprawnienia plików i przeniesienie plików wrażliwych poza katalog serwisu.
 * Pozostałe problemy (aktualizacje, konta, poczta) mają odnośnik do właściwego ekranu i instrukcję.
 *
 * Główny .htaccess: własny blok „WP BIP” na początku pliku, każda reguła oznaczona „# wp-bip:klucz” (lista
 * aktywnych reguł jest czytana z pliku, nie z bazy). Przed zmianą: kopia w katalogu prywatnym i odpowiedzi trzech
 * adresów serwisu; po zmianie odpowiedzi muszą być takie same, inaczej wraca poprzednia treść pliku.
 * Pliku wp-config.php motyw nie zmienia.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Naprawy: klucz = id sprawdzenia.
 *
 * - label:   napis na przycisku,
 * - opis:    co dokładnie zrobi przycisk,
 * - run:     funkcja; zwraca komunikat albo WP_Error,
 * - regula:  zamiast run - reguła o tym samym kluczu w głównym .htaccess (wp_bip_root_rules()),
 * - kiedy:   (opcjonalnie) dodatkowy warunek,
 * - pliki:   naprawa zmienia pliki - w sieci serwisów (multisite) tylko dla administratora sieci,
 * - zdalne:  wynik trzeba sprawdzić „z zewnątrz”,
 * - zgoda:   (opcjonalnie) treść pola do zaznaczenia; taka naprawa nie działa w „Napraw wszystko”.
 *
 * @return array<string,array>
 */
function wp_bip_fixes(): array {
	static $fixes = null;
	if ( null !== $fixes ) {
		return $fixes;
	}
	$root  = __( 'Motyw dopisze regułę na początku głównego pliku .htaccess, sprawdzi, czy serwis działa, a w razie błędu przywróci poprzednią treść pliku.', 'wp-bip' );
	$fixes = array(
		'login_limit'     => array(
			'label' => __( 'Włącz limit logowań', 'wp-bip' ),
			'opis'  => __( 'Włączy ustawienie „Limit nieudanych logowań” w BIP → Ustawienia.', 'wp-bip' ),
			'run'   => fn () => wp_bip_fix_settings( array( 'limit_logowania' => 1 ), __( 'Limit nieudanych logowań jest włączony.', 'wp-bip' ) ),
		),
		'log_retention'   => array(
			'label' => __( 'Ustaw 730 dni', 'wp-bip' ),
			'opis'  => __( 'Ustawi przechowywanie dziennika zdarzeń na 2 lata (BIP → Ustawienia).', 'wp-bip' ),
			'run'   => fn () => wp_bip_fix_settings( array( 'dziennik_dni' => 730 ), __( 'Dziennik zdarzeń będzie przechowywany przez 730 dni.', 'wp-bip' ) ),
		),
		'registration'    => array(
			'label' => __( 'Wyłącz rejestrację', 'wp-bip' ),
			'opis'  => __( 'Wyłączy publiczne zakładanie kont i ustawi domyślną rolę „Subskrybent”. Istniejące konta zostają bez zmian.', 'wp-bip' ),
			'kiedy' => fn () => ! is_multisite(),
			'run'   => function () {
				update_option( 'users_can_register', 0 );
				update_option( 'default_role', 'subscriber' );
				return __( 'Rejestracja kont jest wyłączona.', 'wp-bip' );
			},
		),
		'backups'         => array(
			'label' => __( 'Wykonaj kopię bazy teraz', 'wp-bip' ),
			'opis'  => __( 'Włączy codzienną kopię bazy, jeśli jest wyłączona, i od razu wykona pierwszą. Przy dużej bazie może to potrwać kilka minut.', 'wp-bip' ),
			'kiedy' => fn () => '' !== wp_bip_backup_dir(),
			'run'   => function () {
				if ( ! wp_bip_option( 'kopia_bazy' ) ) {
					wp_bip_fix_settings( array( 'kopia_bazy' => 1 ), '' );
				}
				$state = wp_bip_backup_run();
				if ( ! empty( $state['error'] ) ) {
					return new WP_Error( 'wp_bip_fix', (string) $state['error'] );
				}
				/* translators: %s: rozmiar pliku */
				return empty( $state['file'] ) ? new WP_Error( 'wp_bip_fix', __( 'Kopia jest właśnie wykonywana. Odśwież ekran za kilka minut.', 'wp-bip' ) ) : sprintf( __( 'Kopia bazy jest gotowa (%s).', 'wp-bip' ), size_format( (int) $state['size'] ) );
			},
		),
		'php_uploads'     => array(
			'label'  => __( 'Zablokuj PHP w katalogu plików', 'wp-bip' ),
			'opis'   => __( 'Motyw zapisze od nowa swoje reguły w pliku wp-content/uploads/.htaccess i ponownie sprawdzi, czy serwer uruchamia tam PHP.', 'wp-bip' ),
			'pliki'  => true,
			'zdalne' => true,
			'kiedy'  => fn ( array $check ) => 'critical' === $check['status'] && wp_bip_fix_htaccess_server(),
			'run'    => 'wp_bip_fix_uploads_rules',
		),
		'uploads_rules'   => array(
			'label' => __( 'Zapisz reguły ponownie', 'wp-bip' ),
			'opis'  => __( 'Motyw jeszcze raz zapisze reguły w wp-content/uploads/.htaccess. Jeśli serwer ich nie przyjmie, wycofa je.', 'wp-bip' ),
			'pliki' => true,
			'kiedy' => 'wp_bip_fix_htaccess_server',
			'run'   => 'wp_bip_fix_uploads_rules',
		),
		'listing'         => array(
			'label'  => __( 'Wyłącz listowanie katalogów', 'wp-bip' ),
			'opis'   => $root,
			'pliki'  => true,
			'zdalne' => true,
			'kiedy'  => 'wp_bip_fix_htaccess_server',
			'regula' => true,
		),
		'redirect'        => array(
			'label'  => __( 'Włącz przekierowanie na https', 'wp-bip' ),
			'opis'   => $root,
			'pliki'  => true,
			'zdalne' => true,
			'kiedy'  => fn ( array $check ) => 'critical' === $check['status'] && wp_bip_fix_htaccess_server() && 'ok' === wp_bip_fix_scan_status( 'cert' ),
			'regula' => true,
		),
		'xmlrpc'          => array(
			'label'  => __( 'Zablokuj XML-RPC', 'wp-bip' ),
			'opis'   => $root . ' ' . __( 'Aplikacje i usługi, które łączą się przez XML-RPC, przestaną działać.', 'wp-bip' ),
			'pliki'  => true,
			'zdalne' => true,
			'kiedy'  => 'wp_bip_fix_htaccess_server',
			'regula' => true,
		),
		'version_files'   => array(
			'label'  => __( 'Zablokuj dostęp do tych plików', 'wp-bip' ),
			'opis'   => $root,
			'pliki'  => true,
			'zdalne' => true,
			'kiedy'  => 'wp_bip_fix_htaccess_server',
			'regula' => true,
		),
		'perms'           => array(
			'label' => __( 'Popraw uprawnienia plików', 'wp-bip' ),
			'opis'  => __( 'Odbierze innym kontom na serwerze prawo zapisu do wymienionych plików i katalogów. Pozostałe uprawnienia się nie zmienią.', 'wp-bip' ),
			'pliki' => true,
			'run'   => 'wp_bip_fix_perms',
		),
		'config_perms'    => array(
			'label' => __( 'Ustaw uprawnienia 600', 'wp-bip' ),
			'opis'  => __( 'Plik wp-config.php odczyta tylko właściciel konta. Motyw sprawdzi, czy serwis działa, a w razie błędu przywróci poprzednie uprawnienia.', 'wp-bip' ),
			'pliki' => true,
			'run'   => 'wp_bip_fix_config_perms',
		),
		'sensitive_files' => array(
			'label'  => __( 'Przenieś pliki poza serwis', 'wp-bip' ),
			'opis'   => __( 'Pliki nie zostaną usunięte - trafią do katalogu prywatnego, do którego nie ma dostępu z internetu. Plików .env, .htpasswd oraz katalogów .git i .svn motyw nie rusza, bo mogą być potrzebne.', 'wp-bip' ),
			'pliki'  => true,
			'zdalne' => true,
			'zgoda'  => __( 'Wymienione pliki nie są nigdzie używane (np. nikt nie pobiera ich z serwisu).', 'wp-bip' ),
			'kiedy'  => fn () => '' !== wp_bip_private_dir() && array() !== wp_bip_fix_movable_files(),
			'run'    => 'wp_bip_fix_move_files',
		),
	);
	return $fixes;
}

/**
 * Naprawa dostępna dla wyniku sprawdzenia (albo null).
 */
function wp_bip_fix_for( array $check ): ?array {
	$fix = wp_bip_fixes()[ $check['id'] ] ?? null;
	if ( ! $fix || in_array( $check['status'], array( 'ok', 'unknown' ), true ) || ! current_user_can( 'manage_options' ) ) {
		return null;
	}
	if ( ! empty( $fix['pliki'] ) && is_multisite() && ! is_super_admin() ) {
		return null;
	}
	return isset( $fix['kiedy'] ) && ! call_user_func( $fix['kiedy'], $check ) ? null : $fix;
}

/**
 * Odnośniki do ekranów, na których rozwiązuje się problemy bez przycisku naprawy: id => [ napis, adres ].
 *
 * @return array{0:string,1:string}|null
 */
function wp_bip_fix_link( array $check ): ?array {
	if ( 'ok' === $check['status'] ) {
		return null;
	}
	$users = array( __( 'Otwórz listę kont', 'wp-bip' ), admin_url( 'users.php' ) );
	$links = array(
		'core'             => array( __( 'Przejdź do aktualizacji', 'wp-bip' ), self_admin_url( 'update-core.php' ) ),
		'plugins_updates'  => array( __( 'Przejdź do aktualizacji', 'wp-bip' ), self_admin_url( 'update-core.php' ) ),
		'plugins_inactive' => array( __( 'Pokaż nieużywane wtyczki', 'wp-bip' ), self_admin_url( 'plugins.php?plugin_status=inactive' ) ),
		'plugins_active'   => array( __( 'Pokaż aktywne wtyczki', 'wp-bip' ), self_admin_url( 'plugins.php?plugin_status=active' ) ),
		'themes'           => array( __( 'Otwórz listę motywów', 'wp-bip' ), self_admin_url( 'themes.php' ) ),
		'2fa'              => wp_bip_2fa_enabled( get_current_user_id() ) || ! wp_bip_2fa_available() ? $users : array( __( 'Włącz weryfikację na swoim koncie', 'wp-bip' ), wp_bip_2fa_url() ),
		'weak_logins'      => $users,
		'display_name'     => $users,
		'idle'             => $users,
		'admins'           => $users,
		'mail'             => array( __( 'Otwórz ustawienia poczty', 'wp-bip' ), admin_url( 'admin.php?page=wp-bip-poczta' ) ),
	);
	return $links[ $check['id'] ] ?? null;
}

/*
 * ===== Naprawy =====
 */

/**
 * Zmiana ustawień BIP z zachowaniem pozostałych.
 */
function wp_bip_fix_settings( array $changes, string $message ): string {
	update_option( WP_BIP_OPTION, array_merge( wp_bip_defaults(), (array) get_option( WP_BIP_OPTION, array() ), $changes ) );
	return $message;
}

/**
 * Czy serwer może czytać .htaccess (nginx i IIS nie czytają; nierozpoznany - wynik pokaże test).
 */
function wp_bip_fix_htaccess_server(): bool {
	return ! in_array( wp_bip_sec_server(), array( 'nginx', 'iis' ), true );
}

/**
 * Status z ostatniego sprawdzenia z zewnątrz.
 */
function wp_bip_fix_scan_status( string $id ): string {
	foreach ( (array) ( get_option( WP_BIP_SCAN_OPTION )['checks'] ?? array() ) as $check ) {
		if ( $id === $check['id'] ) {
			return (string) $check['status'];
		}
	}
	return '';
}

/**
 * @return string|WP_Error
 */
function wp_bip_fix_uploads_rules() {
	delete_option( 'wp_bip_server_rules' ); // Zapis reguł także wtedy, gdy plik usunięto albo zmieniono ręcznie.
	wp_bip_write_server_rules();
	$state = (string) get_option( 'wp_bip_server_rules_state' );
	if ( 'write_failed' === $state ) {
		return new WP_Error( 'wp_bip_fix', __( 'Nie można zapisać pliku wp-content/uploads/.htaccess - sprawdź uprawnienia katalogu i pliku.', 'wp-bip' ) );
	}
	if ( 'error_500' === $state ) {
		return new WP_Error( 'wp_bip_fix', __( 'Serwer nie przyjmuje reguł z pliku .htaccess (błąd 500), więc motyw je wycofał. Przekaż hostingowi regułę podaną w instrukcji.', 'wp-bip' ) );
	}
	return __( 'Reguły w katalogu plików są zapisane, a serwer nie uruchamia tam PHP.', 'wp-bip' );
}

/**
 * @return string|WP_Error
 */
function wp_bip_fix_perms() {
	$failed = array();
	foreach ( wp_bip_sec_writable_paths() as $path ) {
		// Zmienić uprawnienia może tylko właściciel pliku, więc PHP nie straci do niego dostępu.
		if ( ! @chmod( $path, fileperms( $path ) & 07775 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$failed[] = str_replace( ABSPATH, '', $path ) ?: '/';
		}
	}
	clearstatcache();
	return $failed
		/* translators: %s: ścieżki */
		? new WP_Error( 'wp_bip_fix', sprintf( __( 'Nie udało się zmienić uprawnień: %s. Zmień je w menedżerze plików hostingu.', 'wp-bip' ), wp_bip_sec_list( $failed ) ) )
		: __( 'Uprawnienia plików są poprawione.', 'wp-bip' );
}

/**
 * @return string|WP_Error
 */
function wp_bip_fix_config_perms() {
	$file = wp_bip_sec_config_path();
	$old  = '' !== $file ? fileperms( $file ) & 0777 : 0;
	if ( ! $old || ! @chmod( $file, 0600 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return new WP_Error( 'wp_bip_fix', __( 'PHP nie może zmienić uprawnień wp-config.php (plik ma innego właściciela). Zmień je w menedżerze plików hostingu.', 'wp-bip' ) );
	}
	clearstatcache();
	$home = wp_bip_sec_get( add_query_arg( 'wp_bip_diag', wp_rand(), home_url( '/' ) ) );
	if ( ! is_wp_error( $home ) && wp_remote_retrieve_response_code( $home ) >= 500 ) {
		chmod( $file, $old );
		clearstatcache();
		return new WP_Error( 'wp_bip_fix', __( 'Po zmianie uprawnień serwis przestał działać, więc motyw przywrócił poprzednie. Zapytaj hosting, jakie uprawnienia może mieć wp-config.php.', 'wp-bip' ) );
	}
	return __( 'Plik wp-config.php ma uprawnienia 600.', 'wp-bip' );
}

/**
 * Pliki wrażliwe, które można przenieść: bez plików używanych przez serwer lub inne programy i bez repozytoriów.
 *
 * @return string[] Ścieżki względem ABSPATH.
 */
function wp_bip_fix_movable_files(): array {
	return array_values( array_filter( wp_bip_sec_sensitive_files(), fn ( $n ) => ! in_array( $n, array( '.env', '.htpasswd', '.git/HEAD', '.svn/entries' ), true ) && ! is_link( ABSPATH . $n ) ) );
}

/**
 * @return string|WP_Error
 */
function wp_bip_fix_move_files() {
	$dir = wp_bip_private_dir() . '/przeniesione/' . wp_date( 'Ymd-His' );
	if ( ! wp_mkdir_p( $dir ) ) {
		return new WP_Error( 'wp_bip_fix', __( 'Nie można utworzyć katalogu w katalogu prywatnym.', 'wp-bip' ) );
	}
	$moved  = array();
	$failed = array();
	foreach ( wp_bip_fix_movable_files() as $name ) {
		$target = $dir . '/' . str_replace( '/', '__', $name );
		if ( @rename( ABSPATH . $name, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
			@chmod( $target, 0600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$moved[] = $name;
		} else {
			$failed[] = $name;
		}
	}
	if ( $failed ) {
		/* translators: 1: pliki, których nie przeniesiono, 2: liczba przeniesionych */
		return new WP_Error( 'wp_bip_fix', sprintf( __( 'Nie udało się przenieść: %1$s. Przeniesionych plików: %2$d.', 'wp-bip' ), wp_bip_sec_list( $failed ), count( $moved ) ) );
	}
	/* translators: 1: pliki, 2: katalog */
	$message = sprintf( __( 'Przeniesiono: %1$s. Pliki są teraz w katalogu %2$s. Jeśli któryś był dostępny z internetu i zawierał hasła, zmień te hasła.', 'wp-bip' ), wp_bip_sec_list( $moved ), $dir );
	$left    = wp_bip_sec_sensitive_files();
	/* translators: %s: pliki */
	return $left ? $message . ' ' . sprintf( __( 'Zostały do ręcznego sprawdzenia: %s.', 'wp-bip' ), wp_bip_sec_list( $left ) ) : $message;
}

/*
 * ===== Reguły w głównym pliku .htaccess =====
 */

/**
 * @return array<string,string[]>
 */
function wp_bip_root_rules(): array {
	$rules = array(
		'listing'       => array( 'Options -Indexes' ),
		'redirect'      => array(
			'<IfModule mod_rewrite.c>',
			'	RewriteEngine On',
			'	RewriteCond %{HTTPS} !=on',
			'	RewriteCond %{HTTP:X-Forwarded-Proto} !=https',
			'	RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/',
			'	RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]',
			'</IfModule>',
		),
		'xmlrpc'        => array( '<Files "xmlrpc.php">', '	Require all denied', '</Files>' ),
		'version_files' => array(
			'<FilesMatch "^(readme\.html|license\.txt|wp-config-sample\.php)$">',
			'	Require all denied',
			'</FilesMatch>',
			'<IfModule mod_alias.c>',
			'	RedirectMatch 403 "/themes/[^/]+/vendor/"',
			'</IfModule>',
		),
	);
	return (array) apply_filters( 'wp_bip_root_rules', $rules );
}

function wp_bip_root_htaccess(): string {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	return get_home_path() . '.htaccess';
}

/**
 * Reguły dodane przyciskami naprawy (czytane z pliku - także po ręcznym usunięciu bloku stan jest prawdziwy).
 *
 * @return string[]
 */
function wp_bip_root_rules_active(): array {
	$file = wp_bip_root_htaccess();
	$text = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! preg_match( '/^# BEGIN WP BIP\R(.*?)^# END WP BIP/ms', $text, $m ) ) {
		return array();
	}
	preg_match_all( '/^# wp-bip:([a-z_]+)/m', $m[1], $keys );
	return array_values( array_intersect( array_keys( wp_bip_root_rules() ), $keys[1] ) );
}

/**
 * Chwila na wczytanie zmienionego .htaccess: LiteSpeed zauważa zmianę dopiero po ok. 6 sekundach (Apache od razu),
 * a wcześniejszy test sprawdziłby jeszcze stare reguły.
 */
function wp_bip_fix_wait(): void {
	if ( 'apache' !== wp_bip_sec_server() ) {
		sleep( 8 );
	}
}

/**
 * Odpowiedzi serwisu przed zmianą i po zmianie: strona główna, ekran logowania, plik statyczny.
 *
 * @return array<string,int> Kody HTTP (0 = brak odpowiedzi).
 */
function wp_bip_root_probe(): array {
	$out = array();
	foreach ( array( home_url( '/' ), wp_login_url(), includes_url( 'images/blank.gif' ) ) as $url ) {
		$res         = wp_bip_sec_get( add_query_arg( 'wp_bip_diag', wp_rand(), $url ) );
		$out[ $url ] = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	}
	return $out;
}

/**
 * Zapis bloku „WP BIP” w głównym .htaccess (pusta lista usuwa blok). Zmiana zostaje tylko, gdy serwis odpowiada
 * tak samo jak przed nią i gdy $verify (dodatkowe sprawdzenie na nowych regułach) zwróci true.
 *
 * @param string[]      $keys   Klucze z wp_bip_root_rules().
 * @param callable|null $verify Zwraca true albo WP_Error.
 * @return true|WP_Error
 */
function wp_bip_root_rules_write( array $keys, ?callable $verify = null ) {
	$file   = wp_bip_root_htaccess();
	$exists = is_file( $file );
	if ( $exists ? ! wp_is_writable( $file ) || ! is_readable( $file ) : ! wp_is_writable( dirname( $file ) ) ) {
		return new WP_Error( 'wp_bip_fix', __( 'Główny plik .htaccess nie jest zapisywalny. Dopisz regułę z instrukcji ręcznie albo poproś o to hosting.', 'wp-bip' ) );
	}
	$old = $exists ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	// Blok „WP BIP” musi być kompletny - inaczej nie wiadomo, co jest czyje.
	$rest = preg_replace( '/^# BEGIN WP BIP\R.*?^# END WP BIP[^\n]*(?:\R|\z)\R?/ms', '', $old, 1 );
	if ( null === $rest || preg_match( '/^# (BEGIN|END) WP BIP\s*$/m', $rest ) ) {
		return new WP_Error( 'wp_bip_fix', __( 'Blok „WP BIP” w głównym pliku .htaccess jest uszkodzony (brak początku lub końca). Popraw plik ręcznie.', 'wp-bip' ) );
	}
	$lines = array();
	foreach ( array_intersect_key( wp_bip_root_rules(), array_flip( $keys ) ) as $key => $rule ) {
		$lines = array_merge( $lines, array( '# wp-bip:' . $key ), $rule );
	}
	$new = $lines
		? "# BEGIN WP BIP\n# Reguły dodane w panelu: BIP -> Bezpieczeństwo. Tam też można je usunąć.\n" . implode( "\n", $lines ) . "\n# END WP BIP\n\n" . $rest
		: $rest;
	if ( $new === $old ) {
		return true;
	}

	$before = wp_bip_root_probe();
	if ( in_array( 0, $before, true ) || max( $before ) >= 500 ) {
		return new WP_Error( 'wp_bip_fix', __( 'Serwer nie łączy się sam ze sobą, więc motyw nie sprawdzi, czy po zmianie serwis działa. Dopisz regułę z instrukcji ręcznie.', 'wp-bip' ) );
	}
	wp_bip_root_backup( $old );
	if ( strlen( $new ) !== @file_put_contents( $file, $new, LOCK_EX ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
		wp_bip_root_restore( $file, $exists ? $old : null );
		return new WP_Error( 'wp_bip_fix', __( 'Nie udało się zapisać głównego pliku .htaccess.', 'wp-bip' ) );
	}
	// Przerwane żądanie (limit czasu) nie może zostawić niesprawdzonej zmiany.
	$tested = false;
	register_shutdown_function(
		function () use ( &$tested, $file, $exists, $old ) {
			if ( ! $tested ) {
				wp_bip_root_restore( $file, $exists ? $old : null );
			}
		}
	);
	wp_bip_fix_wait();
	$result = $verify ? call_user_func( $verify ) : true;
	// Odpowiedzi serwisu na końcu: jeśli $verify potwierdza działanie reguł, serwer na pewno już je wczytał.
	$after  = wp_bip_root_probe();
	$tested = true;
	if ( is_wp_error( $result ) || $after !== $before ) {
		wp_bip_root_restore( $file, $exists ? $old : null );
		if ( $after !== $before ) {
			wp_bip_fix_wait(); // Serwer musi wczytać poprzednią treść, zanim przeglądarka otworzy ekran z komunikatem.
		}
	}
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	if ( $after !== $before ) {
		return new WP_Error( 'wp_bip_fix', __( 'Po dopisaniu reguły serwis odpowiadał inaczej niż wcześniej, więc motyw przywrócił poprzednią treść pliku .htaccess. Przekaż regułę z instrukcji hostingowi.', 'wp-bip' ) );
	}
	return true;
}

function wp_bip_root_restore( string $file, ?string $content ): void {
	if ( null === $content ) {
		wp_delete_file( $file );
	} else {
		file_put_contents( $file, $content, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}

/**
 * Kopia głównego .htaccess w katalogu prywatnym (10 ostatnich). Bez katalogu prywatnego - bez kopii: plik leżałby
 * w miejscu dostępnym z internetu, a poprzednia treść i tak wraca po nieudanym teście.
 */
function wp_bip_root_backup( string $content ): void {
	$base = wp_bip_private_dir();
	$dir  = $base . '/htaccess';
	if ( '' === $base || '' === $content || ! wp_mkdir_p( $dir ) ) {
		return;
	}
	$copy = $dir . '/htaccess-' . wp_date( 'Ymd-His' ) . '.txt';
	file_put_contents( $copy, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	@chmod( $copy, 0600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	$all = glob( $dir . '/htaccess-*.txt' ) ?: array();
	rsort( $all );
	array_map( 'wp_delete_file', array_slice( $all, 10 ) );
}

/*
 * ===== Obsługa przycisków =====
 */

/**
 * Wykonanie napraw i ponowne sprawdzenie. Zwraca wyniki do komunikatu.
 *
 * @param string[] $ids Id sprawdzeń.
 * @return array<int,array{title:string,ok:bool,message:string}>
 */
function wp_bip_fix_run( array $ids, bool $consent ): array {
	wp_bip_fix_time_limit();
	$checks = array_column( wp_bip_sec_results()['checks'], null, 'id' );
	$out    = array();
	$rules  = array();
	$remote = false;
	foreach ( array_unique( $ids ) as $id ) {
		$check = $checks[ $id ] ?? null;
		if ( ! $check ) {
			continue;
		}
		$fix = wp_bip_fix_for( $check );
		if ( ! $fix ) {
			$result = new WP_Error( 'wp_bip_fix', __( 'Ten problem jest już naprawiony albo motyw nie może go naprawić automatycznie.', 'wp-bip' ) );
		} elseif ( ! empty( $fix['zgoda'] ) && ! $consent ) {
			$result = new WP_Error( 'wp_bip_fix', __( 'Nic nie zmieniono: zaznacz pole pod opisem naprawy i kliknij przycisk ponownie.', 'wp-bip' ) );
		} elseif ( ! empty( $fix['regula'] ) ) {
			$rules[] = $id; // Wszystkie reguły głównego .htaccess razem - jeden zapis i jedno sprawdzenie.
			$result  = '';
		} else {
			$result = call_user_func( $fix['run'] );
			$remote = $remote || ! empty( $fix['zdalne'] );
		}
		$out[ $id ] = array( 'title' => (string) $check['title'], 'result' => $result );
	}

	if ( $rules ) {
		$done = wp_bip_fix_rules( $rules );
		// Jedna reguła, której serwer nie przyjmuje, nie może zablokować pozostałych.
		foreach ( $rules as $id ) {
			$out[ $id ]['result'] = is_wp_error( $done ) && count( $rules ) > 1 ? wp_bip_fix_rules( array( $id ) ) : $done;
		}
		if ( is_wp_error( $done ) ) {
			wp_bip_sec_rescan(); // Stan po wycofaniu reguł.
		}
	} elseif ( $remote ) {
		if ( isset( $out['php_uploads'] ) ) {
			wp_bip_fix_wait();
		}
		wp_bip_sec_rescan();
	}

	// Liczy się wynik ponownego sprawdzenia, a nie samo wykonanie zmiany.
	$after = array_column( wp_bip_sec_results()['checks'], 'status', 'id' );
	$rows  = array();
	foreach ( $out as $id => $row ) {
		// Przenoszenie plików samo podaje, co zostało.
		if ( ! is_wp_error( $row['result'] ) && 'sensitive_files' !== $id && in_array( $after[ $id ] ?? 'ok', array( 'critical', 'warning' ), true ) ) {
			$row['result'] = wp_bip_fix_no_effect();
		}
		$ok     = ! is_wp_error( $row['result'] );
		$rows[] = array(
			'title'   => $row['title'],
			'ok'      => $ok,
			'message' => $ok ? (string) $row['result'] : $row['result']->get_error_message(),
		);
		do_action( 'wp_bip_security_fix', $row['title'], $ok, end( $rows )['message'] );
	}
	return $rows;
}

function wp_bip_fix_time_limit(): void {
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
	ignore_user_abort( true ); // Zamknięcie karty nie przerywa naprawy w połowie.
}

function wp_bip_fix_no_effect(): WP_Error {
	return new WP_Error( 'wp_bip_fix', __( 'Zmiana nie pomogła: ponowne sprawdzenie nadal wykrywa problem. Serwer może nie czytać plików .htaccess albo inne ustawienie ma pierwszeństwo. Zrób to ręcznie według instrukcji.', 'wp-bip' ) );
}

/**
 * Dodanie reguł do głównego .htaccess. Zostają tylko wtedy, gdy ponowne sprawdzenie potwierdzi, że pomogły.
 *
 * @param string[] $ids
 * @return string|WP_Error
 */
function wp_bip_fix_rules( array $ids ) {
	$done = wp_bip_root_rules_write(
		array_merge( wp_bip_root_rules_active(), $ids ),
		function () use ( $ids ) {
			$status = array_column( wp_bip_sec_rescan()['checks'], 'status', 'id' );
			foreach ( $ids as $id ) {
				if ( 'ok' !== ( $status[ $id ] ?? '' ) ) {
					return wp_bip_fix_no_effect();
				}
			}
			return true;
		}
	);
	return is_wp_error( $done ) ? $done : __( 'Reguła w głównym pliku .htaccess jest dodana, serwis działa poprawnie.', 'wp-bip' );
}

/**
 * Formularze napraw (wywołanie z wp_bip_sec_handle()).
 */
function wp_bip_fix_handle(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ( ! isset( $_POST['wp_bip_fix'] ) && ! isset( $_POST['wp_bip_fix_undo'] ) ) ) {
		return;
	}
	check_admin_referer( 'wp_bip_sec_fix' );
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['wp_bip_fix_undo'] ) ) {
		wp_bip_fix_time_limit();
		$id    = sanitize_key( wp_unslash( $_POST['wp_bip_fix_undo'] ) );
		$title = array_column( wp_bip_sec_results()['checks'], 'title', 'id' )[ $id ] ?? $id;
		$done  = isset( wp_bip_root_rules()[ $id ] ) && ( ! is_multisite() || is_super_admin() )
			? wp_bip_root_rules_write( array_diff( wp_bip_root_rules_active(), array( $id ) ) )
			: new WP_Error( 'wp_bip_fix', __( 'Tej zmiany nie da się cofnąć przyciskiem.', 'wp-bip' ) );
		$ok      = ! is_wp_error( $done );
		$message = $ok ? __( 'Reguła jest usunięta z głównego pliku .htaccess.', 'wp-bip' ) : $done->get_error_message();
		wp_bip_sec_rescan();
		do_action( 'wp_bip_security_fix_undone', $title, $ok, $message );
		$rows = array( compact( 'title', 'ok', 'message' ) + array( 'cofnij' => true ) );
	} else {
		$id   = sanitize_key( wp_unslash( $_POST['wp_bip_fix'] ) );
		$rows = wp_bip_fix_run( 'wszystko' === $id ? array_keys( wp_bip_fix_all( wp_bip_sec_results()['checks'] ) ) : array( $id ), ! empty( $_POST['wp_bip_fix_zgoda'] ) );
	}
	set_transient( 'wp_bip_naprawa_' . get_current_user_id(), $rows, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( add_query_arg( array( 'page' => 'wp-bip-bezpieczenstwo', 'naprawa' => 1 ), admin_url( 'admin.php' ) ) );
	exit;
}

/**
 * Problemy, które naprawi przycisk „Napraw wszystko”: krytyczne i ostrzeżenia, bez napraw wymagających zgody.
 *
 * @param array[] $checks
 * @return array<string,array> id => naprawa
 */
function wp_bip_fix_all( array $checks ): array {
	$out = array();
	foreach ( $checks as $check ) {
		$fix = in_array( $check['status'], array( 'critical', 'warning' ), true ) ? wp_bip_fix_for( $check ) : null;
		if ( $fix && empty( $fix['zgoda'] ) ) {
			$out[ $check['id'] ] = $fix;
		}
	}
	return $out;
}

/*
 * ===== Elementy ekranu =====
 */

function wp_bip_fix_nonce(): string {
	return '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'wp_bip_sec_fix' ) ) . '">';
}

/**
 * Komunikat po naprawie.
 */
function wp_bip_fix_notice(): void {
	$key  = 'wp_bip_naprawa_' . get_current_user_id();
	$rows = isset( $_GET['naprawa'] ) ? get_transient( $key ) : false; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! is_array( $rows ) ) {
		return;
	}
	delete_transient( $key );
	foreach ( array( true, false ) as $ok ) {
		$group = array_filter( $rows, fn ( $r ) => $ok === $r['ok'] );
		if ( ! $group ) {
			continue;
		}
		if ( ! empty( $rows[0]['cofnij'] ) ) {
			$title = $ok ? __( 'Naprawa cofnięta', 'wp-bip' ) : __( 'Nie udało się cofnąć naprawy', 'wp-bip' );
		} else {
			$title = $ok ? __( 'Naprawione', 'wp-bip' ) : __( 'Nie udało się naprawić', 'wp-bip' );
		}
		echo '<div class="notice ' . ( $ok ? 'notice-success' : 'notice-error' ) . ' is-dismissible" role="' . ( $ok ? 'status' : 'alert' ) . '"><p><strong>' . esc_html( $title ) . '</strong></p><ul class="ul-disc">';
		foreach ( $group as $row ) {
			echo '<li>' . esc_html( $row['title'] . ': ' . $row['message'] ) . '</li>';
		}
		echo '</ul></div>';
	}
}

/**
 * Przycisk „Napraw wszystko” nad listą „Do naprawy”.
 *
 * @param array[] $issues
 */
function wp_bip_fix_all_form( array $issues ): void {
	$fixes = wp_bip_fix_all( $issues );
	if ( count( $fixes ) < 2 ) {
		return;
	}
	$titles = array_column( $issues, 'title', 'id' );
	?>
	<form method="post" class="wp-bip-sec-repair wp-bip-sec-repair--all">
		<?php echo wp_bip_fix_nonce(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<button type="submit" class="button button-primary" name="wp_bip_fix" value="wszystko">
			<?php
			/* translators: %d: liczba problemów */
			echo esc_html( sprintf( __( 'Napraw automatycznie (%d)', 'wp-bip' ), count( $fixes ) ) );
			?>
		</button>
		<p>
			<?php
			/* translators: %s: lista problemów */
			echo esc_html( sprintf( __( 'Motyw naprawi po kolei: %s. Potem sprawdzi serwis jeszcze raz. Potrwa to do minuty.', 'wp-bip' ), implode( ', ', array_map( fn ( $id ) => $titles[ $id ], array_keys( $fixes ) ) ) ) );
			?>
		</p>
	</form>
	<?php
}

/**
 * Przycisk naprawy albo odnośnik przy jednym sprawdzeniu.
 */
function wp_bip_fix_button( array $check ): void {
	$fix = wp_bip_fix_for( $check );
	if ( $fix ) {
		$desc = 'wp-bip-naprawa-' . $check['id'];
		?>
		<form method="post" class="wp-bip-sec-repair">
			<?php echo wp_bip_fix_nonce(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php if ( ! empty( $fix['zgoda'] ) ) : ?>
				<label><input type="checkbox" name="wp_bip_fix_zgoda" value="1" required> <?php echo esc_html( $fix['zgoda'] ); ?></label>
			<?php endif; ?>
			<button type="submit" class="button button-primary" name="wp_bip_fix" value="<?php echo esc_attr( $check['id'] ); ?>" aria-describedby="<?php echo esc_attr( $desc ); ?>"><?php echo esc_html( $fix['label'] ); ?></button>
			<p id="<?php echo esc_attr( $desc ); ?>"><?php echo esc_html( $fix['opis'] ); ?></p>
		</form>
		<?php
		return;
	}
	$link = wp_bip_fix_link( $check );
	if ( $link ) {
		echo '<p class="wp-bip-sec-repair"><a class="button" href="' . esc_url( $link[1] ) . '">' . esc_html( $link[0] ) . '</a></p>';
		return;
	}
	if ( isset( wp_bip_root_rules()[ $check['id'] ] ) && ( ! is_multisite() || is_super_admin() ) && in_array( $check['id'], wp_bip_root_rules_active(), true ) ) {
		?>
		<form method="post" class="wp-bip-sec-repair">
			<?php echo wp_bip_fix_nonce(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<button type="submit" class="button" name="wp_bip_fix_undo" value="<?php echo esc_attr( $check['id'] ); ?>"><?php esc_html_e( 'Cofnij naprawę', 'wp-bip' ); ?><span class="screen-reader-text">: <?php echo esc_html( $check['title'] ); ?></span></button>
			<p><?php esc_html_e( 'Tę regułę dodał przycisk naprawy w głównym pliku .htaccess.', 'wp-bip' ); ?></p>
		</form>
		<?php
	}
}
