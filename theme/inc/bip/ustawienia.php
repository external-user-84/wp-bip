<?php
/**
 * Ustawienia BIP (menu „BIP” w panelu): dane podmiotu, dane identyfikacyjne i kontaktowe (inc/bip/dane-podmiotu.php),
 * redakcja, opcje modułów.
 *
 * Opcja: wp_bip_ustawienia (tablica).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

const WP_BIP_OPTION = 'wp_bip_ustawienia';

/**
 * Domyślne wartości ustawień.
 */
function wp_bip_defaults(): array {
	return array(
		'podmiot_nazwa'   => '',
		'podmiot_adres'   => '',
		'telefon'         => '',
		'email'           => '',
		'podmiot_www'     => '',
		'nip'             => '',
		'regon'           => '',
		'konto'           => '',
		'edoreczenia'     => '',
		'godziny'         => '',
		'redakcja_adres'  => '',
		'redaktorzy'      => array(),
		'edytor'          => 'klasyczny',
		'licznik'         => 1,
		'pdf'             => 1,
		'pobieranie'      => 1,
		'dziennik_dni'    => 730, // KRI § 20 ust. 4: dzienniki przez co najmniej 2 lata
		'limit_logowania' => 1,
		'admin_bez_tresci' => 1,
		'kopia_bazy'      => 1,
		'typografia'      => 1,
		'ramki'           => "youtube.com\nyoutube-nocookie.com\nplayer.vimeo.com\nwww.google.com\nwww.openstreetmap.org\nesesja.tv\ntransmisjaobrad.info",
	);
}

/**
 * Wartość ustawienia BIP.
 *
 * @return mixed
 */
function wp_bip_option( string $key ) {
	static $cache = null;
	if ( null === $cache || doing_action( 'update_option_' . WP_BIP_OPTION ) ) {
		$cache = wp_parse_args( (array) get_option( WP_BIP_OPTION, array() ), wp_bip_defaults() );
	}
	return $cache[ $key ] ?? null;
}
add_action(
	'update_option_' . WP_BIP_OPTION,
	function () {
		wp_bip_option( '' ); // Odświeżenie pamięci podręcznej.
	}
);
// Reguły serwera w uploads/.htaccess zależą od opcji pobierania załączników (inc/security.php).
add_action( 'update_option_' . WP_BIP_OPTION, 'wp_bip_write_server_rules', 20 );

add_action(
	'admin_menu',
	function () {
		add_menu_page(
			__( 'Ustawienia BIP', 'wp-bip' ),
			__( 'BIP', 'wp-bip' ),
			'manage_options',
			'wp-bip',
			'wp_bip_settings_page',
			'dashicons-building',
			30
		);
		add_submenu_page( 'wp-bip', __( 'Ustawienia BIP', 'wp-bip' ), __( 'Ustawienia', 'wp-bip' ), 'manage_options', 'wp-bip', 'wp_bip_settings_page' );
	}
);

// Skrypt panelu (lista osób redagujących) - ładowany na ekranie ustawień BIP.
add_action(
	'admin_enqueue_scripts',
	function ( string $hook ) {
		if ( 'toplevel_page_wp-bip' === $hook ) {
			wp_bip_enqueue_admin_script();
		}
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'wp_bip',
			WP_BIP_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => 'wp_bip_sanitize_settings',
				'default'           => wp_bip_defaults(),
			)
		);
	}
);

/**
 * Lista serwerów (po jednym w wierszu): sam adres serwera, małymi literami, bez powtórzeń. Wklejony pełny adres
 * (https://www.youtube.com/embed/…) jest skracany do serwera; „*.” na początku jest zbędne - poddomeny liczą się zawsze.
 */
function wp_bip_sanitize_hosts( string $input ): string {
	$hosts = array();
	foreach ( preg_split( '/[\s,]+/', strtolower( $input ) ) as $host ) {
		$host = str_contains( $host, '/' ) ? (string) wp_parse_url( str_contains( $host, '//' ) ? $host : 'https://' . $host, PHP_URL_HOST ) : $host;
		$host = preg_replace( '/^\*\./', '', trim( $host, '. ' ) );
		if ( preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host ) ) {
			$hosts[ $host ] = $host;
		}
	}
	return implode( "\n", $hosts );
}

