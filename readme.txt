=== Codrva Inkflow - AI Content Generator ===
Contributors: codrva
Tags: ai, seo, content, blog, automation
Requires at least: 5.9
Tested up to: 7.0
Requires PHP: 8.0
Stable tag: 2.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A powerful free WordPress plugin to auto-generate fully SEO-optimized blog posts using AI.

== Description ==

Codrva Inkflow is a powerful free WordPress plugin to auto-generate fully SEO-optimized blog posts using AI — featuring three modes (Manual, Feed, Auto), multilingual support, LSI keyword injection, internal linking, Gutenberg block, frontend form, and a professional-grade prompt builder.

= Features =

**Core Functionality**

* Manual Blog Generation - Admin input or CSV-based content creation with preview functionality
* Feed-Based Drafting - Automated RSS feed processing and content rewriting
* Auto-Posting - Fully scheduled post generation via WordPress cron jobs
* Multi-AI Support - Integration with OpenAI, Gemini, and Claude
* Word Count Control - Configurable content length parameters (100-10,000 words)
* Multi-Language Support - Content generation in 10+ languages
* Internal Linking - Intelligent automatic linking to existing content
* LSI Keyword Injection - Semantic keyword optimization for SEO
* Prompt Provider - Advanced prompt building and template system
* AI Rewriter - Content optimization and rewriting capabilities
* Blog Format Templates - Pre-defined content structure templates (Article, How-To, Listicle, Review, News, Tutorial)
* Frontend Request Form - Public-facing form (via shortcode) that lets visitors submit content requests, saved as Pending Review posts for editorial approval
* Gutenberg Block - Native block editor integration to generate content directly inside the editor

**Security & Performance**

* AES-256 Encryption - API keys and sensitive data are encrypted at rest
* Input Sanitization - All user inputs validated and sanitized
* CSRF Protection - Nonce validation on all forms and AJAX requests
* SQL Injection Prevention - Prepared statements for all database queries
* XSS Protection - Output escaping on all rendered data
* Optimized Performance - Asynchronous processing, caching, and database optimization
* Comprehensive Logging - Detailed activity tracking, error monitoring, and debugging
* Error Recovery - Robust error handling with fallback mechanisms

= Usage Modes =

**1. Manual Mode** - Perfect for hands-on content creation with full editorial control.
Navigate to Codrva Inkflow > Manual Generator, fill in your content parameters (title, keywords, tone, format), click "Generate Content", review, and publish.

**2. Feed Mode** - Automate content creation by monitoring RSS feeds.
Add RSS feed URLs, configure checking frequency, and the system automatically processes new feed items into draft posts for your review.

**3. Auto Mode** - Fully automated content generation and publishing.
Configure keyword pools, set publishing schedules and limits, enable auto-posting, and the system generates and publishes content automatically.
Warning: Full automation requires supervision. To maintain site quality and avoid search engine penalties, we strongly recommend reviewing auto-generated drafts and prioritizing quality over sheer quantity.

= API Cost Estimation (Bring Your Own Key) =

Codrva Inkflow is 100% free to use. You simply plug in your own API keys. You pay direct wholesale costs to the AI providers, which typically run fractions of a penny per article:
* OpenAI (GPT-3.5-Turbo) - ~$0.001 - $0.003 per 1000 words
* Google Gemini Pro - Extremely low cost or often free on the basic tier.
* Anthropic Claude (Haiku) - ~$0.001 per 1000 words

= Advanced Features =

**SEO Optimization**

* LSI Keywords - Automatic semantic keyword injection
* Internal Linking - Smart linking to existing content
* Meta Descriptions - Auto-generated SEO descriptions
* Schema Markup - Structured data support (FAQ schema)
* Heading Structure - Proper H1-H6 hierarchy

**Monitoring & Analytics**

* Content generation queue status
* API usage and cost tracking
* Feed source monitoring
* Provider performance metrics
* Detailed activity logs

== External Services ==

This plugin connects to third-party AI services to generate content. No data is sent to any external service without your explicit action (clicking "Generate Content" or similar). API keys are stored securely with AES-256 encryption.

**OpenAI API**

Used for text content generation via GPT models (GPT-3.5-turbo, GPT-4, etc.).

