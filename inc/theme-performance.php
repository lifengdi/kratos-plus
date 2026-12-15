<?php

/**
 * 性能优化
 *
 * 「减少请求 / 减少查询 / 减少写库 / 改善 LCP」这一类开关，全部可在主题选项
 * 「基础设置 → 性能优化」里逐项关闭。不含整页缓存、图片转码、CSS/JS 合并压缩。
 *
 * @author Dylan Li (Kratos-plus)
 * @license GPL-3.0 License
 */

defined('ABSPATH') || exit;

/** 开关读取（性能项统一前缀 g_perf_）。 */
function kratos_perf_on($key, $default = true)
{
    return (bool) kratos_option($key, $default);
}

/**
 * 读取一个「每个请求都要查」的小标志 option（库表版本号、一次性刷新标记等）。
 *
 * 不进 alloptions 的 option 每次 get_option 都是一条 SELECT。写入方传 autoload=true，
 * 但已存在且值不变时 update_option() 不会改 autoload 字段（早期版本写的行是 off），
 * 所以在第一次读到时顺手迁成 autoload，之后零查询。
 */
function kratos_flag_option($name)
{
    $all = wp_load_alloptions();
    if (isset($all[$name])) {
        return maybe_unserialize($all[$name]);
    }
    $value = get_option($name);
    if ($value !== false && function_exists('wp_set_option_autoload')) {
        wp_set_option_autoload($name, true);
    }
    return $value;
}

/** 是否在当前请求输出侧边栏。首页/页面的侧栏开关、移动端 UA 开关都会关掉它。 */
function kratos_perf_show_sidebar()
{
    if (function_exists('kratos_sidebar_off') && kratos_sidebar_off()) {
        return false;
    }
    if (kratos_perf_on('g_perf_mobile_no_sidebar', true) && wp_is_mobile()) {
        return false;
    }
    return true;
}

/* ============================================================
 *  A1b 按页面卸载弹层 / 灯箱 / 代码高亮
 * ============================================================ */

/** 当前请求的正文（非单页返回空串）。 */
function kratos_perf_current_content()
{
    if (!is_singular()) {
        return '';
    }
    $post = get_post();
    return $post ? (string) $post->post_content : '';
}

/**
 * 把「这一页用不到」的资源摘掉。
 *
 * 特色首页实测要等 15 个渲染阻塞 CSS，其中灯箱、弹层、代码高亮三套都是这页
 * 根本不会用到的 —— 弱网下省的不是那点字节，是十来次串行往返。
 *
 * 判定都取自正文，不做 UA / 页面类型的猜测：
 *   - 灯箱（lightgallery）：正文没有 <img>、没有 [gallery] 就不需要；
 *   - layer 弹层：只有点赞提示、打赏面板、说说点赞会用，全在单页；
 *   - 代码高亮（Prism / highlight.js）：正文没有 <pre>/<code> 就不需要
 *     （codehl 只挂在 the_content 上，不处理评论，所以看正文是准的）。
 */
