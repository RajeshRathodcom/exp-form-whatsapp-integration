<?php
/**
 * Intercepts form submissions and dispatches notifications for EXP Form WhatsApp Integration.
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EXP_WhatsApp_Submission {

	/**
	 * Register actions and filters.
	 */
	public static function init() {
		// Forminator Hooks
		add_action( 'forminator_custom_form_submit_before_set_fields', array( __CLASS__, 'forminator_api_submit' ), 10, 3 );
		add_filter( 'forminator_form_submit_response', array( __CLASS__, 'forminator_redirect_submit' ), 20, 2 );
		add_filter( 'forminator_form_ajax_submit_response', array( __CLASS__, 'forminator_redirect_submit' ), 20, 2 );

		// Contact Form 7 Hooks
		add_action( 'wpcf7_before_send_mail', array( __CLASS__, 'cf7_api_submit' ), 10, 1 );
		add_filter( 'wpcf7_ajax_json_echo', array( __CLASS__, 'cf7_redirect_submit' ), 10, 2 );

		// WPForms Hooks
		add_action( 'wpforms_process_complete', array( __CLASS__, 'wpforms_api_submit' ), 10, 4 );
		add_filter( 'wpforms_process_redirect_url', array( __CLASS__, 'wpforms_redirect_submit' ), 10, 5 );

		// Elementor Forms Hooks
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'elementor_submit' ), 10, 2 );

		// Gravity Forms Hooks
		add_action( 'gform_after_submission', array( __CLASS__, 'gravityforms_api_submit' ), 10, 2 );
		add_filter( 'gform_confirmation', array( __CLASS__, 'gravityforms_redirect_submit' ), 10, 4 );

		// Enqueue scripts (for client side integrations like CF7 redirect)
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_scripts' ) );
	}

	/**
	 * Enqueue front-end JavaScript handlers.
	 */
	public static function enqueue_frontend_scripts() {
		// We enqueue the CF7 listener if Contact Form 7 is active
		if ( class_exists( 'WPCF7' ) ) {
			wp_enqueue_script(
				'exp-whatsapp-cf7',
				EXP_WHATSAPP_URL . 'assets/js/frontend-cf7.js',
				array(),
				EXP_WHATSAPP_VERSION,
				true
			);
		}
	}

	/**
	 * Resolve configuration overrides for a specific form.
	 */
	public static function get_form_config( $provider, $form_id ) {
		$options = get_option( 'exp_whatsapp_settings', array() );

		// 1. Is plugin active globally?
		if ( empty( $options['enabled'] ) ) {
			return false;
		}

		$form_overrides = isset( $options['forms'][ $provider ][ $form_id ] ) ? $options['forms'][ $provider ][ $form_id ] : array();

		// 2. Is this specific form disabled?
		if ( isset( $form_overrides['status'] ) && 'disabled' === $form_overrides['status'] ) {
			return false;
		}

		// 3. Merge with default values
		$number   = ! empty( $form_overrides['number'] ) ? trim( $form_overrides['number'] ) : ( isset( $options['default_number'] ) ? trim( $options['default_number'] ) : '' );
		$template = ! empty( $form_overrides['template'] ) ? $form_overrides['template'] : ( isset( $options['default_template'] ) ? $options['default_template'] : "New Form Submission: {form_title}\n\nFields:\n{form_data}" );
		$method   = ! empty( $form_overrides['method'] ) ? $form_overrides['method'] : ( isset( $options['default_method'] ) ? $options['default_method'] : 'redirect' );

		// If no phone number is configured, we cannot send
		if ( empty( $number ) ) {
			return false;
		}

		return array(
			'number'   => $number,
			'template' => $template,
			'method'   => $method,
		);
	}

	/**
	 * Compile message content using template placeholders.
	 */
	public static function compile_message( $template, $form_title, $form_data ) {
		$fields_summary = '';
		foreach ( $form_data as $label => $val ) {
			if ( is_array( $val ) ) {
				$val = implode( ', ', $val );
			}
			$fields_summary .= "$label: $val\n";
		}

		$tags = array(
			'{form_title}'      => $form_title,
			'{form_data}'       => trim( $fields_summary ),
			'{submission_date}' => current_time( 'mysql' ),
		);

		// Dynamic fields support (e.g. {Name} or {email-1})
		foreach ( $form_data as $key => $val ) {
			if ( is_array( $val ) ) {
				$val = implode( ', ', $val );
			}
			$tags[ '{' . $key . '}' ] = $val;
		}

		return str_replace( array_keys( $tags ), array_values( $tags ), $template );
	}

	/**
	 * Construct WhatsApp web/app redirect URL.
	 */
	public static function get_redirect_url( $phone, $message ) {
		$phone = preg_replace( '/[^0-9]/', '', $phone );
		return 'https://api.whatsapp.com/send?phone=' . $phone . '&text=' . rawurlencode( $message );
	}

	/* =========================================================================
	   FORMINATOR INTEGRATION
	   ========================================================================= */

	/**
	 * Handles Forminator Server-Side API integration.
	 */
	public static function forminator_api_submit( $entry, $form_id, $field_data_array ) {
		$config = self::get_form_config( 'forminator', $form_id );
		if ( ! $config || 'api' !== $config['method'] ) {
			return;
		}

		// Retrieve Forminator Form Title & fields
		$form_title = get_the_title( $form_id );
		$labels     = array();
		if ( class_exists( 'Forminator_API' ) ) {
			try {
				$form_model = Forminator_API::get_form( $form_id );
				if ( $form_model ) {
					$form_title = $form_model->settings['formName'];
					$fields     = $form_model->get_fields();
					foreach ( $fields as $field ) {
						$labels[ $field->slug ] = $field->get_label();
					}
				}
			} catch ( Exception $e ) {
				// Silently skip
			}
		}

		// Format field values
		$mapped_data = array();
		foreach ( $field_data_array as $field ) {
			$name  = $field['name'];
			$value = $field['value'];
			if ( is_array( $value ) ) {
				$value = implode( ' ', $value );
			}
			$label                 = ! empty( $labels[ $name ] ) ? $labels[ $name ] : $name;
			$mapped_data[ $label ] = $value;
		}

		$message = self::compile_message( $config['template'], $form_title, $mapped_data );
		$res     = EXP_WhatsApp_API::send( $config['number'], $message, array(
			'form_title'    => $form_title,
			'form_provider' => 'forminator',
			'form_data'     => $mapped_data,
		) );

		EXP_WhatsApp_Logger::log(
			$form_id,
			$form_title,
			'forminator',
			'api',
			$config['number'],
			$res['success'] ? 'success' : 'failed',
			$res['error'],
			$mapped_data,
			$message
		);
	}

	/**
	 * Handles Forminator Redirect method integration.
	 */
	public static function forminator_redirect_submit( $response, $form_id ) {
		// Only redirect if submission succeeded
		if ( ! isset( $response['success'] ) || ! $response['success'] ) {
			return $response;
		}

		$config = self::get_form_config( 'forminator', $form_id );
		if ( ! $config || 'redirect' !== $config['method'] ) {
			return $response;
		}

		$form_title = get_the_title( $form_id );
		$mapped_data = array();

		if ( class_exists( 'Forminator_API' ) ) {
			try {
				$form_model = Forminator_API::get_form( $form_id );
				if ( $form_model ) {
					$form_title = $form_model->settings['formName'];
					$fields     = $form_model->get_fields();
					foreach ( $fields as $field ) {
						$slug  = $field->slug;
						$label = $field->get_label();
						$value = '';
						if ( isset( $_POST[ $slug ] ) ) {
							$value = $_POST[ $slug ];
						} else {
							// Multi-part fallback
							$parts = array();
							foreach ( $_POST as $p_key => $p_val ) {
								if ( 0 === strpos( $p_key, $slug . '-' ) ) {
									$parts[] = $p_val;
								}
							}
							if ( ! empty( $parts ) ) {
								$value = implode( ' ', $parts );
							}
						}

						if ( ! empty( $value ) ) {
							if ( is_array( $value ) ) {
								$value = implode( ' ', $value );
							}
							$mapped_data[ $label ] = sanitize_text_field( $value );
						}
					}
				}
			} catch ( Exception $e ) {
				// Silently skip
			}
		}

		// Fallback to post values if mapping empty
		if ( empty( $mapped_data ) ) {
			foreach ( $_POST as $key => $val ) {
				if ( 0 !== strpos( $key, 'forminator-' ) && ! is_array( $val ) ) {
					$mapped_data[ $key ] = sanitize_text_field( $val );
				}
			}
		}

		$message      = self::compile_message( $config['template'], $form_title, $mapped_data );
		$redirect_url = self::get_redirect_url( $config['number'], $message );

		$response['url']      = $redirect_url;
		$response['redirect'] = true;

		EXP_WhatsApp_Logger::log(
			$form_id,
			$form_title,
			'forminator',
			'redirect',
			$config['number'],
			'redirected',
			null,
			$mapped_data,
			$message
		);

		return $response;
	}

	/* =========================================================================
	   CONTACT FORM 7 INTEGRATION
	   ========================================================================= */

	/**
	 * Handles Contact Form 7 Server-Side API integration.
	 */
	public static function cf7_api_submit( $cf7 ) {
		$form_id = $cf7->id();
		$config  = self::get_form_config( 'cf7', $form_id );
		if ( ! $config || 'api' !== $config['method'] ) {
			return;
		}

		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission ) {
			return;
		}

		$posted_data = $submission->get_posted_data();
		$form_title  = $cf7->title();

		// Cleanup system properties from posted data
		$mapped_data = array();
		foreach ( $posted_data as $key => $val ) {
			if ( 0 !== strpos( $key, '_' ) ) {
				$mapped_data[ $key ] = $val;
			}
		}

		$message = self::compile_message( $config['template'], $form_title, $mapped_data );
		$res     = EXP_WhatsApp_API::send( $config['number'], $message, array(
			'form_title'    => $form_title,
			'form_provider' => 'cf7',
			'form_data'     => $mapped_data,
		) );

		EXP_WhatsApp_Logger::log(
			$form_id,
			$form_title,
			'cf7',
			'api',
			$config['number'],
			$res['success'] ? 'success' : 'failed',
			$res['error'],
			$mapped_data,
			$message
		);
	}

	/**
	 * Handles Contact Form 7 Redirect integration.
	 */
	public static function cf7_redirect_submit( $response, $result ) {
		if ( ! isset( $response['status'] ) || 'mail_sent' !== $response['status'] ) {
			return $response;
		}

		$form_id = $result->id();
		$config  = self::get_form_config( 'cf7', $form_id );
		if ( ! $config || 'redirect' !== $config['method'] ) {
			return $response;
		}

		$submission = WPCF7_Submission::get_instance();
		$posted_data = $submission ? $submission->get_posted_data() : array();
		$form_title  = $result->title();

		$mapped_data = array();
		foreach ( $posted_data as $key => $val ) {
			if ( 0 !== strpos( $key, '_' ) ) {
				$mapped_data[ $key ] = $val;
			}
		}

		$message      = self::compile_message( $config['template'], $form_title, $mapped_data );
		$redirect_url = self::get_redirect_url( $config['number'], $message );

		// Inject the redirect URL to be caught by JavaScript client-side
		$response['whatsapp_redirect_url'] = $redirect_url;

		EXP_WhatsApp_Logger::log(
			$form_id,
			$form_title,
			'cf7',
			'redirect',
			$config['number'],
			'redirected',
			null,
			$mapped_data,
			$message
		);

		return $response;
	}

	/* =========================================================================
	   WPFORMS INTEGRATION
	   ========================================================================= */

	/**
	 * Handles WPForms Server-Side API integration.
	 */
	public static function wpforms_api_submit( $fields, $entry, $form_data, $entry_id ) {
		$form_id = $form_data['id'];
		$config  = self::get_form_config( 'wpforms', $form_id );
		if ( ! $config || 'api' !== $config['method'] ) {
			return;
		}

		$form_title = $form_data['settings']['form_title'];
		$mapped_data = array();
		foreach ( $fields as $field ) {
			$mapped_data[ $field['name'] ] = $field['value'];
		}

		$message = self::compile_message( $config['template'], $form_title, $mapped_data );
		$res     = EXP_WhatsApp_API::send( $config['number'], $message, array(
			'form_title'    => $form_title,
			'form_provider' => 'wpforms',
			'form_data'     => $mapped_data,
		) );

		EXP_WhatsApp_Logger::log(
			$form_id,
			$form_title,
			'wpforms',
			'api',
			$config['number'],
			$res['success'] ? 'success' : 'failed',
			$res['error'],
			$mapped_data,
			$message
		);
	}

	/**
	 * Handles WPForms Redirect integration.
	 */
	public static function wpforms_redirect_submit( $url, $form_id, $form_data, $fields, $entry_id ) {
		$config = self::get_form_config( 'wpforms', $form_id );
		if ( ! $config || 'redirect' !== $config['method'] ) {
			return $url;
		}

		$form_title = $form_data['settings']['form_title'];
		$mapped_data = array();
		foreach ( $fields as $field ) {
			$mapped_data[ $field['name'] ] = $field['value'];
		}

		$message      = self::compile_message( $config['template'], $form_title, $mapped_data );
		$redirect_url = self::get_redirect_url( $config['number'], $message );

		EXP_WhatsApp_Logger::log(
			$form_id,
			$form_title,
			'wpforms',
			'redirect',
			$config['number'],
			'redirected',
			null,
			$mapped_data,
			$message
		);

		return $redirect_url;
	}

	/* =========================================================================
	   ELEMENTOR PRO FORMS INTEGRATION
	   ========================================================================= */

	/**
	 * Handles Elementor Pro Forms API submissions and Redirects.
	 */
	public static function elementor_submit( $record, $ajax_handler ) {
		$form_settings = $record->get_form_settings();
		$form_title    = ! empty( $form_settings['form_name'] ) ? $form_settings['form_name'] : 'Elementor Form';
		
		// Elementor forms might not have numeric IDs, retrieve settings override by name or id
		$form_id = ! empty( $form_settings['id'] ) ? $form_settings['id'] : $form_title;

		$config = self::get_form_config( 'elementor', $form_id );
		if ( ! $config ) {
			// Try by form title override
			$config = self::get_form_config( 'elementor', $form_title );
		}

		if ( ! $config ) {
			return;
		}

		// Retrieve formatted form fields (Label => Value)
		$formatted_data = $record->get_formatted_data();

		$message = self::compile_message( $config['template'], $form_title, $formatted_data );

		if ( 'api' === $config['method'] ) {
			$res = EXP_WhatsApp_API::send( $config['number'], $message, array(
				'form_title'    => $form_title,
				'form_provider' => 'elementor',
				'form_data'     => $formatted_data,
			) );

			EXP_WhatsApp_Logger::log(
				$form_id,
				$form_title,
				'elementor',
				'api',
				$config['number'],
				$res['success'] ? 'success' : 'failed',
				$res['error'],
				$formatted_data,
				$message
			);
		} else {
			// Redirect method
			$redirect_url = self::get_redirect_url( $config['number'], $message );

			// Elementor handles Ajax redirection via the response handler
			$ajax_handler->add_response_data( 'redirect_url', $redirect_url );

			EXP_WhatsApp_Logger::log(
				$form_id,
				$form_title,
				'elementor',
				'redirect',
				$config['number'],
				'redirected',
				null,
				$formatted_data,
				$message
			);
		}
	}

	/* =========================================================================
	   GRAVITY FORMS INTEGRATION
	   ========================================================================= */

	/**
	 * Handles Gravity Forms Server-Side API integration.
	 */
	public static function gravityforms_api_submit( $entry, $form ) {
		$form_id = $form['id'];
		$config  = self::get_form_config( 'gravityforms', $form_id );
		if ( ! $config || 'api' !== $config['method'] ) {
			return;
		}

		$form_title  = $form['title'];
		$mapped_data = array();

		foreach ( $form['fields'] as $field ) {
			$label = $field->get_input_label( $form );
			if ( empty( $label ) ) {
				$label = $field->label;
			}
			$value = rgar( $entry, (string) $field->id );
			if ( is_array( $value ) ) {
				$value = implode( ' ', $value );
			}
			if ( ! empty( $value ) ) {
				$mapped_data[ $label ] = $value;
			}
		}

		$message = self::compile_message( $config['template'], $form_title, $mapped_data );
		$res     = EXP_WhatsApp_API::send( $config['number'], $message, array(
			'form_title'    => $form_title,
			'form_provider' => 'gravityforms',
			'form_data'     => $mapped_data,
		) );

		EXP_WhatsApp_Logger::log(
			$form_id,
			$form_title,
			'gravityforms',
			'api',
			$config['number'],
			$res['success'] ? 'success' : 'failed',
			$res['error'],
			$mapped_data,
			$message
		);
	}

	/**
	 * Handles Gravity Forms Redirect integration.
	 */
	public static function gravityforms_redirect_submit( $confirmation, $form, $entry, $ajax ) {
		$form_id = $form['id'];
		$config  = self::get_form_config( 'gravityforms', $form_id );
		if ( ! $config || 'redirect' !== $config['method'] ) {
			return $confirmation;
		}

		$form_title  = $form['title'];
		$mapped_data = array();

		foreach ( $form['fields'] as $field ) {
			$label = $field->get_input_label( $form );
			if ( empty( $label ) ) {
				$label = $field->label;
			}
			$value = rgar( $entry, (string) $field->id );
			if ( is_array( $value ) ) {
				$value = implode( ' ', $value );
			}
			if ( ! empty( $value ) ) {
				$mapped_data[ $label ] = $value;
			}
		}

		$message      = self::compile_message( $config['template'], $form_title, $mapped_data );
		$redirect_url = self::get_redirect_url( $config['number'], $message );

		EXP_WhatsApp_Logger::log(
			$form_id,
			$form_title,
			'gravityforms',
			'redirect',
			$config['number'],
			'redirected',
			null,
			$mapped_data,
			$message
		);

		return array( 'redirect' => $redirect_url );
	}
}
