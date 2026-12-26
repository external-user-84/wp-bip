<?php
/**
 * Rozdzielenie ról: administrator zarządza serwisem, a treści publikuje redakcja.
 *
 * Gdy opcja jest włączona (BIP → Ustawienia, domyślnie tak), administrator nie publikuje informacji i nie zmienia
 * opublikowanych ani cudzych dokumentów - może co najwyżej przygotować szkic, który publikuje redaktor.
 * Dane konta administratora nie trafiają więc do metryczek i rejestru zmian. Blokada działa tylko wtedy,
 * gdy istnieje co najmniej jedno inne konto z prawem publikacji (żeby nie zablokować serwisu).
 *
 * Dodatkowo: autor w RSS i oEmbed to podmiot (bez danych kont) oraz ostrzeżenie, gdy wyświetlana nazwa
 * konta jest taka sama jak login (login byłby wtedy widoczny w metryczce).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Czy jest konto spoza administratorów, które może publikować (np. Redaktor).
 */
function wp_bip_has_publishers(): bool {
	static $has = null;
	if ( null === $has ) {
		$has = (bool) get_users(
			array(
				'capability__in' => array( 'publish_posts', 'publish_pages' ),
				'role__not_in'   => array( 'administrator' ),
				'number'         => 1,
				'fields'         => 'ID',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array(
						'key'     => 'user_status',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'user_status',
						'value'   => 'deactive',
						'compare' => '!=',
					),
				),
			)
		);
	}
	return $has;
}

/**
 * Czy dla tego konta obowiązuje blokada publikowania.
 */
function wp_bip_admin_restricted( ?WP_User $user = null ): bool {
	$user = $user ?? wp_get_current_user();
	return $user && $user->exists() && in_array( 'administrator', (array) $user->roles, true )
		&& wp_bip_option( 'admin_bez_tresci' ) && wp_bip_has_publishers();
}

add_filter(
	'user_has_cap',
	function ( array $allcaps, array $caps, array $args, WP_User $user ) {
		static $busy = false;
		if ( $busy || ! in_array( 'administrator', (array) $user->roles, true ) || ! wp_bip_option( 'admin_bez_tresci' ) ) {
			return $allcaps;
		}
		$busy = true; // wp_bip_has_publishers() sprawdza uprawnienia innych kont - bez rekurencji.
		$restricted = wp_bip_has_publishers();
		$busy = false;
		if ( ! $restricted ) {
			return $allcaps;
		}
		foreach ( wp_bip_post_types() as $type ) {
			$cap = get_post_type_object( $type )->cap ?? null;
			if ( ! $cap ) {
				continue;
			}
			foreach ( array( 'publish_posts', 'edit_published_posts', 'edit_others_posts', 'edit_private_posts', 'delete_published_posts', 'delete_others_posts', 'delete_private_posts' ) as $key ) {
				if ( ! empty( $cap->$key ) ) {
					$allcaps[ $cap->$key ] = false;
				}
			}
		}
		return $allcaps;
	},
	10,
	4
);

/**
 * Komunikat dla administratora: dlaczego nie widzi „Opublikuj” i kto publikuje.
 */
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || ! current_user_can( 'manage_options' ) || ! in_array( $screen->base, array( 'post', 'edit', 'dashboard' ), true ) ) {
			return;
		}
		if ( wp_bip_admin_restricted() ) {
			if ( 'dashboard' === $screen->base ) {
				return;
			}
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Administrator nie publikuje informacji w BIP i nie zmienia opublikowanych dokumentów - robi to redakcja (konta z rolą Redaktor). Możesz przygotować szkic; opublikuje go redaktor i to jego dane trafią do metryczki.', 'wp-bip' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wp-bip' ) ) . '">' . esc_html__( 'Ustawienia BIP', 'wp-bip' ) . '</a></p></div>';
		} elseif ( wp_bip_option( 'admin_bez_tresci' ) && 'dashboard' === $screen->base ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'BIP: nie ma aktywnego konta redaktora, więc administrator może publikować. Załóż konto z rolą Redaktor - administrator przestanie wtedy publikować, a jego dane nie będą widoczne w metryczkach.', 'wp-bip' ) . ' <a href="' . esc_url( admin_url( 'user-new.php' ) ) . '">' . esc_html__( 'Dodaj użytkownika', 'wp-bip' ) . '</a></p></div>';
		}
	}
);

/*
 * Autor w kanale RSS i w oEmbed - podmiot zamiast konta.
 */
add_filter( 'the_author', fn ( $name ) => is_feed() ? wp_bip_podmiot() : $name );
add_filter(
	'oembed_response_data',
	function ( array $data ) {
		$data['author_name'] = wp_bip_podmiot();
		$data['author_url']  = home_url( '/' );
		return $data;
	}
);

/**
 * Konta, których wyświetlana nazwa (używana w metryczce) jest taka sama jak login.
 *
 * @return WP_User[]
 */
function wp_bip_users_exposing_login(): array {
	$out = array();
	foreach ( get_users( array( 'capability__in' => array( 'edit_posts', 'edit_pages' ) ) ) as $user ) {
		$name = trim( $user->first_name . ' ' . $user->last_name );
		$name = '' !== $name ? $name : $user->display_name;
		if ( 0 === strcasecmp( $name, $user->user_login ) ) {
			$out[] = $user;
		}
	}
	return $out;
}

add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'users', 'profile', 'user-edit' ), true ) || ! current_user_can( 'list_users' ) ) {
			return;
		}
		$users = wp_bip_users_exposing_login();
		if ( ! $users ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Te konta pokazują w metryczce nazwę identyczną z loginem, więc login byłby publicznie widoczny. Uzupełnij imię i nazwisko w profilu:', 'wp-bip' ) . '</p><ul class="ul-disc">';
		foreach ( $users as $user ) {
			echo '<li><a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">' . esc_html( $user->user_login ) . '</a></li>';
		}
		echo '</ul></div>';
	}
);
