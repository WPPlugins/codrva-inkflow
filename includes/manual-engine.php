<?php
/**
 * Codrva AI Blog Generator Manual Content Generation Engine
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Manual Content Generation Engine
 */
class CodrvaInkflow_ManualEngine {
    
    private $promptBuilder;
    private $aiHandler;
    private $imageGenerator;
    private $lsiEngine;
    private $internalLinker;
    private $wordCountValidator;
    private $faqGenerator;
    
    public function __construct() {
        $this->promptBuilder = new CodrvaInkflow_PromptBuilder();
        $this->aiHandler = new CodrvaInkflow_Handler();
        $this->imageGenerator = new CodrvaInkflow_ImageGenerator();
        $this->lsiEngine = new CodrvaInkflow_LSIEngine();
        $this->internalLinker = new CodrvaInkflow_InternalLinker();
        $this->wordCountValidator = new CodrvaInkflow_WordCountValidator();
        $this->faqGenerator = new CodrvaInkflow_FAQGenerator();
    }
    
    /**
     * Generate content from manual input (Enhanced with Word Count Validation)
     */
    public function generateContent(CodrvaInkflow_ContentRequest $contentRequest) {
        try {
            // Log generation start
            CodrvaInkflow_Logger::info('Manual content generation started', array(
                'title' => $contentRequest->title,
                'word_length' => $contentRequest->wordLength,
                'format' => $contentRequest->format
            ));
            
            $startTime = microtime(true);
            
            // Use the toArray() method to pass a clean array to other methods
            // The ContentRequest constructor already handles secondary_keywords parsing
            $requestArray = $contentRequest->toArray();

            // Extract LSI keywords
            $lsiKeywords = $this->extractLSIKeywords($requestArray);
            $requestArray['lsi_keywords'] = $lsiKeywords;
            
            // Get word count range from the content request
            $targetRange = $contentRequest->getWordCountRange();
            
            // Add the specific target word count to the request array for the prompt
            $requestArray['word_count'] = $targetRange['target'];
            
            // Generate content with word count validation
            $contentResult = $this->generateContentWithValidation($requestArray, $targetRange);
            if (class_exists('WP_Error') && is_a($contentResult, 'WP_Error')) {
                return $contentResult;
            }

            // Defensive check to prevent fatal errors if the generation returns an unexpected type.
            if (!is_array($contentResult) || !isset($contentResult['content'])) {
                CodrvaInkflow_Logger::error('Content generation returned an invalid data structure.', [
                    'return_type' => gettype($contentResult),
                    'return_value' => is_object($contentResult) ? get_class($contentResult) : $contentResult
                ]);
                return new WP_Error('invalid_content_result', 'AI content generation returned an unexpected data structure.');
            }
            
            // Process and enhance content
            $processedContent = $this->processGeneratedContent($contentResult['content'], $requestArray);
            if (is_wp_error($processedContent)) {
                // Propagate error if processing fails validation
                return $processedContent;
            }

            // Defensive check to prevent fatal errors if a sub-process returns an unexpected type.
            if (!is_array($processedContent) || !isset($processedContent['content'])) {
                CodrvaInkflow_Logger::error('Content processing returned an invalid data structure.', [
                    'return_type' => gettype($processedContent),
                    'return_value' => is_object($processedContent) ? get_class($processedContent) : $processedContent
                ]);
                return new WP_Error('invalid_processed_content', 'An internal error occurred during content processing.');
            }
            
            // Generate and integrate FAQ section if requested
            $faqResult = $this->generateAndIntegrateFAQs($processedContent['content'], $requestArray);
            if (is_array($faqResult) && !is_wp_error($faqResult)) {
                $processedContent['content'] = $faqResult['content'];
                $processedContent['faq_section'] = $faqResult['faq_section'];
                $processedContent['faq_count'] = $faqResult['faq_count'];
            } else {
                // Handle FAQ generation error gracefully
                CodrvaInkflow_Logger::warning('FAQ generation failed', array(
                    'error' => is_wp_error($faqResult) ? $faqResult->get_error_message() : 'Unknown FAQ error',
                    'request' => $requestArray
                ));

                $processedContent['faq_section'] = '';
                $processedContent['faq_count'] = 0;
            }
            
            // Create content response
            $response = new CodrvaInkflow_ContentResponse(array(
                'title' => $requestArray['title'],
                'content' => $processedContent['content'],
                'headings' => $processedContent['headings'],
                'keywords' => array_merge(array($requestArray['primary_keyword']), $requestArray['secondary_keywords'], $lsiKeywords),
                'internal_links' => $processedContent['internal_links'],
                'meta_description' => $processedContent['meta_description'],
                'tags' => $this->generateTags($requestArray, $processedContent['content']), 
                'provider' => $contentResult['provider_used'],
                'tokens_used' => $contentResult['tokens_used'],
                'cost' => $this->calculateCost($contentResult),
                'word_count_validation' => $contentResult['word_count_validation'] ?? array(),
                // **CRITICAL FIX**: Pass image generation options through to the response object
                // This ensures they are available when createPost is called later.
                'generate_featured_image' => $contentRequest->generateFeaturedImage,
                'generate_inline_images' => $contentRequest->generateInlineImages,
                'image_style' => $contentRequest->imageStyle,
                'image_provider' => $contentRequest->imageProvider,
                'image_count' => $contentRequest->imageCount,
                'image_placement' => $contentRequest->imagePlacement,
                'format' => $contentRequest->format
            ));
            
            $endTime = microtime(true);
            
            // Log successful generation
            CodrvaInkflow_Logger::info('Manual content generation completed', array(
                'title' => $requestArray['title'],
                'word_count' => $response->wordCount,
                'target_range' => $targetRange,
                'validation_attempts' => $contentResult['validation_attempts'] ?? 1,
                'provider' => $response->provider,
                'generation_time' => $endTime - $startTime
            ));
            
            if (empty(trim($response->content))) {
                return new WP_Error('empty_content_after_processing', 'Content became empty after processing steps.');
            }

            return $response;
            
        } catch (Exception $e) {
            CodrvaInkflow_Logger::error('Manual content generation exception', array(
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'title' => $contentRequest->title ?? 'Unknown',
                'word_length' => $contentRequest->wordLength ?? 'Unknown',
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ));
            
            return new WP_Error('generation_exception', 'Content generation failed: ' . $e->getMessage());
        } catch (Error $e) {
            // Handle PHP fatal errors
            CodrvaInkflow_Logger::error('Manual content generation fatal error', array(
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'title' => $contentRequest->title ?? 'Unknown',
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ));
            
            return new WP_Error('generation_fatal_error', 'A fatal error occurred during content generation: ' . $e->getMessage());
        }
    }
    
