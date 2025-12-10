<?php


function get_current_next_data_hash() {
    // Append a random param to bust cache (prevents Cloudflare from serving a cached response)
    $url = 'https://www.larepublica.net/api/next-data-hash?nocache=' . uniqid();
    $json = @file_get_contents($url);
    if ($json) {
        $data = json_decode($json, true);
        if (!empty($data['hash'])) return $data['hash'];
    }
    return null;
}

add_action('rest_api_init', function () {
    register_rest_route('custom/v1', '/clear_cf_cache/(?P<id>\d+)', [
        'methods'  => 'GET',
        'callback' => 'clear_cloudflare_multiple_domains_cache',
        'permission_callback' => '__return_true', // Public!
    ]);
});

add_action('save_post', 'ccm_schedule_async_cloudflare_clear', 99, 3);
add_action('transition_post_status', 'ccm_schedule_async_cloudflare_clear_status', 99, 3);

function ccm_schedule_async_cloudflare_clear($post_id, $post, $update) {
    // Prevent autosaves, revisions, etc.
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_revision($post_id)) return;
    ccm_call_clear_cache_api_async($post_id);
}

function ccm_schedule_async_cloudflare_clear_status($new_status, $old_status, $post) {
    if ($new_status === $old_status) return;
    if (wp_is_post_revision($post->ID)) return;
    ccm_call_clear_cache_api_async($post->ID);
}

function ccm_call_clear_cache_api_async($post_id) {
    $url = rest_url('custom/v1/clear_cf_cache/' . $post_id);
    cache_clear_log("Calling $url async.");
    // Non-blocking GET request to trigger cache clear in background
    wp_remote_get($url, [ 'timeout' => 0.01, 'blocking' => false ]);
}


function clear_cloudflare_multiple_domains_cache($request) {
    $post_id = intval($request->get_param('id'));
    sleep(5); // Sleep to ensure the post is fully saved before clearing cache
    try{
        $lock_key = 'cf_cache_lock_' . $post_id;
        if (get_transient($lock_key)) {
            cache_clear_log("Skipping async clear: transient lock for post $post_id.");
            return;
        }
        set_transient($lock_key, 1, 10);

        // Get URLs for the current post/page with cache-busting parameter
        $current_url = rtrim(get_permalink($post_id), '/');
        
        $slug = get_post_field('post_name', $post_id) ?? "";
        $hash = get_current_next_data_hash();
        cache_clear_log('CLEARING: ' . $post_id);

        // Get category slugs for the post
        $categories = get_the_category($post_id);
        $category_slugs = [];
        if (!empty($categories)) {
            foreach ($categories as $category) {
                $category_slugs[] = $category->slug;
            }
        }
        
        // Generate section URLs based on category slugs
        $section_urls = [];
        foreach ($category_slugs as $catslug) {
            $section_urls[] = "https://www.larepublica.net/seccion/$catslug";
            $section_urls[] = "https://www.larepublica.net/_next/data/$hash/seccion/$catslug.json?slug=$catslug";
            $section_urls[] = "https://www.larepublica.net/_next/data/$hash/seccion/$catslug.json";
            $section_urls[] = "https://www.larepublica.net/rss/$catslug.xml";
        }

        
        // Get the post author ID and slug
        $author_id = get_post_field('post_author', $post_id);
        $author_obj = get_user_by('ID', $author_id);
        $author_slug = $author_obj ? $author_obj->user_nicename : ''; $author_urls = [];
        if ($author_slug) {
            $author_urls[] = "https://www.larepublica.net/autor/$author_slug";
            $author_urls[] = "https://www.larepublica.net/_next/data/$hash/autor/$author_slug.json?slug=$author_slug";
            $author_urls[] = "https://www.larepublica.net/_next/data/$hash/autor/$author_slug.json";
        }

        $wpapi_url = "https://wpapi.larepublica.net/wp-json/api/posts/$slug";
        $wpapi_url_id = "https://wpapi.larepublica.net/wp-json/api/posts/$post_id";

        // Replace the domain for staging and production
        $urls = array_merge([
            "https://www.larepublica.net", 
            "https://www.larepublica.net/", 
            "https://www.larepublica.net/_next/data/$hash/index.json",
            "https://www.larepublica.net/seccion/videos", 
            "https://www.larepublica.net/_next/data/$hash/seccion/videos.json",
            "https://wpapi.larepublica.net/wp-json/api/pages/inicio",
            $current_url, // Original domain URL
            $wpapi_url, // WP API URL
            $wpapi_url_id, // WP API URL
            str_replace('https://wpapi.larepublica.net', 'https://www.larepublica.net', $current_url), // Production URL
            "https://www.larepublica.net/noticia/{$post_id}?preview=true",
            "https://www.larepublica.net/noticia/$slug",
            "https://www.larepublica.net/_next/data/$hash/noticia/$post_id.json",
            "https://www.larepublica.net/_next/data/$hash/noticia/$slug.json",
            "https://www.larepublica.net/_next/data/$hash/noticia/$slug.json?slug=$slug",
        ], $section_urls, $author_urls);

        
        
        clear_cf_cache($urls);
        return;
    } catch (Exception $e) {
        // Handle any exceptions that occur during the process
        cache_clear_log('Error clearing Cloudflare cache: ' . $e->getMessage());
    }
}

