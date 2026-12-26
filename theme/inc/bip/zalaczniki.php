<?php
/**
 * Załączniki informacji (lista plików pod treścią). Zapis: meta _bip_post_attachments (JSON, format zgodny
 * z poprzednim motywem), wersjonowane natywnie razem z rewizją – wersja archiwalna pokazuje swoje załączniki.
 * Sama zmiana kolejności nie tworzy nowej wersji w rejestrze zmian.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		foreach ( wp_bip_post_types() as $type ) {
			register_post_meta(
				$type,
				'_bip_post_attachments',
				array(
					'type'              => 'string',
					'single'            => true,
					'revisions_enabled' => true,
					'auth_callback'     => fn ( $allowed, $key, $post_id ) => current_user_can( 'edit_post', $post_id ),
				)
			);
		}
	}
);

/**
 * Załączniki wpisu lub rewizji, posortowane.
 *
 * @return array<int,array{name:string,url:string,id:int,type:string,size:int}>
 */
function wp_bip_attachments( int $post_id ): array {
	$raw  = get_post_meta( $post_id, '_bip_post_attachments', true );
	$list = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
	if ( ! is_array( $list ) ) {
		return array();
	}
	$out = array();
	foreach ( $list as $i => $item ) {
		if ( ! is_array( $item ) || empty( $item['url'] ) ) {
			continue;
		}
		$out[] = array(
			'name'    => (string) ( $item['name'] ?? '' ) ?: wp_basename( (string) $item['url'] ),
			'url'     => (string) $item['url'],
			'id'      => (int) ( $item['id'] ?? 0 ),
			'type'    => (string) ( $item['type'] ?? '' ),
			'size'    => (int) ( $item['size'] ?? 0 ),
			'order'   => isset( $item['order'] ) ? (int) $item['order'] : 1000 + $i,
			'missing' => wp_bip_attachment_missing( (int) ( $item['id'] ?? 0 ), (string) $item['url'] ),
		);
	}
	usort( $out, fn ( $a, $b ) => $a['order'] <=> $b['order'] );
	return $out;
}

/**
 * Czy plik załącznika zniknął (usunięty z biblioteki mediów albo z dysku). Adresy spoza serwisu uznajemy za dostępne.
 */
function wp_bip_attachment_missing( int $id, string $url ): bool {
	if ( $id ) {
		return ! get_post( $id );
	}
	$uploads = wp_get_upload_dir();
	if ( ! str_starts_with( $url, $uploads['baseurl'] ) ) {
		return false;
	}
	return ! is_file( $uploads['basedir'] . substr( $url, strlen( $uploads['baseurl'] ) ) );
}

/**
 * Załączniki do wyświetlenia (bez plików, których już nie ma – bez martwych odnośników).
 */
function wp_bip_attachments_public( int $post_id ): array {
	return array_values( array_filter( wp_bip_attachments( $post_id ), fn ( $a ) => ! $a['missing'] ) );
}

/**
 * Nazwa pliku do atrybutu „download” (BIP → Ustawienia → pobieranie załączników) albo '' – opcja wyłączona
 * lub plik spoza katalogu plików serwisu (atrybut działa tylko dla adresów z tej samej domeny).
 * Nazwa załącznika z rozszerzeniem pliku, bez znaków niedozwolonych w nazwach plików.
 */
function wp_bip_attachment_download( array $item ): string {
	$baseurl = set_url_scheme( wp_get_upload_dir()['baseurl'] . '/', 'https' );
	if ( ! wp_bip_option( 'pobieranie' ) || ! str_starts_with( set_url_scheme( (string) $item['url'], 'https' ), $baseurl ) ) {
		return '';
	}
	$path = (string) wp_parse_url( (string) $item['url'], PHP_URL_PATH );
	$ext  = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
	$name = trim( (string) preg_replace( '/[\\\\\/:*?"<>|\x00-\x1F]+/u', '-', (string) $item['name'] ), ' .-' );
	$name = mb_substr( $name, 0, 150 );
	if ( '' === $name ) {
		return rawurldecode( wp_basename( $path ) );
	}
	if ( '' !== $ext && ! str_ends_with( function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name ), '.' . $ext ) ) {
		$name .= '.' . $ext;
	}
	return $name;
}

