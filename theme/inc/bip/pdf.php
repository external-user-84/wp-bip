<?php
/**
 * PDF dokumentu generowany na serwerze (mPDF, w katalogu vendor/ motywu): prawdziwy tekst do zaznaczania
 * i przeszukiwania, zakładki z nagłówków, numeracja stron, metryczka i lista załączników.
 *
 * Adres: <adres dokumentu>?bip=pdf (wersja archiwalna: ?rev=ID&bip=pdf). Gotowe pliki są przechowywane
 * w uploads/wp-bip-pdf/ i odświeżane po każdej zmianie dokumentu.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

function wp_bip_pdf_enabled(): bool {
	return (bool) wp_bip_option( 'pdf' ) && is_readable( WP_BIP_DIR . '/vendor/autoload.php' );
}

/**
 * Katalog na pliki PDF i pliki tymczasowe mPDF (bez listowania z zewnątrz).
 */
function wp_bip_pdf_dir(): string {
	$dir = wp_get_upload_dir()['basedir'] . '/wp-bip-pdf';
	if ( ! is_dir( $dir . '/tmp' ) ) {
		wp_mkdir_p( $dir . '/tmp' );
		file_put_contents( $dir . '/index.php', "<?php\n// Cisza.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		file_put_contents( $dir . '/tmp/.htaccess', "Require all denied\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	return $dir;
}

/*
 * Pliki PDF powstają przy pierwszym pobraniu każdego dokumentu i każdej jego wersji archiwalnej, więc katalog rośnie
 * bez końca. Codziennie usuwane są pliki starsze niż 30 dni - potrzebny plik wygeneruje się ponownie przy pobraniu.
 */
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'wp_bip_pdf_cleanup' ) ) {
			wp_schedule_event( time() + 3 * HOUR_IN_SECONDS, 'daily', 'wp_bip_pdf_cleanup' );
		}
	}
);
add_action(
	'wp_bip_pdf_cleanup',
	function () {
		foreach ( (array) glob( wp_get_upload_dir()['basedir'] . '/wp-bip-pdf/*.pdf' ) as $file ) {
			if ( (int) filemtime( $file ) < time() - 30 * DAY_IN_SECONDS ) {
				wp_delete_file( $file );
			}
		}
	}
);

