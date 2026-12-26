<?php
/**
 * Metryczka dokumentu i rejestr zmian (dwa panele przełączane przyciskami; bez JS widoczne oba).
 *
 * @package WP_BIP
 *
 * @var array $args { @type WP_Post $post, @type WP_Post|null $revision }
 */

defined( 'ABSPATH' ) || exit;

$wp_bip_post     = $args['post'];
$wp_bip_revision = $args['revision'] ?? null;
$wp_bip_rows     = wp_bip_metryczka_rows( $wp_bip_post, $wp_bip_revision );
$wp_bip_register = wp_bip_revision_register( $wp_bip_post->ID );
$wp_bip_labels   = wp_bip_change_labels();
$wp_bip_newest   = $wp_bip_register ? $wp_bip_register[0]['revision']->ID : 0;
?>
<section class="bip-docinfo" data-bip-panels aria-label="<?php esc_attr_e( 'Informacje o dokumencie', 'wp-bip' ); ?>">
	<div class="bip-docinfo__tabs">
		<h2 class="bip-docinfo__heading">
			<button type="button" class="bip-docinfo__toggle" aria-expanded="true" aria-controls="bip-metryczka" data-bip-panel-toggle>
				<?php echo wp_bip_icon( 'metryczka' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Metryczka dokumentu', 'wp-bip' ); ?>
			</button>
		</h2>
		<h2 class="bip-docinfo__heading">
			<button type="button" class="bip-docinfo__toggle" aria-expanded="false" aria-controls="bip-rejestr" data-bip-panel-toggle>
				<?php echo wp_bip_icon( 'historia' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Rejestr zmian', 'wp-bip' ); ?>
			</button>
		</h2>
	</div>

	<div class="bip-docinfo__panel is-open" id="bip-metryczka">
		<dl class="bip-metryczka">
			<?php foreach ( $wp_bip_rows as $wp_bip_row ) : ?>
				<div class="bip-metryczka__row">
					<dt><?php echo esc_html( $wp_bip_row['label'] ); ?></dt>
					<dd><?php echo wp_kses_post( $wp_bip_row['value'] ); ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
	</div>

	<div class="bip-docinfo__panel" id="bip-rejestr">
		<?php if ( $wp_bip_register ) : ?>
			<table class="bip-rejestr">
				<caption class="visually-hidden"><?php esc_html_e( 'Rejestr zmian dokumentu – od najnowszej', 'wp-bip' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Data zmiany', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Osoba', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Zakres', 'wp-bip' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Wersja', 'wp-bip' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $wp_bip_register as $wp_bip_entry ) : ?>
						<?php
						$wp_bip_rev     = $wp_bip_entry['revision'];
						$wp_bip_current = $wp_bip_revision && $wp_bip_revision->ID === $wp_bip_rev->ID;
						?>
						<tr<?php echo $wp_bip_current ? ' class="is-current"' : ''; ?>>
							<td data-label="<?php esc_attr_e( 'Data zmiany', 'wp-bip' ); ?>"><?php echo wp_bip_time( $wp_bip_rev->post_modified, true ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
							<td data-label="<?php esc_attr_e( 'Osoba', 'wp-bip' ); ?>"><?php echo esc_html( wp_bip_user_name( (int) $wp_bip_rev->post_author ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Zakres', 'wp-bip' ); ?>">
								<span class="bip-badges">
									<?php foreach ( $wp_bip_entry['types'] as $wp_bip_type ) : ?>
										<?php // Klasy: bip-badge--publication, bip-badge--content, bip-badge--attachments, bip-badge--metryczka. ?>
										<span class="bip-badge bip-badge--<?php echo esc_attr( $wp_bip_type ); ?>"><?php echo esc_html( $wp_bip_labels[ $wp_bip_type ] ?? $wp_bip_type ); ?></span>
									<?php endforeach; ?>
								</span>
							</td>
							<td data-label="<?php esc_attr_e( 'Wersja', 'wp-bip' ); ?>">
								<?php if ( $wp_bip_current ) : ?>
									<span class="bip-rejestr__here"><?php esc_html_e( 'Przeglądana', 'wp-bip' ); ?></span>
								<?php elseif ( ! $wp_bip_revision && $wp_bip_rev->ID === $wp_bip_newest ) : ?>
									<span class="bip-rejestr__here"><?php esc_html_e( 'Bieżąca', 'wp-bip' ); ?></span>
								<?php else : ?>
									<a class="btn btn-sm btn-outline-primary" href="<?php echo esc_url( add_query_arg( 'rev', $wp_bip_rev->ID, get_permalink( $wp_bip_post ) ) ); ?>">
										<?php esc_html_e( 'Podgląd', 'wp-bip' ); ?><span class="visually-hidden"> <?php /* translators: %s: data */ printf( esc_html__( 'wersji z %s', 'wp-bip' ), esc_html( wp_bip_date( $wp_bip_rev->post_modified, true ) ) ); ?></span>
									</a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p class="mb-0"><?php esc_html_e( 'Dokument nie był zmieniany od publikacji.', 'wp-bip' ); ?></p>
		<?php endif; ?>
	</div>
</section>
