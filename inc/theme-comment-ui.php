<?php
/**
 * 评论区里由配套插件提供数据、由主题负责呈现的部分：赞踩按钮、置顶区 / 热门区，
 * 以及插件需要主题回答的几个 filter（表情图地址、游客档案链接）。
 * 插件未启用时这里全部静默：渲染函数返回空串，调用方本来就有 function_exists 守卫。
 */
defined('ABSPATH') || exit;

// 置顶评论在本主题里单独成区渲染，插件据此才把它们从主列表摘掉
add_action('after_setup_theme', function () {
    add_theme_support('kratos-comment-sticky');
});

/** 赞踩按钮，供 comment_callbacks 内部调用。投票接口在插件里，插件不在就不出按钮。 */
function kratos_render_comment_reactions($comment_id)
{
    if (!function_exists('kratos_comment_vote_ajax') || !kratos_option('g_comment_reactions_enabled', true)) {
        return '';
    }

    $likes    = (int) get_comment_meta($comment_id, 'kratos_likes', true);
    $dislikes = (int) get_comment_meta($comment_id, 'kratos_dislikes', true);
    $cookie   = 'kratos_voted_' . (int) $comment_id;
    $voted    = isset($_COOKIE[$cookie]) ? sanitize_key($_COOKIE[$cookie]) : '';

    $like_icon    = trim((string) kratos_option('g_comment_reactions_like_icon', 'fas fa-thumbs-up')) ?: 'fas fa-thumbs-up';
    $dislike_icon = trim((string) kratos_option('g_comment_reactions_dislike_icon', 'fas fa-thumbs-down')) ?: 'fas fa-thumbs-down';
    $like_text    = kratos_option('g_comment_reactions_like_text', __('赞', 'kratos'));
    $dislike_text = kratos_option('g_comment_reactions_dislike_text', __('踩', 'kratos'));

    return '<span class="kc-vote" data-cid="' . intval($comment_id) . '">'
        . '<a href="javascript:;" class="kc-like' . ($voted === 'like' ? ' voted' : '') . '" title="' . esc_attr($like_text) . '">'
        . kratos_fa_svg($like_icon) . '<em>' . $likes . '</em></a>'
        . '<a href="javascript:;" class="kc-dislike' . ($voted === 'dislike' ? ' voted' : '') . '" title="' . esc_attr($dislike_text) . '">'
        . kratos_fa_svg($dislike_icon) . '<em>' . $dislikes . '</em></a>'
        . '</span>';
}

/** 渲染一组顶层评论 + 各自后代（复用 comment_callbacks） */
function kratos_render_comment_group($post_id, $top_comments, $wrap_class, $title, $title_icon)
{
    if (empty($top_comments) || !function_exists('comment_callbacks')) return '';

    $render_args = array(
        'max_depth' => (int) get_option('thread_comments_depth', 5),
    );

    ob_start();
    echo '<div class="' . esc_attr($wrap_class) . ' mb-3">';
    echo '<h4 class="hot-comments-title">' . kratos_icon($title_icon) . ' ' . esc_html($title) . '</h4>';
    echo '<ul class="hot-comments-list list">';
    foreach ($top_comments as $c) {
        comment_callbacks($c, $render_args, 1);
        $replies = kratos_collect_descendants($post_id, $c->comment_ID);
        if (!empty($replies)) {
            echo '<ul class="children">';
            foreach ($replies as $r) {
                comment_callbacks($r, $render_args, 2);
                echo '</li>';
            }
            echo '</ul>';
        }

        echo '</li>'; // 闭合 comment_callbacks 开的顶层 <li>
    }
    echo '</ul></div>';
    return ob_get_clean();
}

function kratos_render_sticky_comments($post_id)
{
    if (!function_exists('kratos_get_sticky_comments')) return '';
    return kratos_render_comment_group($post_id, kratos_get_sticky_comments($post_id), 'sticky-comments', __('置顶评论', 'kratos'), 'fas fa-thumbtack');
}

function kratos_render_hot_comments($post_id)
{
    if (!function_exists('kratos_get_hot_comments')) return '';
    return kratos_render_comment_group($post_id, kratos_get_hot_comments($post_id), 'hot-comments', __('热门评论', 'kratos'), 'i-hot');
}

/** 递归收集某评论下所有后代（按时间正序） */
function kratos_collect_descendants($post_id, $parent_id)
{
    // 本文全部已审核评论只查一次，按 parent 建好子节点索引；原来每层都把整篇评论线性扫一遍，
    // 置顶 / 热门区每条评论各调一次，评论多时是 O(评论数 × 回复数)
    static $children = array();
    if (!isset($children[$post_id])) {
        $children[$post_id] = array();
        $all = get_comments(array(
            'post_id' => $post_id,
            'status'  => 'approve',
            'type'    => 'comment',
            'orderby' => 'comment_date_gmt',
            'order'   => 'ASC',
        ));
        foreach ($all as $c) {
            $children[$post_id][(int) $c->comment_parent][] = $c;
        }
    }
    $index  = $children[$post_id];
    $result = array();
    $stack  = array((int) $parent_id);
    while ($stack) {
        $pid = array_shift($stack);
        foreach ($index[$pid] ?? array() as $c) {
            $result[] = $c;
            $stack[]  = (int) $c->comment_ID;
        }
    }
    return $result;
}

// 走心评论摘要里的表情图：插件不认识主题的表情包，这里把「表情码 => 图片 URL」交给它
add_filter('kratos_companion_smiley_urls', function ($urls) {
    foreach (kratos_get_smilies_map() as $code => $file) {
        $urls[$code] = ASSET_PATH . '/assets/img/smilies/' . $file;
    }
    return $urls;
});