function kratos_perf_dequeue_page_assets()
{
    if (is_admin() || !kratos_perf_on('g_perf_asset_ondemand', true)) {
        return;
    }

    $content = kratos_perf_current_content();

    // 灯箱绑在 #lightgallery（整个内容区）上，正文/说说里有图才有意义。
    // 判定不到的情况（短代码渲染出来的图）由下面 the_content 阶段的兜底补回来。
    $needs_lightbox = strpos($content, '<img') !== false
        || has_shortcode($content, 'gallery')
        || is_page_template('page-shuoshuo.php')
        || is_singular('shuoshuo');
    if (!$needs_lightbox) {
        wp_dequeue_script('lightgallery');
        wp_dequeue_style('lightgallery');
    }

    // layer 弹层的三个用处：文章点赞提示、打赏面板、说说点赞。
    // 注意不能写 is_singular()：特色首页本身就是「页面」，会被判成需要。
    $needs_layer = is_single()
        || is_page_template('page-shuoshuo.php')
        || is_singular('shuoshuo');
    if (!$needs_layer) {
        wp_dequeue_script('layer');
        wp_dequeue_style('layer');
    }

    if (!preg_match('/<(?:pre|code)[\s>]/i', $content)) {
        foreach (array('kratos-prism', 'kratos-prism-toolbar', 'kratos-prism-linenum', 'kratos-hljs', 'kratos-hljs-style') as $handle) {
            wp_dequeue_style($handle);
        }
        foreach (array('kratos-prism-core', 'kratos-prism-autoloader', 'kratos-prism-toolbar', 'kratos-prism-copy', 'kratos-prism-linenum', 'kratos-hljs') as $handle) {
            wp_dequeue_script($handle);
        }
    }
}
// 100：晚于 codehl 的 30，也晚于 theme_autoload
add_action('wp_enqueue_scripts', 'kratos_perf_dequeue_page_assets', 100);

/**
 * 灯箱的兜底入队。
 *
 * 上面按「原始正文里有没有 <img>」判定，短代码渲染出来的图片判不到。
 * 短代码运行在 the_content 阶段，此时页脚脚本还没打印，入队仍然有效
 * （与配套插件里 DPlayer 的按需加载同一套路）。
 *
 * @param string $content 已渲染的正文
 * @return string 原样返回
 */
function kratos_perf_lightbox_fallback($content)
{
    if (is_admin() || !kratos_perf_on('g_perf_asset_ondemand', true)) {
        return $content;
    }
    if (!is_singular() || wp_script_is('lightgallery', 'enqueued')) {
        return $content;
    }
    if (strpos((string) $content, '<img') === false) {
        return $content;
    }
    if (!wp_script_is('lightgallery', 'registered')) {
        return $content;
    }

    wp_enqueue_script('lightgallery');
    wp_enqueue_style('lightgallery');

    return $content;
}
add_filter('the_content', 'kratos_perf_lightbox_fallback', 99);

/* ============================================================
 *  A1c 把 jQuery 挪到页脚
 * ============================================================ */

/**
 * 让 jQuery 跟着依赖它的脚本一起进页脚。
 *
 * WordPress 有个反直觉的行为：**依赖项不会被提升到页脚组**。核心注册 jquery 时
 * 没有 in_footer，`WP_Scripts::set_group()` 对「递归进来的依赖」不执行提升，
 * 于是即使主题所有脚本（layer / kratos.js …）都声明了 in_footer=true，jQuery
 * 仍然打印在 <head> 里，而且是同步 <script> —— 阻塞解析与首次绘制。
 * 表现就是「浏览器标题已经变了，正文还是白的」，实测这一个文件 gzip 后 31KB。
 *
 * 只有在「没有任何 head 组脚本依赖 jQuery」时才搬，避免把某个插件在 <head>
 * 里就要用 $ 的脚本搞坏。
 */
/**
 * $handle 的依赖闭包里是否含 jquery（含自身即为 true）。$seen 防循环依赖死递归。
 */
function kratos_perf_deps_jquery($handle, $scripts, &$seen = array())
{
    if (isset($seen[$handle]) || !isset($scripts->registered[$handle])) {
        return false;
    }
    $seen[$handle] = true;
    foreach ((array) $scripts->registered[$handle]->deps as $dep) {
        if ($dep === 'jquery' || $dep === 'jquery-core') {
            return true;
        }
        if (kratos_perf_deps_jquery($dep, $scripts, $seen)) {
            return true;
        }
    }
    return false;
}