/**
 * Sanityzacja ustawień z formularza.
 *
 * @param mixed $input Dane z formularza.
 */
function wp_bip_sanitize_settings( $input ): array {
	$input = is_array( $input ) ? $input : array();
	$out   = wp_bip_defaults();

	$out['podmiot_nazwa']  = sanitize_text_field( $input['podmiot_nazwa'] ?? '' );
	$out['podmiot_www']    = esc_url_raw( $input['podmiot_www'] ?? '' );
	$out                   = array_merge( $out, wp_bip_dane_sanitize( $input, (array) get_option( WP_BIP_OPTION, array() ) ) );
	$out['redakcja_adres'] = sanitize_textarea_field( $input['redakcja_adres'] ?? '' );
	$out['edytor']         = in_array( $input['edytor'] ?? '', array( 'klasyczny', 'blokowy' ), true ) ? $input['edytor'] : 'klasyczny';
	$out['licznik']        = empty( $input['licznik'] ) ? 0 : 1;
	$out['pdf']            = empty( $input['pdf'] ) ? 0 : 1;
	$out['pobieranie']     = empty( $input['pobieranie'] ) ? 0 : 1;
	$out['dziennik_dni']   = max( 30, min( 3650, (int) ( $input['dziennik_dni'] ?? 730 ) ) );
	$out['limit_logowania'] = empty( $input['limit_logowania'] ) ? 0 : 1;
	$out['admin_bez_tresci'] = empty( $input['admin_bez_tresci'] ) ? 0 : 1;
	$out['kopia_bazy']       = empty( $input['kopia_bazy'] ) ? 0 : 1;
	$out['typografia']       = empty( $input['typografia'] ) ? 0 : 1;
	// Zapis bez tego pola (np. z kodu) nie może wyłączyć ramek - zostaje dotychczasowa lista.
	$out['ramki']            = isset( $input['ramki'] ) ? wp_bip_sanitize_hosts( (string) $input['ramki'] ) : (string) wp_bip_option( 'ramki' );

	$out['redaktorzy'] = array();
	foreach ( (array) ( $input['redaktorzy'] ?? array() ) as $row ) {
		$row = array(
			'imie_nazwisko' => sanitize_text_field( $row['imie_nazwisko'] ?? '' ),
			'funkcja'       => sanitize_text_field( $row['funkcja'] ?? '' ),
			'telefon'       => sanitize_text_field( $row['telefon'] ?? '' ),
			'faks'          => sanitize_text_field( $row['faks'] ?? '' ),
			'email'         => sanitize_email( $row['email'] ?? '' ),
		);
		if ( '' !== $row['imie_nazwisko'] ) {
			$out['redaktorzy'][] = $row;
		}
	}
	return $out;
}

/**
 * Pierwsze uruchomienie: przeniesienie danych z poprzedniego motywu (nazwa podmiotu z opisu witryny,
 * redaktorzy z kont o roli „Redaktor” - te same dane, które poprzedni szablon pokazywał publicznie).
 */
add_action(
	'admin_init',
	function () {
		global $wpdb;
		// get_option() zwraca wartość domyślną z register_setting(), więc sprawdzamy bezpośrednio w bazie.
		if ( ! current_user_can( 'manage_options' ) || $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", WP_BIP_OPTION ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		$settings                  = wp_bip_defaults();
		$settings['podmiot_nazwa'] = (string) get_bloginfo( 'description' );
		// Adres strony podmiotu z pozycji menu „Strona podmiotu” (jeśli taka jest).
		foreach ( wp_get_nav_menus() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
				if ( 'custom' === $item->type && preg_match( '#^https?://#', (string) $item->url ) && false !== stripos( $item->title, 'strona podmiotu' ) ) {
					$settings['podmiot_www'] = esc_url_raw( $item->url );
					break 2;
				}
			}
		}
		foreach ( get_users( array( 'role' => 'editor', 'orderby' => 'display_name' ) ) as $user ) {
			$name                     = trim( $user->first_name . ' ' . $user->last_name );
			$settings['redaktorzy'][] = array(
				'imie_nazwisko' => '' !== $name ? $name : $user->display_name,
				'funkcja'       => __( 'Redaktor BIP', 'wp-bip' ),
				'telefon'       => '',
				'faks'          => '',
				'email'         => $user->user_email,
			);
		}
		add_option( WP_BIP_OPTION, $settings );
	}
);