    /**
     * Generate content with word count validation and retry logic
     */
    private function generateContentWithValidation($request, $targetRange) {
        $maxRetries = 2;
        $validationHistory = array();
        $originalPrompt = $this->promptBuilder->buildPrompt($request);
        
        // Debug: Log the prompt being sent to AI
        CodrvaInkflow_Logger::info('AI Prompt being sent', array(
            'prompt_length' => strlen($originalPrompt),
            'prompt_preview' => substr($originalPrompt, -500) // Last 500 chars to see formatting requirements
        ));
        
        for ($attempt = 0; $attempt <= $maxRetries; $attempt++) { 
            $currentPrompt = ($attempt > 0) ? $this->wordCountValidator->adjustPromptForWordCount($originalPrompt, $targetRange, $validation['actual_count'] ?? 0, $attempt) : $originalPrompt;

            // **FIX**: Safeguard against runaway token usage by capping prompt size.
            // This prevents a bug in prompt adjustment from causing massive API bills.
            $promptSafetyCap = 25000; // Approx 5k-6k tokens, a very generous cap.
            if (strlen($currentPrompt) > $promptSafetyCap) {
                CodrvaInkflow_Logger::error('Prompt size exceeded safety cap. Aborting generation.', [
                    'prompt_length' => strlen($currentPrompt),
                    'attempt' => $attempt
                ]);
                return new WP_Error('prompt_too_large', 'The generated prompt exceeded the safety limit, indicating a potential issue. Generation has been stopped to prevent excessive API usage.');
            }

            $aiResponse = $this->aiHandler->generateContent($currentPrompt, [
                'word_count' => $targetRange['target'],
                'min_words' => $targetRange['min'],
                'max_words' => $targetRange['max'],
            ]);

            if (class_exists('WP_Error') && is_a($aiResponse, 'WP_Error')) {
                CodrvaInkflow_Logger::error('Content generation failed', array(
                    'attempt' => $attempt + 1,
                    'error' => $aiResponse->get_error_message(),
                    'request' => $request
                ));
                if ($attempt >= $maxRetries) {
                    return $aiResponse;
                }
                continue;
            }

            // Defensive check for AI Handler response format
            if (!is_array($aiResponse) || !isset($aiResponse['content'])) {
                CodrvaInkflow_Logger::error('AI provider returned an invalid response format.', [
                    'attempt' => $attempt + 1,
                    'response_type' => gettype($aiResponse),
                    'response_value' => is_object($aiResponse) ? get_class($aiResponse) : $aiResponse
                ]);
                // Retry if not the last attempt
                if ($attempt < $maxRetries) continue; 
                return new WP_Error('invalid_ai_response', 'AI provider returned an invalid response format after maximum retries.');
            }

            // NEW: Check for empty content from the provider
            if (empty(trim($aiResponse['content'] ?? ''))) {
                CodrvaInkflow_Logger::warning('AI provider returned empty content. Retrying.', [
                    'attempt' => $attempt + 1,
                    'request_title' => $request['title'] ?? 'N/A'
                ]);
                if ($attempt >= $maxRetries) {
                    return new WP_Error('empty_content', 'AI provider returned empty content after maximum retries.');
                }
                // Add a small delay before retrying
                sleep(1); 
                continue; // Force a retry
            }

            $validation = $this->wordCountValidator->validateWordCount($aiResponse['content'] ?? '', $targetRange);
            $validationHistory[] = $validation;

            CodrvaInkflow_Logger::info('Word count validation completed', array(
                'attempt' => $attempt + 1,
                'validation_result' => $validation
            ));
            
            if ($validation['valid']) {
                return array_merge($aiResponse, [
                    'word_count_validation' => $validation,
                    'validation_attempts' => $attempt + 1,
                    'validation_history' => $validationHistory
                ]);
            }
            
            // If last attempt, log a warning but return the content anyway
            if ($attempt >= $maxRetries) {
                CodrvaInkflow_Logger::warning('Word count validation failed after max retries. Using last generated content.', array(
                    'validation_history' => $validationHistory
                ));
                return array_merge($aiResponse, [
                    'word_count_validation' => $validation,
                    'validation_attempts' => $attempt + 1,
                    'validation_history' => $validationHistory
                ]);
            }
        }
        
        // This should not be reached, but just in case
        return new WP_Error('word_count_validation_failed', 'Failed to generate content with acceptable word count after maximum retries');
    }
    
