<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<?php
/**
 * Codrva Inkflow Manual Generator
 * 
 * @package CodrvaAIBlog
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Diagnostics containers for the view
$bfai_errors = array();
$bfai_notices = array();
$bfai_diagnostics = array();


// Permission check is handled by WordPress admin menu system
// Additional check for extra security
if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
    $message = 'You do not have sufficient permissions to access this page.';
    wp_die( esc_html( $message ) );
}

// Get detailed provider status from the centralized Settings Manager (defensive)
$configuredProviders = array();
$enabledProviders = array();
$activeProviders = array();
$providerDetails = array();

try {
    if (!class_exists('CodrvaInkflow_SettingsManager')) {
        throw new Exception('Settings manager is not loaded.');
    }
    $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
    if (!method_exists($settingsManager, 'getProviderStatusDetails')) {
        throw new Exception('Provider status method missing on settings manager.');
    }
    $providerDetails = $settingsManager->getProviderStatusDetails();

    foreach ($providerDetails as $key => $details) {
        $name = isset($details['name']) ? $details['name'] : $key;
        if (!empty($details['has_api_key'])) {
            $configuredProviders[] = $name;
        }
        if (!empty($details['is_enabled'])) {
            $enabledProviders[] = $name;
        }
        if (isset($details['status']) && $details['status'] === 'active') {
            $activeProviders[] = $name;
        }
    }
} catch (Throwable $e) {
    $bfai_errors[] = 'Provider detection failed: ' . $e->getMessage();
}

$providerStatus = array(
    'has_ai_providers'   => !empty($activeProviders),
    'ai_providers_count' => count($activeProviders),
    'ai_providers'       => $activeProviders,
    'configured'         => $configuredProviders,
    'enabled'            => $enabledProviders,
);

if (empty($activeProviders)) {
    $bfai_errors[] = 'No active AI providers are available. Please add an API key and enable at least one provider in Codrva Inkflow → Settings.';
}

// Expose detailed diagnostics for the view (and optional quick debug)
$bfai_diagnostics = array(
    'provider_details' => $providerDetails,
    'provider_status'  => $providerStatus,
);

// Debug flag — admin-only, read-only, no state change
if ( isset( $_GET['bfai_debug'] ) && '1' === sanitize_key( wp_unslash( $_GET['bfai_debug'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only debug flag
    $bfai_notices[] = 'Debug mode is ON for this page (bfai_debug=1).';
}

// Make sure the view gets the diagnostics arrays
if (!isset($bfai_errors)) { $bfai_errors = array(); }
if (!isset($bfai_notices)) { $bfai_notices = array(); }
if (!isset($bfai_diagnostics)) { $bfai_diagnostics = array(); }

// Load the view file
require_once __DIR__ . '/manual-generator-view.php';
