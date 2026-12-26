<?php
/**
 * Diagnostyka bezpieczeństwa (BIP → Bezpieczeństwo): sprawdzenie serwisu i hostingu pod kątem 10 najczęstszych
 * wektorów ataku na WordPress (raporty Wordfence i Patchstack), z zaleceniami naprawy dla administratora.
 *
 * - Sprawdzenia lokalne (ustawienia, konta, pliki) - przy każdym otwarciu ekranu.
 * - Sprawdzenia „z zewnątrz” (serwer łączy się sam ze sobą: nagłówki, HTTPS, pliki dostępne przez WWW,
 *   uruchamianie PHP w uploads, listowanie katalogów) - raz na dobę (wp-cron) i po „Sprawdź ponownie”.
 *   Wynik: opcja wp_bip_security_scan. Liczba problemów krytycznych - plakietka przy menu BIP.
 *
 * Statusy: critical (czerwony), warning (pomarańczowy), ok (zielony), info (do sprawdzenia ręcznie),
 * unknown (nie dało się sprawdzić - np. serwer nie łączy się sam ze sobą).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

const WP_BIP_SCAN_OPTION = 'wp_bip_security_scan';

/**
 * Wektory ataku (kolejność wg częstości w raportach).
 */
function wp_bip_sec_vectors(): array {
	return array(
		1  => array( __( 'Podatne i nieaktualne oprogramowanie', 'wp-bip' ), __( 'Ponad 90% podatności WordPressa to wtyczki i motywy. Atakujący automatycznie wyszukują serwisy ze znanymi lukami - liczą się aktualizacje WordPressa, PHP i bazy danych oraz jak najmniej dodatkowego kodu.', 'wp-bip' ) ),
		2  => array( __( 'Zgadywanie haseł i przejmowanie kont', 'wp-bip' ), __( 'Miliardy prób logowania kwartalnie: zgadywanie haseł (brute force) i hasła z wycieków innych serwisów (credential stuffing).', 'wp-bip' ) ),
		3  => array( __( 'XML-RPC', 'wp-bip' ), __( 'Stary interfejs zdalnej publikacji - pozwala sprawdzać setki haseł w jednym żądaniu i używać serwisu do ataków na inne strony (pingback).', 'wp-bip' ) ),
		4  => array( __( 'Enumeracja kont użytkowników', 'wp-bip' ), __( 'Poznanie loginów to połowa drogi do przejęcia konta - WordPress domyślnie ujawnia je w kilku miejscach.', 'wp-bip' ) ),
		5  => array( __( 'Cross-Site Scripting (XSS)', 'wp-bip' ), __( 'Najczęściej zgłaszany typ podatności: wstrzyknięty skrypt działa w przeglądarce odwiedzającego lub administratora i może przejąć jego sesję.', 'wp-bip' ) ),
		6  => array( __( 'SQL injection i dostęp do bazy danych', 'wp-bip' ), __( 'Wstrzyknięcie zapytania do bazy pozwala odczytać lub zmienić dane. Skutki ograniczają uprawnienia użytkownika bazy i brak wyświetlania błędów.', 'wp-bip' ) ),
		7  => array( __( 'Brak kontroli uprawnień', 'wp-bip' ), __( 'Konta z nadmiarowymi uprawnieniami, otwarta rejestracja i nieużywane konta to gotowa droga do zmiany informacji publicznych.', 'wp-bip' ) ),
		8  => array( __( 'CSRF i clickjacking', 'wp-bip' ), __( 'Podstępne nakłonienie zalogowanego redaktora do wykonania akcji (np. przez stronę osadzającą panel w ramce).', 'wp-bip' ) ),
		9  => array( __( 'Wgranie i uruchomienie złośliwego pliku', 'wp-bip' ), __( 'Plik PHP wgrany do katalogu plików albo zmieniony z panelu daje atakującemu pełną kontrolę nad serwerem.', 'wp-bip' ) ),
		10 => array( __( 'Konfiguracja serwera i ujawnianie informacji', 'wp-bip' ), __( 'Szyfrowanie połączeń, nagłówki bezpieczeństwa, pliki wrażliwe dostępne z internetu, listowanie katalogów, kopie zapasowe - to zależy głównie od hostingu.', 'wp-bip' ) ),
	);
}

/**
 * Statusy od najpoważniejszego: [etykieta, ikona dashicons].
 */
function wp_bip_sec_statuses(): array {
	return array(
		'critical' => array( __( 'Krytyczne', 'wp-bip' ), 'dismiss' ),
		'warning'  => array( __( 'Ostrzeżenie', 'wp-bip' ), 'warning' ),
		'unknown'  => array( __( 'Nie sprawdzono', 'wp-bip' ), 'minus' ),
		'info'     => array( __( 'Do sprawdzenia', 'wp-bip' ), 'info-outline' ),
		'ok'       => array( __( 'W porządku', 'wp-bip' ), 'yes-alt' ),
	);
}

/**
 * Wynik jednego sprawdzenia.
 *
 * @param string[]              $fix      Kroki naprawy (dozwolone: code, strong, em, a).
 * @param array<string,string>  $snippets Przykłady konfiguracji: htaccess, nginx, apache, php, wp-config, cron, shell.
 */
function wp_bip_sec_item( string $id, int $vector, string $status, string $title, string $details, array $fix = array(), array $snippets = array() ): array {
	return compact( 'id', 'vector', 'status', 'title', 'details', 'fix', 'snippets' );
}

/**
 * Rodzaj serwera WWW (do wyboru przykładów konfiguracji).
 */