    /**
     * Generate and integrate FAQ section into content (Enhanced version)
     */
    private function generateAndIntegrateFAQs($content, $request) {
        try {
            // Create content request object to use new methods
            $contentRequest = new CodrvaInkflow_ContentRequest($request);
            $faqRequirements = $contentRequest->getFAQRequirements();
            
            if (!$faqRequirements['enabled'] || $faqRequirements['count'] === 0) {
                return array(
                    'content' => $content,
                    'faq_section' => '',
                    'faq_count' => 0
                );
            }

            $faqCollection = $this->faqGenerator->generateFAQs(
                $faqRequirements['topic'], 
                $faqRequirements['primary_keyword'], 
                $faqRequirements['count'],
                array(
                    'tone' => $faqRequirements['tone'],
                    'include_keywords' => $faqRequirements['secondary_keywords']
                )
            );

            if ($faqCollection && !is_wp_error($faqCollection) && $faqCollection->getCount() > 0) {
                $faqHtml = $this->faqGenerator->formatFAQSection($faqCollection);
                $contentWithFaq = $this->faqGenerator->integrateFAQIntoContent($content, $faqHtml);
                return array(
                    'content' => $contentWithFaq,
                    'faq_section' => $faqHtml,
                    'faq_count' => $faqCollection->getCount()
                );
            }

            // If FAQ generation fails or returns empty, return original content
            return new WP_Error('faq_generation_failed', 'Failed to generate FAQ section.');
            
        } catch (Exception $e) {
            CodrvaInkflow_Logger::error('FAQ integration exception', array(
                'error' => $e->getMessage(),
                'topic' => $request['title'] ?? 'Unknown'
            ));
            
            return new WP_Error('faq_exception', $e->getMessage());
        }
    }
    
    /**
     * Process CSV file for bulk generation
     */
    public function processCSV($filePath) {
        if (!file_exists($filePath)) {
            return class_exists('WP_Error') ? new WP_Error('file_not_found', __('CSV file not found', 'codrva-inkflow')) : false;
        }
        
        $results = array(
            'total' => 0,
            'successful' => 0,
            'failed' => 0,
            'errors' => array()
        );
        
        // Use WordPress filesystem for file operations
        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once(ABSPATH . '/wp-admin/includes/file.php');
            WP_Filesystem();
        }
        
        $csvContent = $wp_filesystem->get_contents($filePath);
        if (!$csvContent) {
            return class_exists('WP_Error') ? new WP_Error('file_read_error', __('Cannot read CSV file', 'codrva-inkflow')) : false;
        }
        
        $lines = explode("\n", $csvContent);
        if (empty($lines)) {
            return class_exists('WP_Error') ? new WP_Error('invalid_csv', __('Invalid CSV format', 'codrva-inkflow')) : false;
        }
        
        // Read header row
        $headers = str_getcsv($lines[0]);
        if (!$headers) {
            return class_exists('WP_Error') ? new WP_Error('invalid_csv', __('Invalid CSV format', 'codrva-inkflow')) : false;
        }
        
        // Validate headers
        $requiredHeaders = array('title', 'primary_keyword');
        $missingHeaders = array_diff($requiredHeaders, $headers);
        if (!empty($missingHeaders)) {
            return new WP_Error('missing_headers', sprintf(
                /* translators: %s: list of missing headers */
                __('Missing required CSV headers: %s', 'codrva-inkflow'),
                implode(', ', $missingHeaders)
            ));
        }
        