function clear_cf_cache($urls){   
    // Unwrap if called via async action
    if (is_array($urls) && count($urls) === 1 && is_array($urls[0])) {
        $urls = $urls[0];
    }

    $zone_id = '73a261eb302fb433690a0e183ff3e1c3'; 
    $api_token = 'QHpbyejIPNRDUlC6qFGZzHmZfhcgWY3NvjelLxsj'; 

    // Remove duplicates
    $urls = array_unique($urls);

    // Cloudflare API endpoint
    $endpoint = "https://api.cloudflare.com/client/v4/zones/$zone_id/purge_cache";

    // Split URLs into chunks of 10
    $chunks = array_chunk($urls, 10);
    foreach ($chunks as $i => $batch) {
        cache_clear_log("Purging Cloudflare cache batch #" . ($i + 1) . ": " . implode(', ', $batch));

        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => json_encode(['files' => $batch]),
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            cache_clear_log("Cloudflare batch #" . ($i + 1) . " purge failed: " . $response->get_error_message());
        } else {
            $code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            cache_clear_log("Cloudflare batch #" . ($i + 1) . " purge response: HTTP $code - $body");
        }
        // Optionally, add a small sleep between batches to avoid rate limits:
        sleep(1);
    }

    // --- VERCEL
    $vercel_endpoint = 'https://www.larepublica.net/api/revalidate';
    foreach ($urls as $url) {
        if (strpos($url, 'www.larepublica.net') === false) continue;
        if (str_contains($url, 'wp-json')) continue; // Skip WP REST API URLs
        if (str_contains($url, '/api')) continue; // Skip Next.js API URLs
        if (str_contains($url, '/rss')) continue; // Skip RSS feeds
        if (str_contains($url, '/_next/data/')) continue; // Skip Next.js data URLs

        $parsed_url = parse_url($url);
        cache_clear_log("Vercel revalidate for URL: $url");
        if (!isset($parsed_url['path'])) continue;
        $route = $parsed_url['path'];
        if (isset($parsed_url['query'])) {
            $route .= '?' . $parsed_url['query'];
        }
        $body = json_encode([
            'path' => $route,
            'secret' => '4YCyYgPUP2a5RHFqY7CzRsxGcRbUToyCS8QuZJhivLV2CMwHB5GlO6pJTmUz3mlH'
        ]);
        $vercel_response = wp_remote_post($vercel_endpoint, [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => $body,
            'timeout' => 5,
        ]);
        sleep(1);

        // --- LOGGING FOR VERCEL
        if (is_wp_error($vercel_response)) {
            cache_clear_log("Vercel revalidate failed for $route: " . $vercel_response->get_error_message());
        } else {
            $code = wp_remote_retrieve_response_code($vercel_response);
            $vbody = wp_remote_retrieve_body($vercel_response);
            cache_clear_log("Vercel revalidate success for $route: HTTP $code - $vbody");
        }
    }
}

// Schedule daily cron on 'init'
add_filter('cron_schedules', function($schedules) {
    // Add a 'daily_3am' schedule: 1 day in seconds
    $schedules['daily_9am'] = [
        'interval' => 86400, // 24 hours in seconds
        'display'  => __('Once Daily at 9am')
    ];
    return $schedules;
});

