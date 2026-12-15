<?php

/**
 * 短码 / 区块的前台外观。短码与区块本身由配套插件注册（modules/shortcodes.php、blocks.php），
 * 这里声明主题负责它们的样式，插件据此不再加载自己的基础样式表。
 */

defined('ABSPATH') || exit;

add_action('after_setup_theme', function () {
    add_theme_support('kratos-companion-shortcodes');
});

/**
 * 前台样式：让 [success]/[info]/... 等短码渲染出的 .alert / .card 与
 * 编辑器内预览保持一致（浅色背景、左侧色带、SVG 图标）。
 *
 * 依赖 'kratos' 主样式 → 必须排在 style.css 之后入队，确保特异性相同时由本表覆盖。
 */
function kratos_blocks_enqueue_front()
{
    $css_rel = '/assets/css/blocks-front.css';
    $css_abs = get_template_directory() . $css_rel;
    if (!file_exists($css_abs)) {
        return;
    }
    wp_enqueue_style(
        'kratos-blocks-front',
        get_template_directory_uri() . $css_rel,
        array('kratos'),
        THEME_VERSION . '.' . filemtime($css_abs)
    );
}
add_action('wp_enqueue_scripts', 'kratos_blocks_enqueue_front', 30);

/**
 * 专属页面模板输出插件短码。插件未启用时 do_shortcode() 会把 [timeline] 之类原样吐给访客，
 * 这里改成：管理员看到去「配套插件」页的提示，访客看到一句「暂不可用」。
 */
function kratos_companion_shortcode($shortcode)
{
    $tag = preg_match('/^\[([\w-]+)/', $shortcode, $m) ? $m[1] : '';
    if ($tag !== '' && shortcode_exists($tag)) {
        return do_shortcode($shortcode);
    }
    if (current_user_can('activate_plugins')) {
        return sprintf(
            '<p class="kratos-companion-missing">%s <a href="%s">%s</a></p>',
            esc_html__('本页内容由配套插件 Kratos-plus Companion 提供，插件未启用时无法显示。', 'kratos'),
            esc_url(admin_url('admin.php?page=kratos-options')),
            esc_html__('前往主题设置', 'kratos')
        );
    }
    return '<p class="kratos-companion-missing">' . esc_html__('本页内容暂不可用。', 'kratos') . '</p>';
}
