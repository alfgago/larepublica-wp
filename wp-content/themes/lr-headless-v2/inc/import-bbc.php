<?php

require_once get_stylesheet_directory() . '/vendor/autoload.php';
use GuzzleHttp\Client;

// Schedule daily cron on 'init'
add_filter('cron_schedules', function($schedules) {
    // Add a 'daily_3am' schedule: 1 day in seconds
    $schedules['daily_3am'] = [
        'interval' => 86400, // 24 hours in seconds
        'display'  => __('Once Daily at 3am')
    ];
    return $schedules;
});

// 2. Schedule for 3am if not already scheduled
add_action('init', function () {
    if (!wp_next_scheduled('bbc_news_mundo_daily_import')) {
        // Calculate next 3am
        $now = current_time('timestamp');
        $tomorrow_3am = strtotime('tomorrow 3:00', $now);
        // If it's before 3am today, set for today 3am, else tomorrow 3am
        if ($now < strtotime('today 3:00', $now)) {
            $first_run = strtotime('today 3:00', $now);
        } else {
            $first_run = $tomorrow_3am;
        }
        wp_schedule_event($first_run, 'daily_3am', 'bbc_news_mundo_daily_import');
    }
});
add_action('bbc_news_mundo_daily_import', 'bbc_import_all_mundo_feeds');

function bbc_import_all_mundo_feeds() {
    $feeds = [
        'mundo-argentina',
        'mundo-chile',
        'mundo-ciencia',
        'mundo-colombia',
        'mundo-coronavirus',
        'mundo-economia',
        'mundo-mexico',
        'mundo-spain',
        'mundo-tecnologia',
        'mundo-united-states',
        'mundo-venezuela',
        'mundo-women'
    ];
    $quantity = 5;
    $category_id = 50; // bbc-news-mundo

    foreach ($feeds as $feed) {
        bbc_import_feed($feed, $quantity, $category_id);
    }
}

function bbc_import_feed($feed, $quantity, $category_id) {

    $client = new Client();

    try {
        if (defined('WP_CLI') && WP_CLI) WP_CLI::warning("Querying $quantity for $feed and $category_id");
        $response = $client->request(
            'GET',
            'https://information-syndication.api.bbc.com/articles',
            [
                'query' => [
                    'api_key'           => '5m2dIWA13CiVtKGASmkZSwzsyYHMxcSy',
                    'feed'              => $feed,
                    'sort'              => 'date_desc',
                    'mixins'            => 'thumbnail_images,summary,body,body_images',
                    'number_of_items'   => $quantity,
                    'twitter_format'    => 'embedded',
                    'youtube_format'    => 'embedded',
                    'instagram_format'  => 'embedded',
                ],
                'timeout' => 60,  
                'verify'  => true 
            ]
        );

        $body = $response->getBody()->getContents();

        $xml = simplexml_load_string($body);
        
        if (!$xml) {
            if (defined('WP_CLI') && WP_CLI) WP_CLI::warning("Invalid XML for feed $feed");
            return;
        }
        if (defined('WP_CLI') && WP_CLI) WP_CLI::warning("XML found for feed $feed");

        $items = $xml->xpath('channel/item');
        if (!$items) {
            if (defined('WP_CLI') && WP_CLI) WP_CLI::warning("No items found for feed $feed");
            return;
        }

        if (defined('WP_CLI') && WP_CLI) WP_CLI::log("Processing feed: $feed (" . count($items) . " items)");

        foreach ($items as $item) {
            // Only import if within last 2 days
            $pub_date = date('Y-m-d', strtotime((string)$item->pubDate));
            if ($pub_date < date('Y-m-d', strtotime('-2 days'))) {
                 if (defined('WP_CLI') && WP_CLI) WP_CLI::log("Skipping old article: " . (string)$item->title);
                 continue;
            }

            $title = (string)$item->title;
            $slug = sanitize_title($title);

            // Build an article array to match insert_article_with_sql expected input
            $article = [
                'title'         => $title,
                'subtitle'      => (string)$item->description,
                'content'       => (string)$item->children('content', true)->encoded,
                'main_category' => ['slug' => 'bbc-news-mundo', 'name' => 'BBC News Mundo'],
                'categories'    => [],
                'tags'          => [ [ 'slug' => $feed, 'name' => $feed ] ],
                'author'        => [
                    'name'        => (string)$item->author ?: 'BBC Mundo',
                    'email'       => '',
                    'description' => '',
                ],
                'preview'       => (string)$item->description,
                'pretitle'      => '',
                'publish_date'  => date('Y-m-d H:i:s', strtotime($item->pubDate)),
                'id'            => md5((string)$item->guid),
                'link'          => (string)$item->guid,
                'images'        => [],
                'featured_image'=> null, // set below
            ];

            // Call your optimized function
            $cached_categories = [ 'bbc-news-mundo' => $category_id ];
            $cached_tags = [ $feed => null ];
            $author_id = 635;


            $post_id = insert_article_with_sql(
                $article['content'],
                $article,
                $author_id,
                $article['images'],
                $article['publish_date'],
                get_gmt_from_date($article['publish_date']),
                $cached_categories,
                $cached_tags,
                $slug
            );

            if (preg_match('/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $article['content'], $matches)) {
                $img_url = $matches[1];

                // Download image to media library
                $tmp = download_url($img_url);
                if (is_wp_error($tmp)) {
                    WP_CLI::warning("Could not download image for post $post_id: " . $tmp->get_error_message());
                    continue;
                }

                $file_array = [
                    'name'     => basename(parse_url($img_url, PHP_URL_PATH)),
                    'tmp_name' => $tmp
                ];

                $attachment_id = media_handle_sideload($file_array, $post_id);
                if (is_wp_error($attachment_id)) {
                    @unlink($tmp);
                    WP_CLI::warning("media_handle_sideload failed for post $post_id: " . $attachment_id->get_error_message());
                    continue;
                }

                // Set as featured image
                set_post_thumbnail($post_id, $attachment_id);
            }

            if ($post_id && !is_wp_error($post_id)) {
                if (defined('WP_CLI') && WP_CLI) WP_CLI::success("Imported: $title (ID: $post_id)");
            } elseif (is_wp_error($post_id)) {
                if (defined('WP_CLI') && WP_CLI) WP_CLI::warning("Error importing: $title - " . $post_id->get_error_message());
            } else {
                if (defined('WP_CLI') && WP_CLI) WP_CLI::log("Skipped or already exists: $title");
            }
        }
    } catch (\Exception $e) {
        if (defined('WP_CLI') && WP_CLI) WP_CLI::warning("Guzzle error for $feed: " . $e->getMessage());
        else error_log("Guzzle error for $feed: " . $e->getMessage());
    }
}

// Optional: manual run via WP-CLI
if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('bbc_import_now', function() {
        bbc_import_all_mundo_feeds();
        WP_CLI::success('BBC Mundo feeds imported.');
    });
}



