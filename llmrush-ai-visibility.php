<?php
/**
 * Plugin Name: BotVantage – AI Crawler Monitor & LLMs.txt Generator
 * Description: Automatically generate and serve a spec-compliant /llms.txt file for ChatGPT, Claude, and Perplexity, and monitor AI crawler visits in real time.
 * Version: 1.0.0
 * Author: LLMrush
 * Author URI: https://llmrush.org
 * License: GPLv2 or later
 * Text Domain: botvantage-ai-crawler-monitor
 */

if (!defined('ABSPATH')) exit;

// 1. Register /llms.txt virtual endpoint
add_action('init', function() {
    add_rewrite_rule('^llms\.txt$', 'index.php?llmrush_llms_txt=1', 'top');
});

add_filter('query_vars', function($vars) {
    $vars[] = 'llmrush_llms_txt';
    return $vars;
});

add_action('template_redirect', function() {
    if (get_query_var('llmrush_llms_txt')) {
        header('Content-Type: text/plain; charset=utf-8');
        $custom = get_option('llmrush_custom_llms_txt', '');
        if (!empty($custom)) {
            echo esc_html($custom);
        } else {
            echo esc_html(llmrush_build_default_llms_txt());
        }
        exit;
    }
});

// Auto-generate clean Markdown llms.txt from site pages & recent posts
function llmrush_build_default_llms_txt() {
    $site_name = get_bloginfo('name');
    $site_desc = get_bloginfo('description');
    $out = "# " . $site_name . "\n\n";
    if ($site_desc) {
        $out .= "> " . $site_desc . "\n\n";
    }
    $out .= "## Core Pages\n";
    $pages = get_pages(array('number' => 15, 'sort_column' => 'menu_order'));
    foreach ($pages as $p) {
        $out .= "- [" . $p->post_title . "](" . get_permalink($p->ID) . ")\n";
    }
    $out .= "\n## Recent Articles\n";
    $posts = get_posts(array('numberposts' => 20, 'post_status' => 'publish'));
    foreach ($posts as $post) {
        $out .= "- [" . $post->post_title . "](" . get_permalink($post->ID) . ")\n";
    }
    return $out;
}

// 2. Log AI Crawler Visits (GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot, Google-Extended)
add_action('init', function() {
    if (is_admin() || empty($_SERVER['HTTP_USER_AGENT'])) return;
    $ua = sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']));
    $bots = array('OAI-SearchBot', 'GPTBot', 'ClaudeBot', 'PerplexityBot', 'Google-Extended');
    foreach ($bots as $bot) {
        if (stripos($ua, $bot) !== false) {
            $logs = get_option('llmrush_bot_logs', array());
            array_unshift($logs, array(
                'bot'  => $bot,
                'url'  => esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'] ?? '/')),
                'time' => current_time('mysql')
            ));
            $logs = array_slice($logs, 0, 50);
            update_option('llmrush_bot_logs', $logs, false);
            break;
        }
    }
});

register_activation_hook(__FILE__, function() {
    add_rewrite_rule('^llms\.txt$', 'index.php?llmrush_llms_txt=1', 'top');
    flush_rewrite_rules();
});

register_deactivation_hook(__FILE__, 'flush_rewrite_rules');

// 3. Admin Settings & AI Bot Dashboard
add_action('admin_menu', function() {
    add_menu_page(
        'LLMrush AI Visibility',
        'LLMrush AI',
        'manage_options',
        'llmrush-ai-visibility',
        'llmrush_render_admin_page',
        'dashicons-visibility',
        80
    );
});

function llmrush_render_admin_page() {
    if (!current_user_can('manage_options')) return;

    if (isset($_POST['llmrush_save_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['llmrush_save_nonce'])), 'llmrush_save_action')) {
        $content = sanitize_textarea_field(wp_unslash($_POST['llmrush_txt_content'] ?? ''));
        update_option('llmrush_custom_llms_txt', $content);
        flush_rewrite_rules();
        echo '<div class="notice notice-success"><p><strong>Saved!</strong> Your live /llms.txt file has been updated.</p></div>';
    }

    $current_txt = get_option('llmrush_custom_llms_txt', '');
    if (empty($current_txt)) {
        $current_txt = llmrush_build_default_llms_txt();
    }
    $logs = get_option('llmrush_bot_logs', array());
    $site_domain = wp_parse_url(home_url(), PHP_URL_HOST);
    ?>
    <div class="wrap">
        <h1>LLMrush – LLMs.txt Generator &amp; AI Crawler Monitor</h1>
        <p>Your live AI directory file is active at: <a href="<?php echo esc_url(home_url('/llms.txt')); ?>" target="_blank"><strong><?php echo esc_html(home_url('/llms.txt')); ?></strong></a></p>

        <div style="background:#fff; padding:20px; border:1px solid #ccd0d4; border-radius:8px; max-width:900px; margin-top:20px;">
            <h2>1. Edit Your /llms.txt File</h2>
            <form method="post">
                <?php wp_nonce_field('llmrush_save_action', 'llmrush_save_nonce'); ?>
                <textarea name="llmrush_txt_content" rows="14" style="width:100%; font-family:monospace;"><?php echo esc_textarea($current_txt); ?></textarea>
                <p>
                    <button type="submit" class="button button-primary">Save &amp; Publish /llms.txt</button>
                    <a href="https://llmrush.org/ai-visibility-checker/" target="_blank" class="button" style="margin-left:10px;">Run Full AI Visibility Audit on LLMrush.org →</a>
                </p>
            </form>
        </div>

        <div style="background:#fff; padding:20px; border:1px solid #ccd0d4; border-radius:8px; max-width:900px; margin-top:20px;">
            <h2>2. Recent AI Crawler Activity (Last 50 Hits)</h2>
            <?php if (empty($logs)): ?>
                <p>No AI crawler visits recorded yet. Visits from <code>OAI-SearchBot</code>, <code>GPTBot</code>, <code>ClaudeBot</code>, and <code>PerplexityBot</code> will appear here automatically.</p>
            <?php else: ?>
                <table class="widefat striped">
                    <thead><tr><th>AI Bot</th><th>Crawled URL</th><th>Timestamp</th></tr></thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><strong><?php echo esc_html($log['bot']); ?></strong></td>
                                <td><code><?php echo esc_html($log['url']); ?></code></td>
                                <td><?php echo esc_html($log['time']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