function kratos_perf_jquery_to_footer()
{
    if (is_admin() || !kratos_perf_on('g_perf_jquery_footer', true)) {
        return;
    }

    $scripts = wp_scripts();

    // head 组里还有人依赖 jQuery 就不动它。必须查**传递**依赖：插件常靠
    // wp-util / thickbox 这类中间 handle 间接吃 jQuery，只比对直接 deps 会漏，
    // 结果那个脚本留在 head、jQuery 去了页脚 → jQuery is not defined。
    foreach ($scripts->queue as $handle) {
        if (!isset($scripts->registered[$handle])) {
            continue;
        }
        $obj = $scripts->registered[$handle];
        $grp = isset($obj->extra['group']) ? (int) $obj->extra['group'] : 0;
        if ($grp === 0 && kratos_perf_deps_jquery($handle, $scripts)) {
            return;
        }
    }

    foreach (array('jquery', 'jquery-core', 'jquery-migrate') as $handle) {
        if (!isset($scripts->registered[$handle])) {
            continue;
        }
        $scripts->add_data($handle, 'group', 1);
        // 光设 group 数据不够：如果分组已经被算过一轮（某些插件会提前触发
        // all_deps），WP_Dependencies::set_group() 里的
        // `if ($this->groups[$handle] <= $group) return false;` 会拒绝把它
        // 往后挪，jQuery 就永远钉在 head 里。清掉缓存的分组，让打印时重算。
        unset($scripts->groups[$handle]);
    }
}
// 101：晚于本文件其它 dequeue（100），此时 queue 已成形
add_action('wp_enqueue_scripts', 'kratos_perf_jquery_to_footer', 101);

/* ============================================================
 *  A2 卸载 Gutenberg 前台样式
 * ============================================================ */

/**
 * 卸载区块样式（wp-block-library / classic-theme-styles / global-styles 等）。
 * 当前文章本身用区块编辑器写的（has_blocks）时不卸载。
 */
