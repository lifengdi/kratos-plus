<?php

/**
 * 模板函数
 * @author Seaton Jiang <hi@seatonjiang.com>
 * @author Dylan Li (Kratos-plus fork) <https://www.lifengdi.com>
 * @license GPL-3.0 License
 * @version 2025.02.08
 */

define('THEME_VERSION', '1.1.30');
// 内置 Font Awesome Free 版本（assets/css/fontawesome.min.css + assets/fonts/webfonts/）
define('FA_VERSION', '7.3.1');
// 内置 CodeMirror 版本（assets/codemirror/，取自 npm codemirror@5.62.2，
// 须与 inc/codestar-framework/fields/code_editor/code_editor.php 的 $version 一致）
define('KRATOS_CM_VERSION', '5.62.2');
// 要求的配套插件 Kratos-plus Companion 最低版本（SMTP、评论防护、说说数据等已移入插件）
define('KRATOS_COMPANION_MIN', '1.0.0');

/**
 * 本地 CodeMirror 资源根 URL。既给 inc/theme-extends.php 的
 * kratos_csf_local_codemirror() 入队用，也作为 code_editor 字段的 `cdnURL` 设置值
 * （CSF main.js 用它拼 CodeMirror.modeURL 懒加载语法模式），因此目录层级必须和
 * npm 包一致（lib/ addon/ mode/）。
 *
 * 定义在这里而不是 theme-extends.php：theme-options.php 由 CSF autoload 立即加载，
 * 早于 theme-extends.php 的 require，字段定义里就要用到它。
 */
function kratos_cm_base_url()
{
    return get_template_directory_uri() . '/assets/codemirror';
}

if (defined('WP_USE_THEMES') && WP_USE_THEMES === false) {
    return;
}

function kratos_dispatch_bg_task($callback) {
    if (function_exists('fastcgi_finish_request')) {
        register_shutdown_function(function () use ($callback) {
            fastcgi_finish_request();
            ignore_user_abort(true);
            set_time_limit(300);
            error_log('[kratos_bg] shutdown callback starting: ' . $callback);
            call_user_func($callback);
            error_log('[kratos_bg] shutdown callback done: ' . $callback);
        });
    } else {
        register_shutdown_function(function () use ($callback) {
            ignore_user_abort(true);
            set_time_limit(300);
            if (!headers_sent()) {
                header('Connection: close');
                header('Content-Length: 0');
            }
            if (ob_get_level()) {
                ob_end_flush();
            }
            flush();
            error_log('[kratos_bg] shutdown callback starting: ' . $callback);
            call_user_func($callback);
            error_log('[kratos_bg] shutdown callback done: ' . $callback);
        });
    }
}

// 代码高亮（必须在 CSF 之前 require —— CSF autoload 会立即加载 theme-options.php，
// 而 theme-options.php 在字段定义里调用了本文件里的 kratos_codehl_*_options() 等函数）
require get_template_directory() . '/inc/theme-codehighlight.php';

// 后台版本更新提示与 Release Note 展示（同上，theme-options.php「版本更新」section
// 会在字段定义时调用 kratos_render_update_section()，必须在 CSF 之前 require）
if (is_admin()) {
    require get_template_directory() . '/inc/theme-update-notice.php';
    // 配套插件的安装 / 更新 / 版本说明（依赖上面的 kratos_release_api()）
    require get_template_directory() . '/inc/theme-companion.php';
}

// 主题配置
require get_template_directory() . '/inc/codestar-framework/autoload.php';

// 更新配置（PUC）在 inc/theme-core.php 里按需 require（仅后台 / cron / WP-CLI）

// 核心配置
require get_template_directory() . '/inc/theme-core.php';

// 站点配置
require get_template_directory() . '/inc/theme-setting.php';

// 文章配置
require get_template_directory() . '/inc/theme-article.php';

require get_template_directory() . '/inc/theme-thumb-placeholder.php';

// LQIP 模糊占位 —— 图片加载态渐显
require get_template_directory() . '/inc/theme-lqip.php';

// 响应式图片 —— srcset / sizes 修正与 CDN 缩放
require get_template_directory() . '/inc/theme-image-optim.php';

// 小工具配置
require get_template_directory() . '/inc/theme-widgets.php';

// 正文短码 / 区块的前台外观（短码与区块本身在配套插件）
require get_template_directory() . '/inc/theme-shortcode-style.php';

// 九宫格图组的渲染（区块与 [nine_grid] 短码在配套插件）
require get_template_directory() . '/inc/theme-nine-grid.php';

// 添加导航目录
require get_template_directory() . '/inc/theme-navwalker.php';

require get_template_directory() . '/inc/theme-svg-icons.php';
require get_template_directory() . '/inc/theme-extends.php';

// 性能优化（资源按需加载 / 查询瘦身 / 数据库清理 / 运行指标）
require get_template_directory() . '/inc/theme-performance.php';

// 说说（朋友圈式短动态）
require get_template_directory() . '/inc/theme-shuoshuo.php';

// 评论赞踩按钮 / 置顶区 / 热门区的渲染（数据在配套插件）
require get_template_directory() . '/inc/theme-comment-ui.php';

// 暗夜模式
require get_template_directory() . '/inc/theme-darkmode.php';

// 每日皮肤（周一 ~ 周日）
require get_template_directory() . '/inc/theme-weekday-skin.php';





// 「Kratos-plus 特色标题」页面模板 metabox（标题 / 副标题 / 图标）
require get_template_directory() . '/inc/theme-featured-title.php';


// 阅读增强（阅读进度条 / 字数 & 预计阅读时间 / 更新提示条 / 相关文章）
require get_template_directory() . '/inc/theme-reading-enhance.php';


// 「岁月同一天」On This Day —— 短代码 / 小工具 / 首页 / 文章底部
require get_template_directory() . '/inc/theme-on-this-day.php';

// 特色首页（page-home-featured.php）
require get_template_directory() . '/inc/theme-home-featured.php';

// Now 页面 —— 我最近在做什么
require get_template_directory() . '/inc/theme-now.php';


// 搜索结果页增强（search.php 的数据层与渲染函数）
require get_template_directory() . '/inc/theme-search.php';


// 自定义登录页（接管 wp-login.php）
require get_template_directory() . '/inc/theme-login.php';

// 以下模块延迟加载：after_setup_theme 时 options 已可用且 filter 链开销更低
add_action('after_setup_theme', function () {
    $opts = get_option('kratos_options');
    $dir  = get_template_directory() . '/inc/';
    if (!empty($opts['g_reading_mode']))     require $dir . 'theme-reading-mode.php';
}, 1);