* What data is sent: Your content prompts, keywords, tone, format, and word count parameters. No personal user data is transmitted.
* When it is sent: Only when you click "Generate Content" and have OpenAI selected as your active provider.
* Service URL: https://api.openai.com
* Privacy Policy: https://openai.com/privacy/
* Terms of Service: https://openai.com/terms/

**Google Gemini API**

Used for text content generation via Gemini models.

* What data is sent: Your content prompts, keywords, tone, format, and word count parameters. No personal user data is transmitted.
* When it is sent: Only when you click "Generate Content" and have Gemini selected as your active provider.
* Service URL: https://generativelanguage.googleapis.com
* Privacy Policy: https://policies.google.com/privacy
* Terms of Service: https://policies.google.com/terms

**Anthropic Claude API**

Used for text content generation via Claude models.

* What data is sent: Your content prompts, keywords, tone, format, and word count parameters. No personal user data is transmitted.
* When it is sent: Only when you click "Generate Content" and have Claude selected as your active provider.
* Service URL: https://api.anthropic.com
* Privacy Policy: https://www.anthropic.com/privacy
* Terms of Service: https://www.anthropic.com/terms

**Stability AI API (Image Generation - Optional)**

Used for AI image generation when the Stability AI provider is configured and enabled.

* What data is sent: Image generation prompts derived from your post content. No personal user data is transmitted.
* When it is sent: Only when image generation is enabled and you generate content with Stability AI configured.
* Service URL: https://api.stability.ai
* Privacy Policy: https://stability.ai/privacy-policy
* Terms of Service: https://stability.ai/terms-of-service

**Midjourney API (Image Generation - Optional)**

Used for AI image generation when the Midjourney provider is configured and enabled.

* What data is sent: Image generation prompts derived from your post content. No personal user data is transmitted.
* When it is sent: Only when image generation is enabled and you generate content with Midjourney configured.
* Service URL: https://api.midjourney.com
* Privacy Policy: https://www.midjourney.com/privacy-policy
* Terms of Service: https://www.midjourney.com/terms-of-service

**Leonardo AI API (Image Generation - Optional)**

Used for AI image generation when the Leonardo AI provider is configured and enabled.

* What data is sent: Image generation prompts derived from your post content. No personal user data is transmitted.
* When it is sent: Only when image generation is enabled and you generate content with Leonardo AI configured.
* Service URL: https://cloud.leonardo.ai
* Privacy Policy: https://leonardo.ai/privacy-policy
* Terms of Service: https://leonardo.ai/terms-of-service

**TextRazor API (LSI Keywords - Optional)**

Used for enhanced semantic keyword extraction when selected as the LSI provider.

* What data is sent: A portion of your generated content text (up to 5,000 characters). No personal user data is transmitted.
* When it is sent: Only when TextRazor is selected as the LSI provider and a valid API key is configured.
* Service URL: https://api.textrazor.com
* Privacy Policy: https://www.textrazor.com/privacy
* Terms of Service: https://www.textrazor.com/terms

**RSS Feed Fetching**

The Feed Generator mode fetches publicly available RSS/Atom feeds from URLs you provide. The plugin uses the WordPress HTTP API (wp_remote_get) to retrieve feed content. No user data is transmitted - only a standard HTTP request is made to the feed URL you configure.

You can disable any provider at any time in plugin settings. All external API calls are logged for transparency and debugging.

== Installation ==

1. Upload the `codrva-inkflow` folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Navigate to Codrva Inkflow > Settings and configure your AI provider API keys
4. Start generating content!

= AI Provider Setup =

1. OpenAI - Get your API key from https://platform.openai.com/. Supports GPT-3.5-turbo, GPT-4, GPT-4-turbo.
2. Google Gemini - Get your API key from https://makersuite.google.com/. Supports Gemini Pro.
3. Anthropic Claude - Get your API key from https://console.anthropic.com/. Supports Claude 3 Sonnet, Opus, Haiku.

== Frequently Asked Questions ==

= What AI providers are supported? =

Codrva Inkflow supports OpenAI (GPT-3.5, GPT-4), Google Gemini, and Anthropic Claude. You can configure one or more providers and the plugin will use them based on priority settings.

= Do I need API keys to use this plugin? =

Yes. You need at least one API key from a supported AI provider. The plugin does not include any AI functionality itself - it acts as an interface to external AI services.

= Is my API key secure? =

Yes. All API keys are encrypted using AES-256-CBC encryption before being stored in the WordPress database. Keys are only decrypted when making API calls.

