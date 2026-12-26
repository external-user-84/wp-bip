<?php
/**
 * Redakcja BIP (§ 11 ust. 1 pkt 2–3 rozporządzenia): adres redakcji i osoby redagujące z ustawień BIP.
 * Dane są służbowe i wpisywane świadomie – nie pobieramy adresów e-mail z kont użytkowników.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Treść sekcji redakcji (HTML).
 */
function wp_bip_redakcja_html(): string {
	$adres = (string) wp_bip_option( 'redakcja_adres' );
	$osoby = (array) wp_bip_option( 'redaktorzy' );

	ob_start();
	if ( '' !== $adres ) {
		?>
		<h2 class="bip-section-title"><?php esc_html_e( 'Adres redakcji', 'wp-bip' ); ?></h2>
		<p class="bip-address"><?php echo nl2br( esc_html( $adres ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
		<?php
	}
	if ( $osoby ) {
		$has = static fn ( string $key ) => (bool) array_filter( array_column( $osoby, $key ) );
		?>
		<h2 class="bip-section-title"><?php esc_html_e( 'Osoby redagujące', 'wp-bip' ); ?></h2>
		<div class="table-responsive">
			<table class="table table-bordered bip-table">
				<caption class="visually-hidden"><?php esc_html_e( 'Osoby redagujące Biuletyn Informacji Publicznej', 'wp-bip' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Imię i nazwisko', 'wp-bip' ); ?></th>
						<?php if ( $has( 'funkcja' ) ) : ?>
							<th scope="col"><?php esc_html_e( 'Funkcja', 'wp-bip' ); ?></th>
						<?php endif; ?>
						<th scope="col"><?php esc_html_e( 'Telefon', 'wp-bip' ); ?></th>
						<?php if ( $has( 'faks' ) ) : ?>
							<th scope="col"><?php esc_html_e( 'Faks', 'wp-bip' ); ?></th>
						<?php endif; ?>
						<th scope="col"><?php esc_html_e( 'Adres e-mail', 'wp-bip' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $osoby as $osoba ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $osoba['imie_nazwisko'] ?? '' ); ?></th>
							<?php if ( $has( 'funkcja' ) ) : ?>
								<td><?php echo esc_html( $osoba['funkcja'] ?? '' ); ?></td>
							<?php endif; ?>
							<td>
								<?php if ( ! empty( $osoba['telefon'] ) ) : ?>
									<a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $osoba['telefon'] ) ); ?>"><?php echo esc_html( $osoba['telefon'] ); ?></a>
								<?php else : ?>
									<span class="bip-empty"><?php esc_html_e( '(brak)', 'wp-bip' ); ?></span>
								<?php endif; ?>
							</td>
							<?php if ( $has( 'faks' ) ) : ?>
								<td><?php echo esc_html( $osoba['faks'] ?? '' ); ?></td>
							<?php endif; ?>
							<td>
								<?php if ( ! empty( $osoba['email'] ) ) : ?>
									<a href="<?php echo esc_attr( 'mailto:' . antispambot( $osoba['email'] ) ); ?>"><?php echo esc_html( antispambot( $osoba['email'] ) ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	} elseif ( current_user_can( 'manage_options' ) ) {
		?>
		<p class="bip-notice"><?php esc_html_e( 'Nie wpisano jeszcze osób redagujących.', 'wp-bip' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-bip' ) ); ?>"><?php esc_html_e( 'Uzupełnij w ustawieniach BIP', 'wp-bip' ); ?></a></p>
		<?php
	}
	return (string) ob_get_clean();
}
