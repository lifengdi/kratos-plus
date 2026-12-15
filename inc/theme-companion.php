<?php

/**
 * 配套插件 Kratos-plus Companion：状态检测、安装 / 更新 / 启用、版本说明
 *
 * 页面在「主题设置 → 系统维护 → 配套插件」（theme-options.php 里的 callback 字段）。
 * 插件自己也用 PUC 走 WordPress 原生的插件更新；这里的「更新」是直接用 Release 附件覆盖安装，
 * 不依赖插件已启用（未启用时插件的 PUC 不运行，原生更新里看不到它）。
 *
 * 主题与插件之间只通过常量 / 函数检测协作，不互相 require。
 */

if (!defined('ABSPATH')) {
    exit;
}

define('KRATOS_CP_REPO', 'lifengdi/kratos-plus-companion');
define('KRATOS_CP_BASENAME', 'kratos-plus-companion/kratos-plus-companion.php');

/** @return array{installed:bool,active:bool,version:string,standard:bool} */
function kratos_cp_state()
{
    // 插件正在运行就以它为准：手动装在别的目录名下（如 GitHub 源码包的 -main）时，
    // 按固定路径会误报未安装，再点安装就装出第二份，两份同时启用会因函数重复定义 fatal
    if (defined('KRATOS_COMPANION_VERSION')) {
        $standard = !defined('KRATOS_COMPANION_FILE') || plugin_basename(KRATOS_COMPANION_FILE) === KRATOS_CP_BASENAME;
        return array(
            'installed' => true,
            'active'    => true,
            'version'   => (string) KRATOS_COMPANION_VERSION,
            'standard'  => $standard,
        );
    }
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    // 只扫插件自己的目录，不读全部插件头
    $plugins   = get_plugins('/' . dirname(KRATOS_CP_BASENAME));
    $file      = basename(KRATOS_CP_BASENAME);
    $installed = isset($plugins[$file]);
    return array(
        'installed' => $installed,
        'active'    => $installed && is_plugin_active(KRATOS_CP_BASENAME),
        'version'   => $installed ? (string) $plugins[$file]['Version'] : '',
        'standard'  => true,
    );
}

function kratos_cp_latest_release($force = false)
{
    return kratos_release_api('releases/latest', 'kratos_cp_latest_release', $force, KRATOS_CP_REPO);
}

/** 两端附件同名；按「主题更新下载源」决定先试哪一端，失败回落另一端。 */
function kratos_cp_package_urls($version)
{
    $version = ltrim((string) $version, 'vV');
    $urls = array();
    foreach (array('github.com', 'gitee.com') as $host) {
        $urls[$host] = sprintf('https://%s/%s/releases/download/v%s/kratos-plus-companion-%s.zip', $host, KRATOS_CP_REPO, $version, $version);
    }
    if (function_exists('kratos_plus_should_use_gitee') && kratos_plus_should_use_gitee()) {
        $urls = array_reverse($urls, true);
    }
    return array_values($urls);
}

function kratos_cp_page_url()
{
    // CSF 子分区 tab id = sanitize_title(父) . '/' . sanitize_title(子)，斜杠不能一起进 sanitize_title
    return admin_url('admin.php?page=kratos-options')
        . '#tab=' . sanitize_title(__('系统维护', 'kratos')) . '/' . sanitize_title(__('配套插件', 'kratos'));
}

function kratos_cp_action_url($op)
{
    return wp_nonce_url(
        add_query_arg(array('action' => 'kratos_companion', 'op' => $op), admin_url('admin-post.php')),
        'kratos_companion_' . $op
    );
}

function kratos_cp_flash($type, $message)
{
    set_transient('kratos_cp_notice_' . get_current_user_id(), array('type' => $type, 'message' => $message), MINUTE_IN_SECONDS);
}

/**
 * 覆盖安装最新版。返回 true 或错误信息字符串。
 * overwrite_package（WP 5.5+）让已存在的同名目录被替换，安装与更新共用这一条路径。
 */
