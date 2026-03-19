<?php
/**
 * Upload handler for LEOSP.
 *
 * @package LEOSP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LEOSP_Upload
 */
class LEOSP_Upload {

	/**
	 * Maximum retry times for async size upload.
	 */
	private const MAX_RETRIES = 3;

	/**
	 * Delete local file safely under uploads directory only.
	 *
	 * @param string $file_path Local file path.
	 * @return bool
	 */
	private function maybe_delete_local_file( $file_path ) {
		if ( empty( $file_path ) || ! file_exists( $file_path ) ) {
			return false;
		}

		$upload_dir = wp_upload_dir();
		$basedir    = isset( $upload_dir['basedir'] ) ? realpath( $upload_dir['basedir'] ) : false;
		$real_file  = realpath( $file_path );
		if ( false === $basedir || false === $real_file ) {
			return false;
		}

		$basedir   = wp_normalize_path( $basedir );
		$real_file = wp_normalize_path( $real_file );
		$prefix    = trailingslashit( $basedir );

		if ( 0 !== strpos( $real_file, $prefix ) ) {
			return false;
		}

		wp_delete_file( $real_file );
		return ! file_exists( $real_file );
	}

	/**
	 * Store plugin error logs for admin troubleshooting.
	 *
	 * @param string $code    Short error code.
	 * @param string $message Human-readable message.
	 * @param array  $context Extra context.
	 */
	private function log_error( $code, $message, $context = array() ) {
		$logs = get_option( 'leosp_error_logs', array() );
		if ( ! is_array( $logs ) ) {
			$logs = array();
		}
		$logs[] = array(
			'time'    => current_time( 'mysql' ),
			'code'    => sanitize_key( (string) $code ),
			'message' => sanitize_text_field( (string) $message ),
			'context' => array_map( 'sanitize_text_field', is_array( $context ) ? $context : array() ),
		);
		if ( count( $logs ) > 50 ) {
			$logs = array_slice( $logs, -50 );
		}
		update_option( 'leosp_error_logs', $logs, false );
	}