function wp_bip_sec_server(): string {
	$software = strtolower( (string) ( $_SERVER['SERVER_SOFTWARE'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	foreach ( array( 'litespeed', 'nginx', 'apache', 'iis' ) as $name ) {
		if ( str_contains( $software, $name ) ) {
			return $name;
		}
	}
	return '';
}

function wp_bip_sec_server_name(): string {
	$names = array(
		'litespeed' => 'LiteSpeed',
		'nginx'     => 'nginx',
		'apache'    => 'Apache',
		'iis'       => 'IIS',
	);
	return $names[ wp_bip_sec_server() ] ?? __( 'nierozpoznany', 'wp-bip' );
}

/**
 * Lista nazw do szczegółów sprawdzenia (najwyżej 8, reszta jako „i N innych”).
 */
function wp_bip_sec_list( array $names ): string {
	$names = array_values( $names );
	$more  = count( $names ) - 8;
	$out   = implode( ', ', array_slice( $names, 0, 8 ) );
	/* translators: %d: liczba */
	return $more > 0 ? $out . ' ' . sprintf( __( 'i %d innych', 'wp-bip' ), $more ) : $out;
}

/*
 * ===== Sprawdzenia lokalne =====
 */

/**
 * @return array[]
 */
function wp_bip_sec_local_checks(): array {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/update.php';
	$out = array();

	// --- 1. Oprogramowanie ---
	$wp_version = wp_get_wp_version();
	$updates    = get_core_updates();
	if ( ! is_array( $updates ) ) {
		$out[] = wp_bip_sec_item( 'core', 1, 'unknown', __( 'Aktualność WordPressa', 'wp-bip' ), __( 'Brak informacji o aktualizacjach (serwer nie połączył się z api.wordpress.org).', 'wp-bip' ), array( __( 'Otwórz <strong>Kokpit → Aktualizacje</strong> i kliknij „Sprawdź ponownie”. Jeśli błąd się powtarza, poproś hosting o odblokowanie połączeń wychodzących do api.wordpress.org.', 'wp-bip' ) ) );
	} else {
		$offer = null;
		foreach ( $updates as $update ) {
			if ( 'upgrade' === ( $update->response ?? '' ) ) {
				$offer = $update;
				break;
			}
		}
		if ( ! $offer ) {
			/* translators: %s: wersja */
			$out[] = wp_bip_sec_item( 'core', 1, 'ok', __( 'Aktualność WordPressa', 'wp-bip' ), sprintf( __( 'WordPress %s - najnowsza wersja.', 'wp-bip' ), $wp_version ) );
		} else {
			$same_branch = implode( '.', array_slice( explode( '.', $wp_version ), 0, 2 ) ) === implode( '.', array_slice( explode( '.', (string) $offer->current ), 0, 2 ) );
			$out[]       = wp_bip_sec_item(
				'core',
				1,
				$same_branch ? 'critical' : 'warning',
				__( 'Aktualność WordPressa', 'wp-bip' ),
				/* translators: 1: zainstalowana wersja, 2: dostępna wersja */
				sprintf( __( 'Zainstalowany WordPress %1$s, dostępny %2$s.', 'wp-bip' ), $wp_version, $offer->current ) . ' ' . ( $same_branch ? __( 'Wydania poprawkowe zawierają zwykle łatki bezpieczeństwa.', 'wp-bip' ) : '' ),
				array(
					__( 'Zrób kopię zapasową plików i bazy (albo upewnij się, że hosting ją ma).', 'wp-bip' ),
					__( 'Otwórz <strong>Kokpit → Aktualizacje</strong> i zaktualizuj WordPressa.', 'wp-bip' ),
					__( 'Sprawdź po aktualizacji stronę główną, dokument z załącznikami i rejestr zmian.', 'wp-bip' ),
				)
			);
		}
	}

	$auto_off = ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ) || ( defined( 'WP_AUTO_UPDATE_CORE' ) && false === WP_AUTO_UPDATE_CORE ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
	$out[]    = $auto_off
		? wp_bip_sec_item(
			'core_auto',
			1,
			'warning',
			__( 'Automatyczne aktualizacje bezpieczeństwa', 'wp-bip' ),
			__( 'Automatyczne aktualizacje WordPressa są wyłączone w wp-config.php - poprawki bezpieczeństwa trzeba instalować ręcznie, a luki bywają wykorzystywane w ciągu godzin od ogłoszenia.', 'wp-bip' ),
			array( __( 'Usuń z <code>wp-config.php</code> stałe <code>AUTOMATIC_UPDATER_DISABLED</code>, <code>DISALLOW_FILE_MODS</code> albo <code>WP_AUTO_UPDATE_CORE</code> ustawione na <code>false</code> - albo wyznacz osobę, która codziennie sprawdza aktualizacje.', 'wp-bip' ) ),
			array( 'wp-config' => "define( 'WP_AUTO_UPDATE_CORE', 'minor' );" )
		)
		: wp_bip_sec_item( 'core_auto', 1, 'ok', __( 'Automatyczne aktualizacje bezpieczeństwa', 'wp-bip' ), __( 'Wydania poprawkowe WordPressa instalują się automatycznie.', 'wp-bip' ) );

	$plugins     = get_plugins();
	$active      = (array) get_option( 'active_plugins', array() );
	$plugin_upd  = (array) ( get_site_transient( 'update_plugins' )->response ?? array() );
	$upd_active  = array();
	$upd_passive = array();
	foreach ( array_keys( $plugin_upd ) as $file ) {
		if ( isset( $plugins[ $file ] ) ) {
			if ( in_array( $file, $active, true ) ) {
				$upd_active[] = $plugins[ $file ]['Name'];
			} else {
				$upd_passive[] = $plugins[ $file ]['Name'];
			}
		}
	}
	if ( $upd_active || $upd_passive ) {
		$out[] = wp_bip_sec_item(
			'plugins_updates',
			1,
			$upd_active ? 'critical' : 'warning',
			__( 'Aktualizacje wtyczek', 'wp-bip' ),
			/* translators: %s: lista wtyczek */
			sprintf( __( 'Wtyczki z dostępną aktualizacją: %s.', 'wp-bip' ), wp_bip_sec_list( array_merge( $upd_active, $upd_passive ) ) ),
			array( __( 'Zaktualizuj wtyczki w <strong>Kokpit → Aktualizacje</strong>. Wtyczki, których autor nie aktualizuje od ponad roku, zastąp albo usuń.', 'wp-bip' ) )
		);
	} else {
		$out[] = wp_bip_sec_item( 'plugins_updates', 1, 'ok', __( 'Aktualizacje wtyczek', 'wp-bip' ), __( 'Żadna wtyczka nie czeka na aktualizację.', 'wp-bip' ) );
	}
	$inactive = array_diff_key( $plugins, array_flip( $active ) );
	if ( $inactive ) {
		$out[] = wp_bip_sec_item(
			'plugins_inactive',
			1,
			'warning',
			__( 'Nieużywane wtyczki', 'wp-bip' ),
			/* translators: %s: lista wtyczek */
			sprintf( __( 'Zainstalowane, ale wyłączone: %s. Pliki wyłączonej wtyczki nadal leżą na serwerze i mogą zawierać podatność dostępną z internetu.', 'wp-bip' ), wp_bip_sec_list( wp_list_pluck( $inactive, 'Name' ) ) ),
			array( __( 'Usuń nieużywane wtyczki w <strong>Wtyczki → Zainstalowane wtyczki</strong> (wyłączenie nie wystarcza).', 'wp-bip' ) )
		);
	}
	$active_names = array_values( array_filter( array_map( fn ( $f ) => $plugins[ $f ]['Name'] ?? '', $active ) ) );
	$out[]        = $active_names
		? wp_bip_sec_item(
			'plugins_active',
			1,
			'info',
			__( 'Aktywne wtyczki', 'wp-bip' ),
			/* translators: %s: lista wtyczek */
			sprintf( __( 'Aktywne: %s. Każda wtyczka to dodatkowy kod narażony na podatności - motyw WP BIP ma wbudowane funkcje wymagane w BIP.', 'wp-bip' ), wp_bip_sec_list( $active_names ) ),
			array( __( 'Przejrzyj listę i zostaw tylko wtyczki niezbędne, aktualizowane przez autora, z dobrą opinią.', 'wp-bip' ) )
		)
		: wp_bip_sec_item( 'plugins_active', 1, 'ok', __( 'Aktywne wtyczki', 'wp-bip' ), __( 'Brak wtyczek - funkcje BIP zapewnia motyw.', 'wp-bip' ) );
	$extra = array_merge( wp_list_pluck( get_mu_plugins(), 'Name' ), array_keys( get_dropins() ) );
	if ( $extra ) {
		$out[] = wp_bip_sec_item(
			'plugins_mu',
			1,
			'info',
			__( 'Wtyczki obowiązkowe i dodatki rdzenia', 'wp-bip' ),
			/* translators: %s: lista */
			sprintf( __( 'Działają zawsze (nie da się ich wyłączyć z panelu): %s.', 'wp-bip' ), wp_bip_sec_list( array_filter( $extra ) ) ),
			array( __( 'Sprawdź, czy wiesz, skąd pochodzą (katalog <code>wp-content/mu-plugins</code> i pliki typu <code>object-cache.php</code>). Nieznane pliki to częsty ślad włamania.', 'wp-bip' ) )
		);
	}

	$theme_upd = (array) ( get_site_transient( 'update_themes' )->response ?? array() );
	$current   = array( get_stylesheet(), get_template() );
	$spare     = '';
	$unused    = array();
	foreach ( wp_get_themes() as $slug => $theme ) {
		if ( in_array( $slug, $current, true ) ) {
			continue;
		}
		if ( '' === $spare && str_starts_with( $slug, 'twenty' ) ) {
			$spare = $slug; // Jeden motyw domyślny jako awaryjny - zalecenie WordPressa.
			continue;
		}
		$unused[] = $theme->get( 'Name' );
	}
	if ( $unused || array_intersect_key( $theme_upd, wp_get_themes() ) ) {
		$out[] = wp_bip_sec_item(
			'themes',
			1,
			'warning',
			__( 'Motywy', 'wp-bip' ),
			$unused
				/* translators: %s: lista motywów */
				? sprintf( __( 'Nieużywane motywy: %s.', 'wp-bip' ), wp_bip_sec_list( $unused ) )
				: __( 'Część motywów czeka na aktualizację.', 'wp-bip' ),
			array( __( 'Usuń nieużywane motywy w <strong>Wygląd → Motywy</strong> (zostaw WP BIP i jeden motyw domyślny „Twenty…” jako awaryjny) i zaktualizuj pozostałe.', 'wp-bip' ) )
		);
	} else {
		$out[] = wp_bip_sec_item( 'themes', 1, 'ok', __( 'Motywy', 'wp-bip' ), __( 'Tylko motyw WP BIP i motyw awaryjny, bez zaległych aktualizacji.', 'wp-bip' ) );
	}

	// Sprawdzanie nowych wersji wp-bip na bip.com.pl (inc/bip/aktualizacje.php).
	if ( function_exists( 'wp_bip_update_enabled' ) ) {
		$known = get_option( 'wp_bip_aktualizacja' );
		if ( ! wp_bip_update_enabled() ) {
			$out[] = wp_bip_sec_item(
				'theme_update_check',
				1,
				'info',
				__( 'Sprawdzanie nowych wersji wp-bip', 'wp-bip' ),
				__( 'Wyłączone stałą WP_BIP_DISABLE_UPDATE_CHECK - motyw nie łączy się z bip.com.pl, więc WordPress nie pokaże komunikatu o nowej wersji.', 'wp-bip' ),
				array( __( 'Sprawdzaj nowe wersje samodzielnie w rejestrze zmian na <a href="https://bip.com.pl/zmiany/">bip.com.pl/zmiany</a> albo w kanale Atom <code>https://bip.com.pl/zmiany.xml</code>.', 'wp-bip' ) )
			);
		} elseif ( ! is_array( $known ) || (int) ( $known['checked'] ?? 0 ) < time() - 3 * DAY_IN_SECONDS ) {
			$out[] = wp_bip_sec_item(
				'theme_update_check',
				1,
				'unknown',
				__( 'Sprawdzanie nowych wersji wp-bip', 'wp-bip' ),
				__( 'Od co najmniej 3 dni nie udało się sprawdzić, czy jest nowa wersja motywu (serwer nie połączył się z bip.com.pl).', 'wp-bip' ),
				array(
					__( 'Kliknij „Sprawdź ponownie” na górze tego ekranu - sprawdzi też aktualizacje.', 'wp-bip' ),
					__( 'Jeśli to nie pomoże, poproś hosting o umożliwienie połączeń wychodzących HTTPS do <code>bip.com.pl</code>. Do tego czasu sprawdzaj nowe wersje na <a href="https://bip.com.pl/zmiany/">bip.com.pl/zmiany</a>.', 'wp-bip' ),
				)
			);
		} else {
			$out[] = wp_bip_sec_item(
				'theme_update_check',
				1,
				'ok',
				__( 'Sprawdzanie nowych wersji wp-bip', 'wp-bip' ),
				/* translators: 1: data, 2: wersja */
				sprintf( __( 'Działa. Ostatnie sprawdzenie: %1$s, najnowsza wersja na bip.com.pl: %2$s.', 'wp-bip' ), wp_date( 'j F Y, H:i', (int) $known['checked'] ), (string) $known['version'] )
			);
		}
	}

	// Koniec wsparcia bezpieczeństwa wersji PHP (php.net/supported-versions).
	$php_eol = array(
		'7.4' => '2022-11-28',
		'8.0' => '2023-11-26',
		'8.1' => '2025-12-31',
		'8.2' => '2026-12-31',
		'8.3' => '2027-12-31',
		'8.4' => '2028-12-31',
		'8.5' => '2029-12-31',
	);
	$branch = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
	$eol    = isset( $php_eol[ $branch ] ) ? strtotime( $php_eol[ $branch ] ) : ( version_compare( $branch, '7.4', '<' ) ? 0 : PHP_INT_MAX );
	$status = $eol < time() ? 'critical' : ( $eol < time() + 180 * DAY_IN_SECONDS ? 'warning' : 'ok' );
	$out[]  = wp_bip_sec_item(
		'php',
		1,
		$status,
		__( 'Wersja PHP', 'wp-bip' ),
		'ok' === $status
			/* translators: %s: wersja */
			? sprintf( __( 'PHP %s - wersja ze wsparciem bezpieczeństwa.', 'wp-bip' ), PHP_VERSION )
			: ( 'critical' === $status
				/* translators: 1: wersja, 2: data */
				? sprintf( __( 'PHP %1$s nie otrzymuje poprawek bezpieczeństwa od %2$s.', 'wp-bip' ), PHP_VERSION, $eol ? wp_date( 'j F Y', $eol ) : '-' )
				/* translators: 1: wersja, 2: data */
				: sprintf( __( 'Wsparcie bezpieczeństwa PHP %1$s kończy się %2$s.', 'wp-bip' ), PHP_VERSION, wp_date( 'j F Y', $eol ) ) ),
		array(
			__( 'Zmień wersję PHP w panelu hostingu (np. „Wybór wersji PHP” w DirectAdmin/cPanel) na 8.3 lub nowszą albo poproś o to hosting.', 'wp-bip' ),
			__( 'Najpierw sprawdź serwis na kopii albo poza godzinami pracy - motyw WP BIP działa z PHP 8.1 i nowszymi.', 'wp-bip' ),
		)
	);

	$db_info = (string) $wpdb->db_server_info();
	if ( preg_match( '/(\d+)\.(\d+)/', $db_info, $m ) ) {
		$is_maria = stripos( $db_info, 'mariadb' ) !== false;
		$db_ver   = $m[1] . '.' . $m[2];
		// MySQL 8.0 - koniec wsparcia 04.2026; MariaDB 10.6 - 07.2026 (wspierane LTS: MySQL 8.4, MariaDB 10.11, 11.4).
		$old   = $is_maria ? version_compare( $db_ver, '10.11', '<' ) : version_compare( $db_ver, '8.4', '<' );
		$label = ( $is_maria ? 'MariaDB ' : 'MySQL ' ) . $db_ver;
		$out[] = $old
			/* translators: %s: wersja bazy */
			? wp_bip_sec_item( 'db_version', 1, 'warning', __( 'Wersja serwera bazy danych', 'wp-bip' ), sprintf( __( '%s - wersja bez wsparcia producenta.', 'wp-bip' ), $label ), array( __( 'Poproś hosting o serwer bazy w wersji ze wsparciem (MySQL 8.4 LTS, MariaDB 10.11 lub 11.4 LTS).', 'wp-bip' ) ) )
			/* translators: %s: wersja bazy */
			: wp_bip_sec_item( 'db_version', 1, 'ok', __( 'Wersja serwera bazy danych', 'wp-bip' ), sprintf( __( '%s - wersja ze wsparciem.', 'wp-bip' ), $label ) );
	}

	// --- 2. Hasła i konta ---
	$out[] = wp_bip_option( 'limit_logowania' )
		? wp_bip_sec_item( 'login_limit', 2, 'ok', __( 'Limit nieudanych logowań', 'wp-bip' ), __( 'Włączony: 5 prób na login i 20 prób z jednego adresu IP w ciągu 15 minut, także dla kodów weryfikacji dwuetapowej.', 'wp-bip' ) )
		: wp_bip_sec_item( 'login_limit', 2, 'critical', __( 'Limit nieudanych logowań', 'wp-bip' ), __( 'Wyłączony - hasła można zgadywać bez ograniczeń.', 'wp-bip' ), array( __( 'Włącz „Ograniczenie prób logowania” w <strong>BIP → Ustawienia</strong>.', 'wp-bip' ) ) );

	$users        = get_users( array( 'fields' => 'all' ) );
	$admins_no    = array();
	$editors_no   = array();
	$admins       = array();
	$active_users = array();
	foreach ( $users as $user ) {
		if ( wp_bip_user_blocked( $user->ID ) ) {
			continue;
		}
		$active_users[] = $user;
		$is_admin       = in_array( 'administrator', (array) $user->roles, true );
		if ( $is_admin ) {
			$admins[] = $user->user_login;
		}
		if ( ! wp_bip_2fa_enabled( $user->ID ) ) {
			if ( $is_admin ) {
				$admins_no[] = $user->user_login;
			} elseif ( user_can( $user, 'edit_posts' ) || user_can( $user, 'edit_pages' ) ) {
				$editors_no[] = $user->user_login;
			}
		}
	}
	$fix_2fa = array(
		/* translators: %s: adres ekranu */
		sprintf( __( 'Każda osoba włącza weryfikację na swoim koncie: <a href="%s">Użytkownicy → Weryfikacja dwuetapowa</a> (do tego czasu widzi w panelu baner z przypomnieniem).', 'wp-bip' ), esc_url( wp_bip_2fa_url() ) ),
		__( 'Kolumna „Weryfikacja dwuetapowa” na liście użytkowników pokazuje, kto jeszcze jej nie włączył.', 'wp-bip' ),
	);
	if ( ! wp_bip_2fa_available() ) {
		$out[] = wp_bip_sec_item( '2fa', 2, 'critical', __( 'Weryfikacja dwuetapowa', 'wp-bip' ), __( 'Wyłączona dla całego serwisu stałą WP_BIP_DISABLE_2FA w wp-config.php.', 'wp-bip' ), array( __( 'Usuń z <code>wp-config.php</code> wiersz ze stałą <code>WP_BIP_DISABLE_2FA</code> (służy tylko do awaryjnego odzyskania dostępu).', 'wp-bip' ) ) );
	} elseif ( $admins_no ) {
		/* translators: %s: lista loginów */
		$out[] = wp_bip_sec_item( '2fa', 2, 'critical', __( 'Weryfikacja dwuetapowa', 'wp-bip' ), sprintf( __( 'Administratorzy bez weryfikacji dwuetapowej: %s. Przejęcie konta administratora to przejęcie całego serwisu.', 'wp-bip' ), wp_bip_sec_list( $admins_no ) ) . ( $editors_no ? ' ' . sprintf( /* translators: %s: lista loginów */ __( 'Redakcja bez weryfikacji: %s.', 'wp-bip' ), wp_bip_sec_list( $editors_no ) ) : '' ), $fix_2fa );
	} elseif ( $editors_no ) {
		/* translators: %s: lista loginów */
		$out[] = wp_bip_sec_item( '2fa', 2, 'warning', __( 'Weryfikacja dwuetapowa', 'wp-bip' ), sprintf( __( 'Konta redakcji bez weryfikacji dwuetapowej: %s.', 'wp-bip' ), wp_bip_sec_list( $editors_no ) ), $fix_2fa );
	} else {
		$out[] = wp_bip_sec_item( '2fa', 2, 'ok', __( 'Weryfikacja dwuetapowa', 'wp-bip' ), __( 'Wszystkie aktywne konta redakcji i administratorów używają weryfikacji dwuetapowej.', 'wp-bip' ) );
	}

	$weak = array_values( array_filter( wp_list_pluck( $active_users, 'user_login' ), fn ( $l ) => in_array( strtolower( $l ), array( 'admin', 'administrator', 'root', 'test', 'bip', 'user', 'redaktor', 'webmaster' ), true ) ) );
	$out[] = $weak
		/* translators: %s: lista loginów */
		? wp_bip_sec_item( 'weak_logins', 2, 'warning', __( 'Przewidywalne loginy', 'wp-bip' ), sprintf( __( 'Konta o loginach, od których zaczyna się każdy atak: %s.', 'wp-bip' ), implode( ', ', $weak ) ), array( __( 'Załóż nowe konto z loginem niezwiązanym z funkcją (np. imię.nazwisko), nadaj mu tę samą rolę, a stare zablokuj (konta z treściami BIP nie da się usunąć).', 'wp-bip' ) ) )
		: wp_bip_sec_item( 'weak_logins', 2, 'ok', __( 'Przewidywalne loginy', 'wp-bip' ), __( 'Brak kont typu „admin”, „administrator”, „test”.', 'wp-bip' ) );

	$salt_bad = array();
	foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $const ) {
		$value = defined( $const ) ? (string) constant( $const ) : '';
		if ( strlen( $value ) < 32 || str_contains( $value, 'put your unique phrase here' ) ) {
			$salt_bad[] = $const;
		}
	}
	$out[] = $salt_bad
		? wp_bip_sec_item(
			'salts',
			2,
			'critical',
			__( 'Klucze i sole w wp-config.php', 'wp-bip' ),
			/* translators: %s: lista stałych */
			sprintf( __( 'Brakujące, krótkie albo domyślne: %s. Słabe klucze pozwalają podrobić ciasteczko logowania.', 'wp-bip' ), implode( ', ', $salt_bad ) ),
			array(
				__( 'Wygeneruj nowy zestaw na <a href="https://api.wordpress.org/secret-key/1.1/salt/">api.wordpress.org/secret-key/1.1/salt/</a> i zastąp nim odpowiednie wiersze w <code>wp-config.php</code>.', 'wp-bip' ),
				__( 'Wszyscy zostaną wylogowani, a weryfikację dwuetapową trzeba będzie włączyć ponownie (jej klucze są szyfrowane solami) - do logowania posłużą kody zapasowe.', 'wp-bip' ),
			)
		)
		: wp_bip_sec_item( 'salts', 2, 'ok', __( 'Klucze i sole w wp-config.php', 'wp-bip' ), __( 'Wszystkie 8 kluczy ustawione, unikalne.', 'wp-bip' ) );

	$out[] = wp_is_application_passwords_available()
		? wp_bip_sec_item( 'app_passwords', 2, 'warning', __( 'Hasła aplikacji', 'wp-bip' ), __( 'Włączone (prawdopodobnie przez wtyczkę) - to logowanie do REST API z pominięciem weryfikacji dwuetapowej.', 'wp-bip' ), array( __( 'Wyłącz wtyczkę, która je włącza, albo usuń utworzone hasła aplikacji w profilach użytkowników.', 'wp-bip' ) ) )
		: wp_bip_sec_item( 'app_passwords', 2, 'ok', __( 'Hasła aplikacji', 'wp-bip' ), __( 'Wyłączone - jedyną drogą logowania jest formularz z limitem prób i weryfikacją dwuetapową.', 'wp-bip' ) );

	// Adres IP odwiedzających: serwis za serwerem pośredniczącym (CDN, Cloudflare, proxy hostingu) albo serwer,
	// który przepisuje do REMOTE_ADDR nagłówek podany przez klienta (motyw używa wtedy PROXY_REMOTE_ADDR).
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput
	$peer          = (string) ( $_SERVER['PROXY_REMOTE_ADDR'] ?? '' );
	$proxy_headers = array_filter( array( 'HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_TRUE_CLIENT_IP' ), fn ( $h ) => ! empty( $_SERVER[ $h ] ) );
	$trusted       = wp_bip_trusted_proxies();
	$wpconfig      = "// adresy serwerów pośredniczących (np. zakresy z cloudflare.com/ips)\ndefine( 'WP_BIP_TRUSTED_PROXIES', '173.245.48.0/20 103.21.244.0/22 …' );";
	if ( '' !== $peer && $peer !== ( $_SERVER['REMOTE_ADDR'] ?? '' ) && ! ( $trusted && wp_bip_ip_in_ranges( $peer, $trusted ) ) ) {
		$out[] = wp_bip_sec_item(
			'proxy',
			2,
			'warning',
			__( 'Adres IP odwiedzających (nagłówek od klienta)', 'wp-bip' ),
			__( 'Serwer WWW wpisuje jako adres odwiedzającego wartość nagłówka X-Forwarded-For, którą może podać każdy. Motyw to rozpoznaje i używa prawdziwego adresu połączenia (limit logowań, licznik, dziennik działają poprawnie), ale inne wtyczki i skrypty na tym serwerze mogą być oszukiwane.', 'wp-bip' ),
			array( __( 'Poproś hosting o ustawienie w LiteSpeed „Use Client IP in Header” na „Trusted IP Only” (albo „No”).', 'wp-bip' ) )
		);
	} elseif ( $proxy_headers && ! $trusted && isset( $_SERVER['REMOTE_ADDR'] ) && trim( explode( ',', (string) $_SERVER[ reset( $proxy_headers ) ] )[0] ) !== $_SERVER['REMOTE_ADDR'] ) {
		$out[] = wp_bip_sec_item(
			'proxy',
			2,
			'warning',
			__( 'Adres IP odwiedzających (serwer pośredniczący)', 'wp-bip' ),
			__( 'Serwis działa za serwerem pośredniczącym (CDN lub proxy hostingu). Bez listy zaufanych pośredników limit logowań liczy próby wszystkich osób łącznie, licznik odwiedzin zaniża wyniki, a dziennik zdarzeń zapisuje adres proxy.', 'wp-bip' ),
			array( __( 'Wpisz adresy serwerów pośredniczących w stałej <code>WP_BIP_TRUSTED_PROXIES</code> w pliku wp-config.php - motyw będzie wtedy brał adres klienta z nagłówka CF-Connecting-IP / X-Forwarded-For tylko od tych serwerów.', 'wp-bip' ) ),
			array( 'wp-config' => $wpconfig )
		);
	}
	// phpcs:enable

	// Reguły serwera w uploads/.htaccess (inc/security.php): wycofane po błędzie 500 albo niezapisane.
	$rules_state = (string) get_option( 'wp_bip_server_rules_state', '' );
	if ( in_array( $rules_state, array( 'error_500', 'write_failed' ), true ) ) {
		$out[] = wp_bip_sec_item(
			'uploads_rules',
			9,
			'warning',
			__( 'Reguły bezpieczeństwa katalogu plików', 'wp-bip' ),
			'error_500' === $rules_state
				? __( 'Serwer nie przyjął reguł motywu w wp-content/uploads/.htaccess (błąd 500 - ograniczone AllowOverride), więc zostały wycofane, żeby pliki dalej się otwierały.', 'wp-bip' )
				: __( 'Nie udało się zapisać pliku wp-content/uploads/.htaccess (brak prawa zapisu).', 'wp-bip' ),
			array( __( 'Poproś hosting o dodanie poniższych reguł do konfiguracji serwera albo o zezwolenie na nie w .htaccess (AllowOverride Options AuthConfig FileInfo).', 'wp-bip' ) ),
			array( 'htaccess' => "# wp-content/uploads/.htaccess\n<FilesMatch \"\\.(?i:php[0-9]?|phtml|phar|pht|phps)$\">\n\tRequire all denied\n</FilesMatch>\nOptions -ExecCGI -Indexes\nHeader set X-Content-Type-Options nosniff" )
		);
	}

	// --- 3. XML-RPC (część lokalna) ---
	$probe = get_posts( array( 'numberposts' => 1, 'fields' => 'ids', 'post_type' => 'any' ) );
	$out[]  = ! apply_filters( 'xmlrpc_enabled', true ) && ( ! $probe || ! pings_open( $probe[0] ) )
		? wp_bip_sec_item( 'pingback', 3, 'ok', __( 'Pingbacki i trackbacki', 'wp-bip' ), __( 'Wyłączone - serwis nie może posłużyć do ataków na inne strony.', 'wp-bip' ) )
		: wp_bip_sec_item( 'pingback', 3, 'warning', __( 'Pingbacki i trackbacki', 'wp-bip' ), __( 'Włączone przez wtyczkę lub kod spoza motywu.', 'wp-bip' ), array( __( 'Wyłącz wtyczkę, która włącza XML-RPC lub pingbacki.', 'wp-bip' ) ) );

	// --- 4. Enumeracja (część lokalna) ---
	$exposing = function_exists( 'wp_bip_users_exposing_login' ) ? wp_list_pluck( wp_bip_users_exposing_login(), 'user_login' ) : array();
	$out[]    = $exposing
		/* translators: %s: lista loginów */
		? wp_bip_sec_item( 'display_name', 4, 'warning', __( 'Login widoczny w metryczkach', 'wp-bip' ), sprintf( __( 'Wyświetlana nazwa tych kont jest taka sama jak login, więc login trafia do metryczek: %s.', 'wp-bip' ), implode( ', ', $exposing ) ), array( __( 'Uzupełnij imię i nazwisko w profilu tych kont i ustaw „Wyświetlaj jako” na imię i nazwisko.', 'wp-bip' ) ) )
		: wp_bip_sec_item( 'display_name', 4, 'ok', __( 'Login widoczny w metryczkach', 'wp-bip' ), __( 'Metryczki pokazują imiona i nazwiska, nie loginy.', 'wp-bip' ) );

	// --- 5. XSS ---
	$unfiltered = array_values( array_filter( $active_users, fn ( $u ) => user_can( $u, 'unfiltered_html' ) ) );
	$out[]      = $unfiltered
		? wp_bip_sec_item(
			'unfiltered_html',
			5,
			'critical',
			__( 'Wstawianie surowego HTML i JavaScriptu', 'wp-bip' ),
			/* translators: %s: lista loginów */
			sprintf( __( 'Te konta mogą wstawiać do treści dowolne skrypty (uprawnienie unfiltered_html): %s. Przejęte konto posłuży do ataku na odwiedzających.', 'wp-bip' ), wp_bip_sec_list( wp_list_pluck( $unfiltered, 'user_login' ) ) ),
			array( __( 'Usuń kod lub wtyczkę, która włącza filtr <code>wp_bip_allow_unfiltered_html</code> albo nadaje uprawnienie <code>unfiltered_html</code>.', 'wp-bip' ) )
		)
		: wp_bip_sec_item( 'unfiltered_html', 5, 'ok', __( 'Wstawianie surowego HTML i JavaScriptu', 'wp-bip' ), __( 'Treść każdego konta przechodzi przez filtr WordPressa (KSES) - skrypty i zdarzenia „on…” są usuwane.', 'wp-bip' ) );

	// --- 6. Baza danych ---
	$debug_display = defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY );
	$out[]         = $debug_display
		? wp_bip_sec_item( 'db_errors', 6, 'critical', __( 'Wyświetlanie błędów bazy danych', 'wp-bip' ), __( 'WP_DEBUG z wyświetlaniem błędów: treść zapytań SQL i ścieżki plików są widoczne na stronie - to ułatwia SQL injection.', 'wp-bip' ), array( __( 'Wyłącz tryb debugowania w <code>wp-config.php</code>.', 'wp-bip' ) ), array( 'wp-config' => "define( 'WP_DEBUG', false );\ndefine( 'WP_DEBUG_DISPLAY', false );" ) )
		: wp_bip_sec_item( 'db_errors', 6, 'ok', __( 'Wyświetlanie błędów bazy danych', 'wp-bip' ), __( 'Błędy bazy nie są pokazywane odwiedzającym.', 'wp-bip' ) );

	$suppress = $wpdb->suppress_errors( true );
	$grants   = $wpdb->get_col( 'SHOW GRANTS FOR CURRENT_USER()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->suppress_errors( $suppress );
	if ( $grants ) {
		$global = array_values( array_filter( $grants, fn ( $g ) => preg_match( '/ON \*\.\* /i', $g ) && ! preg_match( '/^GRANT USAGE ON/i', $g ) ) );
		$danger = array_filter( $global, fn ( $g ) => preg_match( '/ALL PRIVILEGES|\bFILE\b|\bSUPER\b/i', $g ) );
		if ( $global ) {
			$out[] = wp_bip_sec_item(
				'db_grants',
				6,
				$danger ? 'critical' : 'warning',
				__( 'Uprawnienia użytkownika bazy danych', 'wp-bip' ),
				$danger
					? __( 'Użytkownik bazy WordPressa ma uprawnienia do wszystkich baz serwera, w tym do odczytu plików (FILE) lub pełne (ALL). Udany SQL injection dałby dostęp do wszystkich danych na serwerze.', 'wp-bip' )
					: __( 'Użytkownik bazy WordPressa ma uprawnienia do wszystkich baz serwera.', 'wp-bip' ),
				array( __( 'Utwórz osobnego użytkownika bazy tylko dla tej bazy (SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP) i wpisz go w <code>wp-config.php</code> (DB_USER, DB_PASSWORD). W panelu hostingu: „Bazy danych → Użytkownicy”.', 'wp-bip' ) ),
				array( 'shell' => "CREATE USER 'bip'@'localhost' IDENTIFIED BY 'silne-haslo';\nGRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP ON " . DB_NAME . ".* TO 'bip'@'localhost';" )
			);
		} else {
			$out[] = wp_bip_sec_item( 'db_grants', 6, 'ok', __( 'Uprawnienia użytkownika bazy danych', 'wp-bip' ), __( 'Użytkownik bazy ma dostęp tylko do bazy tego serwisu.', 'wp-bip' ) );
		}
	}

	// --- 7. Uprawnienia ---
	if ( get_option( 'users_can_register' ) ) {
		$out[] = wp_bip_sec_item(
			'registration',
			7,
			'subscriber' === get_option( 'default_role' ) ? 'warning' : 'critical',
			__( 'Rejestracja kont', 'wp-bip' ),
			/* translators: %s: rola */
			sprintf( __( 'Każdy może założyć konto (domyślna rola: %s). BIP nie potrzebuje publicznej rejestracji.', 'wp-bip' ), translate_user_role( wp_roles()->role_names[ get_option( 'default_role' ) ] ?? (string) get_option( 'default_role' ) ) ),
			array( __( 'W <strong>Ustawienia → Ogólne</strong> odznacz „Każdy może się zarejestrować” i ustaw domyślną rolę „Subskrybent”.', 'wp-bip' ) )
		);
	} else {
		$out[] = wp_bip_sec_item( 'registration', 7, 'ok', __( 'Rejestracja kont', 'wp-bip' ), __( 'Wyłączona - konta zakłada tylko administrator.', 'wp-bip' ) );
	}

	$dangerous = array( 'manage_options', 'edit_users', 'create_users', 'delete_users', 'promote_users', 'install_plugins', 'activate_plugins', 'edit_plugins', 'update_core', 'switch_themes', 'edit_themes', 'unfiltered_upload' );
	$bad_roles = array();
	foreach ( wp_roles()->roles as $slug => $role ) {
		if ( 'administrator' === $slug ) {
			continue;
		}
		$caps = array_keys( array_filter( (array) $role['capabilities'] ) );
		$hit  = array_intersect( $caps, $dangerous );
		if ( $hit ) {
			$bad_roles[] = translate_user_role( $role['name'] ) . ' (' . implode( ', ', $hit ) . ')';
		}
	}
	$out[] = $bad_roles
		/* translators: %s: role i uprawnienia */
		? wp_bip_sec_item( 'roles', 7, 'critical', __( 'Uprawnienia ról', 'wp-bip' ), sprintf( __( 'Role inne niż Administrator mają uprawnienia administracyjne: %s.', 'wp-bip' ), implode( '; ', $bad_roles ) ), array( __( 'Sprawdź, która wtyczka zmieniła role (np. edytor ról), i przywróć domyślne uprawnienia. Redaktor nie powinien zarządzać kontami, wtyczkami ani ustawieniami.', 'wp-bip' ) ) )
		: wp_bip_sec_item( 'roles', 7, 'ok', __( 'Uprawnienia ról', 'wp-bip' ), __( 'Tylko administratorzy zarządzają kontami, wtyczkami i ustawieniami.', 'wp-bip' ) );

	$out[] = count( $admins ) > 3
		/* translators: 1: liczba, 2: loginy */
		? wp_bip_sec_item( 'admins', 7, 'warning', __( 'Liczba administratorów', 'wp-bip' ), sprintf( __( 'Aktywnych administratorów: %1$d (%2$s). Każde takie konto to pełny dostęp do serwisu.', 'wp-bip' ), count( $admins ), wp_bip_sec_list( $admins ) ), array( __( 'Zostaw 1-2 administratorów; osobom publikującym treści nadaj rolę Redaktor.', 'wp-bip' ) ) )
		/* translators: %d: liczba */
		: wp_bip_sec_item( 'admins', 7, 'ok', __( 'Liczba administratorów', 'wp-bip' ), sprintf( _n( '%d aktywny administrator.', 'Aktywnych administratorów: %d.', count( $admins ), 'wp-bip' ), count( $admins ) ) );

	$last_log = array();
	if ( function_exists( 'wp_bip_log_table' ) && (int) get_option( 'wp_bip_log_db' ) ) {
		foreach ( (array) $wpdb->get_results( 'SELECT user_id, MAX(created) AS last FROM ' . wp_bip_log_table() . ' WHERE user_id > 0 GROUP BY user_id' ) as $row ) { // phpcs:ignore
			$last_log[ (int) $row->user_id ] = (int) strtotime( $row->last . ' UTC' );
		}
	}
	$idle = array();
	foreach ( $active_users as $user ) {
		// Ostatnia aktywność: logowanie, zdarzenie w dzienniku albo otwarta sesja („Zapamiętaj mnie” omija logowanie).
		$sessions = array_column( (array) get_user_meta( $user->ID, 'session_tokens', true ), 'login' );
		$last     = max( (int) get_user_meta( $user->ID, 'wp_bip_last_login', true ), $last_log[ $user->ID ] ?? 0, (int) strtotime( $user->user_registered . ' UTC' ), $sessions ? (int) max( $sessions ) : 0 );
		if ( $last < time() - 180 * DAY_IN_SECONDS ) {
			$idle[] = $user->user_login;
		}
	}
	$out[] = $idle
		/* translators: %s: loginy */
		? wp_bip_sec_item( 'idle', 7, 'warning', __( 'Nieużywane konta', 'wp-bip' ), sprintf( __( 'Konta bez logowania od ponad 6 miesięcy: %s. Hasła nieużywanych kont rzadko są zmieniane, a ich przejęcie długo pozostaje niezauważone.', 'wp-bip' ), wp_bip_sec_list( $idle ) ), array( __( 'Zablokuj te konta w <strong>Użytkownicy</strong> (akcja „Zablokuj”) - dane w metryczkach pozostaną, a logowanie będzie niemożliwe.', 'wp-bip' ) ) )
		: wp_bip_sec_item( 'idle', 7, 'ok', __( 'Nieużywane konta', 'wp-bip' ), __( 'Każde aktywne konto było używane w ostatnich 6 miesiącach.', 'wp-bip' ) );

	// --- 8. CSRF (część lokalna) ---
	$out[] = wp_bip_sec_item( 'nonces', 8, $active_names ? 'info' : 'ok', __( 'Tokeny bezpieczeństwa w formularzach', 'wp-bip' ), $active_names ? __( 'Akcje motywu i rdzenia wymagają tokenu (nonce). Ochrona akcji wtyczek zależy od ich autorów.', 'wp-bip' ) : __( 'Wszystkie akcje panelu (motyw i rdzeń) wymagają tokenu (nonce); próby z błędnym tokenem trafiają do dziennika zdarzeń.', 'wp-bip' ), $active_names ? array( __( 'Korzystaj tylko z wtyczek aktualizowanych i sprawdzonych; nie klikaj w panelu odnośników z nieznanych wiadomości.', 'wp-bip' ) ) : array() );

	// --- 9. Pliki ---
	$mimes   = array_keys( get_allowed_mime_types() );
	$risky   = array_values( array_filter( $mimes, fn ( $ext ) => (bool) preg_match( '/(^|\|)(php\d?|phtml|phar|html?|xhtml|svgz?|js|mjs|xml|swf|exe|sh|cgi)(\||$)/i', $ext ) ) );
	$out[]   = $risky
		/* translators: %s: rozszerzenia */
		? wp_bip_sec_item( 'mimes', 9, 'critical', __( 'Typy plików do wgrania', 'wp-bip' ), sprintf( __( 'Dozwolone są pliki, które mogą zawierać skrypty: %s.', 'wp-bip' ), implode( ', ', $risky ) ), array( __( 'Usuń kod lub wtyczkę, która dodaje te typy (filtry <code>upload_mimes</code> / <code>wp_bip_upload_mimes</code>). Dokumenty publikuj jako PDF, ODT, DOCX.', 'wp-bip' ) ) )
		: wp_bip_sec_item( 'mimes', 9, 'ok', __( 'Typy plików do wgrania', 'wp-bip' ), __( 'Tylko dokumenty, arkusze, archiwa, obrazy, audio/wideo i dane przestrzenne - bez HTML, JS, SVG, XML i PHP.', 'wp-bip' ) );

	$editor_on = false;
	foreach ( $active_users as $user ) {
		if ( user_can( $user, 'edit_themes' ) || user_can( $user, 'edit_plugins' ) ) {
			$editor_on = true;
			break;
		}
	}
	$out[] = $editor_on
		? wp_bip_sec_item( 'file_edit', 9, 'warning', __( 'Edycja plików z panelu', 'wp-bip' ), __( 'Edytor plików motywów i wtyczek jest dostępny - przejęte konto administratora od razu wgra złośliwy kod.', 'wp-bip' ), array( __( 'Dodaj stałą do <code>wp-config.php</code>.', 'wp-bip' ) ), array( 'wp-config' => "define( 'DISALLOW_FILE_EDIT', true );" ) )
		: wp_bip_sec_item( 'file_edit', 9, 'ok', __( 'Edycja plików z panelu', 'wp-bip' ), __( 'Edytor plików motywów i wtyczek jest wyłączony.', 'wp-bip' ) );

	$writable = array_map( fn ( $path ) => str_replace( ABSPATH, '', $path ) ?: '/', wp_bip_sec_writable_paths() );
	$out[] = $writable
		/* translators: %s: ścieżki */
		? wp_bip_sec_item( 'perms', 9, 'critical', __( 'Pliki zapisywalne dla wszystkich', 'wp-bip' ), sprintf( __( 'Uprawnienia 777/666 (zapis dla każdego konta na serwerze): %s. Na hostingu współdzielonym inny klient serwera może podmienić kod.', 'wp-bip' ), wp_bip_sec_list( $writable ) ), array( __( 'Ustaw uprawnienia: katalogi 755, pliki 644 (menedżer plików hostingu lub FTP → „Uprawnienia”).', 'wp-bip' ) ), array( 'shell' => 'find ' . untrailingslashit( ABSPATH ) . " -type d -exec chmod 755 {} +\nfind " . untrailingslashit( ABSPATH ) . ' -type f -exec chmod 644 {} +' ) )
		: wp_bip_sec_item( 'perms', 9, 'ok', __( 'Pliki zapisywalne dla wszystkich', 'wp-bip' ), __( 'Pliki WordPressa i motywu nie są zapisywalne dla innych kont serwera.', 'wp-bip' ) );

	$config = wp_bip_sec_config_path();
	if ( $config ) {
		$mode  = fileperms( $config ) & 0777;
		$out[] = $mode & 0004
			/* translators: %s: uprawnienia ósemkowo */
			? wp_bip_sec_item( 'config_perms', 9, 'warning', __( 'Uprawnienia pliku wp-config.php', 'wp-bip' ), sprintf( __( 'Uprawnienia %s - plik z hasłem do bazy może odczytać każde konto na serwerze.', 'wp-bip' ), decoct( $mode ) ), array( __( 'Ustaw 600 (albo 640, jeśli serwer WWW działa jako inny użytkownik niż właściciel plików - po zmianie sprawdź, czy strona działa).', 'wp-bip' ) ), array( 'shell' => 'chmod 600 ' . $config ) )
			/* translators: %s: uprawnienia ósemkowo */
			: wp_bip_sec_item( 'config_perms', 9, 'ok', __( 'Uprawnienia pliku wp-config.php', 'wp-bip' ), sprintf( __( 'Uprawnienia %s - plik czyta tylko właściciel (i ewentualnie jego grupa).', 'wp-bip' ), decoct( $mode ) ) );
	}

	// --- 10. Konfiguracja ---
	$https = str_starts_with( home_url(), 'https://' ) && str_starts_with( site_url(), 'https://' );
	$out[] = $https
		? wp_bip_sec_item( 'https', 10, 'ok', __( 'Adres serwisu z HTTPS', 'wp-bip' ), __( 'Adres WordPressa i witryny zaczyna się od https://.', 'wp-bip' ) )
		: wp_bip_sec_item(
			'https',
			10,
			'critical',
			__( 'Adres serwisu z HTTPS', 'wp-bip' ),
			__( 'Serwis działa bez szyfrowania: hasła redaktorów i ciasteczka sesji płyną otwartym tekstem, a treść informacji można podmienić w drodze do odbiorcy.', 'wp-bip' ),
			array(
				__( 'Włącz w panelu hostingu bezpłatny certyfikat (Let’s Encrypt / AutoSSL). Hosting bez obsługi HTTPS nie nadaje się dla BIP - zmień go.', 'wp-bip' ),
				__( 'W <strong>Ustawienia → Ogólne</strong> zmień oba adresy na https://, a potem włącz przekierowanie z http://.', 'wp-bip' ),
			),
			array( 'wp-config' => "define( 'FORCE_SSL_ADMIN', true );" )
		);

	$display = filter_var( ini_get( 'display_errors' ), FILTER_VALIDATE_BOOLEAN ) || 'stdout' === strtolower( (string) ini_get( 'display_errors' ) );
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		$out[] = wp_bip_sec_item( 'debug', 10, $debug_display ? 'critical' : 'warning', __( 'Tryb debugowania', 'wp-bip' ), __( 'WP_DEBUG jest włączony - przeznaczony do pracy nad serwisem, nie do działającego BIP.', 'wp-bip' ), array( __( 'Ustaw <code>WP_DEBUG</code> na <code>false</code> w <code>wp-config.php</code>.', 'wp-bip' ) ), array( 'wp-config' => "define( 'WP_DEBUG', false );" ) );
	} elseif ( $display ) {
		$out[] = wp_bip_sec_item( 'debug', 10, 'warning', __( 'Wyświetlanie błędów PHP', 'wp-bip' ), __( 'Serwer ma włączone display_errors - przy błędzie krytycznym odwiedzający zobaczy ścieżki plików na serwerze.', 'wp-bip' ), array( __( 'Wyłącz display_errors w ustawieniach PHP w panelu hostingu albo w pliku <code>.user.ini</code> w katalogu strony.', 'wp-bip' ) ), array( 'php' => 'display_errors = Off' ) );
	} else {
		$out[] = wp_bip_sec_item( 'debug', 10, 'ok', __( 'Tryb debugowania i błędy PHP', 'wp-bip' ), __( 'Wyłączone - błędy nie są pokazywane odwiedzającym.', 'wp-bip' ) );
	}

	if ( filter_var( ini_get( 'allow_url_include' ), FILTER_VALIDATE_BOOLEAN ) ) {
		$out[] = wp_bip_sec_item( 'php_url_include', 10, 'critical', __( 'PHP: allow_url_include', 'wp-bip' ), __( 'PHP może dołączać kod z innych serwerów - typowa droga zdalnego wykonania kodu.', 'wp-bip' ), array( __( 'Wyłącz w ustawieniach PHP hostingu.', 'wp-bip' ) ), array( 'php' => 'allow_url_include = Off' ) );
	}

	$out[] = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON
		? wp_bip_sec_item( 'cron', 10, 'ok', __( 'Zadania cykliczne (wp-cron)', 'wp-bip' ), __( 'wp-cron uruchamiany przez cron systemowy - sprawdź, czy zadanie w panelu hostingu działa (dziennik zdarzeń jest czyszczony codziennie).', 'wp-bip' ) )
		: wp_bip_sec_item(
			'cron',
			10,
			'info',
			__( 'Zadania cykliczne (wp-cron)', 'wp-bip' ),
			__( 'wp-cron.php uruchamia się przy wizytach i jest dostępny publicznie - masowe wywołania obciążają serwer, a przy małym ruchu zadania (np. aktualizacje, czyszczenie dziennika) się opóźniają.', 'wp-bip' ),
			array( __( 'Dodaj stałą do <code>wp-config.php</code> i zadanie cron w panelu hostingu (co 5 minut).', 'wp-bip' ) ),
			array(
				'wp-config' => "define( 'DISABLE_WP_CRON', true );",
				'cron'      => '*/5 * * * * cd ' . untrailingslashit( ABSPATH ) . ' && php wp-cron.php >/dev/null 2>&1',
			)
		);

	// Kopie zapasowe (inc/bip/kopie.php).
	$out[] = wp_bip_backup_check();

	// Okres przechowywania dziennika zdarzeń - KRI § 20 ust. 4 (co najmniej 2 lata).
	$log_days = (int) wp_bip_option( 'dziennik_dni' );
	$out[]    = $log_days < 730
		/* translators: %d: liczba dni */
		? wp_bip_sec_item( 'log_retention', 10, 'warning', __( 'Okres przechowywania dziennika zdarzeń', 'wp-bip' ), sprintf( __( 'Dziennik zdarzeń jest przechowywany przez %d dni. Krajowe Ramy Interoperacyjności (§ 20 ust. 4 rozporządzenia) wymagają przechowywania dzienników systemów co najmniej 2 lata.', 'wp-bip' ), $log_days ), array( __( 'W <strong>BIP → Ustawienia</strong> ustaw „Przechowywanie dziennika zdarzeń” na co najmniej 730 dni.', 'wp-bip' ) ) )
		/* translators: %d: liczba dni */
		: wp_bip_sec_item( 'log_retention', 10, 'ok', __( 'Okres przechowywania dziennika zdarzeń', 'wp-bip' ), sprintf( __( 'Dziennik zdarzeń jest przechowywany przez %d dni - zgodnie z wymaganiem KRI (co najmniej 2 lata).', 'wp-bip' ), $log_days ) );

	// Treści zablokowane przez CSP w przeglądarkach odwiedzających (inc/bip/csp.php).
	$out[] = wp_bip_csp_check();

	// Błędy krytyczne PHP z ostatnich dni (inc/bip/bledy-php.php).
	$out[] = wp_bip_php_errors_check();

	// Wysyłka poczty (inc/bip/poczta.php).
	$out[] = wp_bip_mail_check();

	return $out;
}

/**
 * Pliki i katalogi, do których może pisać każde konto na serwerze (uprawnienia 777/666).
 *
 * @return string[] Pełne ścieżki.
 */
function wp_bip_sec_writable_paths(): array {
	$paths = array_merge( array( ABSPATH, ABSPATH . 'wp-config.php', ABSPATH . '.htaccess', ABSPATH . 'index.php', WP_CONTENT_DIR, WP_CONTENT_DIR . '/themes', WP_CONTENT_DIR . '/plugins', ABSPATH . 'wp-admin', ABSPATH . WPINC ), glob( WP_BIP_DIR . '/*.php' ) ?: array(), glob( WP_BIP_DIR . '/inc/*.php' ) ?: array(), glob( WP_BIP_DIR . '/inc/bip/*.php' ) ?: array() );
	return array_values( array_filter( $paths, fn ( $path ) => file_exists( $path ) && ( fileperms( $path ) & 0002 ) ) );
}

function wp_bip_sec_config_path(): string {
	return file_exists( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : ( file_exists( dirname( ABSPATH ) . '/wp-config.php' ) ? dirname( ABSPATH ) . '/wp-config.php' : '' );
}

/**
 * Pliki wrażliwe w katalogu serwisu: kopie wp-config, zrzuty bazy, archiwa, dzienniki błędów, phpinfo, repozytoria.
 *
 * @return string[] Ścieżki względem ABSPATH.
 */
function wp_bip_sec_sensitive_files(): array {
	$names = array( 'wp-config.php.bak', 'wp-config.php.old', 'wp-config.php.orig', 'wp-config.php.save', 'wp-config.php~', 'wp-config.php.swp', '.wp-config.php.swp', 'wp-config.bak', 'wp-config.old', 'wp-config.txt', 'wp-config.php.txt', 'wp-config.php.dist', 'wp-config-backup.php', '.env', '.htpasswd', 'error_log', 'php_errorlog', 'debug.log', 'wp-admin/error_log', 'wp-content/debug.log', 'installer.php', 'searchreplacedb2.php', '.git/HEAD', '.svn/entries' );
	$found = array_values( array_filter( $names, fn ( $n ) => is_file( ABSPATH . $n ) ) );
	foreach ( array( '*.sql', '*.sql.gz', '*.sql.zip', '*.zip', '*.tar', '*.tar.gz', '*.tgz', '*.gz', '*.7z', '*.rar', '*.bak', '*.dump', 'adminer*.php' ) as $pattern ) {
		foreach ( glob( ABSPATH . $pattern ) ?: array() as $path ) {
			$found[] = wp_basename( $path );
		}
	}
	foreach ( array( 'phpinfo.php', 'info.php', 'pi.php', 'test.php', 'php.php', 'i.php' ) as $name ) {
		if ( is_file( ABSPATH . $name ) && str_contains( (string) file_get_contents( ABSPATH . $name, false, null, 0, 4096 ), 'phpinfo' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			$found[] = $name;
		}
	}
	if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) && str_starts_with( WP_DEBUG_LOG, ABSPATH ) && is_file( WP_DEBUG_LOG ) ) {
		$found[] = substr( WP_DEBUG_LOG, strlen( ABSPATH ) );
	}
	return array_values( array_unique( $found ) );
}

/*
 * ===== Sprawdzenia „z zewnątrz” (serwer łączy się sam ze sobą) =====
 */

/**
 * @return array|WP_Error
 */
function wp_bip_sec_get( string $url, array $args = array() ) {
	return wp_remote_request(
		$url,
		wp_parse_args(
			$args,
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'sslverify'           => false,
				'user-agent'          => 'WP-BIP-Diagnostyka/' . WP_BIP_VERSION,
				'limit_response_size' => 131072,
				'headers'             => array( 'Cache-Control' => 'no-cache' ),
			)
		)
	);
}

