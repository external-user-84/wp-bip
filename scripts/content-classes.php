<?php
/**
 * Zrzut atrybutów class z treści w bazie (wpisy, strony, widżety) - wejście dla PurgeCSS.
 * Użycie: npm run content-classes (wp eval-file).
 */
global $wpdb;
$chunks = $wpdb->get_col( "SELECT post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','private','draft') AND post_type NOT IN ('revision','nav_menu_item')" );
foreach ( $wpdb->get_col( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE 'widget\\_%'" ) as $widget ) {
	$chunks[] = is_serialized( $widget ) ? wp_json_encode( maybe_unserialize( $widget ) ) : $widget;
}
$classes = array();
foreach ( $chunks as $html ) {
	if ( preg_match_all( '/class=\\\\?["\']([^"\'\\\\]+)/', (string) $html, $m ) ) {
		foreach ( $m[1] as $list ) {
			foreach ( preg_split( '/\s+/', trim( $list ) ) as $class ) {
				$classes[ $class ] = true;
			}
		}
	}
}
ksort( $classes );
echo '<div class="' . esc_attr( implode( ' ', array_keys( $classes ) ) ) . '"></div>' . "\n";