/**
 * Ekran ustawień.
 */
function wp_bip_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s     = wp_parse_args( (array) get_option( WP_BIP_OPTION, array() ), wp_bip_defaults() );
	$name  = WP_BIP_OPTION;
	$rows  = $s['redaktorzy'] ? $s['redaktorzy'] : array( array() );
	?>
	<div class="wrap wp-bip-settings">
		<h1><?php esc_html_e( 'Ustawienia BIP', 'wp-bip' ); ?></h1>
		<?php settings_errors(); ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'wp_bip' ); ?>

			<h2><?php esc_html_e( 'Podmiot', 'wp-bip' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bip-podmiot-nazwa"><?php esc_html_e( 'Nazwa podmiotu', 'wp-bip' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="bip-podmiot-nazwa" name="<?php echo esc_attr( $name ); ?>[podmiot_nazwa]" value="<?php echo esc_attr( $s['podmiot_nazwa'] ); ?>" autocomplete="organization">
						<p class="description"><?php esc_html_e( 'Domyślny „podmiot udostępniający informację” w metryczce oraz nazwa w nagłówku i stopce.', 'wp-bip' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bip-podmiot-www"><?php esc_html_e( 'Strona internetowa podmiotu', 'wp-bip' ); ?></label></th>
					<td>
						<input type="url" class="regular-text" id="bip-podmiot-www" name="<?php echo esc_attr( $name ); ?>[podmiot_www]" value="<?php echo esc_attr( $s['podmiot_www'] ); ?>" placeholder="https://">
						<p class="description"><?php esc_html_e( 'Rozporządzenie w sprawie BIP (§ 10) wymaga odnośnika do strony głównej serwisu podmiotu - motyw pokazuje go w menu w nagłówku.', 'wp-bip' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Herb lub logo', 'wp-bip' ); ?></th>
					<td>
						<p class="description">
							<?php
							printf(
								/* translators: %s: link do Dostosuj */
								esc_html__( 'Herb lub logo podmiotu ustawisz w %s (Tożsamość witryny → Logo). Znak BIP jest wyświetlany zawsze.', 'wp-bip' ),
								'<a href="' . esc_url( admin_url( 'customize.php?autofocus[control]=custom_logo' ) ) . '">' . esc_html__( 'Wygląd → Dostosuj', 'wp-bip' ) . '</a>'
							);
							?>
						</p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Dane identyfikacyjne podmiotu', 'wp-bip' ); ?></h2>
			<p><?php esc_html_e( 'Pola obowiązkowe (*). Tworzą sekcję „Informacje o jednostce” w panelu bocznym, w tej kolejności. NIP, REGON i numer konta są sprawdzane sumą kontrolną.', 'wp-bip' ); ?></p>
			<table class="form-table" role="presentation">
				<?php wp_bip_dane_settings_rows( $s, $name ); ?>
			</table>

			<h2><?php esc_html_e( 'Redakcja BIP', 'wp-bip' ); ?></h2>
			<p><?php esc_html_e( 'Dane wymagane przez § 11 ust. 1 pkt 2-3 rozporządzenia: adres redakcji oraz imię i nazwisko, telefon, faks i adres e-mail co najmniej jednej osoby redagującej. Wyświetla je strona z szablonem „Redakcja BIP”.', 'wp-bip' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bip-redakcja-adres"><?php esc_html_e( 'Adres redakcji', 'wp-bip' ); ?></label></th>
					<td><textarea class="large-text" rows="3" id="bip-redakcja-adres" name="<?php echo esc_attr( $name ); ?>[redakcja_adres]"><?php echo esc_textarea( $s['redakcja_adres'] ); ?></textarea></td>
				</tr>
			</table>
			<table class="widefat striped wp-bip-redaktorzy" data-name="<?php echo esc_attr( $name ); ?>[redaktorzy]">
				<caption class="screen-reader-text"><?php esc_html_e( 'Osoby redagujące BIP', 'wp-bip' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Imię i nazwisko', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Funkcja', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Telefon', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Faks', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'E-mail służbowy', 'wp-bip' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Akcje', 'wp-bip' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $i => $row ) : ?>
						<tr>
							<?php
							foreach ( array(
								'imie_nazwisko' => array( __( 'Imię i nazwisko', 'wp-bip' ), 'text', 'name' ),
								'funkcja'       => array( __( 'Funkcja', 'wp-bip' ), 'text', 'organization-title' ),
								'telefon'       => array( __( 'Telefon', 'wp-bip' ), 'tel', 'tel' ),
								'faks'          => array( __( 'Faks', 'wp-bip' ), 'tel', 'off' ),
								'email'         => array( __( 'E-mail służbowy', 'wp-bip' ), 'email', 'email' ),
							) as $field => [ $label, $type, $autocomplete ] ) :
								?>
								<td>
									<input type="<?php echo esc_attr( $type ); ?>" class="widefat" name="<?php echo esc_attr( $name . '[redaktorzy][' . $i . '][' . $field . ']' ); ?>" value="<?php echo esc_attr( $row[ $field ] ?? '' ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" autocomplete="<?php echo esc_attr( $autocomplete ); ?>">
								</td>
							<?php endforeach; ?>
							<td><button type="button" class="button-link wp-bip-row-remove"><?php esc_html_e( 'Usuń', 'wp-bip' ); ?></button></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p><button type="button" class="button wp-bip-row-add"><?php esc_html_e( 'Dodaj osobę', 'wp-bip' ); ?></button></p>

			<h2><?php esc_html_e( 'Funkcje', 'wp-bip' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Edytor treści', 'wp-bip' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Edytor treści', 'wp-bip' ); ?></legend>
							<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[edytor]" value="klasyczny" <?php checked( $s['edytor'], 'klasyczny' ); ?>> <?php esc_html_e( 'Klasyczny (zalecany dla dokumentów BIP)', 'wp-bip' ); ?></label><br>
							<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[edytor]" value="blokowy" <?php checked( $s['edytor'], 'blokowy' ); ?>> <?php esc_html_e( 'Blokowy z ograniczonym zestawem bloków', 'wp-bip' ); ?></label>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Moduły', 'wp-bip' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Moduły', 'wp-bip' ); ?></legend>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[licznik]" value="1" <?php checked( $s['licznik'], 1 ); ?>> <?php esc_html_e( 'Licznik odwiedzin w metryczce (bez ciasteczek, adresy IP nie są zapisywane)', 'wp-bip' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[pdf]" value="1" <?php checked( $s['pdf'], 1 ); ?>> <?php esc_html_e( 'Przycisk „PDF” (dokument generowany na serwerze)', 'wp-bip' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[pobieranie]" value="1" <?php checked( $s['pobieranie'], 1 ); ?> aria-describedby="bip-pobieranie-opis"> <?php esc_html_e( 'Załączniki i PDF dokumentu zawsze pobierane na dysk (zamiast otwierania w przeglądarce)', 'wp-bip' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[limit_logowania]" value="1" <?php checked( $s['limit_logowania'], 1 ); ?>> <?php esc_html_e( 'Limit nieudanych logowań (5 prób na login i 20 z jednego adresu IP w ciągu 15 minut)', 'wp-bip' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[admin_bez_tresci]" value="1" <?php checked( $s['admin_bez_tresci'], 1 ); ?>> <?php esc_html_e( 'Administrator nie publikuje i nie zmienia opublikowanych informacji - robi to redakcja (dane konta administratora nie trafiają do metryczek). Działa, gdy istnieje aktywne konto redaktora.', 'wp-bip' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[kopia_bazy]" value="1" <?php checked( $s['kopia_bazy'], 1 ); ?>> <?php /* translators: %d: liczba kopii */ echo esc_html( sprintf( __( 'Codzienna kopia bazy danych w katalogu poza serwisem (%d ostatnich; stan w BIP → Bezpieczeństwo)', 'wp-bip' ), wp_bip_backup_keep() ) ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[typografia]" value="1" <?php checked( $s['typografia'], 1 ); ?>> <?php esc_html_e( 'Polska typografia: jednoliterowe wyrazy i skróty (np. „w”, „z”, „ul.”, „nr”) nie zostają na końcu wiersza', 'wp-bip' ); ?></label>
						</fieldset>
						<div class="description" id="bip-pobieranie-opis">
							<p><?php esc_html_e( 'Pobieranie załączników: linki na liście załączników mają atrybut „download” (plik zapisuje się pod nazwą załącznika), a serwer wysyła dokumenty, arkusze, archiwa i pliki audio/wideo z katalogu plików z nagłówkiem „Content-Disposition: attachment” - także przy wejściu z bezpośredniego adresu pliku. Przycisk „PDF” przy dokumencie również pobiera plik. Obrazy wstawione w treść wyświetlają się normalnie.', 'wp-bip' ); ?></p>
							<?php if ( function_exists( 'wp_bip_sec_server' ) && 'nginx' === wp_bip_sec_server() ) : ?>
								<p><?php esc_html_e( 'Serwer nginx nie czyta plików .htaccess - nagłówek dla bezpośrednich adresów plików trzeba dodać w konfiguracji serwera:', 'wp-bip' ); ?></p>
								<pre class="wp-bip-sec-snippet"><code>location ~* ^/wp-content/uploads/.*\.(pdf|docx?|odt|odp|ods|rtf|txt|csv|xlsx?|pptx?|zip|7z|mp3|mp4|m4v|shp|shx|dbf|gml|gpkg)$ {
	add_header Content-Disposition attachment;
}</code></pre>
							<?php endif; ?>
						</div>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bip-dziennik-dni"><?php esc_html_e( 'Przechowywanie dziennika zdarzeń', 'wp-bip' ); ?></label></th>
					<td>
						<input type="number" min="30" max="3650" class="small-text" id="bip-dziennik-dni" name="<?php echo esc_attr( $name ); ?>[dziennik_dni]" value="<?php echo esc_attr( (string) $s['dziennik_dni'] ); ?>" aria-describedby="bip-dziennik-dni-opis"> <?php esc_html_e( 'dni', 'wp-bip' ); ?>
						<p class="description" id="bip-dziennik-dni-opis"><?php esc_html_e( 'Starsze wpisy dziennika są usuwane automatycznie. Krajowe Ramy Interoperacyjności (§ 20 ust. 4) wymagają przechowywania dzienników co najmniej 2 lata - zalecane 730 dni lub więcej.', 'wp-bip' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bip-ramki"><?php esc_html_e( 'Serwisy, z których można osadzać ramki', 'wp-bip' ); ?></label></th>
					<td>
						<textarea class="regular-text code" rows="7" id="bip-ramki" name="<?php echo esc_attr( $name ); ?>[ramki]" aria-describedby="bip-ramki-opis" spellcheck="false"><?php echo esc_textarea( (string) $s['ramki'] ); ?></textarea>
						<p class="description" id="bip-ramki-opis"><?php esc_html_e( 'Adresy serwerów po jednym w wierszu (np. transmisje obrad, filmy, mapy); poddomeny są dozwolone automatycznie. Ramka z innego serwisu jest w treści zastępowana linkiem do materiału - przejęte konto redakcji nie osadzi w BIP np. fałszywego formularza logowania. Puste pole - bez ramek.', 'wp-bip' ); ?></p>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Zapisz ustawienia', 'wp-bip' ) ); ?>
		</form>
	</div>
	<?php
}
