/**
 * Skrypt frontu motywu WP BIP (bez zależności). Strona działa także bez niego:
 * wszystkie podmenu i panele są wtedy rozwinięte, a przycisk „do góry” jest zwykłym odnośnikiem.
 */
( function () {
	'use strict';

	const doc = document;
	const reducedMotion = window.matchMedia( '(prefers-reduced-motion: reduce)' );

	/**
	 * Przełącznik typu „disclosure”: przycisk z aria-expanded i aria-controls.
	 */
	function setExpanded( button, expanded ) {
		const target = doc.getElementById( button.getAttribute( 'aria-controls' ) );
		button.setAttribute( 'aria-expanded', expanded ? 'true' : 'false' );
		if ( target ) {
			target.classList.toggle( 'is-open', expanded );
		}
	}

	// Drzewa menu.
	doc.addEventListener( 'click', ( event ) => {
		const toggle = event.target.closest( '.bip-nav__toggle' );
		if ( toggle ) {
			setExpanded( toggle, toggle.getAttribute( 'aria-expanded' ) !== 'true' );
		}
	} );

	// Panel „Menu” w nagłówku (telefon/tablet).
	const menuButton = doc.querySelector( '.bip-menu-toggle' );
	const menuPanel = doc.getElementById( 'bip-nawigacja' );
	function setMenu( open ) {
		if ( menuButton ) {
			setExpanded( menuButton, open );
		}
	}
	if ( menuButton && menuPanel ) {
		menuButton.addEventListener( 'click', () => setMenu( menuButton.getAttribute( 'aria-expanded' ) !== 'true' ) );
		doc.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' && menuButton.getAttribute( 'aria-expanded' ) === 'true' && menuPanel.contains( doc.activeElement ) ) {
				setMenu( false );
				menuButton.focus();
			}
		} );
	}

	// Menu podmiotowe i przedmiotowe: na wąskim ekranie w panelu nagłówka, na szerokim w panelu bocznym.
	const menus = doc.querySelector( '[data-bip-menus]' );
	const mobileSlot = doc.querySelector( '[data-bip-mobile-menus]' );
	const narrow = window.matchMedia( '(max-width: 991.98px)' );
	if ( menus && mobileSlot ) {
		const home = menus.parentNode;
		const anchor = menus.nextSibling;
		const place = () => {
			if ( narrow.matches ) {
				mobileSlot.appendChild( menus );
			} else {
				home.insertBefore( menus, anchor );
				setMenu( false );
			}
		};
		place();
		narrow.addEventListener( 'change', place );
	}

	// Menu główne: na szerokim ekranie w pasku górnym, na wąskim w panelu „Menu” (przed menu podmiotowym).
	const mainNav = doc.getElementById( 'menu-glowne' );
	const mainSlot = doc.querySelector( '[data-bip-mobile-mainnav]' );
	if ( mainNav && mainSlot ) {
		const mainHome = mainNav.parentNode;
		const mainAnchor = mainNav.nextSibling;
		const placeMain = () => {
			if ( narrow.matches ) {
				mainSlot.appendChild( mainNav );
			} else {
				mainHome.insertBefore( mainNav, mainAnchor );
			}
		};
		placeMain();
		narrow.addEventListener( 'change', placeMain );
	}

	// Tryb ciemny (inc/bip/tryb-ciemny.php): bez zapisu strona podąża za systemem (CSS), zapis tylko wtedy,
	// gdy wybór różni się od ustawienia systemu.
	const themeSwitch = doc.querySelector( '[data-bip-theme-switch]' );
	if ( themeSwitch ) {
		const root = doc.documentElement;
		const key = themeSwitch.getAttribute( 'data-bip-theme-switch' );
		const systemDark = window.matchMedia( '(prefers-color-scheme: dark)' );
		const current = () => root.getAttribute( 'data-theme' ) || ( systemDark.matches ? 'dark' : 'light' );
		const sync = () => themeSwitch.setAttribute( 'aria-checked', current() === 'dark' ? 'true' : 'false' );
		themeSwitch.addEventListener( 'click', () => {
			const next = current() === 'dark' ? 'light' : 'dark';
			const followsSystem = next === ( systemDark.matches ? 'dark' : 'light' );
			try {
				if ( followsSystem ) {
					localStorage.removeItem( key );
				} else {
					localStorage.setItem( key, next );
				}
			} catch ( e ) {
				// Bez localStorage (np. tryb prywatny) wybór działa do przeładowania strony.
			}
			if ( followsSystem ) {
				root.removeAttribute( 'data-theme' );
			} else {
				root.setAttribute( 'data-theme', next );
			}
			sync();
		} );
		systemDark.addEventListener( 'change', sync );
		sync();
	}

	// Skróty: cel w zwiniętym panelu – najpierw go rozwijamy, potem przenosimy fokus.
	doc.querySelectorAll( '.bip-skiplinks a[href^="#"]' ).forEach( ( link ) => {
		link.addEventListener( 'click', ( event ) => {
			const target = doc.getElementById( link.getAttribute( 'href' ).slice( 1 ) );
			if ( ! target ) {
				return;
			}
			event.preventDefault();
			if ( menuPanel && menuPanel.contains( target ) && menuButton && getComputedStyle( menuButton ).display !== 'none' ) {
				setMenu( true );
			}
			if ( ! target.matches( 'a, button, input, select, textarea, [tabindex]' ) ) {
				target.setAttribute( 'tabindex', '-1' );
			}
			target.focus( { preventScroll: true } );
			target.scrollIntoView( { block: 'start', behavior: reducedMotion.matches ? 'auto' : 'smooth' } );
		} );
	} );

	// Metryczka / rejestr zmian – jeden panel otwarty naraz (ponowne kliknięcie zwija).
	doc.querySelectorAll( '[data-bip-panels]' ).forEach( ( group ) => {
		const buttons = group.querySelectorAll( '[data-bip-panel-toggle]' );
		buttons.forEach( ( button ) => {
			button.addEventListener( 'click', () => {
				const open = button.getAttribute( 'aria-expanded' ) !== 'true';
				buttons.forEach( ( other ) => setExpanded( other, other === button && open ) );
			} );
		} );
	} );

	// Drukowanie.
	doc.querySelectorAll( '[data-bip-print]' ).forEach( ( button ) => {
		button.addEventListener( 'click', () => window.print() );
	} );

	// Przycisk „do góry”.
	const toTop = doc.querySelector( '[data-bip-totop]' );
	if ( toTop ) {
		let ticking = false;
		const update = () => {
			toTop.hidden = window.scrollY < 300;
			ticking = false;
		};
		window.addEventListener( 'scroll', () => {
			if ( ! ticking ) {
				ticking = true;
				window.requestAnimationFrame( update );
			}
		}, { passive: true } );
		update();
		toTop.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			window.scrollTo( { top: 0, behavior: reducedMotion.matches ? 'auto' : 'smooth' } );
			const brand = doc.querySelector( '.bip-brand' );
			if ( brand ) {
				brand.focus( { preventScroll: true } );
			}
		} );
	}

	// Szerokie tabele w treści: przewijany obszar dostępny z klawiatury (tylko gdy faktycznie się przewija).
	const markScrollable = () => {
		doc.querySelectorAll( '.entry-content .bip-table-scroll' ).forEach( ( box ) => {
			if ( box.scrollWidth > box.clientWidth + 1 ) {
				box.setAttribute( 'tabindex', '0' );
			} else {
				box.removeAttribute( 'tabindex' );
			}
		} );
	};
	markScrollable();
	window.addEventListener( 'resize', markScrollable, { passive: true } );

	// Ramki wczytywane po kliknięciu (inc/bip/tresc.php) – do tego czasu bez połączeń z obcym serwisem.
	doc.querySelectorAll( '[data-bip-embed]' ).forEach( ( box ) => {
		const button = box.querySelector( '.bip-embed__load' );
		if ( ! button ) {
			return;
		}
		button.addEventListener( 'click', () => {
			const frame = doc.createElement( 'iframe' );
			frame.src = box.getAttribute( 'data-bip-embed' );
			frame.title = box.getAttribute( 'data-bip-embed-title' ) || '';
			frame.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media';
			frame.allowFullscreen = true;
			// YouTube odtwarza osadzony film tylko z adresem strony w nagłówku Referer.
			frame.referrerPolicy = 'strict-origin-when-cross-origin';
			box.replaceChildren( frame );
			box.classList.add( 'is-loaded' );
			frame.focus();
		} );
	} );

	// Licznik odwiedzin (raz na kartę przeglądarki).
	const visit = doc.querySelector( '[data-bip-visit]' );
	if ( visit && window.fetch ) {
		const url = visit.getAttribute( 'data-bip-visit' );
		let seen = false;
		try {
			seen = window.sessionStorage.getItem( url ) === '1';
			window.sessionStorage.setItem( url, '1' );
		} catch ( e ) {}
		if ( ! seen ) {
			window.fetch( url, { method: 'POST', keepalive: true, credentials: 'omit' } )
				.then( ( response ) => ( response.ok ? response.json() : null ) )
				.then( ( data ) => {
					const counter = doc.querySelector( '[data-bip-odwiedziny]' );
					if ( data && counter && typeof data.odwiedziny === 'number' ) {
						counter.textContent = new Intl.NumberFormat( 'pl-PL' ).format( data.odwiedziny );
					}
				} )
				.catch( () => {} );
		}
	}
}() );
