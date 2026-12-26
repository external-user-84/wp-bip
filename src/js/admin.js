/**
 * Skrypt panelu: załączniki (wybór pliku, kolejność przyciskami i przeciąganiem), lista osób redagujących,
 * sprawdzenie metryczki przed publikacją, ustawienia poczty (typowe serwery SMTP).
 */
/* global jQuery, wp */
( function ( $ ) {
	'use strict';

	$( function () {
		const $list = $( '.wp-bip-attachments' );
		const $status = $( '#wp-bip-attachments-status' );
		const announce = ( text ) => $status.text( '' ).text( text );
		const rowName = ( $row ) => $row.find( '.wp-bip-attachment-name' ).val() || 'załącznik';

		if ( $list.length ) {
			$list.sortable( {
				handle: '.wp-bip-drag',
				placeholder: 'ui-sortable-placeholder',
				axis: 'y',
				tolerance: 'pointer',
			} );

			$( '.wp-bip-attachment-add' ).on( 'click', function () {
				const html = document.getElementById( 'wp-bip-attachment-template' ).innerHTML;
				const uid = 'bip-att-' + Date.now();
				const $row = $( html.replace( /bip-att-\d+/g, uid ) );
				$list.append( $row );
				$row.find( '.wp-bip-attachment-pick' ).trigger( 'click' );
			} );

			$list.on( 'click', '.wp-bip-attachment-remove', function () {
				const $row = $( this ).closest( '.wp-bip-attachment' );
				const name = rowName( $row );
				const $next = $row.next().length ? $row.next() : $row.prev();
				$row.remove();
				announce( 'Usunięto: ' + name + '.' );
				( $next.length ? $next.find( '.wp-bip-attachment-name' ) : $( '.wp-bip-attachment-add' ) ).trigger( 'focus' );
			} );

			$list.on( 'click', '.wp-bip-attachment-up, .wp-bip-attachment-down', function () {
				const $button = $( this );
				const $row = $button.closest( '.wp-bip-attachment' );
				const up = $button.hasClass( 'wp-bip-attachment-up' );
				const $sibling = up ? $row.prev() : $row.next();
				if ( ! $sibling.length ) {
					announce( up ? 'To pierwszy załącznik.' : 'To ostatni załącznik.' );
					return;
				}
				up ? $row.insertBefore( $sibling ) : $row.insertAfter( $sibling );
				$button.trigger( 'focus' );
				announce( rowName( $row ) + ': pozycja ' + ( $row.index() + 1 ) + ' z ' + $list.children().length + '.' );
			} );

			$list.on( 'click', '.wp-bip-attachment-pick', function () {
				const $row = $( this ).closest( '.wp-bip-attachment' );
				const frame = wp.media( {
					title: 'Wybierz plik załącznika',
					button: { text: 'Użyj tego pliku' },
					multiple: false,
				} );
				frame.on( 'select', function () {
					const file = frame.state().get( 'selection' ).first().toJSON();
					$row.find( '.wp-bip-attachment-url' ).val( file.url );
					$row.find( '.wp-bip-attachment-id' ).val( file.id );
					const $name = $row.find( '.wp-bip-attachment-name' );
					if ( ! $name.val() ) {
						$name.val( file.title || file.filename );
					}
					$name.trigger( 'focus' );
				} );
				frame.open();
			} );
		}

		// Osoby redagujące (ustawienia BIP).
		const $editors = $( '.wp-bip-redaktorzy' );
		if ( $editors.length ) {
			const base = $editors.data( 'name' );
			const reindex = () => {
				$editors.find( 'tbody tr' ).each( function ( i ) {
					$( this ).find( 'input' ).each( function () {
						this.name = this.name.replace( /\[redaktorzy\]\[\d+\]/, '[redaktorzy][' + i + ']' );
					} );
				} );
			};
			$( '.wp-bip-row-add' ).on( 'click', function () {
				const $row = $editors.find( 'tbody tr' ).first().clone();
				$row.find( 'input' ).val( '' );
				$editors.find( 'tbody' ).append( $row );
				reindex();
				$row.find( 'input' ).first().trigger( 'focus' );
			} );
			$editors.on( 'click', '.wp-bip-row-remove', function () {
				const $rows = $editors.find( 'tbody tr' );
				const $row = $( this ).closest( 'tr' );
				if ( $rows.length === 1 ) {
					$row.find( 'input' ).val( '' );
				} else {
					$row.remove();
				}
				reindex();
				$( '.wp-bip-row-add' ).trigger( 'focus' );
			} );
			if ( ! base ) {
				reindex();
			}
		}

		// Metryczka: przed publikacją sprawdzamy wymagane pola i wskazujemy braki (zamiast błędu po zapisie).
		$( '#publish' ).on( 'click', function ( event ) {
			const $required = $( '[data-bip-required]' );
			let $first = null;
			$( '.wp-bip-error' ).remove();
			$required.each( function () {
				const $field = $( this );
				const empty = ! String( $field.val() || '' ).trim();
				$field.toggleClass( 'wp-bip-invalid', empty ).attr( 'aria-invalid', empty ? 'true' : null );
				if ( empty ) {
					const id = this.id + '-blad';
					$field.attr( 'aria-describedby', ( ( $field.attr( 'aria-describedby' ) || '' ).replace( id, '' ) + ' ' + id ).trim() );
					$( '<p class="wp-bip-error" />' ).attr( 'id', id ).text( 'To pole jest wymagane do publikacji.' ).insertAfter( $field );
					$first = $first || $field;
				}
			} );
			if ( $first ) {
				event.preventDefault();
				event.stopImmediatePropagation();
				$( '#bip_metadane' ).removeClass( 'closed' );
				$first.trigger( 'focus' );
			}
		} );

		// Ustawienia poczty: „Wstaw” z tabeli typowych ustawień i domyślny port po zmianie szyfrowania.
		const $host = $( '#bip-smtp-host' );
		if ( $host.length ) {
			const $enc = $( '#bip-smtp-szyfrowanie' );
			const $port = $( '#bip-smtp-port' );
			const ports = { ssl: '465', tls: '587', none: '25' };
			$enc.on( 'change', function () {
				if ( Object.values( ports ).includes( String( $port.val() ) ) && ! $port.prop( 'readonly' ) ) {
					$port.val( ports[ $enc.val() ] );
				}
			} );
			$( '[data-bip-smtp-host]' ).on( 'click', function () {
				const $btn = $( this );
				$host.val( $btn.data( 'bipSmtpHost' ) );
				$enc.val( $btn.data( 'bipSmtpEnc' ) );
				$port.val( $btn.data( 'bipSmtpPort' ) );
				$( 'input[name$="[metoda]"][value="smtp"]' ).prop( 'checked', true );
				$( '#bip-smtp-status' ).text( '' ).text( 'Wstawiono ustawienia serwera ' + $btn.data( 'bipSmtpHost' ) + '. Uzupełnij login i hasło, a potem zapisz.' );
				$host.trigger( 'focus' );
			} );
		}
	} );
}( jQuery ) );
