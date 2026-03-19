# WordPress 对象存储插件 (LEOSP) 设计文档

基于 AWS SDK for PHP 的通用 S3 兼容对象存储插件，适用于 AWS S3、腾讯云 COS、阿里云 OSS、七牛云、Cloudflare R2 等 S3 兼容接口。

---

## 一、设置表单设计

### 1.1 表单字段（基于 UI 设计稿）

| 字段 Key | 中文标签 | 类型 | 必填 | 默认值 | 说明 |
|----------|----------|------|------|--------|------|
| `enabled` | 启动/关闭静态分离 | 开关 | - | 关闭 | 核心总开关，控制是否将图片/附件上传到对象存储 |
| `no_local` | 不在本地保存 | 开关 | - | 关闭 | 开启时禁止本地落盘，仅存对象存储，节省服务器空间 |
| `bucket` | 空间名称 (Bucket) | 文本 | ✓ | - | 对象存储桶名称，需事先创建 |
| `region` | 所属地域 (Region) | 文本 | ✓ | - | 如 `ap-shanghai`，七牛/R2 填 `auto`，不能填中文 |
| `endpoint` | EndPoint | 文本 | - | - | 自定义端点，如 `https://s3.example.com`，不以 `/` 结尾 |
| `custom_domain` | 自定义域名 | 文本 | - | - | 静态文件 URL 域名（CDN/自定义），不以 `/` 结尾 |
| `access_key` | AccessKey | 文本 | ✓ | - | 对象存储 AccessKey |
| `secret_key` | SecretKey | 文本 | ✓ | - | 密钥，建议使用 password 类型输入并加密存储 |

### 1.2 验证规则

- **bucket**: 必填，`sanitize_text_field`
- **region**: 必填，`sanitize_text_field`，禁止中文
- **endpoint**: 可选，URL 格式，不以 `/` 结尾
- **custom_domain**: 可选，URL 格式，不以 `/` 结尾
- **access_key / secret_key**: 必填（`enabled` 时）

### 1.3 安全处理

- 表单提交使用 `wp_nonce_field` + `check_admin_referer`
- 所有输入 `sanitize_*`  sanitize
- **SecretKey** 建议：
  - 存储前使用 WordPress `wp_salt()` 或 `SECURE_AUTH_KEY` 加密
  - 或支持在 `wp-config.php` 中通过常量覆盖（更安全）
- SecretKey 输入框使用 `type="password"`

---

## 二、上传逻辑设计

### 2.1 流程概览

```
WordPress 上传请求
       ↓
 wp_handle_upload (filter)
       ↓
 检查 enabled 是否开启
       ↓ 是
 初始化 S3Client (AWS SDK)
       ↓
 PutObject 到对象存储
       ↓
 根据 no_local 决定是否保留本地文件
       ↓
 修改 attachment 元数据中的 URL 为对象存储地址
       ↓
 返回 WordPress 标准 upload 结果
```

### 2.2 核心 WordPress Hooks

| Hook | 优先级 | 用途 |
|------|--------|------|
| `wp_handle_upload` | 10 | 拦截上传，将文件上传到对象存储 |
| `wp_handle_sideload` | 10 | 处理侧边加载（主题/插件安装等） |
| `wp_generate_attachment_metadata` | 10 | 处理图片附件生成的多种尺寸，一并上传到对象存储 |
| `wp_update_attachment_metadata` | 10 | 确保 metadata 中的 URL 指向对象存储 |
| `wp_get_attachment_url` | 10 | 将附件 URL 重写为自定义域名/CDN 地址 |
| `wp_get_attachment_image_src` | 10 | 确保图片 src 使用对象存储 URL |
| `delete_attachment` | 10 | 删除附件时从对象存储删除对应文件 |
| `admin_init` | 10 | 注册设置页面、保存逻辑 |

### 2.3 S3Client 初始化参数（适配多云）

```php
$config = [
    'version'     => 'latest',
    'region'      => $region === 'auto' ? 'us-east-1' : $region,  // 七牛/R2 用 auto 时映射
    'endpoint'    => $endpoint ?: null,
    'credentials' => [
        'key'    => $access_key,
        'secret' => $secret_key,
    ],
    'use_path_style_endpoint' => ! empty( $endpoint ),  // 非 AWS 官方通常需要
];
```

**常见服务商参考：**

| 服务商 | Region | Endpoint 示例 |
|--------|--------|---------------|
| AWS S3 | ap-northeast-1 等 | 可留空，SDK 自动 |
| 腾讯云 COS | ap-shanghai | https://cos.ap-shanghai.myqcloud.com |
| 阿里云 OSS | oss-cn-hangzhou | https://oss-cn-hangzhou.aliyuncs.com |
| 七牛云 | auto | https://s3-cn-east-1.qiniucs.com |
| Cloudflare R2 | auto | https://{account_id}.r2.cloudflarestorage.com |

### 2.4 文件 Key（路径）规则

建议与 WordPress 默认 `wp_upload_dir()` 保持一致，便于迁移和兼容：

```
{bucket}/
  └── {year}/{month}/  或  {custom_prefix}/
        └── filename.jpg
```

- 可通过选项增加 `object_prefix`（如 `wp-content/uploads`）以兼容旧迁移场景

### 2.5 URL 生成规则

