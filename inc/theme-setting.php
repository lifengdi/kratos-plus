<?php

/**
 * 站点相关函数
 * @author Seaton Jiang <hi@seatonjiang.com>
 * @author Dylan Li (Kratos-plus fork) <https://www.lifengdi.com>
 * @license GPL-3.0 License
 * @version 2023.04.05
 */

// 标题配置：核心 title-tag 的分段（title / page / tagline / site），
// 站点名与「第 N 页」由核心按同样顺序拼装，这里只补首页的副标题回落。
add_filter('document_title_parts', function ($parts) {
    if ((is_home() || is_front_page()) && empty($parts['tagline'])) {
        $tagline = get_bloginfo('description', 'display');
        if ($tagline) {
            $parts['tagline'] = $tagline;
        }
    }
    return $parts;
});

// 哀悼黑白站点
function mourning()
{
    if (kratos_option('g_rip', false)) {
        echo '<style type="text/css">html{filter: grayscale(100%);-webkit-filter: grayscale(100%);-moz-filter: grayscale(100%);-ms-filter: grayscale(100%);-o-filter: grayscale(100%);filter: progid:DXImageTransform.Microsoft.BasicImage(grayscale=1);filter: gray;-webkit-filter: grayscale(1); } </style>';
    }
}

/**
 * 特色页面的分页地址：专属模板页走路径（/slug/page/2/），短代码插在别处走参数（?xx_page=2）。
 *
 * 说说 / 走心评论 / 时间轴 / 博友圈 的内容虽由短代码渲染，但用专属模板建出来的页面
 * 本身就是一个独立列表页，URL 应当和文章列表一致。而同一个短代码可以插进任意页面，
 * 甚至一页插两个（两个独立分页器），路径里放不下两个页码 —— 那种场景继续用参数。
 *
 * 路径分页要求站点启用了固定链接：朴素结构（?p=123）下没有 /page/N/ 可用。
 * 注意 Page 的 /slug/2/ 形式不能用 —— 核心 redirect_canonical() 会按正文
 * <!--nextpage--> 的分页数判定「页码越界」并 301 回第一页；/slug/page/N/ 才落到 paged。
 */
function kratos_featured_pagers()
{
    return (array) apply_filters('kratos_featured_pagers', array());
}

// 本主题的专属模板分页表挂在 filter 上而不是写死在函数里：配套插件的 SEO（canonical 自指、旧参数 301）
// 读的是同一个 filter，主题不能被插件调用函数
add_filter('kratos_featured_pagers', function ($pagers) {
    return $pagers + array(
        'ss_page'  => 'page-shuoshuo.php',
        'khc_page' => 'page-heart-comments.php',
        'tl_page'  => 'page-timeline.php',
        'ffd_page' => 'page-friend-feed.php',
    );
}, 5);

// 配套插件 SEO 的兜底分享图（文章无配图且「收录配置」没设分享图时）
add_filter('kratos_companion_default_share_image', function ($url) {
    return $url !== '' ? $url : ASSET_PATH . '/assets/img/default.jpg';
});

/** 当前请求是否处于「专属模板页 + 可用路径分页」状态 */
function kratos_featured_path_paging($template)
{
    return (bool) get_option('permalink_structure')
        && is_page()
        && function_exists('is_page_template')
        && is_page_template($template);
}

/** 当前页码：路径式读 paged，参数式读 $_GET[$param] */
function kratos_featured_current_page($template, $param)
{
    if (kratos_featured_path_paging($template)) {
        // 静态首页下 WP_Query::parse_query 会把 paged 搬到 page（核心为
        // <!--nextpage--> 做的修正），所以两个变量都要读。
        return max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
    }

    return isset($_GET[$param]) ? max(1, (int) $_GET[$param]) : 1;
}

/**
 * 分页链接（未转义，调用方自己 esc_url）。
 *
 * @param int    $page     目标页码
 * @param string $template 专属模板文件名
 * @param string $param    参数式分页的参数名
 * @param string $anchor   锚点，形如 '#kratos-shuoshuo-feed'
 */
function kratos_featured_page_url($page, $template, $param, $anchor = '')
{
    $page = max(1, (int) $page);

    if (kratos_featured_path_paging($template)) {
        $base = get_permalink();
        $url  = $page > 1 ? user_trailingslashit(trailingslashit($base) . 'page/' . $page, 'paged') : $base;
    } else {
        $url = $page > 1 ? add_query_arg($param, $page, remove_query_arg($param)) : remove_query_arg($param);
    }

    return $url . $anchor;
}

/**
 * 短码由配套插件提供、模板属于主题的专属页：给 body 打标，让皮肤层豁免对外层 .details 的装饰。
 */
add_filter('body_class', function ($classes) {
    $map = array(
        'page-heart-comments.php'  => 'is-kratos-heart-page',
        'page-top-commenters.php'  => 'is-kratos-topcommenters-page',
        'page-friend-links.php'    => 'is-kratos-friend-links-page',
        'page-friend-feed.php'     => 'is-kratos-friend-feed-page',
        'page-site-dashboard.php'  => 'is-kratos-dashboard-page',
        'page-visitor-center.php'  => 'is-kratos-visitor-center-page',
        'page-archives.php'        => 'is-kratos-archives-page',
        'page-timeline.php'        => 'is-kratos-timeline-page',
        'page-yearly-review.php'   => 'is-kratos-yearly-review-page',
    );
    foreach ($map as $template => $class) {
        if (is_page_template($template)) {
            $classes[] = $class;
            break;
        }
    }
    return $classes;
});
