<?php
/**
 * Treść dokumentów przy wyświetlaniu (bez zmian w bazie - rejestr zmian zostaje nietknięty):
 * - ramki (nagrania obrad, filmy, mapy) wczytywane dopiero po kliknięciu - do tego czasu żadnego połączenia
 *   z obcym serwisem (adres IP odwiedzającego, ciasteczka); YouTube w trybie bez ciasteczek (youtube-nocookie.com),
 * - ramki z serwisów spoza listy w ustawieniach BIP (wp_bip_frame_allowed()) - link do materiału,
 * - porządki w treściach przeniesionych ze starych systemów: puste akapity, puste linki (WCAG 2.4.4),
 *   kolejność nagłówków (WCAG 1.3.1 - tytuł dokumentu to h1, treść zaczyna się od h2),
 * - [audio] i [video] jako odtwarzacze przeglądarki (bez MediaElement.js - jego suwak głośności nie spełnia WCAG).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rodzaj materiału w ramce: film, mapa albo inny (napis przycisku i proporcje zaślepki).
 */
function wp_bip_embed_kind( string $src ): string {
	if ( preg_match( '#(youtube(-nocookie)?\.com|vimeo\.com|esesja\.tv|transmisjaobrad\.info)/#i', $src ) ) {
		return 'film';
	}
	if ( preg_match( '#(google\.[a-z.]+/maps|openstreetmap\.org/export)#i', $src ) ) {
		return 'mapa';
	}
	return 'inny';
}

/**
 * Zaślepka ramki: tytuł, przycisk wczytania (theme.js wstawia ramkę dopiero po kliknięciu) i link do materiału -
 * bez JavaScriptu przycisk jest ukryty, a link działa zawsze.
 *
 * @param array $frame src, title, host, width, height.
 */
