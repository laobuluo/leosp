<?php
/**
 * LEOSP Settings Page
 *
 * @package LEOSP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings = LEOSP_S3::get_settings();
$error_logs = get_option( 'leosp_error_logs', array() );
if ( ! is_array( $error_logs ) ) {
	$error_logs = array();
}
$error_logs = array_reverse( array_slice( $error_logs, -10 ) );
?>
<div class="wrap leosp-settings">
	<h1><?php esc_html_e( 'LEOSP 对象存储设置', 'leosp' ); ?></h1>
   <p>通用对象存储插件，支持AWS S3、腾讯云COS、阿里云OSS、七牛云、Cloudflare R2等。<a href="https://www.laojiang.me/7329.html">插件详情</a> ，公众号：老蒋朋友圈。</p>
	<?php if ( isset( $_GET['settings-updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( '设置已保存。', 'leosp' ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="options.php" id="leosp-settings-form">
		<?php settings_fields( 'leosp_settings' ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( '启动关闭静态分离', 'leosp' ); ?></th>
				<td>
					<label class="leosp-toggle">
						<input type="checkbox" name="leosp_settings[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> />
						<span class="leosp-toggle-slider"></span>
					</label>
					<p class="description"><?php esc_html_e( '图片静态文件上传和云主机分离存储', 'leosp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( '不在本地保存', 'leosp' ); ?></th>
				<td>
					<label class="leosp-toggle">
						<input type="checkbox" name="leosp_settings[no_local]" value="1" <?php checked( ! empty( $settings['no_local'] ) ); ?> />
						<span class="leosp-toggle-slider leosp-toggle-off"></span>
					</label>
					<p class="description"><?php esc_html_e( '禁止文件保存本地，不保存本地，减少服务器占用资源', 'leosp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="leosp-bucket"><?php esc_html_e( '空间名称 (Bucket)', 'leosp' ); ?></label></th>
				<td>
					<input type="text" id="leosp-bucket" name="leosp_settings[bucket]" value="<?php echo esc_attr( $settings['bucket'] ); ?>" class="regular-text" />
					<p class="description"><?php esc_html_e( '需要用户提前在对应对象存储服务商创建存储桶。', 'leosp' ); ?> <span class="required"><?php esc_html_e( '这是必填栏。', 'leosp' ); ?></span></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="leosp-region"><?php esc_html_e( '所属地域 (Region)', 'leosp' ); ?></label></th>
				<td>
					<input type="text" id="leosp-region" name="leosp_settings[region]" value="<?php echo esc_attr( $settings['region'] ); ?>" class="regular-text" placeholder="ap-shanghai" />
					<p class="description"><?php esc_html_e( '存储桶所属地区，示范: ap-shanghai，七牛云、CloudFlare R2 填 auto。【不能填写中文】', 'leosp' ); ?> <span class="required"><?php esc_html_e( '这是必填栏。', 'leosp' ); ?></span></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="leosp-endpoint"><?php esc_html_e( 'EndPoint', 'leosp' ); ?></label></th>
				<td>
					<input type="url" id="leosp-endpoint" name="leosp_settings[endpoint]" value="<?php echo esc_attr( $settings['endpoint'] ); ?>" class="regular-text" placeholder="https://s3.example.com" />
					<p class="description"><?php esc_html_e( '输入 EndPoint 地址，比如: http(s)://{EndPoint}，不要用"/"结尾。', 'leosp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="leosp-custom-domain"><?php esc_html_e( '自定义域名', 'leosp' ); ?></label></th>
				<td>
					<input type="url" id="leosp-custom-domain" name="leosp_settings[custom_domain]" value="<?php echo esc_attr( $settings['custom_domain'] ); ?>" class="regular-text" placeholder="https://cdn.example.com" />
					<p class="description"><?php esc_html_e( '填写静态文件 URL，官方提供的免费 URL 或者自定义的域名，不要用"/"结尾。', 'leosp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="leosp-access-key"><?php esc_html_e( 'AccessKey', 'leosp' ); ?></label></th>
				<td>
					<input type="text" id="leosp-access-key" name="leosp_settings[access_key]" value="<?php echo esc_attr( $settings['access_key'] ); ?>" class="regular-text" autocomplete="off" />
					<p class="description"><span class="required"><?php esc_html_e( '这是必填栏。', 'leosp' ); ?></span></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="leosp-secret-key"><?php esc_html_e( 'SecretKey', 'leosp' ); ?></label></th>
				<td>
					<input type="password" id="leosp-secret-key" name="leosp_settings[secret_key]" value="" class="regular-text" autocomplete="new-password" placeholder="<?php esc_attr_e( '已配置则留空，输入新值可覆盖', 'leosp' ); ?>" />
					<p class="description"><?php esc_html_e( '对应对象存储服务商的 AccessKey/SecretKey 密钥信息。若已配置可留空不改。', 'leosp' ); ?> <span class="required"><?php esc_html_e( '这是必填栏。', 'leosp' ); ?></span></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="leosp-object-prefix"><?php esc_html_e( '对象路径前缀', 'leosp' ); ?></label></th>
				<td>
					<input type="text" id="leosp-object-prefix" name="leosp_settings[object_prefix]" value="<?php echo esc_attr( $settings['object_prefix'] ); ?>" class="regular-text" placeholder="wp-uploads" />
					<p class="description"><?php esc_html_e( '可选。存储桶内路径前缀，如 wp-uploads，便于多站分类。', 'leosp' ); ?></p>
				</td>
			</tr>
		</table>

		<p class="submit">
			<?php submit_button( __( '保存设置', 'leosp' ), 'primary', 'submit', false ); ?>
			<button type="button" id="leosp-test-connection" class="button button-secondary"><?php esc_html_e( '测试连接', 'leosp' ); ?></button>
			<span id="leosp-test-result" class="leosp-test-result"></span>
		</p>
	</form>

	<hr />
	<h2><?php esc_html_e( '最近错误日志', 'leosp' ); ?></h2>
	<p>
		<button type="button" id="leosp-clear-logs" class="button"><?php esc_html_e( '清空日志', 'leosp' ); ?></button>
		<span id="leosp-log-action-result" class="leosp-test-result"></span>
	</p>
	<p>
		<label for="leosp-retry-attachment-id"><strong><?php esc_html_e( '手动重试附件ID', 'leosp' ); ?></strong></label>
		<input type="number" id="leosp-retry-attachment-id" min="1" step="1" placeholder="123" style="width: 120px;" />
		<button type="button" id="leosp-retry-attachment" class="button"><?php esc_html_e( '重试上传', 'leosp' ); ?></button>
	</p>
	<?php if ( empty( $error_logs ) ) : ?>
		<p><?php esc_html_e( '暂无错误日志。', 'leosp' ); ?></p>
	<?php else : ?>
		<table class="widefat striped" style="max-width: 1100px;">
			<thead>
				<tr>
					<th><?php esc_html_e( '时间', 'leosp' ); ?></th>
					<th><?php esc_html_e( '代码', 'leosp' ); ?></th>
					<th><?php esc_html_e( '信息', 'leosp' ); ?></th>
					<th><?php esc_html_e( '上下文', 'leosp' ); ?></th>
					<th><?php esc_html_e( '操作', 'leosp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $error_logs as $log ) : ?>
					<?php $attachment_id = isset( $log['context']['attachment_id'] ) ? (int) $log['context']['attachment_id'] : 0; ?>
					<tr>
						<td><?php echo esc_html( $log['time'] ?? '' ); ?></td>
						<td><code><?php echo esc_html( $log['code'] ?? '' ); ?></code></td>
						<td><?php echo esc_html( $log['message'] ?? '' ); ?></td>
						<td><code><?php echo esc_html( wp_json_encode( $log['context'] ?? array(), JSON_UNESCAPED_UNICODE ) ); ?></code></td>
						<td>
							<?php if ( $attachment_id > 0 ) : ?>
								<button type="button" class="button button-small leosp-retry-from-log" data-attachment-id="<?php echo esc_attr( $attachment_id ); ?>"><?php esc_html_e( '重试上传', 'leosp' ); ?></button>
							<?php else : ?>
								<span>-</span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
