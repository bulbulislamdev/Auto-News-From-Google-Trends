<?php
/**
 * Plugin Name:       Auto News From Google Trends
 * Plugin URI:        https://getyrwebsite.com/
 * Description:       Automatically creates news posts from Google Trends using the official RSS feed. It fetches trends, finds related news, writes a unique article using Gemini, generates a featured image with Imagen, and publishes it with full SEO optimization.
 * Version:           1.5.0
 * Author:            Your Name
 * Author URI:        https://example.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       auto-news-from-trends
 */

// Security check: Deny direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('Auto_News_From_Trends')) {
    // Main Plugin Class
    class Auto_News_From_Trends {

        private static $instance;
        private $options;

        /**
         * Singleton instance.
         */
        public static function get_instance() {
            if (null === self::$instance) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        /**
         * Constructor.
         */
        private function __construct() {
            $this->options = get_option('anft_settings');
            // Add the admin menu
            add_action('admin_menu', [$this, 'add_admin_menu']);
            // Register settings
            add_action('admin_init', [$this, 'register_settings']);
            // The action hook for our cron job
            add_action('anft_generate_post_event', [$this, 'run_automated_post_generation']);
            // Handle manual run
            add_action('admin_post_anft_manual_run', [$this, 'handle_manual_run']);
            // Add custom cron schedules
            add_filter('cron_schedules', [$this, 'add_custom_cron_schedules']);
        }

        /**
         * Adds custom cron schedules to WordPress.
         */
        public function add_custom_cron_schedules($schedules) {
            $schedules['every_5_minutes'] = [
                'interval' => 300, // 5 minutes in seconds
                'display'  => __('Every 5 Minutes'),
            ];
            $schedules['every_minute'] = [
                'interval' => 60, // 1 minute in seconds
                'display'  => __('Every Minute'),
            ];
            return $schedules;
        }

        /**
         * Logic to run on plugin activation.
         */
        public static function activate() {
            // Don't schedule if it's already scheduled
            if (!wp_next_scheduled('anft_generate_post_event')) {
                // Get frequency from options, default to daily if not set
                $options = get_option('anft_settings');
                $frequency = $options['post_frequency'] ?? 'daily';
                wp_schedule_event(time(), $frequency, 'anft_generate_post_event');
            }
        }

        /**
         * Add the plugin's settings page to the WordPress admin menu.
         */
        public function add_admin_menu() {
            add_menu_page(
                'Auto News Bot',
                'Auto News Bot',
                'manage_options',
                'auto-news-from-trends',
                [$this, 'settings_page_html'],
                'dashicons-rss',
                25
            );
        }

        /**
         * Register the plugin's settings.
         */
        public function register_settings() {
            register_setting('anft_settings_group', 'anft_settings');
        }

        /**
         * Render the HTML for the settings page.
         */
        public function settings_page_html() {
            if (!current_user_can('manage_options')) {
                return;
            }
            ?>
            <div class="wrap">
                <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
                <p>This plugin automatically generates news posts based on the latest Google Trends.</p>

                <form action="options.php" method="post">
                    <?php
                    settings_fields('anft_settings_group');
                    do_settings_sections('auto-news-from-trends');
                    ?>
                    <table class="form-table">
                        <tr valign="top">
                            <th scope="row"><label for="anft_settings[gemini_api_key]">Gemini API Key</label></th>
                            <td>
                                <input type="password" id="anft_settings[gemini_api_key]" name="anft_settings[gemini_api_key]" value="<?php echo esc_attr($this->options['gemini_api_key'] ?? ''); ?>" size="50" />
                                <p class="description">For content and image generation. Get one from Google AI Studio.</p>
                            </td>
                        </tr>
                        <tr valign="top">
                            <th scope="row"><label for="anft_settings[trends_region]">Google Trends Region</label></th>
                            <td>
                                <input type="text" id="anft_settings[trends_region]" name="anft_settings[trends_region]" value="<?php echo esc_attr($this->options['trends_region'] ?? 'US'); ?>" />
                                <p class="description">Enter the two-letter country code (e.g., US, GB, IN).</p>
                            </td>
                        </tr>
                        <tr valign="top">
                            <th scope="row"><label for="anft_settings[post_frequency]">Posting Frequency</label></th>
                            <td>
                                <select id="anft_settings[post_frequency]" name="anft_settings[post_frequency]">
                                    <?php
                                    $schedules = wp_get_schedules();
                                    $current_schedule = $this->options['post_frequency'] ?? 'daily';
                                    foreach ($schedules as $key => $details) {
                                        echo '<option value="' . esc_attr($key) . '" ' . selected($current_schedule, $key, false) . '>' . esc_html($details['display']) . '</option>';
                                    }
                                    ?>
                                </select>
                                <p class="description">How often should the plugin create a new post?</p>
                            </td>
                        </tr>
                         <tr valign="top">
                            <th scope="row"><label for="anft_settings[post_author]">Post Author</label></th>
                            <td>
                                <?php
                                wp_dropdown_users([
                                    'name' => 'anft_settings[post_author]',
                                    'selected' => $this->options['post_author'] ?? 1,
                                ]);
                                ?>
                                <p class="description">Select the author for the generated posts.</p>
                            </td>
                        </tr>
                        <tr valign="top">
                            <th scope="row"><label for="anft_settings[post_category]">Default Post Category</label></th>
                            <td>
                                <?php
                                wp_dropdown_categories([
                                    'show_option_none' => __('Select a category'),
                                    'option_none_value' => 0,
                                    'hide_empty' => 0,
                                    'name' => 'anft_settings[post_category]',
                                    'selected' => $this->options['post_category'] ?? 0,
                                    'hierarchical' => true,
                                ]);
                                ?>
                                <p class="description">Select a default category for posts. The AI will try to pick a better one, but will use this as a fallback.</p>
                            </td>
                        </tr>
                    </table>
                    <?php submit_button('Save Settings'); ?>
                </form>

                <hr/>

                <h2>Manual Control</h2>
                <p>Test the plugin by generating a single post right now.</p>
                <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                    <input type="hidden" name="action" value="anft_manual_run">
                    <?php wp_nonce_field('anft_manual_run_nonce'); ?>
                    <?php submit_button('Generate a Post Now'); ?>
                </form>

                 <h2>Activity Log</h2>
                <div id="anft-log" style="height: 300px; overflow-y: scroll; border: 1px solid #ccc; padding: 10px; background: #f9f9f9;">
                    <?php
                    $log = get_option('anft_activity_log', []);
                    if (empty($log)) {
                        echo 'No activity yet.';
                    } else {
                        foreach (array_reverse($log) as $entry) {
                            echo '<strong>' . esc_html($entry['timestamp']) . ':</strong> ' . esc_html($entry['message']) . '<br/>';
                        }
                    }
                    ?>
                </div>
            </div>
            <?php
        }
        
        /**
         * Handles the manual run button submission.
         */
        public function handle_manual_run() {
            if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'anft_manual_run_nonce')) {
                wp_die('Security check failed.');
            }

            if (!current_user_can('manage_options')) {
                wp_die('You do not have permission to do this.');
            }

            $this->log_activity('Manual run triggered by user.');
            $this->run_automated_post_generation();

            // Redirect back to the settings page with a success message
            wp_redirect(add_query_arg('anft_manual_run_result', 'success', admin_url('admin.php?page=auto-news-from-trends')));
            exit;
        }


        /**
         * The core function that runs on schedule to generate a post.
         */
        public function run_automated_post_generation() {
            $this->log_activity('Cron job started.');

            // 1. Fetch Google Trends
            $trends = $this->fetch_google_trends();
            if (is_wp_error($trends) || empty($trends)) {
                $this->log_activity('Error fetching Google Trends or no trends found. ' . ($trends ? $trends->get_error_message() : ''));
                return;
            }
            $this->log_activity('Successfully fetched ' . count($trends) . ' trends via RSS.');

            // Shuffle trends to ensure variety and avoid picking the same top trend every time.
            shuffle($trends);
            $this->log_activity('Shuffled trends to ensure variety.');

            // 2. Find a trend that hasn't been posted about
            $trend_topic = '';
            foreach ($trends as $trend) {
                if (!$this->has_been_posted($trend)) {
                    $trend_topic = $trend;
                    break;
                }
            }

            if (empty($trend_topic)) {
                $this->log_activity('No new trends to post about. All fetched trends have been covered recently.');
                return;
            }
            $this->log_activity("Selected new trend: '{$trend_topic}'");

            // 3. Fetch news articles for the trend
            $news_articles = $this->fetch_news_for_trend($trend_topic);
            if (is_wp_error($news_articles) || empty($news_articles)) {
                $this->log_activity('Could not fetch news articles for the trend. ' . ($news_articles ? $news_articles->get_error_message() : ''));
                return;
            }
            $this->log_activity('Fetched ' . count($news_articles) . ' related news articles.');

            // 4. Generate content with Gemini
            $generated_content = $this->generate_content_with_gemini($trend_topic, $news_articles);
            if (is_wp_error($generated_content)) {
                $this->log_activity('Error generating content with Gemini: ' . $generated_content->get_error_message());
                return;
            }
            $this->log_activity('Successfully generated post content and SEO metadata.');

            // 5. Generate image
            $image_base64 = $this->generate_image_with_gemini_flash_preview($generated_content['meta_title']);
            if (is_wp_error($image_base64)) {
                $this->log_activity('Error generating image: ' . $image_base64->get_error_message());
                // We can decide to post without an image or skip. Let's skip for now.
                return;
            }
            $this->log_activity('Successfully generated a featured image.');

            // 6. Create the post
            $post_id = $this->create_post($generated_content, $image_base64, $trend_topic);
            if (is_wp_error($post_id)) {
                $this->log_activity('Error creating WordPress post: ' . $post_id->get_error_message());
            } else {
                $this->log_activity("Successfully created new post with ID: {$post_id}.");
            }
        }

        /**
         * Fetches daily trending searches from Google Trends RSS feed.
         */
        private function fetch_google_trends() {
            // Include WordPress's feed processing functions
            if (!function_exists('fetch_feed')) {
                include_once(ABSPATH . WPINC . '/feed.php');
            }

            $region = !empty($this->options['trends_region']) ? $this->options['trends_region'] : 'US';
            // Use the new RSS feed URL provided by the user
            $rss_url = "https://trends.google.com/trending/rss?geo={$region}";

            // Fetch the feed using WordPress's built-in function
            $feed = fetch_feed($rss_url);

            if (is_wp_error($feed)) {
                return new WP_Error('feed_error', 'Failed to fetch Google Trends RSS feed: ' . $feed->get_error_message());
            }

            // Get the total number of items in the feed, up to a max of 20.
            $maxitems = $feed->get_item_quantity(20); 

            // If there are no items, return an error.
            if ($maxitems === 0) {
                return new WP_Error('no_trends', 'No trends found in the RSS feed.');
            }

            $trends = [];
            // Loop through each feed item and get the title
            foreach ($feed->get_items(0, $maxitems) as $item) {
                $trends[] = $item->get_title();
            }
            
            return $trends;
        }

        /**
         * Fetches news articles for a given keyword using the Gemini API for searching.
         */
        private function fetch_news_for_trend($trend_topic) {
            // We will ask Gemini to act as a news search engine.
            $api_key = $this->options['gemini_api_key'];
            if (empty($api_key)) {
                return new WP_Error('api_key_missing', 'Gemini API key is not set.');
            }

            $prompt = "Find the top 3 most relevant and recent news headlines and a one-sentence summary for each about the topic: '{$trend_topic}'. Return the result as a JSON array like this: [{\"title\": \"...\", \"summary\": \"...\"}, ...]";
            
            // Updated model name to gemini-2.5-flash as requested.
            $api_url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$api_key}";
            
            $body = [
                'contents' => [
                    ['parts' => [['text' => $prompt]]]
                ]
            ];

            $response = wp_remote_post($api_url, [
                'headers' => ['Content-Type' => 'application/json'],
                'body' => json_encode($body),
                'timeout' => 60,
            ]);

            if (is_wp_error($response)) {
                $this->log_activity("WP_Error when fetching news from Gemini: " . $response->get_error_message());
                return $response;
            }

            $raw_response_body = wp_remote_retrieve_body($response);
            $this->log_activity("Raw response from Gemini for news articles: " . $raw_response_body);

            $response_body = json_decode($raw_response_body, true);

            // Check for API-level errors from Gemini
            if (isset($response_body['error'])) {
                $error_message = $response_body['error']['message'] ?? 'Unknown Gemini API error.';
                $this->log_activity("Gemini API returned an error: " . $error_message);
                return new WP_Error('gemini_api_error', 'Gemini API returned an error: ' . $error_message);
            }

            if (isset($response_body['candidates'][0]['content']['parts'][0]['text'])) {
                $text = $response_body['candidates'][0]['content']['parts'][0]['text'];
                $this->log_activity("Text content received from Gemini: " . $text);

                // **FIXED**: More robust JSON extraction to handle conversational preambles.
                // Find the start of the JSON array '[' and the end ']'
                $start_pos = strpos($text, '[');
                $end_pos = strrpos($text, ']');

                if ($start_pos !== false && $end_pos !== false) {
                    // Extract the JSON string including the brackets
                    $json_string = substr($text, $start_pos, $end_pos - $start_pos + 1);
                    $articles = json_decode($json_string, true);

                    if (json_last_error() === JSON_ERROR_NONE && is_array($articles)) {
                        $this->log_activity("Successfully parsed news articles from Gemini response.");
                        return $articles;
                    } else {
                        $this->log_activity("Failed to parse extracted JSON string. JSON Error: " . json_last_error_msg());
                    }
                } else {
                     $this->log_activity("Could not find JSON array brackets in the Gemini response text.");
                }
            } else {
                $this->log_activity("Could not find expected text part in Gemini response structure.");
            }
            
            return new WP_Error('api_error', 'Could not parse news articles from Gemini response.');
        }

        /**
         * Generates a unique, plagiarism-free news post using Gemini.
         */
        private function generate_content_with_gemini($trend_topic, $articles) {
            $api_key = $this->options['gemini_api_key'];
            if (empty($api_key)) {
                return new WP_Error('api_key_missing', 'Gemini API key is not set.');
            }

            $article_context = '';
            foreach ($articles as $article) {
                $article_context .= "Title: {$article['title']}\nSummary: {$article['summary']}\n\n";
            }

            // **UPDATED PROMPT**: Now asks for a parent category.
            $prompt = "You are an expert news journalist and SEO specialist. Your task is to write a high-quality, plagiarism-free news article about the topic: '{$trend_topic}'. Use the following article summaries for context, but do not copy from them directly. The article should be well-structured with headings and paragraphs, engaging, and at least 400 words long.
            
            After writing the article, provide a complete JSON object with the following keys: 'post_content', 'meta_title', 'meta_description', 'focus_keyphrase', 'tags', 'category_name', 'parent_category_name'.
            - 'post_content': The full HTML content of the article.
            - 'meta_title': A catchy, SEO-optimized title, 60 characters max.
            - 'meta_description': An SEO-optimized meta description, 160 characters max.
            - 'focus_keyphrase': The single most important keyword for this article.
            - 'tags': A JSON array of 5-7 related keywords or synonyms.
            - 'category_name': The single most specific category for this article (e.g., 'NBA Basketball').
            - 'parent_category_name': The single broader, more general parent category for this article (e.g., 'Sports').

            Here is the context:\n{$article_context}";

            // Updated model name to gemini-2.5-flash as requested.
            $api_url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$api_key}";
            
            $body = [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => [
                    'response_mime_type' => 'application/json',
                ],
            ];

            $response = wp_remote_post($api_url, [
                'headers' => ['Content-Type' => 'application/json'],
                'body' => json_encode($body),
                'timeout' => 120, // Increased timeout for content generation
            ]);

            if (is_wp_error($response)) {
                return $response;
            }

            $response_body = json_decode(wp_remote_retrieve_body($response), true);
            
            if (isset($response_body['candidates'][0]['content']['parts'][0]['text'])) {
                $content = json_decode($response_body['candidates'][0]['content']['parts'][0]['text'], true);
                if (json_last_error() === JSON_ERROR_NONE && isset($content['post_content'])) {
                    return $content;
                }
            }
            
            return new WP_Error('api_error', 'Could not parse generated content from Gemini response.');
        }

        /**
         * Generates a featured image using the Gemini 2.0 Flash Preview model.
         */
        private function generate_image_with_gemini_flash_preview($title) {
            $api_key = $this->options['gemini_api_key'];
            if (empty($api_key)) {
                return new WP_Error('api_key_missing', 'Gemini API key is not set.');
            }

            $api_url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash-preview-image-generation:generateContent?key={$api_key}";

            $prompt = "Create a high-quality, photorealistic news-style image that visually represents the following topic: '{$title}'. The image should be suitable as a featured image for a news article. Aspect ratio 16:9.";

            // The request body structure for this model.
            $body = [
                'contents' => [[
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]],
                'generationConfig' => [
                    'responseModalities' => ['TEXT', 'IMAGE']
                ]
            ];

            $response = wp_remote_post($api_url, [
                'headers' => ['Content-Type' => 'application/json'],
                'body' => json_encode($body),
                'timeout' => 90,
            ]);

            if (is_wp_error($response)) {
                return $response;
            }

            $response_body = json_decode(wp_remote_retrieve_body($response), true);
            $this->log_activity("Raw response from Gemini Image Generation: " . wp_remote_retrieve_body($response));

            // The response structure is different. We need to find the part with inlineData.
            if (isset($response_body['candidates'][0]['content']['parts'])) {
                foreach ($response_body['candidates'][0]['content']['parts'] as $part) {
                    if (isset($part['inlineData']['data'])) {
                        return $part['inlineData']['data']; // This is the base64 encoded image
                    }
                }
            }

            return new WP_Error('api_error', 'Could not find image data in Gemini response.');
        }


        /**
         * Creates the WordPress post.
         */
        private function create_post($content, $image_base64, $trend_topic) {
            
            // Determine the category for the post
            $category_id = $this->get_post_category($content);

            $post_data = [
                'post_title'     => wp_strip_all_tags($content['meta_title']),
                'post_content'   => wp_kses_post($content['post_content']),
                'post_status'    => 'publish', // Or 'draft'
                'post_author'    => $this->options['post_author'] ?? 1,
                'post_type'      => 'post',
                'post_category'  => [$category_id],
            ];

            $post_id = wp_insert_post($post_data, true);

            if (is_wp_error($post_id)) {
                return $post_id;
            }

            // Set tags
            if (!empty($content['tags']) && is_array($content['tags'])) {
                wp_set_post_tags($post_id, $content['tags']);
            }

            // **UPDATED**: Enhanced Yoast SEO integration
            if (is_plugin_active('wordpress-seo/wp-seo.php')) {
                // Set SEO Title
                if (!empty($content['meta_title'])) {
                    update_post_meta($post_id, '_yoast_wpseo_title', $content['meta_title']);
                }
                // Set Meta Description
                if (!empty($content['meta_description'])) {
                    update_post_meta($post_id, '_yoast_wpseo_metadesc', $content['meta_description']);
                }
                // Set Focus Keyphrase
                if (!empty($content['focus_keyphrase'])) {
                    update_post_meta($post_id, '_yoast_wpseo_focuskw', $content['focus_keyphrase']);
                }
                // Set Related Keyphrases (as synonyms, available in free Yoast)
                if (!empty($content['tags']) && is_array($content['tags'])) {
                    update_post_meta($post_id, '_yoast_wpseo_focuskw_synonyms', implode(',', $content['tags']));
                }
            }
            
            // For Rank Math
            if (is_plugin_active('seo-by-rank-math/rank-math.php')) {
                update_post_meta($post_id, 'rank_math_title', $content['meta_title']);
                update_post_meta($post_id, 'rank_math_description', $content['meta_description']);
                update_post_meta( $post_id, 'rank_math_focus_keyword', implode( ',', $content['tags'] ) );
            }

            // Upload and set featured image
            if ($image_base64) {
                $this->set_featured_image_from_base64($post_id, $image_base64, $content['meta_title']);
            }
            
            // **FIXED**: Mark the original trend topic as posted, not the meta title.
            $this->mark_as_posted($trend_topic);

            return $post_id;
        }

        /**
         * Determines the category ID. Prefers specific category, then parent, then default. Does not create new categories.
         */
        private function get_post_category($content) {
            $default_category_id = $this->options['post_category'] ?? 0;

            // 1. Check for the specific AI-suggested category
            if (!empty($content['category_name'])) {
                $category_name = sanitize_text_field($content['category_name']);
                $this->log_activity("AI suggested specific category: '{$category_name}'");
                $term = get_term_by('name', $category_name, 'category');
                if ($term) {
                    $this->log_activity("Found existing specific category ID: {$term->term_id}");
                    return $term->term_id; // Use the specific category if it exists
                }
            }

            // 2. If specific category doesn't exist, check for the parent category
            if (!empty($content['parent_category_name'])) {
                $parent_category_name = sanitize_text_field($content['parent_category_name']);
                $this->log_activity("AI suggested parent category: '{$parent_category_name}'");
                $parent_term = get_term_by('name', $parent_category_name, 'category');
                if ($parent_term) {
                    $this->log_activity("Specific category not found. Found and using existing parent category ID: {$parent_term->term_id}");
                    return $parent_term->term_id; // Use the parent category if it exists
                }
            }

            // 3. If neither exist, fall back to the default category from settings
            $this->log_activity("Neither specific nor parent AI-suggested categories exist. Falling back to default category ID: {$default_category_id}");
            return $default_category_id;
        }


        /**
         * Uploads a base64 encoded image and sets it as the featured image.
         */
        private function set_featured_image_from_base64($post_id, $image_base64, $image_name) {
            $upload_dir = wp_upload_dir();
            $image_data = base64_decode($image_base64);
            $filename = sanitize_title($image_name) . '.png';
            $filepath = $upload_dir['path'] . '/' . $filename;

            if (wp_mkdir_p($upload_dir['path'])) {
                $file = fopen($filepath, 'wb');
                fwrite($file, $image_data);
                fclose($file);
            } else {
                return new WP_Error('upload_error', 'Could not create upload directory.');
            }

            $attachment = [
                'post_mime_type' => 'image/png',
                'post_title'     => $image_name,
                'post_content'   => '',
                'post_status'    => 'inherit'
            ];

            // These functions are required for media handling
            if (!function_exists('wp_generate_attachment_metadata')) {
                require_once(ABSPATH . 'wp-admin/includes/image.php');
                require_once(ABSPATH . 'wp-admin/includes/file.php');
                require_once(ABSPATH . 'wp-admin/includes/media.php');
            }

            $attach_id = wp_insert_attachment($attachment, $filepath, $post_id);
            $attach_data = wp_generate_attachment_metadata($attach_id, $filepath);
            wp_update_attachment_metadata($attach_id, $attach_data);
            set_post_thumbnail($post_id, $attach_id);
        }
        
        /**
         * Checks if a post with a similar title has been created recently.
         */
        private function has_been_posted($title) {
            $transient_key = 'anft_posted_' . sanitize_key($title);
            return get_transient($transient_key) !== false;
        }

        /**
         * Marks a title as posted to avoid duplicates.
         */
        private function mark_as_posted($title) {
            $transient_key = 'anft_posted_' . sanitize_key($title);
            // Set transient to expire in 7 days to allow for recurring trends
            set_transient($transient_key, 'posted', 7 * DAY_IN_SECONDS);
        }

        /**
         * Logs activity for debugging purposes.
         */
        private function log_activity($message) {
            $log = get_option('anft_activity_log', []);
            $log[] = [
                'timestamp' => current_time('mysql'),
                'message'   => $message
            ];
            // Keep the log from getting too big
            if (count($log) > 100) {
                $log = array_slice($log, -100);
            }
            update_option('anft_activity_log', $log);
        }
    }

    // Initialize the plugin
    Auto_News_From_Trends::get_instance();

    // Plugin activation and deactivation hooks
    register_activation_hook(__FILE__, ['Auto_News_From_Trends', 'activate']);
    register_deactivation_hook(__FILE__, function() {
        $timestamp = wp_next_scheduled('anft_generate_post_event');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'anft_generate_post_event');
        }
    });
}
