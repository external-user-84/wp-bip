<?php
/**
 * WP BIP - motyw Biuletynu Informacji Publicznej.
 *
 * Plik tylko dołącza moduły z katalogu inc/. Funkcje motywu mają prefiks wp_bip_,
 * klucze meta wpisów - _bip_ (zgodność z danymi z poprzedniego motywu).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

define( 'WP_BIP_VERSION', '1.3.2' );
define( 'WP_BIP_DIR', get_template_directory() );
define( 'WP_BIP_URI', get_template_directory_uri() );

foreach ( array(
	'setup',
	'assets',
	'template-tags',
	'class-wp-bip-nav-walker',
	'security',
	'bip/ustawienia',
	'bip/dane-podmiotu',
	'bip/odnosniki',
	'bip/metryczka',
	'bip/zalaczniki',
	'bip/rejestr-zmian',
	'bip/pdf',
	'bip/redakcja',
	'bip/mapa-strony',
	'bip/strony-wymagane',
	'bip/edytor',
	'bip/konta',
	'bip/dwuetapowa',
	'bip/role',
	'bip/dziennik',
	'bip/bezpieczenstwo',
	'bip/naprawy',
	'bip/poczta',
	'bip/odwiedziny',
	'bip/pliki',
	'bip/tresc',
	'bip/zdjecia',
	'bip/bledy-404',
	'bip/kopie',
	'bip/seo',
	'bip/csp',
	'bip/typografia',
	'bip/tryb-ciemny',
	'bip/bledy-php',
	'bip/panel',
	'bip/aktualizacje',
) as $wp_bip_module ) {
	require_once WP_BIP_DIR . '/inc/' . $wp_bip_module . '.php';
}
unset( $wp_bip_module );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WP_BIP_DIR . '/inc/wp-cli.php';
}
