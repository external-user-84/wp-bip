<?php
/**
 * Stałe menu BIP – budowane przez motyw, bez menu WordPressa:
 *
 * - nagłówek: strona główna BIP (bip.gov.pl), strona podmiotu (adres z ustawień BIP) i mapa strony –
 *   odnośniki wymagane przez § 10 rozporządzenia w sprawie BIP,
 * - stopka: opublikowane strony wymagane (redakcja, instrukcja, informacje nieudostępnione, deklaracja
 *   dostępności, ochrona danych osobowych). Szkic trafia do stopki dopiero po opublikowaniu przez redaktora.
 *
 * Programiści mogą zmienić listy filtrami wp_bip_header_links i wp_bip_footer_links.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

const WP_BIP_URL_BIP = 'https://www.bip.gov.pl/';

/**
 * Strony wymagane pokazywane w stopce (w tej kolejności). Mapa strony jest w nagłówku.
 */
const WP_BIP_FOOTER_PAGES = array( 'redakcja', 'instrukcja', 'nieudostepnione', 'dostepnosc', 'rodo' );

/**
 * Pozycja menu (obiekt zgodny z tym, czego oczekuje Walker_Nav_Menu).
 *
 * @param array{id:int,title:string,url:string,external?:bool,current?:bool} $link
 */
function wp_bip_link_item( array $link ): object {
	$classes = array( 'menu-item', 'bip-auto' );
	if ( ! empty( $link['current'] ) ) {
		$classes[] = 'current-menu-item';
	}
	return (object) array(
		'ID'                    => $link['id'],
		'db_id'                 => $link['id'],
		'menu_item_parent'      => 0,
		'object_id'             => $link['id'],
		'object'                => 'custom',
		'type'                  => 'custom',
		'type_label'            => '',
		'post_type'             => 'nav_menu_item',
		'post_parent'           => 0,
		'post_status'           => 'publish',
		'status'                => 'publish',
		'menu_order'            => 0,
		'title'                 => $link['title'],
		'url'                   => $link['url'],
		'target'                => empty( $link['external'] ) ? '' : '_blank',
		'attr_title'            => '',
		'description'           => '',
		'xfn'                   => '',
		'classes'               => $classes,
		'current'               => ! empty( $link['current'] ),
		'current_item_ancestor' => false,
		'current_item_parent'   => false,
	);
}

/**
 * Odnośnik do opublikowanej strony wymaganej (albo null, gdy strony brak lub jest szkicem).
 */
function wp_bip_required_page_link( string $key, int $id ): ?array {
	$page = wp_bip_required_page( $key );
	if ( ! $page || 'publish' !== $page->post_status ) {
		return null;
	}
	return array(
		'id'      => $id,
		'title'   => get_the_title( $page ),
		'url'     => get_permalink( $page ),
		'current' => is_page( $page->ID ),
	);
}

/**
 * Odnośniki w nagłówku.
 *
 * @return array<int,array>
 */
function wp_bip_header_links(): array {
	$links = array(
		array(
			'id'       => -101,
			'title'    => __( 'bip.gov.pl', 'wp-bip' ),
			'url'      => WP_BIP_URL_BIP,
			'external' => true,
		),
	);
	$www = (string) wp_bip_option( 'podmiot_www' );
	if ( '' !== $www ) {
		$links[] = array(
			'id'       => -102,
			'title'    => __( 'Strona podmiotu', 'wp-bip' ),
			'url'      => $www,
			'external' => true,
		);
	}
	$mapa = wp_bip_required_page_link( 'mapa', -103 );
	if ( $mapa ) {
		$links[] = $mapa;
	}
	return (array) apply_filters( 'wp_bip_header_links', $links );
}

/**
 * Odnośniki w stopce.
 *
 * @return array<int,array>
 */
function wp_bip_footer_links(): array {
	$links = array();
	foreach ( WP_BIP_FOOTER_PAGES as $i => $key ) {
		$link = wp_bip_required_page_link( $key, -201 - $i );
		if ( $link ) {
			$links[] = $link;
		}
	}
	return (array) apply_filters( 'wp_bip_footer_links', $links );
}

/**
 * Lista odnośników jako menu (ten sam walker co pozostałe menu: aria-current, oznaczenie nowej karty).
 */
function wp_bip_render_links( array $links, string $location, string $class ): void {
	if ( ! $links ) {
		return;
	}
	echo '<ul class="' . esc_attr( $class ) . '">' . walk_nav_menu_tree( // phpcs:ignore WordPress.Security.EscapeOutput -- walker escapuje.
		array_map( 'wp_bip_link_item', $links ),
		1,
		(object) array(
			'theme_location' => $location,
			'walker'         => new WP_BIP_Nav_Walker( $location ),
			'before'         => '',
			'after'          => '',
			'link_before'    => '',
			'link_after'     => '',
		)
	) . '</ul>';
}
