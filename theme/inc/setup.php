<?php
/**
 * Konfiguracja motywu: wsparcie funkcji WordPressa, lokalizacje menu, obszary widżetów,
 * wyłączenie komentarzy, obrazków wyróżniających i archiwów autorów (w BIP zbędne).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lokalizacje menu redagowanych w WordPressie - nazwy stałe między wersjami (nie zmieniać).
 * Menu w nagłówku i stopce są stałe i buduje je motyw (inc/bip/odnosniki.php).
 */
function wp_bip_menu_locations(): array {
	return array(
		'menu_podmiotowe'   => __( 'Menu podmiotowe', 'wp-bip' ),
		'menu_przedmiotowe' => __( 'Menu przedmiotowe', 'wp-bip' ),
	);
}

add_action(
	'after_setup_theme',
	function () {
		load_theme_textdomain( 'wp-bip', WP_BIP_DIR . '/languages' );

		add_theme_support( 'title-tag' );
		add_theme_support( 'automatic-feed-links' );
		add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' ) );
		add_theme_support( 'responsive-embeds' );
		add_theme_support( 'editor-styles' );
		add_editor_style( 'assets/dist/editor.css' );
		// Herb lub logo podmiotu (obok obowiązkowego znaku BIP).
		add_theme_support(
			'custom-logo',
			array(
				'height'      => 128,
				'width'       => 128,
				'flex-height' => true,
				'flex-width'  => true,
			)
		);

		// W BIP nie ma obrazków wyróżniających ani formatów wpisów.
		remove_theme_support( 'post-thumbnails' );
		remove_theme_support( 'post-formats' );
		add_post_type_support( 'page', 'excerpt' );

		register_nav_menus( wp_bip_menu_locations() );
	}
);

$GLOBALS['content_width'] = 900;

add_action(
	'widgets_init',
	function () {
		// ID obszaru zgodne z poprzednim motywem.
		register_sidebar(
			array(
				'name'          => __( 'Panel boczny BIP (pod menu)', 'wp-bip' ),
				'id'            => 'bip_sidebar_widgets',
				'description'   => __( 'Widżety wyświetlane pod danymi kontaktowymi w lewej kolumnie.', 'wp-bip' ),
				'before_widget' => '<section class="widget %2$s">',
				'after_widget'  => '</section>',
				'before_title'  => '<h2 class="bip-side-title">',
				'after_title'   => '</h2>',
			)
		);
		unregister_widget( 'WP_Widget_Recent_Comments' );
	}
);

/**
 * Czy w dziale (łącznie z poddziałami) jest co najmniej jeden opublikowany dokument.
 */
function wp_bip_term_has_posts( int $term_id, string $taxonomy ): bool {
	static $counts = array();
	if ( ! isset( $counts[ $taxonomy ] ) ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'pad_counts' => true, // Liczba dokumentów razem z poddziałami (tylko opublikowane).
			)
		);
		$counts[ $taxonomy ] = is_array( $terms ) ? wp_list_pluck( $terms, 'count', 'term_id' ) : array();
	}
	return ! empty( $counts[ $taxonomy ][ $term_id ] );
}

/**
 * Menu bez pustych działów: pozycja działu bez opublikowanych dokumentów znika razem ze swoimi podpozycjami,
 * a grupa bez adresu („#”), w której nic nie zostało - również. Dział na kolejny rok można więc dodać do menu
 * zawczasu: pojawi się po publikacji pierwszego dokumentu (także zaplanowanego). Filtr wp_bip_hide_empty_menu_terms.
 */
add_filter(
	'wp_nav_menu_objects',
	function ( array $items ) {
		if ( ! apply_filters( 'wp_bip_hide_empty_menu_terms', true ) ) {
			return $items;
		}
		// Kandydaci do ukrycia: dział bez opublikowanych dokumentów (licząc poddziały) i pusta grupa „#”.
		// Ukrywamy ich tylko wtedy, gdy nie mają żadnej widocznej podpozycji - dział bywa nagłówkiem grupy,
		// pod którym w menu są pojedyncze dokumenty (np. „Organy szkoły” → „Dyrekcja”, „Rada Rodziców”).
		// Od końca listy: podpozycje (zawsze po rodzicu) są rozstrzygnięte, zanim dojdziemy do rodzica.
		$hidden  = array();
		$visible = array();
		foreach ( array_reverse( $items ) as $item ) {
			$empty = ( 'taxonomy' === $item->type && ! wp_bip_term_has_posts( (int) $item->object_id, (string) $item->object ) )
				|| ( 'custom' === $item->type && in_array( $item->url, array( '', '#' ), true ) );
			if ( $empty && empty( $visible[ $item->ID ] ) ) {
				$hidden[ $item->ID ] = true;
				continue;
			}
			$visible[ (int) $item->menu_item_parent ] = true;
		}
		return array_filter( $items, fn ( $item ) => ! isset( $hidden[ $item->ID ] ) );
	}
);

/*
 * Komentarze i pingi - wyłączone w całym serwisie.
 */
add_action(
	'init',
	function () {
		foreach ( get_post_types() as $post_type ) {
			if ( post_type_supports( $post_type, 'comments' ) ) {
				remove_post_type_support( $post_type, 'comments' );
				remove_post_type_support( $post_type, 'trackbacks' );
			}
		}
	},
	100
);
add_filter( 'comments_open', '__return_false', 20 );
add_filter( 'pings_open', '__return_false', 20 );
add_filter( 'comments_array', '__return_empty_array', 20 );
add_filter( 'feed_links_show_comments_feed', '__return_false' );
add_action(
	'admin_menu',
	function () {
		remove_menu_page( 'edit-comments.php' );
	}
);
add_action(
	'admin_bar_menu',
	function ( $bar ) {
		$bar->remove_node( 'comments' );
	},
	100
);

