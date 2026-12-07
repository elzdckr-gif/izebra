( function( window, document, $ ) {
	'use strict';

	var TMEPOADMINSETTINGSJS = window.TMEPOADMINSETTINGSJS;
	var localStorage = $.epoAPI.util.getStorage( 'localStorage' );
	var confirm = window.confirm;
	var toastr = window.toastr;
	var ajaxCheck = 0;

	function tm_license_check( action ) {
		var tm_epo_consent_for_transmit = $( '#tm_epo_consent_for_transmit' );
		var data;

		if ( tm_epo_consent_for_transmit.length && tm_epo_consent_for_transmit.is( ':checked' ) && ajaxCheck === 0 ) {
			ajaxCheck = 1;
			$( '.tm-license-result' ).html( '<div class="activated"><p>' + TMEPOADMINSETTINGSJS.i18n_sending_data + '</p></div>' );
			$( '.tm-license-button' ).block( {
				message: null
			} );
			data = {
				action: 'tm_' + action + '_license',
				username: $( '#tm_epo_envato_username' ).val(),
				key: $( '#tm_epo_envato_purchasecode' ).val(),
				api_key: $( '#tm_epo_envato_apikey' ).val(),
				security: TMEPOADMINSETTINGSJS.settings_nonce
			};
			$.post(
				TMEPOADMINSETTINGSJS.ajax_url,
				data,
				function( response ) {
					var html;

					if ( ! response || response === -1 ) {
						html = TMEPOADMINSETTINGSJS.i18n_invalid_request;
					} else if ( response && response.message && response.result && ( response.result === '-3' || response.result === '-2' || response.result === 'wp_error' || response.result === 'server_error' ) ) {
						html = response.message;
					} else if ( response && response.message && response.result && response.result === '4' ) {
						html = response.message;
					} else {
						html = '';
					}

					$( '.tm-license-result' ).html( html );
					$( '.tm-license-button' ).unblock();
				},
				'json'
			).always( function( response ) {
				ajaxCheck = 0;
				$( '.tm-license-button' ).unblock();
				if ( response && response.result && response.result === '4' ) {
					$( '.tm-license-button' ).remove();
					// if ( action === 'activate' ) {
					// 	$( '.tm-deactivate-license' ).removeClass( 'tm-hidden' );
					// 	$( '.tm-activate-license' ).removeClass( 'tm-hidden' ).addClass( 'tm-hidden' );
					// }
					// if ( action === 'deactivate' ) {
					// 	$( '.tm-deactivate-license' ).removeClass( 'tm-hidden' ).addClass( 'tm-hidden' );
					// 	$( '.tm-activate-license' ).removeClass( 'tm-hidden' );
					// }
					// Remove all beforeunload event listeners
					$( window ).off( 'beforeunload' );
					window.onbeforeunload = null;

					// Remove any form dirty checks
					if ( typeof window.wp !== 'undefined' && window.wp?.autosave ) {
						window.wp.autosave = null;
					}

					// Use replace to bypass history
					window.location.replace( TMEPOADMINSETTINGSJS.menu_url );
				}
			} );
		} else {
			$( '.tm-license-result' ).html( '<div class="error"><p>' + TMEPOADMINSETTINGSJS.i18n_must_concent + '</p></div>' );
		}
	}

	function tm_epo_loading_areas( select ) {
		var val = select.val();
		var row1 = $( '#tm_epo_loading_areas_allowed_ids' ).closest( 'tr' );
		if ( $.inArray( 'specific_ids', val ) === -1 ) {
			row1.addClass( 'tc-hidden' );
		} else {
			row1.removeClass( 'tc-hidden' );
		}
	}

	function tm_epo_auto_hide_price_if_zero( select ) {
		var val = select.is( ':checked' );
		var row1 = $( '#tm_epo_no_hide_price_if_original_not_zero' ).closest( 'tr' );

		if ( val ) {
			row1.removeClass( 'tc-hidden' );
		} else {
			row1.addClass( 'tc-hidden' );
		}
	}

	function tm_options_placement_settings( select ) {
		var val = select.val();
		var row1 = $( '#tm_epo_options_placement_custom_hook' ).closest( 'tr' );

		if ( val === 'custom' ) {
			row1.removeClass( 'tc-hidden' );
		} else {
			row1.addClass( 'tc-hidden' );
		}
	}

	function tm_totals_box_placement_settings( select ) {
		var val = select.val();
		var row1 = $( '#tm_epo_totals_box_placement_custom_hook' ).closest( 'tr' );

		if ( val === 'custom' ) {
			row1.removeClass( 'tc-hidden' );
		} else {
			row1.addClass( 'tc-hidden' );
		}
	}

	function tm_final_total_box_settings( select ) {
		var val = select.val();
		var row1 = $( '#tm_epo_show_options_total' ).closest( 'tr' );
		var row2 = $( '#tm_epo_show_final_total' ).closest( 'tr' );
		var row3 = $( '#tm_epo_enable_final_total_box_all' ).closest( 'tr' );
		var row4 = $( '#tm_epo_enable_original_final_total' ).closest( 'tr' );
		var row5 = $( '#tm_epo_enable_vat_options_total' ).closest( 'tr' );
		var row6 = $( '#tm_epo_show_unit_price' ).closest( 'tr' );
		var row7 = $( '#tm_epo_fees_on_unit_price' ).closest( 'tr' );
		var row8 = $( '#tm_epo_total_price_as_unit_price' ).closest( 'tr' );
		var row9 = $( '#tm_epo_hide_totals_until_any' ).closest( 'tr' );
		var row10 = $( '#tm_epo_hide_totals_until_all_required' ).closest( 'tr' );
		var row11 = $( '#tm_epo_hide_totals_until_all' ).closest( 'tr' );

		if ( val === 'disable' ) {
			row1.addClass( 'tc-hidden' );
			row2.addClass( 'tc-hidden' );
			row3.addClass( 'tc-hidden' );
			row4.addClass( 'tc-hidden' );
			row5.addClass( 'tc-hidden' );
			row6.addClass( 'tc-hidden' );
			row7.addClass( 'tc-hidden' );
			row8.addClass( 'tc-hidden' );
			row9.addClass( 'tc-hidden' );
			row10.addClass( 'tc-hidden' );
			row11.addClass( 'tc-hidden' );
		} else {
			row1.removeClass( 'tc-hidden' );
			row2.removeClass( 'tc-hidden' );
			row3.removeClass( 'tc-hidden' );
			row4.removeClass( 'tc-hidden' );
			row5.removeClass( 'tc-hidden' );
			row6.removeClass( 'tc-hidden' );
			row7.removeClass( 'tc-hidden' );
			row8.removeClass( 'tc-hidden' );
			row9.removeClass( 'tc-hidden' );
			row10.removeClass( 'tc-hidden' );
			row11.removeClass( 'tc-hidden' );
			tm_show_options_total_settings( $( '#tm_epo_show_options_total' ) );
			tm_show_final_total_settings( $( '#tm_epo_show_final_total' ) );
		}
	}

	function tm_show_options_total_settings( select ) {
		var val = select.val();
		var row1 = $( '#tm_epo_enable_vat_options_total' ).closest( 'tr' );

		if ( val === 'hide' ) {
			row1.addClass( 'tc-hidden' );
		} else {
			row1.removeClass( 'tc-hidden' );
		}
	}

	function tm_show_final_total_settings( select ) {
		var val = select.val();
		var row1 = $( '#tm_epo_enable_original_final_total' ).closest( 'tr' );
		var row2 = $( '#tm_epo_total_price_as_unit_price' ).closest( 'tr' );

		if ( val === 'hide' ) {
			row1.addClass( 'tc-hidden' );
			row2.addClass( 'tc-hidden' );
		} else {
			row1.removeClass( 'tc-hidden' );
			row2.removeClass( 'tc-hidden' );
		}
	}

	function tm_display_settings( select ) {
		var val = select.val();
		var row1 = $( '#tm_epo_options_placement' ).closest( 'tr' );
		var row2 = $( '#tm_epo_totals_box_placement' ).closest( 'tr' );
		var row3 = $( '#tm_epo_options_placement_custom_hook' ).closest( 'tr' );
		var row4 = $( '#tm_epo_totals_box_placement_custom_hook' ).closest( 'tr' );

		if ( val === 'action' ) {
			row1.addClass( 'tc-hidden' );
			row2.addClass( 'tc-hidden' );
			row3.addClass( 'tc-hidden' );
			row4.addClass( 'tc-hidden' );
		} else {
			row1.removeClass( 'tc-hidden' );
			row2.removeClass( 'tc-hidden' );
			tm_options_placement_settings( $( '#tm_epo_options_placement' ) );
			tm_totals_box_placement_settings( $( '#tm_epo_totals_box_placement' ) );
		}
	}

	function tm_epo_floating_totals_box_settings( select ) {
		var val = select.val();
		var row1 = $( '#tm_epo_floating_totals_box_visibility' ).closest( 'tr' );
		var row2 = $( '#tm_epo_floating_totals_box_add_button' ).closest( 'tr' );
		var row3 = $( '#tm_epo_floating_totals_box_pixels' ).closest( 'tr' );

		if ( val === 'disable' ) {
			row1.addClass( 'tc-hidden' );
			row2.addClass( 'tc-hidden' );
			row3.addClass( 'tc-hidden' );
		} else {
			row1.removeClass( 'tc-hidden' );
			row2.removeClass( 'tc-hidden' );
			tm_epo_floating_totals_box_visibility_settings( $( '#tm_epo_floating_totals_box_visibility' ) );
		}
	}

	function tm_epo_floating_totals_box_visibility_settings( select ) {
		var val = select.val();
		var val2 = $( '#tm_epo_floating_totals_box' ).val();
		var row1 = $( '#tm_epo_floating_totals_box_pixels' ).closest( 'tr' );

		if ( val === 'always' || val2 === 'disable' ) {
			row1.addClass( 'tc-hidden' );
		} else {
			row1.removeClass( 'tc-hidden' );
		}
	}

	function tm_epo_show_price_inside_option_settings( select ) {
		var val = select.is( ':checked' );
		var row1 = $( '#tm_epo_show_price_inside_option_hidden_even' ).closest( 'tr' );
		var row2 = $( '#tm_epo_multiply_price_inside_option' ).closest( 'tr' );

		if ( val ) {
			row1.removeClass( 'tc-hidden' );
			row2.removeClass( 'tc-hidden' );
		} else {
			row1.addClass( 'tc-hidden' );
			row2.addClass( 'tc-hidden' );
		}
	}

	function tm_epo_show_hide_uploaded_file_url_cart_settings( select ) {
		var val = select.is( ':checked' );
		var row1 = $( '#tm_epo_show_upload_image_replacement' ).closest( 'tr' );

		if ( val ) {
			row1.addClass( 'tc-hidden' );
		} else {
			row1.removeClass( 'tc-hidden' );
		}
	}

	function tm_epo_show_hide_uploaded_file_url_order_settings( select ) {
		var val = select.is( ':checked' );
		var row1 = $( '#tm_epo_show_upload_image_replacement_order' ).closest( 'tr' );

		if ( val ) {
			row1.addClass( 'tc-hidden' );
		} else {
			row1.removeClass( 'tc-hidden' );
		}
	}

	function tm_css_styles_style( select ) {
		$( select )
			.closest( 'td' )
			.css( 'position', 'relative' )
			.append(
				'<label class="tm-epo-field-label"><span class="tc-epo-style-wrapper"><input type="checkbox" checked><span class="tm-epo-style"></span></span></label><label class="tm-epo-field-label"><span class="tc-epo-style-wrapper"><input type="radio" checked><span class="tm-epo-style"></span></span></label>'
			)
			.wrapInner( '<div class="tm-epo-style-wrap"></div>' );
	}

	function tm_css_styles_style_settings( select ) {
		var val = select.val();
		var label = $( '.tm-epo-field-label' );

		label.find( '.tc-epo-style-wrapper, .tm-epo-style' ).removeClass( 'circle circle2 square square2 round round2' ).addClass( val );
	}

	function tm_css_styles_settings( select ) {
		var row1 = $( '#tm_epo_css_styles_style' ).closest( 'tr' );

		if ( select.is( ':checked' ) ) {
			row1.removeClass( 'tc-hidden' );
		} else {
			row1.addClass( 'tc-hidden' );
		}
	}

	function tm_epo_css_selected_border( select ) {
		$( select )
			.closest( 'td' )
			.css( 'position', 'relative' )
			.append( '<div class="tm-border-type"></div>' )
			.wrapInner( '<div class="tm-epo-style-wrap"></div>' );
	}

	function tm_epo_css_selected_border_settings( select ) {
		var val = select.val();
		var border = $( '.tm-border-type' );

		border.removeClass( 'square circle round shadow thinline' ).addClass( val );
	}

	function tc_find_row( obj ) {
		return obj.closest( 'tr' );
	}

	function show_sub_section( mitem, item, inputs, table ) {
		tc_find_row( inputs ).addClass( 'tm-hidden' );
		tc_find_row( inputs.filter( '.' + mitem ) ).removeClass( 'tm-hidden' );
		table.find( '.tm-section-desc .tm-section-menu-item' ).removeClass( 'active' );
		item.addClass( 'active' );
	}

	function doConfirm( title, func, funcThis, funcArgs ) {
		var $_html = $.epoAPI.template.html( window.wp.template( 'tc-floatbox' ), {
			id: 'tc-floatbox-content',
			title: title,
			html: '',
			uniqid: '',
			update: TMEPOADMINSETTINGSJS.i18n_yes,
			cancel: TMEPOADMINSETTINGSJS.i18n_no
		} );
		var clicked = false;

		$.tcFloatBox( {
			closefadeouttime: 0,
			animateOut: '',
			width: '50%',
			height: 'auto',
			classname: 'flasho tc-wrapper tc-question',
			data: $_html,
			cancelEvent: function( inst ) {
				if ( clicked ) {
					return;
				}
				clicked = true;

				inst.destroy();
			},
			cancelClass: '.floatbox-cancel',
			updateEvent: function( inst ) {
				if ( clicked ) {
					return;
				}
				clicked = true;

				func.apply( funcThis, funcArgs );

				inst.destroy();
			},
			updateClass: '.floatbox-update'
		} );
	}

	function doPost( form, data, refresh ) {
		form.block( {
			message: null
		} );

		$.post(
			TMEPOADMINSETTINGSJS.ajax_url,
			data,
			function( response ) {
				if ( response ) {
					if ( response.error === 1 ) {
						toastr.error( response.message, TMEPOADMINSETTINGSJS.i18n_epo );
					} else {
						toastr.success( response.message, TMEPOADMINSETTINGSJS.i18n_epo );
						if ( refresh ) {
							window.location.reload();
						}
					}
				}
			},
			'json'
		).always( function() {
			form.unblock();
		} );
	}

	function setMathData() {
		var tmEpoMath = $( '#tm_epo_math' );
		var dataRow = $( '.constantrow' );
		var mathArray = {};

		dataRow
			.toArray()
			.forEach( function( el, i ) {
				var $el = $( el );
				var constantName = $el.find( '.constant-name' );
				var name = constantName.val();
				var constantValue = $el.find( '.constant-value' );
				var value = constantValue.val();
				var labelName = constantName.closest( '.constant-label-wrap' );
				var labelValue = constantValue.closest( '.constant-label-wrap' );

				if ( name === '' ) {
					labelName.addClass( 'tm-error' );
				} else {
					labelName.removeClass( 'tm-error' );
				}
				if ( value === '' ) {
					labelValue.addClass( 'tm-error' );
				} else {
					labelValue.removeClass( 'tm-error' );
				}

				if ( name !== '' || value !== '' ) {
					mathArray[ 'm' + i ] = {
						name: String( name ),
						value: String( value )
					};
				}
			} );

		tmEpoMath.val( JSON.stringify( mathArray ) );
	}

	function tm_epo_math() {
		var tmEpoMath = $( '#tm_epo_math' );
		var mathArray;
		var template = '';

		tmEpoMath.closest( 'tr' ).addClass( 'tc-hidden' );

		mathArray = $.epoAPI.util.parseJSON( tmEpoMath.val() );
		if ( ! mathArray ) {
			mathArray = {};
		}

		Object.keys( mathArray ).forEach( function( key, i ) {
			var name = mathArray[ key ].name;
			var value = mathArray[ key ].value;

			template = template + $.epoAPI.template.html( window.wp.template( 'tc-constant-template' ), {
				id: i,
				labelname: TMEPOADMINSETTINGSJS.i18n_constant_name,
				labelvalue: TMEPOADMINSETTINGSJS.i18n_constant_value,
				constantname: name,
				constantvalue: value,
				labelnameclass: ( name === '' ) ? ' tm-error' : '',
				labelvalueclass: ( value === '' ) ? ' tm-error' : ''
			} );
		} );

		$( '.tc-constants-container' ).append( template );

		$( '.tc-constants-container' ).sortablejs( {
			handle: '.constantrow',
			animation: 150
		} );

		$( document ).on( 'click', '.tc-add-constant', function() {
			var $this = $( this );
			var constantDiv = $( '.tc-constants-container' );
			var len = $( '.constantrow' ).length;
			var html = $.epoAPI.template.html( window.wp.template( 'tc-constant-template' ), {
				id: len,
				labelname: TMEPOADMINSETTINGSJS.i18n_constant_name,
				labelvalue: TMEPOADMINSETTINGSJS.i18n_constant_value
			} );

			if ( $this.is( '.add' ) ) {
				$this.closest( '.constantrow' ).after( html );
			} else {
				constantDiv.append( html );
			}
		} );

		$( document ).on( 'click', '.tc-constant-delete .delete', function() {
			$( this ).closest( '.constantrow' ).remove();
		} );

		$( document ).on( 'change blur keyup', '.constant-name, .constant-value', function() {
			var $this = $( this );
			var label = $this.closest( '.constant-label-wrap' );

			if ( $this.val() === '' ) {
				label.addClass( 'tm-error' );
			} else {
				label.removeClass( 'tm-error' );
			}
		} );
	}

	function initSearch() {
		var settingsData = [];
		var currentIndex = -1;

		// Build search index
		$( '.tm-tab' ).each( function() {
			var $tab = $( this );
			var sectionName = $tab.find( '.tm-section-title' ).contents().filter( function() {
				return this.nodeType === 3; // Node type 3 = text node
			} ).text().trim() || 'General';
			var settingsClass = Array.from( $tab.get( 0 ).classList ).find( function( className ) {
				return className.startsWith( 'tmsettings' );
			} );
			var menuArray = [];
			$tab.find( '.tm-section-menu-item' ).each( function() {
				menuArray.push( this.dataset.menu );
			} );

			$tab.find( 'tr' ).each( function() {
				var $row = $( this );
				var $label = $row.find( '.titledesc label' ).first();
				var $desc = $row.find( '.description' ).not( ':empty' ).first();
				var input = $row.find( 'select,input,textarea' ).first();
				var innerSectionClass = menuArray.find( function( className ) {
					return input.get( 0 ).classList.contains( className );
				} );
				var innerSectionName = innerSectionClass ? ' - ' + $tab.find( '[data-menu="' + innerSectionClass + '"]' ).text() : '';
				if ( ! $label.length ) {
					$label = $row.find( '.titledesc' ).contents().first();
				}
				if ( $label.length ) {
					settingsData.push( {
						$row: $row,
						title: $label.text().trim(),
						description: $desc.text().trim(),
						section: sectionName + innerSectionName,
						innerSectionClass: innerSectionClass,
						settingsClass: settingsClass,
						keywords: ( $label.text() + ' ' + $desc.text() ).toLowerCase()
					} );
				}
			} );
		} );

		// Keyboard navigation.
		$( '#tm-settings-search' ).on( 'keydown', function( e ) {
			const $items = $( '.tm-search-result-item' );
			switch ( e.key ) {
				case 'ArrowDown':
					e.preventDefault();
					currentIndex = Math.min( currentIndex + 1, $items.length - 1 );
					$items.removeClass( 'active' ).eq( currentIndex ).addClass( 'active' );
					break;
				case 'ArrowUp':
					e.preventDefault();
					currentIndex = Math.max( currentIndex - 1, 0 );
					$items.removeClass( 'active' ).eq( currentIndex ).addClass( 'active' );
					break;
				case 'Enter':
					e.preventDefault();
					$items.eq( currentIndex ).trigger( 'click' );
					break;
				case 'Escape':
					$( '.tm-search-container' ).removeClass( 'tc-active' );
					break;
			}
		} );

		// Handle search input
		$( '#tm-settings-search' ).on( 'focus, click', function() {
			$( this ).trigger( 'input' );
		} );

		$( '#tm-settings-search' ).on( 'input', function() {
			var query = this.value.trim().toLowerCase();
			var results = [];
			var html = '';
			var i;
			var j;

			if ( query.length < 2 ) {
				$( '.tm-search-container' ).removeClass( 'tc-active' );
				$( '#tm-search-results' ).empty();
				return;
			}

			for ( i = 0; i < settingsData.length; i++ ) {
				if ( settingsData[ i ].keywords.indexOf( query ) !== -1 ) {
					results.push( settingsData[ i ] );
				}
			}

			for ( j = 0; j < Math.min( results.length, 10 ); j++ ) {
				html += '<div class="tm-search-result-item" data-title="' + results[ j ].title + '">' +
                '<div class="result-title">' + results[ j ].title + '</div>' +
                '<div class="result-desc">' + results[ j ].description + '</div>' +
                '<div class="result-section">' + results[ j ].section + '</div>' + '</div>';
			}

			$( '#tm-search-results' ).html( html || '<div class="tm-no-results">' + TMEPOADMINSETTINGSJS.i18n_no_settings_found + '</div>' );
			$( '.tm-search-container' ).addClass( 'tc-active' );
		} );

		// Handle result click
		$( document ).on( 'click', '.tm-search-result-item', function() {
			var title = $( this ).data( 'title' );
			var targetRow;
			var i;
			var currentSetting;

			// Find setting
			for ( i = 0; i < settingsData.length; i++ ) {
				if ( settingsData[ i ].title === title ) {
					currentSetting = settingsData[ i ];
					break;
				}
			}

			if ( ! currentSetting ) {
				return;
			}

			$( '[data-id="' + currentSetting.settingsClass + '"]' ).trigger( 'click' );
			$( '[data-menu="' + currentSetting.innerSectionClass + '"]' ).trigger( 'click' );

			targetRow = currentSetting.$row;

			if ( targetRow ) {
				targetRow[ 0 ].scrollIntoView( { behavior: 'smooth', block: 'center' } );
			}

			// Clear search
			$( '.tm-search-container' ).removeClass( 'tc-active' );
			$( '#tm-search-results' ).empty();
			$( '#tm-settings-search' ).val( '' );
		} );

		// Hide results on outside click
		$( document ).on( 'click', function( e ) {
			if ( ! $( e.target ).closest( '.tm-search-container' ).length ) {
				$( '.tm-search-container' ).removeClass( 'tc-active' );
				$( '#tm-search-results' ).empty();
			}
		} );
	}

	// document ready
	$( function() {
		var tm_settings_wrap = $( '.tm-settings-wrap' );
		var tm_settings_wrap_checkbox;

		if ( tm_settings_wrap.length > 0 ) {
			$( '.tm-settings-wrap .header' ).css( 'top', ( 0 + $( '#wpadminbar' ).height() ) + 'px' );
			tm_settings_wrap_checkbox = tm_settings_wrap.find( ':checkbox' );
			tm_settings_wrap_checkbox.closest( 'label' ).addClass( 'tm-epo-switch-wrapper-label' );
			tm_settings_wrap_checkbox.wrap( '<span class="tm-epo-switch-wrapper tc"></span>' );
			tm_settings_wrap_checkbox.after( '<span class="tc-label tm-epo-switch tc"></span>' );

			tm_settings_wrap.find( 'input.tm-color-picker' ).spectrum( {
				showInput: true,
				showInitial: true,
				allowEmpty: true,
				showAlpha: true,
				showPalette: true,
				clickoutFiresChange: false,
				type: 'color',
				preferredFormat: 'hex',
				theme: 'epo',
				chooseText: TMEPOADMINSETTINGSJS.i18n_close,
				cancelText: TMEPOADMINSETTINGSJS.i18n_cancel,
				clearText: ''
			} );

			$( '.forminp .description' )
				.toArray()
				.forEach( function( el ) {
					var $el = $( el );
					var tr = $el.closest( 'tr' );
					var titledesc = tr.find( '.titledesc' );

					titledesc.append( $el );
				} );

			$( '#tm_epo_consent_for_transmit' ).closest( 'tr' ).after( $( '<tr class="tc-codecanyon-license-settings normal"><th scope="row" class="titledesc tm-license-div"></th><td class="forminp forminp-license"></td></tr>' ) );

			$( '.tm-license-div' ).append( $( '.tm-license-button' ) );
			$( '.forminp-license' ).append( $( '.tm-license-result' ) );

			$( window ).on( 'tc-opentab.tmtabs tc-isopentab.tmtabs', function( e, o ) {
				var items = o.table.find( '.tm-section-desc .tm-section-menu-item' );
				var mitem;
				var item;
				var inputs;

				if ( items.length > 0 ) {
					if ( localStorage ) {
						mitem = localStorage.getItem( 'tmadminextratab' );
					}
					item = items.filter( '[data-menu="' + mitem + '"]' );
					inputs = o.table.find( 'select,input,textarea' );

					if ( ! mitem || item.length === 0 ) {
						item = $( items ).eq( 0 );
						mitem = item.attr( 'data-menu' );
					}
					show_sub_section( mitem, item, inputs, o.table );
				}
			} );

			$( document ).on( 'keydown.tmtabs', '.tm-section-menu-item', function( e ) {
				var $this = $( this );
				var prevnext;
				if ( e.keyCode === 13 ) {
					$this.trigger( 'click' );
				}
				if ( e.keyCode === 39 ) {
					prevnext = $this.next( '.tm-section-menu-item' );
				}
				if ( e.keyCode === 37 ) {
					prevnext = $this.prev( '.tm-section-menu-item' );
				}
				if ( prevnext && prevnext.length ) {
					$this.trigger( 'blur' );
					prevnext.trigger( ' focus' ).trigger( 'click' );
					e.preventDefault();
				}
			} );

			$( document ).on( 'click', '.tm-section-menu-item', function() {
				var item = $( this );
				var mitem = item.attr( 'data-menu' );
				var table = item.closest( '.tm-tab' );
				var inputs = table.find( 'select,input,textarea' );

				show_sub_section( mitem, item, inputs, table );

				if ( localStorage ) {
					localStorage.setItem( 'tmadminextratab', mitem );
				}
			} );

			$( window ).on( 'tc-tmtabs-clicked', function( e, o ) {
				var items = o.table.find( '.tm-section-desc .tm-section-menu-item' );
				var mitem;
				var c;
				var con;
				var item;
				var inputs;

				if ( items.length > 0 ) {
					if ( localStorage ) {
						mitem = localStorage.getItem( 'tmadminextratab' );
					}
					if ( localStorage ) {
						c = localStorage.getItem( 'tmadminextratab-context' );
					}
					con = o.header.attr( o.options.dataattribute );
					inputs = o.table.find( 'select,input,textarea' );

					if ( mitem && c === con ) {
						item = items.filter( '[data-menu="' + mitem + '"]' );
					} else {
						item = $( items ).eq( 0 );
						mitem = item.attr( 'data-menu' );
					}
					if ( localStorage ) {
						localStorage.setItem( 'tmadminextratab-context', con );
					}
					if ( item.length > 0 && ! item.is( '.active' ) ) {
						show_sub_section( mitem, item, inputs, o.table );
					}
				}
			} );

			$( document ).on( 'click', '.tc-save-button', function( e ) {
				var form = $( this ).closest( 'form' );
				var data;

				setMathData();
				data = form.tcSerializeObject();
				data = $.extend( true, data, {
					action: 'tm_save_settings',
					save: 'save',
					security: TMEPOADMINSETTINGSJS.settings_nonce
				} );

				e.preventDefault();

				doPost( form, data );
			} );

			$( document ).on( 'click', '.tc-reset-button', function( e ) {
				var form = $( this ).closest( 'form' );
				var data = $.extend( true, {}, {
					action: 'tm_reset_settings',
					save: 'save',
					security: TMEPOADMINSETTINGSJS.settings_nonce
				} );

				e.preventDefault();

				doConfirm( TMEPOADMINSETTINGSJS.i18n_reset_settings, doPost, this, [ form, data, true ] );
			} );

			$( '.tm-settings-wrap .tm-tabs' ).tcTabs( { scroll: false, animateDiv: '.tm-settings-wrap' } );

			$( '.tm-activate-license' ).on( 'click', function( e ) {
				e.preventDefault();
				tm_license_check( 'activate' );
			} );
			$( '.tm-deactivate-license' ).on( 'click', function( e ) {
				e.preventDefault();
				tm_license_check( 'deactivate' );
			} );

			$( '#tm_epo_final_total_box' ).on( 'change', function() {
				tm_final_total_box_settings( $( this ) );
			} );
			$( '#tm_epo_show_options_total' ).on( 'change', function() {
				tm_show_options_total_settings( $( this ) );
			} );
			$( '#tm_epo_show_final_total' ).on( 'change', function() {
				tm_show_final_total_settings( $( this ) );
			} );
			$( '#tm_epo_display' ).on( 'change', function() {
				tm_display_settings( $( this ) );
			} );
			$( '#tm_epo_options_placement' ).on( 'change', function() {
				tm_options_placement_settings( $( this ) );
			} );
			$( '#tm_epo_totals_box_placement' ).on( 'change', function() {
				tm_totals_box_placement_settings( $( this ) );
			} );
			$( '#tm_epo_css_styles' ).on( 'change', function() {
				tm_css_styles_settings( $( this ) );
			} );
			$( '#tm_epo_css_styles_style' ).on( 'change', function() {
				tm_css_styles_style_settings( $( this ) );
			} );
			$( '#tm_epo_css_selected_border' ).on( 'change', function() {
				tm_epo_css_selected_border_settings( $( this ) );
			} );
			$( '#tm_epo_floating_totals_box' ).on( 'change', function() {
				tm_epo_floating_totals_box_settings( $( this ) );
			} );
			$( '#tm_epo_floating_totals_box_visibility' ).on( 'change', function() {
				tm_epo_floating_totals_box_visibility_settings( $( this ) );
			} );
			$( '#tm_epo_show_price_inside_option' ).on( 'change', function() {
				tm_epo_show_price_inside_option_settings( $( this ) );
			} );
			$( '#tm_epo_show_hide_uploaded_file_url_cart' ).on( 'change', function() {
				tm_epo_show_hide_uploaded_file_url_cart_settings( $( this ) );
			} );
			$( '#tm_epo_show_hide_uploaded_file_url_order' ).on( 'change', function() {
				tm_epo_show_hide_uploaded_file_url_order_settings( $( this ) );
			} );
			$( '#tm_epo_auto_hide_price_if_zero' ).on( 'change', function() {
				tm_epo_auto_hide_price_if_zero( $( this ) );
			} );
			$( '#tm_epo_loading_areas' ).on( 'change', function() {
				tm_epo_loading_areas( $( this ) );
			} );
			tm_final_total_box_settings( $( '#tm_epo_final_total_box' ) );
			tm_show_options_total_settings( $( '#tm_epo_show_options_total' ) );
			tm_show_final_total_settings( $( '#tm_epo_show_final_total' ) );
			tm_display_settings( $( '#tm_epo_display' ) );
			tm_options_placement_settings( $( '#tm_epo_options_placement' ) );
			tm_totals_box_placement_settings( $( '#tm_epo_totals_box_placement' ) );
			tm_css_styles_style( $( '#tm_epo_css_styles_style' ) );
			tm_css_styles_style_settings( $( '#tm_epo_css_styles_style' ) );
			tm_css_styles_settings( $( '#tm_epo_css_styles' ) );
			tm_epo_css_selected_border( $( '#tm_epo_css_selected_border' ) );
			tm_epo_css_selected_border_settings( $( '#tm_epo_css_selected_border' ) );
			tm_epo_floating_totals_box_settings( $( '#tm_epo_floating_totals_box' ) );
			tm_epo_floating_totals_box_visibility_settings( $( '#tm_epo_floating_totals_box_visibility' ) );
			tm_epo_show_price_inside_option_settings( $( '#tm_epo_show_price_inside_option' ) );
			tm_epo_show_hide_uploaded_file_url_cart_settings( $( '#tm_epo_show_hide_uploaded_file_url_cart' ) );
			tm_epo_show_hide_uploaded_file_url_order_settings( $( '#tm_epo_show_hide_uploaded_file_url_order' ) );
			tm_epo_auto_hide_price_if_zero( $( '#tm_epo_auto_hide_price_if_zero' ) );
			tm_epo_loading_areas( $( '#tm_epo_loading_areas' ) );

			tm_epo_math();

			$( document ).on( 'click.cpf', '.tm-mn-movetodir,.tm-mn-deldir,.tm-mn-delfile', function( e ) {
				var $this = $( this );
				var forminp_tm_html = $( '.tc-upload-manager .forminp-tm_html' );
				var action;
				var data;

				e.preventDefault();

				if ( forminp_tm_html.length > 0 ) {
					if ( forminp_tm_html.data( 'doing_ajax' ) ) {
						return;
					}
					if ( $this.is( '.tm-mn-deldir' ) && ! confirm( TMEPOADMINSETTINGSJS.i18n_mn_delete_folder ) ) {
						return;
					} else if ( $this.is( '.tm-mn-delfile' ) && ! confirm( TMEPOADMINSETTINGSJS.i18n_mn_delete_file ) ) {
						return;
					}
					$this.prepend( '<i class="tm-icon tcfa tcfa-spin tcfa-spinner"></i>' );

					forminp_tm_html.data( 'doing_ajax', 1 ).block( {
						message: null
					} );
					action = 'tm_mn_movetodir';
					data = {
						action: action,
						dir: $this.attr( 'data-tm-dir' ),
						security: TMEPOADMINSETTINGSJS.settings_nonce
					};

					if ( $this.is( '.tm-mn-deldir' ) ) {
						data.action = 'tm_mn_deldir';
						data.tmdir = $this.attr( 'data-tm-deldir' );
					} else if ( $this.is( '.tm-mn-delfile' ) ) {
						data.action = 'tm_mn_delfile';
						data.tmfile = $this.attr( 'data-tm-delfile' );
						data.tmdir = $this.attr( 'data-tm-deldir' );
					}
					$.post(
						TMEPOADMINSETTINGSJS.ajax_url,
						data,
						function( response ) {
							var $_html;

							if ( response && response.result && response.result !== '' ) {
								forminp_tm_html.html( response.result );
							} else if ( response && response.error && response.message ) {
								$_html = $.epoAPI.template.html( window.wp.template( 'tc-floatbox-import' ), {
									id: 'tc-floatbox-content',
									title: TMEPOADMINSETTINGSJS.i18n_error_title,
									html: '<div class="tm-inner">' + response.message + '</div>',
									cancel: TMEPOADMINSETTINGSJS.i18n_cancel
								} );
								$.tcFloatBox( {
									closefadeouttime: 0,
									animateOut: '',
									ismodal: true,
									width: 'auto',
									height: 'auto',
									classname: 'flasho tc-wrapper tm-error tc-color-error',
									data: $_html
								} );
							}
						},
						'json'
					).always( function() {
						forminp_tm_html.data( 'doing_ajax', 0 ).unblock();
						$this.find( '.tm-icon' ).remove();
					} );
				}
			} );

			if ( ! TMEPOADMINSETTINGSJS.license_show_cc ) {
				$( '.tc-codecanyon-license-settings' ).addClass( 'tc-hidden' );
			}
			$( '.tc-direct-license-settings' ).addClass( 'tc-hidden' );

			$( document ).on( 'click', '.tc-license-box', function() {
				var $this = $( this );
				var box = $( '.tc-license-box' );

				box.removeClass( 'active' );
				$this.addClass( 'active' );
				if ( $this.is( '.tc-license-codecanyon' ) ) {
					$( '.tc-codecanyon-license-settings' ).removeClass( 'tc-hidden' );
					$( '.tc-direct-license-settings' ).addClass( 'tc-hidden' );
				} else {
					$( '.tc-codecanyon-license-settings' ).addClass( 'tc-hidden' );
					$( '.tc-direct-license-settings' ).removeClass( 'tc-hidden' );
				}
			} );

			$( document ).on( 'click', '.tc-activate-license-key', function() {
				window.location = TMEPOADMINSETTINGSJS.menu_url + '&tcepo_provider_action=direct';
			} );

			initSearch();
		}

		$.tcToolTip();
	} );
}( window, document, window.jQuery ) );
