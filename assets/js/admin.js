/**
 * BrainlessITC Request Product Quote — admin behaviour.
 */
( function ( $ ) {
	'use strict';

	var i18n = window.blraqAdmin || {};

	$( function () {
		if ( $.fn.wpColorPicker ) {
			$( '.blraq-color' ).wpColorPicker();
		}

		// Show color pickers only when "Custom colors" is selected.
		var $style = $( '#blraq_button_style' );
		function toggleColors() {
			var custom = 'custom' === $style.val();
			$( '.blraq-field-button_bg, .blraq-field-button_color, .blraq-field-button_bg_hover, .blraq-field-button_color_hover' ).toggle( custom );
		}
		if ( $style.length ) {
			$style.on( 'change', toggleColors );
			toggleColors();
		}

		$( document ).on( 'click', '.blraq-confirm-delete', function ( event ) {
			if ( ! window.confirm( i18n.confirmDelete ) ) { // eslint-disable-line no-alert
				event.preventDefault();
			}
		} );

		$( document ).on( 'click', '.blraq-delete-note', function ( event ) {
			if ( ! window.confirm( i18n.confirmDeleteNote ) ) { // eslint-disable-line no-alert
				event.preventDefault();
			}
		} );

		// Bulk delete confirmation on the list table.
		$( '#doaction, #doaction2' ).on( 'click', function ( event ) {
			var $select = $( this ).siblings( 'select' );
			if ( 'delete' === $select.val() && ! window.confirm( i18n.confirmBulkDelete ) ) { // eslint-disable-line no-alert
				event.preventDefault();
			}
		} );
	} );
} )( jQuery );
