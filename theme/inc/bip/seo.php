<?php
/**
 * Udostępnianie i wyszukiwarki (bez wtyczek SEO):
 * - Open Graph i karta X/Twitter – link do przetargu czy ogłoszenia wklejony na Facebooku pokazuje tytuł, opis
 *   i herb podmiotu (Wygląd → Dostosuj → Logo; bez herbu – znak BIP),
 * - dane strukturalne JSON-LD: podmiot (GovernmentOrganization – adres, telefon, e-mail, NIP, REGON z ustawień BIP),
 *   serwis z wyszukiwarką, ścieżka nawigacji i dokument (data udostępnienia i ostatniej zmiany).
 * Pomijane, gdy działa wtyczka SEO, która robi to sama (wp_bip_seo_plugin()). Opis strony – inc/setup.php.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

function wp_bip_seo_plugin(): bool {
	return defined( 'WPSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || class_exists( 'The_SEO_Framework\Load' );
}

/**
 * Opis bieżącej strony (ten sam co w meta description).
 */
function wp_bip_seo_description(): string {
	$text = '';
	if ( is_singular() ) {
		$post = get_queried_object();
		$text = post_password_required( $post ) ? '' : ( has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( excerpt_remove_blocks( strip_shortcodes( $post->post_content ) ), 30, '…' ) );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$text = term_description() ?: sprintf( /* translators: 1: dział, 2: podmiot */ __( 'Dział „%1$s” w Biuletynie Informacji Publicznej – %2$s.', 'wp-bip' ), single_term_title( '', false ), wp_bip_podmiot() );
	} elseif ( is_front_page() || is_home() ) {
		/* translators: %s: podmiot */
		$text = sprintf( __( 'Biuletyn Informacji Publicznej – %s. Informacja publiczna, ogłoszenia, przetargi i dokumenty.', 'wp-bip' ), wp_bip_podmiot() );
	}
	return mb_substr( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) ), 0, 300 );
}

/**
 * Obrazek do udostępniania: herb podmiotu (logo z Dostosuj), a bez niego znak BIP.
 *
 * @return array{url: string, width: int, height: int}
 */
function wp_bip_seo_image(): array {
	$logo = (int) get_theme_mod( 'custom_logo' );
	$src  = $logo ? wp_get_attachment_image_src( $logo, 'full' ) : false;
	if ( $src ) {
		return array( 'url' => $src[0], 'width' => (int) $src[1], 'height' => (int) $src[2] );
	}
	return array( 'url' => WP_BIP_URI . '/assets/img/apple-touch-icon.png', 'width' => 180, 'height' => 180 );
}

add_action(
	'wp_head',
	function () {
		if ( wp_bip_seo_plugin() || is_404() || is_search() ) {
			return;
		}
		$single = is_singular() && ! is_front_page();
		$url    = $single ? get_permalink() : ( is_front_page() || is_home() ? home_url( '/' ) : '' );
		if ( ! $url && ( is_category() || is_tag() || is_tax() ) ) {
			$url = get_term_link( get_queried_object() );
		}
		$image = wp_bip_seo_image();
		$tags  = array(
			'og:type'        => $single ? 'article' : 'website',
			'og:site_name'   => __( 'Biuletyn Informacji Publicznej', 'wp-bip' ) . ' – ' . wp_bip_podmiot(),
			'og:title'       => $single ? wp_strip_all_tags( get_the_title() ) : wp_get_document_title(),
			'og:description' => wp_bip_seo_description(),
			'og:url'         => is_string( $url ) ? $url : '',
			'og:locale'      => 'pl_PL',
			'og:image'       => $image['url'],
			'og:image:width' => (string) $image['width'],
			'og:image:height' => (string) $image['height'],
		);
		if ( $single ) {
			$tags['article:published_time'] = get_post_time( 'c', true );
			$tags['article:modified_time']  = get_post_modified_time( 'c', true );
		}
		foreach ( array_filter( $tags, 'strlen' ) as $property => $content ) {
			printf( '<meta property="%s" content="%s">' . "\n", esc_attr( $property ), esc_attr( $content ) );
		}
		echo '<meta name="twitter:card" content="summary">' . "\n";

		$json = wp_bip_seo_schema();
		if ( $json ) {
			echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $json ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . "</script>\n";
		}
	},
	2
);

