<?php
/**
 * Tryb ciemny.
 *
 * Domyślnie strona podąża za ustawieniem systemu i przeglądarki (prefers-color-scheme) – samym CSS-em, więc działa
 * także bez JavaScriptu. Przełącznik w pasku górnym zapisuje wybór w localStorage („wp-bip-motyw”); wybór taki sam
 * jak ustawienie systemu usuwa zapis i strona znów podąża za systemem. Skrypt w <head> ustawia <html data-theme>
 * przed narysowaniem strony (bez mignięcia jasnego tła) – pamięć podręczna stron nie przeszkadza, bo wybór jest
 * tylko po stronie przeglądarki. Kolory: src/scss/_colors.scss, obsługa przycisku: src/js/theme.js.
 * Wydruk i PDF są zawsze jasne.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

const WP_BIP_THEME_STORAGE = 'wp-bip-motyw';

/**
 * Atrybuty wyłączające skrypt motywu z „optymalizacji” wtyczek pamięci podręcznej: LiteSpeed Cache
 * (data-no-optimize – łączenie i minifikacja, data-no-defer – „Load JS Deferred/Delayed”), Autoptimize (data-noptimize),
 * Cloudflare Rocket Loader (data-cfasync). Opóźnienie do pierwszego ruchu myszy zostawiało <html class="no-js">:
 * przełącznik trybu był ukryty, a zapamiętany tryb ciemny włączał się z opóźnieniem. Skrypty motywu są małe
 * i już zoptymalizowane – nie ma czego zyskać.
 *
 * @return array<string,string>
 */
function wp_bip_no_optimize_attributes(): array {
	return array(
		'data-no-optimize' => '1',
		'data-no-defer'    => '1',
		'data-noptimize'   => '1',
		'data-cfasync'     => 'false',
	);
}

/**
 * Treść pierwszego skryptu w <head> – stała, więc CSP dopuszcza ją skrótem SHA-256 (bez 'unsafe-inline').
 */
function wp_bip_head_script(): string {
	return "(function(d){d.classList.replace('no-js','js');try{var t=localStorage.getItem('" . esc_js( WP_BIP_THEME_STORAGE ) . "');if(t==='dark'||t==='light')d.setAttribute('data-theme',t)}catch(e){}})(document.documentElement)";
}

/**
 * Pierwszy skrypt w <head>: klasa no-js → js (style zależne od JS bez przeskoków) i zapamiętany tryb.
 */
add_action(
	'wp_head',
	function () {
		$attrs = '';
		foreach ( wp_bip_no_optimize_attributes() as $name => $value ) {
			$attrs .= sprintf( ' %s="%s"', $name, esc_attr( $value ) );
		}
		printf(
			"<script%s>%s</script>\n",
			$attrs, // phpcs:ignore WordPress.Security.EscapeOutput -- atrybuty z wp_bip_no_optimize_attributes(), wartości przez esc_attr().
			wp_bip_head_script() // phpcs:ignore WordPress.Security.EscapeOutput -- stały kod, nazwa klucza przez esc_js().
		);
	},
	0
);

// Skrypt motywu (theme.js: przełącznik trybu, menu na telefonie, zaślepki ramek) – też bez opóźniania.
add_filter(
	'wp_script_attributes',
	function ( array $attributes ): array {
		return isset( $attributes['id'] ) && 'wp-bip-js' === $attributes['id'] ? array_merge( $attributes, wp_bip_no_optimize_attributes() ) : $attributes;
	}
);

/**
 * Przełącznik „Tryb jasny [☀ ☾] Tryb ciemny”: jeden przycisk role="switch", nazwa dostępna „Tryb ciemny”
 * (napis po prawej), stan w aria-checked. Napis „Tryb jasny” i pigułka – tylko wizualnie. Na telefonie widać
 * samą pigułkę (napisy ukryte wizualnie, nazwa zostaje). Bez JavaScriptu przycisk jest ukryty.
 */
function wp_bip_theme_switch(): void {
	printf(
		'<button type="button" class="bip-theme-switch" role="switch" aria-checked="false" data-bip-theme-switch="%1$s">'
		. '<span class="bip-theme-switch__label bip-theme-switch__label--light" aria-hidden="true">%2$s</span>'
		. '<span class="bip-theme-switch__track" aria-hidden="true"><span class="bip-theme-switch__knob"></span>%4$s%5$s</span>'
		. '<span class="bip-theme-switch__label bip-theme-switch__label--dark">%3$s</span>'
		. '</button>',
		esc_attr( WP_BIP_THEME_STORAGE ),
		esc_html__( 'Tryb jasny', 'wp-bip' ),
		esc_html__( 'Tryb ciemny', 'wp-bip' ),
		wp_bip_icon( 'slonce', 'bip-theme-switch__sun' ), // phpcs:ignore WordPress.Security.EscapeOutput
		wp_bip_icon( 'ksiezyc', 'bip-theme-switch__moon' ) // phpcs:ignore WordPress.Security.EscapeOutput
	);
}
