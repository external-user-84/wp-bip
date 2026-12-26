<?php
/**
 * Dane identyfikacyjne i kontaktowe podmiotu (BIP → Ustawienia, pola obowiązkowe): adres, telefon, e-mail, NIP, REGON,
 * rachunek bankowy, adres do e-Doręczeń i godziny otwarcia (bez ePUAP - korespondencja elektroniczna przechodzi
 * na e-Doręczenia). Wartości są sprawdzane (sumy kontrolne NIP, REGON i IBAN, formaty) i tworzą sekcję
 * „Informacje o jednostce” w panelu bocznym - wszystkie w jednakowym układzie.
 *
 * Zapis: klucze w opcji wp_bip_ustawienia (podmiot_adres, telefon, email, nip, regon, konto, edoreczenia, godziny).
 * Dawne dane z edytora (opcja bip_contact_data poprzedniego motywu) są jednorazowo przenoszone do tych pól.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Definicje pól: klucz => [etykieta, ikona, podpowiedź formatu, typ pola].
 */
function wp_bip_dane_fields(): array {
	return array(
		'podmiot_adres' => array( __( 'Adres', 'wp-bip' ), 'adres', __( 'ulica i numer, kod pocztowy i miejscowość - każde w osobnym wierszu; nazwa podmiotu dodaje się sama', 'wp-bip' ), 'textarea' ),
		'telefon'       => array( __( 'Telefon', 'wp-bip' ), 'telefon', __( 'np. 61 123 45 67', 'wp-bip' ), 'text' ),
		'email'         => array( __( 'E-mail', 'wp-bip' ), 'email', __( 'adres do kontaktu z podmiotem, np. sekretariat@example.pl', 'wp-bip' ), 'text' ),
		'nip'         => array( __( 'NIP', 'wp-bip' ), 'dokument', __( '10 cyfr, np. 1234563218', 'wp-bip' ), 'text' ),
		'regon'       => array( __( 'REGON', 'wp-bip' ), 'dokument', __( '9 lub 14 cyfr', 'wp-bip' ), 'text' ),
		'konto'       => array( __( 'Konto bankowe', 'wp-bip' ), 'konto', __( '26 cyfr numeru rachunku (NRB), spacje są dozwolone', 'wp-bip' ), 'text' ),
		'edoreczenia' => array( __( 'Adres do e-Doręczeń', 'wp-bip' ), 'koperta', __( 'np. AE:PL-12345-67890-ABCDE-12', 'wp-bip' ), 'text' ),
		'godziny'     => array( __( 'Godziny otwarcia', 'wp-bip' ), 'zegar', __( 'np. pn. - pt. 7:30-15:30 (każdy dzień w osobnym wierszu, jeśli godziny są różne)', 'wp-bip' ), 'textarea' ),
	);
}

/**
 * Same cyfry z wartości.
 */
function wp_bip_digits( string $value ): string {
	return (string) preg_replace( '/\D+/', '', $value );
}

/**
 * Suma kontrolna NIP.
 */
function wp_bip_valid_nip( string $nip ): bool {
	if ( ! preg_match( '/^\d{10}$/', $nip ) ) {
		return false;
	}
	$weights = array( 6, 5, 7, 2, 3, 4, 5, 6, 7 );
	$sum     = 0;
	foreach ( $weights as $i => $w ) {
		$sum += (int) $nip[ $i ] * $w;
	}
	return $sum % 11 !== 10 && $sum % 11 === (int) $nip[9];
}

/**
 * Suma kontrolna REGON (9 i 14 cyfr).
 */
function wp_bip_valid_regon( string $regon ): bool {
	$weights = array(
		9  => array( 8, 9, 2, 3, 4, 5, 6, 7 ),
		14 => array( 2, 4, 8, 5, 0, 9, 7, 3, 6, 1, 2, 4, 8 ),
	);
	$len = strlen( $regon );
	if ( ! isset( $weights[ $len ] ) || ! ctype_digit( $regon ) ) {
		return false;
	}
	$sum = 0;
	foreach ( $weights[ $len ] as $i => $w ) {
		$sum += (int) $regon[ $i ] * $w;
	}
	return ( $sum % 11 ) % 10 === (int) $regon[ $len - 1 ] && ( 14 !== $len || wp_bip_valid_regon( substr( $regon, 0, 9 ) ) );
}

/**
 * Suma kontrolna rachunku (NRB = IBAN PL bez prefiksu).
 */
function wp_bip_valid_nrb( string $nrb ): bool {
	if ( ! preg_match( '/^\d{26}$/', $nrb ) ) {
		return false;
	}
	// IBAN: 4 pierwsze znaki (PL + 2 cyfry kontrolne) na koniec, litery na liczby (P=25, L=21), modulo 97 = 1.
	$numeric = substr( $nrb, 2 ) . '2521' . substr( $nrb, 0, 2 );
	$rest    = 0;
	foreach ( str_split( $numeric, 7 ) as $chunk ) {
		$rest = (int) ( $rest . $chunk ) % 97;
	}
	return 1 === $rest;
}

