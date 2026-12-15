<?php

/**
 * 文章相关函数
 * @author Seaton Jiang <hi@seatonjiang.com>
 * @author Dylan Li (Kratos-plus fork) <https://www.lifengdi.com>
 * @license GPL-3.0 License
 * @version 2023.04.04
 */

// 文章链接添加 target 和 rel
function content_nofollow($content)
{
    $regexp = "<a\s[^>]*href=['\"][^#]([^'\"]*?)\\1[^>]*>";
    if (preg_match_all("/$regexp/siU", $content, $matches, PREG_SET_ORDER)) {
        if (!empty($matches) && !empty(get_option('siteurl'))) {
            $srcUrl = get_option('siteurl');
            for ($i = 0; $i < count($matches); $i++) {
                $tag = $matches[$i][0];
                $tag2 = $matches[$i][0];
                $url = $matches[$i][0];
                $noFollow = '';
                $pattern = '/target\s*=\s*"\s*_blank\s*"/';
                preg_match($pattern, $tag2, $match, PREG_OFFSET_CAPTURE);
                if (count($match) < 1) {
                    $noFollow .= ' target="_blank" ';
                }

                $pattern = '/rel\s*=\s*"\s*[n|d]ofollow\s*"/';
                preg_match($pattern, $tag2, $match, PREG_OFFSET_CAPTURE);
                if (count($match) < 1) {
                    $noFollow .= ' rel="nofollow" ';
                }

                $pos = strpos($url, $srcUrl);
                if ($pos === false) {
                    $tag = rtrim($tag, '>');
                    $tag .= $noFollow . '>';
                    $content = str_replace($tag2, $tag, $content);
                }
            }
        }
    }
    $content = str_replace(']]>', ']]>', $content);
    return $content;
}
add_filter('the_content', 'content_nofollow');

// 文章点赞
function love()
{
    global $wpdb, $post;
    $id = $_POST["um_id"];
    $action = $_POST["um_action"];
    if ($action == 'love') {
        $raters = get_post_meta($id, 'love', true);
        $expire = time() + 99999999;
        $domain = ($_SERVER['HTTP_HOST'] != 'localhost') ? $_SERVER['HTTP_HOST'] : false;
        setcookie('love_' . $id, $id, $expire, '/', $domain, false);
        if (!$raters || !is_numeric($raters)) {
            update_post_meta($id, 'love', 1);
        } else {
            update_post_meta($id, 'love', ($raters + 1));
        }
        echo get_post_meta($id, 'love', true);
    }
    die;
}
add_action('wp_ajax_nopriv_love', 'love');
add_action('wp_ajax_love', 'love');

// 热度只读不写：计数由配套插件负责，插件不在时显示停在原值
function get_post_views($echo = 1)
{
    global $post;
    return (int) get_post_meta($post->ID, 'views', true);
}

// 文章列表简介内容
function custom_excerpt_length($length)
{
    return kratos_option('g_excerpt_length', '260');
}
add_filter('excerpt_length', 'custom_excerpt_length');

// 开启特色图
add_theme_support("post-thumbnails");

// 生成适合特色图的比例图片
add_image_size('kratos-thumbnail', 512, 288, true);

// 强制图片链接到媒体文件
add_action('after_setup_theme', 'default_attachment_display_settings');
function default_attachment_display_settings()
{
    update_option('image_default_link_type', 'file');
}

