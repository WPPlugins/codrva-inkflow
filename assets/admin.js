jQuery(document).ready(function ($) {

    // Feeds page functionality
    function initFeedsPage() {

        // Clear feed URL input on page load to prevent confusion
        $('#feed_url').val('');

        // Debug: Log AJAX configuration on page load

        // Add a simple AJAX test function for debugging
        window.testCodrvaInkflowAjax = function () {

            if (typeof codrvaInkflowAjax === 'undefined') {
                console.error('Codrva Inkflow: codrvaInkflowAjax object is undefined!');
                alert('AJAX Configuration Error: codrvaInkflowAjax object is undefined. Please refresh the page.');
                return;
            }

            if (!codrvaInkflowAjax.ajaxUrl) {
                console.error('Codrva Inkflow: ajaxUrl is undefined!');
                alert('AJAX Configuration Error: ajaxUrl is undefined. Please refresh the page.');
                return;
            }


            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'codrva_inkflow_ajax_test',
                    nonce: codrvaInkflowAjax.nonce
                },
                success: function (response) {
                    if (response.success) {
                    } else {
                        console.error('❌ AJAX test returned error:', response.data.message);
                    }
                },
                error: function (xhr, status, error) {
                    console.error('❌ Codrva Inkflow: AJAX test failed!');
                    console.error('- Status:', status);
                    console.error('- Error:', error);
                    console.error('- Response:', xhr.responseText);
                    console.error('- Status Code:', xhr.status);
                    console.error('- Ready State:', xhr.readyState);

                    // Show user-friendly error
                    if (xhr.status === 0) {
                        alert('Network Error: Cannot connect to server. Please check your internet connection.');
                    } else if (xhr.status === 404) {
                        alert('Error 404: AJAX endpoint not found. Please contact support.');
                    } else if (xhr.status === 403) {
                        alert('Error 403: Access denied. Please refresh the page and try again.');
                    } else {
                        alert('Network Error (HTTP ' + xhr.status + '): ' + error);
                    }
                }
            });
        };



        // Dropdown menu toggle functionality
        $(document).on('click', '.feed-menu-toggle', function (e) {
            e.preventDefault();
            e.stopPropagation();

            var $dropdown = $(this).siblings('.feed-actions-dropdown');
            var $allDropdowns = $('.feed-actions-dropdown');

            // Close all other dropdowns
            $allDropdowns.not($dropdown).removeClass('show');

            // Toggle current dropdown
            $dropdown.toggleClass('show');
        });

        // Close dropdowns when clicking outside
        $(document).on('click', function (e) {
            if (!$(e.target).closest('.feed-actions-menu').length) {
                $('.feed-actions-dropdown').removeClass('show');
            }
        });

        // Add Feed functionality
        $('#add-feed-btn').on('click', function (e) {
            e.preventDefault();

            var $btn = $(this);
            var $input = $('#feed_url');
            var feedUrl = $input.val().trim();

            if (!feedUrl) {
                showFeedNotice('Please enter a feed URL', 'error');
                $input.trigger('focus');
                return;
            }

            if (!isValidUrl(feedUrl)) {
                showFeedNotice('Please enter a valid URL', 'error');
                $input.trigger('focus');
                return;
            }

            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Adding...');

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'codrva_inkflow_add_feed',
                    nonce: codrvaInkflowAjax.nonce,
                    feed_url: feedUrl
                },
                success: function (response) {
                    if (response.success) {
                        showFeedNotice('Feed added successfully!', 'success');
                        // Clear the input field immediately
                        $input.val('');
                        // Reload page to show new feed
                        setTimeout(function () {
                            location.reload();
                        }, 1500);
                    } else {
                        showFeedNotice(response.data.message || 'Failed to add feed', 'error');
                    }
                },
                error: function (xhr, status, error) {
                    console.error('AJAX Error:', error);
                    showFeedNotice('Network error occurred. Please try again.', 'error');
                },
                complete: function () {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Test Feed functionality
        $(document).on('click', '.test-feed-btn, #test-feed-btn', function (e) {
            e.preventDefault();

            var $btn = $(this);
            var feedUrl = $btn.data('feed-url') || $('#feed_url').val().trim();

            if (!feedUrl) {
                showFeedNotice('Please enter a feed URL', 'error');
                return;
            }

            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Testing...');

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'codrva_inkflow_test_feed',
                    nonce: codrvaInkflowAjax.nonce,
                    feed_url: feedUrl
                },
                success: function (response) {
                    if (response.success) {
                        var data = response.data;
                        var message = 'Feed test successful!\n';
                        message += 'Title: ' + (data.title || 'Unknown') + '\n';
                        message += 'Items found: ' + (data.item_count || 0);
                        showFeedNotice(message, 'success');
                    } else {
                        showFeedNotice(response.data.message || 'Feed test failed', 'error');
                    }
                },
                error: function (xhr, status, error) {
                    console.error('AJAX Error:', error);
                    showFeedNotice('Network error occurred. Please try again.', 'error');
                },
                complete: function () {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Process Feed functionality
        $(document).on('click', '.process-feed-btn', function (e) {
            e.preventDefault();

            var $btn = $(this);
            var feedId = $btn.data('feed-id');


            if (!feedId) {
                showFeedNotice('Invalid feed ID', 'error');
                return;
            }

            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Processing...');

            // Close dropdown
            $('.feed-actions-dropdown').removeClass('show');


            // Check if required values are available
            if (!codrvaInkflowAjax || !codrvaInkflowAjax.ajaxUrl) {
                showFeedNotice('AJAX configuration error: ajaxUrl not found', 'error');
                $btn.prop('disabled', false).html(originalHtml);
                return;
            }

            if (!codrvaInkflowAjax.nonce) {
                showFeedNotice('AJAX configuration error: nonce not found', 'error');
                $btn.prop('disabled', false).html(originalHtml);
                return;
            }

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'codrva_inkflow_process_feed',
                    nonce: codrvaInkflowAjax.nonce,
                    feed_id: feedId
                },
                timeout: 60000, // 60 second timeout for processing
                success: function (response) {
                    if (response.success) {
                        var data = response.data;
                        var message = 'Feed processed successfully!';
                        if (data.posts_created) {
                            message += '\nPosts created: ' + data.posts_created;
                        }
                        showFeedNotice(message, 'success');

                        // Reload page to show updated stats
                        setTimeout(function () {
                            location.reload();
                        }, 2000);
                    } else {
                        showFeedNotice(response.data.message || 'Feed processing failed', 'error');
                    }
                },
                error: function (xhr, status, error) {
                    console.error('Codrva Inkflow: AJAX Error Details:');
                    console.error('- Status:', status);
                    console.error('- Error:', error);
                    console.error('- HTTP Status Code:', xhr.status);
                    console.error('- Response Text:', xhr.responseText);
                    console.error('- Ready State:', xhr.readyState);
                    console.error('- Request URL:', codrvaInkflowAjax.ajaxUrl);
                    console.error('- Request Data:', {
                        action: 'codrva_inkflow_process_feed',
                        nonce: codrvaInkflowAjax.nonce,
                        feed_id: feedId
                    });

                    var errorMessage = 'Network error occurred.';

                    if (status === 'timeout') {
                        errorMessage = 'Processing timeout. The feed may still be processing in the background.';
                        showFeedNotice(errorMessage, 'warning');
                    } else if (status === 'error') {
                        if (xhr.status === 0) {
                            errorMessage = 'Network connection failed. Please check your internet connection.';
                        } else if (xhr.status === 403) {
                            errorMessage = 'Access denied. Please refresh the page and try again.';
                        } else if (xhr.status === 404) {
                            errorMessage = 'AJAX endpoint not found. Please contact support.';
                        } else if (xhr.status === 500) {
                            errorMessage = 'Server error occurred. Please check the error logs.';
                        } else {
                            errorMessage = 'Network error (HTTP ' + xhr.status + '). Please check the console for details.';
                        }
                        showFeedNotice(errorMessage, 'error');
                    } else {
                        showFeedNotice('Unknown error occurred: ' + status, 'error');
                    }
                },
                complete: function () {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Delete Feed functionality
        $(document).on('click', '.delete-feed-btn', function (e) {
            e.preventDefault();

            var $btn = $(this);
            var feedId = $btn.data('feed-id');

            if (!feedId) {
                showFeedNotice('Invalid feed ID', 'error');
                return;
            }

            if (!confirm('Are you sure you want to delete this feed? This action cannot be undone.')) {
                return;
            }

            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Deleting...');

            // Close dropdown
            $('.feed-actions-dropdown').removeClass('show');

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'codrva_inkflow_delete_feed',
                    nonce: codrvaInkflowAjax.nonce,
                    feed_id: feedId
                },
                success: function (response) {
                    if (response.success) {
                        showFeedNotice('Feed deleted successfully!', 'success');
                        // Remove the feed card from DOM
                        $btn.closest('.feed-source-card').fadeOut(function () {
                            $(this).remove();
                            // Reload page to update counts
                            setTimeout(function () {
                                location.reload();
                            }, 1000);
                        });
                    } else {
                        showFeedNotice(response.data.message || 'Failed to delete feed', 'error');
                    }
                },
                error: function (xhr, status, error) {
                    console.error('AJAX Error:', error);
                    showFeedNotice('Network error occurred. Please try again.', 'error');
                },
                complete: function () {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Refresh All Feeds functionality
        $('#refresh-all-feeds').on('click', function (e) {
            e.preventDefault();

            var $btn = $(this);
            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Refreshing...');

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'codrva_inkflow_refresh_all_feeds',
                    nonce: codrvaInkflowAjax.nonce
                },
                success: function (response) {
                    if (response.success) {
                        showFeedNotice('All feeds refreshed successfully!', 'success');
                        setTimeout(function () {
                            location.reload();
                        }, 1500);
                    } else {
                        showFeedNotice(response.data.message || 'Failed to refresh feeds', 'error');
                    }
                },
                error: function (xhr, status, error) {
                    console.error('AJAX Error:', error);
                    showFeedNotice('Network error occurred. Please try again.', 'error');
                },
                complete: function () {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Test Feed Processing functionality
        $('#test-feed-processing').on('click', function (e) {
            e.preventDefault();

            var $btn = $(this);
            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Testing...');

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'codrva_inkflow_test_feed_processing',
                    nonce: codrvaInkflowAjax.nonce
                },
                success: function (response) {
                    if (response.success) {
                        showFeedNotice('Feed processing test completed successfully!', 'success');
                    } else {
                        showFeedNotice(response.data.message || 'Feed processing test failed', 'error');
                    }
                },
                error: function (xhr, status, error) {
                    console.error('AJAX Error:', error);
                    showFeedNotice('Network error occurred. Please try again.', 'error');
                },
                complete: function () {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Feed settings form submission
        $('form').on('submit', function (e) {
            if ($(this).find('[name="save_feed_settings"]').length) {
                e.preventDefault();


                var $form = $(this);
                var $btn = $form.find('[name="save_feed_settings"]');
                var originalHtml = $btn.html();

                $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Saving...');

                // Create form data with only settings fields (exclude feed_url)
                var formData = new FormData();
                formData.append('action', 'codrva_inkflow_save_feed_settings');
                formData.append('nonce', codrvaInkflowAjax.nonce);

                // Add only the settings fields, not the feed URL
                var settingsFields = [
                    'check_frequency', 'max_posts_per_feed', 'post_status', 'default_category',
                    'feed_image_style', 'feed_image_provider', 'feed_inline_image_count'
                ];

                // Add text/select fields
                settingsFields.forEach(function (fieldName) {
                    var $field = $form.find('[name="' + fieldName + '"]');
                    if ($field.length) {
                        formData.append(fieldName, $field.val());
                    }
                });

                // Add checkbox fields
                var checkboxFields = [
                    'enable_duplicate_detection', 'auto_categorize',
                    'generate_featured_images', 'generate_inline_images'
                ];

                checkboxFields.forEach(function (fieldName) {
                    var $field = $form.find('[name="' + fieldName + '"]');
                    if ($field.length && $field.is(':checked')) {
                        formData.append(fieldName, '1');
                    }
                });

                $.ajax({
                    url: codrvaInkflowAjax.ajaxUrl,
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function (response) {
                        if (response.success) {
                            showFeedNotice('Feed settings saved successfully!', 'success');
                        } else {
                            showFeedNotice(response.data.message || 'Failed to save settings', 'error');
                        }
                    },
                    error: function (xhr, status, error) {
                        console.error('AJAX Error:', error);
                        showFeedNotice('Network error occurred. Please try again.', 'error');
                    },
                    complete: function () {
                        $btn.prop('disabled', false).html(originalHtml);
                    }
                });
            }
        });

        // Helper function to validate URLs
        function isValidUrl(string) {
            try {
                new URL(string);
                return true;
            } catch (_) {
                return false;
            }
        }

        // Helper function to show feed-specific notices
        function showFeedNotice(message, type) {
            var noticeClass = 'codrva-inkflow-notice ' + (type || 'info');
            var iconClass = type === 'success' ? 'dashicons-yes-alt' :
                type === 'error' ? 'dashicons-warning' :
                    type === 'warning' ? 'dashicons-info' : 'dashicons-info';

            var notice = '<div class="' + noticeClass + '" style="margin: 16px 0;"><span class="dashicons ' + iconClass + '"></span>' + message + '</div>';

            // Remove existing notices
            $('.codrva-inkflow-notice').remove();

            // Add new notice at the top of the main content
            $('.codrva-inkflow-main-content').prepend(notice);

            // Auto-hide after 5 seconds for success messages
            if (type === 'success') {
                setTimeout(function () {
                    $('.codrva-inkflow-notice').fadeOut(function () {
                        $(this).remove();
                    });
                }, 5000);
            }

            // Scroll to top to show notice
            $('html, body').animate({
                scrollTop: $('.codrva-inkflow-header').offset().top - 20
            }, 500);
        }
    }

    /**
     * Initializes functionality for the Manual Generator page.
     */
    function initManualGeneratorPage() {

        // Flag to prevent multiple simultaneous submissions
        var isGenerating = false;

        // Enhanced form validation
        function validateForm($form) {
            var errors = [];

            // Validate title
            var title = $('#title').val().trim();
            if (!title) {
                errors.push('Blog title is required.');
            } else if (title.length > 200) {
                errors.push('Title must be less than 200 characters.');
            }

            // Validate primary keyword
            var primaryKeyword = $('#primary_keyword').val().trim();
            if (!primaryKeyword) {
                errors.push('Primary keyword is required.');
            } else if (primaryKeyword.length > 100) {
                errors.push('Primary keyword must be less than 100 characters.');
            }

            // Validate secondary keywords
            var secondaryKeywords = $('#secondary_keywords').val().trim();
            if (secondaryKeywords) {
                var keywordArray = secondaryKeywords.split(',');
                if (keywordArray.length > 10) {
                    errors.push('Maximum 10 secondary keywords allowed.');
                }
                for (var i = 0; i < keywordArray.length; i++) {
                    if (keywordArray[i].trim().length > 100) {
                        errors.push('Secondary keywords must be less than 100 characters each.');
                        break;
                    }
                }
            }

            // Validate FAQ count
            var faqCount = parseInt($('#faq_count').val()) || 0;
            if (faqCount < 0 || faqCount > 10) {
                errors.push('FAQ count must be between 0 and 10.');
            }

            // Validate image count
            var imageCount = parseInt($('#image_count').val()) || 0;
            if (imageCount < 0 || imageCount > 10) {
                errors.push('Image count must be between 0 and 10.');
            }

            // Validate custom instructions
            var customPrompt = $('#custom_prompt').val().trim();
            if (customPrompt && customPrompt.length > 2000) {
                errors.push('Custom instructions must be less than 2000 characters.');
            }

            return errors;
        }

        // FAQ count field validation
        $('#faq_count').on('input change', function () {
            var value = parseInt($(this).val()) || 0;
            var $field = $(this);
            var $row = $field.closest('.codrva-inkflow-form-row');

            $row.find('.validation-error').remove();

            if (value < 0 || value > 10) {
                $field.addClass('error');
                $row.append('<div class="validation-error" style="color: #dc3232; font-size: 12px; margin-top: 4px;">FAQ count must be between 0 and 10.</div>');
            } else {
                $field.removeClass('error');
            }
        });

        // Image count field validation
        $('#image_count').on('input change', function () {
            var value = parseInt($(this).val()) || 0;
            var $field = $(this);
            var $row = $field.closest('.codrva-inkflow-form-row');

            $row.find('.validation-error').remove();

            if (value < 0 || value > 10) {
                $field.addClass('error');
                $row.append('<div class="validation-error" style="color: #dc3232; font-size: 12px; margin-top: 4px;">Image count must be between 0 and 10.</div>');
            } else {
                $field.removeClass('error');
            }
        });

        // Form field dependencies
        $('#generate_inline_images').on('change', function () {
            var $imageCountRow = $('#image_count').closest('.codrva-inkflow-form-row');
            if ($(this).is(':checked')) {
                $imageCountRow.show();
            } else {
                $imageCountRow.hide();
                $('#image_count').val(0);
            }
        }).trigger('change');

        // Content generation form handling
        $('.manual-generator-form').on('submit', function (e) {
            e.preventDefault();

            if (isGenerating) {
                return;
            }

            var $form = $(this);
            var validationErrors = validateForm($form);
            if (validationErrors.length > 0) {
                showManualNotice('Please fix the following errors:<br>• ' + validationErrors.join('<br>• '), 'error');
                return;
            }

            isGenerating = true;
            var $submitBtn = $form.find('button[type="submit"]');
            var originalText = $submitBtn.html();

            $submitBtn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Generating... (this may take a few minutes)');
            showManualNotice('Content generation is in progress. Please do not navigate away from this page.', 'info', false);

            var formData = new FormData(this);
            formData.append('action', 'codrva_inkflow_generate_content');
            formData.append('nonce', codrvaInkflowAjax.nonce);

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                timeout: 300000, // 5 minutes
                success: function (response) {
                    if (response.success) {
                        showManualNotice(response.data.message, 'success');
                        // If the user chose to pick sections manually, show the section picker
                        // instead of resetting; otherwise reset the form as usual.
                        if (response.data.headings && response.data.headings.length) {
                            renderSectionPicker(response.data);
                        } else {
                            $form[0].reset();
                            $('#generate_inline_images').trigger('change');
                        }
                    } else {
                        var errorMessage = response.data.message || 'Content generation failed';
                        if (response.data.redirect_url) {
                            errorMessage += '<br><a href="' + response.data.redirect_url + '" class="button">Configure Settings</a>';
                        }
                        showManualNotice(errorMessage, 'error');
                    }
                },
                error: function (xhr, status, error) {
                    var errorMessage = 'An unknown network error occurred. Please check the browser console for more details.';
                    if (status === 'timeout') {
                        errorMessage = 'The request timed out. The server is taking too long to respond, which can happen with long content generation. Please try a shorter word count or check your server\'s timeout settings.';
                    } else if (xhr.status === 500) {
                        errorMessage = 'Server Error (500): A critical error occurred on the server. Please check the PHP error logs on your hosting for details.';
                    } else if (xhr.status === 0) {
                        errorMessage = 'Network Error: Could not connect to the server. Please check your internet connection and try again.';
                    } else if (error) {
                        errorMessage = 'Network error: ' + error;
                    }
                    showManualNotice(errorMessage, 'error');
                },
                complete: function () {
                    $submitBtn.prop('disabled', false).html(originalText);
                    isGenerating = false;
                }
            });
        });

        // CSV upload form handling
        $('#csv-upload-form').on('submit', function (e) {
            e.preventDefault();

            if (isGenerating) {
                return;
            }

            var $form = $(this);
            var $fileInput = $form.find('#csv_file');
            if ($fileInput[0].files.length === 0) {
                showManualNotice('Please select a CSV file to upload.', 'error');
                return;
            }

            isGenerating = true;
            var $submitBtn = $form.find('button[type="submit"]');
            var originalText = $submitBtn.html();

            $submitBtn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Processing...');
            showManualNotice('Processing CSV file. This may take a moment.', 'info', false);

            var formData = new FormData(this);
            formData.append('action', 'codrva_inkflow_upload_csv');
            // The nonce is already part of the form data due to wp_nonce_field()

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function (response) {
                    if (response.success) {
                        var details = response.data.details;
                        var message = 'CSV processed successfully!<br>• Total Rows: ' + details.total + '<br>• Successful: ' + details.successful + '<br>• Failed: ' + details.failed;
                        if (details.errors && details.errors.length > 0) {
                            message += '<br>Errors: <ul><li>' + details.errors.join('</li><li>') + '</li></ul>';
                        }
                        showManualNotice(message, 'success');
                        $form[0].reset();
                    } else {
                        showManualNotice(response.data.message || 'CSV processing failed.', 'error');
                    }
                },
                error: function () { showManualNotice('An unknown network error occurred while processing the CSV file.', 'error'); },
                complete: function () { $submitBtn.prop('disabled', false).html(originalText); isGenerating = false; }
            });
        });

        // Helper function to show notices on the manual generator page
        function showManualNotice(message, type, autoDismiss = true) {
            var noticeClass = 'codrva-inkflow-notice ' + type;
            var iconClass = type === 'success' ? 'dashicons-yes-alt' : (type === 'info' ? 'dashicons-info' : 'dashicons-warning');
            var notice = '<div class="' + noticeClass + '" style="margin-top: 16px;"><span class="dashicons ' + iconClass + '"></span>' + message + '</div>';

            $('#form-messages').html(notice);

            if (autoDismiss) {
                setTimeout(function () {
                    $('#form-messages').fadeOut(function () { $(this).empty().show(); });
                }, 8000);
            }
        }

        // Render the "choose sections for images" picker after a manual_select generation.
        function renderSectionPicker(data) {
            var $picker = $('#bfa-section-picker');
            var $list = $('#bfa-section-list');
            if (!$picker.length) { return; }
            $list.empty();

            $picker.data('postId', data.post_id);
            $picker.data('imageStyle', data.image_style || '');
            $picker.data('imageProvider', data.image_provider || 'auto');

            $.each(data.headings, function (i, h) {
                var $label = $('<label>').addClass('bfa-section-item').css('display', 'block');
                var $cb = $('<input>', { type: 'checkbox', 'class': 'bfa-section-cb', value: h.index });
                $label.append($cb).append(' ').append($('<span>').text(h.text)); // .text() prevents XSS
                $list.append($label);
            });

            $('#bfa-generate-section-images').prop('disabled', false);
            $picker.show();
            $('html, body').animate({ scrollTop: $picker.offset().top - 40 }, 400);
        }

        // Step 2: generate images for the ticked sections.
        $('#bfa-generate-section-images').on('click', function () {
            var $btn = $(this);
            var $picker = $('#bfa-section-picker');
            var indices = $('.bfa-section-cb:checked').map(function () { return $(this).val(); }).get();
            if (!indices.length) {
                showManualNotice('Please select at least one section.', 'error');
                return;
            }
            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Generating images...');
            showManualNotice('Generating images for the selected sections. Please wait...', 'info', false);

            var formData = new FormData();
            formData.append('action', 'codrva_inkflow_generate_section_images');
            formData.append('nonce', codrvaInkflowAjax.nonce);
            formData.append('post_id', $picker.data('postId'));
            formData.append('image_style', $picker.data('imageStyle'));
            formData.append('image_provider', $picker.data('imageProvider'));
            indices.forEach(function (idx) { formData.append('heading_indices[]', idx); });

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                timeout: 300000,
                success: function (response) {
                    if (response.success) {
                        showManualNotice(response.data.message, 'success');
                        $picker.hide();
                        $('#bfa-section-list').empty();
                    } else {
                        showManualNotice((response.data && response.data.message) || 'Image generation failed.', 'error');
                    }
                },
                error: function () {
                    showManualNotice('A network error occurred while generating images.', 'error');
                },
                complete: function () {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Debug buttons
        $('#debug-providers, #test-ai-handler').on('click', function () {
            var $button = $(this);
            var action = $button.attr('id') === 'debug-providers' ? 'codrva_inkflow_debug_settings' : 'codrva_inkflow_test_ai_handler';
            var originalText = $button.text();

            $button.prop('disabled', true).text('Processing...');

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: { action: action, nonce: codrvaInkflowAjax.nonce },
                success: function (response) {
                    if (response.success) {
                        alert('Action successful. Check the browser console (F12) for detailed output.');
                    } else {
                        alert('Action failed: ' + (response.data ? response.data.message : 'Unknown error'));
                    }
                },
                error: function () { alert('Request failed due to a network error.'); },
                complete: function () { $button.prop('disabled', false).text(originalText); }
            });
        });
    }

    /**
     * Initializes functionality for the Auto Poster page.
     */
    function initAutoPosterPage() {

        // Test auto-posting configuration
        $('#test-auto-posting').on('click', function (e) {
            e.preventDefault();
            var $btn = $(this).prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Testing...');
            $.post(ajaxurl, { action: 'codrva_inkflow_test_auto_posting', nonce: codrvaInkflowAjax.nonce })
                .done(function (response) { alert(response.success ? response.data.message : 'Test failed: ' + response.data.message); })
                .fail(function () { alert('Test failed due to network error.'); })
                .always(function () { $btn.prop('disabled', false).html('<span class="dashicons dashicons-admin-tools"></span> Test Configuration'); });
        });

        // Preview sample content
        $('#preview-content').on('click', function (e) {
            e.preventDefault();
            var $btn = $(this).prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Generating Preview...');
            var formData = {
                action: 'codrva_inkflow_preview_auto_content',
                nonce: codrvaInkflowAjax.nonce,
                keyword_pool: $('#keyword_pool').val(),
                tone_pool: $('input[name="tone_pool[]"]:checked').map(function () { return this.value; }).get(),
                formats: $('input[name="formats[]"]:checked').map(function () { return this.value; }).get(),
                word_count: $('#word_count').val(),
                language: $('#language').val()
            };
            $.post(ajaxurl, formData)
                .done(function (response) {
                    if (response.success) {
                        var previewWindow = window.open('', 'preview', 'width=800,height=600,scrollbars=yes');
                        previewWindow.document.write('<html><head><title>Content Preview</title></head><body><h1>' + response.data.title + '</h1><div>' + response.data.content + '</div></body></html>');
                        previewWindow.document.close();
                    } else {
                        alert('Preview failed: ' + response.data.message);
                    }
                })
                .fail(function () { alert('Preview failed due to network error.'); })
                .always(function () { $btn.prop('disabled', false).html('<span class="dashicons dashicons-visibility"></span> Preview Sample Content'); });
        });

        // Update keyword counter in real-time
        $('#keyword_pool, #secondary_keywords').on('input', function () {
            var $textarea = $(this);
            var $counter = $textarea.siblings('.keyword-counter').find('.count');
            var keywords = $textarea.val().split('\n').filter(function (line) { return line.trim().length > 0; });
            $counter.text(keywords.length);
        });

        // AJAX form submission for auto-poster settings
        $('form.codrva-inkflow-form').on('submit', function (e) {
            e.preventDefault();

            // Validation
            if (!$('#keyword_pool').val().trim()) {
                alert('Please enter at least one keyword in the Primary Keywords Pool.');
                return false;
            }
            if ($('input[name="tone_pool[]"]:checked').length === 0) {
                alert('Please select at least one writing tone.');
                return false;
            }
            if ($('input[name="formats[]"]:checked').length === 0) {
                alert('Please select at least one content format.');
                return false;
            }

            var $form = $(this);
            var $btn = $form.find('button[name="save_auto_settings"]');
            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Saving...');

            var formData = $form.serializeArray();
            formData.push({ name: 'action', value: 'codrva_inkflow_save_auto_settings' });
            formData.push({ name: 'nonce', value: codrvaInkflowAjax.nonce });
            // Handle the toggle switch correctly
            if ($('#toggle-auto-posting').is(':checked')) {
                formData.push({ name: 'auto_posting_enabled', value: 'on' });
            }

            $.post(codrvaInkflowAjax.ajaxUrl, formData)
                .done(function (response) {
                    if (response.success) {
                        showAutoNotice('Auto-Posting settings saved successfully!', 'success');
                    } else {
                        showAutoNotice('Failed to save settings: ' + response.data.message, 'error');
                    }
                })
                .fail(function () { showAutoNotice('An AJAX error occurred.', 'error'); })
                .always(function () { $btn.prop('disabled', false).html(originalHtml); });
        });

        function showAutoNotice(message, type) {
            $('.codrva-inkflow-notice').remove();
            var notice = $('<div class="codrva-inkflow-notice ' + type + '"><p>' + message + '</p></div>').hide();
            $('.codrva-inkflow-form-actions').after(notice);
            notice.fadeIn();
            if (type === 'success') {
                setTimeout(function () { notice.fadeOut(function () { $(this).remove(); }); }, 5000);
            }
        }
    }

    /**
     * Initializes functionality for the Logs page.
     */
    function initLogsPage() {

        // Filter and search functionality
        function filterLogs() {
            var level = $('#filter-level').val().toUpperCase();
            var search = $('#filter-search').val().toLowerCase();
            var visibleCount = 0;

            $('.modern-log-entry').each(function () {
                var $entry = $(this);
                var entryLevel = $entry.find('.level-text').text().toUpperCase();
                var entryText = $entry.find('.log-message').text().toLowerCase();

                var levelMatch = (level === '' || entryLevel === level);
                var searchMatch = (search === '' || entryText.indexOf(search) !== -1);

                if (levelMatch && searchMatch) {
                    $entry.show();
                    visibleCount++;
                } else {
                    $entry.hide();
                }
            });
            $('.log-count .count-badge').text(visibleCount);
        }

        $('#filter-level, #filter-search').on('change keyup', filterLogs);

        // Expand/collapse log entries - click anywhere on the header row
        $(document).on('click', '.log-entry-header', function () {
            var $entry = $(this).closest('.modern-log-entry');
            $entry.toggleClass('expanded');
            $entry.find('.log-expand-btn .dashicons').toggleClass('dashicons-arrow-down-alt2 dashicons-arrow-up-alt2');
            // Toggle content visibility
            $entry.find('.log-entry-content').slideToggle(200);
        });

        // Refresh button
        $('#refresh-logs').on('click', function () {
            location.reload();
        });
    }

    // Universal card expand/collapse functionality for all admin pages
    function initCardExpandCollapse() {

        // Card expand/collapse functionality
        $(document).on('click', '.card-toggle-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();

            var $btn = $(this);
            var targetId = $btn.data('target');
            var $content = $('#' + targetId);

            if (!$content.length) {
                // Card content not found for target
                return;
            }

            // Toggle collapsed state
            var isCollapsed = $btn.hasClass('collapsed');

            if (isCollapsed) {
                // Expand
                $btn.removeClass('collapsed');
                $content.slideDown(200);

                // Store state
                localStorage.setItem('codrva_inkflow_card_' + targetId, 'expanded');
            } else {
                // Collapse
                $btn.addClass('collapsed');
                $content.slideUp(200);

                // Store state
                localStorage.setItem('codrva_inkflow_card_' + targetId, 'collapsed');
            }
        });

        // Restore card states from localStorage
        $('.card-toggle-btn').each(function () {
            var $btn = $(this);
            var targetId = $btn.data('target');
            var savedState = localStorage.getItem('codrva_inkflow_card_' + targetId);

            // Default to expanded, only collapse if explicitly saved as collapsed
            if (savedState === 'collapsed') {
                var $content = $('#' + targetId);

                $btn.addClass('collapsed');
                $content.hide();
            }
        });
    }

    // Settings page functionality
    function initSettingsPage() {

        // Force AI Providers tab to be active on page load if no tab parameter
        var urlParams = new URLSearchParams(window.location.search);
        if (!urlParams.get('tab')) {
            // Clear any stored tab preference when accessing settings without tab parameter
            localStorage.removeItem('codrva-inkflow-active-tab');

            // Ensure AI Providers tab is active
            $('.codrva-inkflow-tab-nav button').removeClass('active');
            $('.codrva-inkflow-tab-content').removeClass('active').css('display', 'none');

            $('.codrva-inkflow-tab-nav button[data-tab="ai-providers"]').addClass('active');
            $('#ai-providers').addClass('active').css('display', 'block');
        }

        // Check URL for tab parameter and switch to that tab
        function checkUrlTab() {
            var urlParams = new URLSearchParams(window.location.search);
            var tabParam = urlParams.get('tab');

            if (tabParam) {
                // Remove active class from all tabs
                $('.codrva-inkflow-tab-nav button').removeClass('active');
                $('.codrva-inkflow-tab-content').removeClass('active').css('display', 'none');

                // Activate the specified tab
                $('.codrva-inkflow-tab-nav button[data-tab="' + tabParam + '"]').addClass('active');
                $('#' + tabParam).addClass('active').css('display', 'block');

                // Store in localStorage
                localStorage.setItem('codrva-inkflow-active-tab', tabParam);

                return true; // Indicate that a URL tab was processed
            }

            return false; // No URL tab parameter
        }

        // Initialize tab functionality
        function initTabs() {

            // Clear any existing handlers
            $('.codrva-inkflow-tab-nav button').off('click.tabs');

            // Ensure all tabs are hidden initially
            $('.codrva-inkflow-tab-content').removeClass('active').css('display', 'none');

            // Add click handlers
            $('.codrva-inkflow-tab-nav button').on('click.tabs', function (e) {
                e.preventDefault();

                var tabId = $(this).data('tab');

                // Remove active class from all buttons
                $('.codrva-inkflow-tab-nav button').removeClass('active');
                // Add active class to clicked button
                $(this).addClass('active');

                // Hide all tab content
                $('.codrva-inkflow-tab-content').removeClass('active').css('display', 'none');

                // Show target tab content
                var $targetTab = $('#' + tabId);
                if ($targetTab.length > 0) {
                    $targetTab.addClass('active').css('display', 'block');
                }

                // Store in localStorage
                localStorage.setItem('codrva-inkflow-active-tab', tabId);
            });

            // Activate first tab by default (only if no URL tab was processed)
            if (!checkUrlTab()) {
                // Clear localStorage if coming from main settings page without tab parameter
                var urlParams = new URLSearchParams(window.location.search);
                if (!urlParams.get('tab')) {
                    localStorage.removeItem('codrva-inkflow-active-tab');
                }

                var activeTab = localStorage.getItem('codrva-inkflow-active-tab') || 'ai-providers';
                var $targetButton = $('.codrva-inkflow-tab-nav button[data-tab="' + activeTab + '"]');

                if ($targetButton.length > 0) {
                    $targetButton.trigger('click');
                } else {
                    $('.codrva-inkflow-tab-nav button').first().trigger('click');
                }
            }
        }

        // Verify tab elements exist
        var tabButtons = $('.codrva-inkflow-tab-nav button');
        var tabContents = $('.codrva-inkflow-tab-content');



        // Initialize immediately
        initTabs();

        // LSI API Provider toggle — show/hide relevant API key field
        $('#lsi_api_provider').off('change.lsi').on('change.lsi', function () {
            var provider = $(this).val();
            $('.lsi-api-key-row').hide();
            if (provider === 'textrazor') {
                $('.lsi-textrazor-key').slideDown(200);
            } else if (provider === 'meaningcloud') {
                $('.lsi-meaningcloud-key').slideDown(200);
            }
        });

        // API key visibility toggle
        $('.toggle-visibility').off('click.visibility').on('click.visibility', function (e) {
            e.preventDefault();

            var $input = $(this).siblings('input');
            var $icon = $(this).find('i');

            if ($input.attr('type') === 'password') {
                $input.attr('type', 'text');
                $(this).html('<i class="fas fa-eye-slash"></i>');
            } else {
                $input.attr('type', 'password');
                $(this).html('<i class="fas fa-eye"></i>');
            }
        });

        // Test API connections functionality
        $('#test-connection').off('click.test').on('click.test', function (e) {
            e.preventDefault();

            var $btn = $(this);
            var originalHtml = $btn.html();

            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Testing...');
            $('#form-messages').empty();

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'codrva_inkflow_test_api_connections',
                    nonce: codrvaInkflowAjax.nonce
                },
                success: function (response) {
                    if (response.success) {
                        var results = response.data;
                        var html = '<div class="api-test-results">';
                        html += '<h4>API Connection Test Results:</h4>';

                        if (Object.keys(results).length === 0) {
                            html += '<div class="test-result warning">No enabled providers with API keys to test.</div>';
                        } else {
                            $.each(results, function (provider, result) {
                                var statusClass = result.valid ? 'success' : 'error';
                                var icon = result.valid ? 'dashicons-yes-alt' : 'dashicons-warning';
                                html += '<div class="test-result ' + statusClass + '">';
                                html += '<strong><span class="dashicons ' + icon + '"></span> ' + result.name + ':</strong> ' + result.message;
                                html += '</div>';
                            });
                        }
                        html += '</div>';
                        $('#form-messages').html(html);
                    } else {
                        showNotice('Failed to run tests: ' + (response.data ? response.data.message : 'Unknown error'), 'error');
                    }
                },
                error: function () {
                    showNotice('An AJAX error occurred while testing connections.', 'error');
                },
                complete: function () {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Reset Settings button
        $('#reset-settings').on('click', function (e) {
            e.preventDefault();

            if (!confirm('Are you sure you want to reset all settings to their defaults? This action cannot be undone.')) {
                return;
            }

            var $btn = $(this);
            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Resetting...');

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'codrva_inkflow_reset_settings',
                    nonce: codrvaInkflowAjax.nonce
                },
                success: function (response) {
                    if (response.success) {
                        showNotice(response.data.message, 'success');
                        setTimeout(function () { location.reload(); }, 2000);
                    } else {
                        showNotice('Reset failed: ' + (response.data ? response.data.message : 'Unknown error'), 'error');
                    }
                },
                error: function () {
                    showNotice('An AJAX error occurred while resetting settings.', 'error');
                },
                complete: function () {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Clear Database button
        $('#clear-database').on('click', function (e) {
            e.preventDefault();

            if (!confirm('Are you sure you want to clear all Codrva Inkflow data from the database? This will remove all settings, logs, and feed sources. This action cannot be undone.')) {
                return;
            }

            var $btn = $(this);
            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Clearing...');

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'codrva_inkflow_clear_database',
                    nonce: codrvaInkflowAjax.nonce
                },
                success: function (response) {
                    if (response.success) {
                        showNotice(response.data.message, 'success');
                        setTimeout(function () { location.reload(); }, 2000);
                    } else {
                        showNotice('Clear database failed: ' + (response.data ? response.data.message : 'Unknown error'), 'error');
                    }
                },
                error: function () {
                    showNotice('An AJAX error occurred while clearing the database.', 'error');
                },
                complete: function () {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Form submission handling
        $('#codrva-inkflow-settings-form').on('submit', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            this.noValidate = true;

            var $form = $(this);
            var $submitBtn = $form.find('button[type="submit"]');
            var originalText = $submitBtn.html();

            // Basic validation for number fields
            $form.find('input[type="number"]').each(function () {
                var $input = $(this);
                var val = parseFloat($input.val());
                var min = parseFloat($input.attr('min'));
                var max = parseFloat($input.attr('max'));

                if (isNaN(val)) {
                    $input.val($input.attr('min') || 1);
                } else if (!isNaN(min) && val < min) {
                    $input.val(min);
                } else if (!isNaN
                    (max) && val > max) {
                    $input.val(max);
                }
            });

            $submitBtn.prop('disabled', true).html('<span class="dashicons dashicons-update rotating"></span> Saving...');
            $('#form-messages').empty();

            var formData = $form.serializeArray();
            formData.push({ name: 'action', value: 'codrva_inkflow_save_settings' });
            formData.push({ name: 'nonce', value: codrvaInkflowAjax.nonce });

            $.ajax({
                url: codrvaInkflowAjax.ajaxUrl,
                type: 'POST',
                data: formData,
                success: function (response) {
                    if (response.success) {
                        showNotice('Settings saved successfully!', 'success');
                    } else {
                        showNotice('Failed to save settings: ' + (response.data ? response.data.message : 'Unknown error'), 'error');
                    }
                },
                error: function () {
                    showNotice('An AJAX error occurred.', 'error');
                },
                complete: function () {
                    $submitBtn.prop('disabled', false).html(originalText);
                }
            });
        });

        // Helper function to show notices on the settings page
        function showNotice(message, type) {
            var noticeClass = 'codrva-inkflow-notice ' + type;
            var iconClass = type === 'success' ? 'dashicons-yes-alt' : (type === 'info' ? 'dashicons-info' : 'dashicons-warning');
            var notice = '<div class="' + noticeClass + '" style="margin-top: 16px;"><span class="dashicons ' + iconClass + '"></span>' + message + '</div>';

            $('#form-messages').html(notice);

            setTimeout(function () {
                $('#form-messages').fadeOut(function () { $(this).empty().show(); });
            }, 8000);
        }
    }

    // Initialize page-specific functions based on the body class.
    // NOTE: the admin body class is "{menu-slug}_page_{submenu-slug}". The top-level menu slug
    // was renamed (to "codrva-inkflow"), which changes the prefix, so match on the unique
    // submenu-slug substring ("page_codrva-inkflow-...") to stay rename-proof.
    var pageBodyClass = (document.body && document.body.className) || '';
    if (pageBodyClass.indexOf('page_codrva-inkflow-settings') !== -1) {
        initSettingsPage();
    } else if (pageBodyClass.indexOf('page_codrva-inkflow-feeds') !== -1) {
        initFeedsPage();
    } else if (pageBodyClass.indexOf('page_codrva-inkflow-manual') !== -1) {
        initManualGeneratorPage();
    } else if (pageBodyClass.indexOf('page_codrva-inkflow-auto') !== -1) {
        initAutoPosterPage();
    } else if (pageBodyClass.indexOf('page_codrva-inkflow-logs') !== -1) {
        initLogsPage();
    }

    // Initialize universal functionalities
    initCardExpandCollapse();
});