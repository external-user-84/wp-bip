<?php
/**
 * Walker menu BIP: drzewo rozwijane przyciskami (wzorzec „disclosure”).
 *
 * - Pozycja z podmenu i prawdziwym adresem: link + osobny przycisk „Rozwiń”. Pozycja z adresem „#” (grupa): sam przycisk.
 * - Gałąź z bieżącą stroną jest rozwinięta; bieżąca pozycja ma aria-current="page".
 * - Identyfikatory podmenu zawierają lokalizację i ID pozycji, więc są unikalne w całym dokumencie.
 * - Bez JavaScriptu wszystkie podmenu są widoczne (styl .js ukrywa zwinięte).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

class WP_BIP_Nav_Walker extends Walker_Nav_Menu {

	private string $location;
	private int $parent_id = 0;
	private bool $parent_open = false;
	private string $parent_title = '';

	public function __construct( string $location = 'menu' ) {
		$this->location = sanitize_key( $location );
	}

	private function submenu_id( int $item_id ): string {
		return 'bip-sub-' . $this->location . '-' . $item_id;
	}

	public function start_lvl( &$output, $depth = 0, $args = null ) {
		$output .= sprintf(
			'<ul id="%1$s" class="%2$s" aria-label="%3$s">',
			esc_attr( $this->submenu_id( $this->parent_id ) ),
			$this->parent_open ? 'bip-nav__sub is-open' : 'bip-nav__sub',
			/* translators: %s: nazwa pozycji menu */
			esc_attr( sprintf( __( 'Podmenu: %s', 'wp-bip' ), $this->parent_title ) )
		);
	}

	public function end_lvl( &$output, $depth = 0, $args = null ) {
		$output .= '</ul>';
	}

	public function start_el( &$output, $data_object, $depth = 0, $args = null, $current_object_id = 0 ) {
		$item         = $data_object;
		$classes      = (array) $item->classes;
		$has_children = in_array( 'menu-item-has-children', $classes, true );
		$is_current   = in_array( 'current-menu-item', $classes, true );
		$in_branch    = $is_current || in_array( 'current-menu-ancestor', $classes, true ) || in_array( 'current-menu-parent', $classes, true );
		$title        = apply_filters( 'nav_menu_item_title', $item->title, $item, $args, $depth );
		$url          = trim( (string) $item->url );
		$is_group     = '' === $url || '#' === $url;
		$external     = '_blank' === $item->target;

		$li_classes = array( 'bip-nav__item' );
		if ( $is_current ) {
			$li_classes[] = 'is-current';
		}
		if ( $in_branch && ! $is_current ) {
			$li_classes[] = 'is-ancestor';
		}
		$output .= '<li class="' . esc_attr( implode( ' ', $li_classes ) ) . '">';

		if ( $has_children ) {
			$this->parent_id    = (int) $item->ID;
			$this->parent_open  = $in_branch;
			$this->parent_title = wp_strip_all_tags( $title );
			$output            .= '<div class="bip-nav__row">';
		}

		if ( $has_children && $is_group ) {
			$output .= sprintf(
				'<button type="button" class="bip-nav__toggle bip-nav__toggle--label" aria-expanded="%1$s" aria-controls="%2$s">%3$s<span class="bip-nav__label">%4$s</span></button>',
				$in_branch ? 'true' : 'false',
				esc_attr( $this->submenu_id( (int) $item->ID ) ),
				wp_bip_icon( 'strzalka', 'bip-nav__chevron' ),
				esc_html( $title )
			);
		} elseif ( $is_group ) {
			// Pozycja bez adresu i bez podmenu (zaślepka) – tekst, nie martwy odnośnik.
			$output .= '<span class="bip-nav__link bip-nav__link--text">' . esc_html( $title ) . '</span>';
		} else {
			// Przycisk „Rozwiń” stoi przed linkiem w kodzie i na ekranie – Tab przechodzi po kolei (WCAG 2.4.3).
			if ( $has_children ) {
				$output .= sprintf(
					'<button type="button" class="bip-nav__toggle" aria-expanded="%1$s" aria-controls="%2$s">%3$s<span class="visually-hidden">%4$s</span></button>',
					$in_branch ? 'true' : 'false',
					esc_attr( $this->submenu_id( (int) $item->ID ) ),
					wp_bip_icon( 'strzalka', 'bip-nav__chevron' ),
					/* translators: %s: nazwa pozycji menu */
					esc_html( sprintf( __( 'Podmenu: %s', 'wp-bip' ), wp_strip_all_tags( $title ) ) )
				);
			}
			$attrs = ' href="' . esc_url( $url ) . '"';
			if ( $is_current ) {
				$attrs .= ' aria-current="page"';
			}
			if ( $external ) {
				$attrs .= ' target="_blank" rel="noopener"';
			} elseif ( $item->xfn ) {
				$attrs .= ' rel="' . esc_attr( $item->xfn ) . '"';
			}
			$output .= '<a class="bip-nav__link"' . $attrs . '>' . esc_html( $title );
			if ( $external ) {
				$output .= wp_bip_icon( 'zewnetrzny', 'bip-icon--ext' ) . '<span class="visually-hidden"> ' . esc_html__( '(otwiera się w nowej karcie)', 'wp-bip' ) . '</span>';
			}
			$output .= '</a>';
		}

		if ( $has_children ) {
			$output .= '</div>';
		}
	}

	public function end_el( &$output, $data_object, $depth = 0, $args = null ) {
		$output .= '</li>';
	}
}
