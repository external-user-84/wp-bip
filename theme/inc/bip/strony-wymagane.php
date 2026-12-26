<?php
/**
 * Strony wymagane w BIP i kreator, który je tworzy (BIP → Strony wymagane):
 * Redakcja BIP, Instrukcja korzystania z BIP, Mapa strony, Informacje nieudostępnione w BIP,
 * Deklaracja dostępności, Ochrona danych osobowych (RODO).
 *
 * Opublikowane strony wymagane pojawiają się automatycznie w stałym menu stopki (Mapa strony - w nagłówku),
 * patrz inc/bip/odnosniki.php. Szkic trafia tam dopiero po opublikowaniu przez redaktora.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Definicje stron: klucz => [tytuł, slug, szablon, status po utworzeniu, opis].
 */
function wp_bip_required_pages(): array {
	return array(
		'redakcja'         => array( __( 'Redakcja BIP', 'wp-bip' ), 'redakcja-bip', 'template-redakcja.php', 'publish', __( 'Adres redakcji i osoby redagujące (§ 11 ust. 1 pkt 2-3 rozporządzenia). Dane z ustawień BIP.', 'wp-bip' ) ),
		'instrukcja'       => array( __( 'Instrukcja korzystania z BIP', 'wp-bip' ), 'instrukcja-korzystania-z-bip', '', 'publish', __( 'Wymagana przez § 11 ust. 1 pkt 4. Kreator wstawia gotowy opis obsługi tego serwisu.', 'wp-bip' ) ),
		'mapa'             => array( __( 'Mapa strony', 'wp-bip' ), 'mapa-strony', 'template-mapa.php', 'publish', __( 'Spis działów, dokumentów i stron - generowany automatycznie.', 'wp-bip' ) ),
		'nieudostepnione'  => array( __( 'Informacje nieudostępnione w BIP', 'wp-bip' ), 'informacje-nieudostepnione-w-bip', '', 'draft', __( 'Jak uzyskać informację publiczną, której nie ma w BIP (wniosek). Szkic do uzupełnienia danymi podmiotu.', 'wp-bip' ) ),
		'dostepnosc'       => array( __( 'Deklaracja dostępności', 'wp-bip' ), 'deklaracja-dostepnosci', '', 'draft', __( 'Wymagana ustawą o dostępności cyfrowej. Szkic według wzoru - do uzupełnienia.', 'wp-bip' ) ),
		'rodo'             => array( __( 'Ochrona danych osobowych (RODO)', 'wp-bip' ), 'ochrona-danych-osobowych', '', 'draft', __( 'Klauzula informacyjna (art. 13 RODO). Szkic do uzupełnienia.', 'wp-bip' ) ),
	);
}

/**
 * Istniejąca strona dla klucza (zapamiętane ID, szablon albo slug).
 */
function wp_bip_required_page( string $key ): ?WP_Post {
	$defs = wp_bip_required_pages();
	if ( ! isset( $defs[ $key ] ) ) {
		return null;
	}
	[ , $slug, $template ] = $defs[ $key ];
	$map = (array) get_option( 'wp_bip_strony', array() );
	if ( ! empty( $map[ $key ] ) ) {
		$page = get_post( (int) $map[ $key ] );
		if ( $page && 'page' === $page->post_type && 'trash' !== $page->post_status ) {
			return $page;
		}
	}
	if ( $template ) {
		$found = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
				'meta_key'    => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $template, // phpcs:ignore WordPress.DB.SlowDBQuery
				'numberposts' => 1,
			)
		);
		if ( $found ) {
			return $found[0];
		}
	}
	if ( 'rodo' === $key && (int) get_option( 'wp_page_for_privacy_policy' ) ) {
		$privacy = get_post( (int) get_option( 'wp_page_for_privacy_policy' ) );
		if ( $privacy && 'publish' === $privacy->post_status ) {
			return $privacy;
		}
	}
	$page = get_page_by_path( $slug );
	return $page && 'trash' !== $page->post_status ? $page : null;
}

/**
 * Utworzenie strony wymaganej.
 */
