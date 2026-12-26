/**
 * Odchudza theme/vendor po `composer install`: zostawia tylko krój DejaVu Sans (4 odmiany),
 * dane kodów QR do wersji 10, usuwa dokumentację, testy i pliki narzędziowe. mPDF z pełnym zestawem fontów waży ~95 MB.
 */
import { readdirSync, rmSync, statSync, existsSync, writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const VENDOR = join( dirname( fileURLToPath( import.meta.url ) ), '..', 'theme', 'vendor' );
const FONTS = join( VENDOR, 'mpdf', 'mpdf', 'ttfonts' );
const KEEP_FONTS = new Set( [ 'DejaVuSans.ttf', 'DejaVuSans-Bold.ttf', 'DejaVuSans-Oblique.ttf', 'DejaVuSans-BoldOblique.ttf', 'DejaVuinfo.txt' ] );
const JUNK = /^(\.github|\.gitattributes|\.gitignore|\.editorconfig|tests?|docs?|examples?|phpunit\.xml(\.dist)?|phpstan.*|CHANGELOG.*|CONTRIBUTING.*|UPGRADE.*|\.php-cs-fixer.*|Makefile)$/i;

if ( existsSync( FONTS ) ) {
	for ( const file of readdirSync( FONTS ) ) {
		if ( ! KEEP_FONTS.has( file ) ) {
			rmSync( join( FONTS, file ), { force: true } );
		}
	}
}

( function walk( dir, depth ) {
	for ( const entry of readdirSync( dir ) ) {
		const path = join( dir, entry );
		if ( depth <= 2 && JUNK.test( entry ) ) {
			rmSync( path, { recursive: true, force: true } );
			continue;
		}
		if ( depth < 2 && statSync( path ).isDirectory() ) {
			walk( path, depth + 1 );
		}
	}
} )( VENDOR, 0 );

// Kody QR (weryfikacja dwuetapowa) mieszczą się w wersji 10 - dane większych wersji (ok. 7 MB) są zbędne.
// Adres otpauth:// jest do tego przycinany (WP_BIP_QR_BYTES w inc/bip/dwuetapowa.php) - zmieniać razem.
const QR_DATA = join( VENDOR, 'mpdf', 'qrcode', 'data' );
if ( existsSync( QR_DATA ) ) {
	for ( const file of readdirSync( QR_DATA ) ) {
		const version = /^(?:modele|qrvfr|qrv)(\d+)/.exec( file );
		if ( version && Number( version[ 1 ] ) > 10 ) {
			rmSync( join( QR_DATA, file ), { force: true } );
		}
	}
}

// Pliki uruchamialne z WWW (na serwerach bez .htaccess, np. nginx) i narzędzia deweloperskie bibliotek.
for ( const rel of [
	[ 'mpdf', 'mpdf', 'data', 'out.php' ],
	[ 'mpdf', 'mpdf', 'src', 'functions-dev.php' ],
	[ 'paragonie', 'random_compat', 'other' ],
	[ 'paragonie', 'random_compat', 'build-phar.sh' ],
	[ 'paragonie', 'random_compat', 'psalm-autoload.php' ],
	[ 'paragonie', 'random_compat', 'psalm.xml' ],
] ) {
	rmSync( join( VENDOR, ...rel ), { recursive: true, force: true } );
}

// Bez metadanych composera (ujawniają wersje bibliotek) i bez dostępu do vendor/ przez WWW - biblioteki są ładowane z dysku.
rmSync( join( VENDOR, 'composer', 'installed.json' ), { force: true } );
writeFileSync( join( VENDOR, '.htaccess' ), 'Require all denied\n' );

console.log( '[wp-bip] vendor odchudzony' );
