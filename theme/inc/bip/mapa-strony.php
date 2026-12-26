<?php
/**
 * Mapa strony: działy (kategorie) z wpisami oraz drzewo stron.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Drzewo działów z wpisami (HTML).
 */
function wp_bip_sitemap_categories( int $parent = 0, int $depth = 0 ): string {
	if ( $depth > 10 ) {
		return '';
	}
	$categories = get_categories(
		array(
			'parent'     => $parent,
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	$categories = array_filter( $categories, fn ( $c ) => (int) get_option( 'default_category' ) !== $c->term_id || $c->count > 0 );
	if ( ! $categories ) {
		return '';
	}
	$html = '<ul>';
	foreach ( $categories as $category ) {
		$posts = get_posts(
			array(
				'category__in'           => array( $category->term_id ),
				'posts_per_page'         => -1,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$html .= '<li><a class="bip-sitemap__cat" href="' . esc_url( get_category_link( $category ) ) . '">' . esc_html( $category->name ) . '</a>';
		$html .= ' <span class="bip-sitemap__count">(' . esc_html(
			/* translators: %s: liczba wpisów */
			sprintf( _n( '%s wpis', '%s wpisów', count( $posts ), 'wp-bip' ), number_format_i18n( count( $posts ) ) )
		) . ')</span>';
		$children = wp_bip_sitemap_categories( $category->term_id, $depth + 1 );
		if ( $children || $posts ) {
			$html .= substr( $children, 0, -5 ) ?: '<ul>';
			foreach ( $posts as $post ) {
				$html .= '<li class="bip-sitemap__post"><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></li>';
			}
			$html .= '</ul>';
		}
		$html .= '</li>';
	}
	return $html . '</ul>';
}

/**
 * Drzewo opublikowanych stron (HTML).
 */
function wp_bip_sitemap_pages(): string {
	$list = wp_list_pages(
		array(
			'title_li'    => '',
			'echo'        => false,
			'sort_column' => 'menu_order,post_title',
		)
	);
	return $list ? '<ul>' . $list . '</ul>' : '';
}
