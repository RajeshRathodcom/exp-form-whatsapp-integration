<?php
/**
 * Core API sender client for EXP Form WhatsApp Integration.
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EXP_WhatsApp_API {

	/**
	 * Initialize API client.
	 */
	public static function init() {
		// API init placeholder
	}

	/**
	 * Dispatch form data to WhatsApp.
	 *
	 * @param string $whatsapp_number Target phone number.
	 * @param string $message_body    Pre-formatted text body.
	 * @param array  $form_details    Form details like form_title, form_provider, raw form_data.
	 * @return array                  Result status: [ 'success' => bool, 'error' => string|null, 'response' => string ]
	 */
	public static function send( $whatsapp_number, $message_body, $form_details = array() ) {
		// Clean phone number (leave digits only)
		$whatsapp_number = preg_replace( '/[^0-9]/', '', $whatsapp_number );

		// Load settings
		$options = get_option( 'exp_whatsapp_settings', array() );
		$gateway = isset( $options['gateway_type'] ) ? $options['gateway_type'] : 'cloud_api';

		if ( 'webhook' === $gateway ) {
			return self::send_via_webhook( $whatsapp_number, $message_body, $form_details, $options );
		} else {
			return self::send_via_cloud_api( $whatsapp_number, $message_body, $form_details, $options );
		}
	}

	/**
	 * Send via Meta WhatsApp Cloud API.
	 */
	private static function send_via_cloud_api( $whatsapp_number, $message_body, $form_details, $options ) {
		$token     = isset( $options['cloud_api_token'] ) ? trim( $options['cloud_api_token'] ) : '';
		$phone_id  = isset( $options['cloud_api_phone_id'] ) ? trim( $options['cloud_api_phone_id'] ) : '';
		$send_mode = isset( $options['cloud_api_send_mode'] ) ? $options['cloud_api_send_mode'] : 'text'; // 'text' or 'template'

		if ( empty( $token ) || empty( $phone_id ) ) {
			return array(
				'success'  => false,
				'error'    => __( 'Meta Cloud API Token or Phone Number ID is missing in settings.', 'exp-form-whatsapp' ),
				'response' => '',
			);
		}

		$url = "https://graph.facebook.com/v18.0/{$phone_id}/messages";

		// Form body based on send mode
		if ( 'template' === $send_mode ) {
			$template_name = isset( $options['cloud_api_template_name'] ) ? trim( $options['cloud_api_template_name'] ) : '';
			$template_lang = isset( $options['cloud_api_template_lang'] ) ? trim( $options['cloud_api_template_lang'] ) : 'en_US';

			if ( empty( $template_name ) ) {
				return array(
					'success'  => false,
					'error'    => __( 'WhatsApp Cloud API template name is not configured.', 'exp-form-whatsapp' ),
					'response' => '',
				);
			}

			// Map variables for the template parameters
			// Build parameters array. We split form fields or send title & text body.
			// Let's send 1. Form Title, 2. Compiled Form Data, 3. Timestamp as fallback params
			$parameters = array();
			$parameters[] = array(
				'type' => 'text',
				'text' => substr( $form_details['form_title'], 0, 1024 ),
			);

			// Field content details
			$fields_summary = '';
			if ( ! empty( $form_details['form_data'] ) ) {
				foreach ( $form_details['form_data'] as $label => $val ) {
					$fields_summary .= "$label: $val\n";
				}
			}
			if ( empty( $fields_summary ) ) {
				$fields_summary = $message_body;
			}
			$parameters[] = array(
				'type' => 'text',
				'text' => substr( $fields_summary, 0, 1024 ),
			);

			$body_payload = array(
				'messaging_product' => 'whatsapp',
				'to'                => $whatsapp_number,
				'type'              => 'template',
				'template'          => array(
					'name'     => $template_name,
					'language' => array(
						'code' => $template_lang,
					),
					'components' => array(
						array(
							'type'       => 'body',
							'parameters' => $parameters,
						),
					),
				),
			);
		} else {
			// Plain text message (assumes a 24-hour customer service window is active or testing)
			$body_payload = array(
				'messaging_product' => 'whatsapp',
				'recipient_type'    => 'individual',
				'to'                => $whatsapp_number,
				'type'              => 'text',
				'text'              => array(
					'preview_url' => false,
					'body'        => $message_body,
				),
			);
		}

		$args = array(
			'method'      => 'POST',
			'timeout'     => 15,
			'headers'     => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
			'body'        => wp_json_encode( $body_payload ),
			'blocking'    => true,
			'data_format' => 'body',
		);

		$response = wp_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			return array(
				'success'  => false,
				'error'    => $response->get_error_message(),
				'response' => '',
			);
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );

		if ( $response_code < 200 || $response_code >= 300 ) {
			$err_data = json_decode( $response_body, true );
			$err_msg  = isset( $err_data['error']['message'] ) ? $err_data['error']['message'] : __( 'API HTTP Error ' . $response_code, 'exp-form-whatsapp' );
			return array(
				'success'  => false,
				'error'    => $err_msg,
				'response' => $response_body,
			);
		}

		return array(
			'success'  => true,
			'error'    => null,
			'response' => $response_body,
		);
	}

	/**
	 * Send via Custom Webhook.
	 */
	private static function send_via_webhook( $whatsapp_number, $message_body, $form_details, $options ) {
		$webhook_url = isset( $options['webhook_url'] ) ? trim( $options['webhook_url'] ) : '';
		$method      = isset( $options['webhook_method'] ) ? $options['webhook_method'] : 'POST';
		$post_format = isset( $options['webhook_format'] ) ? $options['webhook_format'] : 'json'; // 'json' or 'form'
		$raw_headers = isset( $options['webhook_headers'] ) ? $options['webhook_headers'] : '';
		$raw_body    = isset( $options['webhook_body'] ) ? $options['webhook_body'] : '';

		if ( empty( $webhook_url ) ) {
			return array(
				'success'  => false,
				'error'    => __( 'Webhook URL is missing in settings.', 'exp-form-whatsapp' ),
				'response' => '',
			);
		}

		// Compile form fields for substitution
		$fields_summary = '';
		if ( ! empty( $form_details['form_data'] ) ) {
			foreach ( $form_details['form_data'] as $label => $val ) {
				$fields_summary .= "$label: $val\n";
			}
		}
		if ( empty( $fields_summary ) ) {
			$fields_summary = $message_body;
		}

		// Prepare search & replace tags
		$tags = array(
			'{whatsapp_number}' => $whatsapp_number,
			'{message}'         => $message_body,
			'{form_title}'      => $form_details['form_title'],
			'{form_provider}'   => $form_details['form_provider'],
			'{form_data}'       => trim( $fields_summary ),
		);

		// Dynamic replacement helper
		$replace_tags = function( $str ) use ( $tags ) {
			return str_replace( array_keys( $tags ), array_values( $tags ), $str );
		};

		// 1. Replace in URL (handles query parameters for GET and dynamic paths)
		$final_url = $replace_tags( $webhook_url );

		// 2. Parse Headers
		$headers = array();
		if ( ! empty( $raw_headers ) ) {
			$header_lines = explode( "\n", str_replace( "\r", '', $raw_headers ) );
			foreach ( $header_lines as $line ) {
				$line = trim( $line );
				if ( empty( $line ) ) {
					continue;
				}
				$parts = explode( ':', $line, 2 );
				if ( 2 === count( $parts ) ) {
					$headers[ trim( $parts[0] ) ] = trim( $replace_tags( $parts[1] ) );
				}
			}
		}

		// Add default Content-Type if missing for POST
		if ( 'POST' === $method && ! isset( $headers['Content-Type'] ) ) {
			if ( 'json' === $post_format ) {
				$headers['Content-Type'] = 'application/json';
			} else {
				$headers['Content-Type'] = 'application/x-www-form-urlencoded';
			}
		}

		// 3. Parse and replace in Body
		$body = '';
		if ( 'POST' === $method ) {
			if ( ! empty( $raw_body ) ) {
				// Replace variables in custom payload body template
				$body = $replace_tags( $raw_body );
			} else {
				// Fallback to sending standard JSON object if body is empty
				$payload = array(
					'whatsapp_number' => $whatsapp_number,
					'message'         => $message_body,
					'form_title'      => $form_details['form_title'],
					'form_provider'   => $form_details['form_provider'],
					'form_data'       => $form_details['form_data'],
				);
				$body = ( 'json' === $post_format ) ? wp_json_encode( $payload ) : http_build_query( $payload );
			}
		}

		$args = array(
			'method'   => $method,
			'timeout'  => 15,
			'headers'  => $headers,
			'body'     => $body ? $body : null,
			'blocking' => true,
		);

		if ( 'GET' === $method ) {
			$response = wp_remote_get( $final_url, $args );
		} else {
			$response = wp_remote_post( $final_url, $args );
		}

		if ( is_wp_error( $response ) ) {
			return array(
				'success'  => false,
				'error'    => $response->get_error_message(),
				'response' => '',
			);
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );

		if ( $response_code < 200 || $response_code >= 300 ) {
			return array(
				'success'  => false,
				'error'    => __( 'Webhook HTTP Error Code: ' . $response_code, 'exp-form-whatsapp' ),
				'response' => $response_body,
			);
		}

		return array(
			'success'  => true,
			'error'    => null,
			'response' => $response_body,
		);
	}
}
