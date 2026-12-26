<?php
/**
 * BIP → Błędy 404 i przekierowania: adresy, pod którymi odwiedzający nie znaleźli treści (najczęściej stare linki
 * po przeniesieniu BIP z innego systemu – z katalogu bip.gov.pl, strony podmiotu, wyszukiwarek), i przekierowania
 * 301 ze starych adresów na nowe.
 *
 * - Dziennik w jednej opcji (bez własnej tabeli), najwyżej WP_BIP_404_MAX adresów – przy przepełnieniu wypadają
 *   najdawniej widziane. Bez danych osobowych (bez IP i User-Agenta); odsyłacz tylko spoza serwisu.
 * - Pomijane: zalogowani, żądania inne niż GET, typowe skany botów (wp-admin, .php, .env…). Ten sam adres jest
 *   zapisywany najwyżej raz na minutę – zalew żądań pod jeden adres nie obciąża bazy.
 * - Przekierowanie działa tylko wtedy, gdy pod starym adresem nic nie ma (404) – nie zasłoni istniejącej treści.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

const WP_BIP_404_OPTION      = 'wp_bip_404';
const WP_BIP_REDIRECT_OPTION = 'wp_bip_przekierowania';
const WP_BIP_404_MAX         = 300;

/**
 * Adres żądania w postaci klucza: ścieżka (bez katalogu instalacji) i ewentualne parametry.
 */
