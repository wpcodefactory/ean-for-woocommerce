/**
 * EAN for WooCommerce - Admin settings
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @author  WPFactory
 */

jQuery( function ( $ ) {

	var data = wpfactoryWCEANAdmin;

	// Phone: move the tabs to the open one
	$( '.wpfean-header nav' ).each( function () {
		var current = this.querySelector( '.current' );
		if ( current && this.scrollWidth > this.clientWidth ) {
			var a = this.getBoundingClientRect(), b = current.getBoundingClientRect();
			this.scrollLeft += b.left + b.width / 2 - a.left - a.width / 2;
		}
	} );

	// Tools
	var $tool = $( '#wpfean-tool' );
	if ( $tool.length ) {
		var $select   = $tool.find( '.wpfean-tool-select' ),
			$check    = $tool.find( '.wpfean-tool-check' ),
			$run      = $tool.find( '.wpfean-tool-run' ),
			$stop     = $tool.find( '.wpfean-tool-stop' ),
			$undo     = $tool.find( '.wpfean-tool-undo' ),
			$status   = $tool.find( '.wpfean-status' ),
			$progress = $tool.find( '.wpfean-progress' ),
			stopped   = false,
			running   = false,
			canUndo   = ! $undo.hasClass( 'wpfean-hidden' );

		var show = function ( text, type ) {
			$status.prop( 'hidden', false ).removeClass( 'is-error is-done' ).addClass( type || '' ).text( text );
		};
		var busy = function ( isBusy, canStop ) {
			running = isBusy;
			$select.add( $check ).add( $run ).add( $undo ).prop( 'disabled', isBusy );
			$stop.toggleClass( 'wpfean-hidden', ! ( isBusy && canStop ) );
			$undo.toggleClass( 'wpfean-hidden', ! canUndo );
		};
		var request = function ( operation, done ) {
			$.post( data.ajaxUrl, {
				action: 'wpfactory_wc_ean_tool',
				nonce: data.nonce,
				operation: operation,
				tool: $select.val()
			} ).done( function ( response ) {
				if ( response && response.success ) {
					done( response.data );
				} else {
					busy( false );
					show( response && response.data && response.data.message ? response.data.message : data.error, 'is-error' );
				}
			} ).fail( function () {
				busy( false );
				show( data.error, 'is-error' );
			} );
		};
		var work = function ( operation, next ) {
			request( operation, function ( result ) {
				canUndo = result.can_undo;
				$progress.prop( 'hidden', false ).find( 'span' ).css( 'width', ( result.total ? 100 * result.done / result.total : 100 ) + '%' );
				if ( result.finished ) {
					busy( false );
					$run.addClass( 'wpfean-hidden' );
					show( result.message, 'is-done' );
				} else if ( stopped ) {
					busy( false );
					$run.addClass( 'wpfean-hidden' );
					show( data.stopped );
				} else {
					show( result.message );
					work( next, next );
				}
			} );
		};

		$select.on( 'change', function () {
			$run.addClass( 'wpfean-hidden' );
			$status.add( $progress ).prop( 'hidden', true );
		} );
		$check.on( 'click', function () {
			busy( true );
			$progress.prop( 'hidden', true );
			show( data.working );
			request( 'check', function ( result ) {
				busy( false );
				$run.toggleClass( 'wpfean-hidden', ! result.can_run );
				show( result.message );
			} );
		} );
		$run.on( 'click', function () {
			stopped = false;
			busy( true, true );
			show( data.working );
			work( 'start', 'step' );
		} );
		$stop.on( 'click', function () {
			stopped = true;
		} );
		$undo.on( 'click', function () {
			stopped = false;
			busy( true );
			show( data.working );
			work( 'undo', 'undo' );
		} );
		window.addEventListener( 'beforeunload', function ( event ) {
			if ( running ) {
				event.preventDefault();
				event.returnValue = '';
			}
		} );
	}

	// Labels
	var $preview = $( '#wpfean-preview' );
	if ( $preview.length ) {
		var option = $preview.data( 'option' ),
			$paper = $( document.getElementById( option + '[paper]' ) ),
			timer, latest = 0;

		var toggleSizes = function () {
			$( '.wpfean-custom-size' ).closest( 'tr' ).toggleClass( 'wpfean-hidden', 'custom' !== $paper.val() );
		};
		var update = function () {
			var number = ++latest,
				values = $( '#mainform' ).serializeArray().filter( function ( field ) {
					return 0 === field.name.indexOf( option + '[' );
				} );
			values.push(
				{ name: 'action', value: 'wpfactory_wc_ean_label_preview' },
				{ name: 'nonce', value: data.nonce },
				{ name: 'label', value: option.replace( /^.*_/, '' ) },
				{ name: 'product', value: ( $( '#wpfean-print-products' ).val() || [] )[ 0 ] || 0 }
			);
			$.post( data.ajaxUrl, values ).done( function ( response ) {
				if ( number === latest && response && response.success ) {
					$preview.find( '.wpfean-preview' ).html( response.data.html );
				}
			} );
		};
		toggleSizes();
		$( '#mainform' ).on( 'change input', ':input', function () {
			toggleSizes();
			clearTimeout( timer );
			timer = setTimeout( update, 300 );
		} );
		// WooCommerce asks "leave this page?" only for changes that are not saved: the PDF opens in another tab
		$( '#wpfean-print-button' ).on( 'click', function () {
			window.onbeforeunload = null;
		} );
		if ( $( '#wpfean-print-products' ).val() ) {
			update();
		}
	}

} );
