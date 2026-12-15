<?php
/**
 * 自定义登录页（wp-login.php 接管）
 * 通过 login_enqueue_scripts / login_header / login_footer / login_message / login_headerurl
 * 等钩子重塑 wp-login.php 的视觉与结构，保留 WordPress 原生的表单处理、nonce、错误提示流程。
 *
 * @package Kratos-plus
 */

if (!defined('ABSPATH')) exit;

// 登录地址保护、蜜罐、数字验证码在配套插件（modules/login-guard.php）；声明后插件沿用下面的总开关
add_theme_support('kratos-login');

/** 是否启用自定义登录页 */
function kratos_login_enabled() {
    return (bool) kratos_option('g_login_enable', true);
}

/** 令牌替换：{posts}/{tags}/{comments}/{users} */
function kratos_login_replace_tokens($text) {
    if ($text === '' || strpos($text, '{') === false) return $text;
    $posts    = wp_count_posts()->publish ?? 0;
    $tags     = wp_count_terms(array('taxonomy' => 'post_tag', 'hide_empty' => false));
    if (is_wp_error($tags)) $tags = 0;
    $comments = wp_count_comments()->approved ?? 0;
    $users    = count_users();
    $users    = isset($users['total_users']) ? $users['total_users'] : 0;
    $map = array(
        '{posts}'    => number_format_i18n($posts),
        '{tags}'     => number_format_i18n((int) $tags),
        '{comments}' => number_format_i18n($comments),
        '{users}'    => number_format_i18n($users),
    );
    return strtr($text, $map);
}

/** 入队登录页 CSS/JS */
function kratos_login_enqueue() {
    if (!kratos_login_enabled()) return;
    wp_enqueue_style('kratos-login', get_template_directory_uri() . '/assets/css/login.css', array(), THEME_VERSION);
    wp_enqueue_script('kratos-login', get_template_directory_uri() . '/assets/js/login.js', array(), THEME_VERSION, true);

    // 主题色跟随全站皮肤：把当前主题的 accent/heading 等注入到登录页
    $accent = '#2F3A2E';
    $inline = ":root{--kr-login-accent:{$accent};}";
    wp_add_inline_style('kratos-login', $inline);
}
add_action('login_enqueue_scripts', 'kratos_login_enqueue');

/** 登录页 Logo 链接改为首页 */
function kratos_login_headerurl() {
    return home_url('/');
}
add_filter('login_headerurl', 'kratos_login_headerurl');

/** 登录页 Logo alt 文本改为站点名 */
function kratos_login_headertext() {
    return get_bloginfo('name');
}
add_filter('login_headertext', 'kratos_login_headertext');

/** 在 <body> 起始处（login_header 早期）注入品牌栏 + 顶部返回首页按钮 */
function kratos_login_render_brand() {
    if (!kratos_login_enabled()) return;

    $show_brand = (bool) kratos_option('g_login_brand_show', true);

    echo '<button type="button" class="kratos-login-theme-toggle" id="kratosLoginThemeToggle" aria-label="' . esc_attr__('切换主题', 'kratos') . '">'
        . '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>'
        . '</button>';

    if (!$show_brand) return;

    $bg_img   = trim((string) kratos_option('g_login_brand_bg', ''));
    $eyebrow  = (string) kratos_option('g_login_brand_eyebrow', 'WELCOME · 欢迎回来');
    $title    = (string) kratos_option('g_login_brand_title', '在这里，<em>写下</em><br>属于你的每日思绪。');
    $desc     = (string) kratos_option('g_login_brand_desc', 'Kratos-plus 是一款为写作者打造的 WordPress 主题，简洁、有序、可自定义。登录后开始你的创作之旅。');

    $stat_defaults = array(
        1 => array('v' => '{posts}',    'l' => 'ARTICLES'),
        2 => array('v' => '{tags}',     'l' => 'TAGS'),
        3 => array('v' => '{comments}', 'l' => 'COMMENTS'),
    );
    $stats = array();
    for ($i = 1; $i <= 3; $i++) {
        if (!kratos_option('g_login_stat_' . $i . '_show', true)) continue;
        $val = kratos_login_replace_tokens((string) kratos_option('g_login_stat_' . $i . '_value', $stat_defaults[$i]['v']));
        $lab = (string) kratos_option('g_login_stat_' . $i . '_label', $stat_defaults[$i]['l']);
        if ($val === '' && $lab === '') continue;
        $stats[] = array('v' => $val, 'l' => $lab);
    }

    $style = '';
    if ($bg_img !== '') {
        $style = ' style="background-image:linear-gradient(rgba(30,26,20,.35),rgba(30,26,20,.35)),url(' . esc_url($bg_img) . ');background-size:cover;background-position:center;"';
    }

    echo '<aside class="kratos-login-brand"' . $style . '>';
    echo '<a class="kratos-login-brand-logo" href="' . esc_url(home_url('/')) . '" title="' . esc_attr__('返回首页', 'kratos') . '"><span class="dot"></span>' . esc_html(get_bloginfo('name')) . '</a>';
    echo '<div class="kratos-login-brand-hero">';
    if ($eyebrow !== '') echo '<div class="kratos-login-brand-eyebrow">' . esc_html($eyebrow) . '</div>';
    if ($title !== '')   echo '<h1 class="kratos-login-brand-title">' . wp_kses_post($title) . '</h1>';
    if ($desc !== '')    echo '<p class="kratos-login-brand-desc">' . esc_html($desc) . '</p>';
    echo '</div>';
    if ($stats) {
        echo '<div class="kratos-login-brand-meta">';
        foreach ($stats as $s) {
            echo '<div><strong>' . esc_html($s['v']) . '</strong><span>' . esc_html($s['l']) . '</span></div>';
        }
        echo '</div>';
    }
    echo '</aside>';

    echo '<section class="kratos-login-panel">';
}
add_action('login_header', 'kratos_login_render_brand', 1);

