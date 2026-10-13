<?php
/**
 * Codrva Inkflow Diagnostics
 * 
 * Diagnostic tools for troubleshooting provider and configuration issues
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Diagnostics Class
 */
class CodrvaInkflow_Diagnostics {
    
    /**
     * Run comprehensive diagnostics
     */
    public static function runDiagnostics() {
        $results = array();
        
        // Check settings manager
        try {
            $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
            $results['settings_manager'] = array(
                'status' => 'OK',
                'diagnostics' => $settingsManager->getDiagnostics()
            );
        } catch (Exception $e) {
            $results['settings_manager'] = array(
                'status' => 'ERROR',
                'error' => $e->getMessage()
            );
        }
        
        // Check provider registry
        try {
            $providerRegistry = CodrvaInkflow_ProviderRegistry::getInstance();
            $results['provider_registry'] = array(
                'status' => 'OK',
                'provider_status' => $providerRegistry->getProviderStatusSummary()
            );
        } catch (Exception $e) {
            $results['provider_registry'] = array(
                'status' => 'ERROR',
                'error' => $e->getMessage()
            );
        }
        
        // Check AI handler
        try {
            $aiHandler = new CodrvaInkflow_Handler();
            $availableProviders = $aiHandler->getAvailableProviders();
            $results['ai_handler'] = array(
                'status' => 'OK',
                'providers_loaded' => count($availableProviders),
                'providers' => array_keys($availableProviders)
            );
        } catch (Exception $e) {
            $results['ai_handler'] = array(
                'status' => 'ERROR',
                'error' => $e->getMessage()
            );
        }
        
        // Check raw database settings
        $rawSettings = function_exists('get_option') ? get_option('codrva_inkflow_settings', array()) : array();
        $results['raw_settings'] = array(
            'exists' => !empty($rawSettings),
            'has_ai_providers' => isset($rawSettings['ai_providers']) && !empty($rawSettings['ai_providers']),
            'ai_providers_count' => isset($rawSettings['ai_providers']) ? count($rawSettings['ai_providers']) : 0,
            'ai_provider_keys' => isset($rawSettings['ai_providers']) ? array_keys($rawSettings['ai_providers']) : array()
        );
        
        // Check logging system
        $logDir = defined('CODRVA_INKFLOW_LOGS_DIR') ? CODRVA_INKFLOW_LOGS_DIR : '';
        $logDirStatus = 'OK';
        $logDirMessage = '';

        if (empty($logDir)) {
            $logDirStatus = 'ERROR';
            $logDirMessage = 'CODRVA_INKFLOW_LOGS_DIR constant is not defined.';
        } elseif (!is_dir($logDir)) {
            // Attempt to create it
            if (function_exists('wp_mkdir_p') && wp_mkdir_p($logDir)) {
                $logDirStatus = 'OK';
                $logDirMessage = 'Log directory was missing and has been automatically created.';
                // Now check writability
                if (!wp_is_writable($logDir)) {
                    $logDirStatus = 'ERROR';
                    $logDirMessage = 'Log directory was created, but is not writable. Please check server file permissions for the directory: ' . esc_html($logDir);
                } else {
                    // Create .htaccess to protect logs
                    $htaccess_content = "Order deny,allow\nDeny from all";
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing to uploads dir
                    @file_put_contents( $logDir . '.htaccess', $htaccess_content );
                }
            } else {
                $logDirStatus = 'ERROR';
                $logDirMessage = 'Log directory does not exist and could not be created automatically. Please check parent directory permissions.';
            }
        } elseif (!wp_is_writable($logDir)) {
            $logDirStatus = 'ERROR';
            $logDirMessage = 'Log directory is not writable. Please check server file permissions for the directory: ' . esc_html($logDir);
        }

        $results['logging_system'] = array(
            'status' => $logDirStatus,
            'path' => $logDir,
            'message' => $logDirMessage
        );

        return $results;
    }
    
    /**
     * Log diagnostics to error log
     */
    public static function logDiagnostics() {
        $diagnostics = self::runDiagnostics();
        return $diagnostics;
    }
    
