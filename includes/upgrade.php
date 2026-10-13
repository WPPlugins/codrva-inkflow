<?php
/**
 * One-time upgrade from the old "blogforge" names (up to 2.0.2) to the "codrva_inkflow" names.
 *
 * Moves stored data so existing sites keep everything: options (including the API key encryption key),
 * post and attachment meta, the plugin's database tables and scheduled events. Safe to run more than once:
 * each step only acts on names that still use the old prefix.
 *
 * Old names are written as concatenations so a search-and-replace of the prefix never changes them.
 *
 * @package CodrvaInkflow
 */

if (!defined('ABSPATH')) {
    exit;
}

class CodrvaInkflow_Upgrade {

    const FLAG = 'codrva_inkflow_prefix_migrated';

    private static function old($suffix = '') {
        return 'blog' . 'forge' . $suffix;
    }

    public static function maybeRun() {
        if (get_option(self::FLAG)) {
            return;
        }
        // Another request may be running the same upgrade.
        if (get_transient('codrva_inkflow_upgrading')) {
            return;
        }
        set_transient('codrva_inkflow_upgrading', 1, 5 * MINUTE_IN_SECONDS);
        try {
            self::migrateOptions();
            self::migrateMeta();
            self::migrateTables();
            // Scheduling runs the cron_schedules filter, whose interval names are translated: wait for init.
            if (did_action('init')) {
                self::migrateCron();
            } else {
                add_action('init', array(__CLASS__, 'migrateCron'), 1);
            }
            self::removeOldLogs();
            update_option(self::FLAG, time(), true);
        } finally {
            delete_transient('codrva_inkflow_upgrading');
        }
    }

    /** Options: rename in place so values (and the encryption key) are untouched. */
    private static function migrateOptions() {
        global $wpdb;
        $old = self::old('_ai_');
        $rows = $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like($old) . '%'
        ));
        foreach ($rows as $name) {
            $new = 'codrva_inkflow_' . substr($name, strlen($old));
            $exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", $new)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            if ((int) $exists > 0) {
                // A new option was already written (e.g. defaults on first load); the old value is the real one.
                $wpdb->delete($wpdb->options, array('option_name' => $new)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            }
            $wpdb->update($wpdb->options, array('option_name' => $new), array('option_name' => $name)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        // Old transients are only caches; drop them.
        foreach (array('_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_') as $t) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like($t . self::old('_')) . '%')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
        if (function_exists('wp_cache_flush_group')) {
            wp_cache_flush_group('options');
        }
    }

    /** Post and attachment meta keys. */
    private static function migrateMeta() {
        global $wpdb;
        $old = '_' . self::old('_ai_');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->postmeta} SET meta_key = CONCAT('_codrva_inkflow_', SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s",
            strlen($old) + 1,
            $wpdb->esc_like($old) . '%'
        ));
        // User meta (preferences, activity) uses the prefix without a leading underscore.
        $oldUser = self::old('_ai_');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->usermeta} SET meta_key = CONCAT('codrva_inkflow_', SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s",
            strlen($oldUser) + 1,
            $wpdb->esc_like($oldUser) . '%'
        ));
        if (function_exists('wp_cache_flush_group')) {
            wp_cache_flush_group('post_meta');
            wp_cache_flush_group('user_meta');
        }
    }

    /** Plugin tables: rename the old ones; an empty new table created before this ran is replaced. */
    private static function migrateTables() {
        global $wpdb;
        foreach (array('content_queue', 'api_usage', 'feed_sources', 'sanitization_log', 'error_logs', 'errors') as $table) {
            $oldTable = $wpdb->prefix . self::old('_' . $table);
            $newTable = $wpdb->prefix . 'codrva_inkflow_' . $table;
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $oldTable)) !== $oldTable) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                continue;
            }
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $newTable)) === $newTable) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $rows = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$newTable}`"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                if ($rows > 0) {
                    continue; // both have data: keep the new one, leave the old for manual review
                }
                $wpdb->query("DROP TABLE `{$newTable}`"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
            }
            $wpdb->query("RENAME TABLE `{$oldTable}` TO `{$newTable}`"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
        }
    }

    /** Scheduled events: re-create each under the new hook name at the same time and interval. */
    public static function migrateCron() {
        $crons = _get_cron_array();
        if (empty($crons)) {
            return;
        }
        $oldPrefix = self::old('_');
        foreach ($crons as $timestamp => $hooks) {
            foreach ($hooks as $hook => $events) {
                if (strpos($hook, $oldPrefix) !== 0) {
                    continue;
                }
                $newHook = 'codrva_inkflow_' . substr($hook, strlen($oldPrefix));
                foreach ($events as $event) {
                    if (!wp_next_scheduled($newHook, $event['args'])) {
                        if (!empty($event['schedule'])) {
                            wp_schedule_event($timestamp, $event['schedule'], $newHook, $event['args']);
                        } else {
                            wp_schedule_single_event($timestamp, $newHook, $event['args']);
                        }
                    }
                }
                wp_clear_scheduled_hook($hook);
            }
        }
    }

    /** Old log folders were readable on some servers and contain prompts: delete them rather than move. */
    private static function removeOldLogs() {
        $uploads = wp_upload_dir();
        foreach (array($uploads['basedir'] . '/' . self::old('-ai-logs'), $uploads['basedir'] . '/codrva-inkflow-logs') as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: array() as $file) {
                if (is_file($file)) {
                    wp_delete_file($file);
                }
            }
            @rmdir($dir); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
        }
    }

    /** Old names that the uninstaller also removes, for sites that never loaded the new version. */
    public static function legacyPatterns() {
        return array('option' => self::old('_ai_'), 'meta' => '_' . self::old('_ai_'), 'table' => self::old('_'), 'cron' => self::old('_'));
    }
}
