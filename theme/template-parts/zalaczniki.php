<?php
/**
 * Lista załączników. Format i rozmiar pliku są częścią nazwy linku (widoczne i czytane przez czytniki ekranu).
 *
 * @package WP_BIP
 *
 * @var array $args { @type array $items Załączniki z wp_bip_attachments(). }
 */

defined( 'ABSPATH' ) || exit;

$wp_bip_items = $args['items'] ?? array();
if ( ! $wp_bip_items ) {
	return;
}
?>
<section class="bip-attachments" aria-labelledby="bip-zalaczniki-tytul">
	<h2 class="bip-attachments__title" id="bip-zalaczniki-tytul"><?php esc_html_e( 'Załączniki', 'wp-bip' ); ?></h2>
	<ul class="bip-attachments__list">
		<?php foreach ( $wp_bip_items as $wp_bip_item ) : ?>
			<?php
			$wp_bip_info = array_filter( array( $wp_bip_item['type'] ?: wp_bip_file_type( $wp_bip_item['url'] ), wp_bip_filesize( $wp_bip_item['size'] ) ) );
			?>
			<li>
				<?php $wp_bip_download = wp_bip_attachment_download( $wp_bip_item ); ?>
				<a href="<?php echo esc_url( $wp_bip_item['url'] ); ?>"<?php echo '' !== $wp_bip_download ? ' download="' . esc_attr( $wp_bip_download ) . '"' : ''; ?>>
					<?php echo wp_bip_icon( 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<span class="bip-attachments__name"><?php echo esc_html( $wp_bip_item['name'] ); ?></span>
					<?php if ( $wp_bip_info ) : ?>
						<span class="bip-attachments__info">(<?php echo esc_html( implode( ', ', $wp_bip_info ) ); ?>)</span>
					<?php endif; ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