function wp_bip_404_request_key(): string {
	$uri   = (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
	return mb_substr( wp_bip_404_normalize( $path . ( '' !== $query ? '?' . $query : '' ) ), 0, 300 );
}

/**
 * Ujednolicenie adresu: bez domeny, z ukośnikiem na początku, bez ukośnika na końcu ścieżki, polskie znaki odkodowane.
 */
function wp_bip_404_normalize( string $url ): string {
	$url  = trim( $url );
	$home = untrailingslashit( home_url() );
	if ( str_starts_with( $url, $home ) ) {
		$url = substr( $url, strlen( $home ) );
	} elseif ( preg_match( '#^https?://[^/]+(.*)$#i', $url, $m ) ) {
		$url = $m[1];
	}
	[ $path, $query ] = array_pad( explode( '?', $url, 2 ), 2, '' );
	$path = '/' . trim( rawurldecode( $path ), '/' );
	// Serwis w podkatalogu (np. example.pl/bip/) – adresy bez tego katalogu, tak jak wpisuje je redakcja.
	$base = untrailingslashit( (string) wp_parse_url( $home, PHP_URL_PATH ) );
	if ( '' !== $base && ( $path === $base || str_starts_with( $path, $base . '/' ) ) ) {
		$path = '/' . ltrim( substr( $path, strlen( $base ) ), '/' );
	}
	return $path . ( '' !== $query ? '?' . $query : '' );
}

/*
 * Przekierowania ze starych adresów – przed zgadywaniem adresów przez WordPressa (redirect_canonical).
 */
add_action(
	'template_redirect',
	function () {
		if ( ! is_404() ) {
			return;
		}
		$redirects = (array) get_option( WP_BIP_REDIRECT_OPTION, array() );
		if ( ! $redirects ) {
			return;
		}
		$key    = wp_bip_404_request_key();
		$target = $redirects[ $key ] ?? $redirects[ strtok( $key, '?' ) ] ?? '';
		if ( '' !== $target ) {
			wp_redirect( $target, 301, 'WP BIP' ); // phpcs:ignore WordPress.Security.SafeRedirect -- cel wpisuje administrator (także inne serwisy, np. archiwum BIP).
			exit;
		}
	},
	1
);

/*
 * Zapis do dziennika – po wszystkich przekierowaniach WordPressa (wtedy 404 jest ostateczne).
 */
add_action(
	'template_redirect',
	function () {
		if ( ! is_404() || is_user_logged_in() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		$key   = wp_bip_404_request_key();
		$path  = (string) strtok( $key, '?' );
		$query = (string) substr( $key, strlen( $path ) + 1 );
		// Zapytanie zostaje tylko krótkie (stare systemy BIP: ?id=123, ?option=…&id=…) – losowe długie
		// zapytania nie tworzą nowych wpisów.
		if ( '' !== $query && ( strlen( $query ) > 60 || substr_count( $query, '&' ) > 2 ) ) {
			$key = $path;
		}
		// Skany botów szukających podatności – nie są starymi linkami serwisu.
		if ( '/' === $path || preg_match( '#(\.(php\d?|env|ini|sql|bak|old|log|git|ya?ml|aspx?|cgi|jsp)$|/wp-(admin|includes|content/plugins)/|/xmlrpc|/\.well-known/|/cgi-bin/|/vendor/|/\.)#i', $path ) ) {
			return;
		}
		$log = (array) get_option( WP_BIP_404_OPTION, array() );
		$new = ! isset( $log[ $key ] );
		$row = $log[ $key ] ?? array( 'n' => 0, 'first' => time(), 'last' => 0 );
		if ( time() - (int) $row['last'] < MINUTE_IN_SECONDS ) {
			return;
		}
		// Nowe adresy: najwyżej jeden zapis na 5 sekund i 60 na godzinę z jednej puli adresów (zalew losowymi
		// adresami nie obciąża bazy i nie wypycha prawdziwych starych linków).
		if ( $new && ( wp_bip_counter_incr( '404_new|' . intdiv( time(), 5 ), 10 ) > 1 || wp_bip_counter_incr( '404_ip|' . wp_bip_client_ip_bucket(), HOUR_IN_SECONDS ) > 60 ) ) {
			return;
		}
		$row['n']    = (int) $row['n'] + 1;
		$row['last'] = time();
		$ref         = esc_url_raw( (string) wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' !== $ref && ! str_starts_with( $ref, home_url() ) ) {
			$row['ref'] = mb_substr( $ref, 0, 300 ); // Tylko odsyłacze z zewnątrz – te z serwisu widać po adresie.
		}
		if ( $new && count( $log ) >= WP_BIP_404_MAX ) {
			// Pełny dziennik: miejsce zwalniają tylko pojedyncze wejścia starsze niż 7 dni.
			$victims = array_filter( $log, fn ( $r ) => (int) $r['n'] <= 1 && (int) $r['last'] < time() - WEEK_IN_SECONDS );
			if ( ! $victims ) {
				return;
			}
			uasort( $victims, fn ( $a, $b ) => $a['last'] <=> $b['last'] );
			unset( $log[ array_key_first( $victims ) ] );
		}
		$log[ $key ] = $row;
		update_option( WP_BIP_404_OPTION, $log, false );
	},
	99
);

/**
 * Cel przekierowania z formularza: adres w serwisie (/nowy-adres) albo pełny adres http(s). Pusty, gdy niepoprawny.
 */
function wp_bip_redirect_target( string $target ): string {
	$target = trim( $target );
	if ( str_starts_with( $target, '/' ) && ! str_starts_with( $target, '//' ) ) {
		$target = home_url( $target );
	}
	return preg_match( '#^https?://#i', $target ) ? esc_url_raw( $target ) : '';
}

add_action(
	'admin_menu',
	function () {
		$hook = add_submenu_page( 'wp-bip', __( 'Błędy 404 i przekierowania', 'wp-bip' ), __( 'Błędy 404', 'wp-bip' ), 'manage_options', 'wp-bip-404', 'wp_bip_404_page' );
		if ( $hook ) {
			add_action( 'load-' . $hook, 'wp_bip_404_handle' );
		}
	},
	30
);

/**
 * Obsługa formularzy ekranu (przekierowanie, usunięcie wpisu, wyczyszczenie dziennika) – wzorzec POST → przekierowanie.
 */
function wp_bip_404_handle(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['wp_bip_404_action'] ) ) {
		return;
	}
	check_admin_referer( 'wp_bip_404' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Brak uprawnień.', 'wp-bip' ), 403 );
	}
	$action    = sanitize_key( wp_unslash( $_POST['wp_bip_404_action'] ) );
	$from      = wp_bip_404_normalize( sanitize_text_field( wp_unslash( $_POST['wp_bip_404_from'] ?? '' ) ) );
	$log       = (array) get_option( WP_BIP_404_OPTION, array() );
	$redirects = (array) get_option( WP_BIP_REDIRECT_OPTION, array() );
	$msg       = '';

	if ( 'przekieruj' === $action ) {
		$target = wp_bip_redirect_target( sanitize_text_field( wp_unslash( $_POST['wp_bip_404_to'] ?? '' ) ) );
		if ( '/' === $from || '' === $target || wp_bip_404_normalize( $target ) === $from ) {
			$msg = 'blad';
		} else {
			$redirects[ $from ] = $target;
			unset( $log[ $from ] );
			$msg = 'przekierowano';
			do_action( 'wp_bip_redirect_saved', $from, $target );
		}
	} elseif ( 'usun_przekierowanie' === $action ) {
		unset( $redirects[ $from ] );
		$msg = 'usunieto';
		do_action( 'wp_bip_redirect_deleted', $from );
	} elseif ( 'usun' === $action ) {
		unset( $log[ $from ] );
		$msg = 'usunieto';
	} elseif ( 'wyczysc' === $action ) {
		$log = array();
		$msg = 'wyczyszczono';
	}
	ksort( $redirects );
	update_option( WP_BIP_404_OPTION, $log, false );
	update_option( WP_BIP_REDIRECT_OPTION, $redirects, false );
	wp_safe_redirect( add_query_arg( 'komunikat', $msg, admin_url( 'admin.php?page=wp-bip-404' ) ) );
	exit;
}