    /**
     * Test provider connectivity
     */
    public static function testProviderConnectivity() {
        $results = array();
        
        try {
            $aiHandler = new CodrvaInkflow_Handler();
            $availableProviders = $aiHandler->getAvailableProviders();
            
            foreach ($availableProviders as $key => $providerData) {
                $results[$key] = array(
                    'name' => $providerData['name'],
                    'enabled' => $providerData['enabled'],
                    'priority' => $providerData['priority'],
                    'error_count' => $providerData['error_count'],
                    'last_error' => $providerData['last_error'],
                    'connectivity' => 'unknown'
                );
                
                // Test connectivity
                try {
                    $validationResult = $aiHandler->validateProvider($key);
                    if (is_wp_error($validationResult)) {
                        $results[$key]['connectivity'] = 'failed';
                        $results[$key]['connectivity_error'] = $validationResult->get_error_message();
                    } else {
                        $results[$key]['connectivity'] = 'success';
                    }
                } catch (Exception $e) {
                    $results[$key]['connectivity'] = 'error';
                    $results[$key]['connectivity_error'] = $e->getMessage();
                }
            }
        } catch (Exception $e) {
            $results['error'] = $e->getMessage();
        }
        
        return $results;
    }
    
    /**
     * Get provider status indicators
     */
    public static function getProviderStatusIndicators() {
        $connectivity = self::testProviderConnectivity();
        $indicators = array();
        
        foreach ($connectivity as $key => $data) {
            if ($key === 'error') continue;
            
            $status = 'inactive';
            $message = 'Provider is disabled';
            
            if ($data['enabled']) {
                switch ($data['connectivity']) {
                    case 'success':
                        $status = 'active';
                        $message = 'Provider is working correctly';
                        break;
                    case 'failed':
                        $status = 'error';
                        $message = 'Connection failed: ' . ($data['connectivity_error'] ?? 'Unknown error');
                        break;
                    case 'error':
                        $status = 'error';
                        $message = 'Error testing provider: ' . ($data['connectivity_error'] ?? 'Unknown error');
                        break;
                    default:
                        $status = 'warning';
                        $message = 'Provider status unknown';
                }
            }
            
            $indicators[$key] = array(
                'name' => $data['name'],
                'status' => $status,
                'message' => $message,
                'priority' => $data['priority'],
                'error_count' => $data['error_count']
            );
        }
        
        return $indicators;
    }
    
    /**
     * Display diagnostics in admin
     */
    public static function displayDiagnostics() {
        $diagnostics = self::runDiagnostics();
        
        echo '<div class="codrva-inkflow-diagnostics">';
        echo '<h3>Codrva Inkflow Diagnostics</h3>';
        
        foreach ($diagnostics as $component => $data) {
            $status = $data['status'];
            $statusClass = $status === 'OK' ? 'notice-success' : 'notice-error';
            
            echo '<div class="notice ' . esc_attr($statusClass) . '">';
            echo '<h4>' . esc_html(ucwords(str_replace('_', ' ', $component))) . ': ' . esc_html($status) . '</h4>';
            
            if (!empty($data['message'])) {
                echo '<p><strong>Message:</strong> ' . wp_kses_post($data['message']) . '</p>';
            } elseif ($status === 'ERROR' && !empty($data['error'])) {
                echo '<p><strong>Error:</strong> ' . esc_html($data['error']) . '</p>';
            } else {
                echo '<pre>' . esc_html(wp_json_encode($data, JSON_PRETTY_PRINT)) . '</pre>';
            }
            
            echo '</div>';
        }
        
        // Display provider status indicators
        echo '<h3>Provider Status</h3>';
        $indicators = self::getProviderStatusIndicators();
        
        if (empty($indicators)) {
            echo '<div class="notice notice-warning"><p>No providers configured</p></div>';
        } else {
            foreach ($indicators as $key => $indicator) {
                $statusClass = '';
                switch ($indicator['status']) {
                    case 'active':
                        $statusClass = 'notice-success';
                        break;
                    case 'error':
                        $statusClass = 'notice-error';
                        break;
                    case 'warning':
                        $statusClass = 'notice-warning';
                        break;
                    default:
                        $statusClass = 'notice-info';
                }
                
                echo '<div class="notice ' . esc_attr($statusClass) . '">';
                echo '<h4>' . esc_html($indicator['name']) . ' (Priority: ' . esc_html($indicator['priority']) . ')</h4>';
                echo '<p>' . esc_html($indicator['message']) . '</p>';
                if ($indicator['error_count'] > 0) {
                    echo '<p><small>Recent errors: ' . esc_html($indicator['error_count']) . '</small></p>';
                }
                echo '</div>';
            }
        }
        
        echo '</div>';
    }
}