function wp_bip_create_required_page( string $key ): ?int {
	$defs = wp_bip_required_pages();
	if ( ! isset( $defs[ $key ] ) || wp_bip_required_page( $key ) ) {
		return null;
	}
	[ $title, $slug, $template, $status ] = $defs[ $key ];
	// Administrator bez prawa publikacji: strony powstają jako szkice do opublikowania przez redaktora.
	if ( function_exists( 'wp_bip_admin_restricted' ) && wp_bip_admin_restricted() ) {
		$status = 'draft';
	}
	$contents = require WP_BIP_DIR . '/inc/bip/strony-tresci.php';
	add_filter( 'wp_bip_require_metryczka', '__return_false' ); // Metryczka jest podana w meta_input.
	$id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_title'   => $title,
			'post_name'    => $slug,
			'post_status'  => $status,
			'post_content' => $contents[ $key ] ?? '',
			'meta_input'   => array_filter(
				array(
					'_wp_page_template'        => $template,
					'_bip_podmiot'             => wp_bip_podmiot(),
					'_bip_osoba_sporzadzajaca' => __( 'Redakcja BIP', 'wp-bip' ),
					'_bip_data_wytworzenia'    => wp_date( 'Y-m-d' ),
				)
			),
		),
		true
	);
	remove_filter( 'wp_bip_require_metryczka', '__return_false' );
	if ( is_wp_error( $id ) ) {
		return null;
	}
	$map         = (array) get_option( 'wp_bip_strony', array() );
	$map[ $key ] = $id;
	update_option( 'wp_bip_strony', $map, false );
	return $id;
}

/**
 * ID istniejących stron wymaganych.
 *
 * @return int[]
 */
function wp_bip_required_page_ids(): array {
	static $ids = null;
	if ( null === $ids ) {
		$ids = array();
		foreach ( array_keys( wp_bip_required_pages() ) as $key ) {
			$page = wp_bip_required_page( $key );
			if ( $page ) {
				$ids[] = (int) $page->ID;
			}
		}
	}
	return $ids;
}

/**
 * Stron wymaganych nie można przenieść do kosza ani usunąć (także szkiców) - znika „Przenieś do kosza”,
 * a próba z listy lub akcji masowej kończy się odmową. Treść nadal można edytować.
 */
add_filter(
	'map_meta_cap',
	function ( array $caps, string $cap, int $user_id, array $args ) {
		if ( in_array( $cap, array( 'delete_post', 'delete_page' ), true ) && ! empty( $args[0] ) && 'page' === get_post_type( (int) $args[0] )
			&& in_array( (int) $args[0], wp_bip_required_page_ids(), true ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	},
	10,
	4
);

/*
 * Ekran kreatora.
 */
add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'wp-bip', __( 'Strony wymagane', 'wp-bip' ), __( 'Strony wymagane', 'wp-bip' ), 'manage_options', 'wp-bip-strony', 'wp_bip_required_pages_screen' );
	}
);

add_action(
	'admin_post_wp_bip_create_page',
	function () {
		$key = sanitize_key( $_POST['strona'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'wp_bip_create_page_' . $key );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Brak uprawnień.', 'wp-bip' ), 403 );
		}
		$keys = 'wszystkie' === $key ? array_keys( wp_bip_required_pages() ) : array( $key );
		$made = 0;
		foreach ( $keys as $k ) {
			$made += wp_bip_create_required_page( $k ) ? 1 : 0;
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'wp-bip-strony', 'utworzono' => $made ), admin_url( 'admin.php' ) ) );
		exit;
	}
);