function kratos_perf_dequeue_block_css()
{
    if (is_admin() || !kratos_perf_on('g_perf_block_css', true)) {
        return;
    }
    if (is_singular()) {
        $post = get_post();
        if ($post && function_exists('has_blocks') && has_blocks($post->post_content)) {
            return;
        }
    }

    foreach (array('wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'global-styles') as $handle) {
        wp_dequeue_style($handle);
        wp_deregister_style($handle);
    }
}
add_action('wp_enqueue_scripts', 'kratos_perf_dequeue_block_css', 100);

/** 摘掉 wp_footer 阶段补输出的 global styles 与 SVG 滤镜。 */
function kratos_perf_remove_global_styles()
{
    if (is_admin() || !kratos_perf_on('g_perf_block_css', true)) {
        return;
    }
    remove_action('wp_enqueue_scripts', 'wp_enqueue_global_styles');
    remove_action('wp_footer', 'wp_enqueue_global_styles', 1);
    remove_action('wp_body_open', 'wp_global_styles_render_svg_filters');
    remove_action('wp_footer', 'wp_global_styles_render_svg_filters');
}
add_action('wp', 'kratos_perf_remove_global_styles');

/* ============================================================
 *  A4 移除 jQuery Migrate
 * ============================================================ */

/** 把 jquery-migrate 从 jquery 的依赖里摘掉。 */
function kratos_perf_remove_jquery_migrate($scripts)
{
    if (is_admin() || !kratos_perf_on('g_perf_jquery_migrate', true)) {
        return;
    }
    if (!empty($scripts->registered['jquery'])) {
        $deps = &$scripts->registered['jquery']->deps;
        $deps = array_diff($deps, array('jquery-migrate'));
    }
}
add_action('wp_default_scripts', 'kratos_perf_remove_jquery_migrate');

/* ============================================================
 *  A7 资源域 preconnect / dns-prefetch
 * ============================================================ */

/**
 * 输出资源域 hint。域名从各功能的选项里推导，没开启的功能不输出。
 * 前 4 个走 preconnect，其余降级 dns-prefetch。
 */
function kratos_perf_resource_hints($urls, $relation_type)
{
    if (!kratos_perf_on('g_perf_hints', true)) {
        return $urls;
    }

    $hosts = array();

    if (kratos_option('g_cdn', false)) {
        $hosts[] = 'https://cdn.jsdelivr.net';
    }

    // Gravatar 加速域
    $grav = kratos_option('g_replace_gravatar_url_fieldset', array());
    if (!empty($grav['g_replace_gravatar_url'])) {
        $map = array('loli' => 'gravatar.loli.net', 'geekzu' => 'sdn.geekzu.org');
        $srv = isset($grav['g_select_gravatar_server']) ? $grav['g_select_gravatar_server'] : 'geekzu';
        if ($srv === 'other') {
            $custom = isset($grav['g_custom_gravatar_server']) ? trim((string) $grav['g_custom_gravatar_server']) : '';
            if ($custom !== '') {
                $hosts[] = 'https://' . preg_replace('#^https?://#', '', untrailingslashit($custom));
            }
        } elseif (isset($map[$srv])) {
            $hosts[] = 'https://' . $map[$srv];
        }
    }

    // 上传目录所在域（图床 / 对象存储回源域，与站点主域不同才有意义）。
    // 首屏最大的那张图基本都在这个域上，只做 dns-prefetch 的话还要多等一次 TLS
    // 握手；preconnect 会把 DNS + TCP + TLS 一起提前做掉。
    $up = wp_get_upload_dir();
    if (!empty($up['baseurl'])) {
        $up_host = wp_parse_url($up['baseurl'], PHP_URL_HOST);
        if ($up_host && $up_host !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            $hosts[] = 'https://' . $up_host;
        }
    }

    // 对象存储 / 图片处理加速域
    $storages = array(
        'g_cos_fieldset'  => array('g_cos', 'g_cos_url'),
        'g_imgx_fieldset' => array('g_imgx', 'g_imgx_url'),
    );
    foreach ($storages as $set => $keys) {
        list($enable_key, $url_key) = $keys;
        $fs = kratos_option($set, array());
        if (!is_array($fs) || empty($fs[$enable_key]) || empty($fs[$url_key])) {
            continue;
        }
        $hosts[] = 'https://' . preg_replace('#^https?://#', '', untrailingslashit(trim((string) $fs[$url_key])));
    }

    // 手填的额外域（每行一个）
    $extra = (string) kratos_option('g_perf_hints_hosts', '');
    foreach (preg_split('/[\r\n,]+/', $extra) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $hosts[] = preg_match('#^https?://#', $line) ? untrailingslashit($line)
            : 'https://' . untrailingslashit($line);
    }

    $hosts = array_values(array_unique(array_filter($hosts)));
    if (empty($hosts)) {
        return $urls;
    }

    if ($relation_type === 'preconnect') {
        return array_merge($urls, array_slice($hosts, 0, 4));
    }
    if ($relation_type === 'dns-prefetch') {
        return array_merge($urls, array_slice($hosts, 4));
    }
    return $urls;
}
add_filter('wp_resource_hints', 'kratos_perf_resource_hints', 10, 2);

/* ============================================================
 *  A8 LCP 图片优化
 * ============================================================ */

/** 本次请求已出现的图片计数。 */
function kratos_perf_img_seen($increment = true)
{
    static $n = 0;
    if ($increment) {
        $n++;
    }
    return $n;
}

/** 首图判定：只在前台、且尚未出现过图片时成立。 */
function kratos_perf_is_first_img()
{
    return !is_admin() && kratos_perf_on('g_perf_lcp', true) && kratos_perf_img_seen() === 1;
}

/** wp_get_attachment_image() 的属性：统一 decoding=async，首图 eager + high。 */
function kratos_perf_attachment_image_attributes($attr)
{
    if (is_admin() || !kratos_perf_on('g_perf_lcp', true)) {
        return $attr;
    }
    if (empty($attr['decoding'])) {
        $attr['decoding'] = 'async';
    }
    if (kratos_perf_is_first_img()) {
        $attr['loading'] = 'eager';
        $attr['fetchpriority'] = 'high';
    }
    return $attr;
}
add_filter('wp_get_attachment_image_attributes', 'kratos_perf_attachment_image_attributes', 20);

/** 正文里的 <img>（WP 6.0+ 的 wp_content_img_tag）同样处理。 */
function kratos_perf_content_img_tag($filtered_image)
{
    if (is_admin() || !kratos_perf_on('g_perf_lcp', true)) {
        return $filtered_image;
    }
    return kratos_perf_mark_img($filtered_image);
}
add_filter('wp_content_img_tag', 'kratos_perf_content_img_tag', 20);

/**
 * 给一段 <img ...> HTML 补 decoding/loading/fetchpriority。
 * 第一张图 → eager + high，其余保持原样。主题里手写的 <img> 都要过这一层，
 * 否则不进首图计数、也拿不到属性。
 *
 * @param string $html 单个 <img> 标签
 * @return string
 */
function kratos_perf_mark_img($html)
{
    if (!is_string($html) || strpos($html, '<img') === false) {
        return $html;
    }
    if (is_admin() || !kratos_perf_on('g_perf_lcp', true)) {
        return $html;
    }

    $first = kratos_perf_is_first_img();

    if (strpos($html, 'decoding=') === false) {
        $html = preg_replace('/<img\b/', '<img decoding="async"', $html, 1);
    }
    if ($first) {
        if (preg_match('/\bloading\s*=\s*["\']lazy["\']/i', $html)) {
            $html = preg_replace('/\bloading\s*=\s*["\']lazy["\']/i', 'loading="eager"', $html, 1);
        } else {
            $html = preg_replace('/<img\b/', '<img loading="eager"', $html, 1);
        }
        if (stripos($html, 'fetchpriority=') === false) {
            $html = preg_replace('/<img\b/', '<img fetchpriority="high"', $html, 1);
        }
    }
    return $html;
}

/**
 * 顶部横幅图地址：array('desktop' => url, 'mobile' => url|null)。
 *
 * 用户没换过图时（存的仍是主题自带 background.jpg，或空）改用同目录的 WebP：
 * desktop 为原图转码（270K → 175K），mobile 为原图正中 1080×400 原分辨率裁切（98K）——
 * 横幅 cover 居中、手机端高 290px，≤767px 宽时最多只露出中间 767/290×400 ≈ 1060px，
 * 裁切不丢可见内容；若改成等比缩小，手机上会再被放大一倍而发糊。
 * 用户自定义的图原样返回，mobile 为 null。
 */
function kratos_banner_sources()
{
    // 未保存过（null）或仍是自带默认图才换；用户显式清空（''）保持无图
    $url = kratos_option('top_img', null);
    if ($url === null || substr((string) $url, -strlen('/assets/img/background.jpg')) === '/assets/img/background.jpg') {
        return array(
            'desktop' => ASSET_PATH . '/assets/img/background.webp',
            'mobile'  => ASSET_PATH . '/assets/img/background-m.webp',
        );
    }
    return array('desktop' => (string) $url, 'mobile' => null);
}

/**
 * 横幅预加载 + 手机端换图。
 *
 * 横幅是 header.php 内联 style 里的 background-image，浏览器要等渲染阻塞的 CSS 全部到齐、
 * 算完样式才会发起请求，而它恰恰是首屏 LCP。preload 让它与 CSS 并行下载。
 * 两条 preload 用 media 互斥，每个访客只下其中一张。
 * 手机换图规则要压过内联 style，只能 !important；选择器必须带 .k-header ——
 * 各模板的正文容器是 .k-main.banner 里的 .content，裸写 .banner .content 会把横幅铺到正文背后。
 */
function kratos_perf_banner_head()
{
    if (is_admin() || empty($GLOBALS['kratos_theme_header']) || !kratos_option('top_img_switch', true)) {
        return;
    }
    $src = kratos_banner_sources();
    if ($src['desktop'] === '') {
        return;
    }
    $lcp = kratos_perf_on('g_perf_lcp', true);
    if ($lcp) {
        // 横幅才是首屏最大元素：占掉「首图」名额，免得列表第一张缩略图也拿 fetchpriority=high 跟它抢带宽。
        // 核心 6.3+ 自己也会给首张大图加 high，要一并用它的开关关掉。
        kratos_perf_img_seen();
        if (function_exists('wp_high_priority_element_flag')) {
            wp_high_priority_element_flag(false);
        }
    }
    if ($src['mobile']) {
        if ($lcp) {
            echo '<link rel="preload" as="image" fetchpriority="high" media="(min-width: 768px)" href="' . esc_url($src['desktop']) . '">' . "\n";
            echo '<link rel="preload" as="image" fetchpriority="high" media="(max-width: 767px)" href="' . esc_url($src['mobile']) . '">' . "\n";
        }
        echo '<style id="kratos-banner-m">@media (max-width: 767px){.k-header .banner .content{background-image:url("' . esc_url($src['mobile']) . '")!important}}</style>' . "\n";
    } elseif ($lcp) {
        echo '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url($src['desktop']) . '">' . "\n";
    }
}
// 优先级 2：紧跟 charset/viewport 之后、早于样式表输出，让预加载尽早被解析器看到
add_action('wp_head', 'kratos_perf_banner_head', 2);

/**
 * 前台重建 autoload 缓存前的短锁：持久对象缓存下并发请求同时 update_option 会互相覆盖 alloptions 缓存
 * （核心已知问题），可能冲掉同一时刻别处的 option 改动。没有持久缓存时不存在这个竞争，wp_cache_add
 * 也只在本请求内有效，直接放行。拿不到锁的请求用旧值或只算不写。
 */
function kratos_rebuild_lock($name)
{
    return !wp_using_ext_object_cache() || wp_cache_add($name, 1, 'kratos_lock', 30);
}

function kratos_rebuild_unlock($name)
{
    if (wp_using_ext_object_cache()) {
        wp_cache_delete($name, 'kratos_lock');
    }
}

/** 这几个缓存是 autoload，每个请求都会载入；换掉主题后不再有人读，顺手删掉（切回来会自动重建）。 */
function kratos_perf_drop_autoload_caches()
{
    foreach (array('kratos_smilies_groups', 'kratos_about_stats') as $name) {
        delete_option($name);
    }
}
add_action('switch_theme', 'kratos_perf_drop_autoload_caches');

/* ============================================================
 *  B2 次级查询瘦身
 * ============================================================ */

/**
 * 给主题自己的**非分页**次级查询补上省查询的参数。
 *
 * - no_found_rows：不算总数
 * - update_post_term_cache：模板不输出分类/标签时才关（否则反而更慢）
 * - update_post_meta_cache：模板不读任何 post meta 时才关（缩略图算读 meta）
 * - lazy_load_term_meta：term meta 一律不预热
 *
 * 分页查询不能用（要靠 found_rows 算 max_num_pages）。
 *
 * @param array $args WP_Query 参数
 * @param array $opts no_terms / no_meta：确认模板不用 term / meta 时置 true
 * @return array
 */
function kratos_lean_query_args(array $args, array $opts = array())
{
    if (!kratos_perf_on('g_perf_query_lean', true)) {
        return $args;
    }

    $opts = array_merge(array('no_terms' => false, 'no_meta' => false), $opts);

    if (!isset($args['no_found_rows'])) {
        $args['no_found_rows'] = true;
    }
    if (!isset($args['lazy_load_term_meta'])) {
        $args['lazy_load_term_meta'] = false;
    }
    // no_terms 只在「固定链接不含 %category%」时才敢关：含 %category% 时
    // get_permalink() 会去查每篇文章的分类，关掉批量预热等于把 1 条查询
    // 换成每篇 1 条（列表页几乎都要出链接，必踩）。
    if ($opts['no_terms'] && !isset($args['update_post_term_cache'])
        && strpos((string) get_option('permalink_structure'), '%category%') === false) {
        $args['update_post_term_cache'] = false;
    }
    if ($opts['no_meta'] && !isset($args['update_post_meta_cache'])) {
        $args['update_post_meta_cache'] = false;
    }
    return $args;
}

/* ============================================================
 *  评论提交提速：发信与缓存失效挪到响应之后
 * ============================================================ */

/**
 * 评论提交时，把核心通知邮件与主题各处缓存失效从钩子上摘下来
 * 入队，等响应 flush 给浏览器之后再按原参数调用。
 */

/** 延后执行队列。 */
function &kratos_perf_deferred_queue()
{
    static $queue = array();
    return $queue;
}

/** 把一个回调压入队列，并确保收尾只注册一次。 */
function kratos_perf_defer($callback, array $args = array())
{
    $queue   = &kratos_perf_deferred_queue();
    $queue[] = array('cb' => $callback, 'args' => $args);

    static $registered = false;
    if ($registered) {
        return;
    }
    $registered = true;

    register_shutdown_function('kratos_perf_run_deferred');
}

/** 先把响应彻底交出去，再执行队列里的任务。 */
function kratos_perf_run_deferred()
{
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        if (!headers_sent()) {
            header('Connection: close');
        }
        while (ob_get_level()) {
            ob_end_flush();
        }
        flush();
    }
    ignore_user_abort(true);
    @set_time_limit(120);

    $queue = &kratos_perf_deferred_queue();
    foreach ($queue as $item) {
        if (!is_callable($item['cb'])) {
            continue;
        }
        try {
            call_user_func_array($item['cb'], $item['args']);
        } catch (Throwable $e) {
            error_log('[kratos_perf] deferred task failed: ' . $e->getMessage());
        }
    }
    $queue = array();
}

