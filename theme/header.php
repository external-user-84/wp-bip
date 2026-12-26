<?php
/**
 * Nagłówek: skróty klawiszowe (skip links), pasek górny z menu głównym (stałe: bip.gov.pl, strona podmiotu,
 * mapa strony - inc/bip/odnosniki.php) i przełącznikiem trybu ciemnego (inc/bip/tryb-ciemny.php), znak BIP
 * z nazwą podmiotu i wyszukiwarka.
 * Na telefonie w pasku górnym zostaje sam przełącznik; menu główne (przenoszone skryptem), wyszukiwarka oraz menu
 * podmiotowe i przedmiotowe są w jednym rozwijanym panelu.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

$wp_bip_header_links = wp_bip_header_links();
?>
<!doctype html>
<html <?php language_attributes(); ?> class="no-js">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<nav class="bip-skiplinks" aria-label="<?php esc_attr_e( 'Skróty', 'wp-bip' ); ?>">
	<ul>
		<li><a href="#tresc"><?php esc_html_e( 'Przejdź do treści', 'wp-bip' ); ?></a></li>
		<?php if ( $wp_bip_header_links ) : ?>
			<li><a href="#menu-glowne"><?php esc_html_e( 'Przejdź do menu głównego', 'wp-bip' ); ?></a></li>
		<?php endif; ?>
		<?php if ( has_nav_menu( 'menu_podmiotowe' ) ) : ?>
			<li><a href="#menu-podmiotowe"><?php esc_html_e( 'Przejdź do menu podmiotowego', 'wp-bip' ); ?></a></li>
		<?php endif; ?>
		<?php if ( has_nav_menu( 'menu_przedmiotowe' ) ) : ?>
			<li><a href="#menu-przedmiotowe"><?php esc_html_e( 'Przejdź do menu przedmiotowego', 'wp-bip' ); ?></a></li>
		<?php endif; ?>
		<li><a href="#bip-szukaj"><?php esc_html_e( 'Przejdź do wyszukiwarki', 'wp-bip' ); ?></a></li>
		<li><a href="#stopka"><?php esc_html_e( 'Przejdź do stopki', 'wp-bip' ); ?></a></li>
	</ul>
</nav>

<header class="bip-header">
	<div class="bip-topbar">
		<div class="container bip-topbar__inner">
			<?php if ( $wp_bip_header_links ) : ?>
				<nav class="bip-mainnav" id="menu-glowne" aria-label="<?php esc_attr_e( 'Menu główne', 'wp-bip' ); ?>" tabindex="-1">
					<?php wp_bip_render_links( $wp_bip_header_links, 'primary', 'bip-mainnav__list' ); ?>
				</nav>
			<?php endif; ?>
			<?php wp_bip_theme_switch(); ?>
		</div>
	</div>

	<div class="container bip-header__inner">
		<a class="bip-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"<?php echo is_front_page() && ! is_paged() ? ' aria-current="page"' : ''; ?>>
			<img class="bip-brand__bip" src="<?php echo esc_url( WP_BIP_URI . '/assets/img/logo-bip.svg' ); ?>" width="150" height="64" alt="<?php esc_attr_e( 'BIP', 'wp-bip' ); ?>">
			<?php
			$wp_bip_logo = (int) get_theme_mod( 'custom_logo' );
			if ( $wp_bip_logo ) {
				echo wp_get_attachment_image(
					$wp_bip_logo,
					array( 128, 64 ),
					false,
					array(
						'class'   => 'bip-brand__herb',
						'alt'     => '',
						'loading' => 'eager',
					)
				);
			}
			?>
			<span class="bip-brand__text">
				<span class="bip-brand__name"><?php bloginfo( 'name' ); ?></span>
				<?php if ( get_bloginfo( 'description' ) ) : ?>
					<span class="bip-brand__desc"><?php bloginfo( 'description' ); ?></span>
				<?php endif; ?>
				<span class="visually-hidden"> - <?php esc_html_e( 'strona główna', 'wp-bip' ); ?></span>
			</span>
		</a>

		<button type="button" class="bip-menu-toggle" aria-expanded="false" aria-controls="bip-nawigacja">
			<?php echo wp_bip_icon( 'menu', 'bip-menu-toggle__open' ) . wp_bip_icon( 'zamknij', 'bip-menu-toggle__close' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<span><?php esc_html_e( 'Menu', 'wp-bip' ); ?></span>
		</button>

		<div class="bip-header__nav" id="bip-nawigacja">
			<div class="bip-header__mainnav" data-bip-mobile-mainnav></div>

			<?php get_search_form( array( 'aria_label' => __( 'Wyszukiwarka', 'wp-bip' ) ) ); ?>

			<div class="bip-header__menus" data-bip-mobile-menus></div>
		</div>
	</div>
</header>