add_action(
	'template_redirect',
	function () {
		if ( 'pdf' !== ( $_GET['bip'] ?? '' ) || ! is_singular( wp_bip_post_types() ) || ! wp_bip_pdf_enabled() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || post_password_required( $post ) ) {
			return;
		}
		$revision = get_query_var( 'rev' ) ? wp_bip_current_revision() : null;
		if ( get_query_var( 'rev' ) && ! $revision ) {
			return; // 404 ustawia moduł rejestru zmian.
		}

		$source = $revision ?? $post;
		$key    = md5( implode( '|', array( $post->ID, $source->ID, $source->post_modified_gmt, $post->post_modified_gmt, WP_BIP_VERSION, filemtime( __FILE__ ), wp_bip_podmiot(), get_post_meta( $post->ID, '_bip_post_attachments', true ) ) ) );
		$dir    = wp_bip_pdf_dir();
		$file   = $dir . '/' . $post->ID . '-' . $source->ID . '-' . $key . '.pdf';

		if ( ! is_file( $file ) ) {
			foreach ( (array) glob( $dir . '/' . $post->ID . '-' . $source->ID . '-*.pdf' ) as $old ) {
				wp_delete_file( $old );
			}
			// Jedno generowanie naraz dla danej wersji: równoległe żądania czekają na gotowy plik (do 20 s).
			$lock = 'pdf_lock|' . $post->ID . '|' . $source->ID;
			if ( wp_bip_counter_incr( $lock, MINUTE_IN_SECONDS ) > 1 ) {
				for ( $i = 0; $i < 40 && ! is_file( $file ); $i++ ) {
					usleep( 500000 );
				}
				if ( ! is_file( $file ) ) {
					status_header( 503 );
					header( 'Retry-After: 10' );
					wp_die( esc_html__( 'Plik PDF jest właśnie przygotowywany. Spróbuj ponownie za chwilę.', 'wp-bip' ), esc_html__( 'PDF', 'wp-bip' ), array( 'response' => 503 ) );
				}
			}
			try {
				// Zapis do pliku tymczasowego i zamiana nazwy - nikt nie dostanie pliku w trakcie zapisu.
				$tmp = $file . '.tmp-' . wp_generate_password( 8, false );
				wp_bip_pdf_render( $post, $revision, $tmp );
				rename( $tmp, $file );
				wp_bip_counter_delete( $lock );
			} catch ( Throwable $e ) {
				wp_bip_counter_delete( $lock );
				if ( isset( $tmp ) && is_file( $tmp ) ) {
					wp_delete_file( $tmp );
				}
				wp_die( esc_html__( 'Nie udało się przygotować pliku PDF. Skorzystaj z przycisku „Drukuj” i opcji „Zapisz jako PDF” w oknie drukowania.', 'wp-bip' ), esc_html__( 'Błąd PDF', 'wp-bip' ), array( 'response' => 500, 'back_link' => true ) );
			}
		}

		$name = sanitize_file_name( $post->post_name ?: 'dokument' ) . ( $revision ? '-wersja-' . wp_date( 'Y-m-d-Hi', strtotime( $revision->post_modified_gmt . ' UTC' ) ) : '' ) . '.pdf';
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Length: ' . filesize( $file ) );
		// Z opcją „pobieranie” plik zapisuje się na dysk także wtedy, gdy przeglądarka domyślnie otwiera PDF-y.
		header( 'Content-Disposition: ' . ( wp_bip_option( 'pobieranie' ) ? 'attachment' : 'inline' ) . '; filename="' . $name . '"' );
		header( 'X-Robots-Tag: noindex' );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	},
	20
);

/**
 * Czy treść jest właśnie przygotowywana do PDF (filtry treści oddają wtedy prosty HTML, np. link zamiast ramki).
 */
function wp_bip_pdf_rendering( ?bool $set = null ): bool {
	static $rendering = false;
	if ( null !== $set ) {
		$rendering = $set;
	}
	return $rendering;
}

/**
 * Złożenie dokumentu PDF.
 */
