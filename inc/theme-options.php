<?php

/**
 * 主题选项
 * @author Seaton Jiang <hi@seatonjiang.com>
 * @author Dylan Li (Kratos-plus fork) <https://www.lifengdi.com>
 * @license GPL-3.0 License
 * @version 2025.02.08
 */

defined('ABSPATH') || exit;

$prefix = 'kratos_options';

if (!function_exists('kratos_option')) {
    /**
     * 读取主题选项。
     *
     * get_option() 每次都会对 alloptions 里约 40KB 的序列化串重新 maybe_unserialize，
     * 再跑一遍 option_kratos_options 上各模块补默认值的 filter；全主题 500+ 处调用，
     * 每条评论就要调十来次。这里把过滤后的结果留在进程内。
     *
     * 只在 after_setup_theme 之后才缓存：各模块的 option_kratos_options filter 是在
     * functions.php 逐个 require 时才挂上的，此前缓存会漏掉后挂的默认值。
     * Customizer 预览会在请求中途改写选项，不缓存。
     */
    function kratos_option($name, $default = false)
    {
        $options = kratos_options_all();
        if (isset($options[$name])) {
            return $options[$name];
        }
        return $default;
    }

    function kratos_options_all($reset = false)
    {
        static $cache = null;
        if ($reset) {
            $cache = null;
            return null;
        }
        if ($cache !== null) {
            return $cache;
        }
        $options = get_option('kratos_options');
        if (did_action('after_setup_theme') && !is_customize_preview()) {
            $cache = $options;
        }
        return $options;
    }

    $kratos_options_reset = function () {
        kratos_options_all(true);
    };
    add_action('add_option_kratos_options', $kratos_options_reset);
    add_action('update_option_kratos_options', $kratos_options_reset);
    add_action('delete_option_kratos_options', $kratos_options_reset);
    add_action('switch_blog', $kratos_options_reset);
    unset($kratos_options_reset);
}

if (!function_exists('kratos_sidebar_off')) {
    /**
     * 当前请求是否被开关关掉了侧边栏。首页 / 页面 / 说说详情页 / 文章页各一个开关，
     * 分类 / 标签 / 归档 / 搜索不受影响。
     * 静态首页同时满足 is_page()，页面与说说也满足 is_singular()，故按此顺序判定。
     */
    function kratos_sidebar_off()
    {
        if (is_home() || is_front_page()) {
            return !kratos_option('g_home_sidebar', true);
        }
        if (is_page()) {
            return !kratos_option('g_page_sidebar', true);
        }
        if (is_singular('shuoshuo')) {
            return !kratos_option('g_shuoshuo_sidebar', true);
        }
        if (is_singular()) {
            // 兼容旧版的 g_article_widgets（one_side = 无侧栏），新开关优先
            if (kratos_option('g_article_widgets', 'two_side') === 'one_side') {
                return true;
            }
            return !kratos_option('g_single_sidebar', true);
        }
        return false;
    }
}

if (!function_exists('kratos_layout_cols')) {
    function kratos_layout_cols($single_full = false)
    {
        // 关掉侧栏时主体一律满宽，各模板无需各自判断
        $single_full = $single_full || !kratos_perf_show_sidebar();
        $main = (int) kratos_option('g_main_col', 8);
        $side = (int) kratos_option('g_sidebar_col', 4);
        $main = max(1, min(12, $main));
        $side = max(0, min(12 - $main, $side));
        return array(
            'main_full' => 'col-lg-12',
            'main' => 'col-lg-' . ($single_full ? 12 : $main),
            'sidebar' => 'col-lg-' . ($side > 0 ? $side : 4),
            'has_sidebar' => $side > 0 && !$single_full,
        );
    }
}

if (!function_exists('kratos_single_ad_fields')) {
    function kratos_single_ad_fields()
    {
        return array(
            array(
                'id' => 'ad_id',
                'type' => 'text',
                'title' => __('唯一标识', 'kratos'),
                'subtitle' => __('仅用于识别，可作备注', 'kratos'),
            ),
            array(
                'id' => 'ad_type',
                'type' => 'button_set',
                'title' => __('广告类型', 'kratos'),
                'subtitle' => __('图片广告用自定义图片 + 跳转链接，谷歌广告用 AdSense 代码', 'kratos'),
                'options' => array(
                    'image'   => __('图片广告', 'kratos'),
                    'adsense' => __('谷歌广告', 'kratos'),
                ),
                'default' => 'image',
            ),
            array(
                'id' => 'ad_img',
                'type' => 'upload',
                'title' => __('轮播图片', 'kratos'),
                'subtitle' => __('可填图片链接，也可上传', 'kratos'),
                'library' => 'image',
                'preview' => true,
                'dependency' => array('ad_type', '==', 'image'),
            ),
            array(
                'id' => 'ad_url',
                'type' => 'text',
                'title' => __('网址链接', 'kratos'),
                'subtitle' => __('需含协议头的完整地址', 'kratos'),
                'dependency' => array('ad_type', '==', 'image'),
            ),
            array(
                'id' => 'ad_adsense_client',
                'type' => 'text',
                'title' => __('AdSense 客户端 ID', 'kratos'),
                'subtitle' => __('AdSense 代码里的 data-ad-client', 'kratos'),
                'help'     => __('形如 ca-pub-1234567890123456', 'kratos'),
                'placeholder' => 'ca-pub-XXXXXXXXXXXXXXXX',
                'dependency' => array('ad_type', '==', 'adsense'),
            ),
            array(
                'id' => 'ad_adsense_slot',
                'type' => 'text',
                'title' => __('AdSense 广告位 ID', 'kratos'),
                'subtitle' => __('AdSense 代码里的 data-ad-slot，形如 1234567890', 'kratos'),
                'placeholder' => 'XXXXXXXXXX',
                'dependency' => array('ad_type', '==', 'adsense'),
            ),
            array(
                'id' => 'ad_adsense_format',
                'type' => 'text',
                'title' => __('广告格式 (data-ad-format)', 'kratos'),
                'subtitle' => __('留空为 auto', 'kratos'),
                'help'     => __('可选 auto / fluid / rectangle / horizontal / vertical', 'kratos'),
                'default' => 'auto',
                'dependency' => array('ad_type', '==', 'adsense'),
            ),
            array(
                'id' => 'ad_adsense_responsive',
                'type' => 'switcher',
                'title' => __('自适应宽度', 'kratos'),
                'subtitle' => __('对应 data-full-width-responsive，建议保持开启', 'kratos'),
                'text_on' => __('开启', 'kratos'),
                'text_off' => __('关闭', 'kratos'),
                'default' => true,
                'dependency' => array('ad_type', '==', 'adsense'),
            ),
            array(
                'id' => 'ad_switcher',
                'type' => 'switcher',
                'title' => __('功能开关', 'kratos'),
                'subtitle' => __('是否投放此条广告', 'kratos'),
                'text_on' => __('开启', 'kratos'),
                'text_off' => __('关闭', 'kratos'),
                'default' => true,
            ),
        );
    }
}

/**
 * 友链"要求内容"富文本编辑器渲染回调。
 *
 * CSF 自带的 wp_editor 字段在当前 WP 版本上不会输出 tinyMCEPreInit.mceInit.csf_wp_editor，
 * 导致前端 JS 静默 return，只剩裸 textarea。改用 callback 字段直接调 wp_editor()，
 * 走 WP 标准路径，稳定可用。表单字段名保持 kratos_options[g_friend_requirements_content]，
 * 兼容旧存储。
 */
/**
 * 在主题设置页临时禁用 githuber-md 的编辑器接管。
 *
 * githuber-md 通过 the_editor / wp_editor_settings 等 filter 把原生 TinyMCE
 * 换成自己的 Markdown 编辑器，主题设置里我们只想要原生富文本，所以在渲染
 * 我们这个字段时把它的所有 hook 摘掉；渲染完再让它自然恢复（进程结束）。
 */
function kratos_is_theme_options_page()
{
    if (!is_admin()) return false;
    if (isset($_GET['page']) && $_GET['page'] === 'kratos-options') return true;
    if (function_exists('get_current_screen')) {
        $s = get_current_screen();
        if ($s && strpos($s->id, 'kratos-options') !== false) return true;
    }
    return false;
}

/**
 * 在主题设置页遍历所有已注册 hook，把回调所属类/文件名含 "githuber" 的 callback 摘掉。
 * 必须尽早执行 —— githuber-md 会在 admin_init/admin_enqueue_scripts 时期就把编辑器
 * 相关 filter 挂上、把它自己的 assets 入队。在 CSF 渲染回调里再摘就晚了。
 */
function kratos_friend_requirements_disable_githuber_md()
{
    if (!kratos_is_theme_options_page()) {
        return;
    }
    global $wp_filter;
    if (empty($wp_filter) || !is_array($wp_filter)) {
        return;
    }
    foreach ($wp_filter as $tag => $hook) {
        if (!is_object($hook) || empty($hook->callbacks)) continue;
        foreach ($hook->callbacks as $priority => $cbs) {
            foreach ($cbs as $id => $cb) {
                $fn = $cb['function'];
                $owner = '';
                if (is_array($fn) && isset($fn[0])) {
                    $owner = is_object($fn[0]) ? get_class($fn[0]) : (string) $fn[0];
                } elseif (is_string($fn)) {
                    $owner = $fn;
                } elseif ($fn instanceof Closure) {
                    try {
                        $r = new ReflectionFunction($fn);
                        $owner = (string) $r->getFileName() . '|' . (string) $r->getName();
                        if ($scope = $r->getClosureScopeClass()) {
                            $owner .= '|' . $scope->getName();
                        }
                    } catch (Exception $e) { $owner = ''; }
                }
                if ($owner !== '' && stripos($owner, 'githuber') !== false) {
                    unset($wp_filter[$tag]->callbacks[$priority][$id]);
                }
            }
        }
    }
}
// 尽早跑：plugins_loaded 之后、admin_init/admin_enqueue_scripts 之前
add_action('admin_init', 'kratos_friend_requirements_disable_githuber_md', 1);
add_action('admin_enqueue_scripts', 'kratos_friend_requirements_disable_githuber_md', 1);
// 兜底：githuber 有些 hook 是 muplugins_loaded / init 期注册的，多打几次也无害
add_action('init', 'kratos_friend_requirements_disable_githuber_md', 1);

/**
 * CSF 保存时只会遍历它自己声明的字段，callback 字段没有 id，
 * 所以 wp_editor 提交的 kratos_options[g_friend_requirements_content] 会被丢弃。
 * 这里在写库前把 $_POST 里的值补回去。
 */
add_filter('csf_kratos_options_save', function ($data) {
    // 兼容 AJAX 保存（CSF 会把 data 作为 JSON 字符串放到 $_POST['data']）与常规表单提交。
    $raw = null;
    if (isset($_POST['data']) && is_string($_POST['data'])) {
        $decoded = json_decode(wp_unslash($_POST['data']), true);
        if (is_array($decoded) && isset($decoded['kratos_options']['g_friend_requirements_content'])) {
            $raw = $decoded['kratos_options']['g_friend_requirements_content'];
        }
    }
    if ($raw === null && isset($_POST['kratos_options']['g_friend_requirements_content'])) {
        $raw = wp_unslash($_POST['kratos_options']['g_friend_requirements_content']);
    }
    if ($raw !== null) {
        if (!is_array($data)) $data = array();
        $data['g_friend_requirements_content'] = wp_kses_post((string) $raw);
    }
    return $data;
}, 10, 1);

/**
 * CSF 保存（含「全部重置」）只写当前已注册的字段并整体覆盖 option。配套插件的字段由插件注册，
 * 插件停用期间保存一次主题设置，就会把插件那部分设置全部清掉。这里把库里有、本次未注册的键原样保留。
 * 放在最后一档：其余 save filter 写入的键以它们为准。
 */
add_filter('csf_kratos_options_save', function ($data) {
    $old = get_option('kratos_options');
    if (!is_array($data) || !is_array($old)) {
        return $data;
    }
    return $data + $old;
}, PHP_INT_MAX);

// 数据层在配套插件的功能（说说 / Now / 系列 / 命令面板），插件不在时隐藏对应字段；
// 隐藏不丢值，上面的合并 filter 会保留未注册的键，重新启用插件后原设置还在
function kratos_opt_companion_only(array $fields)
{
    $on  = defined('KRATOS_COMPANION_VERSION');
    $out = array();
    foreach ($fields as $field) {
        if (!empty($field['companion_only'])) {
            if (!$on) continue;
            unset($field['companion_only']);
        }
        $out[] = $field;
    }
    return $out;
}

function kratos_friend_requirements_editor_render()
{
    // 兜底再摘一次（万一 admin_init 之后还有插件在渲染前挂了回来）
    kratos_friend_requirements_disable_githuber_md();

    $opts  = get_option('kratos_options', array());
    $value = isset($opts['g_friend_requirements_content']) ? (string) $opts['g_friend_requirements_content'] : '';
    /*
     * CSF 已经在外层包了一层 <div class="csf-fieldset">（title 20% + fieldset 80% 布局），
     * 这里不要再嵌套。用 kratos-wpeditor-wrap 兜住宽度，避免 wp_editor 内部固定宽度撑出 fieldset。
     */
    echo '<div class="kratos-wpeditor-wrap" style="max-width:100%;">';
    wp_editor($value, 'g_friend_requirements_content_editor', array(
        'textarea_name' => 'kratos_options[g_friend_requirements_content]',
        'textarea_rows' => 10,
        'media_buttons' => true,
        'tinymce'       => true,
        'quicktags'     => true,
        'wpautop'       => false,
        'editor_class'  => 'kratos-wpeditor',
    ));
    echo '</div>';
    ?>
    <script>
    /*
     * CSF 通过 AJAX 保存表单（serializeArray），并不会触发原生 form.submit 事件，
     * 而 TinyMCE 只在 submit 时才把 iframe 里的内容同步回底层 <textarea>。
     * 这里在"保存/发布"按钮被点时，先调 tinymce.triggerSave() 把内容写回 textarea，
     * 再让 CSF 继续处理。
     */
    (function () {
        function sync() {
            if (window.tinymce && typeof window.tinymce.triggerSave === 'function') {
                try { window.tinymce.triggerSave(); } catch (e) {}
            }
        }
        document.addEventListener('mousedown', function (e) {
            var t = e.target;
            if (!t) return;
            if (t.matches && (t.matches('.csf-save, .csf-save *'))) sync();
        }, true);
        document.addEventListener('submit', function () { sync(); }, true);
    })();
    </script>
    <style>
        .csf-field-callback .kratos-wpeditor-wrap { display:block; width:100%; }
        .csf-field-callback .kratos-wpeditor-wrap .wp-editor-wrap,
        .csf-field-callback .kratos-wpeditor-wrap .wp-editor-container,
        .csf-field-callback .kratos-wpeditor-wrap .wp-editor-tools { width:100% !important; box-sizing:border-box; }
        .csf-field-callback .kratos-wpeditor-wrap textarea.wp-editor-area { width:100% !important; }
        .csf-field-callback .kratos-wpeditor-wrap .mce-tinymce,
        .csf-field-callback .kratos-wpeditor-wrap .mce-container,
        .csf-field-callback .kratos-wpeditor-wrap .mce-container-body { max-width:100% !important; }
    </style>
    <?php
}