/**
 * Normalizacja i sprawdzenie jednego pola.
 *
 * @return array{0:string,1:string} [wartość do zapisu, komunikat błędu albo '']
 */
function wp_bip_dane_check( string $key, string $raw ): array {
	$raw = trim( $raw );
	switch ( $key ) {
		case 'podmiot_adres':
			$v = sanitize_textarea_field( $raw );
			return array( $v, '' );
		case 'telefon':
			$v = sanitize_text_field( $raw );
			return array( $v, strlen( wp_bip_digits( $v ) ) >= 9 ? '' : __( 'Numer telefonu powinien mieć co najmniej 9 cyfr.', 'wp-bip' ) );
		case 'email':
			$v = sanitize_email( $raw );
			return array( $v, is_email( $v ) ? '' : __( 'Adres e-mail jest nieprawidłowy.', 'wp-bip' ) );
		case 'nip':
			$v = wp_bip_digits( $raw );
			return array( $v, wp_bip_valid_nip( $v ) ? '' : __( 'NIP jest nieprawidłowy (sprawdź cyfry - suma kontrolna się nie zgadza).', 'wp-bip' ) );
		case 'regon':
			$v = wp_bip_digits( $raw );
			return array( $v, wp_bip_valid_regon( $v ) ? '' : __( 'REGON jest nieprawidłowy (9 lub 14 cyfr, suma kontrolna się nie zgadza).', 'wp-bip' ) );
		case 'konto':
			$v = wp_bip_digits( preg_replace( '/^PL/i', '', $raw ) );
			return array( $v, wp_bip_valid_nrb( $v ) ? '' : __( 'Numer konta jest nieprawidłowy (26 cyfr, suma kontrolna się nie zgadza).', 'wp-bip' ) );
		case 'edoreczenia':
			$v = strtoupper( preg_replace( '/\s+/', '', $raw ) );
			return array( $v, preg_match( '/^AE:PL-\d{5}-\d{5}-[A-Z]{5}-\d{2}$/', $v ) ? '' : __( 'Adres do e-Doręczeń powinien mieć postać AE:PL-12345-67890-ABCDE-12.', 'wp-bip' ) );
		case 'godziny':
			$v = sanitize_textarea_field( $raw );
			return array( $v, '' );
	}
	return array( sanitize_text_field( $raw ), '' );
}

/**
 * Sanityzacja pól przy zapisie ustawień: puste lub błędne pole - komunikat i zachowanie poprzedniej wartości.
 *
 * @param array $input    Dane z formularza.
 * @param array $previous Zapisane ustawienia.
 */
function wp_bip_dane_sanitize( array $input, array $previous ): array {
	static $reported = false; // Przy pierwszym zapisie WordPress wywołuje sanityzację dwukrotnie.
	$out = array();
	foreach ( wp_bip_dane_fields() as $key => [ $label ] ) {
		$raw = (string) ( $input[ $key ] ?? '' );
		if ( '' === trim( $raw ) ) {
			$out[ $key ] = '';
			if ( ! $reported ) {
				/* translators: %s: nazwa pola */
				add_settings_error( 'wp_bip', 'wp_bip_' . $key, sprintf( __( 'Pole „%s” jest obowiązkowe.', 'wp-bip' ), $label ) );
			}
			continue;
		}
		[ $value, $error ] = wp_bip_dane_check( $key, $raw );
		if ( $error ) {
			$out[ $key ] = (string) ( $previous[ $key ] ?? '' );
			if ( ! $reported ) {
				add_settings_error( 'wp_bip', 'wp_bip_' . $key, $error . ' ' . __( 'Pozostawiono poprzednią wartość.', 'wp-bip' ) );
			}
			continue;
		}
		$out[ $key ] = $value;
	}
	$reported = true;
	return $out;
}

/**
 * Brakujące dane (nazwy pól).
 *
 * @return string[]
 */
function wp_bip_dane_missing(): array {
	$missing = array();
	foreach ( wp_bip_dane_fields() as $key => [ $label ] ) {
		if ( '' === (string) wp_bip_option( $key ) ) {
			$missing[] = $label;
		}
	}
	return $missing;
}

/**
 * Wartość do wyświetlenia (konto w grupach cyfr jak na dokumentach bankowych).
 */
function wp_bip_dane_display( string $key, string $value ): string {
	if ( 'konto' === $key && 26 === strlen( $value ) ) {
		return substr( $value, 0, 2 ) . ' ' . implode( ' ', str_split( substr( $value, 2 ), 4 ) );
	}
	return $value;
}

