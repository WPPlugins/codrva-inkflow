<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<?php
/**
 * Codrva Inkflow Diagnostics Page
 * 
 * @package CodrvaAIBlog
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Check user permissions
if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
    $message = 'You do not have sufficient permissions to access this page.';
    wp_die( esc_html( $message ) );
}

// Run diagnostics
$diagnostics = array();

try {
    // Test 1: Settings Manager
    if (class_exists('CodrvaInkflow_SettingsManager')) {
        $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
        $diagnostics['settings_manager'] = array(
            'status' => 'success',
            'label' => 'Settings Manager',
            'icon' => 'dashicons-admin-settings',
            'message' => 'Settings Manager initialized successfully'
        );
    } else {
        $diagnostics['settings_manager'] = array(
            'status' => 'error',
            'label' => 'Settings Manager',
            'icon' => 'dashicons-admin-settings',
            'message' => 'Settings Manager class not found'
        );
        throw new Exception('Settings Manager class not found');
    }
    
    // Test 2: Settings Loading
    try {
        $allSettings = $settingsManager->getAllSettings();
        $diagnostics['settings_loading'] = array(
            'status' => 'success',
            'label' => 'Settings Loading',
            'icon' => 'dashicons-database',
            'message' => 'Settings loaded: ' . count($allSettings) . ' sections',
            'data' => array_keys($allSettings)
        );
    } catch (Exception $e) {
        $diagnostics['settings_loading'] = array(
            'status' => 'error',
            'label' => 'Settings Loading',
            'icon' => 'dashicons-database',
            'message' => 'Settings loading failed: ' . $e->getMessage()
        );
    }
    
    // Test 3: AI Providers
    $providerDetails = array();
    try {
        $aiProviders = $settingsManager->getAIProviders();
        $enabledAI = $settingsManager->getEnabledAIProviders();
        
        foreach ($aiProviders as $key => $config) {
            $isEnabled = isset($config['enabled']) && $config['enabled'];
            $decryptedKey = $config['decrypted_api_key'] ?? '';
            $hasKey = !empty($decryptedKey);
            $status = 'inactive';
            $reason = '';
            $isValid = false;

            if ($hasKey) {
                $providerInstance = null;
                try {
                    switch ($key) {
                        case 'openai': $providerInstance = new CodrvaInkflow_OpenAIProvider($decryptedKey, $config['settings'] ?? []); break;
                        case 'gemini': $providerInstance = new CodrvaInkflow_GeminiProvider($decryptedKey, $config['settings'] ?? []); break;
                        case 'claude': $providerInstance = new CodrvaInkflow_ClaudeProvider($decryptedKey, $config['settings'] ?? []); break;
                    }
                    if ($providerInstance) {
                        $validationResult = $providerInstance->validateCredentials();
                        if (is_wp_error($validationResult)) {
                            $isValid = false;
                            $reason = $validationResult->get_error_message();
                        } else {
                            $isValid = (bool) $validationResult;
                        }
                    }
                } catch (Exception $e) {
                    $isValid = false;
                    $reason = 'Validation Error: ' . $e->getMessage();
                }
            }

            if ($isEnabled && $hasKey && $isValid) {
                $status = 'active'; $reason = 'Connection successful.';
            } elseif ($isEnabled && $hasKey && !$isValid) {
                $status = 'error'; 
                $reason = empty($reason) ? 'Connection failed. Check API key.' : $reason;
            } elseif (!$isEnabled && $hasKey) {
                $status = 'configured'; $reason = 'Provider is disabled.';
            } elseif ($isEnabled && !$hasKey) {
                $status = 'incomplete'; $reason = 'API key is missing.';
            } else {
                $reason = 'Not configured.';
            }
            
            $providerDetails[$key] = array(
                'name' => ucfirst($key),
                'enabled' => $isEnabled,
                'has_key' => $hasKey,
                'is_valid' => $isValid,
                'status' => $status,
                'reason' => $reason
            );
        }
        
        $diagnostics['ai_providers'] = array(
            'status' => count($enabledAI) > 0 ? 'success' : 'warning',
            'label' => 'AI Providers',
            'icon' => 'dashicons-cloud',
            'message' => count($enabledAI) . ' of ' . count($aiProviders) . ' AI providers ready'
        );
    } catch (Exception $e) {
        $diagnostics['ai_providers'] = array(
            'status' => 'error',
            'label' => 'AI Providers',
            'icon' => 'dashicons-cloud',
            'message' => 'AI Providers test failed: ' . $e->getMessage()
        );
    }
    
    // Test 4: Image Providers
    $imageProviderDetails = array();
    try {
        $imageProviders = $settingsManager->getImageProviders();
        $enabledImage = $settingsManager->getEnabledImageProviders();
        
        foreach ($imageProviders as $key => $config) {
            $hasKey = !empty($config['decrypted_api_key']);
            $isEnabled = isset($config['enabled']) && $config['enabled'];

            if ($key === 'dalle' && !$hasKey) {
                $aiProv = $settingsManager->getAIProviders();
                if (!empty($aiProv['openai']['decrypted_api_key'])) {
                    $hasKey = true;
                }
            }

            $imageProviderDetails[$key] = array(
                'name' => ucfirst($key),
                'enabled' => $isEnabled,
                'has_key' => $hasKey,
                'status' => ($isEnabled && $hasKey) ? 'active' : 'inactive',
                'uses_openai' => ($key === 'dalle')
            );
        }
        
        $diagnostics['image_providers'] = array(
            'status' => count($enabledImage) > 0 ? 'success' : 'warning',
            'label' => 'Image Providers',
            'icon' => 'dashicons-format-image',
            'message' => count($enabledImage) . ' of ' . count($imageProviders) . ' image providers ready'
        );
    } catch (Exception $e) {
        $diagnostics['image_providers'] = array(
            'status' => 'error',
            'label' => 'Image Providers',
            'icon' => 'dashicons-format-image',
            'message' => 'Image Providers test failed: ' . $e->getMessage()
        );
    }
    
    // Test 5: Provider Registry
    if (class_exists('CodrvaInkflow_ProviderRegistry')) {
        try {
            $registry = CodrvaInkflow_ProviderRegistry::getInstance();
            $regAI = $registry->getAvailableAIProviders();
            $regImg = $registry->getAvailableImageProviders();
            
            $diagnostics['provider_registry'] = array(
                'status' => 'success',
                'label' => 'Provider Registry',
                'icon' => 'dashicons-networking',
                'message' => sprintf('%d AI + %d image providers registered', count($regAI), count($regImg))
            );
        } catch (Exception $e) {
            $diagnostics['provider_registry'] = array(
                'status' => 'error',
                'label' => 'Provider Registry',
                'icon' => 'dashicons-networking',
                'message' => 'Provider Registry error: ' . $e->getMessage()
            );
        }
    } else {
        $diagnostics['provider_registry'] = array(
            'status' => 'error',
            'label' => 'Provider Registry',
            'icon' => 'dashicons-networking',
            'message' => 'Provider Registry class not found'
        );
    }
    
    // Test 6: Database Access
    try {
        $testKey = 'codrva_inkflow_test_' . time();
        $testValue = array('test' => 'data', 'timestamp' => time());
        $basicSave = update_option($testKey, $testValue);
        $basicRead = get_option($testKey);
        $basicDelete = delete_option($testKey);
        
        $diagnostics['database_access'] = array(
            'status' => $basicSave ? 'success' : 'error',
            'label' => 'Database Access',
            'icon' => 'dashicons-database-view',
            'message' => $basicSave ? 'Read/write operations working correctly' : 'Database write failed'
        );
    } catch (Exception $e) {
        $diagnostics['database_access'] = array(
            'status' => 'error',
            'label' => 'Database Access',
            'icon' => 'dashicons-database-view',
            'message' => 'Database test failed: ' . $e->getMessage()
        );
    }
    
    // Test 7: Encryption
    try {
        $testKey = 'test-key-12345';
        $encrypted = $settingsManager->encryptApiKey($testKey);
        $decrypted = $settingsManager->decryptApiKey($encrypted);
        $match = ($testKey === $decrypted);
        $diagnostics['encryption'] = array(
            'status' => $match ? 'success' : 'error',
            'label' => 'Encryption System',
            'icon' => 'dashicons-lock',
            'message' => $match ? 'Encrypt/decrypt cycle working correctly' : 'Encryption mismatch detected — keys may not decrypt properly'
        );
    } catch (Exception $e) {
        $diagnostics['encryption'] = array(
            'status' => 'error',
            'label' => 'Encryption System',
            'icon' => 'dashicons-lock',
            'message' => 'Encryption test failed: ' . $e->getMessage()
        );
    }
    
    // Test 8: System Info
    $diagnostics['system_info'] = array(
        'status' => 'success',
        'label' => 'System Environment',
        'icon' => 'dashicons-info-outline',
        'message' => sprintf('PHP %s | WordPress %s | Memory %s',
            PHP_VERSION,
            get_bloginfo('version'),
            ini_get('memory_limit')
        )
    );
    
} catch (Exception $e) {
    $diagnostics['critical_error'] = array(
        'status' => 'error',
        'label' => 'Critical Error',
        'icon' => 'dashicons-dismiss',
        'message' => 'Diagnostic failed: ' . $e->getMessage()
    );
}

// Count statuses 
$successCount = count(array_filter($diagnostics, function($d) { return $d['status'] === 'success'; }));
$warningCount = count(array_filter($diagnostics, function($d) { return $d['status'] === 'warning'; }));
$errorCount = count(array_filter($diagnostics, function($d) { return $d['status'] === 'error'; }));
$totalTests = count($diagnostics);

$overallStatus = 'active';
$overallText = 'All Systems Operational';
$overallIcon = 'dashicons-yes-alt';
if ($errorCount > 0) {
    $overallStatus = 'error';
    $overallText = $errorCount . ' Issue' . ($errorCount > 1 ? 's' : '') . ' Detected';
    $overallIcon = 'dashicons-warning';
} elseif ($warningCount > 0) {
    $overallStatus = 'warning';
    $overallText = $warningCount . ' Warning' . ($warningCount > 1 ? 's' : '');
    $overallIcon = 'dashicons-info';
}
?>

<div class="codrva-inkflow-admin">
    <div class="codrva-inkflow-header">
        <h1>
            <span class="dashicons dashicons-admin-tools"></span>
            <?php esc_html_e('System Diagnostics', 'codrva-inkflow'); ?>
        </h1>
        <p><?php esc_html_e('Check the health and configuration of your Codrva Inkflow installation.', 'codrva-inkflow'); ?></p>
    </div>

    <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/header-banner.php'; ?>

    <!-- Status Overview -->
    <div class="codrva-inkflow-card status-overview-card">
        <div class="status-overview-content">
            <div class="status-indicator <?php echo esc_attr($overallStatus === 'active' ? 'active' : ($overallStatus === 'error' ? 'error' : 'warning')); ?>">
                <span class="dashicons <?php echo esc_attr($overallIcon); ?>"></span>
            </div>
            <div class="status-info">
                <h3><?php echo esc_html($overallText); ?></h3>
                <p><?php 
                    /* translators: %d: number of tests completed */
                    echo esc_html(sprintf(__('%d tests completed', 'codrva-inkflow'), $totalTests)); 
                ?></p>
            </div>
            <div class="status-stats">
                <div class="stat-item">
                    <span class="stat-number"><?php echo esc_html($successCount); ?></span>
                    <span class="stat-label"><?php esc_html_e('Passed', 'codrva-inkflow'); ?></span>
                </div>
                <div class="stat-item">
                    <span class="stat-number"><?php echo esc_html($warningCount); ?></span>
                    <span class="stat-label"><?php esc_html_e('Warnings', 'codrva-inkflow'); ?></span>
                </div>
                <div class="stat-item">
                    <span class="stat-number"><?php echo esc_html($errorCount); ?></span>
                    <span class="stat-label"><?php esc_html_e('Errors', 'codrva-inkflow'); ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="codrva-inkflow-two-column">
        <div class="codrva-inkflow-main-content">
            <!-- Health Checks Card -->
            <div class="codrva-inkflow-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-heart"></span><?php esc_html_e('Health Checks', 'codrva-inkflow'); ?></h3>
                    <div class="header-actions">
                        <button type="button" class="card-toggle-btn" data-target="health-checks-content">
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                        </button>
                    </div>
                </div>
                <div class="card-content" id="health-checks-content">
                    <div class="diag-checks-list">
                        <?php foreach ($diagnostics as $key => $result): ?>
                            <div class="diag-check-item diag-<?php echo esc_attr($result['status']); ?>">
                                <div class="diag-check-icon">
                                    <?php if ($result['status'] === 'success'): ?>
                                        <span class="dashicons dashicons-yes-alt" style="color: #10b981;"></span>
                                    <?php elseif ($result['status'] === 'warning'): ?>
                                        <span class="dashicons dashicons-warning" style="color: #f59e0b;"></span>
                                    <?php else: ?>
                                        <span class="dashicons dashicons-dismiss" style="color: #ef4444;"></span>
                                    <?php endif; ?>
                                </div>
                                <div class="diag-check-info">
                                    <div class="diag-check-label"><?php echo esc_html($result['label']); ?></div>
                                    <div class="diag-check-message"><?php echo esc_html($result['message']); ?></div>
                                </div>
                                <div class="diag-check-badge diag-badge-<?php echo esc_attr($result['status']); ?>">
                                    <?php
                                    if ($result['status'] === 'success') echo esc_html__('Pass', 'codrva-inkflow');
                                    elseif ($result['status'] === 'warning') echo esc_html__('Warn', 'codrva-inkflow');
                                    else echo esc_html__('Fail', 'codrva-inkflow');
                                    ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- AI Provider Details Card -->
            <?php if (!empty($providerDetails)): ?>
            <div class="codrva-inkflow-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-cloud"></span><?php esc_html_e('AI Provider Details', 'codrva-inkflow'); ?></h3>
                    <div class="header-actions">
                        <button type="button" class="card-toggle-btn" data-target="ai-provider-details">
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                        </button>
                    </div>
                </div>
                <div class="card-content" id="ai-provider-details">
                    <div class="diag-providers-grid">
                        <?php foreach ($providerDetails as $key => $provider): ?>
                            <div class="diag-provider-card diag-prov-<?php echo esc_attr($provider['status']); ?>">
                                <div class="diag-prov-header">
                                    <span class="diag-prov-name"><?php echo esc_html($provider['name']); ?></span>
                                    <span class="diag-prov-status-badge diag-badge-<?php echo esc_attr($provider['status']); ?>">
                                        <?php
                                        switch ($provider['status']) {
                                            case 'active': echo '<span class="dashicons dashicons-yes-alt"></span> ' . esc_html__('Active', 'codrva-inkflow'); break;
                                            case 'configured': echo '<span class="dashicons dashicons-admin-settings"></span> ' . esc_html__('Configured', 'codrva-inkflow'); break;
                                            case 'incomplete': echo '<span class="dashicons dashicons-warning"></span> ' . esc_html__('Incomplete', 'codrva-inkflow'); break;
                                            case 'error': echo '<span class="dashicons dashicons-dismiss"></span> ' . esc_html__('Error', 'codrva-inkflow'); break;
                                            default: echo '<span class="dashicons dashicons-minus"></span> ' . esc_html__('Inactive', 'codrva-inkflow');
                                        }
                                        ?>
                                    </span>
                                </div>
                                <div class="diag-prov-details">
                                    <div class="diag-prov-detail">
                                        <span class="diag-detail-label"><?php esc_html_e('Enabled', 'codrva-inkflow'); ?></span>
                                        <span class="diag-detail-value <?php echo esc_attr($provider['enabled'] ? 'diag-val-yes' : 'diag-val-no'); ?>">
                                            <?php echo $provider['enabled'] ? esc_html__('Yes', 'codrva-inkflow') : esc_html__('No', 'codrva-inkflow'); ?>
                                        </span>
                                    </div>
                                    <div class="diag-prov-detail">
                                        <span class="diag-detail-label"><?php esc_html_e('API Key', 'codrva-inkflow'); ?></span>
                                        <span class="diag-detail-value <?php echo esc_attr($provider['has_key'] ? 'diag-val-yes' : 'diag-val-no'); ?>">
                                            <?php echo $provider['has_key'] ? esc_html__('Configured', 'codrva-inkflow') : esc_html__('Not Set', 'codrva-inkflow'); ?>
                                        </span>
                                    </div>
                                    <div class="diag-prov-detail">
                                        <span class="diag-detail-label"><?php esc_html_e('Connection', 'codrva-inkflow'); ?></span>
                                        <span class="diag-detail-value <?php echo esc_attr($provider['is_valid'] ? 'diag-val-yes' : 'diag-val-no'); ?>">
                                            <?php echo $provider['is_valid'] ? esc_html__('Verified', 'codrva-inkflow') : esc_html__('Not Verified', 'codrva-inkflow'); ?>
                                        </span>
                                    </div>
                                </div>
                                <?php if (!empty($provider['reason'])): ?>
                                    <div class="diag-prov-reason">
                                        <?php echo esc_html($provider['reason']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Image Provider Details Card -->
            <?php if (!empty($imageProviderDetails)): ?>
            <div class="codrva-inkflow-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-format-image"></span><?php esc_html_e('Image Provider Details', 'codrva-inkflow'); ?></h3>
                    <div class="header-actions">
                        <button type="button" class="card-toggle-btn" data-target="img-provider-details">
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                        </button>
                    </div>
                </div>
                <div class="card-content" id="img-provider-details">
                    <div class="diag-providers-grid">
                        <?php foreach ($imageProviderDetails as $key => $provider): ?>
                            <div class="diag-provider-card diag-prov-<?php echo esc_attr($provider['status']); ?>">
                                <div class="diag-prov-header">
                                    <span class="diag-prov-name"><?php echo esc_html($provider['name']); ?></span>
                                    <span class="diag-prov-status-badge diag-badge-<?php echo esc_attr($provider['status']); ?>">
                                        <?php
                                        if ( $provider['status'] === 'active' ) {
                                            echo '<span class="dashicons dashicons-yes-alt"></span> ' . esc_html__( 'Active', 'codrva-inkflow' );
                                        } else {
                                            echo '<span class="dashicons dashicons-minus"></span> ' . esc_html__( 'Inactive', 'codrva-inkflow' );
                                        }
                                        ?>
                                    </span>
                                </div>
                                <div class="diag-prov-details">
                                    <div class="diag-prov-detail">
                                        <span class="diag-detail-label"><?php esc_html_e('Enabled', 'codrva-inkflow'); ?></span>
                                        <span class="diag-detail-value <?php echo esc_attr($provider['enabled'] ? 'diag-val-yes' : 'diag-val-no'); ?>">
                                            <?php echo $provider['enabled'] ? esc_html__('Yes', 'codrva-inkflow') : esc_html__('No', 'codrva-inkflow'); ?>
                                        </span>
                                    </div>
                                    <div class="diag-prov-detail">
                                        <span class="diag-detail-label"><?php esc_html_e('API Key', 'codrva-inkflow'); ?></span>
                                        <span class="diag-detail-value <?php echo esc_attr($provider['has_key'] ? 'diag-val-yes' : 'diag-val-no'); ?>">
                                            <?php 
                                            if ($provider['has_key'] && !empty($provider['uses_openai']) && $provider['uses_openai']) {
                                                esc_html_e('Uses OpenAI Key', 'codrva-inkflow');
                                            } elseif ($provider['has_key']) {
                                                esc_html_e('Configured', 'codrva-inkflow');
                                            } else {
                                                esc_html_e('Not Set', 'codrva-inkflow');
                                            }
                                            ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="codrva-inkflow-sidebar">
            <!-- Quick Actions -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-admin-tools"></span><?php esc_html_e('Actions', 'codrva-inkflow'); ?></h3>
                </div>
                <div class="diag-actions-list">
                    <button type="button" onclick="location.reload()" class="diag-action-btn">
                        <span class="dashicons dashicons-update"></span>
                        <?php esc_html_e('Re-run Diagnostics', 'codrva-inkflow'); ?>
                    </button>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-settings')); ?>" class="diag-action-btn">
                        <span class="dashicons dashicons-admin-settings"></span>
                        <?php esc_html_e('Go to Settings', 'codrva-inkflow'); ?>
                    </a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-logs')); ?>" class="diag-action-btn">
                        <span class="dashicons dashicons-media-text"></span>
                        <?php esc_html_e('View Logs', 'codrva-inkflow'); ?>
                    </a>
                </div>
            </div>

            <!-- Environment Info -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-info-outline"></span><?php esc_html_e('Environment', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="env-info-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                <div class="status-list" id="env-info-content">
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('PHP Version', 'codrva-inkflow'); ?></span>
                        <span class="status-value"><?php echo esc_html(PHP_VERSION); ?></span>
                    </div>
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('WordPress', 'codrva-inkflow'); ?></span>
                        <span class="status-value"><?php echo esc_html(get_bloginfo('version')); ?></span>
                    </div>
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('Memory Limit', 'codrva-inkflow'); ?></span>
                        <span class="status-value"><?php echo esc_html(ini_get('memory_limit')); ?></span>
                    </div>
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('Max Execution', 'codrva-inkflow'); ?></span>
                        <span class="status-value"><?php echo esc_html(ini_get('max_execution_time')); ?>s</span>
                    </div>
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('OpenSSL', 'codrva-inkflow'); ?></span>
                        <span class="status-value"><?php echo function_exists('openssl_encrypt') ? esc_html__('Available', 'codrva-inkflow') : esc_html__('Missing', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('cURL', 'codrva-inkflow'); ?></span>
                        <span class="status-value"><?php echo function_exists('curl_version') ? esc_html__('Available', 'codrva-inkflow') : esc_html__('Missing', 'codrva-inkflow'); ?></span>
                    </div>
                </div>
            </div>

            <!-- Tips -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-lightbulb"></span><?php esc_html_e('Troubleshooting', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="troubleshoot-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                <div class="tips-list" id="troubleshoot-content">
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Check API keys are correct and not expired', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Ensure providers are both enabled and have keys', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Verify server can reach external APIs', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Check PHP memory and execution limits', 'codrva-inkflow'); ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/footer-card.php'; ?>
</div>