function kratos_cp_install_latest()
{
    $release = kratos_cp_latest_release(true);
    if (!$release) {
        return __('未能获取配套插件的发布信息（GitHub / Gitee 均不可达，或尚未发布）。', 'kratos');
    }

    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    $last_error = '';
    foreach (kratos_cp_package_urls($release['version']) as $package) {
        $skin     = new WP_Ajax_Upgrader_Skin();
        $upgrader = new Plugin_Upgrader($skin);
        $result   = $upgrader->install($package, array('overwrite_package' => true));
        if ($result === true) {
            wp_clean_plugins_cache();
            return true;
        }
        if (is_wp_error($result)) {
            $last_error = $result->get_error_message();
        } elseif ($skin->get_errors()->has_errors()) {
            $last_error = $skin->get_error_messages();
        } else {
            // install() 返回 false/null：多半是文件系统不可直接写入（需要 FTP 凭据）
            $last_error = __('服务器不允许直接写入插件目录，请手动下载 zip 后在「插件 → 安装插件 → 上传插件」安装。', 'kratos');
            break;
        }
    }
    return $last_error !== '' ? $last_error : __('安装失败，原因未知。', 'kratos');
}

add_action('admin_post_kratos_companion', function () {
    $op = isset($_GET['op']) ? sanitize_key(wp_unslash($_GET['op'])) : '';
    $caps = array(
        'install'  => 'install_plugins',
        'update'   => 'update_plugins',
        'activate' => 'activate_plugins',
        'refresh'  => 'install_plugins',
    );
    if (!isset($caps[$op]) || !current_user_can($caps[$op])) {
        wp_die(esc_html__('无权执行此操作。', 'kratos'), '', array('response' => 403));
    }
    check_admin_referer('kratos_companion_' . $op);

    if ($op === 'refresh') {
        kratos_cp_latest_release(true);
        kratos_cp_flash('success', __('已重新检测配套插件版本。', 'kratos'));
    } elseif ($op === 'activate') {
        $r = activate_plugin(KRATOS_CP_BASENAME);
        is_wp_error($r)
            ? kratos_cp_flash('error', $r->get_error_message())
            : kratos_cp_flash('success', __('配套插件已启用。', 'kratos'));
    } elseif (!kratos_cp_state()['standard']) {
        // 覆盖安装只会写到标准目录，等于再装一份；交给「插件」页按实际目录处理
        kratos_cp_flash('error', __('配套插件不在标准目录 kratos-plus-companion 下，请到「插件」页面手动更新，或删除后在此重新安装。', 'kratos'));
    } else {
        $was_active = kratos_cp_state()['active'];
        $r = kratos_cp_install_latest();
        if ($r !== true) {
            kratos_cp_flash('error', $r);
        } elseif ($op === 'install' && !$was_active && current_user_can('activate_plugins')) {
            $a = activate_plugin(KRATOS_CP_BASENAME);
            is_wp_error($a)
                ? kratos_cp_flash('error', __('已安装，但启用失败：', 'kratos') . $a->get_error_message())
                : kratos_cp_flash('success', __('配套插件已安装并启用。', 'kratos'));
        } else {
            kratos_cp_flash('success', $op === 'update' ? __('配套插件已更新到最新版。', 'kratos') : __('配套插件已安装。', 'kratos'));
        }
    }
    wp_safe_redirect(kratos_cp_page_url());
    exit;
});

/** 未安装 / 未启用 / 版本低于主题要求时，在几个常用后台页提示一次。 */
add_action('admin_notices', function () {
    if (!current_user_can('install_plugins') && !current_user_can('activate_plugins')) {
        return;
    }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || !in_array($screen->id, array('dashboard', 'themes', 'plugins', 'toplevel_page_kratos-options'), true)) {
        return;
    }
    $state = kratos_cp_state();
    if ($state['active'] && version_compare($state['version'], KRATOS_COMPANION_MIN, '>=')) {
        return;
    }
    if (!$state['active'] && get_user_meta(get_current_user_id(), KRATOS_CP_MODAL_META, true) === 'never') {
        return;
    }
    if (!$state['installed']) {
        $msg = __('Kratos-plus 的 SMTP 邮件、SEO、对象存储、评论增强与防护、说说、系列文章、时间轴与归档、观影读书录、友链与博友动态、命令面板、AI 工具箱，以及浏览量统计、Gravatar 加速、禁用 Emoji、SVG 上传、robots.txt 规则等功能已移入配套插件 Kratos-plus Companion，安装后才能使用。', 'kratos');
    } elseif (!$state['active']) {
        $msg = __('配套插件 Kratos-plus Companion 已安装但未启用，SMTP 邮件、SEO、对象存储、评论增强与防护、说说、系列文章、时间轴与归档、观影读书录、友链与博友动态、命令面板、AI 工具箱，以及浏览量统计、Gravatar 加速、禁用 Emoji、SVG 上传、robots.txt 规则等功能暂不可用。', 'kratos');
    } else {
        /* translators: 1: installed version, 2: required version */
        $msg = sprintf(__('当前主题需要 Kratos-plus Companion v%2$s 或更高版本（已安装 v%1$s），请更新。', 'kratos'), $state['version'], KRATOS_COMPANION_MIN);
    }
    printf(
        '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
        esc_html($msg),
        esc_url(kratos_cp_page_url()),
        esc_html__('前往「配套插件」页面', 'kratos')
    );
});