/**
 * Wiersze formularza w ustawieniach BIP.
 */
function wp_bip_dane_settings_rows( array $settings, string $name ): void {
	foreach ( wp_bip_dane_fields() as $key => [ $label, , $hint, $type ] ) {
		$id    = 'bip-dane-' . $key;
		$value = wp_bip_dane_display( $key, (string) ( $settings[ $key ] ?? '' ) );
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?> <span class="wp-bip-req" aria-hidden="true">*</span></label></th>
			<td>
				<?php if ( 'textarea' === $type ) : ?>
					<textarea class="large-text" rows="2" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" required aria-describedby="<?php echo esc_attr( $id ); ?>-opis"><?php echo esc_textarea( $value ); ?></textarea>
				<?php else : ?>
					<input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $value ); ?>" required aria-describedby="<?php echo esc_attr( $id ); ?>-opis" autocomplete="off" spellcheck="false"<?php echo in_array( $key, array( 'nip', 'regon', 'konto' ), true ) ? ' inputmode="numeric"' : ''; ?>>
				<?php endif; ?>
				<p class="description" id="<?php echo esc_attr( $id ); ?>-opis"><?php echo esc_html( $hint ); ?></p>
			</td>
		</tr>
		<?php
	}
}

/**
 * Informacje o jednostce w panelu bocznym (lista opisów: etykieta z ikoną + wartość; telefon i e-mail jako odnośniki).
 */
function wp_bip_dane_html(): string {
	$rows = array();
	foreach ( wp_bip_dane_fields() as $key => [ $label, $icon ] ) {
		$value = (string) wp_bip_option( $key );
		if ( '' !== $value ) {
			$rows[] = array( $label, $icon, $key, wp_bip_dane_display( $key, $value ) );
		}
	}
	if ( ! $rows ) {
		return '';
	}
	$html = '<dl class="bip-dane">';
	foreach ( $rows as [ $label, $icon, $key, $value ] ) {
		switch ( $key ) {
			case 'podmiot_adres':
				$value_html = '<strong>' . esc_html( wp_bip_podmiot() ) . '</strong><br>' . nl2br( esc_html( $value ), false );
				break;
			case 'telefon':
				$tel        = wp_bip_digits( preg_split( '/[,;]/', $value )[0] );
				$tel        = 9 === strlen( $tel ) ? '+48' . $tel : '+' . ltrim( $tel, '0' );
				$value_html = '<a href="tel:' . esc_attr( $tel ) . '">' . esc_html( $value ) . '</a>';
				break;
			case 'email':
				$value_html = '<a href="' . esc_attr( 'mailto:' . antispambot( $value ) ) . '">' . esc_html( antispambot( $value ) ) . '</a>';
				break;
			default:
				$value_html = nl2br( esc_html( $value ), false );
		}
		$html .= '<div class="bip-dane__row">'
			. '<dt>' . wp_bip_icon( $icon ) . '<span>' . esc_html( $label ) . '</span></dt>'
			. '<dd>' . $value_html . '</dd>'
			. '</div>';
	}
	return $html . '</dl>';
}

/**
 * Jednorazowe przeniesienie dawnych danych kontaktowych (HTML z edytora, opcja bip_contact_data) do pól:
 * telefon (odnośnik tel: albo „tel.”), e-mail (mailto: albo adres w tekście), adres (pozostałe wiersze bez nazwy).
 * Wpisane już wartości nie są nadpisywane; po przeniesieniu stara opcja jest usuwana.
 * Uruchamiane przy wejściu administratora do panelu albo skryptem aktualizacji (wp eval-file).
 *
 * @return bool Czy dane zostały przeniesione.
 */