// 文章特色图片
function post_thumbnail()
{
    global $post;
    $img_id = get_post_thumbnail_id();
    if (has_post_thumbnail()) {
        // 走 wp_get_attachment_image 而不是手写 <img>，以便 wp_get_attachment_image_attributes
        // filter 能命中（LQIP 模糊占位、后续任何 <img> 属性注入都靠这个 filter）。
        echo wp_get_attachment_image($img_id, 'kratos-thumbnail');
    } else {
        $content = $post->post_content;
        $img_preg = "/<img (.*?)src=\"(.+?)\".*?>/";
        preg_match($img_preg, $content, $img_src);
        $img_count = count($img_src) - 1;
        if (isset($img_src[$img_count])) {
            $img_val = $img_src[$img_count];
        }
        if (!empty($img_val)) {
            // 正文首图多半是原图直出（没有尺寸后缀也没有 srcset）。这里反查附件后
            // 改走 wp_get_attachment_image()，手机才不会为 260px 的位置下整张原图。
            echo kratos_img_tag_from_url($img_val, 'kratos-thumbnail', array(
                'alt' => esc_attr(get_the_title($post)),
            ), $post);
        } elseif (function_exists('kratos_default_thumb_is_text_mode') && kratos_default_thumb_is_text_mode()) {
            echo kratos_default_thumb_html($post);
        } else {
            echo kratos_perf_mark_img('<img src="' . kratos_option('g_postthumbnail', ASSET_PATH . '/assets/img/default.jpg') . '" loading="lazy" />');
        }
    }
}

/**
 * 列表页缩略图附件的批量预热。
 *
 * post_thumbnail() 直接调 wp_get_attachment_image()，绕过了 get_the_post_thumbnail()
 * 内部的 update_post_thumbnail_cache()，于是每篇的附件 post + meta 各单查一次。
 * 这里在主循环开始前把特色图与正文首图（_kratos_first_img_id，随文章 meta 已加载）
 * 的附件一次性预热。
 */
function kratos_prime_list_thumbnails($query)
{
    if (is_admin() || !$query->is_main_query() || $query->is_singular() || empty($query->posts)) {
        return;
    }
    $ids = array();
    foreach ($query->posts as $p) {
        if (!$p instanceof WP_Post) {
            continue;
        }
        $id = (int) get_post_meta($p->ID, '_thumbnail_id', true);
        if (!$id) {
            $id = (int) get_post_meta($p->ID, '_kratos_first_img_id', true);
        }
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    if ($ids) {
        _prime_post_caches(array_unique($ids), false, true);
    }
}
add_action('loop_start', 'kratos_prime_list_thumbnails');

// 文章列表分页
function pagelist($range = 5)
{
    global $paged, $wp_query, $max_page;
    if (!$max_page) {
        $max_page = $wp_query->max_num_pages;
    }
    if ($max_page > 1) {
        if (!$paged) {
            $paged = 1;
        }
        echo "<div class='paginations'>";
        if ($paged > 1) {
            echo '<a href="' . get_pagenum_link($paged - 1) . '" class="prev" title="上一页">' . kratos_icon('i-larrows') . '</a>';
        }
        if ($max_page > $range) {
            if ($paged < $range) {
                for ($i = 1; $i <= $range; $i++) {
                    if ($i == $paged) {
                        echo '<span class="page-numbers current">' . $i . '</span>';
                    } else {
                        echo "<a href='" . get_pagenum_link($i) . "'>$i</a>";
                    }
                }
                echo '<span class="page-numbers dots">…</span>';
                echo "<a href='" . get_pagenum_link($max_page) . "'>$max_page</a>";
            } elseif ($paged >= ($max_page - ceil(($range / 2)))) {
                if ($paged != 1) {
                    echo "<a href='" . get_pagenum_link(1) . "' class='extend' title='首页'>1</a>";
                    echo '<span class="page-numbers dots">…</span>';
                }
                for ($i = $max_page - $range + 1; $i <= $max_page; $i++) {
                    if ($i == $paged) {
                        echo '<span class="page-numbers current">' . $i . '</span>';
                    } else {
                        echo "<a href='" . get_pagenum_link($i) . "'>$i</a>";
                    }
                }
            } elseif ($paged >= $range && $paged < ($max_page - ceil(($range / 2)))) {
                if ($paged != 1) {
                    echo "<a href='" . get_pagenum_link(1) . "' class='extend' title='首页'>1</a>";
                    echo '<span class="page-numbers dots">…</span>';
                }
                for ($i = ($paged - ceil($range / 3)); $i <= ($paged + ceil(($range / 3))); $i++) {
                    if ($i == $paged) {
                        echo '<span class="page-numbers current">' . $i . '</span>';
                    } else {
                        echo "<a href='" . get_pagenum_link($i) . "'>$i</a>";
                    }
                }
                echo '<span class="page-numbers dots">…</span>';
                echo "<a href='" . get_pagenum_link($max_page) . "'>$max_page</a>";
            }
        } else {
            for ($i = 1; $i <= $max_page; $i++) {
                if ($i == $paged) {
                    echo '<span class="page-numbers current">' . $i . '</span>';
                } else {
                    echo "<a href='" . get_pagenum_link($i) . "'>$i</a>";
                }
            }
        }
        if ($paged < $max_page) {
            echo '<a href="' . get_pagenum_link($paged + 1) . '" class="next" title="下一页">' . kratos_icon('i-rarrows') . '</a>';
        }
        echo "</div>";
    }
}

/**
 * 文章评论提交脚本。
 *
 * 两个要点：
 *   1. 必须 $in_footer = true。此前没传这个参数，脚本落在 <head> 里同步执行，
 *      连带把 jQuery（gzip 后 31KB）也拽进 <head> —— 这是同步脚本，会阻塞解析
 *      与首次绘制，表现为「标题已经变了、页面还是白的」。
 *   2. 只在真正有评论表单的页面入队。此前挂在 wp_enqueue_scripts 上无条件执行，
 *      首页、列表页、归档页都白背一份。
 */
function comment_scripts()
{
    if (!is_singular() || !comments_open()) {
        return;
    }

    wp_enqueue_script('comment', ASSET_PATH . '/assets/js/comments.min.js', array('jquery'), THEME_VERSION, true);
    wp_localize_script('comment', 'ajaxcomment', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'order' => get_option('comment_order'),
        'compost' => __('评论正在提交中', 'kratos'),
        'comsucc' => __('评论提交成功', 'kratos'),
    ));
}
add_action('wp_enqueue_scripts', 'comment_scripts');