function wp_bip_embed_facade( array $frame ): string {
	$kind   = wp_bip_embed_kind( $frame['src'] );
	$labels = array(
		'film' => array( 'odtworz', __( 'Odtwórz nagranie', 'wp-bip' ) ),
		'mapa' => array( 'mapa', __( 'Pokaż mapę', 'wp-bip' ) ),
		'inny' => array( 'ramka', __( 'Wczytaj materiał', 'wp-bip' ) ),
	);
	[ $icon, $button ] = $labels[ $kind ];
	$ratio = 'film' === $kind || ! $frame['width'] || ! $frame['height'] ? '16 / 9' : $frame['width'] . ' / ' . $frame['height'];
	$src   = $frame['src'];
	if ( 'film' === $kind && preg_match( '#^https://(www\.)?youtube\.com/embed/#i', $src ) ) {
		$src = (string) preg_replace( '#^https://(www\.)?youtube\.com/embed/#i', 'https://www.youtube-nocookie.com/embed/', $src );
	}
	// Ramka powstaje po kliknięciu, więc film może od razu ruszyć.
	$load = 'film' === $kind && str_contains( $src, 'youtube' ) ? add_query_arg( 'autoplay', '1', $src ) : $src;
	ob_start();
	?>
	<span class="bip-embed bip-embed--<?php echo esc_attr( $kind ); ?>" style="--bip-embed-ratio: <?php echo esc_attr( $ratio ); ?>" data-bip-embed="<?php echo esc_url( $load ); ?>" data-bip-embed-title="<?php echo esc_attr( $frame['title'] ); ?>">
		<span class="bip-embed__inner">
			<?php echo wp_bip_icon( $icon, 'bip-embed__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<span class="bip-embed__title"><?php echo esc_html( $frame['title'] ); ?></span>
			<span class="bip-embed__actions">
				<button type="button" class="btn btn-primary bip-embed__load"><?php echo esc_html( $button ); ?><span class="visually-hidden">: <?php echo esc_html( $frame['title'] ); ?></span></button>
				<a href="<?php echo esc_url( $src ); ?>">
					<?php
					/* translators: %s: adres serwera */
					printf( esc_html__( 'Otwórz w serwisie %s', 'wp-bip' ), esc_html( $frame['host'] ) );
					?>
					<span class="visually-hidden">: <?php echo esc_html( $frame['title'] ); ?></span>
				</a>
			</span>
			<span class="bip-embed__note">
				<?php
				/* translators: %s: adres serwera */
				printf( esc_html__( 'Materiał wczyta się z serwisu %s dopiero po kliknięciu - wcześniej strona nie łączy się z tym serwisem.', 'wp-bip' ), esc_html( $frame['host'] ) );
				?>
			</span>
		</span>
	</span>
	<?php
	return trim( (string) ob_get_clean() );
}

/*
 * Ramki w treści: z serwisu z listy - zaślepka (w PDF link), spoza listy - link do materiału. Zmiana listy działa
 * od razu na wszystkie dokumenty. Zaślepka składa się z elementów dozwolonych wewnątrz akapitu (span, button, a),
 * więc kilka ramek w jednym akapicie (wpautop łączy sąsiednie wiersze przez <br>) daje poprawny HTML; akapit
 * zawierający samą ramkę jest usuwany, a <br> między ramką i sąsiednią treścią - zbędny przy zaślepce-bloku.
 */
add_filter(
	'the_content',
	function ( $content ) {
		if ( ! is_string( $content ) || false === stripos( $content, '<iframe' ) ) {
			return $content;
		}
		$parts   = array();
		$content = (string) preg_replace_callback(
			'#(<p>\s*)?<iframe\b([^>]*)>(?:(?!</iframe>).)*</iframe>(\s*</p>)?#is',
			function ( array $m ) use ( &$parts ) {
				$alone = '' !== $m[1] && '' !== ( $m[3] ?? '' );
				$keep  = fn ( string $html ) => $alone ? $html : $m[1] . $html . ( $m[3] ?? '' );
				$attr  = fn ( string $name ) => preg_match( '#\b' . $name . '\s*=\s*(["\'])(.*?)\1#is', $m[2], $a ) ? trim( html_entity_decode( $a[2], ENT_QUOTES ) ) : '';
				$src   = $attr( 'src' );
				$host  = (string) wp_parse_url( $src, PHP_URL_HOST );
				$title = $attr( 'title' );
				if ( '' === $host ) {
					return $alone ? '' : $m[1] . ( $m[3] ?? '' );
				}
				if ( '' === $title || preg_match( '/^(YouTube video player|Osadzona treść|Embedded content)/i', $title ) ) {
					$kind  = wp_bip_embed_kind( $src );
					$title = 'film' === $kind
						/* translators: %s: adres serwera */
						? sprintf( __( 'Nagranie z serwisu %s', 'wp-bip' ), $host )
						: ( 'mapa' === $kind
							/* translators: %s: adres serwera */
							? sprintf( __( 'Mapa z serwisu %s', 'wp-bip' ), $host )
							/* translators: %s: adres serwera */
							: sprintf( __( 'Materiał z serwisu %s', 'wp-bip' ), $host ) );
				}
				if ( wp_bip_frame_allowed( $src ) && ! wp_bip_pdf_rendering() ) {
					// Znacznik zastępczy - <br> obok zaślepki usuwany niżej, zanim trafi tu jej kod.
					$parts[] = wp_bip_embed_facade(
						array(
							'src'    => $src,
							'title'  => $title,
							'host'   => $host,
							'width'  => (int) $attr( 'width' ),
							'height' => (int) $attr( 'height' ),
						)
					);
					return $keep( "\x1Ebip-embed-" . ( count( $parts ) - 1 ) . "\x1E" );
				}
				/* translators: 1: tytuł materiału, 2: adres serwera */
				$text = sprintf( __( '%1$s (materiał w serwisie %2$s)', 'wp-bip' ), $title, $host );
				$link = '<a href="' . esc_url( $src ) . '">' . esc_html( $text ) . '</a>';
				return $alone ? '<p>' . $link . '</p>' : $keep( $link );
			},
			$content
		);
		if ( ! $parts ) {
			return $content;
		}
		$content = (string) preg_replace( array( '#<br\s*/?>\s*(?=\x1Ebip-embed-)#', '#(\x1Ebip-embed-\d+\x1E)\s*<br\s*/?>#' ), array( '', '$1' ), $content );
		return (string) preg_replace_callback( '#\x1Ebip-embed-(\d+)\x1E#', fn ( $m ) => $parts[ (int) $m[1] ] ?? '', $content );
	},
	20
);

/*
 * Puste akapity (<p>&nbsp;</p>, <p><br></p>) z treści przeniesionych ze starych systemów - puste miejsce na stronie
 * i w PDF.
 */
add_filter(
	'the_content',
	fn ( $content ) => is_string( $content ) ? (string) preg_replace( '#<p(?:\s[^>]*)?>(?:\s|&nbsp;|&\#160;|\xC2\xA0|<br\s*/?>)*</p>\s*#iu', '', $content ) : $content,
	21
);

/*
 * Puste linki (bez tekstu i obrazka) - czytnik ekranu ogłasza je jako „link” bez nazwy (WCAG 2.4.4).
 * Kotwice z id/name (cele odnośników wewnątrz dokumentu, np. do paragrafu) zostają.
 */
add_filter(
	'the_content',
	function ( $content ) {
		if ( ! is_string( $content ) || false === stripos( $content, '</a>' ) ) {
			return $content;
		}
		return (string) preg_replace_callback(
			'#<a\b([^>]*)>(?:\s|&nbsp;|&\#160;|\xC2\xA0)*</a>#iu',
			fn ( array $m ) => preg_match( '#\b(id|name)\s*=#i', $m[1] ) ? $m[0] : '',
			$content
		);
	},
	21
);

/*
 * Kolejność nagłówków (WCAG 1.3.1): tytuł dokumentu na stronie i w PDF to h1, więc treść zaczyna się od h2.
 * Treść z h1 (np. wklejona z Worda) - wszystkie nagłówki o poziom niżej; treść bez h2, a z h3 (dawne szablony) -
 * o poziom wyżej.
 */
add_filter(
	'the_content',
	function ( $content ) {
		if ( ! is_string( $content ) || false === stripos( $content, '<h' ) ) {
			return $content;
		}
		if ( preg_match( '/<h1[\s>]/i', $content ) ) {
			return (string) preg_replace_callback( '#<(/?)h([1-5])(\s|>)#i', fn ( $m ) => '<' . $m[1] . 'h' . ( (int) $m[2] + 1 ) . $m[3], $content );
		}
		if ( ! preg_match( '/<h2[\s>]/i', $content ) && preg_match( '/<h3[\s>]/i', $content ) ) {
			return (string) preg_replace_callback( '#<(/?)h([3-6])(\s|>)#i', fn ( $m ) => '<' . $m[1] . 'h' . ( (int) $m[2] - 1 ) . $m[3], $content );
		}
		return $content;
	},
	22
);

// [audio] i [video] - odtwarzacze przeglądarki (klawiatura i czytniki ekranu działają w nich natywnie).
add_filter( 'wp_audio_shortcode_library', '__return_empty_string' );
add_filter( 'wp_video_shortcode_library', '__return_empty_string' );
add_filter( 'wp_audio_shortcode_class', fn () => 'wp-audio-shortcode' );
add_filter( 'wp_video_shortcode_class', fn () => 'wp-video-shortcode' );
