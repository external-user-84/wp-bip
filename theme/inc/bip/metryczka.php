<?php
/**
 * Metryczka informacji publicznej (art. 8 ustawy o dostępie do informacji publicznej):
 * podmiot udostępniający, osoba, która wytworzyła informację lub odpowiada za jej treść, osoba, która wprowadziła
 * informację do BIP, data wytworzenia i data udostępnienia, a także ostatnia zmiana i licznik odwiedzin.
 *
 * Dane: meta wpisu (klucze zgodne z poprzednim motywem). Pola treściowe metryczki są wersjonowane razem
 * z rewizjami (register_post_meta + revisions_enabled), więc wersja archiwalna ma własną metryczkę.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Typy treści objęte metryczką, załącznikami i rejestrem zmian.
 */
function wp_bip_post_types(): array {
	return (array) apply_filters( 'wp_bip_post_types', array( 'post', 'page' ) );
}

/**
 * Pola metryczki edytowane w formularzu: nazwa pola => [klucz meta, etykieta].
 */
function wp_bip_metryczka_fields(): array {
	return array(
		'bip_podmiot'             => array( '_bip_podmiot', __( 'Podmiot udostępniający informację', 'wp-bip' ) ),
		'bip_osoba_sporzadzajaca' => array( '_bip_osoba_sporzadzajaca', __( 'Osoba, która wytworzyła informację lub odpowiada za jej treść', 'wp-bip' ) ),
		'bip_data_wytworzenia'    => array( '_bip_data_wytworzenia', __( 'Data wytworzenia informacji', 'wp-bip' ) ),
	);
}

add_action(
	'init',
	function () {
		foreach ( wp_bip_post_types() as $type ) {
			foreach ( wp_bip_metryczka_fields() as [ $meta ] ) {
				register_post_meta(
					$type,
					$meta,
					array(
						'type'              => 'string',
						'single'            => true,
						'revisions_enabled' => true,
						'show_in_rest'      => true, // edytor blokowy i REST widzą metryczkę (zapis z uprawnieniem edit_post)
						'sanitize_callback' => 'sanitize_text_field',
						'auth_callback'     => fn ( $allowed, $key, $post_id ) => current_user_can( 'edit_post', $post_id ),
					)
				);
			}
			foreach ( array( '_bip_osoba_wprowadzajaca', '_bip_osoba_modyfikujaca', '_bip_odwiedziny' ) as $meta ) {
				register_post_meta(
					$type,
					$meta,
					array(
						'type'          => 'integer',
						'single'        => true,
						'auth_callback' => '__return_false',
					)
				);
			}
		}
	}
);

/*
 * Meta box w edytorze.
 */
add_action(
	'add_meta_boxes',
	function () {
		add_meta_box( 'bip_metadane', __( 'Metryczka BIP', 'wp-bip' ), 'wp_bip_metryczka_metabox', wp_bip_post_types(), 'normal', 'high' );
	}
);

