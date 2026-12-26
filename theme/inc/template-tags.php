<?php
/**
 * Wspólne funkcje szablonów: ikony, daty, okruszki, paginacja, menu, lista wpisów.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ikona SVG (dekoracyjna – ukryta przed czytnikami ekranu; znaczenie zawsze niesie tekst obok).
 */
function wp_bip_icon( string $name, string $class = '' ): string {
	static $icons = null;
	if ( null === $icons ) {
		$icons = require WP_BIP_DIR . '/inc/icons-data.php';
	}
	if ( ! isset( $icons[ $name ] ) ) {
		return '';
	}
	return '<svg class="bip-icon' . ( $class ? ' ' . esc_attr( $class ) : '' ) . '" width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true" focusable="false">' . $icons[ $name ] . '</svg>';
}

/**
 * Data po polsku („12 sierpnia 2025”, opcjonalnie z godziną) w strefie czasowej witryny.
 *
 * @param int|string $date Znacznik czasu albo data w formacie MySQL (czas lokalny witryny).
 */
function wp_bip_date( $date, bool $with_time = false ): string {
	if ( '' === $date || null === $date || false === $date ) {
		return '';
	}
	if ( is_numeric( $date ) ) {
		$timestamp = (int) $date;
	} else {
		$dt = date_create_immutable( (string) $date, wp_timezone() );
		if ( ! $dt ) {
			return esc_html( (string) $date );
		}
		$timestamp = $dt->getTimestamp();
	}
	return wp_date( $with_time ? 'j F Y, H:i' : 'j F Y', $timestamp );
}

/**
 * Element <time> z datą maszynową.
 *
 * @param int|string $date Jak w wp_bip_date().
 */
function wp_bip_time( $date, bool $with_time = false ): string {
	$timestamp = is_numeric( $date ) ? (int) $date : ( date_create_immutable( (string) $date, wp_timezone() ) ?: null )?->getTimestamp();
	if ( ! $timestamp ) {
		return '';
	}
	return sprintf(
		'<time datetime="%s">%s</time>',
		esc_attr( wp_date( $with_time ? 'c' : 'Y-m-d', $timestamp ) ),
		esc_html( wp_bip_date( $timestamp, $with_time ) )
	);
}

/**
 * Czytelny rozmiar pliku („245 KB”, „1,2 MB”).
 */
function wp_bip_filesize( int $bytes ): string {
	if ( $bytes <= 0 ) {
		return '';
	}
	$units = array( 'B', 'KB', 'MB', 'GB' );
	$i     = min( (int) floor( log( $bytes, 1024 ) ), count( $units ) - 1 );
	$value = $bytes / ( 1024 ** $i );
	return number_format_i18n( $value, $i > 1 ? 1 : 0 ) . ' ' . $units[ $i ];
}

/**
 * Elementy okruszków dla bieżącego widoku.
 *
 * @return array<int,array{label:string,url?:string}>
 */