function comment_err($a)
{
    header('HTTP/1.0 500 Internal Server Error');
    header('Content-Type: text/plain;charset=UTF-8');
    echo $a;
    exit;
}

if (!function_exists('comment_callback')) :
    function comment_callback()
    {
        $comment = wp_handle_comment_submission(wp_unslash($_POST));
        $commenter = wp_get_current_commenter();
        if (is_wp_error($comment)) {
            $data = $comment->get_error_data();
            if (!empty($data)) {
                comment_err($comment->get_error_message());
            } else {
                exit;
            }
        }
        $user = wp_get_current_user();
        do_action('set_comment_cookies', $comment, $user);
        $GLOBALS['comment'] = $comment;
        if ($commenter['comment_author_email']) {
            $moderation_note = __('Your comment is awaiting moderation.');
        } else {
            $moderation_note = __('Your comment is awaiting moderation. This is a preview; your comment will be visible after it has been approved.');
        }
?>
        <li class="comment cleanfix" id="comment-<?php echo esc_attr(comment_ID()); ?>">
            <div class="avatar float-start d-inline-block me-2">
                <?php if (function_exists('get_avatar') && get_option('show_avatars')) {
                    echo get_avatar($comment, 50);
                } ?>
            </div>
            <div class="info clearfix">
                <cite class="author_name"><?php echo get_comment_author_link(); ?></cite>
                <?php if ('0' == $comment->comment_approved) : ?>
                    <em class="comment-awaiting-moderation"><?php echo $moderation_note; ?></em>
                <?php endif; ?>
                <div class="content pb-2">
                    <?php comment_text(); ?>
                </div>
                <div class="meta clearfix">
                    <div class="date d-inline-block float-start"><?php echo get_comment_date(); ?>
                        <?php if (current_user_can('edit_posts')) {
                            echo '<span class="ms-2">';
                            edit_comment_link(__('编辑', 'kratos'));
                            echo '</span>';
                        }; ?>
                    </div>
                    <div class="tool reply ms-2 d-inline-block float-end">
                        <?php if (function_exists('kratos_render_comment_reactions')) echo kratos_render_comment_reactions($comment->comment_ID); ?>
                        <?php
                        $defaults = array('add_below' => 'comment', 'respond_id' => 'respond', 'reply_text' => '<i class="kicon i-reply"></i><span class="ms-1">' . __('回复', 'kratos') . '</span>');
                        comment_reply_link(array_merge($defaults, array('depth' => 1, 'max_depth' => get_option('thread_comments_depth', 5))));
                        ?>
                    </div>
                </div>
            </div>
        </li>
    <?php die();
    }
