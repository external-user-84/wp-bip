<?php
/**
 * Pojedyncza informacja (wpis lub strona) – także jej wersja archiwalna (?rev=ID).
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

get_header();
wp_bip_layout_start();

while ( have_posts() ) {
	the_post();
	get_template_part( 'template-parts/document', null, array( 'revision' => wp_bip_current_revision() ) );
}

wp_bip_layout_end();
get_footer();