function wp_bip_metryczka_metabox( WP_Post $post ): void {
	wp_bip_enqueue_admin_script();
	wp_nonce_field( 'bip_metadane', 'bip_metadane_nonce' );

	$podmiot = (string) get_post_meta( $post->ID, '_bip_podmiot', true );
	if ( '' === $podmiot && 'auto-draft' === $post->post_status ) {
		$podmiot = wp_bip_podmiot();
	}
	$osoba = (string) get_post_meta( $post->ID, '_bip_osoba_sporzadzajaca', true );
	$data  = (string) get_post_meta( $post->ID, '_bip_data_wytworzenia', true );

	// Podpowiedzi z dotychczasowych wpisów (WCAG 3.3.7 – bez ponownego przepisywania tych samych danych).
	global $wpdb;
	$hints = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' ORDER BY meta_id DESC LIMIT 50",
			'_bip_osoba_sporzadzajaca'
		)
	);
	?>
	<p class="wp-bip-required-note"><?php esc_html_e( 'Wszystkie pola są wymagane do opublikowania informacji.', 'wp-bip' ); ?></p>
	<div class="wp-bip-fields">
		<p>
			<label for="bip_podmiot"><?php esc_html_e( 'Podmiot udostępniający informację', 'wp-bip' ); ?></label>
			<input type="text" class="widefat" id="bip_podmiot" name="bip_podmiot" value="<?php echo esc_attr( $podmiot ); ?>" data-bip-required autocomplete="organization">
		</p>
		<p>
			<label for="bip_osoba_sporzadzajaca"><?php esc_html_e( 'Osoba, która wytworzyła informację lub odpowiada za jej treść', 'wp-bip' ); ?></label>
			<input type="text" class="widefat" id="bip_osoba_sporzadzajaca" name="bip_osoba_sporzadzajaca" value="<?php echo esc_attr( $osoba ); ?>" list="bip-osoby" data-bip-required autocomplete="off" aria-describedby="bip-osoba-opis">
			<span class="description" id="bip-osoba-opis"><?php esc_html_e( 'Imię i nazwisko oraz stanowisko, np. „Jan Kowalski, kierownik referatu”.', 'wp-bip' ); ?></span>
			<datalist id="bip-osoby">
				<?php foreach ( $hints as $hint ) : ?>
					<option value="<?php echo esc_attr( $hint ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
		</p>
		<p>
			<label for="bip_data_wytworzenia"><?php esc_html_e( 'Data wytworzenia informacji', 'wp-bip' ); ?></label>
			<input type="date" id="bip_data_wytworzenia" name="bip_data_wytworzenia" value="<?php echo esc_attr( wp_bip_normalize_date( $data ) ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" data-bip-required>
		</p>
	</div>
	<?php
	$wprowadzil = (int) get_post_meta( $post->ID, '_bip_osoba_wprowadzajaca', true );
	$zmienil    = (int) get_post_meta( $post->ID, '_bip_osoba_modyfikujaca', true );
	if ( in_array( $post->post_status, array( 'publish', 'future', 'private' ), true ) ) :
		?>
		<p class="wp-bip-meta-info">
			<?php
			printf(
				/* translators: 1: osoba, 2: data */
				esc_html__( 'Wprowadził(a) do BIP: %1$s, %2$s.', 'wp-bip' ),
				esc_html( wp_bip_user_name( $wprowadzil ?: (int) $post->post_author ) ),
				esc_html( wp_bip_date( $post->post_date, true ) )
			);
			if ( $zmienil ) {
				echo ' ';
				printf(
					/* translators: 1: osoba, 2: data */
					esc_html__( 'Ostatnia zmiana: %1$s, %2$s.', 'wp-bip' ),
					esc_html( wp_bip_user_name( $zmienil ) ),
					esc_html( wp_bip_date( $post->post_modified, true ) )
				);
			}
			?>
		</p>
		<?php
	endif;
}

/**
 * Data w formacie RRRR-MM-DD (akceptuje też dawny zapis DD-MM-RRRR).
 */
function wp_bip_normalize_date( string $value ): string {
	$value = trim( $value );
	if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return $value;
	}
	if ( preg_match( '/^(\d{2})[-.](\d{2})[-.](\d{4})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
		return "{$m[3]}-{$m[2]}-{$m[1]}";
	}
	return '';
}

/**
 * Imię i nazwisko użytkownika do metryczki (konto usunięte = „(konto usunięte)”).
 */
function wp_bip_user_name( int $user_id ): string {
	$user = $user_id ? get_userdata( $user_id ) : false;
	if ( ! $user ) {
		return __( '(brak danych)', 'wp-bip' );
	}
	$name = trim( $user->first_name . ' ' . $user->last_name );
	return '' !== $name ? $name : $user->display_name;
}

/**
 * Czy żądanie pochodzi z formularza edycji z metryczką.
 */
