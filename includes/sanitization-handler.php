<?php
/**
 * Smart Sanitization Handler for Codrva AI Blog Generator
 * 
 * Note: This is a utility class for sanitization operations.
 * Nonce verification is handled by calling functions, not within these utility methods.
 * This is standard practice for WordPress sanitization helper classes.
 */

if (!defined('ABSPATH')) {
    exit;
}

class CodrvaInkflow_SanitizationHandler {
    
    /**
     * Sanitize $_POST data based on expected data type
     * 
     * @param string $key The POST key to sanitize
     * @param string $type The type of sanitization to apply
     * @param mixed $default Default value if key doesn't exist
     * @return mixed Sanitized value
     */
    public static function sanitizePostData($key, $type = 'text', $default = '') {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!isset($_POST[$key])) {
            return $default;
        }
        
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing
        $value = wp_unslash($_POST[$key]);
        
        switch ($type) {
            case 'text':
                return sanitize_text_field($value);
            case 'textarea':
                return sanitize_textarea_field($value);
            case 'email':
                return sanitize_email($value);
            case 'url':
                return esc_url_raw($value);
            case 'key':
                return sanitize_key($value);
            case 'int':
                return absint($value);
            case 'float':
                return floatval($value);
            case 'array':
                return is_array($value) ? map_deep( $value, 'sanitize_text_field' ) : array();
            case 'html':
                return wp_kses_post($value);
            default:
                return sanitize_text_field($value);
        }
    }
    
    /**
     * Sanitize $_GET data based on expected data type
     * 
     * @param string $key The GET key to sanitize
     * @param string $type The type of sanitization to apply
     * @param mixed $default Default value if key doesn't exist
     * @return mixed Sanitized value
     */
    public static function sanitizeGetData($key, $type = 'text', $default = '') {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!isset($_GET[$key])) {
            return $default;
        }
        
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended
        $value = wp_unslash($_GET[$key]);
        
        switch ($type) {
            case 'text':
                return sanitize_text_field($value);
            case 'email':
                return sanitize_email($value);
            case 'url':
                return esc_url_raw($value);
            case 'key':
                return sanitize_key($value);
            case 'int':
                return absint($value);
            case 'float':
                return floatval($value);
            case 'array':
                return is_array($value) ? map_deep( $value, 'sanitize_text_field' ) : array();
            default:
                return sanitize_text_field($value);
        }
    }
    
    /**
     * Sanitize $_SERVER data
     */
    public static function sanitizeServerData($key, $default = '') {
        if (!isset($_SERVER[$key])) {
            return $default;
        }
        
        return sanitize_text_field( wp_unslash( $_SERVER[$key] ) );
    }
    
    /**
     * Sanitize nonce for verification
     */
    public static function sanitizeNonce($nonce_value) {
        return sanitize_text_field(wp_unslash($nonce_value));
    }
    
    private static $allowed_tags = array(
        'h1' => array(),
        'h2' => array(),
        'h3' => array(),
        'h4' => array(),
        'h5' => array(),
        'h6' => array(),
        'p' => array(),
        'br' => array(),
        'strong' => array(),
        'b' => array(),
        'em' => array(),
        'i' => array(),
        'ul' => array(),
        'ol' => array(),
        'li' => array(),
        'blockquote' => array(),
        'a' => array(
            'href' => array(),
            'title' => array(),
            'target' => array(),
            'rel' => array()
        ),
        'div' => array(
            'class' => array()
        ),
        'span' => array(
            'class' => array()
        ),
        'code' => array(),
        'pre' => array()
    );
    
    public static function sanitizeGeneratedContent($content, $options = array()) {
        if (empty($content)) {
            return '';
        }
        
        $default_options = array(
            'preserve_structure' => true,
            'log_changes' => true,
            'fallback_to_wp_kses' => true
        );
        
        if (function_exists('wp_parse_args')) {
            $options = wp_parse_args($options, $default_options);
        } else {
            $options = array_merge($default_options, $options);
        }
        
        $original_content = $content;
        
        try {
            if ($options['preserve_structure']) {
                $content = self::preserveStructuralElements($content);
            }
            
            $content = self::applySanitization($content);
            $content = self::validateAllowedTags($content);
            
            if ($options['log_changes']) {
                self::logSanitizationChanges($original_content, $content);
            }
            
            return $content;
            
        } catch (Exception $e) {
            if ($options['fallback_to_wp_kses'] && function_exists('wp_kses_post')) {
                return wp_kses_post($original_content);
            }
            
            return $original_content;
        }
    }
    
    public static function preserveStructuralElements($content) {
        $content = preg_replace('/<p><p>(.*?)<\/p><\/p>/', '<p>$1</p>', $content);
        
        $content = preg_replace_callback(
            '/<(h[1-6])([^>]*)>(.*?)<\/\1>/i',
            function($matches) {
                $tag = strtolower($matches[1]);
                $text = trim($matches[3]);
                return "<{$tag}>" . $text . "</{$tag}>";
            },
            $content
        );
        
        return $content;
    }
    
    private static function applySanitization($content) {
        $content = preg_replace('/<script[^>]*>.*?<\/script>/is', '', $content);
        $content = preg_replace('/<style[^>]*>.*?<\/style>/is', '', $content);
        $content = preg_replace('/on\w+\s*=\s*["\'][^"\']*["\']/i', '', $content);
        
        if (function_exists('wpautop')) {
            $content = wpautop($content, false);
        }
        
        return $content;
    }
    
    public static function validateAllowedTags($content) {
        if (function_exists('wp_kses')) {
            return wp_kses($content, self::$allowed_tags);
        }
        
        return wp_strip_all_tags($content, '<h1><h2><h3><h4><h5><h6><p><br><strong><em><ul><ol><li><a><div><span>');
    }
    
    public static function logSanitizationChanges($before, $after) {
        if (strlen($before) !== strlen($after) || $before !== $after) {
            $changes = array(
                'timestamp' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
                'before_length' => strlen($before),
                'after_length' => strlen($after),
                'before_headings' => substr_count($before, '<h'),
                'after_headings' => substr_count($after, '<h'),
                'structure_preserved' => substr_count($after, '<h') >= substr_count($before, '<h') * 0.8
            );
            
            if (function_exists('error_log')) {
            }
        }
    }
    
    public static function getAllowedTags($content_type = 'post') {
        $tags = self::$allowed_tags;
        
        switch ($content_type) {
            case 'comment':
                unset($tags['h1'], $tags['h2'], $tags['h3'], $tags['h4'], $tags['h5'], $tags['h6']);
                unset($tags['div']);
                break;
                
            case 'excerpt':
                $tags = array(
                    'p' => array(),
                    'br' => array(),
                    'strong' => array(),
                    'em' => array()
                );
                break;
        }
        
        return $tags;
    }
    
    public static function needsSanitization($content) {
        $dangerous_patterns = array(
            '/<script[^>]*>/i',
            '/<iframe[^>]*>/i',
            '/on\w+\s*=/i',
            '/javascript:/i',
            '/vbscript:/i'
        );
        
        foreach ($dangerous_patterns as $pattern) {
            if (preg_match($pattern, $content)) {
                return true;
            }
        }
        
        return false;
    }
}