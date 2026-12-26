<?php
/**
 * Edytor treści (zastępuje wtyczkę Classic Editor). Ustawienie: BIP → Ustawienia → Edytor treści.
 *
 * - „klasyczny” (domyślnie): edytor klasyczny wpisów, stron i widżetów,
 * - „blokowy”: edytor blokowy z zestawem bloków potrzebnych w dokumentach urzędowych.
 *
 * W obu trybach nagłówek H1 jest zarezerwowany dla tytułu dokumentu (poprawna struktura nagłówków - WCAG 1.3.1).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

function wp_bip_classic_editor(): bool {
	return 'blokowy' !== wp_bip_option( 'edytor' );
}

add_filter( 'use_block_editor_for_post_type', fn ( $use, $type ) => wp_bip_classic_editor() && in_array( $type, wp_bip_post_types(), true ) ? false : $use, 100, 2 );
add_filter( 'use_widgets_block_editor', fn ( $use ) => wp_bip_classic_editor() ? false : $use, 100 );

/*
 * Edytor blokowy: tylko bloki „dokumentowe”, bez wzorców z katalogu WordPress.org.
 */
add_filter(
	'allowed_block_types_all',
	function ( $allowed, $context ) {
		if ( wp_bip_classic_editor() || empty( $context->post ) ) {
			return $allowed;
		}
		return (array) apply_filters(
			'wp_bip_allowed_blocks',
			array(
				'core/paragraph',
				'core/heading',
				'core/list',
				'core/list-item',
				'core/table',
				'core/quote',
				'core/image',
				'core/file',
				'core/separator',
				'core/details',
				'core/footnotes',
			)
		);
	},
	10,
	2
);
add_filter( 'should_load_remote_block_patterns', '__return_false' );
add_action( 'init', fn () => remove_theme_support( 'core-block-patterns' ) );
add_filter(
	'block_editor_settings_all',
	function ( array $settings ) {
		$settings['codeEditingEnabled'] = current_user_can( 'unfiltered_html' );
		return $settings;
	}
);

/*
 * Edytor klasyczny: formaty bez H1, przydatne przyciski (tabela z natywnego TinyMCE nie jest dostępna, więc bez niej).
 */
add_filter(
	'tiny_mce_before_init',
	function ( array $init ) {
		$init['block_formats'] = 'Akapit=p;Nagłówek 2=h2;Nagłówek 3=h3;Nagłówek 4=h4;Nagłówek 5=h5;Cytat=blockquote;Preformatowany=pre';
		return $init;
	}
);
add_filter(
	'mce_buttons',
	function ( array $buttons ) {
		return array_values( array_diff( $buttons, array( 'wp_more' ) ) );
	}
);

/**
 * Wtyczka Classic Editor przy aktywnym motywie jest zbędna - informacja dla administratora.
 */
add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'activate_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			return;
		}
		$redundant = array_filter(
			array(
				'classic-editor/classic-editor.php'         => 'Classic Editor',
				'block-user-account/block-user-account.php' => 'Block User Account',
			),
			'is_plugin_active',
			ARRAY_FILTER_USE_KEY
		);
		$screen = get_current_screen();
		if ( ! $redundant || ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard', 'toplevel_page_wp-bip' ), true ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html(
			sprintf(
				/* translators: %s: lista wtyczek */
				__( 'Motyw WP BIP ma wbudowane funkcje tych wtyczek, więc można je wyłączyć: %s. Istniejące blokady kont zostaną zachowane.', 'wp-bip' ),
				implode( ', ', $redundant )
			)
		) . '</p></div>';
	}
);
