<?php
/**
 * Zabezpieczenia (§ 17 i § 19 rozporządzenia - ochrona przed nieuprawnioną zmianą informacji):
 * - wyłączony XML-RPC (zdalne publikowanie i pingbacki - w BIP zbędne),
 * - lista użytkowników REST API tylko dla zalogowanych z uprawnieniem list_users (brak enumeracji kont),
 * - wyłączona edycja plików motywów i wtyczek z panelu,
 * - nagłówki bezpieczeństwa HTTP (w tym HSTS i Content-Security-Policy na stronie),
 * - nikt nie wstawia surowego HTML/JavaScript (unfiltered_html) - przejęte konto redaktora nie posłuży do ataku XSS,
 * - wgrywać można tylko typy plików potrzebne w BIP, a w katalogu uploads nie da się uruchomić PHP,
 * - bez ujawniania wersji WordPressa (RSS, readme.html, license.txt) i bez haseł aplikacji (REST z hasłem).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'xmlrpc_enabled', '__return_false' );
// Rdzeń i tak udostępnia metody system.* - żądania do xmlrpc.php kończymy od razu (filtr pozwala to wyłączyć).
add_action(
	'init',
	function () {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && apply_filters( 'wp_bip_block_xmlrpc', true ) ) {
			status_header( 403 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'XML-RPC jest wyłączony.';
			exit;
		}
	},
	0
);
add_filter( 'xmlrpc_methods', '__return_empty_array' );
add_filter( 'pings_open', '__return_false' );
add_filter(
	'wp_headers',
	function ( array $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}
);

add_filter(
	'rest_endpoints',
	function ( array $endpoints ) {
		if ( ! current_user_can( 'list_users' ) ) {
			foreach ( array_keys( $endpoints ) as $route ) {
				// /wp/v2/users/me zostaje dla zalogowanych - edytor blokowy czyta z niego uprawnienia i preferencje.
				if ( str_starts_with( $route, '/wp/v2/users' ) && ! ( is_user_logged_in() && str_starts_with( $route, '/wp/v2/users/me' ) ) ) {
					unset( $endpoints[ $route ] );
				}
			}
		}
		return $endpoints;
	}
);

// Bez list autorów w mapach witryny WordPressa (wp-sitemap.xml).
add_filter(
	'wp_sitemaps_add_provider',
	fn ( $provider, $name ) => 'users' === $name ? false : $provider,
	10,
	2
);

add_filter(
	'map_meta_cap',
	function ( array $caps, string $cap ) {
		return in_array( $cap, array( 'edit_themes', 'edit_plugins', 'edit_files' ), true ) ? array( 'do_not_allow' ) : $caps;
	},
	10,
	2
);

/**
 * Nagłówki bezpieczeństwa wspólne dla strony, logowania i panelu.
 */
