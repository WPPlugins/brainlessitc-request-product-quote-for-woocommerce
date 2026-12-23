/**
 * BrainlessITC Request Product Quote — storefront behaviour.
 * Progressive enhancement: every action also works without JavaScript.
 */
( function ( $ ) {
	'use strict';

	var params = window.blraqParams;
	if ( ! params ) {
		return;
	}

	function endpoint( name ) {
		return params.ajaxUrl.toString().replace( '%%endpoint%%', name );
	}

	function escapeHtml( text ) {
		return $( '<div/>' ).text( text ).html();
	}

	function cookieCount() {
		var match = document.cookie.match( new RegExp( '(?:^|; )' + params.cookie + '=([^;]*)' ) );
		return match ? parseInt( decodeURIComponent( match[ 1 ] ), 10 ) || 0 : 0;
	}

	function setCount( count ) {
		count = parseInt( count, 10 ) || 0;
		$( '.blraq-quote-count' ).text( count ).attr( 'data-count', count );
	}

	// Cached pages may contain a stale counter: the cookie is always current.
	setCount( cookieCount() );

	/* ------------------------------------------------------------------ */
	/* Add to quote                                                       */
	/* ------------------------------------------------------------------ */

	function feedbackFor( $btn ) {
		var id = $btn.data( 'product_id' );
		var $fb = $btn.siblings( '.blraq-feedback[data-product_id="' + id + '"]' );
		if ( ! $fb.length ) {
			$fb = $btn.parent().find( '.blraq-feedback[data-product_id="' + id + '"]' ).first();
		}
		return $fb;
	}

	function showFeedback( $btn, message, ok ) {
		var $fb = feedbackFor( $btn );
		if ( ! $fb.length ) {
			if ( ! ok ) {
				window.alert( message ); // eslint-disable-line no-alert
			}
			return;
		}
		var html = '<span class="blraq-feedback__text">' + escapeHtml( message ) + '</span>';
		if ( ok ) {
			html += ' <a class="blraq-feedback__link" href="' + escapeHtml( params.quoteUrl ) + '">' + escapeHtml( params.i18n.viewQuote ) + '</a>';
		}
		$fb.removeClass( 'is-error is-success' ).addClass( ok ? 'is-success' : 'is-error' ).html( html );
	}

	function collectData( $btn ) {
		var data = {
			product_id: $btn.data( 'product_id' ),
			quantity: 1,
		};
		var $form = $btn.closest( 'form' );
		if ( ! $form.length ) {
			return data;
		}
		var qty = $form.find( 'input[name="quantity"]' ).first().val();
		if ( qty ) {
			data.quantity = qty;
		}
		var variationId = $form.find( 'input[name="variation_id"]' ).val();
		if ( variationId ) {
			data.variation_id = variationId;
		}
		$form.find( 'select[name^="attribute_"], input[name^="attribute_"]' ).each( function () {
			var $field = $( this );
			if ( ( $field.is( ':radio' ) || $field.is( ':checkbox' ) ) && ! $field.is( ':checked' ) ) {
				return;
			}
			data[ 'attributes[' + $field.attr( 'name' ) + ']' ] = $field.val();
		} );
		$form.find( '[name^="blraq_meta["]' ).each( function () {
			var name = $( this ).attr( 'name' ).replace( /^blraq_meta/, 'meta' );
			data[ name ] = $( this ).val();
		} );
		return data;
	}

	$( document ).on( 'click', '.blraq-add-to-quote', function ( event ) {
		var $btn = $( this );

		// Plain links (variable products in lists / read more) just navigate.
		if ( $btn.hasClass( 'blraq-select-options' ) || $btn.hasClass( 'blraq-view-product' ) ) {
			return;
		}
		event.preventDefault();

		if ( $btn.hasClass( 'disabled' ) ) {
			if ( $btn.hasClass( 'blraq-needs-variation' ) ) {
				showFeedback( $btn, params.i18n.selectOptions, false );
			}
			return;
		}
		if ( $btn.hasClass( 'loading' ) ) {
			return;
		}

		$btn.addClass( 'loading' ).attr( 'aria-busy', 'true' );

		var data = collectData( $btn );

		function send() {
			data[ params.addNonceField ] = params.addNonce;
			return $.ajax( {
				type: 'POST',
				url: endpoint( 'blraq_add_item' ),
				data: data,
				dataType: 'json',
			} );
		}

		// A page served from cache may hold an expired nonce: fetch a fresh one and retry once.
		send()
			.then( null, function ( xhr ) {
				var expired = 403 === xhr.status && xhr.responseJSON && xhr.responseJSON.data && 'blraq_nonce' === xhr.responseJSON.data.code;
				if ( ! expired ) {
					return $.Deferred().reject( xhr );
				}
				return $.ajax( { type: 'POST', url: endpoint( 'blraq_refresh' ), dataType: 'json' } ).then( function ( response ) {
					if ( ! response || ! response.success || ! response.data.add_nonce ) {
						return $.Deferred().reject( xhr );
					}
					params.addNonce = response.data.add_nonce;
					return send();
				}, function () {
					return $.Deferred().reject( xhr );
				} );
			} )
			.done( function ( response ) {
				if ( response && response.success ) {
					setCount( response.data.count );
					$( document.body ).trigger( 'blraq_added', [ response.data, $btn ] );
					if ( response.data.redirect ) {
						window.location.href = response.data.redirect;
						return;
					}
					$btn.addClass( 'added' );
					showFeedback( $btn, response.data.message, true );
				} else {
					showFeedback( $btn, params.i18n.error, false );
				}
			} )
			.fail( function ( xhr ) {
				var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : params.i18n.error;
				showFeedback( $btn, message, false );
			} )
			.always( function () {
				$btn.removeClass( 'loading' ).removeAttr( 'aria-busy' );
			} );
	} );

	// Variable products: enable the button once a purchasable variation is chosen.
	$( document ).on( 'show_variation', '.variations_form', function () {
		$( this ).find( '.blraq-needs-variation' ).removeClass( 'disabled' );
		$( this ).find( '.blraq-feedback' ).empty();
	} );
	$( document ).on( 'hide_variation reset_data', '.variations_form', function () {
		$( this ).find( '.blraq-needs-variation' ).addClass( 'disabled' ).removeClass( 'added' );
	} );

	// Quote-only products: remove the hidden Add to cart button entirely (CSS already hides it).
	$( function () {
		$( 'body.blraq-hide-atc form.cart .single_add_to_cart_button' ).not( '.blraq-add-to-quote' ).remove();
		// Layout hook for browsers without :has() support.
		$( 'form.cart' ).has( '.blraq-add-to-quote' ).addClass( 'blraq-has-quote' );
	} );

	/* ------------------------------------------------------------------ */
	/* Quote page                                                         */
	/* ------------------------------------------------------------------ */

	var $page = $( '.blraq-quote-page' );
	if ( ! $page.length ) {
		return;
	}
	$page.addClass( 'blraq-js' );

	var timer = null;

	function refreshBasket( response ) {
		if ( ! response || ! response.data ) {
			return;
		}
		setCount( response.data.count );
		if ( 0 === parseInt( response.data.count, 10 ) ) {
			window.location.reload();
			return;
		}
		if ( response.data.html ) {
			$page.find( '.blraq-basket' ).replaceWith( response.data.html );
		}
		$( document.body ).trigger( 'blraq_basket_updated', [ response.data ] );
	}

	function basketRequest( action, data ) {
		var $basket = $page.find( '.blraq-basket' );
		data.nonce = $basket.data( 'nonce' );
		$basket.addClass( 'is-loading' ).attr( 'aria-busy', 'true' );
		return $.ajax( {
			type: 'POST',
			url: endpoint( action ),
			data: data,
			dataType: 'json',
		} )
			.done( refreshBasket )
			.fail( function ( xhr ) {
				if ( xhr.responseJSON && xhr.responseJSON.data ) {
					refreshBasket( xhr.responseJSON );
					if ( xhr.responseJSON.data.message ) {
						window.alert( xhr.responseJSON.data.message ); // eslint-disable-line no-alert
					}
				} else {
					window.location.reload();
				}
			} )
			.always( function () {
				$page.find( '.blraq-basket' ).removeClass( 'is-loading' ).removeAttr( 'aria-busy' );
			} );
	}

	$page.on( 'change', '.blraq-basket input.qty', function () {
		var $input = $( this );
		var key = $input.closest( '.blraq-basket-item' ).data( 'key' );
		clearTimeout( timer );
		timer = setTimeout( function () {
			var data = { key: key, quantity: $input.val() };
			$input.closest( '.blraq-basket-item' ).find( '[name^="blraq_item_meta["]' ).each( function () {
				data[ $( this ).attr( 'name' ).replace( /^blraq_item_meta\[[^\]]+\]/, 'meta' ) ] = $( this ).val();
			} );
			basketRequest( 'blraq_update_item', data );
		}, 500 );
	} );

	$page.on( 'click', '.blraq-remove', function ( event ) {
		event.preventDefault();
		basketRequest( 'blraq_remove_item', { key: $( this ).data( 'key' ) } );
	} );

	// Prevent double submissions of the request form.
	$page.on( 'submit', '.blraq-request-form', function () {
		var $submit = $( this ).find( '.blraq-submit' );
		if ( $submit.hasClass( 'loading' ) ) {
			return false;
		}
		$submit.addClass( 'loading' ).attr( 'aria-busy', 'true' );
		return true;
	} );
} )( jQuery );