/**
 * 在「恢复全部」按钮后面插入「站长交流」入口（新窗口打开论坛，带上本站域名）。
 *
 * CSF 的 .csf-buttons 里没有任何 do_action 钩子，为了不改动 vendor 的
 * codestar-framework，这里在 admin_footer 用 JS 把按钮插到 .csf-reset-all 之后
 * （顶部工具条与页脚各一组，两处都插；没有 reset-all 时退化为追加到组末尾）。
 */
function kratos_options_bbs_button()
{
    if (!isset($_GET['page']) || $_GET['page'] !== 'kratos-options') {
        return;
    }

    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    $url  = add_query_arg('from', $host, 'https://bbs.lifengdi.com');
    ?>
    <script>
    (function () {
        var url = <?php echo wp_json_encode($url); ?>;
        var label = <?php echo wp_json_encode(__('站长交流', 'kratos')); ?>;
        var groups = document.querySelectorAll('.csf-buttons');
        for (var i = 0; i < groups.length; i++) {
            if (groups[i].querySelector('.kratos-bbs-link')) continue;
            var reset = groups[i].querySelector('.csf-reset-all');
            /* 不自己拼元素，而是克隆同组里的「恢复全部」input 再改写：
             * 这一组按钮的观感来自 WP 后台的 input.button 规则 + 框架的
             * .csf-buttons .button（line-height:26px），换成 <a> 或 <button>
             * 元素都会因为默认 padding / 字号 / 盒模型不同而高低不齐。
             * 克隆能保证节点类型与继承链完全一致，只需去掉红色警示类和
             * submit 语义。没有 reset 按钮可克隆时才退回自建 input。 */
            var a;
            if (reset) {
                a = reset.cloneNode(false);
                a.removeAttribute('name');
                a.removeAttribute('data-confirm');
                a.className = 'button button-secondary kratos-bbs-link';
            } else {
                a = document.createElement('input');
                a.className = 'button button-secondary kratos-bbs-link';
            }
            a.type = 'button';
            a.value = label;
            a.addEventListener('click', function () {
                window.open(url, '_blank', 'noopener');
            });
            if (reset && reset.nextSibling) {
                groups[i].insertBefore(a, reset.nextSibling);
            } else {
                groups[i].appendChild(a);
            }
        }
    })();
    </script>
    <?php
}
add_action('admin_footer', 'kratos_options_bbs_button');

/*
 * 以下全是字段定义（560+ 字段、1500+ 次 __()、若干立即执行的 get_terms / 状态面板渲染），
 * 前台读选项只走 get_option，用不到它们。只在后台（含 admin-ajax 保存）与能看到
 * 前台工具条「主题设置」入口的管理员请求里构建。
 * 不影响默认值落库：选项不存在时，series / reading-enhance / auto-link / lqip 的
 * default_option_kratos_options filter 已让 get_option 返回非空数组，CSF 的 save_defaults
 * 本来就会因此跳过（前后台都一样），默认值一直靠各调用处的 kratos_option($k, $default) 兜底。
 * 本行之后不要再定义函数 —— 前台会被这里的 return 跳过。
 */
if (!is_admin() && !(is_user_logged_in() && current_user_can('manage_options'))) {
    return;
}

CSF::createOptions($prefix, array(
    'menu_title' => __('主题设置', 'kratos'),
    'menu_slug' => 'kratos-options',
    // 每个顶级分组在 WP 左侧菜单里注册一个子项（CSF 默认行为，保留）。
    //
    // 注意副作用：多出的 9 个子项把 WP 菜单顶到约 900px，落进 wp-admin/js/common.js
    // 的临界区 —— 比视口高一点时 setPinMenu() 会摘掉 body.sticky-menu，而 pinMenu()
    // 又因算不出正的 menuTop 直接 unpinMenu()，结果菜单彻底随页面滚。
    // 该问题由 kratos_csf_sticky_offset_script()（inc/theme-core.php）里接管
    // core 的 .pin-menu 事件来解决，不是靠删菜单项。
    'show_sub_menu' => true,
    'show_search' => false,
    'show_all_options' => false,
    // 顶部条（含「保存」按钮）吸顶，CSF 内置能力：滚动时给 .csf-header 加
    // .csf-sticky，把 .csf-header-inner 切成 position:fixed;top:32px。
    // 侧栏菜单的吸顶不在框架内，见 assets/css/admin.css 的 .csf-nav-normal 段。
    'sticky_header' => true,
    'admin_bar_menu_icon' => 'dashicons-admin-generic',
    'framework_title' => '主题设置<small style="margin-left:10px">Kratos-plus v' . THEME_VERSION . '</small>',
    'theme' => 'light',
    'footer_credit' => '感谢使用 Kratos-plus 主题进行创作。本主题基于 <a target="_blank" href="https://github.com/seatonjiang/kratos">Kratos</a>（GPL-3.0）二次开发。',
));

CSF::createSection($prefix, array(
    'id' => 'kp_basic',
    'title' => __('基础设置', 'kratos'),
    'icon' => 'fas fa-rocket',
));

