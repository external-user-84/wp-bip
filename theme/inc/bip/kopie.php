<?php
/**
 * Codzienna kopia bazy danych - uzupełnienie kopii hostingu (rozporządzenie w sprawie BIP, § 18: kopia co najmniej
 * raz na dobę). Odrębny nośnik nadal zapewnia hosting; ta kopia pozwala szybko cofnąć np. przypadkowe usunięcie
 * albo zniszczenie treści przez przejęte konto, także gdy hosting odtwarza kopie dopiero na zgłoszenie.
 *
 * - Zrzut SQL (gzip) tabel serwisu (prefiks $wpdb->prefix) w czystym PHP - bez mysqldump i exec(), więc działa też
 *   na hostingu z wyłączonymi funkcjami powłoki. Spójny stan (transakcja z migawką InnoDB), wiersze czytane partiami
 *   po kluczu głównym - bez ładowania tabel do pamięci i bez spowolnienia na dużych tabelach.
 * - Katalog poza WWW: wp_bip_private_dir() + /kopie-bazy (0700). Zostaje WP_BIP_BACKUP_KEEP najnowszych plików
 *   (domyślnie 7, stała w wp-config.php).
 * - WP-Cron codziennie ok. 2:30 czasu serwisu; ustawienie „kopia_bazy” w BIP → Ustawienia. Stan w opcji
 *   wp_bip_kopia - widoczny w diagnostyce (BIP → Bezpieczeństwo, „Kopie zapasowe”), błąd trafia do dziennika.
 *   Ręcznie: wp eval 'print_r( wp_bip_backup_run() );'.
 * - Odtworzenie: wp db import <(gunzip -c plik.sql.gz) albo gunzip -c plik.sql.gz | mysql nazwa_bazy.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

const WP_BIP_BACKUP_OPTION = 'wp_bip_kopia';

function wp_bip_backup_dir(): string {
	$base = wp_bip_private_dir();
	return '' !== $base ? $base . '/kopie-bazy' : '';
}

function wp_bip_backup_keep(): int {
	return max( 1, defined( 'WP_BIP_BACKUP_KEEP' ) ? (int) WP_BIP_BACKUP_KEEP : 7 );
}

/**
 * Wykonanie kopii. Zwraca stan zapisany w opcji: time, file, size, tables, seconds albo error.
 */