endif;

add_action('wp_ajax_nopriv_ajax_comment', 'comment_callback');
add_action('wp_ajax_ajax_comment', 'comment_callback');

function comment_post($incoming_comment)
{
    $incoming_comment['comment_content'] = htmlspecialchars($incoming_comment['comment_content']);
    $incoming_comment['comment_content'] = str_replace("'", '&apos;', $incoming_comment['comment_content']);
    return ($incoming_comment);
}
add_filter('preprocess_comment', 'comment_post', '', 1);

function comment_display($comment_to_display)
{
    $comment_to_display = str_replace('&apos;', "'", $comment_to_display);
    return $comment_to_display;
}
add_filter('comment_text', 'comment_display', '', 1);
if (!function_exists('comment_callbacks')) :
    function comment_callbacks($comment, $args, $depth = 2)
    {
        $commenter = wp_get_current_commenter();
        if ($commenter['comment_author_email']) {
            $moderation_note = __('Your comment is awaiting moderation.');
        } else {
            $moderation_note = __('Your comment is awaiting moderation. This is a preview; your comment will be visible after it has been approved.');
        }
        $GLOBALS['comment'] = $comment;
        $kratos_is_sticky = function_exists('kratos_comment_meta_int') && kratos_comment_meta_int($comment->comment_ID, 'kratos_sticky'); ?>
        <li class="comment cleanfix<?php echo $kratos_is_sticky ? ' is-sticky' : ''; ?>" id="comment-<?php echo esc_attr(comment_ID()); ?>">
            <div class="avatar float-start d-inline-block me-2">
                <?php if (function_exists('get_avatar') && get_option('show_avatars')) {
                    echo get_avatar($comment, 50);
                } ?>
            </div>
            <div class="info clearfix">
                <cite class="author_name"><?php echo get_comment_author_link(); ?></cite>
                <?php if ($kratos_is_sticky) : ?>
                    <span class="kc-sticky-badge"><?php _e('置顶', 'kratos'); ?></span>
                <?php endif; ?>
                <?php if ('0' == $comment->comment_approved) : ?>
                    <em class="comment-awaiting-moderation"><?php echo $moderation_note; ?></em>
                <?php endif; ?>
                <div class="content pb-2">
                    <?php comment_text(); ?>
                </div>
                <div class="meta clearfix">
                    <div class="date d-inline-block float-start"><?php echo get_comment_date(); ?>
                        <?php if (current_user_can('edit_posts')) {
                            echo '<span class="ms-2">';
                            edit_comment_link(__('编辑', 'kratos'));
                            echo '</span>';
                        }; ?>
                    </div>
                    <div class="tool reply ms-2 d-inline-block float-end">
                        <?php if (function_exists('kratos_render_comment_reactions')) echo kratos_render_comment_reactions($comment->comment_ID); ?>
                        <?php
                        $defaults = array('add_below' => 'comment', 'respond_id' => 'respond', 'reply_text' => '<i class="kicon i-reply"></i><span class="ms-1">' . __('回复', 'kratos') . '</span>');
                        comment_reply_link(array_merge($defaults, array('depth' => $depth, 'max_depth' => $args['max_depth'])));
                        ?>
                    </div>
                </div>
            </div>
    <?php
    }
endif;

// 文章评论表情
if (empty(get_option('use_smilies'))) {
    update_option('use_smilies', 1);
}

