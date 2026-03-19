<?php
/**
 * S3 Client wrapper for LEOSP.
 *
 * @package LEOSP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LEOSP_S3
 */
class LEOSP_S3 {

	/**
	 * Cached S3 client instance.
	 *
	 * @var \Aws\S3\S3Client|null
	 */
	private static $client = null;

	/**
	 * Last S3 error message.
	 *
	 * @var string
	 */
	private static $last_error = '';

	/**
	 * Set last S3 error.
	 *
	 * @param string $message Error message.
	 */
	private static function set_last_error( $message ) {
		self::$last_error = is_string( $message ) ? trim( $message ) : '';
	}

	/**
	 * Get last S3 error message.
	 *
	 * @return string
	 */
	public static function get_last_error() {
		return self::$last_error;
	}

	/**
	 * Get encryption key bytes for secret storage.
	 *
	 * @return string
	 */
	private static function get_encryption_key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|leosp-secret', true );
	}

	/**
	 * Get S3 client instance.
	 *
	 * @return \Aws\S3\S3Client|null
	 */
	public static function get_client() {
		self::set_last_error( '' );

		if ( null !== self::$client ) {
			return self::$client;
		}

		$settings = self::get_settings();
		if ( empty( $settings['bucket'] ) || empty( $settings['access_key'] ) || empty( $settings['secret_key'] ) ) {
			self::set_last_error( __( '对象存储配置不完整。', 'leosp' ) );
			return null;
		}

		try {
			$region = $settings['region'];
			if ( 'auto' === strtolower( trim( $region ) ) ) {
				$region = 'us-east-1';
			}

			// 阿里云 OSS、腾讯云 COS 等使用虚拟主机样式 (bucket.endpoint)，Path 样式会导致 403。
			$config = array(
				'version'     => 'latest',
				'region'      => sanitize_text_field( $region ),
				'credentials' => array(
					'key'    => $settings['access_key'],
					'secret' => self::decrypt_secret( $settings['secret_key'] ),
				),
				'use_path_style_endpoint' => false,
			);

			if ( ! empty( $settings['endpoint'] ) ) {
				$endpoint = trim( $settings['endpoint'], '/' );
				if ( ! preg_match( '#^https?://#', $endpoint ) ) {
					$endpoint = 'https://' . $endpoint;
				}
				$config['endpoint'] = $endpoint;
			}

			// 使用 WordPress 自带的 CA 证书包，解决 Windows 下 cURL error 60: SSL certificate problem.
			$cacert = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
			if ( file_exists( $cacert ) ) {
				$config['http'] = array( 'verify' => $cacert );
			}

			self::$client = new \Aws\S3\S3Client( $config );
		} catch ( Exception $e ) {
			self::set_last_error( $e->getMessage() );
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'LEOSP S3 client error: ' . $e->getMessage() );
			}
			return null;
		}

		return self::$client;
	}

	/**
	 * Get plugin settings.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'enabled'       => false,
			'no_local'      => false,
			'bucket'        => '',
			'region'        => '',
			'endpoint'      => '',
			'custom_domain' => '',
			'access_key'    => '',
			'secret_key'    => '',
			'object_prefix' => '',
			'acl'           => 'public-read',
		);
		$settings = get_option( 'leosp_settings', array() );
		$settings = wp_parse_args( $settings, $defaults );
		// SecretKey 可能只保存在独立 option 中（避免主 option 被过滤导致丢失）.
		if ( empty( $settings['secret_key'] ) ) {
			$settings['secret_key'] = get_option( 'leosp_secret_key', '' );
		}
		return $settings;
	}

	/**
	 * Encrypt secret key for storage.
	 *
	 * @param string $secret Raw secret.
	 * @return string
	 */
	public static function encrypt_secret( $secret ) {
		if ( empty( $secret ) ) {
			return '';
		}
		$key = self::get_encryption_key();
		$iv  = random_bytes( 12 );
		$tag = '';
		$enc = openssl_encrypt( $secret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $enc ) {
			return $secret;
		}
		return 'v2:' . base64_encode( $iv . $tag . $enc );
	}

	/**
	 * Decrypt secret key from storage.
	 *
	 * @param string $secret Stored secret.
	 * @return string
	 */
	public static function decrypt_secret( $secret ) {
		if ( empty( $secret ) ) {
			return '';
		}

		if ( 0 === strpos( $secret, 'v2:' ) ) {
			$decoded = base64_decode( substr( $secret, 3 ), true );
			if ( false === $decoded || strlen( $decoded ) < 28 ) {
				return '';
			}
			$iv  = substr( $decoded, 0, 12 );
			$tag = substr( $decoded, 12, 16 );
			$enc = substr( $decoded, 28 );
			$key = self::get_encryption_key();
			$dec = openssl_decrypt( $enc, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			return false !== $dec ? $dec : '';
		}

		// Legacy decryption path for older stored values.
		$decoded = base64_decode( $secret, true );
		if ( false === $decoded ) {
			return $secret; // Plain text fallback.
		}
		$key = defined( 'LOGGED_IN_KEY' ) ? LOGGED_IN_KEY : 'leosp-default-key';
		$iv  = substr( md5( $key ), 0, 16 );
		$dec = openssl_decrypt( $decoded, 'aes-128-cbc', $key, OPENSSL_RAW_DATA, $iv );
		return false !== $dec ? $dec : $secret;
	}

	/**
	 * Upload file to S3.
	 *
	 * @param string $local_path Local file path.
	 * @param string $key       Object key.
	 * @return bool
	 */
	public static function upload_file( $local_path, $key ) {
		$client = self::get_client();
		if ( ! $client ) {
			return false;
		}

		$settings = self::get_settings();
		$bucket   = $settings['bucket'];

		try {
			$params = array(
				'Bucket' => $bucket,
				'Key'    => $key,
				'Body'   => fopen( $local_path, 'rb' ),
			);

			$mime = wp_check_filetype( $local_path );
			if ( ! empty( $mime['type'] ) ) {
				$params['ContentType'] = $mime['type'];
			}

			// 不发送 ACL，公开访问由存储桶策略控制（R2、部分 COS/OSS 等不支持对象级 ACL）。
			$client->putObject( $params );
			if ( is_resource( $params['Body'] ) ) {
				fclose( $params['Body'] );
			}
			return true;
		} catch ( Exception $e ) {
			self::set_last_error( $e->getMessage() );
			if ( is_resource( $params['Body'] ?? null ) ) {
				fclose( $params['Body'] );
			}
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'LEOSP upload error: ' . $e->getMessage() );
			}
			return false;
		}
	}

	/**
	 * Delete object from S3.
	 *
	 * @param string $key Object key.
	 * @return bool
	 */
	public static function delete_object( $key ) {
		$client = self::get_client();
		if ( ! $client ) {
			return false;
		}

		$settings = self::get_settings();
		$bucket   = $settings['bucket'];

		try {
			$client->deleteObject( array(
				'Bucket' => $bucket,
				'Key'    => $key,
			) );
			return true;
		} catch ( Exception $e ) {
			self::set_last_error( $e->getMessage() );
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'LEOSP delete error: ' . $e->getMessage() );
			}
			return false;
		}
	}

	/**
	 * Test connection (list bucket).
	 *
	 * @return array{ success: bool, message: string }
	 */
	public static function test_connection() {
		$client = self::get_client();
		if ( ! $client ) {
			return array(
				'success' => false,
				'message' => __( '无法初始化 S3 客户端，请检查 AccessKey、SecretKey、Bucket、Region 等配置。', 'leosp' ),
			);
		}

		$settings = self::get_settings();
		$bucket   = $settings['bucket'];

		try {
			$client->headBucket( array( 'Bucket' => $bucket ) );
			return array(
				'success' => true,
				'message' => __( '连接成功！', 'leosp' ),
			);
		} catch ( Exception $e ) {
			return array(
				'success' => false,
				'message' => $e->getMessage(),
			);
		}
	}

	/**
	 * Reset cached client (e.g. after settings change).
	 */
	public static function reset_client() {
		self::$client = null;
	}
}