/**
 * Krótka nazwa formatu pliku (PDF, DOCX…).
 */
function wp_bip_file_type( string $url, string $mime = '' ): string {
	$ext = strtolower( (string) pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
	if ( '' === $ext && $mime ) {
		$ext = (string) ( array_search( $mime, wp_get_mime_types(), true ) ?: '' );
		$ext = explode( '|', $ext )[0];
	}
	return strtoupper( $ext );
}

/*
 * Meta box „Załączniki”.
 */
add_action(
	'add_meta_boxes',
	function () {
		add_meta_box( 'bip_post_attachments', __( 'Załączniki', 'wp-bip' ), 'wp_bip_attachments_metabox', wp_bip_post_types(), 'normal', 'high' );
	}
);

function wp_bip_attachments_metabox( WP_Post $post ): void {
	wp_enqueue_media();
	wp_bip_enqueue_admin_script();
	wp_nonce_field( 'bip_save_attachments', 'bip_attachments_nonce' );
	$items = wp_bip_attachments( $post->ID );
	?>
	<p class="description" id="bip-att-help"><?php esc_html_e( 'Kolejność zmienisz przyciskami „W górę” / „W dół” albo przeciągając wiersz. Sama zmiana kolejności nie tworzy nowej wersji w rejestrze zmian.', 'wp-bip' ); ?></p>
	<ol class="wp-bip-attachments" aria-describedby="bip-att-help">
		<?php
		foreach ( $items as $item ) {
			wp_bip_attachment_row( $item );
		}
		?>
	</ol>
	<template id="wp-bip-attachment-template"><?php wp_bip_attachment_row( array() ); ?></template>
	<p><button type="button" class="button wp-bip-attachment-add"><?php esc_html_e( 'Dodaj załącznik', 'wp-bip' ); ?></button></p>
	<p class="screen-reader-text" aria-live="polite" id="wp-bip-attachments-status"></p>
	<?php
}

/**
 * Wiersz edycji jednego załącznika (także jako szablon dla JS).
 */
function wp_bip_attachment_row( array $item ): void {
	$uid = wp_unique_id( 'bip-att-' );
	?>
	<li class="wp-bip-attachment<?php echo empty( $item['missing'] ) ? '' : ' wp-bip-attachment--missing'; ?>">
		<?php if ( ! empty( $item['missing'] ) ) : ?>
			<p class="wp-bip-attachment-warning" role="note"><?php esc_html_e( 'Plik został usunięty z biblioteki mediów i nie jest wyświetlany w dokumencie. Wybierz nowy plik albo usuń tę pozycję.', 'wp-bip' ); ?></p>
		<?php endif; ?>
		<span class="wp-bip-drag dashicons dashicons-menu" aria-hidden="true"></span>
		<span class="wp-bip-attachment-fields">
			<label for="<?php echo esc_attr( $uid ); ?>-name"><?php esc_html_e( 'Nazwa załącznika', 'wp-bip' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $uid ); ?>-name" class="widefat wp-bip-attachment-name" name="bip_attachment_names[]" value="<?php echo esc_attr( $item['name'] ?? '' ); ?>">
			<label for="<?php echo esc_attr( $uid ); ?>-url"><?php esc_html_e( 'Plik', 'wp-bip' ); ?></label>
			<input type="url" id="<?php echo esc_attr( $uid ); ?>-url" class="widefat wp-bip-attachment-url" name="bip_attachment_urls[]" value="<?php echo esc_attr( $item['url'] ?? '' ); ?>" readonly>
			<input type="hidden" class="wp-bip-attachment-id" name="bip_attachment_ids[]" value="<?php echo esc_attr( (string) ( $item['id'] ?? '' ) ); ?>">
		</span>
		<span class="wp-bip-attachment-actions">
			<button type="button" class="button wp-bip-attachment-pick"><?php esc_html_e( 'Wybierz plik', 'wp-bip' ); ?></button>
			<button type="button" class="button wp-bip-attachment-up"><?php esc_html_e( 'W górę', 'wp-bip' ); ?></button>
			<button type="button" class="button wp-bip-attachment-down"><?php esc_html_e( 'W dół', 'wp-bip' ); ?></button>
			<button type="button" class="button-link button-link-delete wp-bip-attachment-remove"><?php esc_html_e( 'Usuń', 'wp-bip' ); ?></button>
		</span>
	</li>
	<?php
}

/**
 * Załączniki z formularza – lista gotowa do zapisu (z typem i rozmiarem pliku).
 */
function wp_bip_attachments_posted(): array {
	// phpcs:disable WordPress.Security.NonceVerification -- sprawdzane przez wywołującego.
	$names = array_map( 'wp_unslash', (array) ( $_POST['bip_attachment_names'] ?? array() ) );
	$urls  = array_map( 'wp_unslash', (array) ( $_POST['bip_attachment_urls'] ?? array() ) );
	$ids   = (array) ( $_POST['bip_attachment_ids'] ?? array() );
	// phpcs:enable
	$uploads = wp_get_upload_dir();
	$out     = array();
	foreach ( $urls as $i => $url ) {
		$url = esc_url_raw( trim( (string) $url ) );
		if ( '' === $url ) {
			continue;
		}
		$id = absint( $ids[ $i ] ?? 0 );
		// Plik z biblioteki tylko, gdy konto może go zobaczyć i adres się zgadza (bez cudzych plików ze szkiców).
		if ( $id && ( 'attachment' !== get_post_type( $id ) || ! current_user_can( 'read_post', $id ) || wp_parse_url( (string) wp_get_attachment_url( $id ), PHP_URL_PATH ) !== wp_parse_url( $url, PHP_URL_PATH ) ) ) {
			$id = 0;
		}
		$name = sanitize_text_field( (string) ( $names[ $i ] ?? '' ) );
		$path = $id ? get_attached_file( $id ) : str_replace( $uploads['baseurl'], $uploads['basedir'], $url );
		$size = $path && str_starts_with( (string) realpath( $path ), trailingslashit( (string) realpath( $uploads['basedir'] ) ) ) && is_file( $path ) ? (int) filesize( $path ) : 0;
		$out[] = array(
			'name'  => '' !== $name ? $name : ( $id ? get_the_title( $id ) : wp_basename( $url ) ),
			'url'   => $url,
			'id'    => $id,
			'type'  => wp_bip_file_type( $url, $id ? (string) get_post_mime_type( $id ) : '' ),
			'size'  => $size,
			'order' => count( $out ),
		);
	}
	return $out;
}

add_action(
	'save_post',
	function ( int $post_id, WP_Post $post ) {
		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! in_array( $post->post_type, wp_bip_post_types(), true ) ) {
			return;
		}
		if ( ! isset( $_POST['bip_attachments_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['bip_attachments_nonce'] ) ), 'bip_save_attachments' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, '_bip_post_attachments', wp_slash( wp_json_encode( wp_bip_attachments_posted(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) );
	},
	5,
	2
);

/**
 * Lista załączników znormalizowana do porównań (bez kolejności i danych technicznych).
 */
function wp_bip_attachments_signature( int $post_id ): string {
	$items = array_map( fn ( $a ) => $a['url'] . '|' . $a['name'], wp_bip_attachments( $post_id ) );
	sort( $items );
	return implode( "\n", $items );
}

/**
 * Bez nowej rewizji, gdy jedyną zmianą jest kolejność załączników.
 */
add_filter(
	'wp_save_post_revision_post_has_changed',
	function ( bool $changed, WP_Post $last, WP_Post $post ) {
		if ( ! $changed || ! in_array( $post->post_type, wp_bip_post_types(), true ) ) {
			return $changed;
		}
		foreach ( array_keys( _wp_post_revision_fields( $post ) ) as $field ) {
			if ( normalize_whitespace( $post->$field ) !== normalize_whitespace( $last->$field ) ) {
				return true;
			}
		}
		foreach ( wp_post_revision_meta_keys( $post->post_type ) as $key ) {
			if ( '_bip_post_attachments' !== $key && get_post_meta( $post->ID, $key ) !== get_post_meta( $last->ID, $key ) ) {
				return true;
			}
		}
		return wp_bip_attachments_signature( $post->ID ) !== wp_bip_attachments_signature( $last->ID );
	},
	20,
	3
);
