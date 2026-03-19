<?php
/**
 * LEOSP Uninstall
 *
 * @package LEOSP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'leosp_settings' );
delete_option( 'leosp_secret_key' );