// 2. Schedule for 3am if not already scheduled
add_action('init', function () {
    if (!wp_next_scheduled('daily_cache_clears')) {
        // Calculate next 3am
        $now = current_time('timestamp');
        $tomorrow_9am = strtotime('tomorrow 9:00', $now);
        // If it's before 3am today, set for today 3am, else tomorrow 3am
        if ($now < strtotime('today 9:00', $now)) {
            $first_run = strtotime('today 9:00', $now);
        } else {
            $first_run = $tomorrow_9am;
        }
        wp_schedule_event($first_run, 'daily_9am', 'daily_cache_clears_cron');
    }
});
add_action('daily_cache_clears_cron', 'daily_cache_clears');

function daily_cache_clears(){
    $hash = get_current_next_data_hash();
    $urls = [
        "https://www.larepublica.net", 
        "https://www.larepublica.net/", 
        "https://www.larepublica.net/tipodecambio", 
        "https://www.larepublica.net/_next/data/$hash/tipodecambio.json",
        "https://www.larepublica.net/seccion/videos", 
        "https://www.larepublica.net/_next/data/$hash/seccion/videos.json",
        "https://www.larepublica.net/api/popular-posts?sortby=post_views_24h", 
        "https://www.larepublica.net/api/popular-posts?sortby=post_views_7d", 
        "https://www.larepublica.net/api/popular-posts?sortby=post_views_30d",
        "https://www.larepublica.net/seccion/mas-leido", 
        "https://www.larepublica.net/_next/data/$hash/seccion/mas-leido.json",
        "https://www.larepublica.net/especiales", 
        "https://www.larepublica.net/especiales", 
        "https://www.larepublica.net/_next/data/$hash/seccion/especiales.json",
        "https://www.larepublica.net/suscribase", 
        "https://www.larepublica.net/_next/data/$hash/suscribase.json",
        "https://www.larepublica.net/noticia/carros-electricos-en-costa-rica",
    ];

    // --- Clear for today's posts ---
    $today = date('Y-m-d');
    $args = [
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'date_query'     => [
            [
                'after'     => $today . ' 00:00:00',
                'before'    => $today . ' 23:59:59',
                'inclusive' => true,
            ],
        ],
        'fields'         => 'ids',
        'posts_per_page' => -1,
    ];
    $post_ids = get_posts($args);

    foreach ($post_ids as $post_id) {
        // Get all cache URLs for this post (using your logic)
        $post_urls = get_all_cache_urls_for_post($post_id, $hash);
        $urls = array_merge($urls, $post_urls);
    }

    // Remove duplicates
    $urls = array_unique($urls);

    clear_cf_cache($urls);
}

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('daily_cache_clears', function () {
        daily_cache_clears();
        WP_CLI::success('Ran daily_cache_clears()');
    });
}


// Helper to get all cache URLs for a post (using the same logic as in clear_cloudflare_multiple_domains_cache)
function get_all_cache_urls_for_post($post_id, $hash) {
    $urls = [];

    $current_url = rtrim(get_permalink($post_id), '/');
    $slug = get_post_field('post_name', $post_id) ?? "";

    // Get category slugs for the post
    $categories = get_the_category($post_id);
    $category_slugs = [];
    if (!empty($categories)) {
        foreach ($categories as $category) {
            $category_slugs[] = $category->slug;
        }
    }

    // Generate section URLs based on category slugs
    foreach ($category_slugs as $catslug) {
        $urls[] = "https://www.larepublica.net/seccion/$catslug";
        $urls[] = "https://www.larepublica.net/_next/data/$hash/seccion/$catslug.json?slug=$catslug";
        $urls[] = "https://www.larepublica.net/_next/data/$hash/seccion/$catslug.json";
        $urls[] = "https://www.larepublica.net/rss/$catslug.xml";
    }

    // Author URLs
    $author_id = get_post_field('post_author', $post_id);
    $author_obj = get_user_by('ID', $author_id);
    $author_slug = $author_obj ? $author_obj->user_nicename : '';
    if ($author_slug) {
        $urls[] = "https://www.larepublica.net/autor/$author_slug";
        $urls[] = "https://www.larepublica.net/_next/data/$hash/autor/$author_slug.json?slug=$author_slug";
        $urls[] = "https://www.larepublica.net/_next/data/$hash/autor/$author_slug.json";
    }

    $urls[] = $current_url;
    $urls[] = "https://wpapi.larepublica.net/wp-json/api/posts/$slug";
    $urls[] = "https://wpapi.larepublica.net/wp-json/api/posts/$post_id";
    $urls[] = str_replace('https://wpapi.larepublica.net', 'https://www.larepublica.net', $current_url);
    $urls[] = "https://www.larepublica.net/noticia/{$post_id}?preview=true";
    $urls[] = "https://www.larepublica.net/_next/data/$hash/noticia/$post_id.json";
    $urls[] = "https://www.larepublica.net/_next/data/$hash/noticia/$slug.json";
    $urls[] = "https://www.larepublica.net/_next/data/$hash/noticia/$slug.json?slug=$slug";

    return $urls;
}

