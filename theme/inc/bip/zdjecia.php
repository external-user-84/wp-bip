<?php
/**
 * Zdjęcia wgrywane do BIP:
 * - bez metadanych (RODO): z oryginału znikają EXIF i XMP – współrzędne GPS, model i numer seryjny aparatu
 *   lub telefonu, autor, data, opisy, miniatura. WordPress czyści metadane tylko w mniejszych wersjach zdjęcia,
 *   a oryginał (np. zdjęcie nieruchomości z telefonu urzędnika) zostawia bez zmian.
 *   Bezstratnie: usuwane są całe segmenty pliku, obraz nie jest ponownie kompresowany (skany zachowują jakość).
 *   Obrót z EXIF zostaje (minimalny blok EXIF z samą orientacją). JPEG, PNG i WebP; wyłączenie: filtr wp_bip_strip_metadata.
 * - mniejsze wersje zdjęć JPEG (miniatury, rozmiary w treści) jako WebP – kilkadziesiąt procent mniej danych;
 *   plik załącznika (oryginał albo jego wersja „-scaled”) zostaje w swoim formacie. Wyłączenie: filtr wp_bip_webp_sizes.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'wp_handle_upload',
	function ( array $upload ) {
		if ( empty( $upload['file'] ) || empty( $upload['type'] ) || ! apply_filters( 'wp_bip_strip_metadata', true, $upload ) ) {
			return $upload;
		}
		wp_bip_strip_metadata( $upload['file'], $upload['type'] );
		return $upload;
	}
);

/**
 * Usunięcie metadanych z pliku obrazu (w miejscu). Zwraca true, gdy plik został zmieniony.
 */