function custom_smilies_src($img_src, $img, $siteurl)
{
    return ASSET_PATH . '/assets/img/smilies/' . $img;
}
add_filter('smilies_src', 'custom_smilies_src', 1, 10);

function disable_emojis_tinymce($plugins)
{
    return array_diff($plugins, array('wpemoji'));
}

/**
 * 扫描 assets/img/smilies/ 子目录，返回分组结构。
 *
 * 约定：每个一级子目录 = 一个表情包；目录里的图片文件名（去扩展名）= shortcode 名。
 * `default/` 组的 shortcode 不带前缀（如 :1:），其他组带组前缀（如 :pepe/happy:）。
 *
 * 结果存成 autoload option 而不是 transient：smilies_reset() 在文件作用域调用，每个请求
 * 都要用；带过期的 transient 不进 alloptions，每次都是一条 SELECT。键里带目录 mtime，
 * 增删表情文件后自动重建；值约 10KB，随 alloptions 一次加载。
 */
function kratos_get_smilies_groups()
{
    static $memo = null;
    if ($memo !== null) {
        return apply_filters('kratos_smilies_groups', $memo);
    }
    $base_dir = get_template_directory() . '/assets/img/smilies';
    if (!is_dir($base_dir)) {
        return array();
    }

    $mtimes = array(filemtime($base_dir));
    $group_paths = array();
    foreach ((array)scandir($base_dir) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $base_dir . '/' . $item;
        if (!is_dir($path)) {
            continue;
        }
        if (!preg_match('/^[A-Za-z0-9_\-]+$/', $item)) {
            continue;
        }
        $mtimes[] = filemtime($path);
        $group_paths[$item] = $path;
    }

    $cache_key = md5(implode('|', $mtimes));
    $cached = get_option('kratos_smilies_groups');
    if (is_array($cached) && ($cached['key'] ?? '') === $cache_key && is_array($cached['groups'] ?? null)) {
        $memo = $cached['groups'];
        return apply_filters('kratos_smilies_groups', $memo);
    }

    $allowed_ext = array('png', 'gif', 'jpg', 'jpeg', 'webp');
    $ext_pattern = '/^([A-Za-z0-9_\-]+)\.(' . implode('|', $allowed_ext) . ')$/i';
    $groups = array();

    foreach ($group_paths as $group_slug => $group_path) {
        $smilies = array();
        foreach ((array)scandir($group_path) as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            if (!preg_match($ext_pattern, $f, $m)) {
                continue;
            }
            $name = $m[1];
            $shortcode = ($group_slug === 'default')
                ? ':' . $name . ':'
                : ':' . $group_slug . '/' . $name . ':';
            $smilies[] = array(
                'shortcode' => $shortcode,
                'file' => $group_slug . '/' . $f,
                'alt' => $name,
            );
        }

        usort($smilies, function ($a, $b) {
            return strnatcasecmp($a['alt'], $b['alt']);
        });

        if (empty($smilies)) {
            continue;
        }

        $groups[$group_slug] = array(
            'label' => $group_slug === 'default' ? __('默认', 'kratos') : $group_slug,
            'smilies' => $smilies,
        );
    }

    uksort($groups, function ($a, $b) {
        if ($a === 'default') {
            return -1;
        }
        if ($b === 'default') {
            return 1;
        }
        return strcasecmp($a, $b);
    });

    update_option('kratos_smilies_groups', array('key' => $cache_key, 'groups' => $groups), true);
    $memo = $groups;

    return apply_filters('kratos_smilies_groups', $groups);
}

/**
 * 把分组拍平为 shortcode => 相对路径 的映射，供 $wpsmiliestrans 使用。
 */
function kratos_get_smilies_map()
{
    $map = array();
    foreach (kratos_get_smilies_groups() as $group) {
        foreach ($group['smilies'] as $s) {
            $map[$s['shortcode']] = $s['file'];
        }
    }
    uksort($map, function ($a, $b) {
        return strlen($b) - strlen($a);
    });
    return apply_filters('kratos_smilies_map', $map);
}