function cache_clear_log($message) {
    /*
    $log_file = WP_CONTENT_DIR . '/cache-clear.log'; // This puts the log in wp-content/
    $date = date('Y-m-d H:i:s');
    $entry = "[$date] $message\n";
    file_put_contents($log_file, $entry, FILE_APPEND | LOCK_EX);
    */
}

// use WP_REST_Request;

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('test_cloudflare_cache', function () {
        $now = current_time('timestamp');
        $since = $now - (3 * 24 * 3600); // 3 days ago

        $args = [
            'post_type'      => 'post',
            'post_status'    => ['publish', 'future', 'draft', 'pending', 'private'],
            'posts_per_page' => -1,
            'orderby'        => 'modified',
            'order'          => 'DESC',
            'date_query'     => [
                'after' => date('Y-m-d H:i:s', $since),
                'inclusive' => true,
            ],
            'fields'         => 'ids',
        ];
        $post_ids = get_posts($args);

        if (empty($post_ids)) {
            WP_CLI::success('No posts found modified in the last 3 days.');
            return;
        }

        WP_CLI::log("Found " . count($post_ids) . " posts modified in the last 3 days.");

        foreach ($post_ids as $post_id) {
            WP_CLI::log("Clearing cache for post ID: $post_id");
            // Simulate a REST Request
            // $request = new WP_REST_Request('GET');
            $request->set_param('id', $post_id);
            clear_cloudflare_multiple_domains_cache($request);
            sleep(5); // 5 seconds between each request
        }

        WP_CLI::success("Cloudflare cache clear scheduled for all recent posts.");
    });
}



// Change domain for published post permalinks
add_filter('post_link', function($permalink, $post) {
    return preg_replace('#^https?://[^/]+#', 'https://www.larepublica.net', $permalink);
}, 10, 2);

// Change domain for page permalinks
add_filter('page_link', function($permalink, $post) {
    return preg_replace('#^https?://[^/]+#', 'https://www.larepublica.net', $permalink);
}, 10, 2);

// Change domain for preview links and add timestamp
add_filter('preview_post_link', function($preview_link, $post) {
    $timestamp = time();
    $id = $post->ID;

    // Build the Next.js preview URL with post ID
    $nextjs_url = "https://www.larepublica.net/noticia/{$id}?preview=true";

    return $nextjs_url;
}, 10, 2);

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('cloudflare_clear_recent_posts_cache', function() {
        $now = current_time('timestamp');
        $since = $now - (36 * 3600); // 72 hours ago

        // Get all published or updated posts in the last 72 hours
        $args = [
            'post_type'      => 'post',
            'post_status'    => ['publish', 'future', 'draft', 'pending', 'private'],
            'posts_per_page' => -1,
            'orderby'        => 'modified',
            'order'          => 'DESC',
            'date_query'     => [
                'after' => date('Y-m-d H:i:s', $since),
                'inclusive' => true, 
            ],
            'fields'         => 'ids',
        ];
        $post_ids = get_posts($args);

        if (empty($post_ids)) {
            WP_CLI::success('No posts found modified in the last 72 hours.');
            return;
        }

        WP_CLI::log("Found " . count($post_ids) . " posts modified in the last 72 hours.");

        foreach ($post_ids as $post_id) {
            WP_CLI::log("Clearing cache for post ID: $post_id");
            clear_cloudflare_multiple_domains_cache($post_id);
            // Add sleep if you're worried about async queue overload
            usleep(250000); // 0.25s
        }

        WP_CLI::success("Cloudflare cache clear scheduled for all recent posts.");
    });
}

