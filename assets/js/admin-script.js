/**
 * Premium Admin JavaScript for EXP Form WhatsApp Integration.
 */
jQuery( document ).ready( function( $ ) {

	// =========================================================================
	// TABS NAVIGATION SYSTEM
	// =========================================================================
	$( '.exp-tabs-nav li' ).on( 'click', function() {
		var targetTab = $( this ).data( 'tab' );

		// Switch Active Nav Link
		$( '.exp-tabs-nav li' ).removeClass( 'active' );
		$( this ).addClass( 'active' );

		// Switch Active Content Tab
		$( '.exp-tab-content' ).removeClass( 'active' );
		$( '#' + targetTab ).addClass( 'active' );

		// Store last active tab in local storage for refresh persistence
		localStorage.setItem( 'exp_whatsapp_active_tab', targetTab );
	});

	// Restore tab state from local storage
	var activeTab = localStorage.getItem( 'exp_whatsapp_active_tab' );
	if ( activeTab && $( '#' + activeTab ).length ) {
		$( '.exp-tabs-nav li[data-tab="' + activeTab + '"]' ).trigger( 'click' );
	}

	// =========================================================================
	// DYNAMIC INTERFACE CONDITIONAL TOGGLES
	// =========================================================================

	// Toggle Gateway Settings Panels
	function toggleGatewayPanels() {
		var selectedGateway = $( '#gateway_type' ).val();
		$( '.exp-gateway-settings' ).removeClass( 'active' );
		$( '#gateway-' + selectedGateway ).addClass( 'active' );
	}
	$( '#gateway_type' ).on( 'change', toggleGatewayPanels );
	toggleGatewayPanels();

	// Toggle Meta Cloud API Template Parameters Fields
	function toggleCloudApiModes() {
		var sendMode = $( '#cloud_api_send_mode' ).val();
		if ( 'template' === sendMode ) {
			$( '.exp-cloud-template-fields' ).slideDown( 200 );
		} else {
			$( '.exp-cloud-template-fields' ).slideUp( 200 );
		}
	}
	$( '#cloud_api_send_mode' ).on( 'change', toggleCloudApiModes );
	toggleCloudApiModes();

	// Toggle Custom Webhook POST fields (Json format & Webhook body only relevant on POST)
	function toggleWebhookMethods() {
		var method = $( '#webhook_method' ).val();
		if ( 'POST' === method ) {
			$( '.exp-webhook-post-fields' ).slideDown( 200 );
		} else {
			$( '.exp-webhook-post-fields' ).slideUp( 200 );
		}
	}
	$( '#webhook_method' ).on( 'change', toggleWebhookMethods );
	toggleWebhookMethods();

	// Toggle Form Row Collapsible Card
	$( '.exp-form-row-header' ).on( 'click', function() {
		var row = $( this ).closest( '.exp-form-row' );
		row.toggleClass( 'open' );
	});

	// Disable or Enable form rule settings fields based on individual status selector
	function toggleFormRuleInputs( select ) {
		var row = select.closest( '.exp-form-row' );
		var val = select.val();
		var indicator = row.find( '.exp-override-indicator' );

		if ( 'custom' === val ) {
			row.find( '.exp-conditional-override input, .exp-conditional-override textarea, .exp-conditional-override select' ).prop( 'disabled', false );
			indicator.text( indicator.data( 'custom-txt' ) || 'Custom Override' );
			indicator.removeClass( 'inherit disabled' ).addClass( 'custom' );
		} else {
			row.find( '.exp-conditional-override input, .exp-conditional-override textarea, .exp-conditional-override select' ).prop( 'disabled', true );
			if ( 'disabled' === val ) {
				indicator.text( 'Disabled' );
				indicator.removeClass( 'inherit custom' ).addClass( 'disabled' );
			} else {
				indicator.text( 'Inherit Global' );
				indicator.removeClass( 'custom disabled' ).addClass( 'inherit' );
			}
		}
	}

	$( '.exp-override-status-select' ).each( function() {
		toggleFormRuleInputs( $( this ) );
	});

	$( '.exp-override-status-select' ).on( 'change', function() {
		toggleFormRuleInputs( $( this ) );
	});

	// =========================================================================
	// ACTIVITY LOGS AJAX CLEAR
	// =========================================================================
	$( '#exp-clear-logs-btn' ).on( 'click', function( e ) {
		e.preventDefault();

		if ( ! confirm( expWhatsAppAdmin.confirm_clear ) ) {
			return;
		}

		var btn = $( this );
		btn.prop( 'disabled', true ).text( 'Clearing...' );

		$.ajax({
			url: expWhatsAppAdmin.ajax_url,
			type: 'POST',
			data: {
				action: 'exp_whatsapp_clear_logs',
				nonce: expWhatsAppAdmin.nonce
			},
			success: function( response ) {
				if ( response.success ) {
					// Fade out table & show empty logs placeholder
					$( '.exp-logs-table, .exp-pagination' ).fadeOut( 300, function() {
						$( '.exp-card' ).append(
							'<div class="exp-empty-logs" style="display:none;"><span class="dashicons dashicons-database"></span><p>' + response.data.message + '</p></div>'
						);
						$( '.exp-empty-logs' ).fadeIn( 300 );
						btn.fadeOut( 300 );
					});
				} else {
					alert( 'Error: ' + response.data.message );
					btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-trash"></span> Clear All Logs' );
				}
			},
			error: function() {
				alert( 'An error occurred during log clearing. Please reload and try again.' );
				btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-trash"></span> Clear All Logs' );
			}
		});
	});

	// =========================================================================
	// LOG DETAILS POPUP MODAL
	// =========================================================================
	$( '.exp-btn-view-log-details' ).on( 'click', function() {
		var logId = $( this ).data( 'log-id' );
		var sourceHtml = $( '#exp-log-details-data-' + logId ).html();

		$( '#exp-modal-body-content' ).html( sourceHtml );
		$( '#exp-details-modal' ).addClass( 'open' );
	});

	function closeModal() {
		$( '#exp-details-modal' ).removeClass( 'open' );
		$( '#exp-modal-body-content' ).html( '' );
	}

	$( '.exp-close-modal-btn, .exp-modal-overlay' ).on( 'click', function( e ) {
		// Only close if header close button or background clicked (not modal card body)
		if ( $( e.target ).hasClass( 'exp-modal-overlay' ) || $( e.target ).hasClass( 'exp-close-modal-btn' ) || $( e.target ).text() === '×' ) {
			closeModal();
		}
	});

	// Escape key closes modal
	$( document ).on( 'keydown', function( e ) {
		if ( 27 === e.keyCode && $( '#exp-details-modal' ).hasClass( 'open' ) ) {
			closeModal();
		}
	});

});