function wp_bip_pdf_render( WP_Post $post, ?WP_Post $revision, string $file ): void {
	require_once WP_BIP_DIR . '/vendor/autoload.php';
	@set_time_limit( 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

	$source  = $revision ?? $post;
	$url     = $revision ? add_query_arg( 'rev', $revision->ID, get_permalink( $post ) ) : get_permalink( $post );
	wp_bip_pdf_rendering( true );
	$content = apply_filters( 'the_content', $source->post_content );
	wp_bip_pdf_rendering( false );
	$content = wp_bip_pdf_local_images( $content );
	$content = wp_bip_pdf_strip_remote( $content );
	$content = preg_replace( '/\s(srcset|sizes|loading|decoding)="[^"]*"/', '', $content );

	ob_start();
	?>
	<div class="podmiot"><?php echo esc_html( wp_bip_podmiot() ); ?> · <?php esc_html_e( 'Biuletyn Informacji Publicznej', 'wp-bip' ); ?></div>
	<h1><?php echo esc_html( get_the_title( $source ) ); ?></h1>
	<?php if ( $revision ) : ?>
		<p class="archiwum">
			<?php
			/* translators: %s: data */
			printf( esc_html__( 'Wersja archiwalna z %s.', 'wp-bip' ), esc_html( wp_bip_date( $revision->post_modified, true ) ) );
			?>
		</p>
	<?php endif; ?>
	<div class="tresc"><?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
	<?php
	$items = wp_bip_attachments_public( $source->ID );
	if ( $items ) :
		?>
		<h2><?php esc_html_e( 'Załączniki', 'wp-bip' ); ?></h2>
		<ol class="zalaczniki">
			<?php foreach ( $items as $item ) : ?>
				<?php $info = array_filter( array( $item['type'] ?: wp_bip_file_type( $item['url'] ), wp_bip_filesize( $item['size'] ) ) ); ?>
				<li><a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['name'] ); ?></a><?php echo $info ? ' (' . esc_html( implode( ', ', $info ) ) . ')' : ''; ?></li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>
	<h2><?php esc_html_e( 'Metryczka', 'wp-bip' ); ?></h2>
	<table class="metryczka">
		<?php foreach ( wp_bip_metryczka_rows( $post, $revision ) as $row ) : ?>
			<tr><th><?php echo esc_html( $row['label'] ); ?></th><td><?php echo esc_html( wp_strip_all_tags( $row['value'] ) ); ?></td></tr>
		<?php endforeach; ?>
	</table>
	<?php
	$body = (string) ob_get_clean();

	$css = 'body{font-family:dejavusans;font-size:10pt;line-height:1.45;color:#111}'
		. '.podmiot{font-size:8.5pt;color:#444;border-bottom:0.3mm solid #c00418;padding-bottom:2mm;margin-bottom:5mm}'
		. 'h1{font-size:16pt;margin:0 0 4mm}h2{font-size:12.5pt;margin:6mm 0 2mm}h3{font-size:11pt}h4,h5{font-size:10pt}'
		. '.archiwum{background:#fff3cd;padding:2mm 3mm;border:0.2mm solid #e0c36a}'
		. 'table{border-collapse:collapse;width:100%}.tresc table td,.tresc table th{border:0.2mm solid #999;padding:1.5mm}'
		. 'table.metryczka th{width:42%;text-align:left;font-weight:bold;padding:1.5mm 2mm;border-bottom:0.2mm solid #ccc;background:#f4f4f4}'
		. 'table.metryczka td{padding:1.5mm 2mm;border-bottom:0.2mm solid #ccc}'
		. 'a{color:#0a58ca}img{max-width:100%}blockquote{margin-left:5mm;padding-left:3mm;border-left:0.6mm solid #ccc}';

	$mpdf = new \Mpdf\Mpdf(
		array(
			'mode'              => 'utf-8',
			'format'            => 'A4',
			'default_font'      => 'dejavusans',
			// Bez ligatur (fi, ffi) - skopiowany lub wyszukiwany tekst zawiera zwykłe litery.
			'fontdata'          => array(
				'dejavusans' => array(
					'R'      => 'DejaVuSans.ttf',
					'B'      => 'DejaVuSans-Bold.ttf',
					'I'      => 'DejaVuSans-Oblique.ttf',
					'BI'     => 'DejaVuSans-BoldOblique.ttf',
					'useOTL' => 0,
				),
			),
			'margin_top'        => 18,
			'margin_bottom'     => 20,
			'margin_left'       => 18,
			'margin_right'      => 18,
			'margin_footer'     => 8,
			'tempDir'           => wp_bip_pdf_dir() . '/tmp',
			'h2bookmarks'       => array( 'H1' => 0, 'H2' => 1, 'H3' => 2 ),
			'useSubstitutions'  => false,
			'showImageErrors'   => false,
			'curlTimeout'       => 5,
			'autoLangToFont'    => false,
			// Bez pobierania czegokolwiek przez http(s)/file:// - obrazki z biblioteki mediów są podawane jako ścieżki na dysku.
			'whitelistStreamWrappers' => array(),
		)
	);
	$mpdf->SetTitle( get_the_title( $source ) );
	$mpdf->SetAuthor( wp_bip_podmiot() );
	$mpdf->SetSubject( __( 'Biuletyn Informacji Publicznej', 'wp-bip' ) );
	$mpdf->SetCreator( __( 'Biuletyn Informacji Publicznej', 'wp-bip' ) ); // bez numeru wersji motywu
	$mpdf->SetHTMLFooter(
		'<table width="100%" style="font-size:7.5pt;color:#555;border-top:0.2mm solid #ccc"><tr>'
		. '<td style="padding-top:1.5mm">' . esc_html(
			sprintf(
				/* translators: 1: data, 2: adres */
				__( 'Plik PDF z dnia %1$s pochodzi ze strony %2$s', 'wp-bip' ),
				wp_date( 'j F Y', (int) get_post_modified_time( 'U', true, $source ) ), // plik jest w pamięci podręcznej - data zmiany dokumentu
				$url
			)
		) . '</td><td style="padding-top:1.5mm;text-align:right;width:22mm">{PAGENO} / {nbpg}</td></tr></table>'
	);
	$mpdf->WriteHTML( $css, \Mpdf\HTMLParserMode::HEADER_CSS );
	$mpdf->WriteHTML( $body, \Mpdf\HTMLParserMode::HTML_BODY );
	$mpdf->Output( $file, \Mpdf\Output\Destination::FILE );
}