add_filter('sanitize_title', function($title) {
    // Remove dollar, replace colón with 'c'
    $title = str_replace('$', '', $title);
    $title = str_replace('¢', 'c', $title);
    $title = str_replace('₵', 'c', $title);
    $title = str_replace('₡', 'c', $title);
    return $title;
}, 10, 1);

add_filter('rest_request_before_callbacks', function($response, $handler, $request) {
    // Only affect endpoints that use 'slug'
    $slug = $request->get_param('slug');
    if ($slug) {
        // Clean the slug: remove '$', replace '¢' with 'c'
        $cleaned_slug = str_replace('$', '', $slug);
        $cleaned_slug = str_replace('¢', 'c', $cleaned_slug);
        $cleaned_slug = str_replace('₵', 'c', $cleaned_slug);
        $cleaned_slug = str_replace('%e2%82%b', 'c', $cleaned_slug);
        $request->set_param('slug', $cleaned_slug);
    }
    return $response;
}, 10, 3);


if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('sanitize_slugs', function () {
        global $wpdb;
        // Add all possible unwanted currency characters here
        $currency_chars = ['$', '¢', '₡', '₵', '%e2%82%b'];

        // Edit 'post' to your post type if needed

        $posts = $wpdb->get_results("
            SELECT ID, post_name 
            FROM {$wpdb->posts} 
            WHERE post_type = 'post'
              AND post_date >= '2025-06-06'
            LIMIT 9999
        ");

        foreach ($posts as $post) {
            $old_slug = $post->post_name;
            // Replace ALL unwanted chars with 'c'
            $new_slug = str_replace($currency_chars, ['','c','c','c','c'], $old_slug);
            // Only update if slug actually changes
            if ($new_slug !== $old_slug) {
                $wpdb->update(
                    $wpdb->posts,
                    [ 'post_name' => $new_slug ],
                    [ 'ID' => $post->ID ]
                );
                WP_CLI::log("Updated slug: $old_slug → $new_slug");
            }
        }
        WP_CLI::success("Sanitization done.");
    });
}




function cloudflare_purge_everything() {
    $zone_id = '73a261eb302fb433690a0e183ff3e1c3'; 
    $api_token = 'QHpbyejIPNRDUlC6qFGZzHmZfhcgWY3NvjelLxsj'; 

    if (empty($zone_id) || empty($api_token)) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::error('Cloudflare Zone ID or API Token is missing.');
        }
        return new WP_Error('cf_missing_creds', 'Cloudflare Zone ID or API Token is missing.');
    }

    $endpoint = "https://api.cloudflare.com/client/v4/zones/{$zone_id}/purge_cache";
    $response = wp_remote_post($endpoint, [
        'headers' => [
            'Authorization' => 'Bearer ' . $api_token,
            'Content-Type'  => 'application/json',
        ],
        'body'    => json_encode(['purge_everything' => true]),
        'timeout' => 30,
    ]);

    if (is_wp_error($response)) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::error('Cloudflare purge failed: ' . $response->get_error_message());
        }
        return $response;
    }

    $code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);

    if ($code >= 200 && $code < 300) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::success("Cloudflare purge-everything OK (HTTP {$code}).");
            WP_CLI::log($body);
        }
        return true;
    } else {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::error("Cloudflare purge-everything failed (HTTP {$code}). Body: {$body}");
        }
        return new WP_Error('cf_bad_response', 'Cloudflare purge failed', ['code' => $code, 'body' => $body]);
    }
}

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('cloudflare purge-all', function($args, $assoc_args) {
        // Require --force unless --yes passed via WP-CLI global flag
        if (empty($assoc_args['force'])) {
            WP_CLI::confirm('This will purge ALL cached content for the entire zone (all subdomains). Continue?');
        }
        $result = cloudflare_purge_everything();
        if ($result === true) {
            WP_CLI::success('Purge-everything completed.');
        }
        // WP_CLI::error already handled inside on failure.
    }, [
        'shortdesc' => 'Purge ALL Cloudflare cache for the zone.',
        'longdesc'  => "Purge-everything impacts all subdomains in the zone. Use with caution.\n\nExamples:\n  wp cloudflare purge-all --force\n",
    ]);
}