function wp_bip_backup_run(): array {
	global $wpdb;
	$dir = wp_bip_backup_dir();
	if ( '' === $dir || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) ) {
		return wp_bip_backup_state( array( 'error' => __( 'Brak katalogu na kopie poza katalogiem publicznym serwisu (stała WP_BIP_PRIVATE_DIR).', 'wp-bip' ) ) );
	}
	// Blokada przed dwiema kopiami naraz (np. cron uruchomiony z dwóch wizyt jednocześnie).
	if ( ! add_option( 'wp_bip_kopia_blokada', time(), '', false ) ) {
		if ( time() - (int) get_option( 'wp_bip_kopia_blokada' ) < HOUR_IN_SECONDS ) {
			return (array) get_option( WP_BIP_BACKUP_OPTION, array() );
		}
		update_option( 'wp_bip_kopia_blokada', time(), false );
	}
	@chmod( $dir, 0700 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 900 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
	$start = microtime( true );
	if ( ! function_exists( 'gzopen' ) ) {
		delete_option( 'wp_bip_kopia_blokada' );
		return wp_bip_backup_state( array( 'error' => __( 'Serwer nie ma rozszerzenia PHP zlib - kopia bazy nie może zostać spakowana.', 'wp-bip' ) ) );
	}
	// Losowy człon w nazwie - adresu kopii nie da się odgadnąć nawet, gdyby katalog był dostępny z sieci.
	$file  = $dir . '/baza-' . wp_date( 'Ymd-His' ) . '-' . wp_generate_password( 12, false ) . '.sql.gz';
	$gz    = gzopen( $file . '.tmp', 'wb6' );
	if ( ! $gz ) {
		delete_option( 'wp_bip_kopia_blokada' );
		return wp_bip_backup_state( array( 'error' => __( 'Nie można zapisać pliku kopii.', 'wp-bip' ) ) );
	}

	$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
	// Bez dodawania %-znaczników WordPressa (wpdb::_real_escape) - psułyby treści zawierające „%”.
	$quote = fn ( $value ) => null === $value ? 'NULL' : "'" . $wpdb->remove_placeholder_escape( $wpdb->_real_escape( (string) $value ) ) . "'";
	gzwrite( $gz, '-- Kopia bazy ' . DB_NAME . ' (' . home_url() . '), ' . wp_date( 'Y-m-d H:i:s' ) . "\n-- WP BIP " . WP_BIP_VERSION . "\nSET NAMES " . $wpdb->charset . ";\nSET FOREIGN_KEY_CHECKS=0;\n\n" );
	$wpdb->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows_total = 0;
	foreach ( $tables as $table ) {
		$create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N ); // phpcs:ignore WordPress.DB
		if ( empty( $create[1] ) || ! str_starts_with( $create[1], 'CREATE TABLE' ) ) {
			continue; // Widoki i tabele, których nie da się odczytać.
		}
		gzwrite( $gz, "DROP TABLE IF EXISTS `{$table}`;\n" . $create[1] . ";\n" );
		$keys = $wpdb->get_col( "SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'", 4 ); // phpcs:ignore WordPress.DB
		$pk   = 1 === count( $keys ) ? $keys[0] : '';
		$last = null;
		for ( $offset = 0; ; $offset += 1000 ) {
			if ( '' !== $pk ) {
				// Partie po kluczu głównym - każda tak samo szybka, bez przewijania wcześniejszych wierszy (LIMIT offset).
				$where = null === $last ? '' : " WHERE `{$pk}` > " . $quote( $last );
				$rows  = $wpdb->get_results( "SELECT * FROM `{$table}`{$where} ORDER BY `{$pk}` LIMIT 1000", ARRAY_A ); // phpcs:ignore WordPress.DB
			} else {
				$rows = $wpdb->get_results( "SELECT * FROM `{$table}` LIMIT {$offset}, 1000", ARRAY_A ); // phpcs:ignore WordPress.DB
			}
			if ( ! $rows ) {
				break;
			}
			$values = array();
			foreach ( $rows as $row ) {
				$values[] = '(' . implode( ',', array_map( $quote, $row ) ) . ')';
			}
			gzwrite( $gz, "INSERT INTO `{$table}` VALUES\n" . implode( ",\n", $values ) . ";\n" );
			$rows_total += count( $rows );
			$last        = '' !== $pk ? end( $rows )[ $pk ] : null;
		}
		gzwrite( $gz, "\n" );
	}
	$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	gzwrite( $gz, "SET FOREIGN_KEY_CHECKS=1;\n-- Koniec kopii\n" );
	gzclose( $gz );
	rename( $file . '.tmp', $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	@chmod( $file, 0600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

	// Rotacja: zostaje wp_bip_backup_keep() najnowszych kopii; resztki przerwanych zapisów (.tmp) też znikają.
	$all = glob( $dir . '/baza-*.sql.gz' ) ?: array();
	rsort( $all );
	foreach ( array_merge( array_slice( $all, wp_bip_backup_keep() ), glob( $dir . '/*.tmp' ) ?: array() ) as $old ) {
		wp_delete_file( $old );
	}
	delete_option( 'wp_bip_kopia_blokada' );
	$state = wp_bip_backup_state(
		array(
			'file'    => basename( $file ),
			'size'    => (int) filesize( $file ),
			'tables'  => count( $tables ),
			'rows'    => $rows_total,
			'count'   => min( count( $all ), wp_bip_backup_keep() ),
			'seconds' => round( microtime( true ) - $start, 1 ),
		)
	);
	do_action( 'wp_bip_backup_done', $state );
	return $state;
}

function wp_bip_backup_state( array $state ): array {
	$state['time'] = time();
	update_option( WP_BIP_BACKUP_OPTION, $state, false );
	if ( ! empty( $state['error'] ) ) {
		do_action( 'wp_bip_backup_failed', $state['error'] );
	}
	return $state;
}

add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'wp_bip_backup' ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'tomorrow 02:30', wp_timezone() ) )->getTimestamp(), 'daily', 'wp_bip_backup' );
		}
	}
);
add_action(
	'wp_bip_backup',
	function () {
		if ( wp_bip_option( 'kopia_bazy' ) ) {
			wp_bip_backup_run();
		}
	}
);