	/**
	 * Initialize hooks.
	 */
	public function init() {
		add_filter( 'wp_handle_upload', array( $this, 'handle_upload' ), 10, 2 );
		add_filter( 'wp_handle_sideload', array( $this, 'handle_sideload' ), 10, 2 );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'generate_attachment_metadata' ), 10, 2 );
		add_action( 'delete_attachment', array( $this, 'delete_attachment' ), 10, 1 );
		add_action( 'leosp_upload_attachment_sizes', array( $this, 'cron_upload_attachment_sizes' ), 10, 1 );
	}

	/**
	 * Check if plugin is enabled.
	 *
	 * @return bool
	 */
	private function is_enabled() {
		$settings = LEOSP_S3::get_settings();
		return ! empty( $settings['enabled'] );
	}

	/**
	 * Check if no local save.
	 *
	 * @return bool
	 */
	private function no_local() {
		$settings = LEOSP_S3::get_settings();
		return ! empty( $settings['no_local'] );
	}

	/**
	 * Build object key from file path.
	 *
	 * @param string $file_path Local file path.
	 * @return string
	 */
	private function build_object_key( $file_path ) {
		$upload_dir = wp_upload_dir();
		$base       = $upload_dir['basedir'];
		$key        = str_replace( $base, '', $file_path );
		$key        = str_replace( '\\', '/', $key );
		$key        = ltrim( $key, '/' );

		$settings = LEOSP_S3::get_settings();
		if ( ! empty( $settings['object_prefix'] ) ) {
			$prefix = rtrim( $settings['object_prefix'], '/' );
			$key    = $prefix . '/' . $key;
		}
		return $key;
	}

	/**
	 * Handle main upload.
	 *
	 * @param array $file    File array from wp_handle_upload.
	 * @param array $overrides Overrides.
	 * @return array
	 */
	public function handle_upload( $file, $overrides ) {
		if ( ! $this->is_enabled() || empty( $file['file'] ) || ! file_exists( $file['file'] ) ) {
			return $file;
		}

		$key = $this->build_object_key( $file['file'] );
		$ok  = LEOSP_S3::upload_file( $file['file'], $key );

		if ( ! $ok ) {
			$reason = LEOSP_S3::get_last_error();
			$this->log_error(
				'upload_original_failed',
				$reason ? $reason : __( '上传原图失败。', 'leosp' ),
				array(
					'file' => (string) $file['file'],
					'key'  => (string) $key,
				)
			);
			$file['error'] = __( 'LEOSP: 上传到对象存储失败，请检查对象存储配置并稍后重试。', 'leosp' );
			return $file;
		}

		$file['url'] = LEOSP_URL::get_object_url( $key );

		// Store key in transient for wp_generate_attachment_metadata to pick up.
		set_transient( 'leosp_key_' . md5( $file['file'] ), $key, 60 );

		// File is deleted in generate_attachment_metadata after thumbnails are processed.
		return $file;
	}

	/**
	 * Handle sideload (theme/plugin install).
	 *
	 * @param array $file      File array.
	 * @param array $overrides Overrides.
	 * @return array
	 */
	public function handle_sideload( $file, $overrides ) {
		return $this->handle_upload( $file, $overrides );
	}

	/**
	 * Process attachment metadata - upload thumbnails and save _leosp_key.
	 *
	 * @param array $metadata      Metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return array
	 */
	public function generate_attachment_metadata( $metadata, $attachment_id ) {
		if ( ! $this->is_enabled() ) {
			return $metadata;
		}

		$file_path = get_attached_file( $attachment_id );
		if ( ! $file_path ) {
			return $metadata;
		}

		// Get key from transient (set by handle_upload) or build from path.
		$key = get_transient( 'leosp_key_' . md5( $file_path ) );
		if ( ! $key ) {
			$key = $this->build_object_key( $file_path );
		} else {
			delete_transient( 'leosp_key_' . md5( $file_path ) );
		}
		update_post_meta( $attachment_id, '_leosp_key', $key );

		// Upload thumbnails asynchronously to avoid blocking upload request.
		if ( ! wp_next_scheduled( 'leosp_upload_attachment_sizes', array( (int) $attachment_id ) ) ) {
			wp_schedule_single_event( time() + 5, 'leosp_upload_attachment_sizes', array( (int) $attachment_id ) );
		}

		return $metadata;
	}

	/**
	 * Cron: Upload attachment sizes and optionally cleanup local files.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public function cron_upload_attachment_sizes( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 || ! $this->is_enabled() ) {
			return;
		}

		$retry_count = (int) get_post_meta( $attachment_id, '_leosp_sizes_retry_count', true );

		$file_path = get_attached_file( $attachment_id );
		if ( ! $file_path || ! file_exists( $file_path ) ) {
			$this->log_error(
				'async_original_missing',
				__( '异步任务执行时找不到原图文件。', 'leosp' ),
				array( 'attachment_id' => (string) $attachment_id )
			);
			return;
		}

		$metadata = wp_get_attachment_metadata( $attachment_id );
		if ( empty( $metadata ) || empty( $metadata['sizes'] ) || ! is_array( $metadata['sizes'] ) ) {
			if ( $this->no_local() ) {
				$this->maybe_delete_local_file( $file_path );
			}
			return;
		}

		$base_dir = dirname( $file_path );
		$has_failure = false;
		foreach ( $metadata['sizes'] as $size_name => $size_data ) {
			if ( empty( $size_data['file'] ) ) {
				continue;
			}

			$meta_key = '_leosp_key_' . $size_name;
			if ( get_post_meta( $attachment_id, $meta_key, true ) ) {
				continue;
			}

			$thumb_path = $base_dir . '/' . $size_data['file'];
			if ( ! file_exists( $thumb_path ) ) {
				continue;
			}

			$thumb_key = $this->build_object_key( $thumb_path );
			$ok        = LEOSP_S3::upload_file( $thumb_path, $thumb_key );
			if ( $ok ) {
				update_post_meta( $attachment_id, $meta_key, $thumb_key );
				if ( $this->no_local() ) {
					$this->maybe_delete_local_file( $thumb_path );
				}
			} else {
				$has_failure = true;
				$this->log_error(
					'upload_size_failed',
					LEOSP_S3::get_last_error() ? LEOSP_S3::get_last_error() : __( '缩略图上传失败。', 'leosp' ),
					array(
						'attachment_id' => (string) $attachment_id,
						'size'          => (string) $size_name,
						'file'          => (string) $thumb_path,
					)
				);
			}
		}

		if ( $has_failure ) {
			if ( $retry_count < self::MAX_RETRIES ) {
				$retry_count++;
				update_post_meta( $attachment_id, '_leosp_sizes_retry_count', $retry_count );
				$delay = min( 300, 15 * $retry_count );
				if ( ! wp_next_scheduled( 'leosp_upload_attachment_sizes', array( (int) $attachment_id ) ) ) {
					wp_schedule_single_event( time() + $delay, 'leosp_upload_attachment_sizes', array( (int) $attachment_id ) );
				}
			} else {
				$this->log_error(
					'upload_size_retry_exhausted',
					__( '缩略图异步上传已达到最大重试次数。', 'leosp' ),
					array( 'attachment_id' => (string) $attachment_id )
				);
			}
			return;
		}

		delete_post_meta( $attachment_id, '_leosp_sizes_retry_count' );

		if ( $this->no_local() ) {
			$this->maybe_delete_local_file( $file_path );
		}
	}

	/**
	 * Delete object from S3 when attachment is deleted.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public function delete_attachment( $attachment_id ) {
		$key = get_post_meta( $attachment_id, '_leosp_key', true );
		if ( $key ) {
			LEOSP_S3::delete_object( $key );
		}

		$metadata = wp_get_attachment_metadata( $attachment_id );
		if ( ! empty( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_name => $size_data ) {
				$size_key = get_post_meta( $attachment_id, '_leosp_key_' . $size_name, true );
				if ( $size_key ) {
					LEOSP_S3::delete_object( $size_key );
				}
			}
		}
	}
}