function wp_bip_sec_listing( $response ): bool {
	return ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response )
		&& (bool) preg_match( '#<title>\s*(Index of|Directory listing)|Parent Directory|\[To Parent Directory\]#i', wp_remote_retrieve_body( $response ) );
}

/**
 * @return array[]
 */
function wp_bip_sec_remote_checks(): array {
	$out  = array();
	$home = wp_bip_sec_get( add_query_arg( 'wp_bip_diag', wp_rand(), home_url( '/' ) ) );
	if ( is_wp_error( $home ) || wp_remote_retrieve_response_code( $home ) >= 500 ) {
		$reason = is_wp_error( $home ) ? $home->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $home );
		$out[]  = wp_bip_sec_item(
			'loopback',
			10,
			'unknown',
			__( 'Sprawdzenia z zewnątrz', 'wp-bip' ),
			/* translators: %s: błąd */
			sprintf( __( 'Serwer nie połączył się sam ze sobą (%s), więc nie sprawdzono: nagłówków bezpieczeństwa, HTTPS, XML-RPC, enumeracji kont, uruchamiania PHP w uploads, listowania katalogów i plików wrażliwych.', 'wp-bip' ), $reason ),
			array( __( 'Poproś hosting o umożliwienie połączeń serwera z własną domeną (tzw. loopback - potrzebują go też wp-cron i Kokpit → Zdrowie witryny), a potem kliknij „Sprawdź ponownie”.', 'wp-bip' ) )
		);
		return $out;
	}
	$https  = str_starts_with( home_url(), 'https://' );
	$header = function ( string $name ) use ( $home ): string {
		$value = wp_remote_retrieve_header( $home, $name );
		return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
	};
	$server = wp_bip_sec_server();

	// --- 3. XML-RPC ---
	$xml = wp_bip_sec_get(
		site_url( 'xmlrpc.php' ),
		array(
			'method'  => 'POST',
			'body'    => '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName><params></params></methodCall>',
			'headers' => array( 'Content-Type' => 'text/xml' ),
		)
	);
	$body  = is_wp_error( $xml ) ? '' : wp_remote_retrieve_body( $xml );
	$out[] = str_contains( $body, '<methodResponse' ) && preg_match( '/system\.multicall|wp\.getUsersBlogs|pingback\.ping/', $body )
		? wp_bip_sec_item(
			'xmlrpc',
			3,
			'critical',
			__( 'Interfejs XML-RPC', 'wp-bip' ),
			__( 'xmlrpc.php odpowiada i udostępnia metody logowania (system.multicall) - w jednym żądaniu można sprawdzić setki haseł z pominięciem limitu prób.', 'wp-bip' ),
			array( __( 'Wyłącz wtyczkę, która włącza XML-RPC (np. do publikacji z aplikacji mobilnej), albo zablokuj plik na serwerze.', 'wp-bip' ) ),
			array(
				'htaccess' => "<Files xmlrpc.php>\n\tRequire all denied\n</Files>",
				'nginx'    => "location = /xmlrpc.php {\n\tdeny all;\n}",
			)
		)
		/* translators: %s: kod HTTP */
		: wp_bip_sec_item( 'xmlrpc', 3, 'ok', __( 'Interfejs XML-RPC', 'wp-bip' ), sprintf( __( 'Zablokowany (odpowiedź: %s).', 'wp-bip' ), is_wp_error( $xml ) ? __( 'brak połączenia', 'wp-bip' ) : 'HTTP ' . wp_remote_retrieve_response_code( $xml ) ) );

	// --- 4. Enumeracja ---
	global $wpdb;
	$author_id = (int) $wpdb->get_var( "SELECT post_author FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('post','page') AND post_author > 0 LIMIT 1" ); // phpcs:ignore
	$author_id = $author_id ?: 1;
	$nicename  = (string) get_the_author_meta( 'user_nicename', $author_id );
	$enum      = wp_bip_sec_get( add_query_arg( 'author', $author_id, home_url( '/' ) ) );
	$leak      = ! is_wp_error( $enum ) && (
		str_contains( (string) wp_remote_retrieve_header( $enum, 'location' ), '/author/' )
		|| ( 200 === wp_remote_retrieve_response_code( $enum ) && '' !== $nicename && str_contains( wp_remote_retrieve_body( $enum ), '/author/' . $nicename ) )
	);
	$out[]     = $leak
		? wp_bip_sec_item( 'author_enum', 4, 'warning', __( 'Archiwa autorów (?author=)', 'wp-bip' ), __( 'Adres /?author=1 ujawnia login konta.', 'wp-bip' ), array( __( 'Motyw WP BIP wyłącza archiwa autorów - sprawdź, czy wtyczka (np. SEO) ich nie przywraca.', 'wp-bip' ) ) )
		: wp_bip_sec_item( 'author_enum', 4, 'ok', __( 'Archiwa autorów (?author=)', 'wp-bip' ), __( 'Adres /?author=… nie ujawnia loginów.', 'wp-bip' ) );

	$rest  = wp_bip_sec_get( rest_url( 'wp/v2/users' ) );
	$users = is_wp_error( $rest ) ? null : json_decode( wp_remote_retrieve_body( $rest ), true );
	$out[] = 200 === wp_remote_retrieve_response_code( $rest ) && is_array( $users ) && ! empty( $users[0]['slug'] )
		? wp_bip_sec_item( 'rest_users', 4, 'warning', __( 'Lista kont w REST API', 'wp-bip' ), __( 'Adres /wp-json/wp/v2/users publicznie podaje listę kont.', 'wp-bip' ), array( __( 'Sprawdź, czy wtyczka nie przywraca tego adresu; motyw WP BIP udostępnia go tylko zalogowanym administratorom.', 'wp-bip' ) ) )
		: wp_bip_sec_item( 'rest_users', 4, 'ok', __( 'Lista kont w REST API', 'wp-bip' ), __( 'Niedostępna dla niezalogowanych.', 'wp-bip' ) );

	// --- 5. XSS: nagłówki ---
	$csp   = $header( 'content-security-policy' );
	$out[] = '' !== $csp
		? wp_bip_sec_item( 'csp', 5, 'ok', __( 'Content-Security-Policy', 'wp-bip' ), __( 'Strona ogranicza źródła skryptów, stylów i ramek (CSP) - wstrzyknięty kod nie pobierze niczego z obcych serwerów.', 'wp-bip' ) )
		: wp_bip_sec_item( 'csp', 5, 'warning', __( 'Content-Security-Policy', 'wp-bip' ), __( 'Brak nagłówka CSP na stronie głównej (motyw go wysyła - mógł go usunąć serwer pośredniczący, cache lub wtyczka).', 'wp-bip' ), array( __( 'Sprawdź konfigurację CDN/cache (czy przekazuje nagłówki z WordPressa) i filtr <code>wp_bip_csp</code>.', 'wp-bip' ) ) );
	$out[] = 'nosniff' === strtolower( $header( 'x-content-type-options' ) )
		? wp_bip_sec_item( 'nosniff', 5, 'ok', __( 'X-Content-Type-Options', 'wp-bip' ), __( 'Przeglądarka nie zgaduje typu pliku (plik tekstowy nie zostanie uruchomiony jako skrypt).', 'wp-bip' ) )
		: wp_bip_sec_item( 'nosniff', 5, 'warning', __( 'X-Content-Type-Options', 'wp-bip' ), __( 'Brak nagłówka „nosniff”.', 'wp-bip' ), array( __( 'Dodaj nagłówek w konfiguracji serwera.', 'wp-bip' ) ), array( 'htaccess' => 'Header always set X-Content-Type-Options "nosniff"', 'nginx' => 'add_header X-Content-Type-Options "nosniff" always;' ) );

	// --- 8. Clickjacking ---
	$framing = '' !== $header( 'x-frame-options' ) || str_contains( $csp, 'frame-ancestors' );
	$out[]   = $framing
		? wp_bip_sec_item( 'framing', 8, 'ok', __( 'Ochrona przed osadzaniem w ramce', 'wp-bip' ), __( 'Obca strona nie może osadzić serwisu w ramce (X-Frame-Options / frame-ancestors).', 'wp-bip' ) )
		: wp_bip_sec_item( 'framing', 8, 'warning', __( 'Ochrona przed osadzaniem w ramce', 'wp-bip' ), __( 'Brak nagłówka X-Frame-Options i frame-ancestors - obca strona może osadzić serwis w niewidocznej ramce.', 'wp-bip' ), array( __( 'Dodaj nagłówek w konfiguracji serwera.', 'wp-bip' ) ), array( 'htaccess' => 'Header always set X-Frame-Options "SAMEORIGIN"', 'nginx' => 'add_header X-Frame-Options "SAMEORIGIN" always;' ) );

	// --- 9. PHP w katalogu plików ---
	$uploads = wp_get_upload_dir();
	if ( ! wp_is_writable( $uploads['basedir'] ) ) {
		$out[] = wp_bip_sec_item( 'php_uploads', 9, 'unknown', __( 'Uruchamianie PHP w katalogu plików', 'wp-bip' ), __( 'Katalog uploads nie jest zapisywalny - nie dało się utworzyć pliku testowego (wgrywanie plików też nie zadziała).', 'wp-bip' ), array( __( 'Ustaw uprawnienia katalogu <code>wp-content/uploads</code> na 755.', 'wp-bip' ) ) );
	} else {
		$executed = array();
		$marker   = wp_generate_password( 16, false );
		foreach ( array( 'php', 'phtml', 'phar', 'php.pdf' ) as $ext ) {
			$name = 'wp-bip-test-' . wp_generate_password( 12, false ) . '.' . $ext;
			$file = $uploads['basedir'] . '/' . $name;
			if ( false === file_put_contents( $file, "<?php echo 'WPBIP' . '-EXEC-' . '{$marker}';" ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				continue;
			}
			$test = wp_bip_sec_get( $uploads['baseurl'] . '/' . $name );
			wp_delete_file( $file );
			if ( ! is_wp_error( $test ) && str_contains( wp_remote_retrieve_body( $test ), 'WPBIP-EXEC-' . $marker ) ) {
				$executed[] = '.' . $ext;
			}
		}
		$out[] = $executed
			? wp_bip_sec_item(
				'php_uploads',
				9,
				'critical',
				__( 'Uruchamianie PHP w katalogu plików', 'wp-bip' ),
				/* translators: %s: rozszerzenia */
				sprintf( __( 'Serwer uruchomił testowy plik %s z katalogu uploads. Plik PHP przemycony przez podatność (np. we wtyczce) dałby atakującemu pełną kontrolę nad serwisem.', 'wp-bip' ), implode( ', ', $executed ) ),
				'nginx' === $server
					? array( __( 'nginx nie czyta plików .htaccess - dodaj regułę do konfiguracji serwera (panel hostingu lub prośba do administratora serwera).', 'wp-bip' ) )
					: array( __( 'Motyw zapisuje regułę w <code>wp-content/uploads/.htaccess</code> - sprawdź, czy plik istnieje i czy serwer pozwala na .htaccess (AllowOverride). Jeśli nie - poproś hosting o blokadę PHP w uploads.', 'wp-bip' ) ),
				array(
					'htaccess' => "# wp-content/uploads/.htaccess\n<FilesMatch \"\\.(?i:php[0-9]?|phtml|phar|pht|phps)$\">\n\tRequire all denied\n</FilesMatch>",
					'nginx'    => "location ~* ^/wp-content/uploads/.*\\.(php[0-9]?|phtml|phar|pht|phps)$ {\n\tdeny all;\n}",
				)
			)
			: wp_bip_sec_item( 'php_uploads', 9, 'ok', __( 'Uruchamianie PHP w katalogu plików', 'wp-bip' ), __( 'Testowe pliki .php, .phtml, .phar i .php.pdf w uploads nie zostały uruchomione.', 'wp-bip' ) );
	}

	// --- 10. HTTPS, TLS, nagłówki ---
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$port = (int) ( wp_parse_url( home_url(), PHP_URL_PORT ) ?: 443 );
	if ( $https ) {
		$plain = wp_bip_sec_get( 'http://' . $host . '/' );
		$loc   = is_wp_error( $plain ) ? '' : (string) wp_remote_retrieve_header( $plain, 'location' );
		if ( is_wp_error( $plain ) ) {
			$out[] = wp_bip_sec_item( 'redirect', 10, 'info', __( 'Przekierowanie z http:// na https://', 'wp-bip' ), __( 'Serwer nie odpowiada na porcie 80 (http://) - osoba, która wpisze adres bez https, może nie trafić do serwisu.', 'wp-bip' ), array( __( 'Poproś hosting o przekierowanie 301 z http:// na https://.', 'wp-bip' ) ) );
		} else {
			$out[] = in_array( wp_remote_retrieve_response_code( $plain ), array( 301, 302, 307, 308 ), true ) && str_starts_with( $loc, 'https://' )
				? wp_bip_sec_item( 'redirect', 10, 'ok', __( 'Przekierowanie z http:// na https://', 'wp-bip' ), __( 'Wejście przez http:// jest przekierowywane na https://.', 'wp-bip' ) )
				: wp_bip_sec_item(
					'redirect',
					10,
					'critical',
					__( 'Przekierowanie z http:// na https://', 'wp-bip' ),
					__( 'Serwis odpowiada też bez szyfrowania (http://) - odnośniki bez https otwierają niezabezpieczoną wersję.', 'wp-bip' ),
					array( __( 'Włącz w panelu hostingu „Wymuś HTTPS” albo dodaj regułę na początku pliku .htaccess.', 'wp-bip' ) ),
					array(
						'htaccess' => "RewriteEngine On\nRewriteCond %{HTTPS} off\nRewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]",
						'nginx'    => "server {\n\tlisten 80;\n\tserver_name {$host};\n\treturn 301 https://\$host\$request_uri;\n}",
					)
				);
		}

		// Certyfikat (weryfikacja zaufania i data ważności).
		$ctx_args = array(
			'capture_peer_cert' => true,
			'verify_peer'       => true,
			'verify_peer_name'  => true,
			'peer_name'         => $host,
			'SNI_enabled'       => true,
			'cafile'            => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
		);
		$errno    = 0;
		$errstr   = '';
		$socket   = @stream_socket_client( "ssl://{$host}:{$port}", $errno, $errstr, 8, STREAM_CLIENT_CONNECT, stream_context_create( array( 'ssl' => $ctx_args ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$trusted  = (bool) $socket;
		if ( ! $socket ) {
			$socket = @stream_socket_client( "ssl://{$host}:{$port}", $errno, $errstr, 8, STREAM_CLIENT_CONNECT, stream_context_create( array( 'ssl' => array_merge( $ctx_args, array( 'verify_peer' => false, 'verify_peer_name' => false ) ) ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$cert = $socket ? openssl_x509_parse( stream_context_get_params( $socket )['options']['ssl']['peer_certificate'] ?? '' ) : false;
		if ( $socket ) {
			fclose( $socket ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$valid_to = is_array( $cert ) ? (int) ( $cert['validTo_time_t'] ?? 0 ) : 0;
		$days     = $valid_to ? (int) floor( ( $valid_to - time() ) / DAY_IN_SECONDS ) : 0;
		$fix_cert = array( __( 'Odnów certyfikat w panelu hostingu (Let’s Encrypt / AutoSSL) i włącz automatyczne odnawianie. Certyfikat musi obejmować dokładnie adres serwisu (także z „www”, jeśli jest używany).', 'wp-bip' ) );
		if ( ! $cert ) {
			$out[] = wp_bip_sec_item( 'cert', 10, 'unknown', __( 'Certyfikat TLS', 'wp-bip' ), __( 'Nie udało się pobrać certyfikatu (brak rozszerzenia OpenSSL lub połączenia na porcie 443).', 'wp-bip' ) );
		} elseif ( ! $trusted || $days < 0 ) {
			/* translators: %s: komunikat błędu */
			$out[] = wp_bip_sec_item( 'cert', 10, 'critical', __( 'Certyfikat TLS', 'wp-bip' ), $days < 0 ? __( 'Certyfikat wygasł - przeglądarki wyświetlają ostrzeżenie zamiast serwisu.', 'wp-bip' ) : sprintf( __( 'Certyfikat nie przechodzi weryfikacji (niezaufany wystawca, inna domena lub niepełny łańcuch): %s', 'wp-bip' ), $errstr ), $fix_cert );
		} else {
			$issuer = (string) ( $cert['issuer']['O'] ?? $cert['issuer']['CN'] ?? '' );
			/* translators: 1: data, 2: liczba dni, 3: wystawca */
			$text  = sprintf( __( 'Ważny do %1$s (%2$d dni), wystawca: %3$s.', 'wp-bip' ), wp_date( 'j F Y', $valid_to ), $days, $issuer );
			$out[] = $days < 14
				? wp_bip_sec_item( 'cert', 10, 'warning', __( 'Certyfikat TLS', 'wp-bip' ), $text . ' ' . __( 'Certyfikaty Let’s Encrypt odnawiają się zwykle 30 dni przed końcem - automatyczne odnawianie może nie działać.', 'wp-bip' ), $fix_cert )
				: wp_bip_sec_item( 'cert', 10, 'ok', __( 'Certyfikat TLS', 'wp-bip' ), $text );
		}

		// Przestarzałe protokoły TLS 1.0 i 1.1.
		$old = array();
		foreach ( array( 'TLS 1.0' => 'STREAM_CRYPTO_METHOD_TLSv1_0_CLIENT', 'TLS 1.1' => 'STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT' ) as $label => $const ) {
			if ( ! defined( $const ) ) {
				continue;
			}
			$ctx = stream_context_create(
				array(
					'ssl' => array(
						'crypto_method'     => constant( $const ),
						'verify_peer'       => false,
						'verify_peer_name'  => false,
						'peer_name'         => $host,
						'ciphers'           => 'DEFAULT:@SECLEVEL=0',
						'security_level'    => 0,
					),
				)
			);
			$sock = @stream_socket_client( "ssl://{$host}:{$port}", $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $ctx ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( $sock ) {
				$old[] = $label;
				fclose( $sock ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		$out[] = $old
			/* translators: %s: protokoły */
			? wp_bip_sec_item( 'tls', 10, 'warning', __( 'Protokoły szyfrowania', 'wp-bip' ), sprintf( __( 'Serwer przyjmuje przestarzałe protokoły: %s (znane słabości, niezgodne z zaleceniami CERT Polska i KRI).', 'wp-bip' ), implode( ', ', $old ) ), array( __( 'Poproś hosting o wyłączenie TLS 1.0 i 1.1 (zostają TLS 1.2 i 1.3).', 'wp-bip' ) ), array( 'apache' => 'SSLProtocol -all +TLSv1.2 +TLSv1.3', 'nginx' => 'ssl_protocols TLSv1.2 TLSv1.3;' ) )
			: wp_bip_sec_item( 'tls', 10, 'ok', __( 'Protokoły szyfrowania', 'wp-bip' ), __( 'Nie wykryto obsługi przestarzałych TLS 1.0 i 1.1.', 'wp-bip' ) );

		$hsts  = $header( 'strict-transport-security' );
		$max   = preg_match( '/max-age=(\d+)/i', $hsts, $mm ) ? (int) $mm[1] : 0;
		$out[] = $max >= 15552000
			? wp_bip_sec_item( 'hsts', 10, 'ok', __( 'HSTS (wymuszenie HTTPS w przeglądarce)', 'wp-bip' ), __( 'Przeglądarka po pierwszej wizycie łączy się wyłącznie przez HTTPS.', 'wp-bip' ) )
			: wp_bip_sec_item( 'hsts', 10, 'warning', __( 'HSTS (wymuszenie HTTPS w przeglądarce)', 'wp-bip' ), '' === $hsts ? __( 'Brak nagłówka Strict-Transport-Security (motyw go wysyła - mógł go usunąć serwer pośredniczący lub cache).', 'wp-bip' ) : __( 'Nagłówek HSTS z czasem krótszym niż 6 miesięcy.', 'wp-bip' ), array( __( 'Dodaj nagłówek w konfiguracji serwera albo CDN.', 'wp-bip' ) ), array( 'htaccess' => 'Header always set Strict-Transport-Security "max-age=31536000"', 'nginx' => 'add_header Strict-Transport-Security "max-age=31536000" always;' ) );
	}

	$missing = array_filter( array( 'Referrer-Policy', 'Permissions-Policy' ), fn ( $h ) => '' === $header( strtolower( $h ) ) );
	$out[]   = $missing
		/* translators: %s: nagłówki */
		? wp_bip_sec_item( 'headers', 10, 'warning', __( 'Pozostałe nagłówki bezpieczeństwa', 'wp-bip' ), sprintf( __( 'Brak: %s.', 'wp-bip' ), implode( ', ', $missing ) ), array( __( 'Motyw wysyła te nagłówki - sprawdź, czy nie usuwa ich serwer pośredniczący lub cache.', 'wp-bip' ) ) )
		: wp_bip_sec_item( 'headers', 10, 'ok', __( 'Pozostałe nagłówki bezpieczeństwa', 'wp-bip' ), __( 'Referrer-Policy i Permissions-Policy obecne.', 'wp-bip' ) );

	$signature = trim( $header( 'server' ) . ' ' . $header( 'x-powered-by' ) );
	$out[]     = preg_match( '/\d+\.\d+/', $signature )
		? wp_bip_sec_item(
			'server_version',
			10,
			'warning',
			__( 'Wersja oprogramowania serwera w nagłówkach', 'wp-bip' ),
			/* translators: %s: nagłówki */
			sprintf( __( 'Serwer podaje wersje oprogramowania: %s - ułatwia to dobranie gotowego exploita.', 'wp-bip' ), $signature ),
			array( __( 'Wyłącz podawanie wersji (PHP: expose_php; serwer WWW: ServerTokens / server_tokens; LiteSpeed: WebAdmin → Server → General → „Server Signature: Hide Version”) albo poproś o to hosting.', 'wp-bip' ) ),
			array(
				'php'    => 'expose_php = Off',
				'apache' => "ServerTokens Prod\nServerSignature Off",
				'nginx'  => 'server_tokens off;',
			)
		)
		: wp_bip_sec_item( 'server_version', 10, 'ok', __( 'Wersja oprogramowania serwera w nagłówkach', 'wp-bip' ), __( 'Nagłówki nie podają wersji serwera ani PHP.', 'wp-bip' ) );

	// Listowanie katalogów.
	$listed = array();
	foreach ( array( $uploads['baseurl'] . '/' => 'wp-content/uploads/', includes_url( 'images/' ) => WPINC . '/images/' ) as $url => $label ) {
		if ( wp_bip_sec_listing( wp_bip_sec_get( $url ) ) ) {
			$listed[] = $label;
		}
	}
	$out[] = $listed
		? wp_bip_sec_item(
			'listing',
			10,
			in_array( 'wp-content/uploads/', $listed, true ) ? 'critical' : 'warning',
			__( 'Listowanie katalogów', 'wp-bip' ),
			/* translators: %s: katalogi */
			sprintf( __( 'Serwer pokazuje zawartość katalogów: %s. W uploads widać wtedy wszystkie pliki - także załączniki dokumentów jeszcze nieopublikowanych.', 'wp-bip' ), implode( ', ', $listed ) ),
			array( __( 'Wyłącz listowanie katalogów w panelu hostingu albo dopisz regułę na początku głównego pliku .htaccess.', 'wp-bip' ) ),
			array(
				'htaccess' => 'Options -Indexes',
				'nginx'    => 'autoindex off;',
			)
		)
		: wp_bip_sec_item( 'listing', 10, 'ok', __( 'Listowanie katalogów', 'wp-bip' ), __( 'Serwer nie pokazuje zawartości katalogów bez pliku index.', 'wp-bip' ) );

	// Pliki wrażliwe w katalogu serwisu.
	$found  = wp_bip_sec_sensitive_files();
	$public = array();
	foreach ( $found as $name ) {
		$test = wp_bip_sec_get( site_url( '/' . $name ), array( 'method' => 'HEAD' ) );
		if ( ! is_wp_error( $test ) && 200 === wp_remote_retrieve_response_code( $test ) ) {
			$public[] = $name;
		}
	}
	if ( $found ) {
		$out[] = wp_bip_sec_item(
			'sensitive_files',
			10,
			$public ? 'critical' : 'warning',
			__( 'Pliki wrażliwe w katalogu serwisu', 'wp-bip' ),
			$public
				/* translators: %s: pliki */
				? sprintf( __( 'Pliki dostępne z internetu: %s. Kopie wp-config, zrzuty bazy, dzienniki błędów i repozytoria zawierają hasła lub dane - są wyszukiwane automatycznie.', 'wp-bip' ), wp_bip_sec_list( $public ) )
				/* translators: %s: pliki */
				: sprintf( __( 'W katalogu serwisu leżą pliki, którym nie miejsce na serwerze WWW: %s (obecnie niedostępne z internetu, ale zmiana konfiguracji może je odsłonić).', 'wp-bip' ), wp_bip_sec_list( $found ) ),
			array(
				__( 'Usuń te pliki menedżerem plików hostingu lub przez FTP. Kopie zapasowe trzymaj poza katalogiem strony (najlepiej poza serwerem).', 'wp-bip' ),
				__( 'Jeśli plik zawierał hasła (wp-config, .env, zrzut bazy) i był dostępny - zmień hasło do bazy danych i klucze w wp-config.php.', 'wp-bip' ),
			)
		);
	} else {
		$out[] = wp_bip_sec_item( 'sensitive_files', 10, 'ok', __( 'Pliki wrażliwe w katalogu serwisu', 'wp-bip' ), __( 'Brak kopii wp-config, zrzutów bazy, archiwów, dzienników błędów, plików phpinfo i repozytoriów.', 'wp-bip' ) );
	}

	// Ujawnianie wersji WordPressa i bibliotek.
	$exposed = array();
	foreach ( array( 'readme.html', 'license.txt', 'wp-config-sample.php' ) as $name ) {
		if ( ! is_file( ABSPATH . $name ) ) {
			continue;
		}
		$test = wp_bip_sec_get( site_url( '/' . $name ) );
		if ( ! is_wp_error( $test ) && 200 === wp_remote_retrieve_response_code( $test ) && 'wp-config-sample.php' !== $name ) {
			$exposed[] = $name;
		}
	}
	if ( is_file( WP_BIP_DIR . '/vendor/autoload.php' ) ) {
		$test = wp_bip_sec_get( WP_BIP_URI . '/vendor/autoload.php' );
		if ( ! is_wp_error( $test ) && 200 === wp_remote_retrieve_response_code( $test ) ) {
			$exposed[] = 'wp-content/themes/' . get_template() . '/vendor/';
		}
	}
	$out[] = $exposed
		? wp_bip_sec_item(
			'version_files',
			10,
			'warning',
			__( 'Pliki ujawniające wersje oprogramowania', 'wp-bip' ),
			/* translators: %s: pliki */
			sprintf( __( 'Dostępne z internetu: %s.', 'wp-bip' ), implode( ', ', $exposed ) ),
			'nginx' === $server
				? array( __( 'nginx nie czyta reguł z .htaccess, które zapisuje motyw - dodaj blokadę do konfiguracji serwera.', 'wp-bip' ) )
				: array( __( 'Otwórz <strong>Ustawienia → Bezpośrednie odnośniki</strong> i kliknij „Zapisz zmiany” - WordPress zapisze reguły motywu do .htaccess. Jeśli plik .htaccess nie jest zapisywalny, dopisz regułę ręcznie.', 'wp-bip' ) ),
			array(
				'htaccess' => 'RewriteRule ^(readme\.html|license\.txt|wp-config-sample\.php)$ - [F,L]',
				'nginx'    => "location ~* ^/(readme\\.html|license\\.txt|wp-config-sample\\.php)$ {\n\tdeny all;\n}\nlocation ~* /wp-content/themes/[^/]+/vendor/ {\n\tdeny all;\n}",
			)
		)
		: wp_bip_sec_item( 'version_files', 10, 'ok', __( 'Pliki ujawniające wersje oprogramowania', 'wp-bip' ), __( 'readme.html, license.txt i biblioteki motywu (vendor) są niedostępne z internetu.', 'wp-bip' ) );

	$out[] = wp_bip_mail_dns_check();

	return $out;
}

/**
 * Pełne sprawdzenie z zewnątrz: zapis wyniku i podsumowania.
 */
function wp_bip_sec_run_scan(): array {
	if ( function_exists( 'wp_version_check' ) ) {
		$known = get_option( 'wp_bip_aktualizacja' );
		if ( function_exists( 'wp_bip_update_enabled' ) && wp_bip_update_enabled() && (int) ( $known['checked'] ?? 0 ) < time() - DAY_IN_SECONDS ) {
			delete_site_transient( 'update_themes' ); // Ostatnie sprawdzenie na bip.com.pl się nie udało - nie czekaj 12 godzin.
		}
		wp_version_check();
		wp_update_plugins();
		wp_update_themes();
	}
	$scan = wp_bip_sec_rescan();
	wp_bip_sec_results();
	return $scan;
}

/**
 * Same sprawdzenia z zewnątrz, bez pytania o aktualizacje (także po naprawie, inc/bip/naprawy.php).
 */
function wp_bip_sec_rescan(): array {
	$scan = array(
		'time'   => time(),
		'checks' => wp_bip_sec_remote_checks(),
	);
	update_option( WP_BIP_SCAN_OPTION, $scan, false );
	return $scan;
}

/**
 * Wszystkie wyniki (lokalne na bieżąco + ostatnie sprawdzenie z zewnątrz). Aktualizuje licznik do plakietki.
 *
 * @return array{time:int,checks:array[]}
 */
function wp_bip_sec_results(): array {
	$scan = get_option( WP_BIP_SCAN_OPTION );
	if ( ! is_array( $scan ) || empty( $scan['time'] ) ) {
		return wp_bip_sec_run_scan();
	}
	$checks = array_merge( wp_bip_sec_local_checks(), (array) $scan['checks'] );
	$counts = array_count_values( wp_list_pluck( $checks, 'status' ) );
	update_option(
		'wp_bip_security_summary',
		array(
			'critical' => (int) ( $counts['critical'] ?? 0 ),
			'warning'  => (int) ( $counts['warning'] ?? 0 ),
		),
		false
	);
	return array(
		'time'   => (int) $scan['time'],
		'checks' => $checks,
	);
}

/*
 * Codzienne sprawdzenie (wp-cron) - plakietka w menu pokazuje aktualny stan także bez otwierania ekranu.
 */
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'wp_bip_security_scan' ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'wp_bip_security_scan' );
		}
	}
);
add_action( 'wp_bip_security_scan', 'wp_bip_sec_run_scan' );
add_action( 'wp_bip_security_scan', 'wp_bip_sec_notify', 20 );

/**
 * Powiadomienie e-mail o nowych problemach (po codziennym sprawdzeniu, najwyżej raz na dobę). Ustawienia:
 * BIP → Ustawienia poczty e-mail. Problem jest „nowy”, jeśli nie było o nim powiadomienia albo ostrzeżenie
 * stało się krytyczne; naprawiony i ponownie wykryty problem powiadamia znowu.
 */
function wp_bip_sec_notify(): void {
	$s = wp_bip_mail_settings();
	if ( ! $s['powiadomienia'] ) {
		return;
	}
	$levels  = $s['powiadomienia_ostrzezenia'] ? array( 'critical', 'warning' ) : array( 'critical' );
	$current = array();
	foreach ( wp_bip_sec_results()['checks'] as $check ) {
		if ( in_array( $check['status'], $levels, true ) ) {
			$current[ $check['id'] ] = $check;
		}
	}
	$sent  = (array) get_option( 'wp_bip_sec_powiadomienia', array() ); // [ 'time' => int, 'ids' => [ id => status ] ]
	$known = (array) ( $sent['ids'] ?? array() );
	$new   = array_filter( $current, fn ( $c ) => ! isset( $known[ $c['id'] ] ) || ( 'critical' === $c['status'] && 'critical' !== $known[ $c['id'] ] ) );
	$ids   = array_map( fn ( $c ) => $c['status'], $current );
	if ( ! $new ) {
		update_option( 'wp_bip_sec_powiadomienia', array( 'time' => (int) ( $sent['time'] ?? 0 ), 'ids' => $ids ), false );
		return;
	}
	if ( (int) ( $sent['time'] ?? 0 ) > time() - 20 * HOUR_IN_SECONDS ) {
		return; // Nowe problemy trafią do następnego powiadomienia.
	}
	$statuses = wp_bip_sec_statuses();
	usort( $new, fn ( $a, $b ) => ( 'critical' === $b['status'] ) <=> ( 'critical' === $a['status'] ) );
	$lines = array();
	foreach ( $new as $check ) {
		$lines[] = '• [' . $statuses[ $check['status'] ][0] . '] ' . $check['title'] . "\n  " . $check['details'];
	}
	$counts = array_count_values( array_map( fn ( $c ) => $c['status'], $current ) );
	$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$body   = sprintf(
		/* translators: 1: adres serwisu, 2: lista problemów, 3: liczba krytycznych, 4: liczba ostrzeżeń, 5: adres ekranu */
		__( "Diagnostyka bezpieczeństwa serwisu %1\$s wykryła nowe problemy:\n\n%2\$s\n\nŁącznie w serwisie: krytyczne - %3\$d, ostrzeżenia - %4\$d.\nInstrukcje naprawy: %5\$s\n\n--\nWiadomość wysłana automatycznie (najwyżej raz na dobę, tylko o nowych problemach). Powiadomienia zmienisz w: BIP → Ustawienia poczty e-mail.", 'wp-bip' ),
		home_url( '/' ),
		implode( "\n\n", $lines ),
		(int) ( $counts['critical'] ?? 0 ),
		(int) ( $counts['warning'] ?? 0 ),
		admin_url( 'admin.php?page=wp-bip-bezpieczenstwo' )
	);
	$to = '' !== $s['powiadomienia_adres'] ? $s['powiadomienia_adres'] : (string) get_option( 'admin_email' );
	/* translators: 1: nazwa serwisu, 2: liczba */
	if ( wp_mail( $to, sprintf( __( '[%1$s] Bezpieczeństwo BIP: nowe problemy (%2$d)', 'wp-bip' ), $site, count( $new ) ), $body ) ) {
		update_option( 'wp_bip_sec_powiadomienia', array( 'time' => time(), 'ids' => $ids ), false );
		do_action( 'wp_bip_security_notice_sent', count( $new ) );
	}
}

/*
 * Ekran: BIP → Bezpieczeństwo (z plakietką liczby problemów krytycznych przy menu).
 */
add_action(
	'admin_menu',
	function () {
		$critical = (int) ( get_option( 'wp_bip_security_summary' )['critical'] ?? 0 );
		$badge    = $critical
			/* translators: %d: liczba */
			? ' <span class="awaiting-mod count-' . $critical . '"><span class="pending-count" aria-hidden="true">' . $critical . '</span><span class="screen-reader-text">' . esc_html( sprintf( _n( '%d problem krytyczny', 'problemy krytyczne: %d', $critical, 'wp-bip' ), $critical ) ) . '</span></span>'
			: '';
		$hook     = add_submenu_page( 'wp-bip', __( 'Bezpieczeństwo BIP', 'wp-bip' ), __( 'Bezpieczeństwo', 'wp-bip' ) . $badge, 'manage_options', 'wp-bip-bezpieczenstwo', 'wp_bip_sec_page' );
		if ( $hook ) {
			add_action( 'load-' . $hook, 'wp_bip_sec_handle' );
		}
		// Ta sama plakietka przy głównej pozycji „BIP” (widoczna przy zwiniętym menu).
		global $menu;
		foreach ( (array) $menu as $i => $item ) {
			if ( 'wp-bip' === ( $item[2] ?? '' ) && $badge ) {
				$menu[ $i ][0] .= $badge; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			}
		}
	},
	20
);

function wp_bip_sec_handle(): void {
	wp_bip_fix_handle();
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['wp_bip_sec_scan'] ) ) {
		check_admin_referer( 'wp_bip_sec_scan' );
		wp_bip_sec_run_scan();
		wp_safe_redirect( add_query_arg( array( 'page' => 'wp-bip-bezpieczenstwo', 'sprawdzono' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}
	$scan = get_option( WP_BIP_SCAN_OPTION );
	if ( ! is_array( $scan ) || (int) ( $scan['time'] ?? 0 ) < time() - DAY_IN_SECONDS ) {
		wp_bip_sec_run_scan();
	}
}

/**
 * Kroki naprawy i przykłady konfiguracji jednego sprawdzenia.
 */
function wp_bip_sec_fix_html( array $check ): string {
	$allowed = array(
		'code'   => array(),
		'strong' => array(),
		'em'     => array(),
		'a'      => array( 'href' => true ),
	);
	$html    = '';
	if ( $check['fix'] ) {
		$html .= '<ol>';
		foreach ( $check['fix'] as $step ) {
			$html .= '<li>' . wp_kses( $step, $allowed ) . '</li>';
		}
		$html .= '</ol>';
	}
	$labels = array(
		'htaccess'  => __( 'Apache / LiteSpeed (.htaccess)', 'wp-bip' ),
		'apache'    => __( 'Apache (konfiguracja serwera)', 'wp-bip' ),
		'nginx'     => __( 'nginx (konfiguracja serwera)', 'wp-bip' ),
		'php'       => __( 'PHP (php.ini lub .user.ini)', 'wp-bip' ),
		'wp-config' => __( 'wp-config.php (przed wierszem „That’s all, stop editing!”)', 'wp-bip' ),
		'cron'      => __( 'Cron systemowy (panel hostingu → Zadania cron)', 'wp-bip' ),
		'shell'     => __( 'Konsola serwera (SSH) lub panel bazy danych', 'wp-bip' ),
		'dns'       => __( 'Strefa DNS domeny (panel rejestratora lub hostingu)', 'wp-bip' ),
	);
	$server = wp_bip_sec_server();
	foreach ( $check['snippets'] as $type => $code ) {
		// Przykłady dla innych serwerów WWW niż wykryty są pomijane (gdy serwer nierozpoznany - pokazujemy wszystkie).
		if ( '' !== $server && ( ( 'nginx' === $type && 'nginx' !== $server ) || ( in_array( $type, array( 'htaccess', 'apache' ), true ) && 'nginx' === $server ) || ( 'apache' === $type && 'litespeed' === $server ) ) ) {
			continue;
		}
		$html .= '<p class="wp-bip-sec-snippet-label">' . esc_html( $labels[ $type ] ?? $type ) . '</p><pre class="wp-bip-sec-snippet" tabindex="0"><code>' . esc_html( $code ) . '</code></pre>';
	}
	return $html;
}

function wp_bip_sec_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$results  = wp_bip_sec_results();
	$statuses = wp_bip_sec_statuses();
	$rank     = array_flip( array_keys( $statuses ) );
	$by_vec   = array();
	foreach ( $results['checks'] as $check ) {
		$by_vec[ $check['vector'] ][] = $check;
	}
	$counts = array_count_values( wp_list_pluck( $results['checks'], 'status' ) );
	$issues = array_filter( $results['checks'], fn ( $c ) => in_array( $c['status'], array( 'critical', 'warning' ), true ) );
	usort( $issues, fn ( $a, $b ) => $rank[ $a['status'] ] <=> $rank[ $b['status'] ] ?: $a['vector'] <=> $b['vector'] );
	?>
	<div class="wrap wp-bip-sec">
		<h1><?php esc_html_e( 'Bezpieczeństwo BIP', 'wp-bip' ); ?></h1>
		<?php if ( isset( $_GET['sprawdzono'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-success is-dismissible" role="status"><p><?php esc_html_e( 'Sprawdzenie zakończone.', 'wp-bip' ); ?></p></div>
		<?php endif; ?>
		<?php wp_bip_fix_notice(); ?>
		<p class="wp-bip-sec-intro"><?php esc_html_e( 'Diagnostyka sprawdza serwis i serwer (hosting) pod kątem 10 najczęstszych wektorów ataku na WordPress według raportów Wordfence i Patchstack. Czerwone pozycje wymagają pilnej naprawy, pomarańczowe - naprawy w najbliższym czasie. Część problemów naprawi przycisk przy ich opisie. Do pozostałych jest instrukcja - niektóre zmiany robi się w panelu hostingu albo prosi o nie hosting.', 'wp-bip' ); ?></p>

		<ul class="wp-bip-sec-summary">
			<?php foreach ( $statuses as $key => [ $label, $icon ] ) : ?>
				<?php
				if ( empty( $counts[ $key ] ) && in_array( $key, array( 'unknown', 'info' ), true ) ) {
					continue;
				}
				?>
				<li class="wp-bip-sec-tile wp-bip-sec-tile--<?php echo esc_attr( $key ); ?>">
					<span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
					<strong><?php echo esc_html( number_format_i18n( (int) ( $counts[ $key ] ?? 0 ) ) ); ?></strong>
					<span><?php echo esc_html( $label ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>

		<form method="post" class="wp-bip-sec-meta">
			<p>
				<?php
				/* translators: 1: data i godzina, 2: serwer WWW, 3: wersja PHP */
				echo esc_html( sprintf( __( 'Sprawdzenie z zewnątrz: %1$s (automatycznie raz na dobę). Serwer WWW: %2$s, PHP %3$s.', 'wp-bip' ), wp_date( 'j F Y, H:i', $results['time'] ), wp_bip_sec_server_name(), PHP_VERSION ) );
				?>
			</p>
			<?php wp_nonce_field( 'wp_bip_sec_scan' ); ?>
			<?php submit_button( __( 'Sprawdź ponownie', 'wp-bip' ), 'secondary', 'wp_bip_sec_scan', false ); ?>
		</form>
		<?php /* Klasy statusów: wp-bip-sec-check--critical, --warning, --unknown, --info, --ok; wp-bip-sec-badge--… */ ?>

		<?php if ( $issues ) : ?>
			<section class="wp-bip-sec-todo" aria-labelledby="wp-bip-sec-todo-h">
				<h2 id="wp-bip-sec-todo-h"><?php esc_html_e( 'Do naprawy', 'wp-bip' ); ?></h2>
				<?php wp_bip_fix_all_form( $issues ); ?>
				<ol>
					<?php foreach ( $issues as $check ) : ?>
						<li>
							<span class="wp-bip-sec-badge wp-bip-sec-badge--<?php echo esc_attr( $check['status'] ); ?>"><?php echo esc_html( $statuses[ $check['status'] ][0] ); ?></span>
							<a href="#wp-bip-sec-<?php echo esc_attr( $check['id'] ); ?>"><?php echo esc_html( $check['title'] ); ?></a>
							<?php if ( wp_bip_fix_for( $check ) ) : ?>
								<span class="wp-bip-sec-fixable"><?php esc_html_e( '- jest przycisk naprawy', 'wp-bip' ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
			</section>
		<?php else : ?>
			<p class="wp-bip-sec-allgood"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Nie wykryto problemów. Diagnostyka automatyczna nie zastępuje okresowego audytu bezpieczeństwa - sprawdź też pozycje „Do sprawdzenia”.', 'wp-bip' ); ?></p>
		<?php endif; ?>

		<?php foreach ( wp_bip_sec_vectors() as $num => [ $title, $desc ] ) : ?>
			<?php
			$checks = $by_vec[ $num ] ?? array();
			if ( ! $checks ) {
				continue;
			}
			usort( $checks, fn ( $a, $b ) => $rank[ $a['status'] ] <=> $rank[ $b['status'] ] );
			$worst = $checks[0]['status'];
			?>
			<section class="wp-bip-sec-vector" aria-labelledby="wp-bip-sec-v<?php echo esc_attr( (string) $num ); ?>">
				<h2 id="wp-bip-sec-v<?php echo esc_attr( (string) $num ); ?>">
					<?php echo esc_html( $num . '. ' . $title ); ?>
					<span class="wp-bip-sec-badge wp-bip-sec-badge--<?php echo esc_attr( $worst ); ?>"><?php echo esc_html( $statuses[ $worst ][0] ); ?></span>
				</h2>
				<p class="wp-bip-sec-desc"><?php echo esc_html( $desc ); ?></p>
				<ul class="wp-bip-sec-checks">
					<?php foreach ( $checks as $check ) : ?>
						<li class="wp-bip-sec-check wp-bip-sec-check--<?php echo esc_attr( $check['status'] ); ?>" id="wp-bip-sec-<?php echo esc_attr( $check['id'] ); ?>" tabindex="-1">
							<h3>
								<span class="wp-bip-sec-badge wp-bip-sec-badge--<?php echo esc_attr( $check['status'] ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $statuses[ $check['status'] ][1] ); ?>" aria-hidden="true"></span> <?php echo esc_html( $statuses[ $check['status'] ][0] ); ?><span class="screen-reader-text">:</span></span>
								<?php echo esc_html( $check['title'] ); ?>
							</h3>
							<p><?php echo esc_html( $check['details'] ); ?></p>
							<?php wp_bip_fix_button( $check ); ?>
							<?php if ( $check['fix'] || $check['snippets'] ) : ?>
								<details class="wp-bip-sec-fix" <?php echo 'ok' !== $check['status'] && ! wp_bip_fix_for( $check ) ? 'open' : ''; ?>>
									<summary><?php echo 'ok' === $check['status'] ? esc_html__( 'Wskazówki', 'wp-bip' ) : ( wp_bip_fix_for( $check ) ? esc_html__( 'Jak naprawić ręcznie', 'wp-bip' ) : esc_html__( 'Jak naprawić', 'wp-bip' ) ); ?></summary>
									<?php echo wp_bip_sec_fix_html( $check ); // phpcs:ignore WordPress.Security.EscapeOutput -- wp_kses / esc_html w funkcji. ?>
								</details>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>
	</div>
	<?php
}

/*
 * Kokpit: komunikat o problemach krytycznych (dla administratorów).
 */
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || 'dashboard' !== $screen->id || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$summary = (array) get_option( 'wp_bip_security_summary' );
		if ( empty( $summary['critical'] ) ) {
			return;
		}
		/* translators: %d: liczba */
		echo '<div class="notice notice-error"><p><strong>' . esc_html( sprintf( _n( 'Diagnostyka bezpieczeństwa BIP: %d problem krytyczny.', 'Diagnostyka bezpieczeństwa BIP: problemy krytyczne - %d.', (int) $summary['critical'], 'wp-bip' ), (int) $summary['critical'] ) ) . '</strong> <a href="' . esc_url( admin_url( 'admin.php?page=wp-bip-bezpieczenstwo' ) ) . '">' . esc_html__( 'Zobacz, co naprawić', 'wp-bip' ) . '</a></p></div>';
	}
);