/**
 * Pozycja diagnostyki „Kopie zapasowe” (wektor 10).
 */
function wp_bip_backup_check(): array {
	$title   = __( 'Kopie zapasowe', 'wp-bip' );
	$law     = __( 'Rozporządzenie w sprawie BIP (§ 18) wymaga kopii bezpieczeństwa sporządzanych co najmniej raz dziennie i przechowywanych na odrębnym nośniku - to zapewnia hosting; motyw dodatkowo codziennie kopiuje bazę danych na serwerze.', 'wp-bip' );
	$hosting = __( 'Potwierdź u hostingu: codzienne kopie plików i bazy, przechowywane poza serwerem serwisu, przez co najmniej 30 dni. Raz na kwartał przetestuj odtworzenie kopii (np. na osobnej domenie testowej).', 'wp-bip' );
	if ( ! wp_bip_option( 'kopia_bazy' ) ) {
		return wp_bip_sec_item( 'backups', 10, 'info', $title, __( 'Codzienna kopia bazy wykonywana przez motyw jest wyłączona (BIP → Ustawienia).', 'wp-bip' ) . ' ' . $law, array( $hosting ) );
	}
	if ( '' === wp_bip_backup_dir() ) {
		return wp_bip_sec_item(
			'backups',
			10,
			'warning',
			$title,
			__( 'Codzienna kopia bazy nie działa: katalog nad instalacją WordPressa jest niedostępny do zapisu albo leży w katalogu publicznym serwisu (kopia byłaby do pobrania z internetu).', 'wp-bip' ),
			array( __( 'Wskaż w <code>wp-config.php</code> katalog poza katalogiem publicznym (public_html), z prawem zapisu dla PHP.', 'wp-bip' ), $hosting ),
			array( 'wp-config' => "define( 'WP_BIP_PRIVATE_DIR', '/home/konto/prywatne/bip' );" )
		);
	}
	$state = (array) get_option( WP_BIP_BACKUP_OPTION, array() );
	if ( ! empty( $state['error'] ) ) {
		/* translators: 1: data, 2: błąd */
		return wp_bip_sec_item( 'backups', 10, 'warning', $title, sprintf( __( 'Ostatnia próba kopii bazy (%1$s) nie powiodła się: %2$s', 'wp-bip' ), wp_bip_date( (int) $state['time'], true ), $state['error'] ), array( $hosting ) );
	}
	if ( empty( $state['file'] ) ) {
		return wp_bip_sec_item( 'backups', 10, 'info', $title, __( 'Pierwsza kopia bazy zostanie wykonana najbliższej nocy.', 'wp-bip' ) . ' ' . $law, array( $hosting ) );
	}
	$text = sprintf(
		/* translators: 1: data, 2: rozmiar, 3: liczba kopii, 4: katalog */
		__( 'Ostatnia kopia bazy: %1$s (%2$s), przechowywanych kopii: %3$d, katalog: %4$s.', 'wp-bip' ),
		wp_bip_date( (int) $state['time'], true ),
		size_format( (int) $state['size'] ),
		(int) $state['count'],
		wp_bip_backup_dir()
	);
	return time() - (int) $state['time'] > 2 * DAY_IN_SECONDS
		? wp_bip_sec_item( 'backups', 10, 'warning', $title, $text . ' ' . __( 'Kopia jest starsza niż 2 dni - zadania cron nie uruchamiają się (sprawdź pozycję „WP-Cron”).', 'wp-bip' ), array( $hosting ) )
		: wp_bip_sec_item( 'backups', 10, 'ok', $title, $text . ' ' . $law, array( $hosting ) );
}