function smilies_reset()
{
    global $wpsmiliestrans;
    $wpsmiliestrans = kratos_get_smilies_map();
}
smilies_reset();

function smilies_custom_button()
{
    printf('<style> .smilies-wrap { background: #fff !important; border: 1px solid #ccc !important; box-shadow: 2px 2px 3px rgba(0, 0, 0, 0.24) !important; padding: 10px !important; position: absolute !important; top: 60px !important; width: 400px !important; display: none !important; } .smilies-wrap img { height: 24px !important; width: 24px !important; cursor: pointer !important; margin-bottom: 5px !important; } .is-active.smilies-wrap { display: block !important; } @media screen and (max-width: 782px) { #wp-content-media-buttons a { font-size: 14px !important; padding: 0 14px !important; } } </style><a id="insert-media-button" style="position:relative" class="button insert-smilies add_smilies" data-editor="content" href="javascript:;"><span class="dashicons dashicons-smiley" style="line-height: 26px;"></span>' . __('添加表情', 'kratos') . '</a> <div class="smilies-wrap">' . get_wpsmiliestrans() . '</div> <script>jQuery(document).ready(function () { jQuery(document).on("click", ".insert-smilies", function () { if (jQuery(".smilies-wrap").hasClass("is-active")) { jQuery(".smilies-wrap").removeClass("is-active"); } else { jQuery(".smilies-wrap").addClass("is-active"); } }); jQuery(document).on("click", ".add-smily", function () { send_to_editor(" " + jQuery(this).data("smilies") + " "); jQuery(".smilies-wrap").removeClass("is-active"); return false; }); });</script>');
}
add_action('media_buttons', 'smilies_custom_button');

function get_wpsmiliestrans()
{
    $output = '';
    foreach (kratos_get_smilies_groups() as $group_slug => $group) {
        $output .= '<div class="smilies-group" data-group="' . esc_attr($group_slug) . '"><span class="smilies-group-label">' . esc_html($group['label']) . '</span>';
        foreach ($group['smilies'] as $s) {
            $output .= '<a class="add-smily" data-smilies="' . esc_attr($s['shortcode']) . '"><img class="wp-smiley" src="' . esc_url(ASSET_PATH . '/assets/img/smilies/' . $s['file']) . '" alt="' . esc_attr($s['alt']) . '" /></a>';
        }
        $output .= '</div>';
    }
    return $output;
}

// 文章评论增强
function comment_add_at($comment_text, $comment = null)
{
    if ($comment->comment_parent > 0) {
        // 用 get_comment_link 而不是裸 #comment-N：开了评论分页时父评论可能不在当前页，
        // 它会带上 comment-page 参数再拼锚点。
        $prefix = '<a class="comment-at" href="' . esc_url(get_comment_link($comment->comment_parent)) . '">@'
            . get_comment_author($comment->comment_parent) . '</a> ';
        // Markdown（comment_text@1）已经生成块级 <p>，前缀直接拼在最前面会被 <p> 顶到上一行，
        // 所以塞进首段内部；无 <p> 时（未开 Markdown，wpautop 在 30 之后才跑）照旧前置。
        if (preg_match('#^\s*<p>#', $comment_text, $m)) {
            $comment_text = $m[0] . $prefix . substr($comment_text, strlen($m[0]));
        } else {
            $comment_text = $prefix . $comment_text;
        }
    }

    return $comment_text;
}
add_filter('comment_text', 'comment_add_at', 20, 2);

function recover_comment_fields($comment_fields)
{
    $comment = array_shift($comment_fields);
    $comment_fields = array_merge($comment_fields, array('comment' => $comment));
    return $comment_fields;
}
add_filter('comment_form_fields', 'recover_comment_fields');