function wp_bip_breadcrumb_items(): array {
	$items = array();

	if ( is_home() && ! is_front_page() ) {
		$items[] = array( 'label' => get_the_title( (int) get_option( 'page_for_posts' ) ) );
	} elseif ( is_singular() ) {
		$post = get_queried_object();
		if ( is_page() ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor ) {
				$items[] = array(
					'label' => get_the_title( $ancestor ),
					'url'   => get_permalink( $ancestor ),
				);
			}
		} elseif ( 'post' === $post->post_type ) {
			$categories = get_the_category( $post->ID );
			if ( $categories ) {
				$category = $categories[0];
				foreach ( array_reverse( get_ancestors( $category->term_id, 'category' ) ) as $ancestor ) {
					$items[] = array(
						'label' => get_cat_name( $ancestor ),
						'url'   => get_category_link( $ancestor ),
					);
				}
				$items[] = array(
					'label' => $category->name,
					'url'   => get_category_link( $category ),
				);
			}
		} elseif ( get_post_type_archive_link( $post->post_type ) ) {
			$items[] = array(
				'label' => get_post_type_object( $post->post_type )->labels->name,
				'url'   => get_post_type_archive_link( $post->post_type ),
			);
		}
		$revision = wp_bip_current_revision();
		if ( $revision ) {
			$items[] = array(
				'label' => get_the_title( $post ),
				'url'   => get_permalink( $post ),
			);
			/* translators: %s: data wersji */
			$items[] = array( 'label' => sprintf( __( 'Wersja z %s', 'wp-bip' ), wp_bip_date( $revision->post_modified, true ) ) );
		} else {
			$items[] = array( 'label' => get_the_title( $post ) );
		}
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy ) ) as $ancestor ) {
			$parent  = get_term( $ancestor, $term->taxonomy );
			$items[] = array(
				'label' => $parent->name,
				'url'   => get_term_link( $parent ),
			);
		}
		$items[] = array( 'label' => is_tag() ? sprintf( /* translators: %s: tag */ __( 'Tag: %s', 'wp-bip' ), $term->name ) : $term->name );
	} elseif ( is_post_type_archive() ) {
		$items[] = array( 'label' => post_type_archive_title( '', false ) );
	} elseif ( is_search() ) {
		/* translators: %s: szukana fraza */
		$items[] = array( 'label' => sprintf( __( 'Wyniki wyszukiwania: %s', 'wp-bip' ), get_search_query( false ) ) );
	} elseif ( is_year() ) {
		$items[] = array( 'label' => get_the_date( 'Y' ) );
	} elseif ( is_month() ) {
		$items[] = array(
			'label' => get_the_date( 'Y' ),
			'url'   => get_year_link( (int) get_the_date( 'Y' ) ),
		);
		$items[] = array( 'label' => get_the_date( 'F' ) );
	} elseif ( is_day() ) {
		$items[] = array(
			'label' => get_the_date( 'Y' ),
			'url'   => get_year_link( (int) get_the_date( 'Y' ) ),
		);
		$items[] = array(
			'label' => get_the_date( 'F' ),
			'url'   => get_month_link( (int) get_the_date( 'Y' ), (int) get_the_date( 'm' ) ),
		);
		$items[] = array( 'label' => get_the_date( 'j' ) );
	} elseif ( is_404() ) {
		$items[] = array( 'label' => __( 'Nie znaleziono strony', 'wp-bip' ) );
	}

	return $items;
}

/**
 * Okruszki („Jesteś tutaj:”). Ostatni element to bieżąca strona (aria-current).
 */