if (defined('WP_CLI') && WP_CLI) {
    /**
     * Bulk set featured image for BBC News posts from last 15 days.
     *
     * ## EXAMPLES
     *    wp bbcnews set_featured_images
     */
    WP_CLI::add_command('bbcnews_set_featured_images', function() {
        $days = 30;
        $category_slug = 'bbc-news-mundo'; // <-- change if needed

        // Find the category ID
        $cat = get_category_by_slug($category_slug);
        if (!$cat) {
            WP_CLI::error("Category $category_slug not found!");
            return;
        }
        $cat_id = $cat->term_id;

        // Get posts from last $days days in that category
        $args = [
            'cat' => $cat_id,
            'date_query' => [
                ['after' => date('Y-m-d', strtotime("-$days days"))]
            ],
            'posts_per_page' => -1,
            'post_status' => ['publish', 'future', 'draft', 'pending', 'private'],
            'fields' => 'ids',
        ];
        $post_ids = get_posts($args);

        if (empty($post_ids)) {
            WP_CLI::success("No BBC posts found from last $days days.");
            return;
        }

        WP_CLI::log("Found " . count($post_ids) . " posts. Scanning...");

        foreach ($post_ids as $post_id) {
            if (has_post_thumbnail($post_id)) continue;

            $post = get_post($post_id);
            if (!$post) continue;

            // Find first image in content
            if (preg_match('/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $post->post_content, $matches)) {
                $img_url = $matches[1];

                // Download image to media library
                $tmp = download_url($img_url);
                if (is_wp_error($tmp)) {
                    WP_CLI::warning("Could not download image for post $post_id: " . $tmp->get_error_message());
                    continue;
                }

                $file_array = [
                    'name'     => basename(parse_url($img_url, PHP_URL_PATH)),
                    'tmp_name' => $tmp
                ];

                $attachment_id = media_handle_sideload($file_array, $post_id);
                if (is_wp_error($attachment_id)) {
                    @unlink($tmp);
                    WP_CLI::warning("media_handle_sideload failed for post $post_id: " . $attachment_id->get_error_message());
                    continue;
                }

                // Set as featured image
                set_post_thumbnail($post_id, $attachment_id);

                // Optionally remove from content (first only)
                $post_content = preg_replace(
                    '/<img[^>]+src=["\']' . preg_quote($img_url, '/') . '["\'][^>]*>/i',
                    '',
                    $post->post_content,
                    1
                );
                wp_update_post([
                    'ID' => $post_id,
                    'post_content' => $post_content,
                ]);

                WP_CLI::success("Added featured image to post $post_id");
            }
        }

        WP_CLI::success("Done. All posts processed.");
    });
}
