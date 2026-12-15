<?php

/**
 * 九宫格图组：文章正文里插入的多图区块，前端复用说说 kratos_media_render()
 * 的整套布局（1/2/3/4/9 grid、+N 溢出、灯箱），因此不重写任何样式与 JS。
 *
 * 入口（Gutenberg 区块 kratos/nine-grid 与短码 [nine_grid]）在配套插件，这里只负责渲染。
 *
 * 同一篇文章允许多次插入：每次渲染都用递增静态计数生成独立 grid_id，并挂
 * data-lightbox-host="1" 让说说的 per-host lightGallery 初始化按块分组，
 * 避免翻页翻到同页里其它组。
 *
 * @author Dylan Li (Kratos-plus) <https://www.lifengdi.com>
 * @license GPL-3.0 License
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * 统一渲染入口。
 *   $args['ids']      附件 ID 数组
 *   $args['widthPct'] 宽度百分比 (20–100)，默认 100
 *   $args['align']    left | center | right，默认 center
 */
function kratos_nine_grid_render($args)
{
    $ids = isset($args['ids']) && is_array($args['ids']) ? $args['ids'] : array();
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (empty($ids)) {
        return '';
    }

    // 宽度：限制 20–100，非法回落 100
    $width = isset($args['widthPct']) ? (int) $args['widthPct'] : 100;
    if ($width < 20)  $width = 20;
    if ($width > 100) $width = 100;

    // 对齐：只接受三个枚举值，否则回落 center
    $align = isset($args['align']) ? strtolower((string) $args['align']) : 'center';
    if (!in_array($align, array('left', 'center', 'right'), true)) {
        $align = 'center';
    }

    $images = array();
    foreach ($ids as $id) {
        // 用 large 尺寸作为网格里的 URL；kratos_media_attachment_map() 反查得到
        // 同一附件 ID 后，kratos_media_full_url() 会自动升级为 full 供灯箱使用。
        $url = wp_get_attachment_image_url($id, 'large');
        if ($url) {
            $images[] = $url;
        }
    }
    if (empty($images)) {
        return '';
    }

    if (!function_exists('kratos_media_render')) {
        return '';
    }

    // 灯箱资源 + 说说的 per-host 初始化脚本（后者才是按 .kss-images 分组的关键）
    if (function_exists('kratos_shuoshuo_enqueue_js')) {
        kratos_shuoshuo_enqueue_js();
    }

    static $seq = 0;
    $seq++;
    $post_id = get_the_ID();
    $grid_id = 'kng-' . ($post_id ? (int) $post_id : '0') . '-' . $seq;

    ob_start();
    // 说说 grid 的样式（.kratos-shuoshuo .kss-images / .kss-img-cell / ...）以内联
    // <style> 形式随说说渲染打印；文章页原本不走那条路径，得在这里主动吐一次。
    // kratos_shuoshuo_assets() 内部有 static $printed 幂等保护，多次调用只会真吐一次。
    if (function_exists('kratos_shuoshuo_assets')) {
        echo kratos_shuoshuo_assets();
    }
    $align_class = 'kratos-nine-grid--align-' . $align;
    $style_attr  = $width < 100 ? ' style="max-width:' . $width . '%"' : '';
    ?>
    <div class="kratos-shuoshuo kratos-nine-grid <?php echo esc_attr($align_class); ?>" data-lightbox-host="1"<?php echo $style_attr; ?>>
        <?php kratos_media_render($post_id ? (int) $post_id : 0, $images, array(), array(
            'grid_id'      => $grid_id,
            'data_src'     => true,
            'grid_size'    => 'medium',
            'grid_sizes'   => '(max-width: 640px) 31vw, 172px',
            'single_size'  => 'large',
            'single_sizes' => '(max-width: 640px) 92vw, 560px',
        )); ?>
    </div>
    <?php
    return ob_get_clean();
}

// 区块与短码由配套插件注册（modules/nine-grid.php），渲染交回这里；参数已由插件归一化
add_filter('kratos_companion_nine_grid_html', function ($html, $args) {
    return $html !== '' ? $html : kratos_nine_grid_render($args);
}, 10, 2);