function wp_bip_breadcrumbs(): void {
	$items = wp_bip_breadcrumb_items();
	$home  = is_front_page() && ! is_paged();
	?>
	<nav class="bip-breadcrumbs" aria-label="<?php esc_attr_e( 'Ścieżka nawigacji', 'wp-bip' ); ?>">
		<span class="bip-breadcrumbs__label"><?php esc_html_e( 'Jesteś tutaj:', 'wp-bip' ); ?></span>
		<ol class="breadcrumb">
			<li class="breadcrumb-item"<?php echo $home && ! $items ? ' aria-current="page"' : ''; ?>>
				<?php if ( $home && ! $items ) : ?>
					<?php echo wp_bip_icon( 'dom' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span class="visually-hidden"><?php esc_html_e( 'Strona główna', 'wp-bip' ); ?></span>
				<?php else : ?>
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo wp_bip_icon( 'dom' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span class="visually-hidden"><?php esc_html_e( 'Strona główna', 'wp-bip' ); ?></span></a>
				<?php endif; ?>
			</li>
			<?php foreach ( $items as $i => $item ) : ?>
				<?php $last = array_key_last( $items ) === $i; ?>
				<li class="breadcrumb-item<?php echo $last ? ' active' : ''; ?>"<?php echo $last ? ' aria-current="page"' : ''; ?>>
					<?php if ( ! $last && ! empty( $item['url'] ) ) : ?>
						<a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['label'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $item['label'] ); ?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
	</nav>
	<?php
}

/**
 * Paginacja list wpisów (Pierwsza / Poprzednia / numery / Następna / Ostatnia).
 */
function wp_bip_pagination(): void {
	global $wp_query;
	$total = (int) $wp_query->max_num_pages;
	if ( $total < 2 ) {
		return;
	}
	$current = max( 1, (int) get_query_var( 'paged' ) );
	$numbers = paginate_links(
		array(
			'current'   => $current,
			'total'     => $total,
			'prev_next' => false,
			'type'      => 'array',
			'end_size'  => 1,
			'mid_size'  => 2,
		)
	);

	$link = static function ( string $url, string $label, string $aria = '' ): string {
		return '<li class="page-item"><a class="page-link" href="' . esc_url( $url ) . '"' . ( $aria ? ' aria-label="' . esc_attr( $aria ) . '"' : '' ) . '>' . esc_html( $label ) . '</a></li>';
	};
	?>
	<nav class="bip-pagination" aria-label="<?php esc_attr_e( 'Strony wyników', 'wp-bip' ); ?>">
		<ul class="pagination">
			<?php
			if ( $current > 2 ) {
				echo $link( get_pagenum_link( 1 ), __( 'Pierwsza', 'wp-bip' ), __( 'Pierwsza strona', 'wp-bip' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			if ( $current > 1 ) {
				echo $link( get_pagenum_link( $current - 1 ), '« ' . __( 'Poprzednia', 'wp-bip' ), __( 'Poprzednia strona', 'wp-bip' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			foreach ( (array) $numbers as $number ) {
				$is_current = str_contains( $number, 'current' );
				if ( str_contains( $number, 'dots' ) ) {
					echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
					continue;
				}
				$label = wp_strip_all_tags( $number );
				if ( $is_current ) {
					/* translators: %s: numer strony */
					echo '<li class="page-item active"><span class="page-link" aria-current="page"><span class="visually-hidden">' . esc_html__( 'Strona', 'wp-bip' ) . ' </span>' . esc_html( $label ) . '</span></li>';
				} else {
					preg_match( '/href="([^"]+)"/', $number, $m );
					/* translators: %s: numer strony */
					echo $link( html_entity_decode( $m[1] ?? '' ), $label, sprintf( __( 'Strona %s', 'wp-bip' ), $label ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				}
			}
			if ( $current < $total ) {
				echo $link( get_pagenum_link( $current + 1 ), __( 'Następna', 'wp-bip' ) . ' »', __( 'Następna strona', 'wp-bip' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			if ( $current < $total - 1 ) {
				echo $link( get_pagenum_link( $total ), __( 'Ostatnia', 'wp-bip' ), __( 'Ostatnia strona', 'wp-bip' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			?>
		</ul>
	</nav>
	<?php
}

/**
 * Menu z lokalizacji motywu (bez kontenera, z walkerem BIP). Zwraca false, gdy lokalizacja jest pusta.
 */
function wp_bip_menu( string $location, array $args = array() ): bool {
	if ( ! has_nav_menu( $location ) ) {
		return false;
	}
	wp_nav_menu(
		array_merge(
			array(
				'theme_location' => $location,
				'container'      => false,
				'fallback_cb'    => false,
				'depth'          => 6,
				'walker'         => new WP_BIP_Nav_Walker( $location ),
			),
			$args
		)
	);
	return true;
}

/**
 * Nazwa podmiotu prowadzącego BIP (ustawienia BIP, a gdy puste – opis witryny).
 */
function wp_bip_podmiot(): string {
	$name = (string) wp_bip_option( 'podmiot_nazwa' );
	return '' !== $name ? $name : (string) get_bloginfo( 'description' );
}

/**
 * Układ dwukolumnowy: panel boczny (menu podmiotowe i przedmiotowe, kontakt) i treść.
 * Kolejność w kodzie = kolejność wizualna na komputerze (panel po lewej). Na telefonie menu trafiają
 * do rozwijanego menu w nagłówku (theme.js), a reszta panelu wyświetla się pod treścią.
 * Zamyka go wp_bip_layout_end().
 */
function wp_bip_layout_start(): void {
	?>
	<div class="container bip-layout">
		<div class="row">
			<div class="col-lg-3 order-2 order-lg-1 bip-sidebar-col">
				<?php get_sidebar(); ?>
			</div>
			<main id="tresc" class="col-lg-9 order-1 order-lg-2 bip-main" tabindex="-1">
				<?php wp_bip_breadcrumbs(); ?>
	<?php
}

function wp_bip_layout_end(): void {
	?>
			</main>
		</div>
	</div>
	<?php
}

/**
 * Tabele w treści w kontenerze przewijanym w poziomie (na wąskich ekranach strona się nie rozjeżdża – WCAG 1.4.10).
 */
add_filter(
	'the_content',
	function ( string $content ) {
		if ( ! str_contains( $content, '<table' ) ) {
			return $content;
		}
		return (string) preg_replace( '#(?<!<figure class="wp-block-table">)(<table\b.*?</table>)#is', '<div class="bip-table-scroll">$1</div>', $content );
	},
	20
);
