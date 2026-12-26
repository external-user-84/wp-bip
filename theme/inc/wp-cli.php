<?php
/**
 * Polecenia wp-cli motywu (ładowane tylko w wierszu poleceń).
 *
 *   wp bip ustaw [klucz=wartość …]   – ustawienia BIP z tą samą walidacją co w panelu (inc/cli/ustaw.php)
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

WP_CLI::add_command(
	'bip ustaw',
	static function ( array $args ): void {
		require WP_BIP_DIR . '/inc/cli/ustaw.php';
	},
	array(
		'shortdesc' => 'Pokazuje albo zmienia ustawienia BIP (BIP → Ustawienia) z tą samą walidacją co formularz w panelu.',
		'longdesc'  => "Przykłady:\n  wp bip ustaw\n  wp bip ustaw typografia=0 pobieranie=1\n  wp bip ustaw \"ramki+=transmisja.example.pl\"\n  wp bip ustaw strona:dostepnosc=167",
	)
);
