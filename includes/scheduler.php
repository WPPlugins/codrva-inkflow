<?php
/**
 * Codrva Inkflow Scheduler
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Scheduler Class
 */
class CodrvaInkflow_Scheduler {
    
    private $tasks = array();
    private $maxConcurrentTasks = 3;
    
    public function __construct() {
        $this->initHooks();
        $this->loadTasks();
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function initHooks() {
        // Register custom cron schedules
        add_filter('cron_schedules', array($this, 'addCustomCronSchedules'));
        
        // Hook cron events
        if (function_exists('add_action')) {
            add_action('codrva_inkflow_auto_post_cron', array($this, 'executeAutoPosting'));
            add_action('codrva_inkflow_feed_check_cron', array($this, 'executeFeedCheck'));
            add_action('codrva_inkflow_cleanup_cron', array($this, 'executeCleanup'));
            add_action('codrva_inkflow_maintenance_cron', array($this, 'executeMaintenance'));
            add_action('codrva_inkflow_process_queue_cron', array($this, 'processTaskQueue'));
            add_action('wp', array($this, 'scheduleMaintenanceTasks'));
        }
    }
    
    /**
     * Add custom cron schedules
     */
    public function addCustomCronSchedules($schedules) {
        $schedules['codrva_inkflow_5min'] = array(
            'interval' => 300,
            'display' => __('Every 5 Minutes', 'codrva-inkflow')
        );
        
        $schedules['codrva_inkflow_15min'] = array(
            'interval' => 900,
            'display' => __('Every 15 Minutes', 'codrva-inkflow')
        );
        
        $schedules['codrva_inkflow_30min'] = array(
            'interval' => 1800,
            'display' => __('Every 30 Minutes', 'codrva-inkflow')
        );
        
        return $schedules;
    }
    
    /**
     * Schedule a task
     */
    public function scheduleTask($taskType, $parameters, $executeAt = null) {
        $taskId = $this->generateTaskId();
        
        $task = array(
            'id' => $taskId,
            'type' => $taskType,
            'parameters' => $parameters,
            'status' => 'pending',
            'created_at' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
            'execute_at' => $executeAt ?: (function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s')),
            'attempts' => 0,
            'max_attempts' => 3,
            'priority' => $parameters['priority'] ?? 5
        );
        
        // Add to queue
        $queueId = CodrvaInkflow_Database::addToQueue($task);
        
        if ($queueId) {
            $this->tasks[$taskId] = $task;
            
            CodrvaInkflow_Logger::info('Task scheduled', array(
                'task_id' => $taskId,
                'type' => $taskType,
                'execute_at' => $executeAt
            ));
            
            return $taskId;
        }
        
        return false;
    }
    
    /**
     * Cancel a task
     */
    public function cancelTask($taskId) {
        if (isset($this->tasks[$taskId])) {
            $this->tasks[$taskId]['status'] = 'cancelled';
            
            // Update in database
            CodrvaInkflow_Database::updateQueueItemStatus($taskId, 'cancelled');
            
            CodrvaInkflow_Logger::info('Task cancelled', array('task_id' => $taskId));
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Get task status
     */
    public function getTaskStatus($taskId) {
        if (isset($this->tasks[$taskId])) {
            return $this->tasks[$taskId]['status'];
        }
        
        // Check database
        $task = CodrvaInkflow_Database::getQueueItem($taskId);
        return $task ? $task['status'] : 'not_found';
    }
    
    /**
     * Process task queue
     */
    public function processTaskQueue() {
        $pendingTasks = CodrvaInkflow_Database::getPendingQueueItems($this->maxConcurrentTasks);
        
        if (empty($pendingTasks)) {
            return;
        }
        
        $processed = 0;
        
        foreach ($pendingTasks as $task) {
            if ($processed >= $this->maxConcurrentTasks) {
                break;
            }
            
            $this->executeTask($task);
            $processed++;
        }
        
        CodrvaInkflow_Logger::debug('Task queue processed', array(
            'processed' => $processed,
            'pending' => count($pendingTasks)
        ));
    }
    
    /**
     * Execute a single task
     */
    private function executeTask($task) {
        $taskId = $task['id'];
        $taskType = $task['request_data']['type'] ?? 'unknown';
        
        try {
            // Mark as processing
            CodrvaInkflow_Database::updateQueueItemStatus($taskId, 'processing');
            
            $startTime = microtime(true);
            $result = null;
            
            // Execute based on task type
            switch ($taskType) {
                case 'manual_content':
                    $result = $this->executeManualContentTask($task['request_data']);
                    break;
                    
                case 'feed_processing':
                    $result = $this->executeFeedProcessingTask($task['request_data']);
                    break;
                    
                case 'auto_posting':
                    $result = $this->executeAutoPostingTask($task['request_data']);
                    break;
                    
                case 'image_generation':
                    $result = $this->executeImageGenerationTask($task['request_data']);
                    break;
                    
                default:
                    throw new Exception('Unknown task type: ' . $taskType);
            }
            
            $endTime = microtime(true);
            $executionTime = $endTime - $startTime;
            
            // Mark as completed
            CodrvaInkflow_Database::updateQueueItemStatus($taskId, 'completed');
            
            CodrvaInkflow_Logger::info('Task executed successfully', array(
                'task_id' => $taskId,
                'type' => $taskType,
                'execution_time' => $executionTime
            ));
            
        } catch (Exception $e) {
            $this->handleTaskError($taskId, $e->getMessage(), $task);
        }
    }
    
    /**
     * Execute manual content task
     */
    private function executeManualContentTask($parameters) {
        $manualEngine = new CodrvaInkflow_ManualEngine();
        return $manualEngine->generateContent($parameters);
    }
    
    /**
     * Execute feed processing task
     */
    private function executeFeedProcessingTask($parameters) {
        $feedEngine = new CodrvaInkflow_FeedEngine();
        return $feedEngine->processFeed($parameters['feed_id']);
    }
    
    /**
     * Execute auto-posting task
     */
    private function executeAutoPostingTask($parameters) {
        $autoEngine = new CodrvaInkflow_AutoEngine();
        return $autoEngine->executeAutoPosting();
    }
    
    /**
     * Execute image generation task
     */
    private function executeImageGenerationTask($parameters) {
        $imageGenerator = new CodrvaInkflow_ImageGenerator();
        return $imageGenerator->generateFeaturedImage(
            $parameters['post_id'],
            $parameters['prompt'],
            $parameters['options'] ?? array()
        );
    }
    
    /**
     * Handle task error
     */
    private function handleTaskError($taskId, $errorMessage, $task) {
        $attempts = ($task['attempts'] ?? 0) + 1;
        $maxAttempts = $task['max_attempts'] ?? 3;
        
        if ($attempts < $maxAttempts) {
            // Retry task
            $retryDelay = pow(2, $attempts) * 60; // Exponential backoff
            $retryTime = gmdate('Y-m-d H:i:s', time() + $retryDelay);
            
            // Update task for retry
            $task['attempts'] = $attempts;
            $task['execute_at'] = $retryTime;
            $task['status'] = 'pending';
            
            CodrvaInkflow_Database::updateQueueItemStatus($taskId, 'pending');
            
            CodrvaInkflow_Logger::warning('Task failed, scheduling retry', array(
                'task_id' => $taskId,
                'attempt' => $attempts,
                'retry_at' => $retryTime,
                'error' => $errorMessage
            ));
        } else {
            // Mark as failed
            CodrvaInkflow_Database::updateQueueItemStatus($taskId, 'failed', $errorMessage);
            
            CodrvaInkflow_Logger::error('Task failed permanently', array(
                'task_id' => $taskId,
                'attempts' => $attempts,
                'error' => $errorMessage
            ));
        }
    }
    
    /**
     * Execute auto-posting cron
     */
    public function executeAutoPosting() {
        $autoEngine = new CodrvaInkflow_AutoEngine();
        $result = $autoEngine->executeAutoPosting();
        
        CodrvaInkflow_Logger::info('Auto-posting cron executed', $result);
    }
    
    /**
     * Execute feed check cron
     */
    public function executeFeedCheck() {
        $feedEngine = new CodrvaInkflow_FeedEngine();
        $result = $feedEngine->processAllFeeds();
        
        CodrvaInkflow_Logger::info('Feed check cron executed', $result);
    }
    
    /**
     * Execute cleanup cron
     */
    public function executeCleanup() {
        $cleaned = 0;
        
        // Clean old queue items
        $cleaned += CodrvaInkflow_Database::cleanupQueue(30);
        
        // Clean old logs
        $this->cleanupLogs();
        
        // Clean old transients
        $this->cleanupTransients();
        
        // Optimize database tables
        CodrvaInkflow_Database::optimizeTables();
        
        CodrvaInkflow_Logger::info('Cleanup cron executed', array(
            'cleaned_items' => $cleaned
        ));
    }
    
    /**
     * Execute maintenance cron
     */
    public function executeMaintenance() {
        // Check system health
        $healthCheck = $this->performHealthCheck();
        
        // Update plugin statistics
        $this->updatePluginStatistics();
        
        // Check for plugin updates
        $this->checkForUpdates();
        
        CodrvaInkflow_Logger::info('Maintenance cron executed', $healthCheck);
    }
    
    /**
     * Schedule maintenance tasks
     */
    public function scheduleMaintenanceTasks() {
        // Schedule cleanup task (daily)
        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_event') && !wp_next_scheduled('codrva_inkflow_cleanup_cron')) {
            wp_schedule_event(time(), 'daily', 'codrva_inkflow_cleanup_cron');
        }
        
        // Schedule maintenance task (weekly)
        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_event') && !wp_next_scheduled('codrva_inkflow_maintenance_cron')) {
            wp_schedule_event(time(), 'weekly', 'codrva_inkflow_maintenance_cron');
        }
        
        // Schedule queue processor (every 5 minutes)
        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_event') && !wp_next_scheduled('codrva_inkflow_process_queue_cron')) {
            wp_schedule_event(time(), 'codrva_inkflow_5min', 'codrva_inkflow_process_queue_cron');
        }
    }
    
    /**
     * Perform health check
     */
    private function performHealthCheck() {
        $health = array(
            'database' => $this->checkDatabaseHealth(),
            'api_providers' => $this->checkAPIProviders(),
            'disk_space' => $this->checkDiskSpace(),
            'memory_usage' => $this->checkMemoryUsage(),
            'cron_status' => $this->checkCronStatus()
        );
        
        return $health;
    }
    
    /**
     * Check database health
     */
    private function checkDatabaseHealth() {
        try {
            $stats = CodrvaInkflow_Database::getStats();
            return array(
                'status' => 'healthy',
                'stats' => $stats
            );
        } catch (Exception $e) {
            return array(
                'status' => 'error',
                'message' => $e->getMessage()
            );
        }
    }
    
    /**
     * Check API providers
     */
    private function checkAPIProviders() {
        $aiHandler = new CodrvaInkflow_Handler();
        $providers = $aiHandler->getAvailableProviders();
        
        $status = array(
            'total' => count($providers),
            'enabled' => 0,
            'errors' => 0
        );
        
        foreach ($providers as $provider) {
            if ($provider['enabled']) {
                $status['enabled']++;
            }
            
            if ($provider['error_count'] > 0) {
                $status['errors']++;
            }
        }
        
        return $status;
    }
    
    /**
     * Check disk space
     */
    private function checkDiskSpace() {
        $uploadDir = wp_upload_dir();
        $freeBytes = disk_free_space($uploadDir['basedir']);
        $totalBytes = disk_total_space($uploadDir['basedir']);
        
        return array(
            'free_space' => CodrvaInkflow_Helpers::formatFileSize($freeBytes),
            'total_space' => CodrvaInkflow_Helpers::formatFileSize($totalBytes),
            'usage_percent' => round((($totalBytes - $freeBytes) / $totalBytes) * 100, 2)
        );
    }
    
    /**
     * Check memory usage
     */
    private function checkMemoryUsage() {
        return array(
            'current_usage' => CodrvaInkflow_Helpers::formatFileSize(memory_get_usage(true)),
            'peak_usage' => CodrvaInkflow_Helpers::formatFileSize(memory_get_peak_usage(true)),
            'memory_limit' => ini_get('memory_limit')
        );
    }
    
    /**
     * Check cron status
     */
    private function checkCronStatus() {
        $crons = array(
            'codrva_inkflow_auto_post_cron',
            'codrva_inkflow_feed_check_cron',
            'codrva_inkflow_cleanup_cron',
            'codrva_inkflow_maintenance_cron',
            'codrva_inkflow_process_queue_cron'
        );
        
        $status = array();
        
        foreach ($crons as $cron) {
            $nextRun = function_exists('wp_next_scheduled') ? wp_next_scheduled($cron) : false;
            $status[$cron] = array(
                'scheduled' => $nextRun !== false,
                'next_run' => $nextRun ? gmdate('Y-m-d H:i:s', $nextRun) : null
            );
        }
        
        return $status;
    }
    
    /**
     * Update plugin statistics
     */
    private function updatePluginStatistics() {
        $stats = array(
            'total_posts_generated' => $this->getTotalGeneratedPosts(),
            'api_usage_this_month' => $this->getMonthlyAPIUsage(),
            'active_feeds' => count(CodrvaInkflow_Database::getFeedSources('active')),
            'last_updated' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s')
        );
        
        if (function_exists('update_option')) {
            update_option('codrva_inkflow_statistics', $stats);
        }
    }
    
    /**
     * Get total generated posts
     */
    private function getTotalGeneratedPosts() {
        $posts = get_posts(array(
            'meta_key' => '_codrva_inkflow_generated',
            'meta_value' => '1',
            'posts_per_page' => -1,
            'post_status' => array('publish', 'draft')
        ));
        
        return count($posts);
    }
    
    /**
     * Get monthly API usage
     */
    private function getMonthlyAPIUsage() {
        return CodrvaInkflow_Database::getApiUsageStats(null, 30);
    }
    
    /**
     * Check for plugin updates
     */
    private function checkForUpdates() {
        // This would typically check for plugin updates
        // For now, just log the current version
        CodrvaInkflow_Logger::debug('Plugin version check', array(
            'current_version' => CODRVA_INKFLOW_VERSION
        ));
    }
    
    /**
     * Clean up old logs
     */
    private function cleanupLogs() {
        $settings = CodrvaInkflow_Helpers::getOption('logging_settings', array());
        $retentionDays = $settings['log_retention_days'] ?? 30;
        
        $logFiles = glob(CODRVA_INKFLOW_LOGS_DIR . '*.log');
        $cutoffTime = time() - ($retentionDays * 24 * 60 * 60);
        
        foreach ($logFiles as $logFile) {
            if (filemtime($logFile) < $cutoffTime) {
                wp_delete_file($logFile);
            }
        }
    }
    
    /**
     * Clean up old transients
     */
    private function cleanupTransients() {
        global $wpdb;
        
        // Clean expired Codrva Inkflow transients
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} 
                 WHERE option_name LIKE %s 
                 AND option_value < UNIX_TIMESTAMP()",
                '\_transient\_timeout\_codrva\_inkflow\_%'
            )
        );
        
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} 
                 WHERE option_name LIKE %s 
                 AND option_name NOT IN (
                     SELECT REPLACE(option_name, %s, %s) 
                     FROM {$wpdb->options} 
                     WHERE option_name LIKE %s
                 )",
                '\_transient\_codrva\_inkflow\_%',
                '\_timeout',
                '',
                '\_transient\_timeout\_codrva\_inkflow\_%'
            )
        );
    }
    
    /**
     * Generate unique task ID
     */
    private function generateTaskId() {
        return 'task_' . uniqid() . '_' . time();
    }
    
    /**
     * Load tasks from database
     */
    private function loadTasks() {
        $pendingTasks = CodrvaInkflow_Database::getPendingQueueItems(100);
        
        foreach ($pendingTasks as $task) {
            $this->tasks[$task['id']] = $task;
        }
    }
    
    /**
     * Get scheduler statistics
     */
    public function getSchedulerStats() {
        $stats = CodrvaInkflow_Database::getStats();
        
        return array(
            'queue_stats' => $stats['queue'],
            'active_crons' => $this->getActiveCrons(),
            'next_executions' => $this->getNextExecutions(),
            'system_health' => $this->performHealthCheck()
        );
    }
    
    /**
     * Get active cron jobs
     */
    private function getActiveCrons() {
        $crons = _get_cron_array();
        $inkflowCrons = array();
        
        foreach ($crons as $timestamp => $cronJobs) {
            foreach ($cronJobs as $hook => $jobs) {
                if (strpos($hook, 'codrva_inkflow_') === 0) {
                    $inkflowCrons[$hook] = array(
                        'next_run' => $timestamp,
                        'next_run_formatted' => gmdate('Y-m-d H:i:s', $timestamp),
                        'jobs_count' => count($jobs)
                    );
                }
            }
        }
        
        return $inkflowCrons;
    }
    
    /**
     * Get next execution times
     */
    private function getNextExecutions() {
        $executions = array();
        
        $hooks = array(
            'codrva_inkflow_auto_post_cron' => 'Auto Posting',
            'codrva_inkflow_feed_check_cron' => 'Feed Check',
            'codrva_inkflow_cleanup_cron' => 'Cleanup',
            'codrva_inkflow_maintenance_cron' => 'Maintenance'
        );
        
        foreach ($hooks as $hook => $name) {
            $nextRun = function_exists('wp_next_scheduled') ? wp_next_scheduled($hook) : false;
            $executions[$name] = $nextRun ? gmdate('Y-m-d H:i:s', $nextRun) : 'Not scheduled';
        }
        
        return $executions;
    }
}