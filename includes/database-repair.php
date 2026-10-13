<?php
/**
 * Database repair and maintenance utilities for Codrva AI Blog Generator
 * 
 * @package CodrvaInkflow
 * @since 1.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Database repair and maintenance class
 */
class CodrvaInkflow_DatabaseRepair {
    
    /**
     * Repair corrupted database tables
     */
    public static function repairTables() {
        global $wpdb;
        
        $tables = array(
            'codrva_inkflow_content_queue',
            'codrva_inkflow_feed_sources',
            'codrva_inkflow_generated_content',
            'codrva_inkflow_error_logs'
        );
        
        $results = array();
        
        foreach ($tables as $table) {
            $fullTableName = $wpdb->prefix . $table;
            
            // Check if table exists
            $tableExists = $wpdb->get_var($wpdb->prepare(
                "SHOW TABLES LIKE %s",
                $fullTableName
            ));
            
            if ($tableExists) {
                // Repair table
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
                $result = $wpdb->query( "REPAIR TABLE " . esc_sql( $fullTableName ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- REPAIR TABLE does not support placeholders
                $results[$table] = $result !== false ? 'repaired' : 'failed';
            } else {
                $results[$table] = 'not_found';
            }
        }
        
        return $results;
    }
    
    /**
     * Optimize database tables
     */
    public static function optimizeTables() {
        global $wpdb;
        
        $tables = array(
            'codrva_inkflow_content_queue',
            'codrva_inkflow_feed_sources', 
            'codrva_inkflow_generated_content',
            'codrva_inkflow_error_logs'
        );
        
        $results = array();
        
        foreach ($tables as $table) {
            $fullTableName = $wpdb->prefix . $table;
            
            // Check if table exists
            $tableExists = $wpdb->get_var($wpdb->prepare(
                "SHOW TABLES LIKE %s", 
                $fullTableName
            ));
            
            if ($tableExists) {
                // Optimize table
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
                $result = $wpdb->query( "OPTIMIZE TABLE " . esc_sql( $fullTableName ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- OPTIMIZE TABLE does not support placeholders
                $results[$table] = $result !== false ? 'optimized' : 'failed';
            } else {
                $results[$table] = 'not_found';
            }
        }
        
        return $results;
    }
    
    /**
     * Clean up old data
     */
    public static function cleanupOldData($days = 30) {
        global $wpdb;
        
        $cutoffDate = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        // Clean old queue items
        $queueTable = $wpdb->prefix . 'codrva_inkflow_content_queue';
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$queueTable} WHERE status = 'completed' AND created_at < %s",
            $cutoffDate
        ));
        
        // Clean old error logs
        $errorTable = $wpdb->prefix . 'codrva_inkflow_error_logs';
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$errorTable} WHERE created_at < %s",
            $cutoffDate
        ));
        
        return true;
    }
    
    /**
     * Check database integrity
     */
    public static function checkIntegrity() {
        global $wpdb;
        
        $issues = array();
        
        // Check for required tables
        $requiredTables = array(
            'codrva_inkflow_content_queue',
            'codrva_inkflow_feed_sources',
            'codrva_inkflow_generated_content', 
            'codrva_inkflow_error_logs'
        );
        
        foreach ($requiredTables as $table) {
            $fullTableName = $wpdb->prefix . $table;
            $exists = $wpdb->get_var($wpdb->prepare(
                "SHOW TABLES LIKE %s",
                $fullTableName
            ));
            
            if (!$exists) {
                $issues[] = "Missing table: {$table}";
            }
        }
        
        return $issues;
    }
    
    /**
     * Handle repair request from admin
     */
    public static function handleRepairRequest() {
        if (!current_user_can('manage_options')) {
            return false;
        }
        
        if ( isset( $_GET['repair_db'] ) && '1' === sanitize_key( wp_unslash( $_GET['repair_db'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin-only repair action, capability check above
            $results = self::repairTables();
            
            // Add admin notice
            add_action('admin_notices', function() use ($results) {
                echo '<div class="notice notice-success"><p>';
                echo esc_html__('Database repair completed. Results: ', 'codrva-inkflow');
                echo esc_html(wp_json_encode($results));
                echo '</p></div>';
            });
            
            return true;
        }
        
        return false;
    }
}

// Initialize repair handler
add_action('admin_init', array('CodrvaInkflow_DatabaseRepair', 'handleRepairRequest'));