function wp_bip_metryczka_form_submitted(): bool {
	return isset( $_POST['bip_metadane_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['bip_metadane_nonce'] ) ), 'bip_metadane' );
}

/**
 * Wartości metryczki z formularza (po sanityzacji).
 */
function wp_bip_metryczka_posted(): array {
	$values = array();
	foreach ( array_keys( wp_bip_metryczka_fields() ) as $field ) {
		$value            = sanitize_text_field( wp_unslash( $_POST[ $field ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$values[ $field ] = 'bip_data_wytworzenia' === $field ? wp_bip_normalize_date( $value ) : $value;
	}
	return $values;
}

/**
 * Publikacja bez kompletnej metryczki jest wstrzymywana: nowa informacja zostaje szkicem, a w już
 * opublikowanej puste pole nie nadpisuje zapisanej wartości. Zamiast białego ekranu – komunikat w panelu.
 */
add_filter(
	'wp_insert_post_data',
	function ( array $data, array $postarr ) {
		if ( ! in_array( $data['post_type'], wp_bip_post_types(), true ) || ! in_array( $data['post_status'], array( 'publish', 'future' ), true ) ) {
			return $data;
		}
		// Import, cron i wp-cli publikują bez formularza – domyślnie bez sprawdzania (filtr pozwala to zmienić).
		$required = is_user_logged_in() && ! wp_doing_cron() && ! ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) && ! ( defined( 'WP_CLI' ) && WP_CLI );
		if ( ! apply_filters( 'wp_bip_require_metryczka', $required, $data, $postarr ) ) {
			return $data;
		}
		$post_id = (int) ( $postarr['ID'] ?? 0 );
		$was     = $post_id ? get_post_status( $post_id ) : '';
		if ( in_array( $was, array( 'publish', 'future', 'private' ), true ) ) {
			return $data;
		}

		// Edytor blokowy zapisuje wpis przez REST, a pola metryczki (meta box) – osobnym żądaniem chwilę później.
		// Przy REST bez metryczki w żądaniu sprawdzenie przechodzi więc na zapis meta boksu (niżej, save_post).
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && ! wp_bip_metryczka_form_submitted() ) {
			return $data;
		}
		$form    = wp_bip_metryczka_form_submitted();
		$posted  = $form ? wp_bip_metryczka_posted() : array();
		$missing = array();
		foreach ( wp_bip_metryczka_fields() as $field => [ $meta, $label ] ) {
			$value = $form ? $posted[ $field ] : ( $post_id ? (string) get_post_meta( $post_id, $meta, true ) : '' );
			if ( '' === $value ) {
				$missing[] = $label;
			}
		}
		if ( $missing ) {
			$data['post_status'] = 'draft';
			set_transient( 'wp_bip_notice_' . get_current_user_id(), $missing, 120 );
			add_filter( 'redirect_post_location', fn ( $location ) => add_query_arg( 'message', 10, $location ) );
		}
		return $data;
	},
	10,
	2
);

/*
 * Edytor blokowy: po zapisie meta boksu (żądanie z meta-box-loader) dokument opublikowany przez REST bez kompletnej
 * metryczki wraca do szkiców. Przy następnym otwarciu edytor pokaże szkic i komunikat o brakach.
 */
add_action(
	'save_post',
	function ( int $post_id, WP_Post $post ) {
		if ( empty( $_REQUEST['meta-box-loader'] ) || ! in_array( $post->post_type, wp_bip_post_types(), true ) || ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- tylko rozpoznanie rodzaju żądania; nonce sprawdza WordPress.
			return;
		}
		if ( ! apply_filters( 'wp_bip_require_metryczka', true, (array) $post->to_array(), array() ) || ! wp_bip_metryczka_form_submitted() ) {
			return;
		}
		// Tylko pierwsza publikacja (w tym samym żądaniu nie ma jeszcze osoby wprowadzającej).
		if ( '' !== (string) get_post_meta( $post_id, '_bip_osoba_wprowadzajaca', true ) && (int) get_post_time( 'U', true, $post ) < time() - 5 * MINUTE_IN_SECONDS ) {
			return;
		}
		$missing = array();
		foreach ( wp_bip_metryczka_fields() as [ $meta, $label ] ) {
			if ( '' === (string) get_post_meta( $post_id, $meta, true ) ) {
				$missing[] = $label;
			}
		}
		if ( $missing ) {
			global $wpdb;
			$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- bez ponownego uruchamiania save_post.
			clean_post_cache( $post_id );
			set_transient( 'wp_bip_notice_' . get_current_user_id(), $missing, 600 );
		}
	},
	99,
	2
);

add_action(
	'admin_notices',
	function () {
		$missing = get_transient( 'wp_bip_notice_' . get_current_user_id() );
		if ( ! $missing ) {
			return;
		}
		delete_transient( 'wp_bip_notice_' . get_current_user_id() );
		echo '<div class="notice notice-error" role="alert"><p><strong>' . esc_html__( 'Informacja nie została opublikowana – zapisano ją jako szkic.', 'wp-bip' ) . '</strong> ' . esc_html__( 'Uzupełnij w metryczce:', 'wp-bip' ) . '</p><ul class="ul-disc">';
		foreach ( (array) $missing as $label ) {
			echo '<li>' . esc_html( $label ) . '</li>';
		}
		echo '</ul></div>';
	}
);

/**
 * Zapis metryczki. Działa przed utworzeniem rewizji (WordPress tworzy ją na wp_after_insert_post),
 * więc rewizja zawiera aktualne wartości.
 */
add_action(
	'save_post',
	function ( int $post_id, WP_Post $post ) {
		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! in_array( $post->post_type, wp_bip_post_types(), true ) ) {
			return;
		}
		if ( ! wp_bip_metryczka_form_submitted() || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$published = in_array( $post->post_status, array( 'publish', 'future', 'private' ), true );
		foreach ( wp_bip_metryczka_posted() as $field => $value ) {
			$meta = wp_bip_metryczka_fields()[ $field ][0];
			if ( '' === $value && $published ) {
				continue; // Opublikowana informacja nie traci danych metryczki.
			}
			update_post_meta( $post_id, $meta, $value );
		}
	},
	5,
	2
);

/**
 * Kto i kiedy: osoba wprowadzająca (przy pierwszej publikacji) i ostatnio zmieniająca (przy każdej zmianie).
 */
add_action(
	'transition_post_status',
	function ( string $new, string $old, WP_Post $post ) {
		if ( ! in_array( $post->post_type, wp_bip_post_types(), true ) ) {
			return;
		}
		if ( in_array( $new, array( 'publish', 'future' ), true ) && ! in_array( $old, array( 'publish', 'future', 'private' ), true )
			&& ! get_post_meta( $post->ID, '_bip_osoba_wprowadzajaca', true ) ) {
			update_post_meta( $post->ID, '_bip_osoba_wprowadzajaca', get_current_user_id() ?: (int) $post->post_author );
		}
	},
	10,
	3
);
add_action(
	'post_updated',
	function ( int $post_id, WP_Post $after, WP_Post $before ) {
		if ( ! in_array( $after->post_type, wp_bip_post_types(), true ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		if ( 'publish' === $before->post_status && get_current_user_id() ) {
			update_post_meta( $post_id, '_bip_osoba_modyfikujaca', get_current_user_id() );
		}
	},
	10,
	3
);

/**
 * Dane metryczki do wyświetlenia (dla wpisu albo jego wersji archiwalnej).
 *
 * @return array<int,array{label:string,value:string}>
 */
function wp_bip_metryczka_rows( WP_Post $post, ?WP_Post $revision = null ): array {
	$source = $revision ?? $post;
	// Rewizje sprzed wersjonowania metryczki nie mają własnych pól – wtedy pokazujemy dane dokumentu.
	$meta = static fn ( string $key ) => (string) get_post_meta( metadata_exists( 'post', $source->ID, $key ) ? $source->ID : $post->ID, $key, true );
	$empty  = '<span class="bip-empty">' . esc_html__( '(brak danych)', 'wp-bip' ) . '</span>';

	$podmiot = $meta( '_bip_podmiot' );
	$osoba   = $meta( '_bip_osoba_sporzadzajaca' );
	$data    = wp_bip_normalize_date( $meta( '_bip_data_wytworzenia' ) );

	$wprowadzil = (int) get_post_meta( $post->ID, '_bip_osoba_wprowadzajaca', true ) ?: (int) $post->post_author;

	$rows = array(
		array( __( 'Podmiot udostępniający', 'wp-bip' ), '' !== $podmiot ? esc_html( $podmiot ) : $empty ),
		array( __( 'Wytworzył(a) / odpowiada za treść', 'wp-bip' ), '' !== $osoba ? esc_html( $osoba ) : $empty ),
		array( __( 'Data wytworzenia', 'wp-bip' ), $data ? wp_bip_time( $data ) : $empty ),
		array( __( 'Wprowadził(a) do BIP', 'wp-bip' ), esc_html( wp_bip_user_name( $wprowadzil ) ) ),
		array( __( 'Data udostępnienia', 'wp-bip' ), wp_bip_time( $post->post_date, true ) ),
	);

	if ( $revision ) {
		$rows[] = array( __( 'Data tej wersji', 'wp-bip' ), wp_bip_time( $revision->post_modified, true ) );
		$rows[] = array( __( 'Wersję zapisał(a)', 'wp-bip' ), esc_html( wp_bip_user_name( (int) $revision->post_author ) ) );
	} elseif ( $post->post_modified !== $post->post_date ) {
		$zmienil = (int) get_post_meta( $post->ID, '_bip_osoba_modyfikujaca', true );
		$value   = wp_bip_time( $post->post_modified, true );
		if ( $zmienil ) {
			$value .= ', ' . esc_html( wp_bip_user_name( $zmienil ) );
		}
		$rows[] = array( __( 'Ostatnia zmiana', 'wp-bip' ), $value );
	}

	if ( wp_bip_option( 'licznik' ) && ! $revision ) {
		$rows[] = array( __( 'Liczba odwiedzin', 'wp-bip' ), '<span data-bip-odwiedziny>' . esc_html( number_format_i18n( (int) get_post_meta( $post->ID, '_bip_odwiedziny', true ) ) ) . '</span>' );
	}

	return array_map( fn ( $row ) => array( 'label' => $row[0], 'value' => $row[1] ), $rows );
}