/**
 * Przycisk formularza z akcją i adresem źródłowym.
 */
function wp_bip_404_button( string $action, string $from, string $label, string $context, string $class = 'button-link' ): void {
	?>
	<form method="post" class="wp-bip-404-inline">
		<?php wp_nonce_field( 'wp_bip_404' ); ?>
		<input type="hidden" name="wp_bip_404_action" value="<?php echo esc_attr( $action ); ?>">
		<input type="hidden" name="wp_bip_404_from" value="<?php echo esc_attr( $from ); ?>">
		<button type="submit" class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?><span class="screen-reader-text"> <?php echo esc_html( $context ); ?></span></button>
	</form>
	<?php
}

function wp_bip_404_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$log       = (array) get_option( WP_BIP_404_OPTION, array() );
	$redirects = (array) get_option( WP_BIP_REDIRECT_OPTION, array() );
	uasort( $log, fn ( $a, $b ) => $b['n'] <=> $a['n'] ?: $b['last'] <=> $a['last'] );
	$messages = array(
		'przekierowano' => array( 'success', __( 'Przekierowanie zapisane – adres zniknął z listy błędów.', 'wp-bip' ) ),
		'usunieto'      => array( 'success', __( 'Usunięto.', 'wp-bip' ) ),
		'wyczyszczono'  => array( 'success', __( 'Dziennik błędów 404 wyczyszczony.', 'wp-bip' ) ),
		'blad'          => array( 'error', __( 'Nie zapisano: podaj stary adres (inny niż strona główna) i nowy – adres w serwisie zaczynający się od „/” albo pełny adres http(s).', 'wp-bip' ) ),
	);
	$msg = sanitize_key( $_GET['komunikat'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	?>
	<div class="wrap wp-bip-404">
		<h1><?php esc_html_e( 'Błędy 404 i przekierowania', 'wp-bip' ); ?></h1>
		<?php if ( isset( $messages[ $msg ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $messages[ $msg ][0] ); ?> is-dismissible" role="<?php echo 'error' === $messages[ $msg ][0] ? 'alert' : 'status'; ?>"><p><?php echo esc_html( $messages[ $msg ][1] ); ?></p></div>
		<?php endif; ?>
		<p><?php esc_html_e( 'Adresy w serwisie, pod którymi odwiedzający (i wyszukiwarki) nie znaleźli treści – najczęstsze na górze. Po przeniesieniu BIP z innego systemu są to zwykle stare linki z katalogu bip.gov.pl, strony podmiotu albo wyszukiwarek: przekieruj je na właściwy dokument lub dział. Pomijane są wejścia zalogowanych i automatyczne skany botów.', 'wp-bip' ); ?></p>

		<h2><?php esc_html_e( 'Adresy bez treści', 'wp-bip' ); ?></h2>
		<?php if ( ! $log ) : ?>
			<p><?php esc_html_e( 'Brak zapisanych błędów 404.', 'wp-bip' ); ?></p>
		<?php else : ?>
			<table class="widefat striped wp-bip-404-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Adres', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Wejścia', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Ostatnio', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Skąd (spoza serwisu)', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Przekieruj na', 'wp-bip' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Usuwanie', 'wp-bip' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $log as $key => $row ) : ?>
						<?php $field = 'wp-bip-404-' . md5( (string) $key ); ?>
						<tr>
							<th scope="row"><code><?php echo esc_html( (string) $key ); ?></code></th>
							<td><?php echo esc_html( number_format_i18n( (int) $row['n'] ) ); ?></td>
							<td><?php echo esc_html( wp_date( 'j.m.Y H:i', (int) $row['last'] ) ); ?></td>
							<td><?php echo ! empty( $row['ref'] ) ? '<span title="' . esc_attr( $row['ref'] ) . '">' . esc_html( wp_html_excerpt( $row['ref'], 60, '…' ) ) . '</span>' : '–'; // Odsyłacz podaje odwiedzający – tylko tekst, bez linku. ?></td>
							<td>
								<form method="post" class="wp-bip-404-redirect">
									<?php wp_nonce_field( 'wp_bip_404' ); ?>
									<input type="hidden" name="wp_bip_404_action" value="przekieruj">
									<input type="hidden" name="wp_bip_404_from" value="<?php echo esc_attr( (string) $key ); ?>">
									<label class="screen-reader-text" for="<?php echo esc_attr( $field ); ?>">
										<?php
										/* translators: %s: adres */
										printf( esc_html__( 'Nowy adres dla %s', 'wp-bip' ), esc_html( (string) $key ) );
										?>
									</label>
									<input type="text" class="regular-text code" id="<?php echo esc_attr( $field ); ?>" name="wp_bip_404_to" placeholder="/nowy-adres/" spellcheck="false" autocomplete="off">
									<button type="submit" class="button"><?php esc_html_e( 'Przekieruj', 'wp-bip' ); ?></button>
								</form>
							</td>
							<td><?php wp_bip_404_button( 'usun', (string) $key, __( 'Usuń z listy', 'wp-bip' ), (string) $key ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p><?php wp_bip_404_button( 'wyczysc', '', __( 'Wyczyść cały dziennik', 'wp-bip' ), '', 'button' ); ?></p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Przekierowania', 'wp-bip' ); ?></h2>
		<p><?php esc_html_e( 'Stały adres (301) – przeglądarki i wyszukiwarki zapamiętują nowy adres. Działa tylko wtedy, gdy pod starym adresem nie ma treści.', 'wp-bip' ); ?></p>
		<form method="post" class="wp-bip-404-add">
			<?php wp_nonce_field( 'wp_bip_404' ); ?>
			<input type="hidden" name="wp_bip_404_action" value="przekieruj">
			<p>
				<label for="wp-bip-404-from"><?php esc_html_e( 'Stary adres', 'wp-bip' ); ?></label><br>
				<input type="text" class="regular-text code" id="wp-bip-404-from" name="wp_bip_404_from" placeholder="/stary-adres.html" spellcheck="false" autocomplete="off" required>
			</p>
			<p>
				<label for="wp-bip-404-to"><?php esc_html_e( 'Nowy adres', 'wp-bip' ); ?></label><br>
				<input type="text" class="regular-text code" id="wp-bip-404-to" name="wp_bip_404_to" placeholder="/nowy-adres/" spellcheck="false" autocomplete="off" required>
			</p>
			<?php submit_button( __( 'Dodaj przekierowanie', 'wp-bip' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php if ( $redirects ) : ?>
			<table class="widefat striped wp-bip-404-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Stary adres', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Nowy adres', 'wp-bip' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Usuwanie', 'wp-bip' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $redirects as $from => $to ) : ?>
						<tr>
							<th scope="row"><code><?php echo esc_html( (string) $from ); ?></code></th>
							<td><a href="<?php echo esc_url( $to ); ?>"><?php echo esc_html( $to ); ?></a></td>
							<td><?php wp_bip_404_button( 'usun_przekierowanie', (string) $from, __( 'Usuń przekierowanie', 'wp-bip' ), (string) $from ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}