/**
 * 需要延后的回调表：hook => [[callback, priority, accepted_args], ...]
 * 只含主题自己与 WP 核心的命名函数。配套插件的发信 / 缓存失效由插件自己的同名机制延后
 * （modules/comment-async.php，读同一个开关），这里不要再列插件函数。
 */
function kratos_perf_deferrable_map()
{
    return array(
        'wp_insert_comment' => array(
            array('kratos_home_flush_cache', 10, 1),
        ),
        'comment_post' => array(
            array('wp_new_comment_notify_moderator', 10, 1),
            array('wp_new_comment_notify_postauthor', 10, 1),
        ),
    );
}

/**
 * 摘除 + 入队。挂在各 hook 的优先级 1，即所有目标回调之前。
 * 用 has_action() 回报的真实优先级去摘（别人可能以别的优先级重挂过）。
 *
 * @param mixed ...$args 原钩子参数，原样转交给延后执行的回调
 */
function kratos_perf_defer_comment_hooks(...$args)
{
    if (!kratos_perf_on('g_perf_comment_async', true)) {
        return $args[0];
    }

    $hook = current_filter();
    $map  = kratos_perf_deferrable_map();
    if (empty($map[$hook])) {
        return $args[0];
    }

    foreach ($map[$hook] as $entry) {
        list($cb, $priority, $accepted) = $entry;
        $found = has_action($hook, $cb);
        if ($found === false) {
            continue;
        }
        remove_action($hook, $cb, is_int($found) ? $found : $priority);
        kratos_perf_defer($cb, array_slice($args, 0, $accepted));
    }

    return $args[0];
}
add_action('wp_insert_comment', 'kratos_perf_defer_comment_hooks', 1, 2);
add_action('comment_post', 'kratos_perf_defer_comment_hooks', 1, 3);