CSF::createSection($prefix, array(
    'parent' => 'kp_basic',
    'title' => __('界面开关', 'kratos'),
    'icon' => 'fas fa-toggle-on',
    'fields' => array(
        array(
            'id' => 'g_login',
            'type' => 'switcher',
            'title' => __('侧边栏后台入口', 'kratos'),
            'subtitle' => __('点侧边栏「关于我」头像直接进后台', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_sticky',
            'type' => 'switcher',
            'title' => __('侧边栏随动', 'kratos'),
            'subtitle' => __('侧边栏随页面滚动吸顶', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'g_search',
            'type' => 'switcher',
            'title' => __('搜索增强', 'kratos'),
            'subtitle' => __('搜索时只匹配标题，不匹配正文', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'g_thumbnail',
            'type' => 'switcher',
            'title' => __('特色图片', 'kratos'),
            'subtitle' => __('列表与文章页是否显示特色图', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_list_layout',
            'type' => 'radio',
            'title' => __('文章列表布局', 'kratos'),
            'subtitle' => __('首页 / 分类 / 归档 / 搜索等列表的样式', 'kratos'),
            'options' => array(
                'classic'  => __('经典图文左右式（默认）', 'kratos'),
                'enhanced' => __('图文左右式增强版（左右交替 + 阴影浮起）', 'kratos'),
                'magazine' => __('经典大图卡片（大图在上 / 标题摘要在下）', 'kratos'),
                'grid'     => __('网格卡片（双列图上文下）', 'kratos'),
                'minimal'  => __('极简列表（无图 / 突出标题）', 'kratos'),
                'chronicle' => __('时序流（左侧日历 · 右侧缩略图）', 'kratos'),
            ),
            'default' => 'classic',
        ),
        array(
            'id' => 'g_excerpt_length',
            'type' => 'text',
            'title' => __('文章简介缩略', 'kratos'),
            'subtitle' => __('列表摘要的字符数', 'kratos'),
            'default' => '260',
        ),
        array(
            'id' => 'g_page_lightgallery',
            'type' => 'switcher',
            'title' => __('页面图片灯箱', 'kratos'),
            'subtitle' => __('页面（非文章）内的图片点击放大', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_rip',
            'type' => 'switcher',
            'title' => __('哀悼功能', 'kratos'),
            'subtitle' => __('全站转为黑白，用于哀悼日', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'g_wechat_fieldset',
            'type' => 'fieldset',
            'fields' => array(
                array(
                    'type' => 'subheading',
                    'content' => __('微信二维码', 'kratos'),
                ),
                array(
                    'id' => 'g_wechat',
                    'type' => 'switcher',
                    'title' => __('功能开关', 'kratos'),
                    'subtitle' => __('页面右下角浮动显示微信二维码', 'kratos'),
                    'text_on' => __('开启', 'kratos'),
                    'text_off' => __('关闭', 'kratos'),
                ),
                array(
                    'id' => 'g_wechat_img',
                    'type' => 'upload',
                    'title' =>  __('二维码图片', 'kratos'),
                    'library' => 'image',
                    'preview' => true,
                    'subtitle' => __('显示在页面右下角', 'kratos'),
                ),
            ),
            'default' => array(
                'g_wechat' => false,
                'g_wechat_img' => get_template_directory_uri() . '/assets/img/200.png',
            ),
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_basic',
    'title' => __('性能与资源', 'kratos'),
    'icon' => 'fas fa-bolt',
    'fields' => array(
        array(
            'id' => 'g_cdn',
            'type' => 'switcher',
            'title' => __('静态资源加速', 'kratos'),
            'subtitle' => __('主题静态资源改由 jsDelivr 分发', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'g_animate',
            'type' => 'switcher',
            'title' => __('CSS 动画库', 'kratos'),
            'subtitle' => __('加载 animate.css，供正文自定义动画使用', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'g_font_fieldset',
            'type' => 'fieldset',
            'title' => __('自定义字体', 'kratos'),
            'subtitle' => __('全站换用自定义字体（代码块与图标除外）', 'kratos'),
            'fields' => array(
                array(
                    'id' => 'g_font_enable',
                    'type' => 'switcher',
                    'title' => __('功能开关', 'kratos'),
                    'subtitle' => __('是否启用', 'kratos'),
                    'text_on' => __('开启', 'kratos'),
                    'text_off' => __('关闭', 'kratos'),
                ),
                array(
                    'id' => 'g_font_family',
                    'type' => 'text',
                    'title' => __('字体名称', 'kratos'),
                    'subtitle' => __('CSS font-family 值，如 HarmonyOS Sans SC', 'kratos'),
                ),
                array(
                    'id' => 'g_font_url',
                    'type' => 'text',
                    'title' => __('CDN URL', 'kratos'),
                    'subtitle' => __('@font-face 样式表地址；留空则只用系统已装字体', 'kratos'),
                ),
                array(
                    'id' => 'g_font_fallback',
                    'type' => 'text',
                    'title' => __('字体兜底栈', 'kratos'),
                    'subtitle' => __('首选字体缺失时的备用栈，如 -apple-system, sans-serif', 'kratos'),
                ),
            ),
            'default' => array(
                'g_font_enable' => false,
                'g_font_family' => '',
                'g_font_url' => '',
                'g_font_fallback' => 'sans-serif',
            ),
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_basic',
    'title' => __('布局尺寸', 'kratos'),
    'icon' => 'fas fa-ruler-combined',
    'fields' => kratos_opt_companion_only(array(
        array(
            'id' => 'g_main_col',
            'type' => 'slider',
            'title' => __('主体宽度', 'kratos'),
            'subtitle' => __('12 栅格中主体占几列，建议与侧栏之和为 12', 'kratos'),
            'min' => 5,
            'max' => 11,
            'step' => 1,
            'default' => 8,
        ),
        array(
            'id' => 'g_home_sidebar',
            'type' => 'switcher',
            'title' => __('首页显示侧边栏', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_page_sidebar',
            'type' => 'switcher',
            'title' => __('页面显示侧边栏', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_single_sidebar',
            'type' => 'switcher',
            'title' => __('文章页显示侧边栏', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_shuoshuo_sidebar',
            'companion_only' => true,
            'type' => 'switcher',
            'title' => __('说说详情页显示侧边栏', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_sidebar_col',
            'type' => 'slider',
            'title' => __('侧边栏宽度', 'kratos'),
            'subtitle' => __('12 栅格中侧栏占几列，建议与主体之和为 12', 'kratos'),
            'min' => 1,
            'max' => 7,
            'step' => 1,
            'default' => 4,
        ),
        array(
            'id' => 'g_container_max',
            'type' => 'number',
            'title' => __('页面主体最大宽度 (px)', 'kratos'),
            'subtitle' => __('大屏下容器最宽多少，最小 960；留空则不限制', 'kratos'),
            'min' => 960,
            'default' => 1280,
        ),
    )),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_basic',
    'title' => __('性能优化', 'kratos'),
    'icon' => 'fas fa-tachometer-alt',
    'fields' => array(
        array(
            'type' => 'submessage',
            'style' => 'info',
            'content' => __('以下开关只关掉经典主题用不到的资源与轮询，不改变页面内容。若插件依赖被关掉的资源（最常见是 jQuery Migrate），单独关掉对应项即可。', 'kratos'),
        ),
        array(
            'id' => 'g_perf_asset_ondemand',
            'type' => 'switcher',
            'title' => __('页面资源按需加载', 'kratos'),
            'subtitle' => __('灯箱只在正文有图片的页面加载，弹层只在文章页与说说页加载，代码高亮只在正文有代码块时加载', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_perf_block_css',
            'type' => 'switcher',
            'title' => __('卸载区块编辑器前台样式', 'kratos'),
            'subtitle' => __('省掉每页 60–100KB 区块 CSS；用区块编辑器写的文章会自动跳过', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_perf_jquery_migrate',
            'type' => 'switcher',
            'title' => __('移除 jQuery Migrate', 'kratos'),
            'subtitle' => __('只为兼容老写法；若插件报 $.browser 之类错误就关掉', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_perf_jquery_footer',
            'type' => 'switcher',
            'title' => __('jQuery 移到页脚', 'kratos'),
            'subtitle' => __('WordPress 默认把它打印在 <head> 且同步执行，会阻塞首屏渲染', 'kratos'),
            'help'     => __('若有插件在头部就要用 $ 则关掉', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_perf_hints',
            'type' => 'switcher',
            'title' => __('资源域预连接', 'kratos'),
            'subtitle' => __('给已启用的加速域提前建连，省一次 DNS + TLS 往返', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_perf_hints_hosts',
            'type' => 'textarea',
            'title' => __('额外预连接域名', 'kratos'),
            'subtitle' => __('每行一个域名，用于自建 CDN / 图床等主题推导不到的域', 'kratos'),
            'default' => '',
            'dependency' => array('g_perf_hints', '==', 'true'),
        ),
        array(
            'id' => 'g_perf_lcp',
            'type' => 'switcher',
            'title' => __('首屏图片优先加载', 'kratos'),
            'subtitle' => __('首图（通常就是 LCP 元素）优先下载，其余图片保持延迟加载', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_perf_img_responsive',
            'type' => 'switcher',
            'title' => __('图片按屏幕尺寸下发', 'kratos'),
            'subtitle' => __('给缺 srcset 的缩略图与正文图补上多档图源，并按图位真实宽度写 sizes', 'kratos'),
            'help'     => __('手机不再下载整张原图', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_perf_img_mobile_quality',
            'type' => 'select',
            'title' => __('移动端图片画质', 'kratos'),
            'subtitle' => __('手机多为 3 倍屏，取满会和 2x 桌面屏拿同一档大图', 'kratos'),
            'help'     => __('压到 2x 左右肉眼几乎无差别', 'kratos'),
            'options' => array(
                'high' => __('高清 · 3 倍屏取满', 'kratos'),
                'balanced' => __('均衡 · 约 2 倍屏（推荐）', 'kratos'),
                'saver' => __('省流 · 约 1.5 倍屏', 'kratos'),
            ),
            'default' => 'balanced',
            'dependency' => array('g_perf_img_responsive', '==', 'true'),
        ),
        array(
            'id' => 'g_perf_img_cdn_tpl',
            'type' => 'text',
            'title' => __('图床缩放模板', 'kratos'),
            'subtitle' => __('留空则只使用本地已生成的缩略图尺寸', 'kratos'),
            'desc' => __('占位符：<code>{w}</code> 宽 / <code>{h}</code> 高 / <code>{ext}</code> 格式。填写后，本地没有对应尺寸文件的老图也能由图床实时缩放（火山引擎 ImageX 示例：<code>~tplv-服务ID-image:{w}:0.{ext}</code>，具体值以「图片处理配置」里创建的模板为准）。', 'kratos'),
            'default' => '',
            'dependency' => array('g_perf_img_responsive', '==', 'true'),
        ),
        array(
            'id' => 'g_perf_comment_async',
            'type' => 'switcher',
            'title' => __('评论提交后台化', 'kratos'),
            'subtitle' => __('通知邮件与缓存失效改在响应之后做', 'kratos'),
            'help'     => __('开了 SMTP 时能省掉访客 1–5 秒的等待', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_perf_query_lean',
            'type' => 'switcher',
            'title' => __('次级查询瘦身', 'kratos'),
            'subtitle' => __('相关文章、系列、Now 等非分页查询跳过总数统计与无用的缓存预热', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_perf_mobile_no_sidebar',
            'type' => 'switcher',
            'title' => __('移动端不输出侧边栏', 'kratos'),
            'subtitle' => __('按 UA 判定移动端时后端直接跳过侧边栏 HTML 与小工具查询；开启页面缓存请启用移动端分桶', 'kratos'),
            'default' => true,
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_basic',
    'title' => __('图片配置', 'kratos'),
    'icon' => 'fas fa-image',
    'fields' => array(
        array(
            'id' => 'g_logo',
            'type' => 'upload',
            'title' => __('站点 Logo', 'kratos'),
            'library' => 'image',
            'preview' => true,
            'subtitle' => __('留空则显示站点标题', 'kratos'),
        ),
        array(
            'id' => 'g_icon',
            'type' => 'upload',
            'title' =>  __('Favicon 图标', 'kratos'),
            'library' => 'image',
            'preview' => true,
            'subtitle' => __('浏览器标签页与收藏夹图标', 'kratos'),
        ),
        array(
            'id' => 'g_404',
            'type' => 'upload',
            'title' =>  __('404 页面图片', 'kratos'),
            'library' => 'image',
            'preview' => true,
            'default' => get_template_directory_uri() . '/assets/img/404.jpg',
            'subtitle' => __('图片加载失败时的占位图', 'kratos'),
        ),
        array(
            'id' => 'g_nothing',
            'type' => 'upload',
            'title' =>  __('无内容图片', 'kratos'),
            'library' => 'image',
            'preview' => true,
            'default' => get_template_directory_uri() . '/assets/img/nothing.svg',
            'subtitle' => __('搜索无结果或分类为空时显示', 'kratos'),
        ),
        array(
            'id' => 'g_postthumbnail_mode',
            'type' => 'radio',
            'title' => __('默认特色图模式', 'kratos'),
            'subtitle' => __('无特色图、正文也没图时怎么办', 'kratos'),
            'options' => array(
                'image' => __('上传图片', 'kratos'),
                'text'  => __('文字 + 颜色渲染', 'kratos'),
            ),
            'default' => 'image',
        ),
        array(
            'id' => 'g_postthumbnail',
            'type' => 'upload',
            'title' =>  __('默认特色图', 'kratos'),
            'library' => 'image',
            'preview' => true,
            'default' => get_template_directory_uri() . '/assets/img/default.jpg',
            'subtitle' => __('无特色图且正文无图时显示', 'kratos'),
            'dependency' => array('g_postthumbnail_mode', '==', 'image'),
        ),
        array(
            'id' => 'g_postthumbnail_preset',
            'type' => 'image_select',
            'title' => __('渲染预设', 'kratos'),
            'subtitle' => __('占位图的视觉风格', 'kratos'),
            'options' => array(
                'solid'    => array('image' => get_template_directory_uri() . '/assets/img/thumb-ph/solid.svg',    'label' => __('纯色', 'kratos')),
                'gradient' => array('image' => get_template_directory_uri() . '/assets/img/thumb-ph/gradient.svg', 'label' => __('渐变', 'kratos')),
                'retro'    => array('image' => get_template_directory_uri() . '/assets/img/thumb-ph/retro.svg',    'label' => __('复古', 'kratos')),
                'grid'     => array('image' => get_template_directory_uri() . '/assets/img/thumb-ph/grid.svg',     'label' => __('暗黑网格', 'kratos')),
                'notion'   => array('image' => get_template_directory_uri() . '/assets/img/thumb-ph/notion.svg',   'label' => __('Notion 风', 'kratos')),
            ),
            'default' => 'solid',
            'dependency' => array('g_postthumbnail_mode', '==', 'text'),
        ),
        array(
            'id' => 'g_postthumbnail_text_source',
            'type' => 'select',
            'title' => __('文字来源', 'kratos'),
            'options' => array(
                'title_initial'   => __('标题首字（默认）', 'kratos'),
                'title_two'       => __('标题前两字/首词', 'kratos'),
                'title_full'      => __('完整标题（长标题自动折行）', 'kratos'),
                'category'        => __('分类名', 'kratos'),
                'custom'          => __('自定义固定字符', 'kratos'),
            ),
            'default' => 'title_initial',
            'dependency' => array('g_postthumbnail_mode', '==', 'text'),
        ),
        array(
            'id' => 'g_postthumbnail_text_custom',
            'type' => 'text',
            'title' => __('自定义文字', 'kratos'),
            'subtitle' => __('建议不超过 4 个字', 'kratos'),
            'default' => 'Kratos-plus',
            'dependency' => array('g_postthumbnail_text_source|g_postthumbnail_mode', '==|==', 'custom|text'),
        ),
        array(
            'id' => 'g_postthumbnail_bg_mode',
            'type' => 'select',
            'title' => __('底色模式', 'kratos'),
            'subtitle' => __('仅 Solid 预设生效，其他预设自带底色', 'kratos'),
            'options' => array(
                'hash'  => __('哈希调色板（按文章稳定生成）', 'kratos'),
                'fixed' => __('固定色', 'kratos'),
            ),
            'default' => 'hash',
            'dependency' => array('g_postthumbnail_mode|g_postthumbnail_preset', '==|==', 'text|solid'),
        ),
        array(
            'id' => 'g_postthumbnail_bg_fixed',
            'type' => 'color',
            'title' => __('固定底色', 'kratos'),
            'default' => '#5B8DEF',
            'dependency' => array('g_postthumbnail_mode|g_postthumbnail_preset|g_postthumbnail_bg_mode', '==|==|==', 'text|solid|fixed'),
        ),
        array(
            'id' => 'g_postthumbnail_palette',
            'type' => 'select',
            'title' => __('调色板', 'kratos'),
            'options' => array(
                'material' => __('Material（明亮活泼）', 'kratos'),
                'pastel'   => __('Pastel（马卡龙）', 'kratos'),
                'morandi'  => __('Morandi（莫兰迪灰调）', 'kratos'),
                'retro'    => __('Retro（复古土色）', 'kratos'),
                'ink'      => __('Ink（水墨深色）', 'kratos'),
            ),
            'default' => 'material',
            'dependency' => array('g_postthumbnail_mode|g_postthumbnail_preset', '==|any', 'text|solid,gradient,notion'),
        ),
        array(
            'id' => 'g_postthumbnail_fg_mode',
            'type' => 'select',
            'title' => __('文字颜色', 'kratos'),
            'options' => array(
                'auto'  => __('自动（按底色亮度选黑/白）', 'kratos'),
                'white' => __('白色', 'kratos'),
                'black' => __('黑色', 'kratos'),
            ),
            'default' => 'auto',
            'dependency' => array('g_postthumbnail_mode', '==', 'text'),
        ),
        array(
            'id' => 'g_postthumbnail_font',
            'type' => 'select',
            'title' => __('字体族', 'kratos'),
            'options' => array(
                'sans'  => __('无衬线', 'kratos'),
                'serif' => __('衬线（Georgia/宋体）', 'kratos'),
                'mono'  => __('等宽', 'kratos'),
            ),
            'default' => 'sans',
            'dependency' => array('g_postthumbnail_mode', '==', 'text'),
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_basic',
    'title' => __('首页轮播', 'kratos'),
    'icon' => 'fas fa-images',
    'fields' => array(
        array(
            'id' => 'g_carousel',
            'type' => 'switcher',
            'title' => __('功能开关', 'kratos'),
            'subtitle' => __('首页顶部显示轮播图', 'kratos'),
            'text_on' => __('开启', 'kratos'),
            'text_off' => __('关闭', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'carousel_group',
            'type' => 'group',
            'title' => '首页轮播',
            'subtitle' => '点击添加轮播内容，最多添加 7 个轮播内容',
            'min' => 1,
            'max' => 7,
            'fields' => array(
                array(
                    'id' => 'c_id',
                    'type' => 'text',
                    'title' =>  __('唯一标识', 'kratos'),
                    'subtitle' =>  __('仅用于识别，可作备注', 'kratos'),
                ),
                array(
                    'id' => 'c_img',
                    'type' => 'upload',
                    'title' => __('轮播图片', 'kratos'),
                    'subtitle' =>  __('可填图片链接，也可上传', 'kratos'),
                    'library' => 'image',
                    'preview' => true,
                ),
                array(
                    'id' => 'c_url',
                    'type' => 'text',
                    'title' =>  __('网址链接', 'kratos'),
                    'subtitle' =>  __('需含协议头的完整地址', 'kratos'),
                ),
                array(
                    'id' => 'c_title',
                    'type' => 'text',
                    'title' =>  __('轮播标题', 'kratos'),
                    'subtitle' =>  __('选填，留空则不显示', 'kratos'),
                ),
                array(
                    'id' => 'c_subtitle',
                    'type' => 'textarea',
                    'title' =>  __('轮播简介', 'kratos'),
                    'subtitle' =>  __('选填，留空则不显示', 'kratos'),
                ),
                array(
                    'id' => 'c_color',
                    'type' => 'color',
                    'default' => '#000',
                    'title' =>  __('文字颜色', 'kratos'),
                    'subtitle' => __('标题与简介的文字颜色', 'kratos'),
                ),
            ),
        ),
    )
));

CSF::createSection($prefix, array(
    'id' => 'kp_skin',
    'title' => __('皮肤与配色', 'kratos'),
    'icon' => 'fas fa-palette',
));

CSF::createSection($prefix, array(
    'parent' => 'kp_skin',
    'title' => __('每日皮肤', 'kratos'),
    'icon' => 'fas fa-palette',
    'fields' => kratos_opt_companion_only(array(
        array(
            'id' => 'g_weekday_skin_mode',
            'type' => 'button_set',
            'title' => __('皮肤模式', 'kratos'),
            'subtitle' => __('off 默认外观；auto 按访客时区每天换一套；locked 锁定一套。暗夜模式优先级更高。', 'kratos'),
            'options' => array(
                'off'    => __('关闭', 'kratos'),
                'auto'   => __('按星期自动切换', 'kratos'),
                'locked' => __('锁定单一皮肤', 'kratos'),
            ),
            'default' => 'off',
        ),
        array(
            'id' => 'g_weekday_skin_locked',
            'type' => 'select',
            'title' => __('锁定皮肤', 'kratos'),
            'subtitle' => __('仅锁定模式下生效', 'kratos'),
            'options' => array(
                'mon'       => __('周一 · 清玻', 'kratos'),
                'tue'       => __('周二 · 拼贴', 'kratos'),
                'wed'       => __('周三 · 凝脂', 'kratos'),
                'thu'       => __('周四 · 素白', 'kratos'),
                'fri'       => __('周五 · 琥珀', 'kratos'),
                'sat'       => __('周六 · 海滨', 'kratos'),
                'sun'       => __('周日 · 金辉', 'kratos'),
                'parchment' => __('温色 · 羊皮', 'kratos'),
                'silk'      => __('笺页 · 黄绢', 'kratos'),
                'vermilion' => __('喜庆 · 朱砂', 'kratos'),
                'morandi'   => __('柔和 · 莫兰迪', 'kratos'),
                'mist'      => __('清新 · 莫兰迪雾霭', 'kratos'),
                'linen'     => __('暖调 · 莫兰迪亚麻', 'kratos'),
                'porcelain' => __('清雅 · 莫兰迪青瓷', 'kratos'),
                'lavender'  => __('柔美 · 莫兰迪薰衣草', 'kratos'),
                'retro'     => __('复古 · 牛皮纸', 'kratos'),
                'web1998'   => __('复古 · 千禧网页', 'kratos'),
                'ebook'     => __('电子书 · 纸墨', 'kratos'),
                'bookfold'  => __('书卷 · 半开卷', 'kratos'),
                'bourse'    => __('金融 · 盘口', 'kratos'),
            ),
            'default' => 'mon',
            'dependency' => array('g_weekday_skin_mode', '==', 'locked'),
        ),
        array(
            'id' => 'g_weekday_skin_switcher',
            'type' => 'switcher',
            'title' => __('前端皮肤切换器', 'kratos'),
            'subtitle' => __('页脚工具栈多一个「皮肤」按钮，访客可自行切换。', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'g_weekday_skin_cmdk_hint',
            'companion_only' => true,
            'type' => 'content',
            'content' => '<div style="padding:10px 12px;background:#eef4fb;border:1px solid #cfe0f2;border-radius:8px;line-height:1.8;color:#3f5f80;">'
                . __('命令面板里的皮肤分组在 <strong>全站配置 → 命令面板 → 展示皮肤切换</strong>，与上面的页脚按钮相互独立 —— 只开命令面板那一项，也能让访客选皮肤并在下次访问时保持。', 'kratos')
                . '</div>',
        ),
    )),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_skin',
    'title' => __('暗夜模式', 'kratos'),
    'icon' => 'fas fa-moon',
    'fields' => kratos_opt_companion_only(array(
        array(
            'id' => 'g_darkmode',
            'type' => 'switcher',
            'title' => __('功能开关', 'kratos'),
            'subtitle' => __('含时间段自动切换、跟随系统与手动切换', 'kratos'),
            'text_on' => __('开启', 'kratos'),
            'text_off' => __('关闭', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'g_darkmode_default',
            'type' => 'button_set',
            'title' => __('默认模式', 'kratos'),
            'subtitle' => __('首次访问、尚未手动切换时的呈现', 'kratos'),
            'options' => array(
                'light'    => __('浅色', 'kratos'),
                'dark'     => __('暗色', 'kratos'),
                'auto'     => __('跟随系统', 'kratos'),
                'schedule' => __('按时间段', 'kratos'),
            ),
            'default' => 'light',
            'dependency' => array('g_darkmode', '==', 'true'),
        ),
        array(
            'id' => 'g_darkmode_start',
            'type' => 'text',
            'title' => __('暗色开始时间', 'kratos'),
            'subtitle' => __('24 小时制，如 19:00', 'kratos'),
            'default' => '19:00',
            'placeholder' => '19:00',
            'attributes' => array(
                'type' => 'time',
            ),
            'dependency' => array('g_darkmode|g_darkmode_default', '==|==', 'true|schedule'),
        ),
        array(
            'id' => 'g_darkmode_end',
            'type' => 'text',
            'title' => __('暗色结束时间', 'kratos'),
            'subtitle' => __('24 小时制，如 07:00；小于开始时间即视为跨午夜', 'kratos'),
            'default' => '07:00',
            'placeholder' => '07:00',
            'attributes' => array(
                'type' => 'time',
            ),
            'dependency' => array('g_darkmode|g_darkmode_default', '==|==', 'true|schedule'),
        ),
        array(
            'id' => 'g_darkmode_toggle',
            'type' => 'switcher',
            'title' => __('前台切换按钮', 'kratos'),
            'subtitle' => __('右下角显示明/暗切换按钮；访客的选择存在其浏览器本地', 'kratos'),
            'text_on' => __('显示', 'kratos'),
            'text_off' => __('隐藏', 'kratos'),
            'default' => true,
            'dependency' => array('g_darkmode', '==', 'true'),
        ),
        array(
            'id' => 'g_darkmode_cmdk_hint',
            'companion_only' => true,
            'type' => 'content',
            'content' => '<div style="padding:10px 12px;background:#eef4fb;border:1px solid #cfe0f2;border-radius:8px;line-height:1.8;color:#3f5f80;">'
                . __('命令面板里的「切换暗色 / 亮色」入口在 <strong>全站配置 → 命令面板 → 展示暗色切换</strong>，与上面的页脚按钮相互独立 —— 隐藏了页脚按钮，命令面板依然可以切换。', 'kratos')
                . '</div>',
            'dependency' => array('g_darkmode', '==', 'true'),
        ),
        array(
            'id' => 'g_darkmode_remember_days',
            'type' => 'number',
            'title' => __('用户偏好记住天数', 'kratos'),
            'subtitle' => __('访客选择的保留天数，0 为永久', 'kratos'),
            'min' => 0,
            'max' => 365,
            'default' => 30,
            'dependency' => array('g_darkmode|g_darkmode_toggle', '==|==', 'true|true'),
        ),
    )),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_skin',
    'title' => __('颜色配置', 'kratos'),
    'icon' => 'fas fa-fill-drip',
    'fields' => array(
        array(
            'id' => 'g_background',
            'type' => 'color',
            'default' => '#f5f5f5',
            'title' =>  __('全站背景颜色', 'kratos'),
            'subtitle' => __('页面背景色', 'kratos'),
        ),
        array(
            'id' => 'g_nav',
            'type' => 'color',
            'default' => '#ffffff',
            'title' =>  __('导航栏文字颜色', 'kratos'),
            'subtitle' => __('导航栏标题与一级菜单的文字色', 'kratos'),
        ),
        array(
            'id' => 'g_chrome',
            'type' => 'color',
            'default' => '#282a2c',
            'title' =>  __('Chrome 导航栏颜色', 'kratos'),
            'subtitle' => __('移动端浏览器地址栏配色', 'kratos'),
        ),
    ),
));

CSF::createSection($prefix, array(
    'id' => 'kp_chrome',
    'title' => __('顶部与页脚', 'kratos'),
    'icon' => 'fas fa-window-maximize',
));

CSF::createSection($prefix, array(
    'parent' => 'kp_chrome',
    'title' => __('顶部 · 图片导航', 'kratos'),
    'icon' => 'fas fa-file-image',
    'fields' => array(
        array(
            'id' => 'top_img_switch',
            'type' => 'switcher',
            'title' => __('图片导航', 'kratos'),
            'subtitle' => __('导航区用背景图', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'top_img',
            'type' => 'upload',
            'title' =>  __('顶部图片', 'kratos'),
            'library' => 'image',
            'preview' => true,
            'default' => get_template_directory_uri() . '/assets/img/background.jpg',
        ),
        array(
            'id' => 'top_title',
            'type' => 'text',
            'title' => __('图片标题', 'kratos'),
            'default' => __('Kratos-plus', 'kratos'),
        ),
        array(
            'id' => 'top_describe',
            'type' => 'text',
            'title' => __('标题描述', 'kratos'),
            'default' => __('专注于用户阅读体验的响应式博客主题', 'kratos'),
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_chrome',
    'title' => __('顶部 · 颜色导航', 'kratos'),
    'icon' => 'fas fa-swatchbook',
    'fields' => array(
        array(
            'id' => 'top_color',
            'type' => 'color',
            'default' => '#24292e',
            'title' =>  __('颜色导航', 'kratos'),
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_chrome',
    'title' => __('顶部 · 导航吸顶', 'kratos'),
    'icon' => 'fas fa-thumbtack',
    'fields' => array(
        array(
            'type' => 'subheading',
            'content' => __('向下滚动时导航固定在顶部，可按设备分别开启。', 'kratos'),
        ),
        array(
            'id' => 'nav_sticky_pc',
            'type' => 'switcher',
            'title' => __('PC 端吸顶', 'kratos'),
            'subtitle' => __('桌面端（≥ 992px）', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'nav_sticky_pad',
            'type' => 'switcher',
            'title' => __('平板端吸顶', 'kratos'),
            'subtitle' => __('平板（768 ~ 991px）', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'nav_sticky_mobile',
            'type' => 'switcher',
            'title' => __('手机端吸顶', 'kratos'),
            'subtitle' => __('手机（< 768px）', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'nav_sticky_bg',
            'type' => 'color',
            'title' => __('吸顶背景色（默认主题）', 'kratos'),
            'subtitle' => __('仅默认外观下生效；启用皮肤或暗夜时跟随皮肤配色。', 'kratos'),
            'default' => '#24292e',
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_chrome',
    'title' => __('自定义代码', 'kratos'),
    'icon' => 'fas fa-code',
    'fields' => array(
        array(
            'type' => 'subheading',
            'content' => __('原样注入到前台页面。仅在需要接入第三方统计、验证代码、A/B 脚本等场景时使用；填错会影响前台渲染。留空即关闭。', 'kratos'),
        ),
        array(
            'id' => 'g_custom_head_code',
            'type' => 'textarea',
            'title' => __('前台 Head 代码', 'kratos'),
            'subtitle' => __('输出到前台 &lt;/head&gt; 之前（wp_head 尾部）', 'kratos'),
            'sanitize' => false,
            'attributes' => array(
                'rows' => 8,
                'style' => 'font-family:Consolas,Monaco,monospace;',
                'placeholder' => "<!-- 例如：统计 / 站点验证 -->\n<meta name=\"baidu-site-verification\" content=\"xxxxx\" />",
            ),
        ),
        array(
            'id' => 'g_custom_footer_code',
            'type' => 'textarea',
            'title' => __('前台 Footer 代码', 'kratos'),
            'subtitle' => __('输出到前台 &lt;/body&gt; 之前（wp_footer 尾部）', 'kratos'),
            'sanitize' => false,
            'attributes' => array(
                'rows' => 8,
                'style' => 'font-family:Consolas,Monaco,monospace;',
                'placeholder' => "<!-- 例如：客服组件 / 异步脚本 -->\n<script>/* your code */</script>",
            ),
        ),
        array(
            'id' => 'g_custom_code_admin_only',
            'type' => 'switcher',
            'title' => __('仅登录用户可见', 'kratos'),
            'subtitle' => __('调试期使用：仅在当前用户已登录时注入上述代码', 'kratos'),
            'default' => false,
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_chrome',
    'title' => __('页脚 · 社交图标', 'kratos'),
    'icon' => 'fas fa-share-alt',
    'fields' => array(
        array(
            'id' => 's_social_fieldset',
            'type' => 'fieldset',
            'fields' => array(
                array(
                    'type' => 'subheading',
                    'content' => __('国内平台', 'kratos'),
                ),
                array(
                    'id' => 's_sina_url',
                    'type' => 'text',
                    'title' => __('新浪微博', 'kratos'),
                    'placeholder' => __('https://weibo.com/xxxxx', 'kratos'),
                ),
                array(
                    'id' => 's_bilibili_url',
                    'type' => 'text',
                    'title' => __('哔哩哔哩', 'kratos'),
                    'placeholder' => __('https://space.bilibili.com/xxxxx', 'kratos'),
                ),
                array(
                    'id' => 's_coding_url',
                    'type' => 'text',
                    'title' => __('CODING', 'kratos'),
                    'placeholder' => __('https://xxxxx.coding.net/u/xxxxx', 'kratos'),
                ),
                array(
                    'id' => 's_gitee_url',
                    'type' => 'text',
                    'title' => __('码云', 'kratos'),
                    'placeholder' => __('https://gitee.com/xxxxx', 'kratos'),
                ),
                array(
                    'id' => 's_douban_url',
                    'type' => 'text',
                    'title' => __('豆瓣', 'kratos'),
                    'placeholder' => __('https://www.douban.com/people/xxxxx', 'kratos'),
                ),
            ),
        ),
        array(
            'id' => 's_social_fieldset',
            'type' => 'fieldset',
            'fields' => array(
                array(
                    'type' => 'subheading',
                    'content' => __('海外平台', 'kratos'),
                ),
                array(
                    'id' => 's_twitter_url',
                    'type' => 'text',
                    'title' => __('Twitter', 'kratos'),
                    'placeholder' => __('https://twitter.com/xxxxx', 'kratos'),
                ),
                array(
                    'id' => 's_telegram_url',
                    'type' => 'text',
                    'title' => __('Telegram', 'kratos'),
                    'placeholder' => __('https://t.me/xxxxx', 'kratos'),
                ),
                array(
                    'id' => 's_linkedin_url',
                    'type' => 'text',
                    'title' => __('LinkedIn', 'kratos'),
                    'placeholder' => __('https://www.linkedin.com/in/xxxxx', 'kratos'),
                ),
                array(
                    'id' => 's_youtube_url',
                    'type' => 'text',
                    'title' => __('YouTube', 'kratos'),
                    'placeholder' => __('https://www.youtube.com/channel/xxxxx', 'kratos'),
                ),
                array(
                    'id' => 's_github_url',
                    'type' => 'text',
                    'title' => __('Github', 'kratos'),
                    'placeholder' => __('https://github.com/xxxxx', 'kratos'),
                ),
                array(
                    'id' => 's_stackflow_url',
                    'type' => 'text',
                    'title' => __('Stack Overflow', 'kratos'),
                    'placeholder' => __('https://stackoverflow.com/users/xxxxx', 'kratos'),
                ),
            ),
        ),
        array(
            'id' => 's_social_fieldset',
            'type' => 'fieldset',
            'fields' => array(
                array(
                    'type' => 'subheading',
                    'content' => __('其他', 'kratos'),
                ),
                array(
                    'id' => 's_email_url',
                    'type' => 'text',
                    'title' => __('电子邮箱', 'kratos'),
                    'placeholder' => __('mailto:xxxxx@example.com', 'kratos'),
                ),
            ),
            'default' => array(
                "s_sina_url" => "",
                "s_bilibili_url" => "",
                "s_coding_url" => "",
                "s_gitee_url" => "",
                "s_douban_url" => "",
                "s_twitter_url" => "",
                "s_telegram_url" => "",
                "s_linkedin_url" => "",
                "s_youtube_url" => "",
                "s_github_url" => "",
                "s_stackflow_url" => "",
                "s_email_url" => ""
            ),
        ),
        array(
            'type' => 'subheading',
            'content' => __('自定义图标', 'kratos'),
        ),
        array(
            'id' => 's_social_custom',
            'type' => 'group',
            'title' => __('自定义社交图标', 'kratos'),
            'subtitle' => __('预置平台之外可自行追加，显示在预置图标之后。', 'kratos'),
            'button_title' => __('添加图标', 'kratos'),
            'accordion_title_prefix' => __('图标', 'kratos'),
            'accordion_title_number' => true,
            'fields' => array(
                array(
                    'id' => 'title',
                    'type' => 'text',
                    'title' => __('名称', 'kratos'),
                    'subtitle' => __('用作悬停提示与无障碍标签', 'kratos'),
                ),
                array(
                    'id' => 'url',
                    'type' => 'text',
                    'title' => __('链接', 'kratos'),
                    'placeholder' => 'https://example.com',
                ),
                array(
                    'id' => 'icon_type',
                    'type' => 'button_set',
                    'title' => __('图标类型', 'kratos'),
                    'options' => array(
                        'fontawesome' => __('Font Awesome', 'kratos'),
                        'image' => __('图片', 'kratos'),
                    ),
                    'default' => 'fontawesome',
                ),
                array(
                    'id' => 'icon',
                    'type' => 'icon',
                    'title' => __('图标', 'kratos'),
                    'subtitle' => __('从 Font Awesome 图标库选择', 'kratos'),
                    'dependency' => array('icon_type', '==', 'fontawesome'),
                ),
                array(
                    'id' => 'icon_image',
                    'type' => 'upload',
                    'title' => __('图片', 'kratos'),
                    'subtitle' => __('建议 32×32 以上的正方形透明 PNG/SVG', 'kratos'),
                    'library' => 'image',
                    'preview' => true,
                    'dependency' => array('icon_type', '==', 'image'),
                ),
            ),
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_chrome',
    'title' => __('页脚 · 备案信息', 'kratos'),
    'icon' => 'fas fa-shield-alt',
    'fields' => array(
        array(
            'id' => 's_icp',
            'type' => 'text',
            'title' => __('工信部备案信息', 'kratos'),
            'subtitle' => __('查询入口：<a target="_blank" href="https://beian.miit.gov.cn/">工信部政务服务平台</a>', 'kratos'),
            'placeholder' => __('冀ICP证XXXXXX号', 'kratos'),
        ),
        array(
            'id' => 's_gov',
            'type' => 'text',
            'title' => __('公安备案信息', 'kratos'),
            'subtitle' => __('查询入口：<a target="_blank" href="http://www.beian.gov.cn/">全国互联网安全管理服务平台</a>', 'kratos'),
            'placeholder' => __('冀公网安备 XXXXXXXXXXXXX 号', 'kratos'),
        ),
        array(
            'id' => 's_gov_link',
            'type' => 'text',
            'title' => __('公安备案链接', 'kratos'),
            'subtitle' => __('查询入口：<a target="_blank" href="http://www.beian.gov.cn/">全国互联网安全管理服务平台</a>', 'kratos'),
            'placeholder' => __('http://www.beian.gov.cn/portal/registerSystemInfo?recordcode=xxxxx', 'kratos'),
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_chrome',
    'title' => __('页脚 · 版权信息', 'kratos'),
    'icon' => 'fas fa-copyright',
    'fields' => array(
        array(
            'id' => 's_copyright',
            'type' => 'textarea',
            'title' => __('版权信息', 'kratos'),
            'subtitle' => __('支持占位符：<code>{year}</code> 当前年份，<code>{sitename}</code> 站点名称', 'kratos'),
            'default' => 'COPYRIGHT © {year} {sitename}. ALL RIGHTS RESERVED.',
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_chrome',
    'title' => __('登录页', 'kratos'),
    'icon' => 'fas fa-sign-in-alt',
    'fields' => array(
        array(
            'type' => 'subheading',
            'content' => __('功能开关', 'kratos'),
        ),
        array(
            'id' => 'g_login_enable',
            'type' => 'switcher',
            'title' => __('启用自定义登录页', 'kratos'),
            'subtitle' => __('接管 wp-login.php 换成双栏简洁风', 'kratos'),
            'help'     => __('关闭则用 WordPress 默认页', 'kratos'),
            'text_on' => __('开启', 'kratos'),
            'text_off' => __('关闭', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_login_register_show',
            'type' => 'switcher',
            'title' => __('显示注册 Tab', 'kratos'),
            'subtitle' => __('显示「注册」入口，仍受 WordPress 注册开关约束', 'kratos'),
            'text_on' => __('显示', 'kratos'),
            'text_off' => __('隐藏', 'kratos'),
            'default' => true,
            'dependency' => array('g_login_enable', '==', 'true'),
        ),
        array(
            'type' => 'subheading',
            'content' => __('左侧品牌栏', 'kratos'),
        ),
        array(
            'id' => 'g_login_brand_show',
            'type' => 'switcher',
            'title' => __('显示品牌栏', 'kratos'),
            'subtitle' => __('关闭则为单栏居中卡片', 'kratos'),
            'text_on' => __('显示', 'kratos'),
            'text_off' => __('隐藏', 'kratos'),
            'default' => true,
            'dependency' => array('g_login_enable', '==', 'true'),
        ),
        array(
            'id' => 'g_login_brand_eyebrow',
            'type' => 'text',
            'title' => __('眼眉小标', 'kratos'),
            'subtitle' => __('标题上方的小字，自动转大写并加字距', 'kratos'),
            'default' => 'WELCOME · 欢迎回来',
            'dependency' => array('g_login_enable|g_login_brand_show', '==|==', 'true|true'),
        ),
        array(
            'id' => 'g_login_brand_title',
            'type' => 'textarea',
            'title' => __('主标题', 'kratos'),
            'subtitle' => __('支持 HTML，&lt;em&gt; 内的文字显示为主色斜体', 'kratos'),
            'default' => '在这里，<em>写下</em><br>属于你的每日思绪。',
            'dependency' => array('g_login_enable|g_login_brand_show', '==|==', 'true|true'),
        ),
        array(
            'id' => 'g_login_brand_desc',
            'type' => 'textarea',
            'title' => __('描述段落', 'kratos'),
            'default' => 'Kratos-plus 是一款为写作者打造的 WordPress 主题，简洁、有序、可自定义。登录后开始你的创作之旅。',
            'dependency' => array('g_login_enable|g_login_brand_show', '==|==', 'true|true'),
        ),
        array(
            'id' => 'g_login_brand_bg',
            'type' => 'upload',
            'title' => __('背景图（可选）', 'kratos'),
            'subtitle' => __('品牌栏底图；留空则用默认网格纹理 + 渐变', 'kratos'),
            'default' => '',
            'dependency' => array('g_login_enable|g_login_brand_show', '==|==', 'true|true'),
        ),
        array(
            'type' => 'subheading',
            'content' => __('底部数据条', 'kratos'),
        ),
        array(
            'type' => 'content',
            'content' => __('<p style="color:#8a8a8a;margin:0 0 12px;font-size:12px;">数值可用动态令牌，展示时自动替换：<code>{posts}</code> 文章 · <code>{tags}</code> 标签 · <code>{comments}</code> 评论 · <code>{users}</code> 用户；也可直接填静态文本。</p>', 'kratos'),
            'dependency' => array('g_login_enable|g_login_brand_show', '==|==', 'true|true'),
        ),
        array(
            'id' => 'g_login_stat_1_show',
            'type' => 'switcher',
            'title' => __('数据 1 · 显示', 'kratos'),
            'text_on' => __('显示', 'kratos'),
            'text_off' => __('隐藏', 'kratos'),
            'default' => true,
            'dependency' => array('g_login_enable|g_login_brand_show', '==|==', 'true|true'),
        ),
        array(
            'id' => 'g_login_stat_1_value',
            'type' => 'text',
            'title' => __('数据 1 · 数值', 'kratos'),
            'default' => '{posts}',
            'dependency' => array('g_login_enable|g_login_brand_show|g_login_stat_1_show', '==|==|==', 'true|true|true'),
        ),
        array(
            'id' => 'g_login_stat_1_label',
            'type' => 'text',
            'title' => __('数据 1 · 说明', 'kratos'),
            'default' => 'ARTICLES',
            'dependency' => array('g_login_enable|g_login_brand_show|g_login_stat_1_show', '==|==|==', 'true|true|true'),
        ),
        array(
            'id' => 'g_login_stat_2_show',
            'type' => 'switcher',
            'title' => __('数据 2 · 显示', 'kratos'),
            'text_on' => __('显示', 'kratos'),
            'text_off' => __('隐藏', 'kratos'),
            'default' => true,
            'dependency' => array('g_login_enable|g_login_brand_show', '==|==', 'true|true'),
        ),
        array(
            'id' => 'g_login_stat_2_value',
            'type' => 'text',
            'title' => __('数据 2 · 数值', 'kratos'),
            'default' => '{tags}',
            'dependency' => array('g_login_enable|g_login_brand_show|g_login_stat_2_show', '==|==|==', 'true|true|true'),
        ),
        array(
            'id' => 'g_login_stat_2_label',
            'type' => 'text',
            'title' => __('数据 2 · 说明', 'kratos'),
            'default' => 'TAGS',
            'dependency' => array('g_login_enable|g_login_brand_show|g_login_stat_2_show', '==|==|==', 'true|true|true'),
        ),
        array(
            'id' => 'g_login_stat_3_show',
            'type' => 'switcher',
            'title' => __('数据 3 · 显示', 'kratos'),
            'text_on' => __('显示', 'kratos'),
            'text_off' => __('隐藏', 'kratos'),
            'default' => true,
            'dependency' => array('g_login_enable|g_login_brand_show', '==|==', 'true|true'),
        ),
        array(
            'id' => 'g_login_stat_3_value',
            'type' => 'text',
            'title' => __('数据 3 · 数值', 'kratos'),
            'default' => '{comments}',
            'dependency' => array('g_login_enable|g_login_brand_show|g_login_stat_3_show', '==|==|==', 'true|true|true'),
        ),
        array(
            'id' => 'g_login_stat_3_label',
            'type' => 'text',
            'title' => __('数据 3 · 说明', 'kratos'),
            'default' => 'COMMENTS',
            'dependency' => array('g_login_enable|g_login_brand_show|g_login_stat_3_show', '==|==|==', 'true|true|true'),
        ),
        array(
            'type' => 'subheading',
            'content' => __('底部小字', 'kratos'),
        ),
        array(
            'id' => 'g_login_footer_note',
            'type' => 'text',
            'title' => __('页脚版权文本', 'kratos'),
            'subtitle' => __('卡片底部的小字，留空则不显示', 'kratos'),
            'default' => '© Kratos-plus · 由 Dylan Li 二次开发',
            'dependency' => array('g_login_enable', '==', 'true'),
        ),
    ),
));

CSF::createSection($prefix, array(
    'id' => 'kp_post',
    'title' => __('文章与阅读', 'kratos'),
    'icon' => 'fas fa-file-alt',
));

CSF::createSection($prefix, array(
    'parent' => 'kp_post',
    'title' => __('文章配置', 'kratos'),
    'icon' => 'fas fa-file-alt',
    'fields' => array(
        array(
            'id' => 'g_post_comments',
            'type' => 'switcher',
            'title' => __('评论数量展示', 'kratos'),
            'subtitle' => __('列表与文章页显示评论数', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_post_views',
            'type' => 'switcher',
            'title' => __('热度数量展示', 'kratos'),
            'subtitle' => __('列表与文章页显示热度（浏览量）', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_post_loves',
            'type' => 'switcher',
            'title' => __('点赞数量展示', 'kratos'),
            'subtitle' => __('列表与文章页显示点赞数', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_post_author',
            'type' => 'switcher',
            'title' => __('作者名称展示', 'kratos'),
            'subtitle' => __('列表显示作者名', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_post_copyright',
            'type' => 'switcher',
            'title' => __('版权声明', 'kratos'),
            'subtitle' => __('文章末尾与 RSS 输出「除非注明，否则均为……原创文章」及本文链接', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_single_navi_same_term',
            'type' => 'switcher',
            'title' => __('上下篇仅限同分类', 'kratos'),
            'subtitle' => __('开启：只在同分类内查找上一篇/下一篇；关闭：按发布时间在全站相邻', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_article_lightgallery',
            'type' => 'switcher',
            'title' => __('文章图片灯箱', 'kratos'),
            'subtitle' => __('文章正文内的图片点击放大', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_cc_fieldset',
            'type' => 'fieldset',
            'fields' => array(
                array(
                    'type' => 'subheading',
                    'content' => __('知识共享协议', 'kratos'),
                ),
                array(
                    'id' => 'g_cc_switch',
                    'type' => 'switcher',
                    'title' => __('功能开关', 'kratos'),
                    'subtitle' => __('文章末尾显示版权协议声明', 'kratos'),
                    'text_on' => __('开启', 'kratos'),
                    'text_off' => __('关闭', 'kratos'),
                ),
                array(
                    'id' => 'g_cc',
                    'type' => 'select',
                    'title' => __('协议名称', 'kratos'),
                    'subtitle' => __('采用的 CC 协议', 'kratos'),
                    'options' => array(
                        'one' => __('知识共享署名 4.0 国际许可协议', 'kratos'),
                        'two' => __('知识共享署名-非商业性使用 4.0 国际许可协议', 'kratos'),
                        'three' => __('知识共享署名-禁止演绎 4.0 国际许可协议', 'kratos'),
                        'four' => __('知识共享署名-非商业性使用-禁止演绎 4.0 国际许可协议', 'kratos'),
                        'five' => __('知识共享署名-相同方式共享 4.0 国际许可协议', 'kratos'),
                        'six' => __('知识共享署名-非商业性使用-相同方式共享 4.0 国际许可协议', 'kratos'),
                    ),
                ),
            ),
            'default' => array(
                'g_cc_switch' => false,
                'g_cc' => 'one',
            ),
        ),
        array(
            'id' => 'g_article_fieldset',
            'type' => 'fieldset',
            'fields' => array(
                array(
                    'type' => 'subheading',
                    'content' => __('文章 HOT 标签', 'kratos'),
                ),
                array(
                    'id' => 'g_article_comment',
                    'type' => 'text',
                    'title' => __('评论数', 'kratos'),
                    'subtitle' => __('评论数达到此值即标 HOT', 'kratos'),
                ),
                array(
                    'id' => 'g_article_love',
                    'type' => 'text',
                    'title' => __('点赞数', 'kratos'),
                    'subtitle' => __('点赞数达到此值即标 HOT', 'kratos'),
                ),
            ),
            'default' => array(
                'g_article_comment' => '20',
                'g_article_love' => '200',
            ),
        ),
        array(
            'id' => 'g_donate_fieldset',
            'type' => 'fieldset',
            'fields' => array(
                array(
                    'type' => 'subheading',
                    'content' => __('文章打赏', 'kratos'),
                ),
                array(
                    'id' => 'g_donate',
                    'type' => 'switcher',
                    'title' => __('功能开关', 'kratos'),
                    'subtitle' => __('文章末尾显示打赏区', 'kratos'),
                    'text_on' => __('开启', 'kratos'),
                    'text_off' => __('关闭', 'kratos'),
                ),
                array(
                    'id' => 'g_donate_wechat',
                    'type' => 'upload',
                    'title' =>  __('微信二维码', 'kratos'),
                    'library' => 'image',
                    'preview' => true,
                ),
                array(
                    'id' => 'g_donate_alipay',
                    'type' => 'upload',
                    'title' =>  __('支付宝二维码', 'kratos'),
                    'library' => 'image',
                    'preview' => true,
                ),
            ),
            'default' => array(
                'g_donate' => false,
                'g_donate_wechat' => get_template_directory_uri() . '/assets/img/200.png',
                'g_donate_alipay' => get_template_directory_uri() . '/assets/img/200.png',
            ),
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_post',
    'title' => __('阅读增强', 'kratos'),
    'icon' => 'fas fa-book-reader',
    'fields' => array(
        array(
            'type' => 'subheading',
            'content' => __('阅读进度条', 'kratos'),
        ),
        array(
            'id' => 'g_read_progress_enabled',
            'type' => 'switcher',
            'title' => __('功能开关', 'kratos'),
            'subtitle' => __('文章页顶部随滚动增长的进度条', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_read_progress_color_mode',
            'type' => 'button_set',
            'title' => __('颜色方案', 'kratos'),
            'subtitle' => __('「跟随皮肤」取当前皮肤的强调色，随每日皮肤自动变化', 'kratos'),
            'options' => array(
                'skin'   => __('跟随皮肤', 'kratos'),
                'custom' => __('自定义', 'kratos'),
            ),
            'default' => 'skin',
            'dependency' => array('g_read_progress_enabled', '==', 'true'),
        ),
        array(
            'id' => 'g_read_progress_color',
            'type' => 'color',
            'title' => __('自定义颜色', 'kratos'),
            'subtitle' => __('自定义方案下生效，跟随皮肤时作为回退色', 'kratos'),
            'default' => '#0abbef',
            'dependency' => array('g_read_progress_enabled|g_read_progress_color_mode', '==|==', 'true|custom'),
        ),
        array(
            'id' => 'g_read_progress_height',
            'type' => 'number',
            'title' => __('进度条高度 (px)', 'kratos'),
            'min' => 1,
            'max' => 10,
            'default' => 3,
            'dependency' => array('g_read_progress_enabled', '==', 'true'),
        ),
        array(
            'type' => 'subheading',
            'content' => __('字数与预计阅读时间', 'kratos'),
        ),
        array(
            'id' => 'g_read_wordcount_enabled',
            'type' => 'switcher',
            'title' => __('功能开关', 'kratos'),
            'subtitle' => __('标题下方显示「约 N 字 · N 分钟阅读」', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_read_wpm',
            'type' => 'number',
            'title' => __('阅读速度 (字/分钟)', 'kratos'),
            'subtitle' => __('用于估算时长，中文默认 300 字/分钟', 'kratos'),
            'min' => 50,
            'max' => 1000,
            'default' => 300,
            'dependency' => array('g_read_wordcount_enabled', '==', 'true'),
        ),
        array(
            'id' => 'g_read_wordcount_text',
            'type' => 'text',
            'title' => __('字数文案', 'kratos'),
            'subtitle' => __('占位符：%words% 字数', 'kratos'),
            'default' => __('约 %words% 字', 'kratos'),
            'dependency' => array('g_read_wordcount_enabled', '==', 'true'),
        ),
        array(
            'id' => 'g_read_time_text',
            'type' => 'text',
            'title' => __('阅读时间文案', 'kratos'),
            'subtitle' => __('占位符：%minutes% 分钟数', 'kratos'),
            'default' => __('%minutes% 分钟阅读', 'kratos'),
            'dependency' => array('g_read_wordcount_enabled', '==', 'true'),
        ),
        array(
            'type' => 'subheading',
            'content' => __('文章更新提示条', 'kratos'),
        ),
        array(
            'id' => 'g_read_update_notice_enabled',
            'type' => 'switcher',
            'title' => __('功能开关', 'kratos'),
            'subtitle' => __('久未更新的文章在正文顶部显示提示条', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'g_read_update_notice_days',
            'type' => 'number',
            'title' => __('提示阈值 (天)', 'kratos'),
            'subtitle' => __('最后更新距今超过多少天才提示', 'kratos'),
            'min' => 1,
            'default' => 180,
            'dependency' => array('g_read_update_notice_enabled', '==', 'true'),
        ),
        array(
            'id' => 'g_read_update_notice_text',
            'type' => 'text',
            'title' => __('提示文案', 'kratos'),
            'subtitle' => __('占位符：%date% 更新日期、%days% 距今天数', 'kratos'),
            'default' => __('本文最后更新于 %date%，距今已 %days% 天，其中的信息可能已经发生变化，请注意甄别。', 'kratos'),
            'dependency' => array('g_read_update_notice_enabled', '==', 'true'),
        ),
        array(
            'type' => 'subheading',
            'content' => __('相关文章推荐', 'kratos'),
        ),
        array(
            'id' => 'g_read_related_enabled',
            'type' => 'switcher',
            'title' => __('功能开关', 'kratos'),
            'subtitle' => __('文章末尾按标签/分类推荐相关文章', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_read_related_title',
            'type' => 'text',
            'title' => __('区块标题', 'kratos'),
            'default' => __('相关文章', 'kratos'),
            'dependency' => array('g_read_related_enabled', '==', 'true'),
        ),
        array(
            'id' => 'g_read_related_style',
            'type' => 'radio',
            'title' => __('展示样式', 'kratos'),
            'subtitle' => __('grid 图上文下、list 左图右文、compact 无图单行', 'kratos'),
            'options' => array(
                'grid'    => __('网格卡片（默认）', 'kratos'),
                'list'    => __('横向列表', 'kratos'),
                'compact' => __('极简列表', 'kratos'),
            ),
            'default' => 'grid',
            'dependency' => array('g_read_related_enabled', '==', 'true'),
        ),
        array(
            'id' => 'g_read_related_thumb',
            'type' => 'switcher',
            'title' => __('展示特色图片', 'kratos'),
            'subtitle' => __('grid / list 下是否显示特色图，compact 恒无图', 'kratos'),
            'default' => true,
            'dependency' => array('g_read_related_enabled|g_read_related_style', '==|any', 'true|grid,list'),
        ),
        array(
            'id' => 'g_read_related_limit',
            'type' => 'number',
            'title' => __('展示数量', 'kratos'),
            'subtitle' => __('最多推荐几篇', 'kratos'),
            'min' => 2,
            'max' => 12,
            'default' => 6,
            'dependency' => array('g_read_related_enabled', '==', 'true'),
        ),
        array(
            'type' => 'subheading',
            'content' => __('LQIP 模糊占位（图片加载态渐显）', 'kratos'),
        ),
        array(
            'id' => 'g_lqip_enabled',
            'type' => 'switcher',
            'title' => __('功能开关', 'kratos'),
            'subtitle' => __('图片加载前显示模糊占位、加载后淡入', 'kratos'),
            'help'     => __('已有图片需在「工具 → LQIP 回填」里补一次。', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'g_lqip_width',
            'type' => 'number',
            'title' => __('占位图宽度 (px)', 'kratos'),
            'subtitle' => __('越大越清晰、体积也越大，推荐 20~32。', 'kratos'),
            'min' => 8,
            'max' => 64,
            'default' => 24,
            'dependency' => array('g_lqip_enabled', '==', 'true'),
        ),
        array(
            'id' => 'g_lqip_transition',
            'type' => 'number',
            'title' => __('淡入时长 (ms)', 'kratos'),
            'min' => 100,
            'max' => 2000,
            'default' => 400,
            'dependency' => array('g_lqip_enabled', '==', 'true'),
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_post',
    'title' => __('代码高亮', 'kratos'),
    'icon' => 'fas fa-code',
    'fields' => array(
        array(
            'id' => 'g_codehl',
            'type' => 'switcher',
            'title' => __('代码高亮', 'kratos'),
            'subtitle' => __('正文代码块着色', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'g_codehl_engine',
            'type' => 'select',
            'title' => __('高亮方案', 'kratos'),
            'subtitle' => __('Prism.js / highlight.js 走前端，highlight.php 在服务端渲染', 'kratos'),
            'options' => array(
                'prism' => 'Prism.js (推荐)',
                'hljs' => 'highlight.js',
                'highlight_php' => 'highlight.php (服务端)',
            ),
            'default' => 'prism',
            'dependency' => array('g_codehl', '==', 'true'),
        ),
        array(
            'id' => 'g_codehl_source',
            'type' => 'button_set',
            'title' => __('资源加载方式', 'kratos'),
            'subtitle' => __('CDN 更快；本地无需外网', 'kratos'),
            'help'     => __('切到本地会一次性下载全部语言与主题（约 2MB），无需改服务器配置', 'kratos'),
            'options' => array(
                'cdn' => 'CDN',
                'local' => __('本地缓存', 'kratos'),
            ),
            'default' => 'cdn',
            'dependency' => array('g_codehl|g_codehl_engine', '==|any', 'true|prism,hljs'),
        ),
        array(
            'type' => 'callback',
            'title' => __('本地缓存状态', 'kratos'),
            'function' => 'kratos_codehl_render_warmup_panel',
            'dependency' => array('g_codehl|g_codehl_source', '==|==', 'true|local'),
        ),
        array(
            'id' => 'g_codehl_cdn_base',
            'type' => 'text',
            'title' => __('CDN 根路径', 'kratos'),
            'subtitle' => __('npm 风格 CDN 根地址，留空用 jsDelivr', 'kratos'),
            'help'     => __('可换 unpkg 或国内镜像', 'kratos'),
            'default' => 'https://cdn.jsdelivr.net/npm',
            'dependency' => array('g_codehl|g_codehl_source', '==|==', 'true|cdn'),
        ),
        array(
            'id' => 'g_codehl_theme_prism',
            'type' => 'select',
            'title' => __('Prism 主题', 'kratos'),
            'subtitle' => __('官方主题 + prism-themes 社区扩展，共 45 款', 'kratos'),
            'options' => kratos_codehl_prism_options(),
            'default' => 'core/prism-tomorrow',
            'dependency' => array('g_codehl|g_codehl_engine', '==|==', 'true|prism'),
        ),
        array(
            'id' => 'g_codehl_theme_hljs',
            'type' => 'select',
            'title' => __('highlight 主题', 'kratos'),
            'subtitle' => __('官方主题 73 款', 'kratos'),
            'help'     => __('highlight.js 与 highlight.php 共用', 'kratos'),
            'options' => kratos_codehl_hljs_options(),
            'default' => 'github-dark',
            'dependency' => array('g_codehl|g_codehl_engine', '==|any', 'true|hljs,highlight_php'),
        ),
        array(
            'type' => 'callback',
            'title' => __('主题预览', 'kratos'),
            'function' => 'kratos_codehl_render_preview',
            'dependency' => array('g_codehl', '==', 'true'),
        ),
        array(
            'id' => 'g_codehl_linenum',
            'type' => 'switcher',
            'title' => __('显示行号', 'kratos'),
            'subtitle' => __('仅 Prism.js 与 highlight.js 生效', 'kratos'),
            'default' => false,
            'dependency' => array('g_codehl|g_codehl_engine', '==|any', 'true|prism,hljs'),
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_post',
    'title' => __('文章广告', 'kratos'),
    'icon' => 'fas fa-ad',
    'fields' => array(
        array(
            'id' => 'single_ad_top_group',
            'type' => 'group',
            'title' => '文章顶部广告',
            'subtitle' => '点击添加广告，最多添加 3 个顶部广告；无需展示时可全部删除',
            'min' => 0,
            'max' => 3,
            'fields' => kratos_single_ad_fields(),
        ),
        array(
            'id' => 'single_ad_bottom_group',
            'type' => 'group',
            'title' => '文章底部广告',
            'subtitle' => '点击添加广告，最多添加 3 个底部广告；无需展示时可全部删除',
            'min' => 0,
            'max' => 3,
            'fields' => kratos_single_ad_fields(),
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_post',
    'title' => __('阅读模式', 'kratos'),
    'icon' => 'fas fa-book-open',
    'fields' => array(
        array(
            'id' => 'g_reading_mode',
            'type' => 'switcher',
            'title' => __('阅读模式', 'kratos'),
            'subtitle' => __('文章页显示「阅读模式」按钮，点击后隐藏导航、侧栏、评论等干扰元素', 'kratos'),
            'default' => false,
        ),
    ),
));

CSF::createSection($prefix, array(
    'id' => 'comment_fields',
    'title' => __('评论互动', 'kratos'),
    'icon' => 'fas fa-comments',
));

CSF::createSection($prefix, array(
    'parent' => 'comment_fields',
    'title' => __('评论外观', 'kratos'),
    'icon' => 'fas fa-paint-brush',
    'fields' => array(
        array(
            'id' => 'g_comment_placeholder',
            'type' => 'text',
            'title' => __('评论框提示词', 'kratos'),
            'subtitle' => __('评论输入框内的提示文字', 'kratos'),
            'default' => __('说点什么吧…', 'kratos'),
        ),
        array(
            'id' => 'g_comment_reply_collapse',
            'type' => 'number',
            'title' => __('回复折叠阈值', 'kratos'),
            'subtitle' => __('一条评论下超过多少条回复就折叠，0 为从不折叠', 'kratos'),
            'min' => 0,
            'max' => 50,
            'default' => 5,
        ),
    ),
));

CSF::createSection($prefix, array(
    'id' => 'kp_pages',
    'title' => __('特色页面', 'kratos'),
    'icon' => 'fas fa-star',
));

CSF::createSection($prefix, array(
    'parent' => 'kp_pages',
    'title' => __('特色首页', 'kratos'),
    'icon' => 'fas fa-home',
    'fields' => array(
        array(
            'type' => 'subheading',
            'content' => __('杂志式首页。新建页面选「特色首页」模板，再在「设置 → 阅读」里设为主页。模块可拖拽排序，标题 / 副标题 / 图标留空即隐藏。', 'kratos'),
        ),
        array(
            'id' => 'hf_enabled',
            'type' => 'switcher',
            'title' => __('启用特色首页', 'kratos'),
            'subtitle' => __('关闭后特色首页模板只显示页面正文', 'kratos'),
            'text_on' => __('开启', 'kratos'),
            'text_off' => __('关闭', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'hf_modules',
            'type' => 'sorter',
            'title' => __('模块编排', 'kratos'),
            'subtitle' => __('拖拽排序，拖到「已停用」即隐藏；热门榜与最新文章相邻时自动并成双栏', 'kratos'),
            'enabled_title' => __('已启用', 'kratos'),
            'disabled_title' => __('已停用', 'kratos'),
            'default' => array(
                'enabled' => array(
                    'hero'      => __('焦点区', 'kratos'),
                    'recommend' => __('推荐位', 'kratos'),
                    'category'  => __('分类专区', 'kratos'),
                    'hot'       => __('热门榜', 'kratos'),
                    'latest'    => __('最新文章', 'kratos'),
                    'comment'   => __('最近评论', 'kratos'),
                    'stat'      => __('数据条', 'kratos'),
                ),
                'disabled' => array(),
            ),
            'dependency' => array('hf_enabled', '==', 'true'),
        ),
        array(
            'id' => 'hf_sidebar',
            'type' => 'switcher',
            'title' => __('显示侧边栏', 'kratos'),
            'subtitle' => __('建议关闭：模块自带双栏/网格，再加侧栏会把焦点大图压窄', 'kratos'),
            'help'     => __('开启后用「页面侧边栏」小工具区', 'kratos'),
            'text_on' => __('显示', 'kratos'),
            'text_off' => __('全宽', 'kratos'),
            'default' => false,
            'dependency' => array('hf_enabled', '==', 'true'),
        ),
        array(
            'id' => 'hf_cache_minutes',
            'type' => 'number',
            'title' => __('缓存时长（分钟）', 'kratos'),
            'subtitle' => __('模块 HTML 缓存多久，0 为不缓存；内容变动时自动失效，登录用户始终看实时', 'kratos'),
            'min' => 0,
            'default' => 10,
            'dependency' => array('hf_enabled', '==', 'true'),
        ),

        array(
            'type' => 'subheading',
            'content' => __('模块一 · 焦点区', 'kratos'),
        ),
        array(
            'id' => 'hf_hero_title',
            'type' => 'text',
            'title' => __('标题', 'kratos'),
            'subtitle' => __('留空则大图直接开场，推荐留空', 'kratos'),
            'default' => '',
        ),
        array(
            'id' => 'hf_hero_sub',
            'type' => 'text',
            'title' => __('副标题', 'kratos'),
            'default' => '',
        ),
        array(
            'id' => 'hf_hero_icon',
            'type' => 'icon',
            'title' => __('图标', 'kratos'),
            'subtitle' => __('标题左侧图标胶囊里的图标', 'kratos'),
            'default' => 'fas fa-star',
        ),
        array(
            'id' => 'hf_hero_source',
            'type' => 'button_set',
            'title' => __('文章来源', 'kratos'),
            'subtitle' => __('置顶文章不够时自动用最新文章补齐', 'kratos'),
            'options' => array(
                'sticky' => __('置顶文章', 'kratos'),
                'latest' => __('最新文章', 'kratos'),
            ),
            'default' => 'sticky',
        ),
        array(
            'id' => 'hf_hero_side_count',
            'type' => 'number',
            'title' => __('右侧次推条数', 'kratos'),
            'subtitle' => __('大图右侧的小卡数量，0 为只留大图', 'kratos'),
            'min' => 0,
            'max' => 4,
            'default' => 2,
        ),

        array(
            'type' => 'subheading',
            'content' => __('模块二 · 推荐位', 'kratos'),
        ),
        array(
            'id' => 'hf_rec_title',
            'type' => 'text',
            'title' => __('标题', 'kratos'),
            'default' => __('编辑推荐', 'kratos'),
        ),
        array(
            'id' => 'hf_rec_sub',
            'type' => 'text',
            'title' => __('副标题', 'kratos'),
            'default' => __('值得一读的长文', 'kratos'),
        ),
        array(
            'id' => 'hf_rec_icon',
            'type' => 'icon',
            'title' => __('图标', 'kratos'),
            'default' => 'fas fa-thumbtack',
        ),
        array(
            'id' => 'hf_rec_source',
            'type' => 'button_set',
            'title' => __('文章来源', 'kratos'),
            'options' => array(
                'sticky' => __('置顶文章', 'kratos'),
                'cat'    => __('指定分类', 'kratos'),
                'tag'    => __('指定标签', 'kratos'),
                'ids'    => __('手选文章 ID', 'kratos'),
            ),
            'default' => 'sticky',
        ),
        array(
            'id' => 'hf_rec_cats',
            'type' => 'checkbox',
            'title' => __('推荐分类', 'kratos'),
            'subtitle' => __('取这些分类（含子分类）的最新文章；留空则不展示', 'kratos'),
            'options' => (function () {
                $out = array();
                $terms = function_exists('get_terms') ? get_terms(array(
                    'taxonomy'   => 'category',
                    'hide_empty' => false,
                )) : array();
                if (!is_wp_error($terms) && !empty($terms)) {
                    foreach ($terms as $t) {
                        $out[(int) $t->term_id] = $t->name;
                    }
                }
                return $out;
            })(),
            'inline' => true,
            'default' => array(),
            'dependency' => array('hf_rec_source', '==', 'cat'),
        ),
        array(
            'id' => 'hf_rec_tag',
            'type' => 'text',
            'title' => __('标签别名', 'kratos'),
            'subtitle' => __('填标签别名，如 featured；该标签下的最新文章进入推荐位', 'kratos'),
            'dependency' => array('hf_rec_source', '==', 'tag'),
        ),
        array(
            'id' => 'hf_rec_ids',
            'type' => 'text',
            'title' => __('文章 ID', 'kratos'),
            'subtitle' => __('逗号分隔，如 128,96,73，按填写顺序展示', 'kratos'),
            'dependency' => array('hf_rec_source', '==', 'ids'),
        ),
        array(
            'id' => 'hf_rec_count',
            'type' => 'number',
            'title' => __('展示条数', 'kratos'),
            'subtitle' => __('建议 3 或 6，与三列网格对齐', 'kratos'),
            'min' => 1,
            'default' => 3,
        ),
        array(
            'id' => 'hf_rec_more_url',
            'type' => 'text',
            'title' => __('「全部推荐」链接', 'kratos'),
            'subtitle' => __('留空则不显示按钮', 'kratos'),
            'default' => '',
        ),

        array(
            'type' => 'subheading',
            'content' => __('模块三 · 分类专区', 'kratos'),
        ),
        array(
            'id' => 'hf_cat_title',
            'type' => 'text',
            'title' => __('标题', 'kratos'),
            'default' => __('分类专区', 'kratos'),
        ),
        array(
            'id' => 'hf_cat_sub',
            'type' => 'text',
            'title' => __('副标题', 'kratos'),
            'default' => '',
        ),
        array(
            'id' => 'hf_cat_icon',
            'type' => 'icon',
            'title' => __('图标', 'kratos'),
            'default' => 'fas fa-layer-group',
        ),
        array(
            'id' => 'hf_cat_terms',
            'type' => 'checkbox',
            'title' => __('参与的分类', 'kratos'),
            'subtitle' => __('每个分类一个 tab；留空则自动取文章数最多的 3 个', 'kratos'),
            'options' => (function () {
                $out = array();
                $terms = function_exists('get_terms') ? get_terms(array(
                    'taxonomy'   => 'category',
                    'hide_empty' => false,
                )) : array();
                if (!is_wp_error($terms) && !empty($terms)) {
                    foreach ($terms as $t) {
                        $out[(int) $t->term_id] = $t->name;
                    }
                }
                return $out;
            })(),
            'inline' => true,
            'default' => array(),
        ),
        array(
            'id' => 'hf_cat_feature',
            'type' => 'switcher',
            'title' => __('展示分类特色文章', 'kratos'),
            'subtitle' => __('每个 tab 左侧放该分类最新一篇的大图与摘要，右侧为标题列表', 'kratos'),
            'text_on' => __('开启', 'kratos'),
            'text_off' => __('关闭', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'hf_cat_count',
            'type' => 'number',
            'title' => __('每个分类列表条数', 'kratos'),
            'subtitle' => __('不含左侧特色文章', 'kratos'),
            'min' => 1,
            'default' => 5,
        ),

        array(
            'type' => 'subheading',
            'content' => __('模块四 · 热门榜', 'kratos'),
        ),
        array(
            'id' => 'hf_hot_title',
            'type' => 'text',
            'title' => __('标题', 'kratos'),
            'default' => __('热门榜', 'kratos'),
        ),
        array(
            'id' => 'hf_hot_sub',
            'type' => 'text',
            'title' => __('副标题', 'kratos'),
            'default' => __('近 30 天热度', 'kratos'),
        ),
        array(
            'id' => 'hf_hot_icon',
            'type' => 'icon',
            'title' => __('图标', 'kratos'),
            'default' => 'fas fa-fire',
        ),
        array(
            'id' => 'hf_hot_days',
            'type' => 'number',
            'title' => __('统计窗口（天）', 'kratos'),
            'subtitle' => __('只看最近 N 天发布的文章，0 为不限', 'kratos'),
            'min' => 0,
            'default' => 30,
        ),
        array(
            'id' => 'hf_hot_count',
            'type' => 'number',
            'title' => __('展示条数', 'kratos'),
            'min' => 1,
            'default' => 5,
        ),
        array(
            'id' => 'hf_hot_thumb',
            'type' => 'switcher',
            'title' => __('展示缩略图', 'kratos'),
            'subtitle' => __('每条标题右侧显示缩略图，无特色图时按默认规则回落', 'kratos'),
            'text_on' => __('展示', 'kratos'),
            'text_off' => __('隐藏', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'hf_hot_more_url',
            'type' => 'text',
            'title' => __('「查看完整热榜」链接', 'kratos'),
            'subtitle' => __('留空则不显示按钮；可指向热力图或自建排行页', 'kratos'),
            'default' => '',
        ),

        array(
            'type' => 'subheading',
            'content' => __('模块五 · 最新文章', 'kratos'),
        ),
        array(
            'id' => 'hf_latest_title',
            'type' => 'text',
            'title' => __('标题', 'kratos'),
            'default' => __('最新文章', 'kratos'),
        ),
        array(
            'id' => 'hf_latest_sub',
            'type' => 'text',
            'title' => __('副标题', 'kratos'),
            'default' => __('刚刚更新', 'kratos'),
        ),
        array(
            'id' => 'hf_latest_icon',
            'type' => 'icon',
            'title' => __('图标', 'kratos'),
            'default' => 'fas fa-pen-nib',
        ),
        array(
            'id' => 'hf_latest_count',
            'type' => 'number',
            'title' => __('展示条数', 'kratos'),
            'min' => 1,
            'default' => 5,
        ),
        array(
            'id' => 'hf_latest_thumb',
            'type' => 'switcher',
            'title' => __('展示缩略图', 'kratos'),
            'subtitle' => __('关闭后只留标题与元信息，列表更紧凑', 'kratos'),
            'text_on' => __('展示', 'kratos'),
            'text_off' => __('隐藏', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'hf_latest_more_url',
            'type' => 'text',
            'title' => __('「进入文章列表」链接', 'kratos'),
            'subtitle' => __('留空则指向「设置 → 阅读」里的文章页，未设置时指向首页', 'kratos'),
            'default' => '',
        ),

        array(
            'type' => 'subheading',
            'content' => __('模块六 · 最近评论', 'kratos'),
        ),
        array(
            'id' => 'hf_cmt_title',
            'type' => 'text',
            'title' => __('标题', 'kratos'),
            'default' => __('最近评论', 'kratos'),
        ),
        array(
            'id' => 'hf_cmt_sub',
            'type' => 'text',
            'title' => __('副标题', 'kratos'),
            'default' => __('大家正在聊', 'kratos'),
        ),
        array(
            'id' => 'hf_cmt_icon',
            'type' => 'icon',
            'title' => __('图标', 'kratos'),
            'default' => 'fas fa-comment-dots',
        ),
        array(
            'id' => 'hf_cmt_count',
            'type' => 'number',
            'title' => __('展示条数', 'kratos'),
            'subtitle' => __('填列数的整数倍，末行不留空位', 'kratos'),
            'min' => 1,
            'default' => 6,
        ),
        array(
            'id' => 'hf_cmt_cols',
            'type' => 'button_set',
            'title' => __('列数', 'kratos'),
            'options' => array(
                '2' => __('两列', 'kratos'),
                '3' => __('三列', 'kratos'),
            ),
            'default' => '2',
        ),
        array(
            'id' => 'hf_cmt_words',
            'type' => 'number',
            'title' => __('评论摘要字数', 'kratos'),
            'subtitle' => __('超出截断，卡片内最多两行', 'kratos'),
            'min' => 5,
            'default' => 20,
        ),
        array(
            'id' => 'hf_cmt_avatar',
            'type' => 'switcher',
            'title' => __('展示头像', 'kratos'),
            'text_on' => __('展示', 'kratos'),
            'text_off' => __('隐藏', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'hf_cmt_skip_admin',
            'type' => 'switcher',
            'title' => __('排除博主评论', 'kratos'),
            'subtitle' => __('不显示管理员自己的评论，只留访客发言', 'kratos'),
            'text_on' => __('排除', 'kratos'),
            'text_off' => __('不排除', 'kratos'),
            'default' => false,
        ),
        array(
            'id' => 'hf_cmt_more_url',
            'type' => 'text',
            'title' => __('「全部评论」链接', 'kratos'),
            'subtitle' => __('留空则不显示按钮；可填「走心评论」或「榜首评论人」页地址', 'kratos'),
            'default' => '',
        ),

        array(
            'type' => 'subheading',
            'content' => __('模块七 · 数据条', 'kratos'),
        ),
        array(
            'id' => 'hf_stat_title',
            'type' => 'text',
            'title' => __('标题', 'kratos'),
            'subtitle' => __('留空则四张小卡直接铺开，推荐留空', 'kratos'),
            'default' => '',
        ),
        array(
            'id' => 'hf_stat_sub',
            'type' => 'text',
            'title' => __('副标题', 'kratos'),
            'default' => '',
        ),
        array(
            'id' => 'hf_stat_icon',
            'type' => 'icon',
            'title' => __('标题图标', 'kratos'),
            'default' => 'fas fa-chart-simple',
        ),
        array(
            'id' => 'hf_stat_icon_post',
            'type' => 'icon',
            'title' => __('文章数图标', 'kratos'),
            'default' => 'fas fa-pen-fancy',
        ),
        array(
            'id' => 'hf_stat_icon_cat',
            'type' => 'icon',
            'title' => __('分类数图标', 'kratos'),
            'default' => 'fas fa-folder-open',
        ),
        array(
            'id' => 'hf_stat_icon_tag',
            'type' => 'icon',
            'title' => __('标签数图标', 'kratos'),
            'default' => 'fas fa-tags',
        ),
        array(
            'id' => 'hf_stat_icon_comment',
            'type' => 'icon',
            'title' => __('评论数图标', 'kratos'),
            'default' => 'fas fa-comments',
        ),
    ),
));

if (defined('KRATOS_COMPANION_VERSION')) {
    CSF::createSection($prefix, array(
        'parent' => 'kp_pages',
        'title' => __('说说配置', 'kratos'),
        'icon' => 'far fa-comment-dots',
        'fields' => array(
            array(
                'type' => 'subheading',
                'content' => __('显示在「说说」模板页顶部，留空则隐藏。', 'kratos'),
            ),
            array(
                'id' => 'shuoshuo_title',
                'type' => 'text',
                'title' => __('页面标题', 'kratos'),
                'default' => __('我的说说', 'kratos'),
            ),
            array(
                'id' => 'shuoshuo_subtitle',
                'type' => 'text',
                'title' => __('页面副标题', 'kratos'),
                'default' => __('记录碎碎念，分享小确幸', 'kratos'),
            ),
            array(
                'type' => 'subheading',
                'content' => __('列表展示', 'kratos'),
            ),
            array(
                'id' => 'shuoshuo_per_page',
                'type' => 'number',
                'title' => __('每页条数', 'kratos'),
                'subtitle' => __('说说页每页显示多少条。', 'kratos'),
                'default' => 10,
                'attributes' => array(
                    'min' => 1,
                    'step' => 1,
                ),
            ),
            array(
                'id' => 'shuoshuo_collapse_limit',
                'type' => 'number',
                'title' => __('折叠字数阈值', 'kratos'),
                'subtitle' => __('超过该字数就折叠并显示「展开」，0 为不折叠。', 'kratos'),
                'default' => 300,
                'attributes' => array(
                    'min' => 0,
                    'step' => 10,
                ),
            ),
        ),
    ));
}

if (defined('KRATOS_COMPANION_VERSION')) {
    CSF::createSection($prefix, array(
        'parent' => 'kp_pages',
        'title' => __('Now 页面', 'kratos'),
        'icon' => 'far fa-clock',
        'fields' => array(
            array(
                'type' => 'subheading',
                'content' => __('展示「我最近在做什么」。新建页面选「Now」模板，内容来自后台「Now」菜单里的条目。', 'kratos'),
            ),
            array(
                'id' => 'now_page_title',
                'type' => 'text',
                'title' => __('页面标题', 'kratos'),
                'default' => __('Now', 'kratos'),
            ),
            array(
                'id' => 'now_page_subtitle',
                'type' => 'textarea',
                'title' => __('页面副标题', 'kratos'),
                'subtitle' => __('显示在标题下方的一句介绍', 'kratos'),
                'default' => __('这是我最近在做的事、在想的事、在学的事。', 'kratos'),
            ),
            array(
                'id' => 'now_show_history',
                'type' => 'switcher',
                'title' => __('展示历史条目', 'kratos'),
                'default' => true,
            ),
            array(
                'id' => 'now_history_limit',
                'type' => 'number',
                'title' => __('历史条目数量', 'kratos'),
                'default' => 20,
                'attributes' => array('min' => 1, 'step' => 1),
            ),
        ),
    ));
}

CSF::createSection($prefix, array(
    'parent' => 'kp_pages',
    'title' => __('岁月同一天', 'kratos'),
    'icon' => 'far fa-calendar-alt',
    'fields' => array(
        array(
            'type' => 'subheading',
            'content' => __('展示往年同月同日发布的文章 / 说说，可挂到小工具、首页顶部或文章底部。', 'kratos'),
        ),
        array(
            'id' => 'otd_enable',
            'type' => 'switcher',
            'title' => __('启用', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'otd_title',
            'type' => 'text',
            'title' => __('标题', 'kratos'),
            'default' => __('岁月同一天', 'kratos'),
        ),
        array(
            'id' => 'otd_subtitle',
            'type' => 'text',
            'title' => __('副标题', 'kratos'),
            'default' => __('回望过去的今天，你在写什么', 'kratos'),
        ),
        array(
            'id' => 'otd_post_types',
            'type' => 'checkbox',
            'title' => __('包含的文章类型', 'kratos'),
            'options' => array(
                'post'     => __('博客文章 (post)', 'kratos'),
                'shuoshuo' => __('说说 (shuoshuo)', 'kratos'),
            ),
            'default' => array('post'),
        ),
        array(
            'id' => 'otd_limit',
            'type' => 'number',
            'title' => __('最多条数', 'kratos'),
            'default' => 20,
            'attributes' => array('min' => 1, 'step' => 1),
        ),
        array(
            'id' => 'otd_show_thumb',
            'type' => 'switcher',
            'title' => __('展示缩略图', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'otd_home_position',
            'type' => 'select',
            'title' => __('首页位置', 'kratos'),
            'options' => array(
                'none' => __('不展示', 'kratos'),
                'top'  => __('首页主循环顶部', 'kratos'),
            ),
            'default' => 'none',
        ),
        array(
            'id' => 'otd_after_post',
            'type' => 'switcher',
            'title' => __('在文章底部自动展示', 'kratos'),
            'subtitle' => __('只在今天确实有往年内容时显示。', 'kratos'),
            'default' => false,
        ),
    ),
));

// 子分区全在配套插件里；一级菜单仍由主题注册（保住菜单顺序），插件不在时不出空菜单
if (defined('KRATOS_COMPANION_VERSION')) {
    CSF::createSection($prefix, array(
        'id' => 'kp_social',
        'title' => __('站点互联', 'kratos'),
        'icon' => 'fas fa-users',
    ));
}

CSF::createSection($prefix, array(
    'id' => 'kp_ux',
    'title' => __('交互增强', 'kratos'),
    'icon' => 'fas fa-magic',
));

CSF::createSection($prefix, array(
    'parent' => 'kp_ux',
    'title' => __('搜索结果页', 'kratos'),
    'icon' => 'fas fa-search',
    'fields' => kratos_opt_companion_only(array(
        array(
            'id' => 'g_search_enhance',
            'type' => 'switcher',
            'title' => __('增强搜索结果页', 'kratos'),
            'subtitle' => __('独立的搜索结果页：页头卡 + 关键词高亮 + 结果分组 + 零结果推荐', 'kratos'),
            'default' => true,
        ),
        array(
            'id' => 'g_search_title',
            'type' => 'text',
            'title' => __('结果页标题', 'kratos'),
            'default' => __('搜索结果', 'kratos'),
            'dependency' => array('g_search_enhance', '==', 'true'),
        ),
        array(
            'id' => 'g_search_placeholder',
            'type' => 'text',
            'title' => __('搜索框占位文案', 'kratos'),
            'default' => __('换个词再试试…', 'kratos'),
            'dependency' => array('g_search_enhance', '==', 'true'),
        ),
        array(
            'id' => 'g_search_highlight',
            'type' => 'switcher',
            'title' => __('关键词高亮', 'kratos'),
            'subtitle' => __('标题与摘要中给命中词加底色', 'kratos'),
            'default' => true,
            'dependency' => array('g_search_enhance', '==', 'true'),
        ),
        array(
            'id' => 'g_search_shuoshuo',
            'companion_only' => true,
            'type' => 'switcher',
            'title' => __('搜索结果包含说说', 'kratos'),
            'subtitle' => __('说说默认不进 WordPress 搜索，开启后单独查一次并分组展示', 'kratos'),
            'default' => true,
            'dependency' => array('g_search_enhance', '==', 'true'),
        ),
        array(
            'id' => 'g_search_shuoshuo_max',
            'companion_only' => true,
            'type' => 'text',
            'title' => __('说说结果条数', 'kratos'),
            'default' => '5',
            'dependency' => array('g_search_shuoshuo|g_search_enhance', '==|==', 'true|true'),
        ),
        array(
            'id' => 'g_search_series',
            'companion_only' => true,
            'type' => 'switcher',
            'title' => __('搜索结果包含系列', 'kratos'),
            'subtitle' => __('匹配系列名与描述，单独分组展示', 'kratos'),
            'default' => true,
            'dependency' => array('g_search_enhance', '==', 'true'),
        ),
        array(
            'id' => 'g_search_series_max',
            'companion_only' => true,
            'type' => 'text',
            'title' => __('系列结果条数', 'kratos'),
            'default' => '6',
            'dependency' => array('g_search_series|g_search_enhance', '==|==', 'true|true'),
        ),
        array(
            'id' => 'g_search_empty_tags',
            'type' => 'text',
            'title' => __('零结果推荐标签数', 'kratos'),
            'subtitle' => __('零结果时推荐几个热门标签，填 0 为不推荐', 'kratos'),
            'default' => '12',
            'dependency' => array('g_search_enhance', '==', 'true'),
        ),
    )),
));

// AI 工具箱整组在配套插件里。一级菜单仍由主题注册：插件的分区排在所有主题分区之后，
// 由插件注册这个父级会把它挤到「系统维护」后面。插件未启用时不注册，免得留一个空菜单。
if (defined('KRATOS_COMPANION_VERSION')) {
    CSF::createSection($prefix, array(
        'id' => 'kp_ai',
        'title' => __('AI 工具箱', 'kratos'),
        'icon' => 'fas fa-robot',
    ));
}

// ============================================================================
CSF::createSection($prefix, array(
    'id' => 'kp_system',
    'title' => __('系统维护', 'kratos'),
    'icon' => 'fas fa-tools',
));

CSF::createSection($prefix, array(
    'parent' => 'kp_system',
    'title' => __('版本更新', 'kratos'),
    'icon' => 'fas fa-cloud-download-alt',
    'fields' => array(
        array(
            'type' => 'subheading',
            'content' => __('更新下载源', 'kratos'),
        ),
        array(
            'id' => 'g_update_source',
            'type' => 'select',
            'title' => __('主题更新下载源', 'kratos'),
            'subtitle' => __('升级包从哪里下载', 'kratos'),
            'help'     => __('自动模式按站点时区判断，国内走 Gitee，其他走 GitHub', 'kratos'),
            'options' => array(
                'auto'   => __('自动（按时区，推荐）', 'kratos'),
                'github' => __('强制 GitHub', 'kratos'),
                'gitee'  => __('强制 Gitee（国内加速）', 'kratos'),
            ),
            'default' => 'auto',
        ),
        array(
            'type' => 'subheading',
            'content' => __('版本检查', 'kratos'),
        ),
        array(
            'type' => 'content',
            'content' => function_exists('kratos_render_update_section') ? kratos_render_update_section() : '',
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_system',
    'title' => __('配套插件', 'kratos'),
    'icon' => 'fas fa-puzzle-piece',
    'fields' => array(
        array(
            // callback 而非 content：渲染时才请求 Release 接口，不在每个后台请求的字段定义阶段执行
            'type' => 'callback',
            'function' => 'kratos_cp_render_section',
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_system',
    'title' => __('备份恢复', 'kratos'),
    'icon' => 'fas fa-undo',
    'fields' => array(
        array(
            'type' => 'backup',
        ),
    ),
));

CSF::createSection($prefix, array(
    'parent' => 'kp_system',
    'title' => __('关于主题', 'kratos'),
    'icon' => 'fas fa-question-circle',
    'fields' => array(
        array(
            'type' => 'subheading',
            'content' => __('基础信息', 'kratos'),
        ),
        array(
            'type' => 'content',
            'content' => '<ul style="margin: 0 auto;">'
                . '<li>' . __('主题名称：', 'kratos') . 'Kratos-plus</li>'
                . '<li>' . __('主题版本：', 'kratos') . THEME_VERSION . '</li>'
                . '<li>' . __('PHP 版本：', 'kratos') . PHP_VERSION . '</li>'
                . '<li>' . __('WordPress 版本：', 'kratos') . $wp_version . '</li>'
                . '<li>' . __('User Agent 信息：', 'kratos') . '<span id="user-agent"></span></li>'
                . '</ul><script>document.getElementById("user-agent").textContent = navigator.userAgent;</script>',
        ),
        array(
            'type' => 'subheading',
            'content' => __('主题论坛', 'kratos'),
        ),
        array(
            'type' => 'content',
            'content' => '<div style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;padding:20px 24px;background:linear-gradient(135deg,#f2f8ff 0%,#e6f1ff 100%);border-radius:14px;border:1px solid #cfe3fb;">'
                . '<div style="flex:1 1 240px;min-width:240px;color:#2f4a66;line-height:1.7;">'
                . '<p style="margin:0 0 6px;font-size:16px;font-weight:600;color:#2874d0;">' . __('Kratos-plus 主题论坛', 'kratos') . '</p>'
                . '<p style="margin:0 0 4px;font-size:13px;">' . __('遇到使用问题、想反馈 Bug 或提交功能建议，都欢迎到论坛发帖交流。', 'kratos') . '</p>'
                . '<p style="margin:0;font-size:13px;color:#5b7799;">' . __('也可以在论坛里分享你的建站配置与皮肤搭配，和其他站长互相取经。', 'kratos') . '</p>'
                . '</div>'
                . '<div style="flex:0 0 auto;">'
                . '<a href="https://bbs.lifengdi.com/" target="_blank" rel="noopener noreferrer" style="display:inline-block;padding:10px 22px;background:#2874d0;color:#fff;border-radius:8px;text-decoration:none;font-size:14px;font-weight:600;box-shadow:0 4px 14px rgba(40,116,208,0.24);">' . __('前往主题论坛', 'kratos') . ' &rarr;</a>'
                . '<p style="margin:8px 0 0;font-size:12px;color:#5b7799;text-align:center;">bbs.lifengdi.com</p>'
                . '</div>'
                . '</div>',
        ),
        array(
            'type' => 'subheading',
            'content' => __('微信赞赏', 'kratos'),
        ),
        array(
            'type' => 'content',
            'content' => '<div style="display:flex;align-items:center;gap:24px;flex-wrap:wrap;padding:20px 24px;background:linear-gradient(135deg,#fff7f3 0%,#ffeae0 100%);border-radius:14px;border:1px solid #ffd9c8;">'
                . '<div style="flex:0 0 auto;">'
                . '<img src="' . esc_url(get_template_directory_uri() . '/assets/img/reward.png') . '" alt="' . esc_attr__('微信赞赏', 'kratos') . '" style="width:160px;height:160px;display:block;border-radius:10px;background:#fff;padding:8px;box-shadow:0 4px 14px rgba(255,107,71,0.18);" />'
                . '</div>'
                . '<div style="flex:1 1 240px;min-width:240px;color:#5c3b30;line-height:1.7;">'
                . '<p style="margin:0 0 6px;font-size:16px;font-weight:600;color:#ff6b47;">' . __('如果这个主题让你的小站更温暖，欢迎请作者喝杯热咖啡 ☕', 'kratos') . '</p>'
                . '<p style="margin:0 0 4px;font-size:13px;">' . __('开源不易，每一份赞赏都是继续打磨主题的动力。', 'kratos') . '</p>'
                . '<p style="margin:0;font-size:13px;color:#8a6a5d;">' . __('打开微信扫一扫左侧二维码，即可向作者表达你的支持。感谢有你 ❤', 'kratos') . '</p>'
                . '</div>'
                . '</div>',
        ),
        array(
            'type' => 'subheading',
            'content' => __('版权声明', 'kratos'),
        ),
        array(
            'type' => 'content',
            'content' => __(
                '<p>本主题 <strong>Kratos-plus</strong> 由 <a href="https://www.lifengdi.com" target="_blank">Dylan Li</a> 在 <a href="https://github.com/seatonjiang/kratos" target="_blank">Kratos</a> 主题（原作者 Seaton Jiang）的基础上二次开发，新增可视化代码高亮、布局自定义、评论数学验证码等功能。</p>'
                . '<p>本主题继承原主题 <a href="https://www.gnu.org/licenses/gpl-3.0.html" target="_blank">GNU GPL-3.0</a> 协议许可，原作者及所有引用第三方组件的版权署名均予以保留。再次分发须遵守 GPL-3.0 协议要求，包括开源、保留版权声明和许可信息。</p>',
                'kratos'
            ),
        ),
    ),
));
