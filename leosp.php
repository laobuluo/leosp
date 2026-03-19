<?php
/**
 * Plugin Name: LEOSP - 通用WordPress对象存储
 * Plugin URI:  https://www.laojiang.me/7329.html
 * Description: 基于 AWS SDK 的通用 S3 兼容对象存储插件，支持图片和附件分离存储。适用于 AWS S3、腾讯云 COS、阿里云 OSS、七牛云、Cloudflare R2 等。
 * Version:     1.0.0
 * Author:      老蒋和他的伙伴们
 * Author URI:  https://www.laojiang.me/
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: leosp
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.1
 *
 * @package LEOSP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LEOSP_VERSION', '1.0.0' );
define( 'LEOSP_PLUGIN_FILE', __FILE__ );
define( 'LEOSP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LEOSP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LEOSP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// PHP 版本检查：本插件仅支持 PHP 8.1+（避免在低版本上产生语法/依赖错误）。
if ( ! defined( 'PHP_VERSION_ID' ) || PHP_VERSION_ID < 80100 ) {
	add_action( 'admin_notices', function () {
		echo '<div class="notice notice-error"><p>';
		printf(
			/* translators: %s: current PHP version */
			esc_html__( 'LEOSP: 需要 PHP 8.1+，当前为 %s。请升级 PHP 后再启用该插件。', 'leosp' ),
			'<code>' . esc_html( PHP_VERSION ) . '</code>'
		);
		echo '</p></div>';
	} );
	return;
}

// Load AWS SDK（仅使用插件内置 aws-sdk 目录的 SDK + 依赖，不引导外部下载/安装）。
$leosp_autoload = LEOSP_PLUGIN_DIR . 'aws-sdk/vendor/autoload.php';
if ( file_exists( $leosp_autoload ) ) {
	require_once $leosp_autoload;
} else {
	add_action( 'admin_notices', function () {
		echo '<div class="notice notice-error"><p>';
		esc_html_e( 'LEOSP: 插件依赖缺失。请使用已打包完整依赖（aws-sdk/vendor）的安装包。', 'leosp' );
		echo '</p></div>';
	} );
	return;
}

// Load plugin classes.
require_once LEOSP_PLUGIN_DIR . 'includes/class-leosp-s3.php';
require_once LEOSP_PLUGIN_DIR . 'includes/class-leosp-upload.php';
require_once LEOSP_PLUGIN_DIR . 'includes/class-leosp-url.php';
require_once LEOSP_PLUGIN_DIR . 'includes/class-leosp-admin.php';

/**
 * Load plugin textdomain.
 */
function leosp_load_textdomain() {
	load_plugin_textdomain( 'leosp', false, dirname( LEOSP_PLUGIN_BASENAME ) . '/languages' );
}
add_action( 'plugins_loaded', 'leosp_load_textdomain', 5 );

/**
 * Initialize plugin.
 */
function leosp_init() {
	$upload = new LEOSP_Upload();
	$upload->init();

	$url = new LEOSP_URL();
	$url->init();

	if ( is_admin() ) {
		$admin = new LEOSP_Admin();
		$admin->init();
	}
}
add_action( 'plugins_loaded', 'leosp_init' );

/**
 * Activation hook.
 */
function leosp_activate() {
	$defaults = array(
		'enabled'        => false,
		'no_local'       => false,
		'bucket'         => '',
		'region'         => '',
		'endpoint'       => '',
		'custom_domain'  => '',
		'access_key'     => '',
		'secret_key'     => '',
		'object_prefix'  => '',
		'acl'            => 'public-read',
	);
	if ( ! get_option( 'leosp_settings' ) ) {
		add_option( 'leosp_settings', $defaults );
	}
}
register_activation_hook( __FILE__, 'leosp_activate' );
