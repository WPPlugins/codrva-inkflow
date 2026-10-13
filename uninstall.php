<?php
/**
 * Codrva Inkflow Uninstall Script
 * 
 * This file is executed when the plugin is uninstalled (deleted).
 * It cleans up all plugin data including database tables, options, and files.
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    wp_die( esc_html__( 'Direct access not allowed.', 'codrva-inkflow' ) );
}

// Prevent direct access
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Clean up plugin data on uninstall
 */
class CodrvaInkflow_Uninstaller {
    
    /**
     * Run uninstall process
     */
    public static function uninstall() {
        // A site that never loaded 2.2.0 still has data under the old "blogforge" names:
        // move it to the current names first so the steps below remove all of it.
        $upgrade = __DIR__ . '/includes/upgrade.php';
        if (file_exists($upgrade)) {
            require_once $upgrade;
            delete_option('codrva_inkflow_prefix_migrated');
            CodrvaInkflow_Upgrade::maybeRun();
        }

        // Remove database tables
        self::removeDatabaseTables();
        
        // Remove plugin options
        self::removePluginOptions();
        
        // Clear scheduled cron jobs
        self::clearCronJobs();
        
        // Remove log files
        self::removeLogFiles();
        
        // Remove transients
        self::removeTransients();
        
        // Remove user meta
        self::removeUserMeta();
        
        // Flush rewrite rules
        if (function_exists('flush_rewrite_rules')) {
            flush_rewrite_rules();
        }
    }
    
    /**
     * Remove database tables
     */
    private static function removeDatabaseTables() {
        global $wpdb;
        
        $tables = array(
            $wpdb->prefix . 'codrva_inkflow_content_queue',
            $wpdb->prefix . 'codrva_inkflow_api_usage',
            $wpdb->prefix . 'codrva_inkflow_feed_sources',
            $wpdb->prefix . 'codrva_inkflow_sanitization_log',
            $wpdb->prefix . 'codrva_inkflow_error_logs',
            $wpdb->prefix . 'codrva_inkflow_errors'
        );
        
        foreach ($tables as $table) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query( "DROP TABLE IF EXISTS " . esc_sql( $table ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- DROP TABLE does not support placeholders
        }
    }
    
    /**
     * Remove plugin options
     */
    private static function removePluginOptions() {
        global $wpdb;
        // Every option the plugin stores starts with codrva_inkflow_ (settings, encryption key, feed state, flags).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like('codrva_inkflow_') . '%'));
        if (function_exists('is_multisite') && is_multisite()) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $wpdb->esc_like('codrva_inkflow_') . '%'));
        }
        wp_cache_delete('alloptions', 'options');
    }
    
    /**
     * Clear scheduled cron jobs
     */
    private static function clearCronJobs() {
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook('codrva_inkflow_auto_post_cron');
            wp_clear_scheduled_hook('codrva_inkflow_feed_check_cron');
            wp_clear_scheduled_hook('codrva_inkflow_cleanup_cron');
            wp_clear_scheduled_hook('codrva_inkflow_maintenance_cron');
        }
    }
    
    /**
     * Remove log files
     */
    private static function removeLogFiles() {
        if (function_exists('wp_upload_dir')) {
            $upload_dir = wp_upload_dir();
            foreach (glob((isset($upload_dir['basedir']) ? $upload_dir['basedir'] : '') . '/codrva-inkflow-logs*', GLOB_ONLYDIR) ?: array() as $logs_dir) {
                self::removeDirectory(trailingslashit($logs_dir));
            }
        }
        
        // Also remove logs from plugin directory if they exist
        if (function_exists('plugin_dir_path')) {
            $plugin_logs_dir = plugin_dir_path(__FILE__) . 'logs/';
            if (is_dir($plugin_logs_dir)) {
                self::removeDirectory($plugin_logs_dir);
            }
        }
    }
    
    /**
     * Remove transients
     */
    private static function removeTransients() {
        global $wpdb;
        
        // Remove all Codrva Inkflow transients
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} 
                 WHERE option_name LIKE %s 
                 OR option_name LIKE %s",
                '\_transient\_codrva\_inkflow\_%',
                '\_transient\_timeout\_codrva\_inkflow\_%'
            )
        );
        
        // For multisite
        if (function_exists('is_multisite') && is_multisite()) {
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->sitemeta} 
                     WHERE meta_key LIKE %s 
                     OR meta_key LIKE %s",
                    '\_site\_transient\_codrva\_inkflow\_%',
                    '\_site\_transient\_timeout\_codrva\_inkflow\_%'
                )
            );
        }
    }
    
    /**
     * Remove user meta
     */
    private static function removeUserMeta() {
        global $wpdb;
        
        $meta_keys = array(
            'codrva_inkflow_preferences',
            'codrva_inkflow_last_activity',
            'codrva_inkflow_usage_stats'
        );
        
        foreach ($meta_keys as $meta_key) {
            $wpdb->delete(
                $wpdb->usermeta,
                array('meta_key' => $meta_key)
            );
        }
    }
    
    /**
     * Recursively remove directory and its contents
     */
    private static function removeDirectory($dir) {
        if (!is_dir($dir)) {
            return false;
        }
        
        $files = array_diff(scandir($dir), array('.', '..'));
        
        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            
            if (is_dir($path)) {
                self::removeDirectory($path);
            } else {
                wp_delete_file($path);
            }
        }
        
        return wp_delete_file($dir);
    }

}

// Execute uninstall
CodrvaInkflow_Uninstaller::uninstall();