- **有 custom_domain**：`{custom_domain}/{object_key}`
- **无 custom_domain**：使用 Endpoint + Bucket 构造标准 S3 风格 URL

---

## 三、补充功能建议

### 3.1 基础增强

| 功能 | 说明 | 优先级 |
|------|------|--------|
| **对象存储前路径前缀** | `object_prefix`，如 `wp-uploads`，便于多站/分类 | 高 |
| **连接测试** | 保存前可点击「测试连接」验证配置 | 高 |
| **支持的文件类型** | 可选限制仅图片，或图片+指定扩展名 | 中 |
| **大文件分片上传** | 超过阈值（如 5MB）使用 MultipartUpload | 中 |

### 3.2 迁移与兼容

| 功能 | 说明 | 优先级 |
|------|------|--------|
| **已有附件迁移** | 批量将本地 `uploads` 同步到对象存储 | 高 |
| **本地文件清理** | 迁移完成后可选删除本地文件 | 中 |
| **导入/导出配置** | 导出为 JSON（不含密钥），便于备份/迁移 | 低 |

### 3.3 高级

| 功能 | 说明 | 优先级 |
|------|------|--------|
| **防盗链 / Referer** | 在 PutObject 时设置元数据，由 CDN/存储侧配合 | 低 |
| **访问控制 ACL** | 可选 `public-read` 或 `private` | 中 |
| **图片处理参数** | 支持在 URL 附加缩略、裁剪参数（依赖存储/CDN） | 低 |
| **HTTPS 强制** | 生成 URL 时强制 `https://` | 高 |

### 3.4 错误与日志

- 上传失败时：记录到 `WP_DEBUG_LOG`，并可选在后台展示最近错误
- 连接失败、权限错误：给出明确提示文案

---

## 四、符合 WordPress 官方开发规范

### 4.1 插件结构

```
leosp/
├── leosp.php                 # 主入口
├── includes/
│   ├── class-leosp-s3.php    # S3 客户端封装
│   ├── class-leosp-upload.php
│   ├── class-leosp-url.php
│   └── class-leosp-admin.php
├── admin/
│   └── settings.php          # 设置页面
├── aws-sdk/                  # 已有
└── assets/
    ├── css/
    └── js/
```

### 4.2 规范要点

| 规范 | 说明 |
|------|------|
| **文本域** | 所有字符串使用 `__()`, `_e()`, `esc_html__()` 等，Text Domain: `leosp` |
| **Capability** | 设置页仅 `manage_options` 可访问 |
| **Nonce** | 表单提交、AJAX 请求均验证 nonce |
| **Sanitize/Escape** | 输入 sanitize，输出 escape（`esc_html`, `esc_attr`, `esc_url`） |
| **Options API** | 使用 `get_option` / `update_option`，建议单组 `leosp_settings` |
| **卸载** | 提供 `uninstall.php`，可选清除选项 |

### 4.3 兼容性

- PHP 最低版本：8.1（与 aws-sdk 3.x 要求一致）
- WordPress 最低：6.0
- 不直接修改 Core 文件，仅通过 Hooks 扩展

---

## 五、数据表与选项

### 5.1 选项

```php
// 选项名: leosp_settings
[
    'enabled'        => false,
    'no_local'       => false,
    'bucket'         => '',
    'region'         => '',
    'endpoint'       => '',
    'custom_domain'  => '',
    'access_key'     => '',
    'secret_key'     => '',  // 加密存储
    'object_prefix'  => '',  // 可选
    'acl'            => 'public-read',  // 可选
]
```

### 5.2 元数据

- 在 `postmeta` 中可增加 `_leosp_key` 存储对象存储的完整 Key，便于删除、迁移时精确定位

---

## 六、上传流程伪代码

```php
// 1. wp_handle_upload 过滤
add_filter( 'wp_handle_upload', function( $file, $overrides ) {
    if ( ! leosp_is_enabled() ) return $file;
    $client = leosp_get_s3_client();
    $key = leosp_build_object_key( $file['file'] );
    $client->putObject([
        'Bucket' => leosp_get_bucket(),
        'Key'    => $key,
        'Body'   => fopen( $file['file'], 'rb' ),
        'ACL'    => leosp_get_acl(),
    ]);
    if ( leosp_no_local() ) {
        @unlink( $file['file'] );
        $file['file'] = '';  // 需配合 metadata 处理
    }
    $file['url'] = leosp_get_object_url( $key );
    return $file;
}, 10, 2 );

// 2. 图片多尺寸
add_filter( 'wp_generate_attachment_metadata', function( $metadata, $attachment_id ) {
    // 遍历 $metadata['sizes']，逐个上传到对象存储
    return $metadata;
}, 10, 2 );

// 3. URL 重写
add_filter( 'wp_get_attachment_url', function( $url, $attachment_id ) {
    $key = get_post_meta( $attachment_id, '_leosp_key', true );
    if ( $key ) return leosp_get_object_url( $key );
    return $url;
}, 10, 2 );
```

---

## 七、总结

本设计以图片中的表单为基础，扩展了对象前缀、连接测试、迁移、日志等能力，并遵循 WordPress 官方开发规范。实现时可按优先级分阶段开发：先完成「上传 + URL 重写 + 删除同步」，再添加「迁移、测试连接」等。
