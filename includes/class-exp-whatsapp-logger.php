<?php
/**
 * Activity logger for EXP Form WhatsApp Integration.
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EXP_WhatsApp_Logger {

	/**
	 * Initialize Logger.
	 */
	public static function init() {
		// Logger placeholder
	}

	/**
	 * Log a WhatsApp activity.
	 *
	 * @param string      $form_id         Form ID.
	 * @param string      $form_title      Form Title.
	 * @param string      $form_provider   Form Provider (e.g. forminator, wpforms).
	 * @param string      $method          Integration Method (redirect or api).
	 * @param string      $whatsapp_number Target WhatsApp Number.
	 * @param string      $status          Status (success, failed, redirected).
	 * @param string|null $error_message   Error details, if any.
	 * @param array       $form_data       Raw form payload fields.
	 * @param string      $message_body    Text message parsed.
	 * @return int|false                   Insert ID or false on failure.
	 */
	public static function log( $form_id, $form_title, $form_provider, $method, $whatsapp_number, $status, $error_message, $form_data, $message_body ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'exp_whatsapp_logs';

		$data = array(
			'time'            => current_time( 'mysql' ),
			'form_id'         => sanitize_text_field( $form_id ),
			'form_title'      => sanitize_text_field( $form_title ),
			'form_provider'   => sanitize_text_field( $form_provider ),
			'method'          => sanitize_text_field( $method ),
			'whatsapp_number' => sanitize_text_field( $whatsapp_number ),
			'status'          => sanitize_text_field( $status ),
			'error_message'   => $error_message ? sanitize_textarea_field( $error_message ) : null,
			'form_data'       => wp_json_encode( $form_data ),
			'message_body'    => sanitize_textarea_field( $message_body ),
		);

		$format = array(
			'%s', // time
			'%s', // form_id
			'%s', // form_title
			'%s', // form_provider
			'%s', // method
			'%s', // whatsapp_number
			'%s', // status
			'%s', // error_message (could be null)
			'%s', // form_data
			'%s', // message_body
		);

		$result = $wpdb->insert( $table_name, $data, $format );

		if ( false === $result ) {
			return false;
		}

		return $wpdb->insert_id;
	}

	/**
	 * Retrieve logged records.
	 *
	 * @param int $limit  Max records.
	 * @param int $offset Offset records.
	 * @return array      List of log rows.
	 */
	public static function get_logs( $limit = 50, $offset = 0 ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'exp_whatsapp_logs';

		$limit  = absint( $limit );
		$offset = absint( $offset );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, time, form_id, form_title, form_provider, method, whatsapp_number, status, error_message, form_data, message_body FROM $table_name ORDER BY id DESC LIMIT %d OFFSET %d",
				$limit,
				$offset
			),
			ARRAY_A
		);
	}

	/**
	 * Get total count of log entries.
	 *
	 * @return int Total number of logs.
	 */
	public static function get_logs_count() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'exp_whatsapp_logs';
		return (int) $wpdb->get_var( "SELECT COUNT(id) FROM $table_name" );
	}

	/**
	 * Delete all logged rows.
	 *
	 * @return bool True on success.
	 */
	public static function clear_logs() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'exp_whatsapp_logs';
		return false !== $wpdb->query( "TRUNCATE TABLE $table_name" );
	}
}
