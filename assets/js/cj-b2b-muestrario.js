/**
 * Muestrario de tratamientos: al tocar una muestra se abre un visor amplio
 * (<dialog> nativo) con la muestra grande, su nombre técnico, referencia,
 * terminación y con qué acabado se cotiza. Flechas del teclado o deslizar
 * el dedo pasan a la muestra anterior/siguiente; Esc o tocar afuera cierra.
 *
 * La muestra se dibuja con el mismo CSS de la tarjeta (degradados, no
 * imágenes), así que se ve nítida en cualquier tamaño de pantalla.
 */
( function () {
	'use strict';

	var visor = document.querySelector( '[data-cj-visor]' );

	if ( ! visor || 'function' !== typeof visor.showModal ) {
		return;
	}

	var muestras = Array.prototype.slice.call( document.querySelectorAll( '[data-cj-muestra]' ) );
	var actual = -1;
	var origen = null;
	var toqueX = null;

	function q( sel ) {
		return visor.querySelector( sel );
	}

	function mostrar( indice ) {
		var total = muestras.length;
		actual = ( indice + total ) % total;

		var m = muestras[ actual ];
		var d = m.dataset;
		var lienzo = q( '[data-cj-visor-muestra]' );
		var sim = q( '[data-cj-visor-simulador]' );

		lienzo.setAttribute( 'style', m.getAttribute( 'style' ) || '' );
		lienzo.setAttribute( 'aria-label', d.nombre );
		lienzo.setAttribute( 'role', 'img' );

		q( '[data-cj-visor-familia]' ).textContent = d.familia;
		q( '[data-cj-visor-nombre]' ).textContent = d.nombre;
		q( '[data-cj-visor-term]' ).textContent = d.terminacion;

		var disp = q( '[data-cj-visor-disp]' );
		disp.textContent = d.disponibilidadTexto;
		disp.className = 'cj-disp cj-disp--' + d.disponibilidad;
		q( '[data-cj-visor-terminacion]' ).textContent = d.terminacion;
		q( '[data-cj-visor-cotiza]' ).textContent = d.cotiza;
		q( '[data-cj-visor-desc]' ).textContent = d.descripcion;
		q( '[data-cj-visor-pos]' ).textContent = ( actual + 1 ) + ' / ' + total;

		if ( d.simulador ) {
			sim.href = d.simulador;
			sim.hidden = false;
		} else {
			sim.hidden = true;
		}
	}

	function abrir( boton ) {
		origen = boton;
		mostrar( muestras.indexOf( boton ) );
		visor.showModal();
		document.documentElement.classList.add( 'cj-visor-abierto' );
		q( '[data-cj-visor-cerrar]' ).focus();
	}

	muestras.forEach( function ( boton ) {
		boton.addEventListener( 'click', function () {
			abrir( boton );
		} );
	} );

	q( '[data-cj-visor-cerrar]' ).addEventListener( 'click', function () {
		visor.close();
	} );

	q( '[data-cj-visor-prev]' ).addEventListener( 'click', function () {
		mostrar( actual - 1 );
	} );

	q( '[data-cj-visor-next]' ).addEventListener( 'click', function () {
		mostrar( actual + 1 );
	} );

	// Tocar el fondo oscuro (fuera de la caja) cierra.
	visor.addEventListener( 'click', function ( evento ) {
		if ( evento.target === visor ) {
			visor.close();
		}
	} );

	visor.addEventListener( 'keydown', function ( evento ) {
		if ( 'ArrowLeft' === evento.key ) {
			mostrar( actual - 1 );
		} else if ( 'ArrowRight' === evento.key ) {
			mostrar( actual + 1 );
		}
	} );

	// Deslizar el dedo sobre la muestra: izquierda = siguiente, derecha = anterior.
	var lienzo = q( '[data-cj-visor-muestra]' );

	lienzo.addEventListener( 'touchstart', function ( evento ) {
		toqueX = evento.touches[ 0 ].clientX;
	}, { passive: true } );

	lienzo.addEventListener( 'touchend', function ( evento ) {
		if ( null === toqueX ) {
			return;
		}

		var dx = evento.changedTouches[ 0 ].clientX - toqueX;
		toqueX = null;

		if ( Math.abs( dx ) > 40 ) {
			mostrar( actual + ( dx < 0 ? 1 : -1 ) );
		}
	} );

	visor.addEventListener( 'close', function () {
		document.documentElement.classList.remove( 'cj-visor-abierto' );

		if ( origen ) {
			origen.focus();
		}
	} );
}() );