= Does this plugin work with the block editor (Gutenberg)? =

Yes. Codrva Inkflow includes a native Gutenberg block that generates content directly inside the editor (for logged-in users who can edit posts), plus a shortcode [codrva_inkflow_form] that places a public request form. Submitted requests are stored as Pending Review posts for an editor to approve — public submissions never trigger automatic (paid) generation.

= Can I generate content in multiple languages? =

Yes. Codrva Inkflow supports content generation in 10+ languages including English, Spanish, French, German, Italian, Portuguese, Dutch, Russian, Japanese, and Chinese.

= What content formats are supported? =

The plugin supports Article, How-To, Listicle, Review, News, and Tutorial formats with configurable word count (100-10,000 words).

= Is the generated content unique? =

AI-generated content is unique each time. The plugin also includes duplicate detection for feed mode and content rewriting capabilities.

= What about image generation? =

The plugin supports optional AI image generation via Stability AI, Midjourney, and Leonardo AI. Configure your preferred provider in Settings > Image Providers.

== Screenshots ==

1. Manual content generator with keyword, tone, and format options
2. Settings page with AI provider configuration
3. Feed-based content generation management
4. Auto-posting configuration and scheduling
5. Activity logs and diagnostics dashboard
6. Security settings: frontend form access control and public submission options

== Changelog ==

= 2.0.2 =
* Fixed: Feed posts now honor the "Generated Post Status" setting (e.g. Publish Immediately) instead of always saving as draft.
* Fixed: Feed posts generated during scheduled (cron) runs are now assigned a valid author instead of having no author.
* Fixed: Posts set to "Publish" are no longer silently downgraded to draft during scheduled (cron) runs.
* Fixed: Feed "Check Frequency" setting now actually reschedules the background check (including a new 15-minute interval) instead of being ignored.
* Fixed: Bulk CSV upload now generates the posts immediately instead of queuing them to a processor that never ran (up to 25 rows per upload).
* Fixed: LSI / semantic keyword enrichment now inserts keywords without breaking the article's HTML, and is enabled again.
* Fixed: Auto-posting no longer silently skips the whole day when WP-Cron fires a few minutes late on low-traffic sites; a scheduled time now posts as soon as its slot has arrived (catch-up), still capped by the daily post limit.

= 2.0.1 =
* Refreshed all admin icons with a clean, modern line-icon style and replaced the emoji in the support banners with a proper icon. Visual-only.

= 2.0.0 =
* Redesigned admin interface: a calmer, more compact, and consistent UI across all pages (Dashboard, Settings, Manual, Feeds, Auto, Diagnostics, Logs). Flatter cards, a refined header, subtle badges, compact buttons and forms, denser layouts (less scrolling). Visual-only update — no change to functionality, settings, or data.

= 1.2.0 =
* New: Manual Generator can now let you choose exactly which sections get inline images. Select "Let me choose which sections get images" for placement, generate the article, then tick the headings you want and generate images for just those sections.

= 1.1.0 =
* Auto Posting now fully honors its configuration: it generates featured and inline images (per the toggles, count, and image-style pool), varies word length and language from their pools, and applies your configured tags.
* Frontend form now enforces the "Max Requests per Hour" rate limit and the "Allowed User Roles" restriction from Settings > Security.
* AI API calls now honor the "Request Timeout" setting.
* Removed settings controls that had no effect (CAPTCHA, admin-approval toggle, max concurrent requests, content compression, keyword density target, meta description length, and the API/user-action log toggles) so the UI only shows options that actually work.

= 1.0.9 =
* Improved image generation options: the selected Image Style is now applied to every image prompt (including feed featured images); added an Image Quality control (auto/low/medium/high); featured/thumbnail images are now generated in landscape for better headers while inline images keep their configured size.

= 1.0.8 =
* Fixed: AI image generation was failing on current OpenAI API keys. The plugin now uses OpenAI's current image models (gpt-image-1) instead of the retired DALL-E models, and no longer sends parameters OpenAI rejects (response_format, style). Existing DALL-E selections are migrated automatically.
* Fixed: Image saving could fatally error during feed/auto/scheduled generation because WordPress media functions were not loaded in those contexts. The required dependencies are now loaded before image processing.
* Both featured (thumbnail) and inline images now generate and embed correctly, including for feed-based posts.
* Settings: image model/size choices updated to the gpt-image options.

