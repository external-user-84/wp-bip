<?php
/**
 * Rejestr zmian i wersje archiwalne informacji (na podstawie rewizji WordPressa).
 *
 * Wersję archiwalną otwiera adres wpisu z parametrem ?rev=ID (format zgodny z poprzednim motywem).
 * Pokazujemy wyłącznie rewizje oglądanego, opublikowanego wpisu, bez autozapisów i bez wersji sprzed publikacji.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'query_vars',
	function ( array $vars ) {
		$vars[] = 'rev';
		return $vars;
	}
);

/**
 * Rewizja wskazana w ?rev=, o ile należy do bieżącego opublikowanego wpisu i jest w rejestrze zmian.
 */
function wp_bip_current_revision(): ?WP_Post {
	static $cache = array();
	$rev_id = absint( get_query_var( 'rev' ) );
	if ( ! $rev_id || ! is_singular( wp_bip_post_types() ) ) {
		return null;
	}
	$post_id = (int) get_queried_object_id();
	$key     = $post_id . ':' . $rev_id;
	if ( ! array_key_exists( $key, $cache ) ) {
		$cache[ $key ] = null;
		foreach ( wp_bip_revision_register( $post_id ) as $entry ) {
			if ( $entry['revision']->ID === $rev_id ) {
				$cache[ $key ] = $entry['revision'];
				break;
			}
		}
	}
	return $cache[ $key ];
}

/**
 * Nieprawidłowe ?rev= (cudza rewizja, autozapis, nieopublikowany wpis) = 404.
 */
add_action(
	'template_redirect',
	function () {
		if ( get_query_var( 'rev' ) && is_singular() && ! wp_bip_current_revision() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	},
	5
);

/**
 * Oznaczenie zakresu zmiany przy tworzeniu rewizji (po skopiowaniu do niej wersjonowanych meta).
 */
add_action(
	'_wp_put_post_revision',
	function ( int $revision_id, int $post_id ) {
		$previous = wp_get_post_revisions(
			$post_id,
			array(
				'posts_per_page' => 1,
				'exclude'        => array( $revision_id ),
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		$previous = $previous ? reset( $previous ) : null;
		$types    = $previous ? wp_bip_revision_diff( get_post( $revision_id ), $previous ) : array( 'content' );
		update_metadata( 'post', $revision_id, '_bip_change_type', implode( ',', $types ?: array( 'content' ) ) );
	},
	20,
	2
);

/**
 * Zakres różnic między dwiema wersjami: content (tytuł, treść, zajawka), attachments, metryczka.
 */
function wp_bip_revision_diff( WP_Post $a, WP_Post $b ): array {
	$types = array();
	foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $field ) {
		if ( normalize_whitespace( $a->$field ) !== normalize_whitespace( $b->$field ) ) {
			$types[] = 'content';
			break;
		}
	}
	if ( wp_bip_attachments_signature( $a->ID ) !== wp_bip_attachments_signature( $b->ID ) ) {
		$types[] = 'attachments';
	}
	foreach ( wp_bip_metryczka_fields() as [ $meta ] ) {
		if ( (string) get_post_meta( $a->ID, $meta, true ) !== (string) get_post_meta( $b->ID, $meta, true ) ) {
			$types[] = 'metryczka';
			break;
		}
	}
	return $types;
}

/**
 * Nazwy zakresów zmian.
 */
function wp_bip_change_labels(): array {
	return array(
		'publication' => __( 'Publikacja', 'wp-bip' ),
		'content'     => __( 'Treść', 'wp-bip' ),
		'attachments' => __( 'Załączniki', 'wp-bip' ),
		'metryczka'   => __( 'Metryczka', 'wp-bip' ),
	);
}

/**
 * Rejestr zmian wpisu: od najnowszej zmiany do publikacji (pierwsza pozycja = wersja bieżąca).
 *
 * @return array<int,array{revision:WP_Post,types:string[]}>
 */
function wp_bip_revision_register( int $post_id ): array {
	static $cache = array();
	if ( isset( $cache[ $post_id ] ) ) {
		return $cache[ $post_id ];
	}
	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, wp_bip_post_types(), true ) || post_password_required( $post ) ) {
		return $cache[ $post_id ] = array();
	}

	$published = (int) get_post_time( 'U', true, $post );
	$revisions = array_reverse( wp_get_post_revisions( $post_id, array( 'orderby' => 'ID', 'order' => 'DESC' ) ) ); // Od najstarszej.

	$publication = null;
	$changes     = array();
	foreach ( $revisions as $revision ) {
		if ( wp_is_post_autosave( $revision ) || str_contains( (string) $revision->post_name, 'autosave' ) ) {
			continue;
		}
		$time = (int) strtotime( $revision->post_modified_gmt . ' UTC' );
		if ( $time <= $published + 2 ) {
			$publication = $revision; // Ostatnia wersja z chwili publikacji.
			continue;
		}
		$changes[] = $revision;
	}

	// Wersje bez rzeczywistej różnicy względem poprzedniej (np. podwójny zapis formularza) są pomijane.
	$register = array();
	if ( $publication ) {
		$register[] = array(
			'revision' => $publication,
			'types'    => array( 'publication' ),
		);
	}
	$previous = $publication;
	foreach ( $changes as $revision ) {
		$types = $previous ? wp_bip_revision_diff( $revision, $previous ) : array();
		if ( ! $types && $previous ) {
			continue;
		}
		if ( ! $types ) {
			$stored = (string) get_metadata( 'post', $revision->ID, '_bip_change_type', true );
			$types  = $stored ? explode( ',', $stored ) : array( 'content' );
		}
		$register[] = array(
			'revision' => $revision,
			'types'    => $types,
		);
		$previous = $revision;
	}

	return $cache[ $post_id ] = array_reverse( $register );
}