/** 版权小字：紧跟在提交按钮之后（在 #login 内部） */
function kratos_login_render_foot_note() {
    if (!kratos_login_enabled()) return;
    $note = (string) kratos_option('g_login_footer_note', '© Kratos-plus · 由 Dylan Li 二次开发');
    if ($note === '') return;
    echo '<div class="kratos-login-foot-note">' . esc_html($note) . '</div>';
}
add_action('login_footer', 'kratos_login_render_foot_note', 5);

/** 关闭 panel 容器（放到最晚，确保在 </div id=login> 之后） */
function kratos_login_close_panel() {
    if (!kratos_login_enabled()) return;
    echo '</section>';
}
add_action('login_footer', 'kratos_login_close_panel', 9999);

/** 在表单顶部注入 Tabs（登录 / 注册）与副标题 */
function kratos_login_inject_tabs($message) {
    if (!kratos_login_enabled()) return $message;

    // 注意：wp-login.php 里的 $action 是文件作用域局部变量，不是 global；
    // 从 $_REQUEST 直接读，兼容 GET/POST 两种请求。
    $act = '';
    if (isset($_REQUEST['action'])) {
        $act = sanitize_key(wp_unslash($_REQUEST['action']));
    }
    // 兼容 checkemail：/wp-login.php?checkemail=confirm|registered|newpass 无 action 但语义属找回/注册回执
    if ($act === '' && isset($_REQUEST['checkemail'])) {
        $act = 'checkemail';
    }
    // 归一化 action → 三个大流程之一：login / register / lostpassword
    // rp/resetpass/checkemail 属于找回密码后续步骤；空 action 或 login 视为登录
    $lost_actions = array('lostpassword', 'retrievepassword', 'rp', 'resetpass', 'checkemail');
    if (in_array($act, $lost_actions, true)) {
        $current = 'lostpassword';
    } elseif ($act === 'register') {
        $current = 'register';
    } elseif ($act === '' || $act === 'login') {
        $current = 'login';
    } else {
        $current = ''; // 未知 action（如 confirm_admin_email、logout 回执等）不高亮任何 tab
    }
    $show_reg = (bool) kratos_option('g_login_register_show', true) && get_option('users_can_register');

    $subs = array(
        'login'        => __('使用你的账号继续访问', 'kratos'),
        'register'     => __('创建账号，加入社区', 'kratos'),
        'lostpassword' => __('输入邮箱，我们会发送重置链接', 'kratos'),
    );
    $sub = isset($subs[$current]) ? $subs[$current] : $subs['login'];

    $is_lost = ($current === 'lostpassword');

    $html  = '<div class="kratos-login-head">';
    $html .= '<div class="kratos-login-tabs">';
    $html .= '<a class="kratos-login-tab' . ($current === 'login' ? ' is-active' : '') . '" href="' . esc_url(wp_login_url()) . '">' . esc_html__('登录', 'kratos') . '</a>';
    if ($show_reg) {
        $html .= '<a class="kratos-login-tab' . ($current === 'register' ? ' is-active' : '') . '" href="' . esc_url(wp_registration_url()) . '">' . esc_html__('注册', 'kratos') . '</a>';
    }
    if ($is_lost) {
        $html .= '<span class="kratos-login-tab is-active">' . esc_html__('找回密码', 'kratos') . '</span>';
    }
    $html .= '</div>';
    $html .= '<div class="kratos-login-sub">' . esc_html($sub) . '</div>';
    $html .= '</div>';

    return $html . $message;
}
add_filter('login_message', 'kratos_login_inject_tabs');

/** 给 body 添加自定义 class 便于 CSS 命中 */
function kratos_login_body_class($classes) {
    if (!kratos_login_enabled()) return $classes;
    $classes[] = 'kratos-login';
    if ((bool) kratos_option('g_login_brand_show', true)) {
        $classes[] = 'kratos-login-has-brand';
    }
    return $classes;
}
add_filter('login_body_class', 'kratos_login_body_class');