= 1.0.7 =
* UI: Refined the admin interface with calmer, less oversized typography (smaller headings, lighter weights, tidier spacing). No functional changes.

= 1.0.6 =
* Fixed: Feed settings appeared to save ("saved successfully") but reverted after refresh. The save now writes to the same option the form and the feed engine read, so settings persist correctly.
* Fixed: Auto-posting engine read its settings from a separate option that the save never updated, so it ran on stale/default values. The save now keeps that option in sync.
* Improved: Feed image generation now honors your saved image settings — the featured-image toggle, image style, preferred provider, and inline-image count (inline images are now generated for feed posts when enabled).

= 1.0.5 =
* Fixed: admin pages' JavaScript did not initialize after the plugin rename, which broke the Settings tabs and prevented API keys/settings from saving. All admin pages now initialize correctly.
* Updated AI model choices for OpenAI, Google Gemini, and Anthropic Claude (added current models, removed retired ones) and refreshed the default model for each provider.
* Settings: AI provider configuration is now shown in a responsive two-column layout.

= 1.0.4 =
* Updated the plugin display name to "Codrva Inkflow - AI Content Generator" for clarity

= 1.0.3 =
* Security: Added nonce (CSRF) verification to the diagnostics AJAX handler
* Frontend request form is now fully functional via the [codrva_inkflow_form] shortcode (submits content requests as Pending Review posts; includes honeypot and per-IP rate limiting; public submissions are opt-in)
* Gutenberg "Content Generator" block now works, generating content directly in the editor for users who can edit posts
* Added "Allow logged-out visitors to submit requests" option under Settings > Security
* Improved and simplified AI image-generation prompt logic (single shared style map)
* Featured/thumbnail image now renders the post title as a clean cover headline
* New "Inline Image Placement" option (after each heading, after the first few headings, or evenly) to control where in-between images are inserted
* Tested up to WordPress 7.0
* Removed development artifacts accidentally included in the package

= 1.0.1 =
* Renamed plugin to Codrva Inkflow to comply with WordPress.org trademark guidelines
* Added comprehensive external services documentation
* Improved input sanitization across all form handlers
* Fixed PHP syntax error in diagnostics page
* Scoped set_time_limit() to specific function only

= 1.0.0 =
* Initial release
* Manual, Feed, and Auto content generation modes
* Multi-AI provider support (OpenAI, Gemini, Claude)
* SEO optimization features (LSI keywords, internal linking, meta descriptions)
* Comprehensive admin interface
* Frontend form via shortcode and Gutenberg block
* Security features (AES-256 encryption, input sanitization, CSRF protection)
* Performance optimizations (caching, asynchronous processing)
* Comprehensive logging and diagnostics

== Upgrade Notice ==

= 2.0.2 =
Feed posts now respect the Publish Immediately setting and get a valid author on scheduled runs.

= 2.0.1 =
Modernized admin icons and removed emoji from the support banners. Visual-only.

= 2.0.0 =
Redesigned, cleaner and more compact admin interface. Visual-only — no functional changes.

= 1.2.0 =
New: choose exactly which article sections get inline images in the Manual Generator.

= 1.1.0 =
Auto Posting now generates images and honors its pools/tags; frontend rate limit and user-role restriction now enforced; request timeout applied; non-functional settings removed.

= 1.0.9 =
Better image options: style applied to all prompts, image quality control, and landscape featured images.

= 1.0.8 =
Important fix: AI image generation now works with current OpenAI keys (gpt-image models) and no longer fatals during feed/auto generation. Recommended for anyone using images.

= 1.0.7 =
Visual refinement of the admin UI (calmer typography). No functional changes.

= 1.0.6 =
Fixes feed settings not persisting after save, auto-posting using stale settings, and feed image generation now respecting your image options. Recommended.

= 1.0.5 =
Important fix: restores the Settings tabs and saving of API keys/settings (broken since the rename). Also refreshes AI model choices. Recommended for all users.

= 1.0.4 =
Display name updated to "Codrva Inkflow - AI Content Generator". No functional changes.

= 1.0.3 =
Security fix (diagnostics nonce), working frontend request form and Gutenberg block, improved image prompts (title on thumbnail, inline placement control). Recommended update.

= 1.0.1 =
Plugin renamed to Codrva Inkflow. Please update your bookmarks. All functionality remains the same.
