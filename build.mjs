/**
 * Build motywu „wp-bip”.
 *
 *   node build.mjs            - produkcyjny build do theme/assets/dist
 *   node build.mjs --dev      - bez minifikacji i PurgeCSS, z mapami źródeł
 *   node build.mjs --deploy   - build + synchronizacja theme/ -> wp-content/themes/wp-bip
 *   node build.mjs --watch    - przebudowa po każdej zmianie w src/ lub theme/
 *   node build.mjs --zip      - build + paczka dist/wp-bip-<wersja>.zip do dystrybucji
 */
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync, watch } from 'node:fs';
import { basename, dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import * as sass from 'sass';
import postcss from 'postcss';
import autoprefixer from 'autoprefixer';
import purgecss from '@fullhuman/postcss-purgecss';
import * as esbuild from 'esbuild';

const ROOT = dirname( fileURLToPath( import.meta.url ) );
const SRC = join( ROOT, 'src' );
const THEME = join( ROOT, 'theme' );
const DIST = join( THEME, 'assets', 'dist' );
// Katalog motywu dla --deploy: zmienna WP_BIP_TARGET albo układ katalogów serwera deweloperskiego.
const TARGET = process.env.WP_BIP_TARGET || join( ROOT, '..', '..', 'public_html', 'wp-content', 'themes', 'wp-bip' );

const args = new Set( process.argv.slice( 2 ) );
const DEV = args.has( '--dev' );
const DEPLOY = args.has( '--deploy' );
const WATCH = args.has( '--watch' );
const ZIP = args.has( '--zip' );

// Usuwanie nieużywanych reguł z theme.css. Klasy z treści w bazie - content-classes.html (npm run content-classes),
// plus wzorce klas nadawanych przez WordPress (edytor, galerie, wyrównania) i skrypty motywu.
const PURGE = {
	content: [
		join( THEME, '**/*.php' ),
		join( SRC, 'js/**/*.js' ),
		...( existsSync( join( ROOT, 'content-classes.html' ) ) ? [ join( ROOT, 'content-classes.html' ) ] : [] ),
	],
	skippedContentGlobs: [ '**/vendor/**' ],
	safelist: {
		// Klasy nadawane przez WordPress (edytor, galerie, wyrównania, widżety) i stany ustawiane skryptem.
		standard: [ /^align(left|right|center|wide|full|none)$/, /^(wp-|size-|attachment|gallery|current|screen-reader|sticky|has-|is-|js|no-js|blocks-gallery|widget)/ ],
		deep: [ /^entry-content$/, /^bip-widgets$/, /^bip-contact$/ ],
	},
	defaultExtractor: ( content ) => content.match( /[\w-/:%.]+(?<!:)/g ) || [],
	variables: false,
	keyframes: true,
	fontFace: false,
};
const PURGED = new Set( [ 'theme.css' ] );

const STYLES = {
	'theme.css': 'scss/theme.scss',
	'editor.css': 'scss/editor.scss',
	'admin.css': 'scss/admin.scss',
};
const SCRIPTS = {
	'theme.js': 'js/theme.js',
	'admin.js': 'js/admin.js',
};

async function buildStyles() {
	for ( const [ out, src ] of Object.entries( STYLES ) ) {
		const result = sass.compile( join( SRC, src ), {
			style: DEV ? 'expanded' : 'compressed',
			sourceMap: DEV,
			loadPaths: [ join( ROOT, 'node_modules' ) ],
			quietDeps: true,
			// Bootstrap 5.3 wciąż używa @import i starych funkcji kolorów.
			silenceDeprecations: [ 'import', 'global-builtin', 'color-functions', 'if-function' ],
		} );
		const plugins = [ autoprefixer ];
		if ( ! DEV && PURGED.has( out ) ) {
			plugins.push( purgecss( PURGE ) );
		}
		const processed = await postcss( plugins ).process( result.css, {
			from: undefined,
			map: DEV ? { prev: result.sourceMap, inline: true } : false,
		} );
		writeFileSync( join( DIST, out ), processed.css );
	}
}

async function buildScripts() {
	await esbuild.build( {
		entryPoints: Object.fromEntries(
			Object.entries( SCRIPTS ).map( ( [ out, src ] ) => [ out.replace( /\.js$/, '' ), join( SRC, src ) ] )
		),
		outdir: DIST,
		bundle: true,
		format: 'iife',
		target: [ 'es2019' ],
		minify: ! DEV,
		sourcemap: DEV ? 'inline' : false,
		legalComments: 'none',
		logLevel: 'warning',
	} );
}

function deploy() {
	// rsync --delete: katalog musi być katalogiem wp-bip w istniejącym wp-content/themes.
	if ( basename( TARGET ) !== 'wp-bip' || basename( dirname( TARGET ) ) !== 'themes' || ! existsSync( dirname( TARGET ) ) ) {
		throw new Error( `[wp-bip] --deploy: ustaw WP_BIP_TARGET na …/wp-content/themes/wp-bip (teraz: ${ TARGET })` );
	}
	mkdirSync( TARGET, { recursive: true } );
	execFileSync( 'rsync', [ '-a', '--delete', '--exclude=.DS_Store', `${ THEME }/`, `${ TARGET }/` ], { stdio: 'inherit' } );
}

function zip() {
	const version = readFileSync( join( THEME, 'style.css' ), 'utf8' ).match( /^\s*Version:\s*(\S+)/m )?.[ 1 ] ?? 'dev';
	const out = join( ROOT, 'dist' );
	const stage = join( out, 'wp-bip' );
	// Tylko własny katalog roboczy i paczka tej wersji - inne pliki w dist/ (np. starsze wydania) zostają.
	rmSync( stage, { recursive: true, force: true } );
	rmSync( join( out, `wp-bip-${ version }.zip` ), { force: true } );
	mkdirSync( stage, { recursive: true } );
	execFileSync( 'rsync', [ '-a', '--exclude=.DS_Store', `${ THEME }/`, `${ stage }/` ], { stdio: 'inherit' } );
	execFileSync( 'zip', [ '-qr', `wp-bip-${ version }.zip`, 'wp-bip' ], { cwd: out, stdio: 'inherit' } );
	rmSync( stage, { recursive: true, force: true } );
	console.log( `[wp-bip] paczka dist/wp-bip-${ version }.zip` );
}

async function run() {
	const started = Date.now();
	if ( ! existsSync( join( THEME, 'vendor', 'autoload.php' ) ) ) {
		console.warn( '[wp-bip] brak theme/vendor - uruchom `npm run vendor` (PDF nie zadziała)' );
	}
	mkdirSync( DIST, { recursive: true } );
	await Promise.all( [ buildStyles(), buildScripts() ] );
	if ( DEPLOY ) {
		deploy();
	}
	if ( ZIP ) {
		zip();
	}
	console.log( `[wp-bip] build ${ DEV ? 'dev' : 'prod' }${ DEPLOY ? ' + deploy' : '' } - ${ Date.now() - started } ms` );
}

try {
	await run();
} catch ( error ) {
	console.error( error.formatted ?? error.message ?? error );
	if ( ! WATCH ) {
		process.exit( 1 );
	}
}

if ( WATCH ) {
	let timer;
	const rebuild = ( _event, file ) => {
		if ( file && String( file ).includes( 'assets/dist' ) ) {
			return;
		}
		clearTimeout( timer );
		timer = setTimeout( () => run().catch( ( e ) => console.error( e.formatted ?? e.message ?? e ) ), 150 );
	};
	watch( SRC, { recursive: true }, rebuild );
	watch( THEME, { recursive: true }, rebuild );
	console.log( '[wp-bip] obserwuję zmiany…' );
}