// 主页轮播
function kratos_carousel()
{
    if (kratos_option('g_carousel', false)) {
        $slide = 0;
        $item = 0;
        $output = '<div id="indexCarousel" class="carousel article-carousel slide" data-bs-ride="carousel"> <ol class="carousel-indicators">';

        if (!empty(kratos_option('carousel_group'))) {

            foreach (kratos_option('carousel_group') as $group_item) {
                $active = null;
                if ($slide == 0) {
                    $active = 'class="active"';
                }
                $output .= '<li data-bs-target="#indexCarousel" data-bs-slide-to="' . $slide . '" ' . $active . '></li>';
                $slide++;
            }

            $output .= '</ol><div class="carousel-inner">';

            foreach (kratos_option('carousel_group') as $group_item) {
                $active = null;
                if ($item == 0) {
                    $active = 'active';
                }
                $output .= '
                <div class="carousel-item ' . $active . '">
                <a href="' . $group_item['c_url'] . '"><img src="' . $group_item['c_img'] . '" class="d-block w-100"></a>
                    <div class="carousel-caption d-none d-md-block">
                        <h5 style="color:' . $group_item['c_color'] . '">' . $group_item['c_title'] . '</h5>
                        <p style="color:' . $group_item['c_color'] . '">' . $group_item['c_subtitle'] . '</p>
                    </div>
                </div>';
                $item++;
            }

            $output .= '</div> <a class="carousel-control-prev" href="#indexCarousel" role="button" data-bs-slide="prev"> <span class="carousel-control-prev-icon" aria-hidden="true"></span> </a> <a class="carousel-control-next" href="#indexCarousel" role="button" data-bs-slide="next"> <span class="carousel-control-next-icon" aria-hidden="true"></span> </a> </div>';
        }

        echo $output;
    }
}

/**
 * 进程内缓存：post_id => array(独立评论者数, 评论总数)
 * @return array<int, array{0:int,1:int}>
 */
function &kratos_comment_counts_cache()
{
    static $cache = array();
    return $cache;
}

/**
 * 一条聚合 SQL 批量算出多篇文章的「独立评论者数 / 评论总数」。
 *
 * @param int[] $post_ids
 */
function kratos_prime_comment_counts(array $post_ids)
{
    $cache = &kratos_comment_counts_cache();

    $ids = array();
    foreach ($post_ids as $pid) {
        $pid = (int) $pid;
        if ($pid > 0 && !isset($cache[$pid])) $ids[$pid] = true;
    }
    if (!$ids) return;
    $ids = array_keys($ids);

    global $wpdb;
    $ph   = implode(',', array_fill(0, count($ids), '%d'));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT comment_post_ID AS pid,
                COUNT(DISTINCT comment_author_email) AS users,
                COUNT(*) AS total
         FROM {$wpdb->comments}
         WHERE comment_approved = '1'
           AND (comment_type = '' OR comment_type = 'comment')
           AND comment_post_ID IN ($ph)
         GROUP BY comment_post_ID",
        $ids
    ), ARRAY_A);

    foreach ($ids as $pid) {
        $cache[$pid] = array(0, 0); // 没有评论的文章也写进缓存，避免反复查
    }
    foreach ((array) $rows as $r) {
        $cache[(int) $r['pid']] = array((int) $r['users'], (int) $r['total']);
    }
}

/**
 * 获取文章评论数量。
 *   $which = 0 → 独立评论者数；1 → 评论总数
 *
 * 早先是 get_comments() 把该文全部评论（含正文）取回 PHP 再遍历去重；
 * 文章列表模板（pages/page-content.php 的「热门」角标判定）对每篇文章都调用
 * 一次，一屏 10 篇就是 10 次全量评论查询。现在改为库里聚合，并且顺带把本次
 * 主查询里其余文章一次算完，整页只剩一条查询。
 */
function findSinglecomments($postid = 0, $which = 0)
{
    $postid = (int) $postid;
    if (!$postid) return 0;

    $cache = &kratos_comment_counts_cache();

    if (!isset($cache[$postid])) {
        $ids = array($postid);
        // 列表页：把当前查询里其它文章一起捎上，摊平成一条查询
        if (!empty($GLOBALS['wp_query']->posts) && is_array($GLOBALS['wp_query']->posts)) {
            foreach ($GLOBALS['wp_query']->posts as $p) {
                $pid = is_object($p) ? (int) $p->ID : (int) $p;
                if ($pid > 0) $ids[] = $pid;
            }
        }
        kratos_prime_comment_counts($ids);
    }

    $pair = isset($cache[$postid]) ? $cache[$postid] : array(0, 0);
    return (int) $pair[$which == 0 ? 0 : 1];
}