        // Process each row
        $rowNumber = 1;
        for ($i = 1; $i < count($lines); $i++) {
            $rowNumber++;
            $row = str_getcsv($lines[$i]);
            
            if (empty(array_filter($row))) {
                continue; // Skip empty rows
            }
            
            // Cap rows per upload to avoid request timeouts during synchronous generation.
            if (($results['successful'] + $results['failed']) >= 25) {
                $results['errors'][] = __('Only the first 25 rows were processed in this upload to avoid timeouts. Please re-upload the remaining rows in a smaller batch.', 'codrva-inkflow');
                break;
            }

            $results['total']++;

            // Map row data to request format
            $request = $this->mapCSVRowToRequest($headers, $row);

            if (is_wp_error($request)) {
                $results['failed']++;
                $results['errors'][] = sprintf(
                    /* translators: 1: row number, 2: error message */
                    __('Row %1$d: %2$s', 'codrva-inkflow'),
                    $rowNumber,
                    $request->get_error_message()
                );
                continue;
            }

            // Generate the post synchronously. (The background queue processor is not active, so
            // queuing would leave rows stuck as "pending" forever — generate here instead.)
            if (function_exists('set_time_limit')) {
                set_time_limit(120); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- per-row AI generation
            }

            $validationErrors = method_exists($request, 'validate') ? $request->validate() : array();
            if (!empty($validationErrors)) {
                $results['failed']++;
                $results['errors'][] = sprintf(__('Row %1$d: %2$s', 'codrva-inkflow'), $rowNumber, implode(' ', $validationErrors));
                continue;
            }

            $contentResponse = $this->generateContent($request);
            if (is_wp_error($contentResponse)) {
                $results['failed']++;
                $results['errors'][] = sprintf(__('Row %1$d: %2$s', 'codrva-inkflow'), $rowNumber, $contentResponse->get_error_message());
                continue;
            }

            $postId = $this->createPost($contentResponse, array('post_status' => 'draft', 'author_id' => get_current_user_id()));
            if (is_wp_error($postId) || !$postId) {
                $results['failed']++;
                $msg = is_wp_error($postId) ? $postId->get_error_message() : __('Failed to create post', 'codrva-inkflow');
                $results['errors'][] = sprintf(__('Row %1$d: %2$s', 'codrva-inkflow'), $rowNumber, $msg);
                continue;
            }

            $results['successful']++;
        }
        
        // CSV processing completed
        
        // Log CSV processing results
        CodrvaInkflow_Logger::info('CSV processing completed', $results);
        