function wp_bip_strip_metadata( string $file, string $mime ): bool {
	$data = is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( false === $data ) {
		return false;
	}
	switch ( $mime ) {
		case 'image/jpeg':
			$clean = wp_bip_strip_jpeg( $data );
			break;
		case 'image/png':
			$clean = wp_bip_strip_png( $data );
			break;
		case 'image/webp':
			$clean = wp_bip_strip_webp( $data );
			break;
		default:
			return false;
	}
	if ( null === $clean || $clean === $data ) {
		return false;
	}
	return false !== file_put_contents( $file, $clean ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/**
 * JPEG: bez APP1 (EXIF, XMP), APP13 (IPTC) i komentarzy. Zostają APP0 (JFIF), APP2 (profil kolorów ICC),
 * APP14 (Adobe – kolory CMYK) i dane obrazu. Uszkodzony plik – null (bez zmian).
 */
function wp_bip_strip_jpeg( string $data ): ?string {
	if ( ! str_starts_with( $data, "\xFF\xD8" ) ) {
		return null;
	}
	$kept        = array();
	$orientation = 1;
	$pos         = 2;
	$len         = strlen( $data );
	while ( $pos + 4 <= $len && "\xFF" === $data[ $pos ] && 0xDA !== ord( $data[ $pos + 1 ] ) ) {
		$marker  = ord( $data[ $pos + 1 ] );
		$size    = unpack( 'n', substr( $data, $pos + 2, 2 ) )[1];
		$segment = substr( $data, $pos, $size + 2 );
		if ( $size < 2 || strlen( $segment ) !== $size + 2 ) {
			return null;
		}
		if ( 0xE1 === $marker && "Exif\0\0" === substr( $segment, 4, 6 ) ) {
			$orientation = wp_bip_exif_orientation( substr( $segment, 10 ) );
		}
		if ( ! in_array( $marker, array( 0xE1, 0xED, 0xFE ), true ) ) {
			$kept[] = $segment;
		}
		$pos += $size + 2;
	}
	// Bez znacznika początku danych obrazu (SOS) plik jest uszkodzony albo nietypowy – zostaje bez zmian.
	if ( $pos + 4 > $len || "\xFF\xDA" !== substr( $data, $pos, 2 ) ) {
		return null;
	}
	// Orientacja zaraz po JFIF (APP0) albo na początku pliku – tam szukają jej przeglądarki i WordPress.
	$at = $kept && "\xFF\xE0" === substr( $kept[0], 0, 2 ) ? 1 : 0;
	array_splice( $kept, $at, 0, array( wp_bip_exif_orientation_segment( $orientation ) ) );
	return "\xFF\xD8" . implode( '', $kept ) . substr( $data, $pos );
}

/**
 * Orientacja (znacznik 0x0112) z bloku TIFF w EXIF; 1, gdy brak.
 */
function wp_bip_exif_orientation( string $tiff ): int {
	$order = substr( $tiff, 0, 2 );
	if ( 'II' !== $order && 'MM' !== $order ) {
		return 1;
	}
	$u16 = fn ( int $at ) => strlen( $tiff ) >= $at + 2 ? unpack( 'II' === $order ? 'v' : 'n', substr( $tiff, $at, 2 ) )[1] : 0;
	$u32 = fn ( int $at ) => strlen( $tiff ) >= $at + 4 ? unpack( 'II' === $order ? 'V' : 'N', substr( $tiff, $at, 4 ) )[1] : 0;
	$ifd = $u32( 4 );
	for ( $i = 0, $n = $u16( $ifd ); $i < $n && $i < 500; $i++ ) {
		$entry = $ifd + 2 + $i * 12;
		if ( 0x0112 === $u16( $entry ) ) {
			$value = $u16( $entry + 8 );
			return $value >= 1 && $value <= 8 ? $value : 1;
		}
	}
	return 1;
}

/**
 * Minimalny segment APP1 z samą orientacją (pusty, gdy zdjęcie nie jest obrócone).
 */
function wp_bip_exif_orientation_segment( int $orientation ): string {
	if ( 1 === $orientation ) {
		return '';
	}
	$tiff = "MM\x00\x2A" . pack( 'N', 8 ) . pack( 'n', 1 ) . pack( 'nnNn', 0x0112, 3, 1, $orientation ) . "\x00\x00" . pack( 'N', 0 );
	return "\xFF\xE1" . pack( 'n', strlen( $tiff ) + 8 ) . "Exif\0\0" . $tiff;
}

/**
 * PNG: bez bloków eXIf, tEXt, zTXt, iTXt (EXIF, XMP, opisy, autor) i tIME. Profil kolorów (iCCP) zostaje.
 */
function wp_bip_strip_png( string $data ): ?string {
	if ( ! str_starts_with( $data, "\x89PNG\r\n\x1A\n" ) ) {
		return null;
	}
	$out = substr( $data, 0, 8 );
	$pos = 8;
	$len = strlen( $data );
	while ( $pos + 12 <= $len ) {
		$size  = unpack( 'N', substr( $data, $pos, 4 ) )[1];
		$type  = substr( $data, $pos + 4, 4 );
		$chunk = substr( $data, $pos, $size + 12 );
		if ( strlen( $chunk ) !== $size + 12 ) {
			return null;
		}
		if ( ! in_array( $type, array( 'eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME' ), true ) ) {
			$out .= $chunk;
		}
		$pos += $size + 12;
		if ( 'IEND' === $type ) {
			return $out;
		}
	}
	return null;
}

/**
 * WebP: bez bloków EXIF i XMP (z wyzerowaniem ich flag w VP8X). Obrót w WebP nie jest zapisywany w EXIF.
 */
function wp_bip_strip_webp( string $data ): ?string {
	if ( ! str_starts_with( $data, 'RIFF' ) || 'WEBP' !== substr( $data, 8, 4 ) ) {
		return null;
	}
	$body = '';
	$pos  = 12;
	$len  = strlen( $data );
	while ( $pos + 8 <= $len ) {
		$type  = substr( $data, $pos, 4 );
		$size  = unpack( 'V', substr( $data, $pos + 4, 4 ) )[1];
		$chunk = substr( $data, $pos, 8 + $size + ( $size % 2 ) );
		if ( strlen( $chunk ) < 8 + $size ) {
			return null;
		}
		if ( 'VP8X' === $type && $size >= 1 ) {
			$chunk[8] = chr( ord( $chunk[8] ) & ~0x0C ); // Flagi: bit 3 – EXIF, bit 2 – XMP.
		}
		if ( 'EXIF' !== $type && 'XMP ' !== $type ) {
			$body .= $chunk;
		}
		$pos += 8 + $size + ( $size % 2 );
	}
	return 'RIFF' . pack( 'V', strlen( $body ) + 4 ) . 'WEBP' . $body;
}

/*
 * Mniejsze wersje zdjęć JPEG zapisywane jako WebP (WordPress robi to sam po wskazaniu formatu; edytor obrazów
 * musi obsługiwać WebP – inaczej WordPress zostaje przy JPEG).
 */
add_filter(
	'image_editor_output_format',
	function ( array $formats, $filename = null ) {
		// Tylko mniejsze wersje (zapisywane bez nazwy pliku). Z nazwą WordPress pyta o plik załącznika: oryginał,
		// wersję pomniejszoną do 2560 px („-scaled”) albo obróconą – te zostają w formacie wgranego pliku.
		if ( is_string( $filename ) && '' !== $filename ) {
			return $formats;
		}
		if ( apply_filters( 'wp_bip_webp_sizes', true ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			$formats['image/jpeg'] = 'image/webp';
		}
		return $formats;
	},
	10,
	2
);
