<?php
/**
 * Polska typografia (ustawienie „typografia”): twarde spacje, żeby na końcu wiersza nie zostawały jednoliterowe
 * wyrazy („w”, „z”, „i”), skróty przed liczbą lub nazwą („art. 8”, „ust. 3”, „pkt 4”, „§ 11”, „ul. Polna”, „nr 12”)
 * i półpauza, a liczba nie odrywała się od jednostki („12 r.”, „150 zł”, „3 ha”, „5 marca”).
 *
 * Działa na gotowym HTML-u strony (motyw, treść, widżety), wyłącznie na tekście - bez znaczników, atrybutów,
 * skryptów, stylów i kodu. Treść w bazie i rejestr zmian się nie zmieniają; tekst skopiowany ze strony ma w tych
 * miejscach twardą spację (U+00A0).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Twarde spacje w zwykłym tekście (bez HTML-a).
 */
function wp_bip_typography_text( string $text ): string {
	static $patterns = null;
	if ( null === $patterns ) {
		$nbsp  = "\u{00A0}";
		$short = '[aiouwzAIOUWZ]|we|ze|ul\.|al\.|pl\.|os\.|nr|Nr|tel\.|godz\.|ok\.|im\.|dn\.|tzw\.|np\.|ws\.|art\.|Art\.|ust\.|pkt|lit\.|poz\.|rozdz\.|§|§§|Dz\.\s?U\.|Dz\.\s?Urz\.';
		$patterns = array(
			// Krótkie słowo + spacja → twarda spacja (na początku tekstu, po spacji, nawiasie lub cudzysłowie).
			'/(^|[\s(\[„"«»\x{00A0}])(' . $short . ')[ \t]+(?=\S)/u' => '$1$2' . $nbsp,
			// Liczba + jednostka, skrót lub miesiąc.
			'/(\d)[ \t]+(r\.|rok|roku|zł|gr|tys\.|mln|mld|km|m|m2|m²|ha|cm|kg|t|godz\.|min|%|stycznia|lutego|marca|kwietnia|maja|czerwca|lipca|sierpnia|września|października|listopada|grudnia)(?=[\s,.;:)!?]|$)/u' => '$1' . $nbsp . '$2',
			// Półpauza i pauza nie zaczynają wiersza.
			'/[ \t]+([-–—])(?=[ \t])/u' => $nbsp . '$1',
		);
	}
	// Dwa przebiegi łapią sąsiednie krótkie słowa („i w domu”, „a z nami”).
	for ( $i = 0; $i < 2; $i++ ) {
		$text = (string) preg_replace( array_keys( $patterns ), array_values( $patterns ), $text );
	}
	return $text;
}

/**
 * Twarde spacje w HTML-u: tylko tekst między znacznikami, z pominięciem skryptów, stylów, kodu i pól formularzy.
 */
function wp_bip_typography_html( string $html ): string {
	if ( '' === $html || ! str_contains( $html, ' ' ) ) {
		return $html;
	}
	$parts = preg_split( '/(<!--.*?-->|<[^>]*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) ) {
		return $html;
	}
	$skip = 0;
	foreach ( $parts as $i => $part ) {
		if ( '' === $part ) {
			continue;
		}
		if ( '<' === $part[0] ) {
			if ( preg_match( '#^<(/?)(script|style|pre|code|textarea|svg|title|noscript|kbd|samp)\b#i', $part, $m ) ) {
				$skip += '/' === $m[1] ? -1 : ( str_ends_with( rtrim( $part ), '/>' ) ? 0 : 1 );
				$skip  = max( 0, $skip );
			}
			continue;
		}
		if ( 0 === $skip ) {
			$parts[ $i ] = wp_bip_typography_text( $part );
		}
	}
	return implode( '', $parts );
}

// Cała strona (front) - bufor wyjścia przetwarzany po wygenerowaniu. PDF, kanały, REST i mapy XML kończą się wcześniej.
add_action(
	'template_redirect',
	function () {
		if ( ! wp_bip_option( 'typografia' ) || is_admin() || is_feed() || is_embed() || wp_doing_ajax() || is_customize_preview() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		ob_start( fn ( string $html ) => wp_bip_typography_html( $html ) );
	},
	999
);