/** 「系统维护 → 配套插件」分区内容（CSF callback 字段）。 */
function kratos_cp_render_section()
{
    $state   = kratos_cp_state();
    $release = kratos_cp_latest_release();
    $latest  = $release ? $release['version'] : '';
    $has_new = $state['installed'] && $latest !== '' && version_compare($latest, $state['version'], '>');
    $too_old = $state['installed'] && version_compare($state['version'], KRATOS_COMPANION_MIN, '<');

    $notice = get_transient('kratos_cp_notice_' . get_current_user_id());
    if ($notice) {
        delete_transient('kratos_cp_notice_' . get_current_user_id());
    }

    if (!$state['installed']) {
        $status = array('#b32d2e', __('未安装', 'kratos'));
    } elseif (!$state['active']) {
        $status = array('#dba617', __('已安装，未启用', 'kratos'));
    } elseif ($too_old) {
        $status = array('#dba617', __('已启用，版本过低', 'kratos'));
    } else {
        $status = array('#00a32a', __('已启用', 'kratos'));
    }
    ?>
    <div class="kratos-cp-wrap">
        <?php if ($notice) : ?>
            <div class="notice notice-<?php echo $notice['type'] === 'error' ? 'error' : 'success'; ?> inline" style="margin:0 0 14px;">
                <p><?php echo esc_html($notice['message']); ?></p>
            </div>
        <?php endif; ?>

        <p class="kratos-cp-intro">
            <?php esc_html_e('Kratos-plus 配套插件', 'kratos'); ?>
        </p>

        <table class="kratos-cp-table">
            <tr>
                <th><?php esc_html_e('状态', 'kratos'); ?></th>
                <td><span class="kratos-cp-dot" style="background:<?php echo esc_attr($status[0]); ?>"></span><?php echo esc_html($status[1]); ?></td>
            </tr>
            <tr>
                <th><?php esc_html_e('已安装版本', 'kratos'); ?></th>
                <td><?php echo $state['installed'] ? '<code>v' . esc_html($state['version']) . '</code>' : '—'; ?></td>
            </tr>
            <tr>
                <th><?php esc_html_e('远端最新版本', 'kratos'); ?></th>
                <td><?php echo $latest !== '' ? '<code>v' . esc_html($latest) . '</code>' : esc_html__('未获取到（网络不可达或尚未发布）', 'kratos'); ?></td>
            </tr>
            <tr>
                <th><?php esc_html_e('本主题要求', 'kratos'); ?></th>
                <td><code>v<?php echo esc_html(KRATOS_COMPANION_MIN); ?></code> <?php esc_html_e('及以上', 'kratos'); ?></td>
            </tr>
        </table>

        <div class="kratos-cp-actions">
            <?php if (!$state['installed'] && $latest !== '' && current_user_can('install_plugins')) : ?>
                <a class="button button-primary" href="<?php echo esc_url(kratos_cp_action_url('install')); ?>"><?php esc_html_e('一键安装并启用', 'kratos'); ?></a>
            <?php endif; ?>
            <?php if ($state['installed'] && !$state['active'] && current_user_can('activate_plugins')) : ?>
                <a class="button button-primary" href="<?php echo esc_url(kratos_cp_action_url('activate')); ?>"><?php esc_html_e('启用插件', 'kratos'); ?></a>
            <?php endif; ?>
            <?php if ($has_new && $state['standard'] && current_user_can('update_plugins')) : ?>
                <a class="button button-primary" href="<?php echo esc_url(kratos_cp_action_url('update')); ?>">
                    <?php /* translators: %s: version */ printf(esc_html__('更新到 v%s', 'kratos'), esc_html($latest)); ?>
                </a>
            <?php endif; ?>
            <?php if ($latest !== '') : ?>
                <a class="button" href="<?php echo esc_url(kratos_cp_package_urls($latest)[0]); ?>"><?php esc_html_e('下载 zip（手动安装）', 'kratos'); ?></a>
            <?php endif; ?>
            <a class="button" href="<?php echo esc_url(kratos_cp_action_url('refresh')); ?>"><?php esc_html_e('重新检测', 'kratos'); ?></a>
            <a class="button-link" href="https://github.com/<?php echo esc_attr(KRATOS_CP_REPO); ?>/releases" target="_blank" rel="noopener">GitHub Releases</a>
            <a class="button-link" href="https://gitee.com/<?php echo esc_attr(KRATOS_CP_REPO); ?>/releases" target="_blank" rel="noopener">Gitee Releases</a>
        </div>

        <?php if ($release) : ?>
            <div class="kratos-cp-notes">
                <h3>
                    <?php /* translators: %s: version */ printf(esc_html__('v%s 版本说明', 'kratos'), esc_html($latest)); ?>
                    <?php if (!empty($release['published_at'])) : ?>
                        <span><?php echo esc_html(wp_date(get_option('date_format'), strtotime($release['published_at']))); ?></span>
                    <?php endif; ?>
                </h3>
                <div class="kratos-rn-body">
                    <?php echo kratos_render_release_body($release['body']); // phpcs:ignore WordPress.Security.EscapeOutput -- 本仓库自维护的 Release Note ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <style>
        .kratos-cp-intro{margin:0 0 14px;color:#50575e;max-width:760px;}
        .kratos-cp-table{border-collapse:collapse;margin:0 0 16px;}
        .kratos-cp-table th{text-align:left;font-weight:500;color:#646970;padding:6px 24px 6px 0;width:auto;}
        .kratos-cp-table td{padding:6px 0;}
        .kratos-cp-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:8px;vertical-align:1px;}
        .kratos-cp-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px 10px;margin:0 0 18px;}
        .kratos-cp-actions .button-link{margin-left:6px;}
        .kratos-cp-notes{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px 22px;max-height:520px;overflow:auto;}
        .kratos-cp-notes h3{margin:0 0 10px;font-size:15px;font-weight:600;}
        .kratos-cp-notes h3 span{margin-left:8px;color:#646970;font-weight:400;font-size:13px;}
        .kratos-cp-notes .kratos-rn-body{font-size:13.5px;line-height:1.7;color:#2c3338;}
        .kratos-cp-notes .kratos-rn-body h2{font-size:15px;margin:16px 0 6px;}
        .kratos-cp-notes .kratos-rn-body ul{padding-left:22px;list-style:disc;}
        .kratos-cp-notes .kratos-rn-body code{background:#f6f7f7;padding:1px 6px;border-radius:4px;font-size:12.5px;}
    </style>
    <?php
}

/*
 * 未安装 / 未启用配套插件时的弹窗：启用主题后的第一个后台页面、每次进入主题设置时弹出。
 * 「稍后再说」静默 1 天（否则主题设置每次保存刷新都会弹）；「不再提示」按用户永久关闭，
 * 同时收起上面那条 admin_notices 的未安装 / 未启用提示，版本过低的提示不受影响（那是会坏功能的情况）。
 */
define('KRATOS_CP_MODAL_META', 'kratos_cp_modal');

function kratos_cp_modal_dismissed()
{
    $v = get_user_meta(get_current_user_id(), KRATOS_CP_MODAL_META, true);
    return $v === 'never' || ((int) $v > time());
}

add_action('after_switch_theme', function () {
    update_user_meta(get_current_user_id(), KRATOS_CP_MODAL_META . '_once', 1);
});

add_action('wp_ajax_kratos_cp_modal', function () {
    check_ajax_referer('kratos_cp_modal');
    $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : '';
    update_user_meta(get_current_user_id(), KRATOS_CP_MODAL_META, $mode === 'never' ? 'never' : (string) (time() + DAY_IN_SECONDS));
    wp_send_json_success();
});

add_action('admin_footer', function () {
    $uid  = get_current_user_id();
    $once = (bool) get_user_meta($uid, KRATOS_CP_MODAL_META . '_once', true);
    if ($once) {
        delete_user_meta($uid, KRATOS_CP_MODAL_META . '_once');
    }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    $on_options = $screen && $screen->id === 'toplevel_page_kratos-options';
    if (!$once && !$on_options) {
        return;
    }
    // 刚启用主题时无视「稍后再说」，只认「不再提示」
    if (get_user_meta($uid, KRATOS_CP_MODAL_META, true) === 'never' || (!$once && kratos_cp_modal_dismissed())) {
        return;
    }
    $state = kratos_cp_state();
    if ($state['active']) {
        return;
    }
    if ($state['installed'] ? !current_user_can('activate_plugins') : !current_user_can('install_plugins')) {
        return;
    }
    $op    = $state['installed'] ? 'activate' : 'install';
    $title = $state['installed'] ? __('配套插件尚未启用', 'kratos') : __('建议安装配套插件', 'kratos');
    $btn   = $state['installed'] ? __('立即启用', 'kratos') : __('一键安装并启用', 'kratos');
    ?>
    <div id="kratos-cp-modal" role="dialog" aria-modal="true" aria-labelledby="kratos-cp-modal-title">
        <div class="kcm-box">
            <h2 id="kratos-cp-modal-title"><?php echo esc_html($title); ?></h2>
            <p><?php esc_html_e('Kratos-plus 主题负责外观，SEO、SMTP 邮件、对象存储、评论增强与防护、说说、系列文章、时间轴与归档、观影读书录、友链与博友动态、正文短码与区块、登录保护、命令面板、AI 工具箱，以及浏览量统计、Gravatar 加速、禁用 Emoji、SVG 上传、robots.txt 规则等功能由配套插件 Kratos-plus Companion 提供。', 'kratos'); ?></p>
            <p><?php esc_html_e('未安装时这些功能不可用，文章里的短码会以原文显示。插件的数据与设置独立保存，换主题后仍然保留。', 'kratos'); ?></p>
            <div class="kcm-actions">
                <a class="button button-primary" href="<?php echo esc_url(kratos_cp_action_url($op)); ?>"><?php echo esc_html($btn); ?></a>
                <a class="button" href="<?php echo esc_url(kratos_cp_page_url()); ?>" data-kcm="later"><?php esc_html_e('查看详情', 'kratos'); ?></a>
                <button type="button" class="button-link" data-kcm="later"><?php esc_html_e('稍后再说', 'kratos'); ?></button>
                <button type="button" class="button-link kcm-never" data-kcm="never"><?php esc_html_e('不再提示', 'kratos'); ?></button>
            </div>
        </div>
    </div>
    <style>
        #kratos-cp-modal{position:fixed;inset:0;z-index:100100;background:rgba(0,0,0,.45);display:flex;align-items:center;justify-content:center;padding:20px;}
        #kratos-cp-modal .kcm-box{background:#fff;border-radius:8px;max-width:520px;width:100%;padding:24px 28px;box-shadow:0 12px 40px rgba(0,0,0,.25);}
        #kratos-cp-modal h2{margin:0 0 12px;font-size:18px;}
        #kratos-cp-modal p{margin:0 0 10px;color:#3c434a;line-height:1.7;}
        #kratos-cp-modal .kcm-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:18px;}
        #kratos-cp-modal .kcm-never{margin-left:auto;color:#646970;}
    </style>
    <script>
    (function () {
        var m = document.getElementById('kratos-cp-modal');
        if (!m) return;
        function close(mode) {
            var fd = new FormData();
            fd.append('action', 'kratos_cp_modal');
            fd.append('mode', mode);
            fd.append('_ajax_nonce', <?php echo wp_json_encode(wp_create_nonce('kratos_cp_modal')); ?>);
            // keepalive：「查看详情」会立即跳转，请求不能随页面卸载被取消
            fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, {method: 'POST', body: fd, credentials: 'same-origin', keepalive: true});
            m.remove();
        }
        m.addEventListener('click', function (e) {
            var t = e.target.closest('[data-kcm]');
            if (t) { close(t.getAttribute('data-kcm')); return; }
            if (e.target === m) close('later');
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.getElementById('kratos-cp-modal')) close('later'); });
    })();
    </script>
    <?php
});