        return $results;
    }
    
    /**
     * Create WordPress post from generated content
     */
    public function createPost($contentResponse, $options = array()) {
        try {
            // Comprehensive validation before creating the post
            if (!is_object($contentResponse)) {
                CodrvaInkflow_Logger::error('Post creation aborted: Invalid content response object.', ['type' => gettype($contentResponse)]);
                return new WP_Error('invalid_content_response', 'Invalid content response object provided.');
            }
            
            if (!property_exists($contentResponse, 'content') || empty(trim($contentResponse->content))) {
                $title = property_exists($contentResponse, 'title') ? $contentResponse->title : 'Unknown Title';
                CodrvaInkflow_Logger::error('Post creation aborted: Content was empty.', ['title' => $title]);
                return new WP_Error('empty_content_for_post', 'Cannot create a post with empty content.');
            }
            
            if (!property_exists($contentResponse, 'title') || empty(trim($contentResponse->title))) {
                CodrvaInkflow_Logger::error('Post creation aborted: Title was empty.');
                return new WP_Error('empty_title_for_post', 'Cannot create a post with empty title.');
            }

            // Prepare post data with comprehensive meta information
            $postData = array(
                'post_title' => sanitize_text_field($contentResponse->title),
                'post_content' => wp_kses_post($contentResponse->content),
                'post_status' => $options['post_status'] ?? 'draft',
                'post_type' => $options['post_type'] ?? 'post',
                'post_author' => $options['author_id'] ?? get_current_user_id(),
                'meta_input' => array(
                    '_codrva_inkflow_generated' => '1',
                    '_codrva_inkflow_source' => sanitize_key($options['source'] ?? 'manual'),
                    '_codrva_inkflow_reviewed' => '0',
                    '_codrva_inkflow_provider' => $contentResponse->provider ?? 'unknown',
                    '_codrva_inkflow_tokens_used' => $contentResponse->tokensUsed ?? 0,
                    '_codrva_inkflow_generation_cost' => $contentResponse->cost ?? 0,
                    '_codrva_inkflow_word_count' => $contentResponse->wordCount ?? 0,
                    '_codrva_inkflow_reading_time' => $contentResponse->readingTime ?? 0,
                    '_codrva_inkflow_generated_at' => current_time('mysql')
                )
            );
            
            // Scheduled posts need their date, or WordPress publishes a "future" post straight away.
            if (!empty($options['post_date'])) {
                $postData['post_date'] = $options['post_date'];
                $postData['post_date_gmt'] = $options['post_date_gmt'] ?? get_gmt_from_date($options['post_date']);
            }
            
            // Add meta description if available
            if (!empty($contentResponse->metaDescription)) {
                $postData['meta_input']['_codrva_inkflow_meta_description'] = sanitize_text_field($contentResponse->metaDescription);
            }
            
            // Add FAQ metadata if available
            if (property_exists($contentResponse, 'faqCount') && $contentResponse->faqCount > 0) {
                $postData['meta_input']['_codrva_inkflow_faq_count'] = intval($contentResponse->faqCount);
            }
            
            // Add word count validation metadata if available
            if (property_exists($contentResponse, 'wordCountValidation') && !empty($contentResponse->wordCountValidation)) {
                $postData['meta_input']['_codrva_inkflow_word_count_validation'] = json_encode($contentResponse->wordCountValidation);
            }
            
            // Add generation metadata
            if (property_exists($contentResponse, 'generatedAt')) {
                $postData['meta_input']['_codrva_inkflow_content_generated_at'] = $contentResponse->generatedAt;
            }
            
            // Insert post with error handling
            if (!function_exists('wp_insert_post')) {
                CodrvaInkflow_Logger::error('Post creation failed: wp_insert_post function not available.');
                return new WP_Error('wp_function_missing', 'WordPress post creation function not available.');
            }
            
            $postId = wp_insert_post($postData, true); // true for WP_Error on failure
            
            if (is_wp_error($postId)) {
                CodrvaInkflow_Logger::error('Post creation failed via wp_insert_post.', [
                    'error' => $postId->get_error_message(),
                    'title' => $contentResponse->title
                ]);
                return $postId;
            }
            
            if (!$postId) {
                CodrvaInkflow_Logger::error('Post creation failed: wp_insert_post returned false.', ['title' => $contentResponse->title]);
                return new WP_Error('post_creation_failed', 'Failed to create WordPress post.');
            }

            // Publish Immediately safeguard: during cron (Auto mode) there is no logged-in user,
            // so wp_insert_post downgrades a 'publish' status to 'pending'. Force-publish here.
            if (($options['post_status'] ?? 'draft') === 'publish' && get_post_status($postId) !== 'publish') {
                wp_publish_post($postId);
            }

        // **FIX**: Moved logging to after post creation to ensure $postId is defined.
        CodrvaInkflow_Logger::info('Post created. Checking image flags before generation.', [
            'post_id' => $postId,
            'generate_featured_image_flag' => $contentResponse->generateFeaturedImage ? 'TRUE' : 'FALSE',
            'generate_inline_images_flag' => $contentResponse->generateInlineImages ? 'TRUE' : 'FALSE',
            'image_style' => $contentResponse->imageStyle,
            'image_provider' => $contentResponse->imageProvider,
            'image_count' => $contentResponse->imageCount
        ]);

            // Set categories with error handling
            if (!empty($options['categories']) && function_exists('wp_set_post_categories')) {
                $categoryResult = wp_set_post_categories($postId, $options['categories']);
                if (!$categoryResult) {
                    CodrvaInkflow_Logger::warning('Failed to set post categories.', ['post_id' => $postId, 'categories' => $options['categories']]);
                }
            }
            
            // Set tags with error handling
            if (!empty($contentResponse->tags) && function_exists('wp_set_post_tags')) {
                $tagResult = wp_set_post_tags($postId, $contentResponse->tags);
                if (!$tagResult) {
                    CodrvaInkflow_Logger::warning('Failed to set post tags.', ['post_id' => $postId, 'tags' => $contentResponse->tags]);
                }
            }
        
            // Generate and attach featured image if requested
            if (!empty($contentResponse->generateFeaturedImage)) {
                try {
                    $imagePromptOptions = array(
                        'title' => $contentResponse->title,
                        'primary_keyword' => $contentResponse->keywords[0] ?? '',
                        'keywords' => $contentResponse->keywords ?? [],
                        'image_style' => $contentResponse->imageStyle ?? 'photorealistic',
                        'format' => $contentResponse->format ?? 'article'
                    );
                    $imagePrompt = $this->promptBuilder->generateImagePrompt($imagePromptOptions);

                    $imageOptions = array(
                        'style' => $contentResponse->imageStyle ?? 'photorealistic',
                        'provider' => $contentResponse->imageProvider ?? 'auto',
                        'size' => '1792x1024',
                        'target_width' => 1200,
                        'target_height' => 628
                    );
                    
                    $attachmentResult = $this->imageGenerator->generateAndAttachFeaturedImage($postId, $imagePrompt, $imageOptions);
                    if (is_wp_error($attachmentResult)) {
                        update_post_meta($postId, '_codrva_inkflow_image_error', $attachmentResult->get_error_message());
                        CodrvaInkflow_Logger::warning('Featured image generation failed but was caught.', [
                            'post_id' => $postId, 
                            'error' => $attachmentResult->get_error_message(),
                            'image_options' => $imageOptions
                        ]);
                    } else {
                        CodrvaInkflow_Logger::info('Featured image generation successful.', [
                            'post_id' => $postId, 
                            'attachment_id' => $attachmentResult,
                            'image_style' => $contentResponse->imageStyle
                        ]);
                        // Store image generation metadata
                        update_post_meta($postId, '_codrva_inkflow_featured_image_generated', '1');
                        update_post_meta($postId, '_codrva_inkflow_image_style', $contentResponse->imageStyle);
                    }
                } catch (Exception $e) {
                    update_post_meta($postId, '_codrva_inkflow_image_error', $e->getMessage());
                    CodrvaInkflow_Logger::warning('Featured image generation failed during post creation.', [
                        'post_id' => $postId, 
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                }
            } else {
                CodrvaInkflow_Logger::info('Skipping featured image generation as per content response.', ['post_id' => $postId]);
            }

            // Generate and embed inline images if requested. When the user chose to pick sections
            // manually, skip auto-insertion here — images are added in a second step from the UI.
            if (!empty($contentResponse->generateInlineImages) && ($contentResponse->imagePlacement ?? 'headings') !== 'manual_select') {
                try {
                    $imageCount = intval($contentResponse->imageCount ?? 2);
                    if ($imageCount > 0 && $imageCount <= 10) {
                        $imageOptions = array(
                            'style' => $contentResponse->imageStyle ?? 'photorealistic',
                            'provider' => $contentResponse->imageProvider ?? 'auto',
                            'placement' => $contentResponse->imagePlacement ?? 'headings',
                            'primary_keyword' => $contentResponse->title ?? '',
                            'size' => '1024x1024',
                            'target_width' => 800,
                            'target_height' => 600
                        );
                        
                        $post = get_post($postId);
                        if (!$post) {
                            throw new Exception('Could not retrieve post for inline image generation.');
                        }
                        
                        $contentWithImages = $this->imageGenerator->generateAndEmbedInlineImages($post->post_content, $postId, $imageCount, $imageOptions);
                        if (!is_wp_error($contentWithImages) && $contentWithImages !== $post->post_content) {
                            $updateResult = wp_update_post(['ID' => $postId, 'post_content' => $contentWithImages], true);
                            if (is_wp_error($updateResult)) {
                                CodrvaInkflow_Logger::error('Failed to update post with inline images.', [
                                    'post_id' => $postId, 
                                    'error' => $updateResult->get_error_message()
                                ]);
                            } else {
                                CodrvaInkflow_Logger::info('Inline images successfully embedded.', [
                                    'post_id' => $postId, 
                                    'image_count' => $imageCount,
                                    'image_style' => $contentResponse->imageStyle
                                ]);
                                // Store inline image generation metadata
                                update_post_meta($postId, '_codrva_inkflow_inline_images_generated', $imageCount);
                            }
                        } elseif (is_wp_error($contentWithImages)) {
                            update_post_meta($postId, '_codrva_inkflow_inline_image_error', $contentWithImages->get_error_message());
                            CodrvaInkflow_Logger::warning('Inline image generation failed.', [
                                'post_id' => $postId, 
                                'error' => $contentWithImages->get_error_message()
                            ]);
                        }
                    } else {
                        CodrvaInkflow_Logger::warning('Invalid inline image count specified.', [
                            'post_id' => $postId, 
                            'image_count' => $imageCount
                        ]);
                    }
                } catch (Exception $e) {
                    update_post_meta($postId, '_codrva_inkflow_inline_image_error', $e->getMessage());
                    CodrvaInkflow_Logger::warning('Inline image generation failed during post creation.', [
                        'post_id' => $postId, 
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                }
            } else {
                CodrvaInkflow_Logger::info('Skipping inline image generation as per content response.', ['post_id' => $postId]);
            }
        
            // Update SEO plugin meta if available
            try {
                $this->updateSEOPluginMeta($postId, $contentResponse);
            } catch (Exception $e) {
                CodrvaInkflow_Logger::warning('SEO plugin meta update failed.', ['post_id' => $postId, 'error' => $e->getMessage()]);
            }
            
            // Log successful post creation
            CodrvaInkflow_Logger::info('WordPress post created successfully', array(
                'post_id' => $postId,
                'title' => $contentResponse->title,
                'status' => $postData['post_status'],
                'word_count' => $contentResponse->wordCount ?? 0,
                'has_featured_image' => $contentResponse->generateFeaturedImage ?? false,
                'has_inline_images' => $contentResponse->generateInlineImages ?? false
            ));
            
            return $postId;
            
        } catch (Exception $e) {
            CodrvaInkflow_Logger::error('Post creation exception occurred.', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'title' => is_object($contentResponse) && property_exists($contentResponse, 'title') ? $contentResponse->title : 'Unknown'
            ]);
            return new WP_Error('post_creation_exception', 'An error occurred during post creation: ' . $e->getMessage());
        }
    }
    
    /**
     * Extract LSI keywords for the request
     */
    private function extractLSIKeywords($request) {
        $seo = CodrvaInkflow_Helpers::getOption('seo', array());
        if (isset($seo['enable_lsi']) && !$seo['enable_lsi']) {
            return array();
        }
        $content = $request['title'] . ' ' . $request['primary_keyword'];
        if (!empty($request['secondary_keywords'])) {
            $content .= ' ' . implode(' ', $request['secondary_keywords']);
        }
        
        return $this->lsiEngine->extractSemanticKeywords($content, $request['primary_keyword'], 5);
    }
    
    /**
     * Process generated content (Basic version)
     */
    private function processGeneratedContent($content, $request) {
        // Add strict type validation at the function boundary to prevent fatal errors.
        if (!is_string($content)) {
            CodrvaInkflow_Logger::error('processGeneratedContent received non-string content.', ['type' => gettype($content)]);
            return new WP_Error('invalid_content_type', 'Content processing received invalid content type.');
        }
        if (!is_array($request)) {
            CodrvaInkflow_Logger::error('processGeneratedContent received non-array request.', ['type' => gettype($request)]);
            return new WP_Error('invalid_request_type', 'Content processing received invalid request type.');
        }

        // Use the centralized Content Formatter to ensure clean HTML
        $processedContent = CodrvaInkflow_ContentFormatter::formatForWordPress($content);

        $processed = array(
            'content' => $processedContent, // Default to original content
            'headings' => array(),
            'internal_links' => array(),
            'meta_description' => ''
        );
        
        CodrvaInkflow_Logger::info('Starting content processing.', ['initial_length' => strlen($processedContent)]);
        // The formatting is now self-contained above, so we just log the result.
        CodrvaInkflow_Logger::info('Self-contained content formatting applied.', ['new_length' => strlen($processedContent)]);

        // Extract headings from content
        $processed['headings'] = $this->extractHeadings($processedContent);
        
        // Add internal links
        $settings = CodrvaInkflow_Helpers::getOption('seo_settings', array());
        if ($settings['enable_internal_linking'] ?? true) {
            $keywordsForLinking = array_merge(array($request['primary_keyword']), $request['secondary_keywords'] ?? [], $request['lsi_keywords'] ?? []);
            $linkedContent = $this->internalLinker->addInternalLinks($processedContent, 0, $keywordsForLinking);
            // Only update content if the linking process didn't fail and return an empty string
            if (!empty($linkedContent) && is_string($linkedContent)) {
                $processedContent = $linkedContent;
                CodrvaInkflow_Logger::info('Internal linking applied.', ['new_length' => strlen($processedContent)]);
            } else {
                CodrvaInkflow_Logger::warning('Internal linking returned empty content. Skipping this step.');
            }
        }

        // Related (LSI) terms are given to the AI in the prompt so it can use them where they fit.
        // They are no longer appended to finished text: templated filler sentences read as keyword
        // stuffing, which Google's spam policies name directly.

        // Generate meta description from the final processed content
        $processed['meta_description'] = CodrvaInkflow_ContentFormatter::generateMetaDescription($processedContent, $request['primary_keyword']);
        
        // Final assignment of the fully processed content
        $processed['content'] = $processedContent;
        $processed['internal_links'] = $this->extractInternalLinks($processed['content']);
        
        // Basic content validation
        $this->validateProcessedContent($processed, $request);
        
        return $processed;
    }
    
    /**
     * Validate processed content quality
     */
    private function validateProcessedContent($processed, $request) {
        $issues = array();
        
        // Check content length
        $wordCount = str_word_count(wp_strip_all_tags($processed['content']));
        if ($wordCount < 100) {
            $issues[] = 'Content too short after processing';
        }
        
        // Check heading structure
        if (empty($processed['headings'])) {
            $issues[] = 'No headings found in processed content';
        }
        
        // Check for proper HTML structure
        if (strpos($processed['content'], '<p>') === false && strlen(wp_strip_all_tags($processed['content'])) > 100) {
            $issues[] = 'Content may not be properly formatted with paragraphs';
        }
        
        // Log issues if found
        if (!empty($issues)) {
            CodrvaInkflow_Logger::warning('Processed content validation issues', array(
                'issues' => $issues,
                'title' => $request['title'] ?? 'Unknown',
                'word_count' => $wordCount
            ));
        }
    }
    
    /**
     * Extract headings from content
     */
    private function extractHeadings($content) {
        $headings = array();
        
        preg_match_all('/<h([1-6])[^>]*>(.*?)<\/h[1-6]>/i', $content, $matches, PREG_SET_ORDER);
        
        foreach ($matches as $match) {
            $headings[] = array(
                'level' => intval($match[1]),
                'text' => wp_strip_all_tags($match[2])
            );
        }
        
        return $headings;
    }
    
    /**
     * Extract internal links from content
     */
    private function extractInternalLinks($content) {
        $links = array();
        $siteUrl = get_site_url();
        
        preg_match_all('/<a\s+[^>]*href=["\']([^"\']*)["\'][^>]*>(.*?)<\/a>/i', $content, $matches, PREG_SET_ORDER);
        
        foreach ($matches as $match) {
            $url = $match[1];
            $anchor = wp_strip_all_tags($match[2]);
            
            if (strpos($url, $siteUrl) === 0 || strpos($url, '/') === 0) {
                $links[] = array(
                    'url' => $url,
                    'anchor' => $anchor,
                    'post_id' => url_to_postid($url)
                );
            }
        }
        
        return $links;
    }
    
    /**
     * Generate tags from content
     */
    private function generateTags($request, $content) {
        $tags = [];
        
        // Add primary keyword
        if (!empty($request['primary_keyword'])) {
            $tags[] = $request['primary_keyword'];
        }
        
        // Add secondary keywords
        if (!empty($request['secondary_keywords'])) {
            $tags = array_merge($tags, $request['secondary_keywords']);
        }
        
        // Extract additional tags from content, seeded by the primary keyword for relevance.
        // This prevents extracting generic, irrelevant terms from the body.
        $primaryKeyword = $request['primary_keyword'] ?? '';
        $additionalTags = $this->lsiEngine->extractSemanticKeywords($content, $primaryKeyword, 5);
        $tags = array_merge($tags, $additionalTags);
        
        // Clean and limit tags
        $tags = array_unique($tags);
        $tags = array_filter($tags, function($tag) {
            return strlen($tag) > 2 && strlen($tag) < 50;
        });
        
        return array_slice($tags, 0, 10);
    }
    
    /**
     * Map CSV row to request format
     */
    private function mapCSVRowToRequest($headers, $row) {
        if (count($headers) !== count($row)) {
            return new WP_Error('csv_mismatch', __('CSV row column count mismatch', 'codrva-inkflow'));
        }
        
        $data = array_combine($headers, $row);
        
        // Map to standard request format
        $request = array(
            'title' => isset($data['title']) ? CodrvaInkflow_Helpers::sanitizeText($data['title']) : '',
            'primary_keyword' => isset($data['primary_keyword']) ? CodrvaInkflow_Helpers::sanitizeText($data['primary_keyword']) : '',
            'secondary_keywords' => !empty($data['secondary_keywords']) ? 
                array_map('trim', explode(',', CodrvaInkflow_Helpers::sanitizeText($data['secondary_keywords']))) : array(),
            'tone' => isset($data['tone']) ? CodrvaInkflow_Helpers::sanitizeText($data['tone']) : 'professional',
            'word_count' => isset($data['word_count']) ? intval($data['word_count']) : 1500,
            'format' => isset($data['format']) ? CodrvaInkflow_Helpers::sanitizeText($data['format']) : 'article',
            'language' => isset($data['language']) ? CodrvaInkflow_Helpers::sanitizeText($data['language']) : 'en',
            'custom_prompt' => isset($data['custom_prompt']) ? CodrvaInkflow_Helpers::sanitizeTextarea($data['custom_prompt']) : ''
        );
        
        return $request;
    }

    /**
     * Calculate generation cost
     */
    private function calculateCost($aiResponse) {
        $rates = array(
            'openai' => 0.002 / 1000,
            'gemini' => 0.001 / 1000,
            'claude' => 0.003 / 1000
        );
        
        $provider = $aiResponse['provider_used'] ?? 'openai';
        $tokens = $aiResponse['tokens_used'] ?? 0;
        $rate = $rates[$provider] ?? $rates['openai'];
        
        return $tokens * $rate;
    }
    
    /**
     * Update SEO plugin meta
     */
    private function updateSEOPluginMeta($postId, $response) {
        // Yoast SEO
        if (defined('WPSEO_VERSION')) {
            update_post_meta($postId, '_yoast_wpseo_metadesc', $response->metaDescription);
            update_post_meta($postId, '_yoast_wpseo_focuskw', $response->keywords[0] ?? '');
        }
        
        // RankMath
        if (defined('RANK_MATH_VERSION')) {
            update_post_meta($postId, 'rank_math_description', $response->metaDescription);
            update_post_meta($postId, 'rank_math_focus_keyword', $response->keywords[0] ?? '');
        }
        
        // All in One SEO
        if (defined('AIOSEO_VERSION')) {
            update_post_meta($postId, '_aioseo_description', $response->metaDescription);
            update_post_meta($postId, '_aioseo_keywords', implode(',', array_slice($response->keywords, 0, 5)));
        }
    }
}