function wp_bip_security_headers(): void {
	if ( headers_sent() ) {
		return;
	}
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), browsing-topics=()' );
	header( 'Cross-Origin-Opener-Policy: same-origin' );
	if ( is_ssl() ) {
		// includeSubDomains tylko świadomie (stała WP_BIP_HSTS_SUBDOMAINS) - wymaga HTTPS na wszystkich subdomenach.
		header( 'Strict-Transport-Security: max-age=31536000' . ( defined( 'WP_BIP_HSTS_SUBDOMAINS' ) && WP_BIP_HSTS_SUBDOMAINS ? '; includeSubDomains' : '' ) );
	}
}
add_action( 'login_init', 'wp_bip_security_headers' );
add_action( 'admin_init', 'wp_bip_security_headers' );
// REST API: te same nagłówki (odpowiedzi nie przechodzą przez send_headers).
add_filter(
	'rest_post_dispatch',
	function ( $response ) {
		wp_bip_security_headers();
		return $response;
	}
);
// Wyszukiwarka: fraza najwyżej 200 znaków i 10 słów (maxlength w formularzu działa tylko w przeglądarce).
add_action(
	'pre_get_posts',
	function ( WP_Query $query ) {
		if ( ! is_admin() && $query->is_main_query() && $query->is_search() ) {
			$s = mb_substr( trim( (string) $query->get( 's' ) ), 0, 200 );
			$query->set( 's', implode( ' ', array_slice( preg_split( '/\s+/u', $s, -1, PREG_SPLIT_NO_EMPTY ) ?: array(), 0, 10 ) ) );
		}
	}
);
add_action(
	'send_headers',
	function () {
		wp_bip_security_headers();
		if ( headers_sent() ) {
			return;
		}
		// Strona nie ładuje nic z zewnątrz; obrazki z HTTPS i ramki z serwisów z listy (wp_bip_frame_hosts()) są dozwolone w treści.
		// Skrypty: tylko pliki z serwisu, jedyny skrypt w kodzie strony (tryb ciemny) - skrótem SHA-256, reguły
		// wstępnego wczytywania WordPressa - 'inline-speculation-rules'. Wstrzyknięty <script> się nie wykona.
		// 'unsafe-inline' zostaje dla zalogowanych z paskiem narzędzi (WordPress wstawia tam własne skrypty) oraz gdy
		// wtyczki wymagają skryptów w kodzie strony: stała WP_BIP_CSP_UNSAFE_INLINE w wp-config.php.
		// upgrade-insecure-requests tylko przy HTTPS - na serwisie bez certyfikatu przeglądarka nie pobrałaby CSS i JS.
		$frames  = implode( ' ', array_map( fn ( $host ) => "https://{$host} https://*.{$host}", wp_bip_frame_hosts() ) );
		$inline  = ( defined( 'WP_BIP_CSP_UNSAFE_INLINE' ) && WP_BIP_CSP_UNSAFE_INLINE ) || is_admin_bar_showing() || ! function_exists( 'wp_bip_head_script' );
		$hashes  = array( wp_bip_head_script() );
		// Reguły wstępnego wczytywania stron WordPressa (<script type="speculationrules">, WP 6.8+) - ten sam JSON co w stopce.
		if ( function_exists( 'wp_get_speculation_rules' ) ) {
			$rules = wp_get_speculation_rules();
			if ( null !== $rules ) {
				$hashes[] = "\n" . wp_json_encode( $rules, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . "\n"; // wp_print_inline_script_tag() dodaje znaki nowego wiersza
			}
		}
		$scripts = $inline ? "'self' 'unsafe-inline'" : "'self' " . implode( ' ', array_map( fn ( $code ) => "'sha256-" . base64_encode( hash( 'sha256', $code, true ) ) . "'", $hashes ) ) . " 'inline-speculation-rules'"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$csp     = (string) apply_filters(
			'wp_bip_csp',
			"default-src 'self'; script-src {$scripts}; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data:; connect-src 'self'; frame-src " . ( '' !== $frames ? $frames : "'none'" ) . "; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'" . ( is_ssl() ? '; upgrade-insecure-requests' : '' )
		);
		if ( '' !== $csp ) {
			// Zgłoszenia zablokowanych treści - inc/bip/csp.php (report-uri: starsze przeglądarki, report-to: nowsze).
			$report = wp_bip_csp_report_url();
			header( 'Reporting-Endpoints: csp="' . $report . '"' );
			header( 'Content-Security-Policy: ' . $csp . '; report-uri ' . $report . '; report-to csp' );
		}
	}
);

/*
 * Surowy HTML/JavaScript (unfiltered_html) - wyłączony dla wszystkich ról. Treść przechodzi przez filtr KSES,
 * więc skrypty, ramki z „javascript:” i zdarzenia „on…” są usuwane, a wgrywanie plików HTML/JS - niemożliwe.
 */
add_filter(
	'map_meta_cap',
	function ( array $caps, string $cap ) {
		return 'unfiltered_html' === $cap && ! apply_filters( 'wp_bip_allow_unfiltered_html', false ) ? array( 'do_not_allow' ) : $caps;
	},
	10,
	2
);

/**
 * Ramki z zewnętrznych serwisów (np. nagrania obrad, mapy) są dozwolone w treści - tylko z adresów HTTPS,
 * z bezpiecznym zestawem atrybutów (bez zdarzeń „on…”) i z serwisów z listy w ustawieniach BIP (wp_bip_frame_hosts()).
 * Ramka z innej domeny nie ma dostępu do strony BIP, ale mogłaby udawać jej część (np. formularz logowania).
 */
add_filter(
	'wp_kses_allowed_html',
	function ( array $tags, $context ) {
		if ( 'post' === $context ) {
			$tags['iframe'] = array(
				'src'             => true,
				'title'           => true,
				'width'           => true,
				'height'          => true,
				'allow'           => true,
				'allowfullscreen' => true,
				'loading'         => true,
				'referrerpolicy'  => true,
			);
		}
		return $tags;
	},
	10,
	2
);
add_filter(
	'pre_kses',
	function ( $content ) {
		// Ramka tylko z https:// - inne (http, data:, javascript:) są usuwane w całości.
		return is_string( $content ) ? preg_replace( '#<iframe\b(?![^>]*\bsrc\s*=\s*["\']https://)[^>]*>.*?</iframe>#is', '', $content ) : $content;
	}
);

/**
 * Serwery, z których treść może osadzać ramki (ustawienie „ramki”, filtr wp_bip_frame_hosts); poddomeny też.
 *
 * @return string[]
 */
function wp_bip_frame_hosts(): array {
	$hosts = preg_split( '/\s+/', (string) wp_bip_option( 'ramki' ), -1, PREG_SPLIT_NO_EMPTY );
	return array_values( array_filter( (array) apply_filters( 'wp_bip_frame_hosts', $hosts ), 'is_string' ) );
}

function wp_bip_frame_allowed( string $src ): bool {
	$host = strtolower( (string) wp_parse_url( $src, PHP_URL_HOST ) );
	if ( 'https' !== strtolower( (string) wp_parse_url( $src, PHP_URL_SCHEME ) ) || '' === $host ) {
		return false;
	}
	// google.com tylko z mapami (inne ścieżki, np. /url?q=…, przekierowują na dowolne strony).
	if ( in_array( $host, array( 'google.com', 'www.google.com' ), true ) && ! str_starts_with( (string) wp_parse_url( $src, PHP_URL_PATH ), '/maps' ) ) {
		return false;
	}
	foreach ( wp_bip_frame_hosts() as $allowed ) {
		if ( $host === $allowed || str_ends_with( $host, '.' . $allowed ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Typy plików dozwolone w BIP: dokumenty, arkusze, archiwa, obrazy, audio/wideo i dane przestrzenne.
 * Bez HTML, JS, SVG i XML (mogą zawierać skrypty uruchamiane z adresu serwisu); listę zmienia filtr wp_bip_upload_mimes.
 */
add_filter(
	'upload_mimes',
	function () {
		return (array) apply_filters(
			'wp_bip_upload_mimes',
			array(
				'pdf'                  => 'application/pdf',
				'doc'                  => 'application/msword',
				'docx'                 => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'odt'                  => 'application/vnd.oasis.opendocument.text',
				'rtf'                  => 'application/rtf',
				'txt'                  => 'text/plain',
				'xls'                  => 'application/vnd.ms-excel',
				'xlsx'                 => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'ods'                  => 'application/vnd.oasis.opendocument.spreadsheet',
				'csv'                  => 'text/csv',
				'ppt'                  => 'application/vnd.ms-powerpoint',
				'pptx'                 => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
				'odp'                  => 'application/vnd.oasis.opendocument.presentation',
				'zip'                  => 'application/zip',
				'7z'                   => 'application/x-7z-compressed',
				'jpg|jpeg|jpe'         => 'image/jpeg',
				'png'                  => 'image/png',
				'gif'                  => 'image/gif',
				'webp'                 => 'image/webp',
				'mp3'                  => 'audio/mpeg',
				'mp4|m4v'              => 'video/mp4',
				'shp|shx|dbf'          => 'application/octet-stream',
				'gml'                  => 'application/gml+xml',
				'gpkg'                 => 'application/geopackage+sqlite3',
			)
		);
	},
	99
);

// Bez haseł aplikacji (dostęp do REST API hasłem) - w BIP zbędne, a to dodatkowa droga logowania.
add_filter( 'wp_is_application_passwords_available', '__return_false' );

// Bez numeru wersji WordPressa w RSS i innych miejscach, gdzie rdzeń go wstawia.
add_filter( 'the_generator', '__return_empty_string' );

/**
 * Reguły serwera (Apache/LiteSpeed, .htaccess):
 * - uploads: zakaz wykonywania skryptów (nawet gdyby plik PHP trafił tam inną drogą) oraz - gdy włączone
 *   w ustawieniach - nagłówek „Content-Disposition: attachment” dla załączników,
 * - katalog główny: readme.html, license.txt i wp-config-sample.php (ujawniają wersję WordPressa) - 403,
 *   reguła dopisywana do bloku WordPressa przez filtr mod_rewrite_rules (zapisywany przy zmianie bezpośrednich odnośników).
 */
add_filter(
	'mod_rewrite_rules',
	function ( string $rules ) {
		return str_replace( "RewriteBase /\n", "RewriteBase /\nRewriteRule ^(readme\\.html|license\\.txt|wp-config-sample\\.php)$ - [F,L]\n", $rules );
	}
);

function wp_bip_write_server_rules(): void {
	$lines = array(
		'# Zakaz uruchamiania skryptów w katalogu plików',
		'<FilesMatch "\.(?i:php[0-9]?|phtml|phar|pht|phps|cgi|pl|py|sh)$">',
		'	Require all denied',
		'</FilesMatch>',
		'# …także z podwójnym rozszerzeniem (np. plik.php.pdf) - nie do uruchomienia ani pobrania; WordPress przy wgrywaniu',
		'# zamienia takie nazwy na plik.php_.pdf, więc reguła nie dotyczy plików wgranych przez panel',
		'<FilesMatch "\\.(?i:php[0-9]?|phtml|phar|pht|phps)\\.">',
		'	Require all denied',
		'</FilesMatch>',
		'Options -ExecCGI -Indexes',
		'# Pliki nie są interpretowane jako strony (np. HTML/SVG z mylącym typem) - bez skryptów w adresie serwisu',
		'<IfModule mod_headers.c>',
		'	Header set X-Content-Type-Options nosniff',
		'	<FilesMatch "\.(?i:gml|gpkg|xml|svgz?|html?|xhtml)$">',
		'		Header set Content-Disposition attachment',
		'		Header set Content-Security-Policy "default-src \'none\'; sandbox"',
		'	</FilesMatch>',
		'</IfModule>',
	);
	if ( wp_bip_option( 'pobieranie' ) ) {
		// BIP → Ustawienia: załączniki pobierane na dysk także przy wejściu z bezpośredniego adresu pliku (obrazy bez zmian).
		array_push(
			$lines,
			'# Pobieranie załączników zamiast otwierania w przeglądarce',
			'<IfModule mod_headers.c>',
			'	<FilesMatch "\.(?i:pdf|docx?|odt|odp|ods|rtf|txt|csv|xlsx?|pptx?|zip|7z|mp3|mp4|m4v|shp|shx|dbf|gml|gpkg)$">',
			'		Header set Content-Disposition attachment',
			'	</FilesMatch>',
			'</IfModule>'
		);
	}
	// Zapis tylko po zmianie reguł (wersja = skrót treści).
	$version = md5( implode( "\n", $lines ) . '|rewrite-1' );
	if ( get_option( 'wp_bip_server_rules' ) === $version ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$basedir = wp_get_upload_dir()['basedir'];
	if ( ! insert_with_markers( $basedir . '/.htaccess', 'WP BIP', $lines ) ) {
		update_option( 'wp_bip_server_rules_state', 'write_failed', false );
		return; // bez zapisu wersji - próba powtórzy się przy następnym wejściu do panelu
	}
	$test_url = wp_get_upload_dir()['baseurl'] . '/wp-bip-test.txt';
	$test     = fn () => wp_remote_head( $test_url, array( 'timeout' => 5, 'redirection' => 0, 'sslverify' => false ) );
	// Test: czy serwer przyjmuje te dyrektywy (przy ograniczonym AllowOverride .htaccess daje błąd 500 dla
	// WSZYSTKICH plików z uploads). Przy 500 blok jest wycofywany, a diagnostyka podaje reguły dla hostingu.
	$state = 'ok';
	if ( @file_put_contents( $basedir . '/wp-bip-test.txt', 'ok' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
		$res = $test();
		if ( ! is_wp_error( $res ) && 500 === (int) wp_remote_retrieve_response_code( $res ) ) {
			// Część hostingów nie pozwala tylko na dyrektywę Options - bez niej blokada PHP nadal działa.
			insert_with_markers( $basedir . '/.htaccess', 'WP BIP', array_values( array_filter( $lines, fn ( $line ) => ! str_starts_with( $line, 'Options ' ) ) ) );
			$res = $test();
		}
		if ( ! is_wp_error( $res ) && 500 === (int) wp_remote_retrieve_response_code( $res ) ) {
			insert_with_markers( $basedir . '/.htaccess', 'WP BIP', array( '# Reguły motywu wycofane: serwer zwracał błąd 500 (AllowOverride) - zob. BIP → Bezpieczeństwo.' ) );
			$state = 'error_500';
		} elseif ( is_wp_error( $res ) ) {
			$state = 'unknown';
		}
		wp_delete_file( $basedir . '/wp-bip-test.txt' );
	}
	update_option( 'wp_bip_server_rules_state', $state, false );
	if ( got_mod_rewrite() || str_contains( (string) ( $_SERVER['SERVER_SOFTWARE'] ?? '' ), 'LiteSpeed' ) ) { // phpcs:ignore
		save_mod_rewrite_rules();
	}
	update_option( 'wp_bip_server_rules', $version, false );
}
add_action( 'admin_init', 'wp_bip_write_server_rules' );
add_action( 'after_switch_theme', 'wp_bip_write_server_rules' );

/**
 * Szyfrowanie sekretów zapisywanych w bazie (sekret 2FA, hasło SMTP): sodium secretbox, klucz z soli
 * SECURE_AUTH i kontekstu. Zmiana soli w wp-config.php unieważnia zaszyfrowane wartości.
 */
function wp_bip_seal( string $plain, string $context ): string {
	$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	return base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, hash( 'sha256', $context . '|' . wp_salt( 'secure_auth' ), true ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
}

/**
 * Odszyfrowanie wartości z wp_bip_seal(); null, gdy nie da się jej odczytać (np. po zmianie soli).
 */
function wp_bip_unseal( string $sealed, string $context ): ?string {
	$raw = base64_decode( $sealed, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
		return null;
	}
	try {
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), hash( 'sha256', $context . '|' . wp_salt( 'secure_auth' ), true ) );
	} catch ( SodiumException $e ) {
		return null;
	}
	return false === $plain ? null : $plain;
}

/**
 * Katalog na pliki, które nie mogą być dostępne z internetu (kopie bazy, dziennik błędów PHP): stała
 * WP_BIP_PRIVATE_DIR albo katalog nad instalacją WordPressa + /wp-bip-prywatne. Pusty, gdy nie da się go
 * utworzyć albo leżałby w katalogu publicznym (WordPress w podkatalogu adresu serwisu) - funkcje, które z niego
 * korzystają, są wtedy wyłączone, a diagnostyka podpowiada stałą.
 */
function wp_bip_private_dir(): string {
	static $dir = null;
	if ( null !== $dir ) {
		return $dir;
	}
	if ( defined( 'WP_BIP_PRIVATE_DIR' ) ) {
		$base = untrailingslashit( (string) WP_BIP_PRIVATE_DIR );
	} else {
		if ( '' !== trim( (string) wp_parse_url( site_url(), PHP_URL_PATH ), '/' ) ) {
			return $dir = '';
		}
		$parent = dirname( untrailingslashit( ABSPATH ) );
		$base   = $parent . '/wp-bip-prywatne';
		$root   = realpath( (string) ( $_SERVER['DOCUMENT_ROOT'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( $root && str_starts_with( $base . '/', trailingslashit( $root ) ) ) {
			return $dir = '';
		}
		// Katalog nadrzędny wygląda na publiczny katalog innej domeny (np. BIP jako domena dodatkowa
		// w public_html/gmina.pl/) - wtedy tylko stała WP_BIP_PRIVATE_DIR.
		if ( preg_match( '/^(public_html|private_html|www|htdocs|httpdocs|html|web|wwwroot|domains)$/i', basename( $parent ) )
			|| array_filter( array( 'index.php', 'index.html', 'index.htm' ), fn ( $f ) => is_file( $parent . '/' . $f ) ) ) {
			return $dir = '';
		}
	}
	if ( ! is_dir( $base ) && ! @wp_mkdir_p( $base ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- open_basedir na części hostingów.
		return $dir = '';
	}
	@chmod( $base, 0700 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( is_writable( $base ) && ! is_file( $base . '/.htaccess' ) ) {
		file_put_contents( $base . '/.htaccess', "Require all denied\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		file_put_contents( $base . '/index.php', "<?php\n// Cisza.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	return $dir = is_writable( $base ) ? $base : '';
}

/*
 * Adres IP klienta - jedno źródło dla limitu logowań, dziennika, licznika odwiedzin i raportów CSP.
 *
 * Domyślnie tylko adres połączenia. Uwaga: część serwerów LiteSpeed (ustawienie „Use Client IP in Header”)
 * wpisuje do REMOTE_ADDR wartość nagłówka X-Forwarded-For podanego przez KAŻDEGO klienta, a prawdziwy adres
 * połączenia zostawia w PROXY_REMOTE_ADDR - wtedy liczy się PROXY_REMOTE_ADDR.
 * Nagłówki pośredników są brane pod uwagę wyłącznie, gdy połączenie przychodzi z zaufanego pośrednika:
 * stała WP_BIP_TRUSTED_PROXIES w wp-config.php (lista adresów/zakresów CIDR, np. zakresy Cloudflare).
 */
function wp_bip_ip_in_ranges( string $ip, array $ranges ): bool {
	$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- niepoprawny adres = false.
	if ( false === $bin ) {
		return false;
	}
	foreach ( $ranges as $range ) {
		[ $net, $bits ] = array_pad( explode( '/', trim( (string) $range ), 2 ), 2, null );
		$net_bin        = @inet_pton( (string) $net ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $net_bin || strlen( $net_bin ) !== strlen( $bin ) ) {
			continue;
		}
		$bits  = null === $bits ? strlen( $bin ) * 8 : max( 0, min( strlen( $bin ) * 8, (int) $bits ) );
		$bytes = intdiv( $bits, 8 );
		$rest  = $bits % 8;
		if ( substr( $bin, 0, $bytes ) !== substr( $net_bin, 0, $bytes ) ) {
			continue;
		}
		if ( 0 === $rest || ( ( ord( $bin[ $bytes ] ) ^ ord( $net_bin[ $bytes ] ) ) & ( 0xFF << ( 8 - $rest ) ) & 0xFF ) === 0 ) {
			return true;
		}
	}
	return false;
}

/** @return list<string> */
function wp_bip_trusted_proxies(): array {
	$list = defined( 'WP_BIP_TRUSTED_PROXIES' ) ? WP_BIP_TRUSTED_PROXIES : array();
	$list = is_array( $list ) ? $list : preg_split( '/[\s,]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY );
	return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'wp_bip_trusted_proxies', $list ) ) ) );
}

function wp_bip_client_ip(): string {
	static $ip = null;
	if ( null !== $ip ) {
		return $ip;
	}
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- adresy są walidowane filter_var().
	$remote = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
	$peer   = (string) ( $_SERVER['PROXY_REMOTE_ADDR'] ?? '' );
	$peer   = filter_var( $peer, FILTER_VALIDATE_IP ) ? $peer : $remote;
	$ip     = filter_var( $peer, FILTER_VALIDATE_IP ) ? $peer : '';
	$trusted = wp_bip_trusted_proxies();
	if ( $ip && $trusted && wp_bip_ip_in_ranges( $ip, $trusted ) ) {
		$candidate = '';
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$candidate = trim( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] );
		} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			// Ostatni adres spoza zaufanych pośredników (pierwsze pozycje może dopisać sam klient).
			foreach ( array_reverse( array_map( 'trim', explode( ',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) as $hop ) {
				if ( ! filter_var( $hop, FILTER_VALIDATE_IP ) ) {
					break;
				}
				$candidate = $hop;
				if ( ! wp_bip_ip_in_ranges( $hop, $trusted ) ) {
					break;
				}
			}
		} elseif ( $remote !== $ip ) {
			$candidate = $remote; // LiteSpeed już rozwinął nagłówek od zaufanego pośrednika.
		}
		if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
			$ip = $candidate;
		}
	}
	// phpcs:enable
	return $ip;
}

/**
 * Adres klienta do limitów: IPv4 w całości, IPv6 jako pula /64 (adres IPv4 zapisany jako IPv6 - jak IPv4).
 * $v6_bits = 48 dla liczników, w których jedno łącze nie powinno dawać tysięcy „różnych” odwiedzających.
 */
function wp_bip_client_ip_bucket( int $v6_bits = 64 ): string {
	$ip  = wp_bip_client_ip();
	$bin = filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $ip ) : false;
	if ( ! $bin ) {
		return $ip;
	}
	if ( str_starts_with( $bin, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
		return (string) inet_ntop( substr( $bin, 12 ) );
	}
	$bytes = intdiv( max( 16, min( 128, $v6_bits ) ), 8 );
	return inet_ntop( substr( $bin, 0, $bytes ) . str_repeat( "\0", 16 - $bytes ) ) . '/' . ( $bytes * 8 );
}

/*
 * Liczniki atomowe (limity prób): jeden wiersz w tabeli opcji, zwiększany w bazie jednym zapytaniem
 * (INSERT … ON DUPLICATE KEY UPDATE), więc równoległe żądania nie gubią prób - inaczej niż odczyt + zapis transientu.
 * Czas wygaśnięcia w osobnym wierszu; przeterminowane sprząta codzienny cron dziennika.
 */
function wp_bip_counter_name( string $key ): string {
	return '_wp_bip_cnt_' . substr( md5( $key ), 0, 24 );
}

function wp_bip_counter_get( string $key ): int {
	global $wpdb;
	$name = wp_bip_counter_name( $key );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN (%s, %s)", $name, $name . '_t' ), OBJECT_K ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! isset( $rows[ $name ], $rows[ $name . '_t' ] ) || (int) $rows[ $name . '_t' ]->option_value < time() ) {
		return 0;
	}
	return (int) $rows[ $name ]->option_value;
}

/** Zwiększa licznik i zwraca nową wartość. Okno liczy się od pierwszego zdarzenia. */
function wp_bip_counter_incr( string $key, int $ttl ): int {
	global $wpdb;
	$name    = wp_bip_counter_name( $key );
	$expires = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name . '_t' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $expires < time() ) { // nowe okno
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $name . '_t', (string) ( time() + $ttl ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '0', 'off') ON DUPLICATE KEY UPDATE option_value = '0'", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'off') ON DUPLICATE KEY UPDATE option_value = option_value + 1", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

function wp_bip_counter_delete( string $key ): void {
	global $wpdb;
	$name = wp_bip_counter_name( $key );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name IN (%s, %s)", $name, $name . '_t' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/** Sprzątanie przeterminowanych liczników (cron dziennika). */
function wp_bip_counters_cleanup(): void {
	global $wpdb;
	$expired = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value + 0 < %d", $wpdb->esc_like( '_wp_bip_cnt_' ) . '%\_t', time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( array_chunk( $expired, 200 ) as $chunk ) {
		$names = array_merge( $chunk, array_map( fn ( $n ) => substr( $n, 0, -2 ), $chunk ) );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name IN ('" . implode( "','", array_map( 'esc_sql', $names ) ) . "')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
	}
}

// REST: lista mediów dla niezalogowanych pusta także w nagłówkach X-WP-Total (bez zdradzania liczby plików).
add_filter(
	'rest_attachment_query',
	fn ( array $args ) => is_user_logged_in() ? $args : array_merge( $args, array( 'post__in' => array( 0 ) ) )
);

/*
 * Dane przestrzenne (plany miejscowe): GML to XML, GeoPackage to baza SQLite - WordPress rozpoznaje je po zawartości
 * jako text/xml i application/vnd.sqlite3 i odrzuca. Przepuszczamy tylko te pary rozszerzenie + wykryty typ.
 */
add_filter(
	'wp_check_filetype_and_ext',
	function ( $data, $file, $filename, $mimes, $real_mime = null ) {
		if ( ! empty( $data['ext'] ) ) {
			return $data;
		}
		$ext     = strtolower( (string) pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
		$allowed = array(
			'gml'  => array( 'text/xml', 'application/xml', 'text/plain', 'application/gml+xml' ),
			'gpkg' => array( 'application/vnd.sqlite3', 'application/x-sqlite3', 'application/octet-stream' ),
			'dbf'  => array( 'application/x-dbf', 'application/dbase', 'application/x-dbase', 'application/octet-stream' ),
			'shp'  => array( 'application/x-esri-shape', 'application/octet-stream' ),
			'shx'  => array( 'application/x-esri-shape', 'application/octet-stream' ),
		);
		$types = (array) get_allowed_mime_types();
		if ( isset( $allowed[ $ext ] ) && in_array( (string) $real_mime, $allowed[ $ext ], true ) ) {
			foreach ( $types as $exts => $type ) {
				if ( in_array( $ext, explode( '|', $exts ), true ) ) {
					return array( 'ext' => $ext, 'type' => $type, 'proper_filename' => false );
				}
			}
		}
		return $data;
	},
	10,
	5
);