/**
 * Elementy grafu schema.org dla bieżącej strony.
 */
function wp_bip_seo_schema(): array {
	$home = home_url( '/' );
	$org  = array(
		'@type' => 'GovernmentOrganization',
		'@id'   => $home . '#podmiot',
		'name'  => wp_bip_podmiot(),
		'url'   => (string) wp_bip_option( 'podmiot_www' ) ?: $home,
		'logo'  => wp_bip_seo_image()['url'],
	);
	$lines = array_values( array_filter( array_map( 'trim', explode( "\n", (string) wp_bip_option( 'podmiot_adres' ) ) ) ) );
	foreach ( $lines as $i => $line ) {
		if ( preg_match( '/^(\d{2}-\d{3})\s+(.+)$/u', $line, $m ) ) {
			$org['address'] = array_filter(
				array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => implode( ', ', array_slice( $lines, 0, $i ) ),
					'postalCode'      => $m[1],
					'addressLocality' => $m[2],
					'addressCountry'  => 'PL',
				)
			);
			break;
		}
	}
	foreach ( array( 'telephone' => 'telefon', 'email' => 'email', 'taxID' => 'nip' ) as $property => $key ) {
		$value = trim( (string) wp_bip_option( $key ) );
		if ( '' !== $value ) {
			$org[ $property ] = $value;
		}
	}
	if ( '' !== (string) wp_bip_option( 'regon' ) ) {
		$org['identifier'] = array( '@type' => 'PropertyValue', 'propertyID' => 'REGON', 'value' => (string) wp_bip_option( 'regon' ) );
	}
	$graph = array(
		$org,
		array(
			'@type'           => 'WebSite',
			'@id'             => $home . '#serwis',
			'url'             => $home,
			'name'            => __( 'Biuletyn Informacji Publicznej', 'wp-bip' ) . ' – ' . wp_bip_podmiot(),
			'inLanguage'      => 'pl-PL',
			'publisher'       => array( '@id' => $home . '#podmiot' ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => $home . '?s={search_term_string}',
				'query-input' => 'required name=search_term_string',
			),
		),
	);

	$items = wp_bip_breadcrumb_items();
	if ( $items && ! is_front_page() ) {
		$list = array( array( '@type' => 'ListItem', 'position' => 1, 'name' => __( 'Strona główna', 'wp-bip' ), 'item' => $home ) );
		foreach ( $items as $i => $item ) {
			$list[] = array_filter(
				array(
					'@type'    => 'ListItem',
					'position' => $i + 2,
					'name'     => wp_strip_all_tags( (string) $item['label'] ),
					'item'     => $item['url'] ?? ( is_singular() ? get_permalink() : null ),
				)
			);
		}
		$graph[] = array( '@type' => 'BreadcrumbList', 'itemListElement' => $list );
	}

	if ( is_singular( wp_bip_post_types() ) && ! is_front_page() && ! wp_bip_current_revision() ) {
		$post    = get_queried_object();
		$graph[] = array(
			'@type'            => 'post' === $post->post_type ? 'Article' : 'WebPage',
			'@id'              => get_permalink( $post ) . '#dokument',
			'headline'         => wp_strip_all_tags( get_the_title( $post ) ),
			'url'              => get_permalink( $post ),
			'datePublished'    => get_post_time( 'c', true, $post ),
			'dateModified'     => get_post_modified_time( 'c', true, $post ),
			'inLanguage'       => 'pl-PL',
			'author'           => array( '@id' => $home . '#podmiot' ),
			'publisher'        => array( '@id' => $home . '#podmiot' ),
			'isPartOf'         => array( '@id' => $home . '#serwis' ),
			'mainEntityOfPage' => get_permalink( $post ),
		);
	}
	return $graph;
}