/*
 * Archiwa autorów nie istnieją w BIP (dane osób są w metryczce) - zwracamy 404 zamiast przekierowania.
 */
add_action(
	'template_redirect',
	function () {
		if ( is_author() || ( isset( $_GET['author'] ) && ! is_admin() ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	},
	1
);
add_filter( 'author_link', fn () => home_url( '/' ) );

/**
 * Lista szablonów stron ograniczona do szablonów BIP (nazwy plików zgodne z poprzednim motywem).
 */
add_filter(
	'theme_page_templates',
	function () {
		return array(
			'template-redakcja.php' => __( 'Redakcja BIP', 'wp-bip' ),
			'template-mapa.php'     => __( 'Mapa strony', 'wp-bip' ),
		);
	},
	99
);

/**
 * Wpisy w archiwum działu (kategorii) - tylko z bieżącego działu, bez działów podrzędnych.
 * Dział bez własnych wpisów pokazuje listę działów podrzędnych (szablon archive.php).
 */
add_action(
	'pre_get_posts',
	function ( WP_Query $query ) {
		if ( ! is_admin() && $query->is_main_query() && $query->is_category() ) {
			$query->set( 'category__in', array( get_queried_object_id() ) );
		}
	}
);

/**
 * Wersje archiwalne i wyniki wyszukiwania nie powinny trafiać do wyszukiwarek.
 */
add_filter(
	'wp_robots',
	function ( array $robots ) {
		if ( is_search() || is_404() || wp_bip_current_revision() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}
);

/**
 * Opis strony (meta description) - zajawka, początek treści albo opis działu; strona główna: nazwa podmiotu
 * (wp_bip_seo_description() w inc/bip/seo.php). Pomijany, gdy działa wtyczka SEO, która robi to sama.
 */
add_action(
	'wp_head',
	function () {
		$text = wp_bip_seo_plugin() ? '' : wp_bip_seo_description();
		if ( '' !== $text ) {
			echo '<meta name="description" content="' . esc_attr( $text ) . '">' . "\n";
		}
	},
	1
);

/**
 * Pierwsza aktywacja: WordPress przenosi do jedynego obszaru motywu widżety z pasków poprzedniego motywu
 * (np. domyślne „Szukaj”, „Ostatnie wpisy”, „Najnowsze komentarze”). Zostawiamy tylko to, co było w nim
 * wcześniej; resztę odkładamy do „Nieaktywnych widżetów” (nic nie jest usuwane).
 */
add_action(
	'after_switch_theme',
	function ( $old_name = '', $old_theme = null ) {
		if ( get_option( 'wp_bip_widgets_checked' ) ) {
			return;
		}
		update_option( 'wp_bip_widgets_checked', 1, false );
		$old      = $old_theme instanceof WP_Theme ? $old_theme->get_stylesheet() : (string) get_option( 'theme_switched' );
		$previous = get_option( 'theme_mods_' . $old )['sidebars_widgets']['data'] ?? null;
		if ( ! is_array( $previous ) ) {
			return;
		}
		$widgets = wp_get_sidebars_widgets();
		$current = (array) ( $widgets['bip_sidebar_widgets'] ?? array() );
		$keep    = (array) ( $previous['bip_sidebar_widgets'] ?? array() );
		$moved   = array_values( array_diff( $current, $keep ) );
		if ( ! $moved ) {
			return;
		}
		$widgets['bip_sidebar_widgets'] = array_values( array_intersect( $current, $keep ) );
		$widgets['wp_inactive_widgets'] = array_merge( (array) ( $widgets['wp_inactive_widgets'] ?? array() ), $moved );
		wp_set_sidebars_widgets( $widgets );
		set_transient( 'wp_bip_widgets_moved', count( $moved ), WEEK_IN_SECONDS );
	},
	20,
	2
);
add_action(
	'admin_notices',
	function () {
		$count = (int) get_transient( 'wp_bip_widgets_moved' );
		if ( ! $count || ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		delete_transient( 'wp_bip_widgets_moved' );
		printf(
			'<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %d: liczba widżetów */
					_n( 'Widżet z poprzedniego motywu (%d) przeniesiono do nieaktywnych, żeby nie pojawił się w panelu bocznym BIP.', 'Widżety z poprzedniego motywu (%d) przeniesiono do nieaktywnych, żeby nie pojawiły się w panelu bocznym BIP.', $count, 'wp-bip' ),
					$count
				)
			),
			esc_url( admin_url( 'widgets.php' ) ),
			esc_html__( 'Wygląd → Widżety', 'wp-bip' )
		);
	}
);

/**
 * Bloki komentarzy nie są wyświetlane (komentarze w BIP są wyłączone) - np. domyślny widżet „Najnowsze komentarze”.
 */
add_filter(
	'render_block',
	function ( string $content, array $block ) {
		$name = (string) ( $block['blockName'] ?? '' );
		return str_starts_with( $name, 'core/comment' ) || in_array( $name, array( 'core/latest-comments', 'core/post-comments-form' ), true ) ? '' : $content;
	},
	10,
	2
);
