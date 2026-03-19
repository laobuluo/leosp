<?php
/**
 * Admin handler for LEOSP.
 *
 * @package LEOSP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LEOSP_Admin
 */
class LEOSP_Admin {

	/**
	 * Initialize admin hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_leosp_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_leosp_clear_logs', array( $this, 'ajax_clear_logs' ) );
		add_action( 'wp_ajax_leosp_retry_attachment', array( $this, 'ajax_retry_attachment' ) );
	}

	/**
	 * Add settings menu.
	 */
	public function add_menu() {
		add_options_page(
			__( 'LEOSP 对象存储', 'leosp' ),
			__( 'LEOSP 对象存储', 'leosp' ),
			'manage_options',
			'leosp',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings.
	 */
	public function register_settings() {
		register_setting(
			'leosp_settings',
			'leosp_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}

		$output = array();
		$output['enabled']       = ! empty( $input['enabled'] );
		$output['no_local']      = ! empty( $input['no_local'] );
		$output['bucket']        = sanitize_text_field( $input['bucket'] ?? '' );
		$output['region']        = sanitize_text_field( $input['region'] ?? '' );
		$output['endpoint']      = isset( $input['endpoint'] ) ? esc_url_raw( trim( $input['endpoint'], '/' ) ) : '';
		$output['custom_domain'] = isset( $input['custom_domain'] ) ? esc_url_raw( trim( $input['custom_domain'], '/' ) ) : '';
		$output['access_key']    = sanitize_text_field( $input['access_key'] ?? '' );
		$output['object_prefix'] = sanitize_text_field( $input['object_prefix'] ?? '' );
		$output['acl']           = 'public-read'; // 固定公开读，不提供 ACL 选项。

		// Secret key: 从 $input 或直接从 $_POST 读取（避免被 WP/主机过滤掉），并单独持久化到独立 option 确保能保存.
		$current    = get_option( 'leosp_settings', array() );
		$raw_secret = isset( $input['secret_key'] ) ? wp_unslash( $input['secret_key'] ) : '';
		if ( '' === trim( (string) $raw_secret ) && isset( $_POST['leosp_settings']['secret_key'] ) && (string) $_POST['leosp_settings']['secret_key'] !== '' ) {
			$raw_secret = wp_unslash( $_POST['leosp_settings']['secret_key'] );
		}
		$raw_secret = is_string( $raw_secret ) ? trim( $raw_secret ) : '';

		if ( '' !== $raw_secret ) {
			$encrypted = LEOSP_S3::encrypt_secret( $raw_secret );
			$output['secret_key'] = $encrypted;
			update_option( 'leosp_secret_key', $encrypted, false );
		} else {
			$saved_secret = get_option( 'leosp_secret_key', '' );
			$output['secret_key'] = isset( $current['secret_key'] ) && $current['secret_key'] !== '' ? $current['secret_key'] : $saved_secret;
		}

		LEOSP_S3::reset_client();
		return $output;
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'settings_page_leosp' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'leosp-admin', LEOSP_PLUGIN_URL . 'assets/css/admin.css', array(), LEOSP_VERSION );
		wp_enqueue_script( 'leosp-admin', LEOSP_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), LEOSP_VERSION, true );
		wp_localize_script( 'leosp-admin', 'leospAdmin', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'leosp_test_connection' ),
			'i18n'    => array(
				'testing'       => __( '测试中...', 'leosp' ),
				'test_connection' => __( '测试连接', 'leosp' ),
				'success'       => __( '连接成功！', 'leosp' ),
				'failed'        => __( '连接失败', 'leosp' ),
				'request_failed' => __( '请求失败，请检查配置是否已保存。', 'leosp' ),
				'clearing'      => __( '清理中...', 'leosp' ),
				'clear_logs'    => __( '清空日志', 'leosp' ),
				'logs_cleared'  => __( '日志已清空。', 'leosp' ),
				'retrying'      => __( '重试中...', 'leosp' ),
				'retry'         => __( '重试上传', 'leosp' ),
				'retry_ok'      => __( '已提交重试任务。', 'leosp' ),
				'confirm_clear' => __( '确认清空所有错误日志？', 'leosp' ),
			),
		) );
	}

	/**
	 * AJAX: Test connection.
	 */
	public function ajax_test_connection() {
		check_ajax_referer( 'leosp_test_connection', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( '无权限。', 'leosp' ) ) );
		}

		// Use form values if passed (test before save).
		$form_bucket   = isset( $_POST['bucket'] ) ? sanitize_text_field( wp_unslash( $_POST['bucket'] ) ) : '';
		$form_region   = isset( $_POST['region'] ) ? sanitize_text_field( wp_unslash( $_POST['region'] ) ) : '';
		$form_endpoint = isset( $_POST['endpoint'] ) ? esc_url_raw( trim( wp_unslash( $_POST['endpoint'] ), '/' ) ) : '';
		$form_access   = isset( $_POST['access_key'] ) ? sanitize_text_field( wp_unslash( $_POST['access_key'] ) ) : '';
		$form_secret   = isset( $_POST['secret_key'] ) ? sanitize_text_field( wp_unslash( $_POST['secret_key'] ) ) : '';

		$saved = get_option( 'leosp_settings', array() );
		$saved_secret = get_option( 'leosp_secret_key', '' );
		$filter_cb = null;
		if ( $form_bucket || $form_access ) {
			$filter_cb = function ( $value ) use ( $form_bucket, $form_region, $form_endpoint, $form_access, $form_secret, $saved, $saved_secret ) {
				$s = is_array( $saved ) ? $saved : array();
				if ( $form_bucket ) { $s['bucket'] = $form_bucket; }
				if ( $form_region ) { $s['region'] = $form_region; }
				if ( '' !== $form_endpoint ) { $s['endpoint'] = $form_endpoint; }
				if ( $form_access ) { $s['access_key'] = $form_access; }
				if ( $form_secret ) {
					$s['secret_key'] = LEOSP_S3::encrypt_secret( $form_secret );
				} else {
					$s['secret_key'] = ! empty( $saved['secret_key'] ) ? $saved['secret_key'] : $saved_secret;
				}
				return $s;
			};
			add_filter( 'option_leosp_settings', $filter_cb );
			LEOSP_S3::reset_client();
		}

		$result = LEOSP_S3::test_connection();

		if ( $filter_cb ) {
			remove_filter( 'option_leosp_settings', $filter_cb );
			LEOSP_S3::reset_client();
		}
		if ( $result['success'] ) {
			wp_send_json_success( array( 'message' => $result['message'] ) );
		} else {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}
	}

	/**
	 * AJAX: Clear plugin error logs.
	 */
	public function ajax_clear_logs() {
		check_ajax_referer( 'leosp_test_connection', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( '无权限。', 'leosp' ) ) );
		}

		update_option( 'leosp_error_logs', array(), false );
		wp_send_json_success( array( 'message' => __( '日志已清空。', 'leosp' ) ) );
	}

	/**
	 * AJAX: Retry async upload for one attachment.
	 */
	public function ajax_retry_attachment() {
		check_ajax_referer( 'leosp_test_connection', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( '无权限。', 'leosp' ) ) );
		}

		$attachment_id = isset( $_POST['attachment_id'] ) ? (int) $_POST['attachment_id'] : 0;
		if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => __( '无效的附件 ID。', 'leosp' ) ) );
		}

		delete_post_meta( $attachment_id, '_leosp_sizes_retry_count' );
		if ( ! wp_next_scheduled( 'leosp_upload_attachment_sizes', array( $attachment_id ) ) ) {
			wp_schedule_single_event( time() + 5, 'leosp_upload_attachment_sizes', array( $attachment_id ) );
		}

		wp_send_json_success( array( 'message' => __( '已提交重试任务。', 'leosp' ) ) );
	}

	/**
	 * Render settings page.
	 */
	public function render_settings_page() {
		require LEOSP_PLUGIN_DIR . 'admin/settings.php';
	}
}
