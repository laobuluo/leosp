<?php
/**
 * URL handler for LEOSP.
 *
 * @package LEOSP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LEOSP_URL
 */
class LEOSP_URL {

	/**
	 * Initialize hooks.
	 */
	public function init() {
		add_filter( 'wp_get_attachment_url', array( $this, 'rewrite_attachment_url' ), 10, 2 );
		add_filter( 'wp_get_attachment_image_src', array( $this, 'rewrite_attachment_image_src' ), 10, 4 );
	}

	/**
	 * Rewrite attachment URL to object storage URL.
	 *
	 * @param string $url          Original URL.
	 * @param int    $attachment_id Attachment ID.
	 * @return string
	 */
	public function rewrite_attachment_url( $url, $attachment_id ) {
		$key = get_post_meta( $attachment_id, '_leosp_key', true );
		if ( $key ) {
			return self::get_object_url( $key );
		}
		return $url;
	}

	/**
	 * Rewrite attachment image src.
	 *
	 * @param array|false  $image         Image data.
	 * @param int          $attachment_id Attachment ID.
	 * @param string|int[] $size          Size.
	 * @param bool         $icon          Whether icon.
	 * @return array|false
	 */
	public function rewrite_attachment_image_src( $image, $attachment_id, $size, $icon ) {
		if ( ! is_array( $image ) || empty( $image[0] ) ) {
			return $image;
		}
		$key  = get_post_meta( $attachment_id, '_leosp_key', true );

		if ( ! $key ) {
			return $image;
		}

		$size_key    = is_array( $size ) ? ( $size[0] . 'x' . $size[1] ) : $size;
		$key_for_size = get_post_meta( $attachment_id, '_leosp_key_' . $size_key, true );
		if ( $key_for_size ) {
			$image[0] = self::get_object_url( $key_for_size );
		} else {
			$image[0] = self::get_object_url( $key );
		}
		return $image;
	}

	/**
	 * Build object URL from key.
	 *
	 * @param string $key Object key.
	 * @return string
	 */
	public static function get_object_url( $key ) {
		$settings = LEOSP_S3::get_settings();
		$key      = ltrim( $key, '/' );

		if ( ! empty( $settings['custom_domain'] ) ) {
			$domain = rtrim( $settings['custom_domain'], '/' );
			if ( 0 !== strpos( $domain, 'http' ) ) {
				$domain = 'https://' . $domain;
			}
			return $domain . '/' . $key;
		}

		$endpoint = ! empty( $settings['endpoint'] ) ? rtrim( $settings['endpoint'], '/' ) : null;
		$bucket   = $settings['bucket'];
		$region   = $settings['region'];

		if ( ! empty( $endpoint ) ) {
			$url = $endpoint . '/' . $bucket . '/' . $key;
		} else {
			$region = 'auto' === strtolower( trim( $region ) ) ? 'us-east-1' : $region;
			$url    = 'https://' . $bucket . '.s3.' . $region . '.amazonaws.com/' . $key;
		}

		return $url;
	}
}