/**
 * Bez adresów, które mPDF próbowałby pobrać: url() w stylach (tło akapitu, tabeli - możliwe żądania do usług
 * wewnętrznych serwera, SSRF) i atrybuty background. Wyświetlana treść na stronie się nie zmienia.
 */
function wp_bip_pdf_strip_remote( string $html ): string {
	$html = (string) preg_replace_callback(
		'/\sstyle=(["\'])(.*?)\1/is',
		fn ( $m ) => ' style=' . $m[1] . preg_replace( '/[a-z-]*\s*:\s*[^;]*url\s*\([^;]*;?/i', '', $m[2] ) . $m[1],
		$html
	);
	$html = (string) preg_replace( '/<style\b[^>]*>.*?<\/style>/is', '', $html );
	$html = (string) preg_replace( '/<(link|object|embed|iframe|audio|video|source)\b[^>]*>/i', '', $html );
	return (string) preg_replace( '/\s(background|poster|data|srcset)=(["\']).*?\2/is', '', $html );
}

/**
 * Obrazki z biblioteki mediów są czytane z dysku zamiast przez HTTP (szybciej i bez zależności od sieci).
 */
function wp_bip_pdf_local_images( string $html ): string {
	$uploads = wp_get_upload_dir();
	return (string) preg_replace_callback(
		'/(<img[^>]+src=")([^"]+)("[^>]*>)/i',
		function ( $m ) use ( $uploads ) {
			$src = html_entity_decode( $m[2] );
			if ( str_starts_with( $src, $uploads['baseurl'] ) ) {
				$path = $uploads['basedir'] . substr( $src, strlen( $uploads['baseurl'] ) );
				$real = realpath( $path );
				if ( $real && str_starts_with( $real, realpath( $uploads['basedir'] ) ) ) {
					return $m[1] . esc_attr( $real ) . $m[3];
				}
			}
			// Obrazki spoza serwisu nie są pobierane (bez zapytań do obcych serwerów) - zostaje tekst alternatywny.
			return preg_match( '/alt="([^"]*)"/i', $m[0], $alt ) && '' !== $alt[1] ? '<em>[' . $alt[1] . ']</em>' : '';
		},
		$html
	);
}

/*
 * Dokument wycofany z publikacji, zmieniony na chroniony hasłem albo usunięty - jego pliki PDF znikają od razu
 * (nie po 30 dniach), bo leżą w katalogu dostępnym z sieci.
 */
function wp_bip_pdf_purge( int $post_id ): void {
	foreach ( (array) glob( wp_bip_pdf_dir() . '/' . $post_id . '-*.pdf' ) as $old ) {
		wp_delete_file( $old );
	}
}
add_action(
	'transition_post_status',
	function ( $new, $old, $post ) {
		if ( 'publish' === $old && 'publish' !== $new ) {
			wp_bip_pdf_purge( (int) $post->ID );
		}
	},
	10,
	3
);
add_action( 'before_delete_post', fn ( $post_id ) => wp_bip_pdf_purge( (int) $post_id ) );
add_action(
	'post_updated',
	function ( $post_id, $after, $before ) {
		if ( '' !== (string) $after->post_password && (string) $after->post_password !== (string) $before->post_password ) {
			wp_bip_pdf_purge( (int) $post_id );
		}
	},
	10,
	3
);
