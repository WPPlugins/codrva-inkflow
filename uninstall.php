<?php
/**
 * Codrva Inkflow Uninstall Script
 * 
 * This file is executed when the plugin is uninstalled (deleted).
 * It cleans up all plugin data including database tables, options, and files.
 * 
 * @package BlogForgeAI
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
class BlogForgeAI_Uninstaller {
    
    /**
     * Run uninstall process
     */
    public static function uninstall() {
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
            $wpdb->prefix . 'blogforge_content_queue',
            $wpdb->prefix . 'blogforge_api_usage',
            $wpdb->prefix . 'blogforge_feed_sources'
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
        $options = array(
            'blogforge_ai_settings',
            'blogforge_ai_version',
            'blogforge_ai_activation_time',
            'blogforge_ai_api_keys',
            'blogforge_ai_feed_settings',
            'blogforge_ai_auto_posting_settings',
            'blogforge_ai_seo_settings',
            'blogforge_ai_security_settings',
            'blogforge_ai_performance_settings',
            'blogforge_ai_logging_settings'
        );
        
        foreach ($options as $option) {
            delete_option($option);
            if (function_exists('delete_site_option')) {
                delete_site_option($option); // For multisite
            }
        }
    }
    
    /**
     * Clear scheduled cron jobs
     */
    private static function clearCronJobs() {
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook('blogforge_auto_post_cron');
            wp_clear_scheduled_hook('blogforge_feed_check_cron');
            wp_clear_scheduled_hook('blogforge_cleanup_cron');
            wp_clear_scheduled_hook('blogforge_maintenance_cron');
        }
    }
    
    /**
     * Remove log files
     */
    private static function removeLogFiles() {
        if (function_exists('wp_upload_dir')) {
            $upload_dir = wp_upload_dir();
            $logs_dir = (isset($upload_dir['basedir']) ? $upload_dir['basedir'] : '') . '/blogforge-ai-logs/';
            
            if (is_dir($logs_dir)) {
                self::removeDirectory($logs_dir);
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
                '\_transient\_blogforge\_%',
                '\_transient\_timeout\_blogforge\_%'
            )
        );
        
        // For multisite
        if (function_exists('is_multisite') && is_multisite()) {
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->sitemeta} 
                     WHERE meta_key LIKE %s 
                     OR meta_key LIKE %s",
                    '\_site\_transient\_blogforge\_%',
                    '\_site\_transient\_timeout\_blogforge\_%'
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
            'blogforge_ai_preferences',
            'blogforge_ai_last_activity',
            'blogforge_ai_usage_stats'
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
BlogForgeAI_Uninstaller::uninstall();