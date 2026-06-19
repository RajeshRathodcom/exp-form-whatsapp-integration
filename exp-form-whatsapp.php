<?php
/**
 * Plugin Name: EXP Form WhatsApp Integration
 * Description: Integrates Forminator, Contact Form 7, WPForms, Gravity Forms, and Elementor Forms with WhatsApp. Allows client-side click-to-chat redirects or server-side API/webhook notifications.
 * Version:     1.0.0
 * Author:      Antigravity
 * Text Domain: exp-form-whatsapp
 * Domain Path: /languages
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define Constants
define( 'EXP_WHATSAPP_VERSION', '1.0.0' );
define( 'EXP_WHATSAPP_PATH', plugin_dir_path( __FILE__ ) );
define( 'EXP_WHATSAPP_URL', plugin_dir_url( __FILE__ ) );
define( 'EXP_WHATSAPP_BASENAME', plugin_basename( __FILE__ ) );

// Autoload/Require internal classes
require_once EXP_WHATSAPP_PATH . 'includes/class-exp-whatsapp-db.php';
require_once EXP_WHATSAPP_PATH . 'includes/class-exp-whatsapp-logger.php';
require_once EXP_WHATSAPP_PATH . 'includes/class-exp-whatsapp-api.php';
require_once EXP_WHATSAPP_PATH . 'includes/class-exp-whatsapp-submission.php';
require_once EXP_WHATSAPP_PATH . 'includes/class-exp-whatsapp-settings.php';

/**
 * Activation Hook: Setup the custom DB log table.
 */
register_activation_hook( __FILE__, 'exp_whatsapp_activate_plugin' );
function exp_whatsapp_activate_plugin() {
	EXP_WhatsApp_DB::install();
}

/**
 * Initialize the plugin classes.
 */
function exp_whatsapp_init_plugin() {
	EXP_WhatsApp_DB::init();
	EXP_WhatsApp_Logger::init();
	EXP_WhatsApp_API::init();
	EXP_WhatsApp_Submission::init();
	EXP_WhatsApp_Settings::init();
}
add_action( 'plugins_loaded', 'exp_whatsapp_init_plugin' );
