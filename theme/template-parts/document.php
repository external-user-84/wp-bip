<?php
/**
 * Dokument BIP: tytuł, data, akcje (druk, PDF), treść, załączniki, metryczka i rejestr zmian.
 *
 * @package WP_BIP
 *
 * @var array $args { @type WP_Post|null $revision Wersja archiwalna. }
 */

defined( 'ABSPATH' ) || exit;

$wp_bip_post     = get_post();
$wp_bip_revision = $args['revision'] ?? null;
$wp_bip_source   = $wp_bip_revision ?? $wp_bip_post;
$wp_bip_is_bip   = in_array( $wp_bip_post->post_type, wp_bip_post_types(), true ) && ! is_page_template( array( 'template-mapa.php' ) );
$wp_bip_url      = $wp_bip_revision ? add_query_arg( 'rev', $wp_bip_revision->ID, get_permalink() ) : get_permalink();
// Dokument chroniony hasłem: do podania hasła tylko formularz – bez załączników, metryczki, rejestru i wersji archiwalnych.
$wp_bip_locked   = post_password_required( $wp_bip_post );
if ( $wp_bip_locked ) {
	$wp_bip_revision = null;
	$wp_bip_source   = $wp_bip_post;
}
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'bip-doc' ); ?><?php echo $wp_bip_is_bip ? wp_bip_visit_attr( $wp_bip_post ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<header class="bip-doc__header">
		<h1 class="bip-doc__title"><?php echo esc_html( get_the_title( $wp_bip_source ) ); ?></h1>
		<?php if ( 'post' === $wp_bip_post->post_type ) : ?>
			<p class="bip-doc__date"><?php echo wp_bip_time( get_post()->post_date ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
		<?php endif; ?>
		<?php if ( $wp_bip_is_bip && ! $wp_bip_locked ) : ?>
			<div class="bip-doc__actions">
				<button type="button" class="btn btn-warning" data-bip-print><?php echo wp_bip_icon( 'printer' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Drukuj', 'wp-bip' ); ?></button>
				<?php if ( wp_bip_pdf_enabled() ) : ?>
					<a class="btn btn-success" href="<?php echo esc_url( add_query_arg( 'bip', 'pdf', $wp_bip_url ) ); ?>" rel="nofollow"<?php echo wp_bip_option( 'pobieranie' ) ? ' download' : ''; ?>><?php echo wp_bip_icon( 'pdf' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'PDF', 'wp-bip' ); ?><span class="visually-hidden"> – <?php esc_html_e( 'pobierz dokument w formacie PDF', 'wp-bip' ); ?></span></a>
				<?php endif; ?>
				<?php if ( $wp_bip_revision ) : ?>
					<a class="btn btn-primary" href="<?php the_permalink(); ?>"><?php echo wp_bip_icon( 'wstecz' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Aktualna wersja', 'wp-bip' ); ?></a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</header>

	<?php if ( $wp_bip_revision ) : ?>
		<div class="bip-archival" role="note">
			<?php echo wp_bip_icon( 'historia' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<p>
				<?php
				printf(
					/* translators: %s: data wersji */
					esc_html__( 'Przeglądasz wersję archiwalną z %s. Treść mogła zostać później zmieniona.', 'wp-bip' ),
					wp_bip_time( $wp_bip_revision->post_modified, true ) // phpcs:ignore WordPress.Security.EscapeOutput
				);
				?>
				<a href="<?php the_permalink(); ?>"><?php esc_html_e( 'Przejdź do aktualnej wersji', 'wp-bip' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<div class="entry-content">
		<?php
		if ( $wp_bip_revision ) {
			echo apply_filters( 'the_content', $wp_bip_revision->post_content ); // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			the_content();
			wp_link_pages(
				array(
					'before' => '<nav class="bip-page-links" aria-label="' . esc_attr__( 'Strony dokumentu', 'wp-bip' ) . '">',
					'after'  => '</nav>',
				)
			);
		}
		?>
	</div>

	<?php
	if ( $wp_bip_is_bip && ! $wp_bip_locked ) {
		get_template_part( 'template-parts/zalaczniki', null, array( 'items' => wp_bip_attachments_public( $wp_bip_source->ID ) ) );
	}
	?>

	<p class="bip-print-only bip-print-footer">
		<?php
		printf(
			/* translators: 1: data, 2: adres */
			esc_html__( 'Wydruk z dnia %1$s pochodzi ze strony %2$s', 'wp-bip' ),
			// W PDF (zapisywanym w pamięci podręcznej) – data ostatniej zmiany dokumentu zamiast daty wygenerowania pliku.
			esc_html( wp_bip_pdf_rendering() ? wp_date( 'j F Y', (int) get_post_modified_time( 'U', true, $wp_bip_source ) ) : wp_date( 'j F Y' ) ),
			esc_html( $wp_bip_url )
		);
		?>
	</p>
</article>

<?php
if ( $wp_bip_is_bip && ! $wp_bip_locked ) {
	get_template_part(
		'template-parts/metryczka',
		null,
		array(
			'post'     => $wp_bip_post,
			'revision' => $wp_bip_revision,
		)
	);
}