function wp_bip_required_pages_screen(): void {
	$missing = 0;
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Strony wymagane w BIP', 'wp-bip' ); ?></h1>
		<?php if ( isset( $_GET['utworzono'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php
				/* translators: %d: liczba stron */
				printf( esc_html__( 'Utworzono stron: %d. Szkice uzupełnij danymi podmiotu i opublikuj.', 'wp-bip' ), absint( $_GET['utworzono'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
				?>
			</p></div>
		<?php endif; ?>
		<p><?php esc_html_e( 'Kreator tworzy brakujące strony z gotową treścią. Opublikowane strony pojawiają się automatycznie w stopce (Mapa strony - w menu w nagłówku); szkic pojawi się tam po opublikowaniu przez redaktora.', 'wp-bip' ); ?></p>
		<table class="widefat striped">
			<caption class="screen-reader-text"><?php esc_html_e( 'Stan stron wymaganych', 'wp-bip' ); ?></caption>
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Strona', 'wp-bip' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Opis', 'wp-bip' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Stan', 'wp-bip' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( wp_bip_required_pages() as $key => [ $title, , , , $desc ] ) : ?>
					<?php $page = wp_bip_required_page( $key ); ?>
					<tr>
						<th scope="row"><?php echo esc_html( $title ); ?></th>
						<td><?php echo esc_html( $desc ); ?></td>
						<td>
							<?php if ( $page && 'publish' === $page->post_status ) : ?>
								<span class="wp-bip-status wp-bip-status--ok"><?php esc_html_e( 'Opublikowana', 'wp-bip' ); ?></span>
								<a href="<?php echo esc_url( get_permalink( $page ) ); ?>"><?php esc_html_e( 'Zobacz', 'wp-bip' ); ?><span class="screen-reader-text"> <?php echo esc_html( $title ); ?></span></a>
								<?php if ( current_user_can( 'edit_post', $page->ID ) ) : ?>
									| <a href="<?php echo esc_url( (string) get_edit_post_link( $page ) ); ?>"><?php esc_html_e( 'Edytuj', 'wp-bip' ); ?><span class="screen-reader-text"> <?php echo esc_html( $title ); ?></span></a>
								<?php endif; ?>
							<?php elseif ( $page ) : ?>
								<span class="wp-bip-status wp-bip-status--warn"><?php esc_html_e( 'Szkic - do uzupełnienia', 'wp-bip' ); ?></span>
								<?php if ( current_user_can( 'edit_post', $page->ID ) ) : ?>
									<a href="<?php echo esc_url( (string) get_edit_post_link( $page ) ); ?>"><?php esc_html_e( 'Edytuj', 'wp-bip' ); ?><span class="screen-reader-text"> <?php echo esc_html( $title ); ?></span></a>
								<?php endif; ?>
							<?php else : ?>
								<?php ++$missing; ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="wp_bip_create_page">
									<input type="hidden" name="strona" value="<?php echo esc_attr( $key ); ?>">
									<?php wp_nonce_field( 'wp_bip_create_page_' . $key ); ?>
									<button type="submit" class="button"><?php esc_html_e( 'Utwórz', 'wp-bip' ); ?><span class="screen-reader-text"> <?php echo esc_html( $title ); ?></span></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $missing > 1 ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wp_bip_create_page">
				<input type="hidden" name="strona" value="wszystkie">
				<?php wp_nonce_field( 'wp_bip_create_page_wszystkie' ); ?>
				<?php submit_button( __( 'Utwórz wszystkie brakujące', 'wp-bip' ) ); ?>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Kokpit: przypomnienie o brakujących stronach, menu i danych redakcji.
 */
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! current_user_can( 'manage_options' ) || ! $screen || 'dashboard' !== $screen->id ) {
			return;
		}
		$problems = array();
		foreach ( wp_bip_required_pages() as $key => [ $title ] ) {
			$page = wp_bip_required_page( $key );
			if ( ! $page || 'publish' !== $page->post_status ) {
				$problems[] = $title;
			}
		}
		$menus = array_diff_key( wp_bip_menu_locations(), array_filter( get_nav_menu_locations() ) );
		$dane = function_exists( 'wp_bip_dane_missing' ) ? wp_bip_dane_missing() : array();
		if ( ! $problems && ! $menus && ! $dane && wp_bip_option( 'redaktorzy' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'BIP - do uzupełnienia:', 'wp-bip' ) . '</strong></p><ul class="ul-disc">';
		if ( $problems ) {
			/* translators: %s: lista stron */
			echo '<li>' . esc_html( sprintf( __( 'strony: %s', 'wp-bip' ), implode( ', ', $problems ) ) ) . ' - <a href="' . esc_url( admin_url( 'admin.php?page=wp-bip-strony' ) ) . '">' . esc_html__( 'kreator stron', 'wp-bip' ) . '</a></li>';
		}
		if ( $menus ) {
			/* translators: %s: lista menu */
			echo '<li>' . esc_html( sprintf( __( 'menu bez przypisania: %s', 'wp-bip' ), implode( ', ', $menus ) ) ) . ' - <a href="' . esc_url( admin_url( 'nav-menus.php?action=locations' ) ) . '">' . esc_html__( 'lokalizacje menu', 'wp-bip' ) . '</a></li>';
		}
		if ( $dane ) {
			/* translators: %s: lista pól */
			echo '<li>' . esc_html( sprintf( __( 'dane podmiotu: %s', 'wp-bip' ), implode( ', ', $dane ) ) ) . ' - <a href="' . esc_url( admin_url( 'admin.php?page=wp-bip' ) ) . '">' . esc_html__( 'ustawienia BIP', 'wp-bip' ) . '</a></li>';
		}
		if ( ! wp_bip_option( 'redaktorzy' ) ) {
			echo '<li>' . esc_html__( 'dane osób redagujących', 'wp-bip' ) . ' - <a href="' . esc_url( admin_url( 'admin.php?page=wp-bip' ) ) . '">' . esc_html__( 'ustawienia BIP', 'wp-bip' ) . '</a></li>';
		}
		echo '</ul></div>';
	}
);