function wp_bip_migrate_contact_data(): bool {
	$html = (string) get_option( 'bip_contact_data', '' );
	if ( '' === trim( $html ) ) {
		return false;
	}
	$settings = (array) get_option( WP_BIP_OPTION, array() );
	$lines    = array_values( array_filter( array_map( 'trim', explode( "\n", html_entity_decode( wp_strip_all_tags( str_ireplace( array( '<br>', '<br/>', '<br />', '</p>' ), "\n", $html ) ), ENT_QUOTES ) ) ) ) );
	// Dane inspektora ochrony danych (IOD) nie są danymi podmiotu - wszystko od nagłówka IOD pomijamy
	// (powinny być na stronie RODO).
	foreach ( $lines as $i => $line ) {
		if ( preg_match( '/^(inspektor|iod\b|ochrona danych|dane kontaktowe (do )?(inspektora|iod))/iu', $line ) ) {
			$lines = array_slice( $lines, 0, $i );
			$html  = implode( "\n", $lines );
			break;
		}
	}

	if ( empty( $settings['telefon'] ) ) {
		if ( preg_match( '/href="tel:([^"]+)"/i', $html, $m ) || preg_match( '/tel\.?:?\s*([+\d][\d\s-]{7,})/iu', implode( "\n", $lines ), $m ) ) {
			$settings['telefon'] = trim( $m[1] );
		}
	}
	if ( empty( $settings['email'] ) ) {
		if ( preg_match( '/href="mailto:([^"?]+)/i', $html, $m ) || preg_match( '/([\w.+-]+@[\w-]+(?:\.[\w-]+)+)/', $html, $m ) ) {
			$settings['email'] = sanitize_email( html_entity_decode( $m[1] ) );
		}
	}
	// NIP, REGON, konto, e-Doręczenia i godziny otwarcia - tylko gdy wartość przechodzi walidację pola.
	$labeled = array(
		'nip'         => '/^NIP\b\W*(.+)$/iu',
		'regon'       => '/^REGON\b\W*(.+)$/iu',
		'konto'       => '/^(?:nr\.?\s*)?(?:konta|konto|rachunek|rachunku|nr rachunku|numer rachunku|bank)\b[^0-9P]*((?:PL)?[\d\s]{26,40})$/iu',
		'edoreczenia' => '/(AE:PL-[\dA-Z\s-]{20,})/iu',
	);
	$used = array();
	foreach ( $labeled as $key => $pattern ) {
		if ( ! empty( $settings[ $key ] ) ) {
			continue;
		}
		foreach ( $lines as $i => $line ) {
			if ( preg_match( $pattern, $line, $m ) ) {
				list( $value, $error ) = wp_bip_dane_check( $key, $m[1] );
				if ( '' === $error ) {
					$settings[ $key ] = $value;
					$used[]           = $i;
				}
				break;
			}
		}
	}
	if ( empty( $settings['godziny'] ) ) {
		$hours = array();
		foreach ( $lines as $i => $line ) {
			if ( preg_match( '/\d{1,2}[:.]\d{2}\s*[-–]\s*\d{1,2}[:.]\d{2}/u', $line ) ) {
				$hours[] = trim( preg_replace( '/^godziny\s+(pracy|otwarcia|urzędowania)\s*:?\s*/iu', '', $line ) );
				$used[]  = $i;
			}
		}
		$settings['godziny'] = implode( "\n", array_filter( $hours ) );
	}
	if ( empty( $settings['podmiot_adres'] ) ) {
		$address = array_filter(
			$lines,
			fn ( $line, $i ) => ! in_array( $i, $used, true )
				&& ! preg_match( '/(^tel|^fax|^faks|^e-?mail|^mail|@|^NIP\b|^REGON\b|^KRS\b|^godziny|AE:PL-|\d{2}\s?\d{4}\s?\d{4}\s?\d{4}\s?\d{4}\s?\d{4}\s?\d{4})/iu', $line ),
			ARRAY_FILTER_USE_BOTH
		);
		// Początkowe wiersze bez cyfr to nazwa podmiotu (bywa w kilku wierszach) - nazwa jest dodawana automatycznie,
		// więc z adresu ją usuwamy; gdy pole nazwy jest puste, trafia do niego.
		$name = array();
		while ( $address && ! preg_match( '/\d/', reset( $address ) ) ) {
			$name[] = array_shift( $address );
		}
		if ( $name && empty( $settings['podmiot_nazwa'] ) ) {
			$settings['podmiot_nazwa'] = trim( preg_replace( '/\s+/u', ' ', implode( ' ', $name ) ) );
		}
		$settings['podmiot_adres'] = implode( "\n", $address );
	}
	// Zapis z pominięciem walidacji formularza (dane z poprzedniego motywu) - filtr zdejmowany tylko na czas zapisu.
	global $wp_filter;
	$hook    = 'sanitize_option_' . WP_BIP_OPTION;
	$saved   = $wp_filter[ $hook ] ?? null;
	unset( $wp_filter[ $hook ] );
	update_option( WP_BIP_OPTION, $settings );
	if ( $saved ) {
		$wp_filter[ $hook ] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	}
	delete_option( 'bip_contact_data' );
	set_transient( 'wp_bip_contact_migrated', 1, DAY_IN_SECONDS );
	return true;
}
add_action(
	'admin_init',
	function () {
		if ( current_user_can( 'manage_options' ) ) {
			wp_bip_migrate_contact_data();
		}
	},
	20
);
add_action(
	'admin_notices',
	function () {
		if ( ! get_transient( 'wp_bip_contact_migrated' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		delete_transient( 'wp_bip_contact_migrated' );
		echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Dane kontaktowe z dawnego edytora przeniesiono do pól adres, telefon i e-mail w BIP → Ustawienia → Dane identyfikacyjne podmiotu. Sprawdź je.', 'wp-bip' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wp-bip' ) ) . '">' . esc_html__( 'Ustawienia BIP', 'wp-bip' ) . '</a></p></div>';
	}
);
