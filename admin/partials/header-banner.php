<?php
/**
 * Ko-fi Donation Banner
 * Included after the main header on all admin pages.
 */
if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="codrva-inkflow-donation-banner" id="codrva-inkflow-donation-banner" style="display:flex;background:#fff;border-left:4px solid #FF5E5B;padding:16px 20px;border-radius:4px;box-shadow:0 1px 3px rgba(0,0,0,0.05);margin-bottom:24px;justify-content:space-between;align-items:center;">
    <div style="display:flex;align-items:center;gap:16px;">
        <span style="display:inline-flex;color:#b45309;" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2v2"/><path d="M14 2v2"/><path d="M6 2v2"/><path d="M16 8a1 1 0 0 1 1 1v8a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V9a1 1 0 0 1 1-1h14a4 4 0 1 1 0 8h-1"/></svg>
        </span>
        <div>
            <strong style="display:block;font-size:14px;color:#1a202c;margin-bottom:2px;"><?php esc_html_e('Love Codrva Inkflow?', 'codrva-inkflow'); ?></strong>
            <span style="font-size:13px;color:#718096;"><?php esc_html_e('Please consider supporting our continued development with a coffee.', 'codrva-inkflow'); ?></span>
        </div>
    </div>
    <div style="display:flex;align-items:center;gap:12px;">
        <a href="https://ko-fi.com/codrva" target="_blank" rel="noopener noreferrer" style="background:#FF5E5B;color:#fff;padding:6px 14px;border-radius:4px;text-decoration:none;font-weight:600;font-size:13px;">
            <?php esc_html_e('Support on Ko-fi', 'codrva-inkflow'); ?>
        </a>
        <button type="button" onclick="document.getElementById('codrva-inkflow-donation-banner').style.display='none';" style="background:none;border:none;color:#a0aec0;cursor:pointer;padding:4px;display:flex;align-items:center;justify-content:center;" aria-label="<?php esc_attr_e('Dismiss', 'codrva-inkflow'); ?>">
            <span class="dashicons dashicons-no-alt"></span>
        </button>
    </div>
</div>
