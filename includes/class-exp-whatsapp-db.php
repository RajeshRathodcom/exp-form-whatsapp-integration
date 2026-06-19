<?php
/**
 * Database installer for EXP Form WhatsApp Integration.
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EXP_WhatsApp_DB {

	/**
	 * Initialize database hooks.
	 */
	public static function init() {
		// Place-holder for future db-specific actions (e.g. migrations)
	}

	/**
	 * Run the DB creation schema.
	 */
	public static function install() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'exp_whatsapp_logs';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table_name (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			time datetime NOT NULL,
			form_id varchar(100) NOT NULL,
			form_title varchar(255) NOT NULL,
			form_provider varchar(50) NOT NULL,
			method varchar(20) NOT NULL,
			whatsapp_number varchar(50) NOT NULL,
			status varchar(20) NOT NULL,
			error_message text DEFAULT NULL,
			form_data longtext NOT NULL,
			message_body text NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
