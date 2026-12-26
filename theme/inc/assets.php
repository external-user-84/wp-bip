<?php
/**
 * Style i skrypty. Front ładuje jeden plik CSS i jeden mały skrypt (bez jQuery i bez CDN):
 * wszystko z własnego serwera, więc żadne dane odwiedzających nie trafiają do podmiotów trzecich.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adres i wersja (filemtime) pliku z assets/dist.
 *
 * @return array{0:string,1:string|null}
 */
function wp_bip_asset( string $file ): array {
	$path = WP_BIP_DIR . '/assets/dist/' . $file;
	return array( WP_BIP_URI . '/assets/dist/' . $file, file_exists( $path ) ? (string) filemtime( $path ) : WP_BIP_VERSION );
}

add_action(
	'wp_enqueue_scripts',
	function () {
		[ $css, $css_ver ] = wp_bip_asset( 'theme.css' );
		wp_enqueue_style( 'wp-bip', $css, array(), $css_ver );

		[ $js, $js_ver ] = wp_bip_asset( 'theme.js' );
		wp_enqueue_script(
			'wp-bip',
			$js,
			array(),
			$js_ver,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}
);

// Style bloków tylko dla bloków faktycznie użytych na stronie (treści z edytora blokowego nadal wyglądają poprawnie).
add_filter( 'should_load_separate_core_block_assets', '__return_true' );

/*
 * Porządki w <head>: emoji (przeglądarki mają własne), RSD/WLW, generator.
 */
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
remove_action( 'admin_print_styles', 'print_emoji_styles' );
remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
add_filter( 'emoji_svg_url', '__return_false' );
remove_action( 'wp_head', 'rsd_link' );
remove_action( 'wp_head', 'wlwmanifest_link' );
remove_action( 'wp_head', 'wp_generator' );
remove_action( 'wp_head', 'wp_shortlink_wp_head' );

/*
 * Ikona witryny jest zawsze znakiem BIP (identyfikacja Biuletynu): ustawienie „Ikonka witryny” jest ignorowane
 * i ukryte w Dostosuj oraz w Ustawieniach ogólnych, a motyw sam wstawia ikony na stronie, w panelu i przy logowaniu.
 */
add_filter( 'pre_option_site_icon', '__return_zero' );
add_action(
	'customize_register',
	function ( WP_Customize_Manager $manager ) {
		$manager->remove_control( 'site_icon' );
	},
	20
);
add_action(
	'admin_head-options-general.php',
	function () {
		echo '<style>.site-icon-section{display:none!important}</style>';
	}
);

/**
 * Ikony witryny (znak BIP) – na stronie, w panelu i na stronie logowania.
 */
add_action(
	'wp_head',
	'wp_bip_default_icons',
	99
);
add_action( 'admin_head', 'wp_bip_default_icons' );
add_action( 'login_head', 'wp_bip_default_icons' );

function wp_bip_default_icons(): void {
	$dir = WP_BIP_URI . '/assets/img/';
	printf(
		'<link rel="icon" href="%1$s" sizes="32x32"><link rel="icon" href="%2$s" type="image/svg+xml"><link rel="apple-touch-icon" href="%3$s">' . "\n",
		esc_url( $dir . 'favicon.ico' ),
		esc_url( $dir . 'favicon.svg' ),
		esc_url( $dir . 'apple-touch-icon.png' )
	);
}

/*
 * Panel: style metaboksów BIP i ekranów motywu.
 */
add_action(
	'admin_enqueue_scripts',
	function () {
		[ $css, $css_ver ] = wp_bip_asset( 'admin.css' );
		wp_enqueue_style( 'wp-bip-admin', $css, array(), $css_ver );
	}
);

/**
 * Skrypt panelu – ładowany tylko tam, gdzie jest potrzebny (edycja wpisu/strony, ustawienia BIP).
 */
function wp_bip_enqueue_admin_script(): void {
	[ $js, $js_ver ] = wp_bip_asset( 'admin.js' );
	wp_enqueue_script( 'wp-bip-admin', $js, array( 'jquery', 'jquery-ui-sortable' ), $js_ver, true );
}

/**
 * Strona logowania: znak BIP zamiast logo WordPressa.
 */
add_action(
	'login_enqueue_scripts',
	function () {
		$logo = WP_BIP_URI . '/assets/img/logo-bip.svg';
		wp_add_inline_style(
			'login',
			'#login h1 a{background:url(' . esc_url( $logo ) . ') center/contain no-repeat;width:208px;height:100px;margin-bottom:24px}'
			. '.wp-core-ui .button-primary{background:#0a58ca;border-color:#0a58ca}.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:#084298;border-color:#084298}'
			// Drugi krok logowania (weryfikacja dwuetapowa).
			. '.wp-bip-2fa-title{margin:0 0 12px;font-size:18px}#wp-bip-2fa-code{font-size:24px;letter-spacing:.2em}'
			. '.wp-bip-2fa-recovery{margin-bottom:16px}.wp-bip-2fa-recovery summary{cursor:pointer;color:#0a58ca;margin-bottom:8px}'
		);
	}
);
add_filter( 'login_headerurl', fn () => home_url( '/' ) );
add_filter( 'login_headertext', fn () => get_bloginfo( 'name' ) );
