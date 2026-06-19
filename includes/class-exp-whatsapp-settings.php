<?php
/**
 * Admin settings page and controller for EXP Form WhatsApp Integration.
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EXP_WhatsApp_Settings {

	/**
	 * Initialize settings hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_settings_save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_exp_whatsapp_clear_logs', array( __CLASS__, 'ajax_clear_logs' ) );
	}

	/**
	 * Enqueue admin stylesheet and scripts.
	 */
	public static function enqueue_admin_assets( $hook ) {
		// Only enqueue on our plugin settings page
		if ( 'settings_page_exp-whatsapp' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'exp-whatsapp-admin-css',
			EXP_WHATSAPP_URL . 'assets/css/admin-style.css',
			array(),
			EXP_WHATSAPP_VERSION
		);

		wp_enqueue_script(
			'exp-whatsapp-admin-js',
			EXP_WHATSAPP_URL . 'assets/js/admin-script.js',
			array( 'jquery' ),
			EXP_WHATSAPP_VERSION,
			true
		);

		// Localize AJAX variables
		wp_localize_script( 'exp-whatsapp-admin-js', 'expWhatsAppAdmin', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'exp_whatsapp_admin_nonce' ),
			'confirm_clear' => __( 'Are you sure you want to clear all submission logs? This cannot be undone.', 'exp-form-whatsapp' ),
		) );
	}

	/**
	 * Register settings menu page.
	 */
	public static function add_admin_menu() {
		add_options_page(
			__( 'EXP Form WhatsApp Integration', 'exp-form-whatsapp' ),
			__( 'EXP WhatsApp', 'exp-form-whatsapp' ),
			'manage_options',
			'exp-whatsapp',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Handle manual settings save to prevent default options.php form markup styling conflicts.
	 */
	public static function handle_settings_save() {
		if ( ! isset( $_POST['exp_whatsapp_settings_nonce_field'] ) || ! wp_verify_nonce( $_POST['exp_whatsapp_settings_nonce_field'], 'exp_whatsapp_save_settings' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'exp-form-whatsapp' ) );
		}

		// Initialize fields array
		$settings = array();
		$settings['enabled']          = isset( $_POST['enabled'] ) ? 1 : 0;
		$settings['default_method']   = sanitize_text_field( $_POST['default_method'] );
		$settings['default_number']   = sanitize_text_field( $_POST['default_number'] );
		$settings['default_template'] = sanitize_textarea_field( $_POST['default_template'] );

		// Gateway selection
		$settings['gateway_type'] = sanitize_text_field( $_POST['gateway_type'] );

		// Meta Cloud API Fields
		$settings['cloud_api_token']         = sanitize_text_field( $_POST['cloud_api_token'] );
		$settings['cloud_api_phone_id']      = sanitize_text_field( $_POST['cloud_api_phone_id'] );
		$settings['cloud_api_send_mode']     = sanitize_text_field( $_POST['cloud_api_send_mode'] );
		$settings['cloud_api_template_name'] = sanitize_text_field( $_POST['cloud_api_template_name'] );
		$settings['cloud_api_template_lang'] = sanitize_text_field( $_POST['cloud_api_template_lang'] );

		// Webhook Fields
		$settings['webhook_url']     = esc_url_raw( $_POST['webhook_url'] );
		$settings['webhook_method']  = sanitize_text_field( $_POST['webhook_method'] );
		$settings['webhook_format']  = sanitize_text_field( $_POST['webhook_format'] );
		$settings['webhook_headers'] = sanitize_textarea_field( $_POST['webhook_headers'] );
		$settings['webhook_body']    = sanitize_textarea_field( $_POST['webhook_body'] );

		// Form specific overrides
		$settings['forms'] = array();
		if ( isset( $_POST['forms'] ) && is_array( $_POST['forms'] ) ) {
			foreach ( $_POST['forms'] as $provider => $form_list ) {
				foreach ( $form_list as $form_id => $overrides ) {
					$settings['forms'][ $provider ][ $form_id ] = array(
						'status'   => sanitize_text_field( $overrides['status'] ),
						'method'   => sanitize_text_field( $overrides['method'] ),
						'number'   => sanitize_text_field( $overrides['number'] ),
						'template' => sanitize_textarea_field( $overrides['template'] ),
					);
				}
			}
		}

		update_option( 'exp_whatsapp_settings', $settings );

		// Redirect with success message
		wp_safe_redirect( add_query_arg( array( 'settings-updated' => '1' ), admin_url( 'options-general.php?page=exp-whatsapp' ) ) );
		exit;
	}

	/**
	 * Clear logs via AJAX.
	 */
	public static function ajax_clear_logs() {
		check_ajax_referer( 'exp_whatsapp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Permission denied.', 'exp-form-whatsapp' ) ) );
		}

		$success = EXP_WhatsApp_Logger::clear_logs();
		if ( $success ) {
			wp_send_json_success( array( 'message' => esc_html__( 'All logs have been cleared successfully.', 'exp-form-whatsapp' ) ) );
		} else {
			wp_send_json_error( array( 'message' => esc_html__( 'Could not clear the logs from the database.', 'exp-form-whatsapp' ) ) );
		}
	}

	/**
	 * Retrieve all active and created forms.
	 */
	public static function get_all_installed_forms() {
		$all_forms = array();

		// 1. Forminator Forms
		if ( class_exists( 'Forminator_API' ) ) {
			try {
				$forms = Forminator_API::get_forms( null, 1, 100 );
				if ( ! empty( $forms ) ) {
					foreach ( $forms as $form ) {
						$all_forms[] = array(
							'provider'       => 'forminator',
							'provider_label' => 'Forminator',
							'id'             => $form->id,
							'title'          => $form->settings['formName'],
						);
					}
				}
			} catch ( Exception $e ) {
				// Silently skip
			}
		}

		// 2. Contact Form 7 Forms
		if ( class_exists( 'WPCF7_ContactForm' ) ) {
			$posts = get_posts( array(
				'post_type'      => 'wpcf7_contact_form',
				'posts_per_page' => -1,
			) );
			if ( ! empty( $posts ) ) {
				foreach ( $posts as $post ) {
					$all_forms[] = array(
						'provider'       => 'cf7',
						'provider_label' => 'Contact Form 7',
						'id'             => $post->ID,
						'title'          => $post->post_title,
					);
				}
			}
		}

		// 3. WPForms Forms
		if ( function_exists( 'wpforms' ) ) {
			$wpforms_list = wpforms()->form->get( '', array( 'orderby' => 'name', 'order' => 'ASC' ) );
			if ( ! empty( $wpforms_list ) ) {
				foreach ( $wpforms_list as $wpform ) {
					$all_forms[] = array(
						'provider'       => 'wpforms',
						'provider_label' => 'WPForms',
						'id'             => $wpform->ID,
						'title'          => $wpform->post_title,
					);
				}
			}
		}

		// 4. Gravity Forms Forms
		if ( class_exists( 'GFAPI' ) ) {
			$gf_forms = GFAPI::get_forms();
			if ( ! empty( $gf_forms ) ) {
				foreach ( $gf_forms as $gf_form ) {
					$all_forms[] = array(
						'provider'       => 'gravityforms',
						'provider_label' => 'Gravity Forms',
						'id'             => $gf_form['id'],
						'title'          => $gf_form['title'],
					);
				}
			}
		}

		return $all_forms;
	}

	/**
	 * Render the premium admin page dashboard.
	 */
	public static function render_admin_page() {
		// Fetch settings
		$options = get_option( 'exp_whatsapp_settings', array() );

		// Set default option states
		$enabled          = isset( $options['enabled'] ) ? (bool) $options['enabled'] : false;
		$default_method   = isset( $options['default_method'] ) ? $options['default_method'] : 'redirect';
		$default_number   = isset( $options['default_number'] ) ? $options['default_number'] : '';
		$default_template = isset( $options['default_template'] ) ? $options['default_template'] : "New Form Submission: {form_title}\n\nFields:\n{form_data}";
		$gateway_type     = isset( $options['gateway_type'] ) ? $options['gateway_type'] : 'cloud_api';

		// Cloud API defaults
		$cloud_api_token         = isset( $options['cloud_api_token'] ) ? $options['cloud_api_token'] : '';
		$cloud_api_phone_id      = isset( $options['cloud_api_phone_id'] ) ? $options['cloud_api_phone_id'] : '';
		$cloud_api_send_mode     = isset( $options['cloud_api_send_mode'] ) ? $options['cloud_api_send_mode'] : 'text';
		$cloud_api_template_name = isset( $options['cloud_api_template_name'] ) ? $options['cloud_api_template_name'] : '';
		$cloud_api_template_lang = isset( $options['cloud_api_template_lang'] ) ? $options['cloud_api_template_lang'] : 'en_US';

		// Webhook defaults
		$webhook_url     = isset( $options['webhook_url'] ) ? $options['webhook_url'] : '';
		$webhook_method  = isset( $options['webhook_method'] ) ? $options['webhook_method'] : 'POST';
		$webhook_format  = isset( $options['webhook_format'] ) ? $options['webhook_format'] : 'json';
		$webhook_headers = isset( $options['webhook_headers'] ) ? $options['webhook_headers'] : '';
		$webhook_body    = isset( $options['webhook_body'] ) ? $options['webhook_body'] : '';

		// Get all forms
		$installed_forms = self::get_all_installed_forms();

		// Fetch logs
		$paged      = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
		$limit      = 15;
		$offset     = ( $paged - 1 ) * $limit;
		$logs       = EXP_WhatsApp_Logger::get_logs( $limit, $offset );
		$logs_total = EXP_WhatsApp_Logger::get_logs_count();
		$num_pages  = ceil( $logs_total / $limit );
		?>
		<div class="wrap exp-whatsapp-wrap">
			<div class="exp-header">
				<div class="exp-title-section">
					<h1><?php esc_html_e( 'EXP Form WhatsApp Integration', 'exp-form-whatsapp' ); ?></h1>
					<p class="exp-subtitle"><?php esc_html_e( 'Route Forminator and other major form submissions directly to WhatsApp.', 'exp-form-whatsapp' ); ?></p>
				</div>
				<div class="exp-status-section">
					<span class="exp-badge-indicator <?php echo $enabled ? 'active' : 'inactive'; ?>">
						<span class="dot"></span>
						<?php echo $enabled ? esc_html__( 'Active', 'exp-form-whatsapp' ) : esc_html__( 'Inactive', 'exp-form-whatsapp' ); ?>
					</span>
				</div>
			</div>

			<?php if ( isset( $_GET['settings-updated'] ) ) : ?>
				<div class="exp-notice exp-notice-success">
					<p><?php esc_html_e( 'Configuration settings saved successfully.', 'exp-form-whatsapp' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="exp-dashboard-container">
				<!-- Navigation Tabs Sidebar -->
				<div class="exp-tabs-nav">
					<ul>
						<li class="active" data-tab="tab-general">
							<span class="dashicons dashicons-admin-settings"></span> <?php esc_html_e( 'General Settings', 'exp-form-whatsapp' ); ?>
						</li>
						<li data-tab="tab-forms">
							<span class="dashicons dashicons-feedback"></span> <?php esc_html_e( 'Form-Specific Rules', 'exp-form-whatsapp' ); ?>
						</li>
						<li data-tab="tab-api">
							<span class="dashicons dashicons-admin-links"></span> <?php esc_html_e( 'API & Webhooks', 'exp-form-whatsapp' ); ?>
						</li>
						<li data-tab="tab-logs">
							<span class="dashicons dashicons-list-view"></span> <?php esc_html_e( 'Activity Logs', 'exp-form-whatsapp' ); ?>
						</li>
					</ul>
					<div class="exp-nav-footer">
						<p>v<?php echo esc_html( EXP_WHATSAPP_VERSION ); ?></p>
					</div>
				</div>

				<!-- Settings Form Content -->
				<form method="post" action="" class="exp-settings-form">
					<?php wp_nonce_field( 'exp_whatsapp_save_settings', 'exp_whatsapp_settings_nonce_field' ); ?>

					<!-- TAB: GENERAL SETTINGS -->
					<div id="tab-general" class="exp-tab-content active">
						<div class="exp-card">
							<h2><?php esc_html_e( 'General Configurations', 'exp-form-whatsapp' ); ?></h2>
							<p class="exp-card-desc"><?php esc_html_e( 'Setup global defaults for WhatsApp routing.', 'exp-form-whatsapp' ); ?></p>

							<div class="exp-form-group">
								<label for="enabled" class="exp-toggle-label">
									<span class="exp-label-title"><?php esc_html_e( 'Master Activation', 'exp-form-whatsapp' ); ?></span>
									<span class="exp-label-desc"><?php esc_html_e( 'Turn form routing to WhatsApp on or off globally.', 'exp-form-whatsapp' ); ?></span>
								</label>
								<div class="exp-toggle-switch">
									<input type="checkbox" id="enabled" name="enabled" value="1" <?php checked( $enabled ); ?>>
									<span class="exp-slider"></span>
								</div>
							</div>

							<div class="exp-form-group">
								<label for="default_method">
									<span class="exp-label-title"><?php esc_html_e( 'Default Sending Method', 'exp-form-whatsapp' ); ?></span>
									<span class="exp-label-desc"><?php esc_html_e( 'Redirect: opens WhatsApp in the user browser prefilled. API: runs server-to-server silently.', 'exp-form-whatsapp' ); ?></span>
								</label>
								<select id="default_method" name="default_method">
									<option value="redirect" <?php selected( $default_method, 'redirect' ); ?>><?php esc_html_e( 'Client-Side Redirect (Click to Chat)', 'exp-form-whatsapp' ); ?></option>
									<option value="api" <?php selected( $default_method, 'api' ); ?>><?php esc_html_e( 'Server-Side API / Webhook Notification', 'exp-form-whatsapp' ); ?></option>
								</select>
							</div>

							<div class="exp-form-group">
								<label for="default_number">
									<span class="exp-label-title"><?php esc_html_e( 'Default WhatsApp Number', 'exp-form-whatsapp' ); ?></span>
									<span class="exp-label-desc"><?php esc_html_e( 'Must include country code without symbols (e.g., 14155552671).', 'exp-form-whatsapp' ); ?></span>
								</label>
								<input type="text" id="default_number" name="default_number" value="<?php echo esc_attr( $default_number ); ?>" placeholder="e.g. 14155552671" class="regular-text">
							</div>

							<div class="exp-form-group">
								<label for="default_template">
									<span class="exp-label-title"><?php esc_html_e( 'Default Message Template', 'exp-form-whatsapp' ); ?></span>
									<span class="exp-label-desc"><?php esc_html_e( 'Format your custom text. Tags supported: {form_title}, {form_data}, {submission_date}, or specific form fields like {your-name}.', 'exp-form-whatsapp' ); ?></span>
								</label>
								<textarea id="default_template" name="default_template" rows="6" class="large-text"><?php echo esc_textarea( $default_template ); ?></textarea>
							</div>
						</div>
					</div>

					<!-- TAB: FORM RULES -->
					<div id="tab-forms" class="exp-tab-content">
						<div class="exp-card">
							<h2><?php esc_html_e( 'Form-Specific Overrides', 'exp-form-whatsapp' ); ?></h2>
							<p class="exp-card-desc"><?php esc_html_e( 'Customize behavior, numbers, and templates for individual forms.', 'exp-form-whatsapp' ); ?></p>

							<?php if ( empty( $installed_forms ) ) : ?>
								<div class="exp-notice exp-notice-info">
									<p><?php esc_html_e( 'No supported forms were found in your WordPress installation. Make sure Forminator, Contact Form 7, WPForms, or Gravity Forms are active.', 'exp-form-whatsapp' ); ?></p>
								</div>
							<?php else : ?>
								<div class="exp-forms-list">
									<?php foreach ( $installed_forms as $form ) : ?>
										<?php
										$prov = $form['provider'];
										$fid  = $form['id'];
										$f_opt = isset( $options['forms'][ $prov ][ $fid ] ) ? $options['forms'][ $prov ][ $fid ] : array();

										$f_status   = isset( $f_opt['status'] ) ? $f_opt['status'] : 'inherit';
										$f_method   = isset( $f_opt['method'] ) ? $f_opt['method'] : 'redirect';
										$f_number   = isset( $f_opt['number'] ) ? $f_opt['number'] : '';
										$f_template = isset( $f_opt['template'] ) ? $f_opt['template'] : '';
										?>
										<div class="exp-form-row" data-provider="<?php echo esc_attr( $prov ); ?>" data-form-id="<?php echo esc_attr( $fid ); ?>">
											<div class="exp-form-row-header">
												<div class="exp-form-info">
													<span class="exp-badge-provider <?php echo esc_attr( $prov ); ?>"><?php echo esc_html( $form['provider_label'] ); ?></span>
													<strong class="exp-form-title"><?php echo esc_html( $form['title'] ); ?></strong>
													<span class="exp-form-id">(ID: <?php echo esc_html( $fid ); ?>)</span>
												</div>
												<div class="exp-form-actions">
													<span class="exp-override-indicator <?php echo 'disabled' === $f_status ? 'disabled' : ( 'inherit' === $f_status ? 'inherit' : 'custom' ); ?>">
														<?php
														if ( 'disabled' === $f_status ) {
															esc_html_e( 'Disabled', 'exp-form-whatsapp' );
														} elseif ( 'inherit' === $f_status ) {
															esc_html_e( 'Inherit Global', 'exp-form-whatsapp' );
														} else {
															esc_html_e( 'Custom Override', 'exp-form-whatsapp' );
														}
														?>
													</span>
													<button type="button" class="exp-btn-toggle-row"><span class="dashicons dashicons-arrow-down-alt2"></span></button>
												</div>
											</div>
											<div class="exp-form-row-body">
												<div class="exp-grid-2">
													<div class="exp-form-group">
														<label><?php esc_html_e( 'Routing Status', 'exp-form-whatsapp' ); ?></label>
														<select name="forms[<?php echo esc_attr( $prov ); ?>][<?php echo esc_attr( $fid ); ?>][status]" class="exp-override-status-select">
															<option value="inherit" <?php selected( $f_status, 'inherit' ); ?>><?php esc_html_e( 'Inherit Global Settings', 'exp-form-whatsapp' ); ?></option>
															<option value="custom" <?php selected( $f_status, 'custom' ); ?>><?php esc_html_e( 'Customize WhatsApp Routing', 'exp-form-whatsapp' ); ?></option>
															<option value="disabled" <?php selected( $f_status, 'disabled' ); ?>><?php esc_html_e( 'Disable Completely', 'exp-form-whatsapp' ); ?></option>
														</select>
													</div>

													<div class="exp-form-group exp-conditional-override">
														<label><?php esc_html_e( 'Routing Method Override', 'exp-form-whatsapp' ); ?></label>
														<select name="forms[<?php echo esc_attr( $prov ); ?>][<?php echo esc_attr( $fid ); ?>][method]">
															<option value="redirect" <?php selected( $f_method, 'redirect' ); ?>><?php esc_html_e( 'Client-Side Redirect (Click to Chat)', 'exp-form-whatsapp' ); ?></option>
															<option value="api" <?php selected( $f_method, 'api' ); ?>><?php esc_html_e( 'Server-Side API / Webhook Notification', 'exp-form-whatsapp' ); ?></option>
														</select>
													</div>
												</div>

												<div class="exp-form-group exp-conditional-override">
													<label><?php esc_html_e( 'WhatsApp Number Override', 'exp-form-whatsapp' ); ?></label>
													<input type="text" name="forms[<?php echo esc_attr( $prov ); ?>][<?php echo esc_attr( $fid ); ?>][number]" value="<?php echo esc_attr( $f_number ); ?>" placeholder="<?php esc_attr_e( 'Leave empty to inherit default number', 'exp-form-whatsapp' ); ?>">
												</div>

												<div class="exp-form-group exp-conditional-override">
													<label><?php esc_html_e( 'Message Template Override', 'exp-form-whatsapp' ); ?></label>
													<textarea name="forms[<?php echo esc_attr( $prov ); ?>][<?php echo esc_attr( $fid ); ?>][template]" rows="3" placeholder="<?php esc_attr_e( 'Leave empty to inherit default template', 'exp-form-whatsapp' ); ?>"><?php echo esc_textarea( $f_template ); ?></textarea>
												</div>
											</div>
										</div>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>

							<div class="exp-card exp-card-inner exp-info-card" style="margin-top: 30px;">
								<h3><span class="dashicons dashicons-info"></span> <?php esc_html_e( 'Elementor Forms Integration', 'exp-form-whatsapp' ); ?></h3>
								<p><?php esc_html_e( 'Elementor Forms are embedded within standard Page templates and do not register as standalone post types. They are intercepted dynamically. To override an Elementor form, choose the "Server-Side API" or "Redirect" default configuration, or name your Elementor Form in the Widget panel, and it will automatically inherit your settings.', 'exp-form-whatsapp' ); ?></p>
							</div>
						</div>
					</div>

					<!-- TAB: API & WEBHOOK CONFIG -->
					<div id="tab-api" class="exp-tab-content">
						<div class="exp-card">
							<h2><?php esc_html_e( 'Server-Side Connection Setup', 'exp-form-whatsapp' ); ?></h2>
							<p class="exp-card-desc"><?php esc_html_e( 'Define credentials for background API submissions.', 'exp-form-whatsapp' ); ?></p>

							<div class="exp-form-group">
								<label for="gateway_type">
									<span class="exp-label-title"><?php esc_html_e( 'API Gateway Gateway Type', 'exp-form-whatsapp' ); ?></span>
									<span class="exp-label-desc"><?php esc_html_e( 'Select the server-side integration engine.', 'exp-form-whatsapp' ); ?></span>
								</label>
								<select id="gateway_type" name="gateway_type">
									<option value="cloud_api" <?php selected( $gateway_type, 'cloud_api' ); ?>><?php esc_html_e( 'Meta WhatsApp Cloud API (Official)', 'exp-form-whatsapp' ); ?></option>
									<option value="webhook" <?php selected( $gateway_type, 'webhook' ); ?>><?php esc_html_e( 'Custom Gateway Webhook (GET / POST)', 'exp-form-whatsapp' ); ?></option>
								</select>
							</div>

							<!-- GATEWAY SUB-SECTION: CLOUD API -->
							<div class="exp-gateway-settings" id="gateway-cloud_api">
								<h3><?php esc_html_e( 'Meta Cloud API Credentials', 'exp-form-whatsapp' ); ?></h3>
								<hr>

								<div class="exp-form-group">
									<label for="cloud_api_token">
										<span class="exp-label-title"><?php esc_html_e( 'Permanent Access Token', 'exp-form-whatsapp' ); ?></span>
									</label>
									<input type="password" id="cloud_api_token" name="cloud_api_token" value="<?php echo esc_attr( $cloud_api_token ); ?>" class="large-text">
								</div>

								<div class="exp-form-group">
									<label for="cloud_api_phone_id">
										<span class="exp-label-title"><?php esc_html_e( 'Phone Number ID', 'exp-form-whatsapp' ); ?></span>
									</label>
									<input type="text" id="cloud_api_phone_id" name="cloud_api_phone_id" value="<?php echo esc_attr( $cloud_api_phone_id ); ?>" class="regular-text">
								</div>

								<div class="exp-form-group">
									<label for="cloud_api_send_mode">
										<span class="exp-label-title"><?php esc_html_e( 'Message Format', 'exp-form-whatsapp' ); ?></span>
										<span class="exp-label-desc"><?php esc_html_e( 'Meta requires approved Template Messages to initiate chats. Text Mode only works in active 24-hr session windows.', 'exp-form-whatsapp' ); ?></span>
									</label>
									<select id="cloud_api_send_mode" name="cloud_api_send_mode">
										<option value="text" <?php selected( $cloud_api_send_mode, 'text' ); ?>><?php esc_html_e( 'Plain Text Message (Session Only)', 'exp-form-whatsapp' ); ?></option>
										<option value="template" <?php selected( $cloud_api_send_mode, 'template' ); ?>><?php esc_html_e( 'Template Message (Recommended)', 'exp-form-whatsapp' ); ?></option>
									</select>
								</div>

								<div class="exp-form-group exp-cloud-template-fields">
									<label for="cloud_api_template_name">
										<span class="exp-label-title"><?php esc_html_e( 'Approved Template Name', 'exp-form-whatsapp' ); ?></span>
										<span class="exp-label-desc"><?php esc_html_e( 'Must exactly match name in Meta Business Manager dashboard.', 'exp-form-whatsapp' ); ?></span>
									</label>
									<input type="text" id="cloud_api_template_name" name="cloud_api_template_name" value="<?php echo esc_attr( $cloud_api_template_name ); ?>" placeholder="e.g. form_submission_alert" class="regular-text">
								</div>

								<div class="exp-form-group exp-cloud-template-fields">
									<label for="cloud_api_template_lang">
										<span class="exp-label-title"><?php esc_html_e( 'Template Language Code', 'exp-form-whatsapp' ); ?></span>
									</label>
									<input type="text" id="cloud_api_template_lang" name="cloud_api_template_lang" value="<?php echo esc_attr( $cloud_api_template_lang ); ?>" placeholder="e.g. en_US" class="small-text">
								</div>
							</div>

							<!-- GATEWAY SUB-SECTION: WEBHOOK -->
							<div class="exp-gateway-settings" id="gateway-webhook">
								<h3><?php esc_html_e( 'Custom Webhook Settings', 'exp-form-whatsapp' ); ?></h3>
								<hr>

								<div class="exp-form-group">
									<label for="webhook_url">
										<span class="exp-label-title"><?php esc_html_e( 'API Webhook URL', 'exp-form-whatsapp' ); ?></span>
										<span class="exp-label-desc"><?php esc_html_e( 'Variables will be replaced dynamically in query parameters or URL paths.', 'exp-form-whatsapp' ); ?></span>
									</label>
									<input type="text" id="webhook_url" name="webhook_url" value="<?php echo esc_url( $webhook_url ); ?>" placeholder="e.g. https://api.wassenger.com/v1/messages" class="large-text">
								</div>

								<div class="exp-form-group">
									<label for="webhook_method">
										<span class="exp-label-title"><?php esc_html_e( 'HTTP Method', 'exp-form-whatsapp' ); ?></span>
									</label>
									<select id="webhook_method" name="webhook_method">
										<option value="POST" <?php selected( $webhook_method, 'POST' ); ?>>POST</option>
										<option value="GET" <?php selected( $webhook_method, 'GET' ); ?>>GET</option>
									</select>
								</div>

								<div class="exp-form-group exp-webhook-post-fields">
									<label for="webhook_format">
										<span class="exp-label-title"><?php esc_html_e( 'Payload Content Format', 'exp-form-whatsapp' ); ?></span>
									</label>
									<select id="webhook_format" name="webhook_format">
										<option value="json" <?php selected( $webhook_format, 'json' ); ?>>JSON (application/json)</option>
										<option value="form" <?php selected( $webhook_format, 'form' ); ?>>Form URL Encoded (x-www-form-urlencoded)</option>
									</select>
								</div>

								<div class="exp-form-group">
									<label for="webhook_headers">
										<span class="exp-label-title"><?php esc_html_e( 'Custom HTTP Headers', 'exp-form-whatsapp' ); ?></span>
										<span class="exp-label-desc"><?php esc_html_e( 'One per line. Format: HeaderName: HeaderValue. Supports variable replacements.', 'exp-form-whatsapp' ); ?></span>
									</label>
									<textarea id="webhook_headers" name="webhook_headers" rows="4" class="large-text" placeholder="Token: 123456&#10;Authorization: Bearer mySecretToken"><?php echo esc_textarea( $webhook_headers ); ?></textarea>
								</div>

								<div class="exp-form-group exp-webhook-post-fields">
									<label for="webhook_body">
										<span class="exp-label-title"><?php esc_html_e( 'Custom Webhook Body Payload Template', 'exp-form-whatsapp' ); ?></span>
										<span class="exp-label-desc"><?php esc_html_e( 'Define custom JSON/Form body here. Variables will be dynamically replaced. E.g. {whatsapp_number}, {message}, {form_title}, {form_provider}, {form_data}. Leave blank to post a standard key-value list.', 'exp-form-whatsapp' ); ?></span>
									</label>
									<textarea id="webhook_body" name="webhook_body" rows="6" class="large-text" placeholder='{&#10;  "phone": "{whatsapp_number}",&#10;  "message": "{message}"&#10;}'><?php echo esc_textarea( $webhook_body ); ?></textarea>
								</div>
							</div>
						</div>
					</div>

					<!-- TAB: LOGS -->
					<div id="tab-logs" class="exp-tab-content">
						<div class="exp-card">
							<div class="exp-card-header-flex">
								<div>
									<h2><?php esc_html_e( 'Submission Log Registry', 'exp-form-whatsapp' ); ?></h2>
									<p class="exp-card-desc"><?php esc_html_e( 'Monitor transmissions, statuses, and debug error states.', 'exp-form-whatsapp' ); ?></p>
								</div>
								<div>
									<button type="button" class="exp-btn-clear-logs exp-btn-danger" id="exp-clear-logs-btn">
										<span class="dashicons dashicons-trash"></span> <?php esc_html_e( 'Clear All Logs', 'exp-form-whatsapp' ); ?>
									</button>
								</div>
							</div>

							<?php if ( empty( $logs ) ) : ?>
								<div class="exp-empty-logs">
									<span class="dashicons dashicons-database"></span>
									<p><?php esc_html_e( 'No log entries found. Submissions will populate here.', 'exp-form-whatsapp' ); ?></p>
								</div>
							<?php else : ?>
								<table class="exp-logs-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Timestamp', 'exp-form-whatsapp' ); ?></th>
											<th><?php esc_html_e( 'Form Title & Provider', 'exp-form-whatsapp' ); ?></th>
											<th><?php esc_html_e( 'Method', 'exp-form-whatsapp' ); ?></th>
											<th><?php esc_html_e( 'Recipient', 'exp-form-whatsapp' ); ?></th>
											<th><?php esc_html_e( 'Status', 'exp-form-whatsapp' ); ?></th>
											<th><?php esc_html_e( 'Actions', 'exp-form-whatsapp' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $logs as $row ) : ?>
											<tr>
												<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row['time'] ) ) ); ?></td>
												<td>
													<div class="exp-log-form-name"><?php echo esc_html( $row['form_title'] ); ?></div>
													<span class="exp-badge-provider <?php echo esc_attr( $row['form_provider'] ); ?>"><?php echo esc_html( strtoupper( $row['form_provider'] ) ); ?></span>
												</td>
												<td>
													<span class="exp-badge-method <?php echo esc_attr( $row['method'] ); ?>">
														<?php echo 'redirect' === $row['method'] ? esc_html__( 'Redirect', 'exp-form-whatsapp' ) : esc_html__( 'API/Webhook', 'exp-form-whatsapp' ); ?>
													</span>
												</td>
												<td><?php echo esc_html( $row['whatsapp_number'] ); ?></td>
												<td>
													<span class="exp-status-pill <?php echo esc_attr( $row['status'] ); ?>">
														<?php
														if ( 'success' === $row['status'] ) {
															esc_html_e( 'Sent', 'exp-form-whatsapp' );
														} elseif ( 'redirected' === $row['status'] ) {
															esc_html_e( 'Redirected', 'exp-form-whatsapp' );
														} else {
															esc_html_e( 'Failed', 'exp-form-whatsapp' );
														}
														?>
													</span>
												</td>
												<td>
													<button type="button" class="exp-btn-view-log-details" data-log-id="<?php echo esc_attr( $row['id'] ); ?>">
														<span class="dashicons dashicons-visibility"></span>
													</button>
													
													<!-- HIDDEN LOG DETAILS DATA -->
													<div id="exp-log-details-data-<?php echo esc_attr( $row['id'] ); ?>" style="display:none;">
														<div class="exp-log-details-modal-content">
															<div class="exp-log-meta-grid">
																<div><strong><?php esc_html_e( 'Provider:', 'exp-form-whatsapp' ); ?></strong> <?php echo esc_html( strtoupper( $row['form_provider'] ) ); ?></div>
																<div><strong><?php esc_html_e( 'Form ID:', 'exp-form-whatsapp' ); ?></strong> <?php echo esc_html( $row['form_id'] ); ?></div>
																<div><strong><?php esc_html_e( 'Method:', 'exp-form-whatsapp' ); ?></strong> <?php echo esc_html( $row['method'] ); ?></div>
																<div><strong><?php esc_html_e( 'Recipient:', 'exp-form-whatsapp' ); ?></strong> <?php echo esc_html( $row['whatsapp_number'] ); ?></div>
																<div><strong><?php esc_html_e( 'Status:', 'exp-form-whatsapp' ); ?></strong> <?php echo esc_html( $row['status'] ); ?></div>
															</div>
															
															<?php if ( ! empty( $row['error_message'] ) ) : ?>
																<div class="exp-log-error-box">
																	<strong><?php esc_html_e( 'Error Message:', 'exp-form-whatsapp' ); ?></strong>
																	<pre><?php echo esc_html( $row['error_message'] ); ?></pre>
																</div>
															<?php endif; ?>

															<div class="exp-log-data-section">
																<h4><?php esc_html_e( 'Compiled Message Sent', 'exp-form-whatsapp' ); ?></h4>
																<pre class="exp-msg-box"><?php echo esc_html( $row['message_body'] ); ?></pre>
															</div>

															<div class="exp-log-data-section">
																<h4><?php esc_html_e( 'Submitted Form Fields JSON', 'exp-form-whatsapp' ); ?></h4>
																<pre class="exp-json-box"><code><?php
																	$decoded = json_decode( $row['form_data'], true );
																	echo esc_html( wp_json_encode( $decoded, JSON_PRETTY_PRINT ) );
																?></code></pre>
															</div>
														</div>
													</div>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>

								<!-- Paginated Navigation -->
								<?php if ( $num_pages > 1 ) : ?>
									<div class="exp-pagination">
										<?php
										echo paginate_links( array(
											'base'      => add_query_arg( 'paged', '%#%' ),
											'format'    => '',
											'prev_text' => '&laquo; ' . __( 'Prev', 'exp-form-whatsapp' ),
											'next_text' => __( 'Next', 'exp-form-whatsapp' ) . ' &raquo;',
											'total'     => $num_pages,
											'current'   => $paged,
										) );
										?>
									</div>
								<?php endif; ?>
							<?php endif; ?>
						</div>
					</div>

					<!-- Form Footer Actions -->
					<div class="exp-form-footer">
						<button type="submit" class="button button-primary button-hero exp-submit-btn">
							<span class="dashicons dashicons-saved"></span> <?php esc_html_e( 'Save Integration Rules', 'exp-form-whatsapp' ); ?>
						</button>
					</div>
				</form>
			</div>
		</div>

		<!-- MODAL POPUP FOR DETAILS -->
		<div class="exp-modal-overlay" id="exp-details-modal">
			<div class="exp-modal-card">
				<div class="exp-modal-header">
					<h3><?php esc_html_e( 'Submission Transaction Details', 'exp-form-whatsapp' ); ?></h3>
					<button type="button" class="exp-close-modal-btn">&times;</button>
				</div>
				<div class="exp-modal-body" id="exp-modal-body-content">
					<!-- Injected dynamically via JS -->
				</div>
			</div>
		</div>
		<?php
	}
}
