<?php
/**
 * Support Footer Card
 * Included at the bottom of all admin pages.
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<div style="margin-top: 30px;">
    <div class="codrva-inkflow-support-card" style="padding:20px 24px;background:linear-gradient(135deg,#f8f9fa 0%,#fff 100%);border:1px solid #e2e8f0;border-radius:12px;display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
        <span style="display:inline-flex;color:#b45309;" aria-hidden="true">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2v2"/><path d="M14 2v2"/><path d="M6 2v2"/><path d="M16 8a1 1 0 0 1 1 1v8a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V9a1 1 0 0 1 1-1h14a4 4 0 1 1 0 8h-1"/></svg>
        </span>
        <div style="flex:1;min-width:200px;">
            <p style="margin:0 0 4px;font-size:14px;font-weight:600;color:#1a202c;">
                <?php esc_html_e('Enjoying Codrva Inkflow?', 'codrva-inkflow'); ?>
            </p>
            <p style="margin:0 0 8px;font-size:13px;color:#718096;">
                <?php esc_html_e('Consider supporting its development. Every contribution keeps it free and actively maintained!', 'codrva-inkflow'); ?>
            </p>
            <p style="margin:0;font-size:13px;color:#718096;">
                <?php
                echo wp_kses_post(sprintf(
                    /* translators: %s: Developer name and link */
                    __('Designed and developed by %s', 'codrva-inkflow'),
                    '<a href="https://codrva.com" target="_blank" rel="noopener noreferrer" style="color:#26BA8A;text-decoration:none;font-weight:600;">Codrva Digital</a>'
                ));
                ?>
            </p>
        </div>
        <a href="https://ko-fi.com/codrva" target="_blank" rel="noopener noreferrer"
           style="display:inline-flex;align-items:center;gap:6px;padding:8px 18px;background:#FF5E5B;color:#fff;border-radius:8px;text-decoration:none;font-size:13px;font-weight:600;white-space:nowrap;">
            <?php esc_html_e('Support on Ko-fi', 'codrva-inkflow'); ?>
        </a>
    </div>
</div>
