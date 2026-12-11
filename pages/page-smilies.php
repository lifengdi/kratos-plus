<?php

/**
 * 表情图标
 * @author Seaton Jiang <hi@seatonjiang.com>
 * @author Dylan Li (Kratos-plus fork) <https://www.lifengdi.com>
 * @license GPL-3.0 License
 */
$kratos_groups = kratos_get_smilies_groups();
$kratos_group_keys = array_keys($kratos_groups);

$kratos_tabs = '';
$kratos_panels = '';
// 面板默认 display:none，但浏览器对隐藏的 <img src> 照样下载（全套约 1MB）。
// 这里只写 data-src，由 kratos.js 的 smiliesConfig 在首次打开面板时换成 src。
foreach ($kratos_groups as $slug => $group) {
    $is_active = ($slug === reset($kratos_group_keys));
    $kratos_tabs .= '<a href="javascript:;" class="smile-tab' . ($is_active ? ' active' : '') . '" data-target="' . esc_attr($slug) . '">' . esc_html($group['label']) . '</a>';

    $items = '';
    foreach ($group['smilies'] as $s) {
        $items .= '<a href="javascript:grin(\'' . esc_js($s['shortcode']) . '\')"><img class="d-block" data-src="'
            . esc_url(apply_filters('smilies_src', ASSET_PATH . '/assets/img/smilies/' . $s['file'], $s['file'], site_url()))
            . '" alt="' . esc_attr($s['alt']) . '"></a>';
    }
    $kratos_panels .= '<div class="smile-panel' . ($is_active ? ' active' : '') . '" data-group="' . esc_attr($slug) . '">' . $items . '</div>';
}

$smilies = '';
if (count($kratos_groups) > 1) {
    $smilies .= '<div class="smile-tabs">' . $kratos_tabs . '</div>';
}
$smilies .= '<div class="smile-panels">' . $kratos_panels . '</div>';
