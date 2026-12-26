/**
 * Generuje theme/inc/icons-data.php – wybrane ikony Bootstrap Icons (MIT) jako treść <symbol> sprite'a SVG.
 * Uruchamiane ręcznie po zmianie listy: node scripts/icons.mjs
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const ICONS = {
	printer: 'printer',
	pdf: 'file-earmark-pdf',
	download: 'download',
	metryczka: 'file-earmark-text',
	historia: 'clock-history',
	szukaj: 'search',
	dom: 'house-door-fill',
	gora: 'arrow-up',
	strzalka: 'chevron-right',
	zewnetrzny: 'box-arrow-up-right',
	menu: 'list',
	zamknij: 'x-lg',
	info: 'info-circle',
	informacje: 'info-square',
	wdol: 'arrow-90deg-right',
	uwaga: 'exclamation-triangle',
	plik: 'file-earmark',
	wstecz: 'arrow-left',
	oko: 'eye',
	adres: 'geo-alt-fill',
	telefon: 'telephone-fill',
	email: 'envelope-at-fill',
	dokument: 'bookmark-fill',
	konto: 'credit-card-2-front-fill',
	koperta: 'envelope-fill',
	zegar: 'clock-fill',
	odtworz: 'play-circle-fill',
	mapa: 'map',
	ramka: 'window',
	slonce: 'sun-fill',
	ksiezyc: 'moon-stars-fill',
};

let php = "<?php\n/**\n * Ikony (Bootstrap Icons, licencja MIT) – plik generowany: node scripts/icons.mjs. Nie edytować ręcznie.\n *\n * @package WP_BIP\n */\n\ndefined( 'ABSPATH' ) || exit;\n\nreturn array(\n";
for ( const [ name, file ] of Object.entries( ICONS ) ) {
	const svg = readFileSync( join( ROOT, 'node_modules/bootstrap-icons/icons', `${ file }.svg` ), 'utf8' );
	const inner = svg.replace( /^[\s\S]*?<svg[^>]*>/, '' ).replace( /<\/svg>\s*$/, '' ).replace( /\s+/g, ' ' ).trim();
	php += `\t'${ name }' => '${ inner.replace( /'/g, "\\'" ) }',\n`;
}
php += ");\n";
writeFileSync( join( ROOT, 'theme/inc/icons-data.php' ), php );
console.log( `[wp-bip] ikony: ${ Object.keys( ICONS ).length }` );
