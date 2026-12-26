<?php
/**
 * Nazwy wgrywanych plików: bez polskich znaków, spacji i znaków specjalnych, małymi literami
 * („Uchwała nr 12 (2025).PDF” → „uchwala_nr_12_2025.pdf”). Ułatwia linkowanie i archiwizację.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'sanitize_file_name',
	function ( string $filename, string $raw ) {
		$raw  = html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' );
		$info = pathinfo( $raw );
		$ext  = isset( $info['extension'] ) ? strtolower( preg_replace( '/[^A-Za-z0-9]/', '', $info['extension'] ) ) : '';
		$name = remove_accents( (string) ( $info['filename'] ?? $raw ) );
		$name = strtolower( $name );
		$name = preg_replace( '/[^a-z0-9]+/', '_', $name );
		$name = trim( (string) $name, '_' );
		if ( '' === $name ) {
			$name = 'plik_' . wp_date( 'Ymd_His' );
		}
		// Rozszerzenie sprawdza WordPress (dozwolone typy MIME); tutaj tylko normalizujemy zapis.
		return '' !== $ext ? $name . '.' . $ext : $name;
	},
	10,
	2
);