// 文章目录功能
function toc_content($content)
{
    if (is_singular()) {
        global $toc_count;
        global $toc;

        $toc = array();
        $toc_count = 0;
        $toc_depth = 6;

        $regex = '#<h([1-' . $toc_depth . '])(.*?)>(.*?)</h\\1>#';
        $content = preg_replace_callback($regex, 'toc_replace_heading', $content);
    }
    return $content;
}
add_filter('the_content', 'toc_content');

function toc_replace_heading($content)
{
    global $toc_count;
    global $toc;

    $toc_count++;

    $toc[] = array('text' => trim(strip_tags($content[3])), 'depth' => $content[1], 'count' => $toc_count);

    return "<h{$content[1]} {$content[2]}><a name=\"toc-{$toc_count}\"></a>{$content[3]}</h{$content[1]}>";
}

// 文章广告渲染：支持「图片广告」与「谷歌广告 (AdSense)」两种类型
if (!function_exists('kratos_render_single_ad')) {
    function kratos_render_single_ad($item)
    {
        $type = isset($item['ad_type']) && $item['ad_type'] ? $item['ad_type'] : 'image';

        if ($type === 'adsense') {
            $client = isset($item['ad_adsense_client']) ? trim($item['ad_adsense_client']) : '';
            $slot   = isset($item['ad_adsense_slot']) ? trim($item['ad_adsense_slot']) : '';
            if ($client === '' || $slot === '') {
                return '';
            }

            $format     = isset($item['ad_adsense_format']) && $item['ad_adsense_format'] !== '' ? trim($item['ad_adsense_format']) : 'auto';
            $responsive = !empty($item['ad_adsense_responsive']);

            // 每次页面只注入一次 AdSense loader；PHP 静态变量保证同一请求内的幂等
            static $loader_printed = false;
            $loader = '';
            if (!$loader_printed) {
                $loader_printed = true;
                $loader = '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . esc_attr($client) . '" crossorigin="anonymous"></script>';
                // 未填充 / 被拦截的 ins 容器可能残留 iframe 遮住下方元素（如相关文章第一项），彻底折叠
                // 只在 AdSense 明确判定 unfilled 后折叠容器，避免脚本填充前就被隐藏
                $loader .= '<style>.kratos-ad-adsense:has(ins.adsbygoogle[data-ad-status="unfilled"]){display:none!important}ins.adsbygoogle[data-ad-status="unfilled"]{display:none!important}</style>';
            }

            $ins  = '<ins class="adsbygoogle" style="display:block"';
            $ins .= ' data-ad-client="' . esc_attr($client) . '"';
            $ins .= ' data-ad-slot="' . esc_attr($slot) . '"';
            $ins .= ' data-ad-format="' . esc_attr($format) . '"';
            $ins .= ' data-full-width-responsive="' . ($responsive ? 'true' : 'false') . '"';
            $ins .= '></ins>';

            return '<div class="kratos-ad-adsense" style="margin-bottom:5px">' . $loader . $ins . '<script>(adsbygoogle = window.adsbygoogle || []).push({});</script></div>';
        }

        // 默认：图片广告
        $img = isset($item['ad_img']) ? trim($item['ad_img']) : '';
        if ($img === '') {
            return '';
        }
        $url = isset($item['ad_url']) ? trim($item['ad_url']) : '';
        $img_html = '<img src="' . esc_url($img) . '" alt="">';
        $inner = $url !== ''
            ? '<a href="' . esc_url($url) . '" target="_blank" rel="noreferrer">' . $img_html . '</a>'
            : $img_html;
        return '<div style="margin-bottom:5px">' . $inner . '</div>';
    }
}
