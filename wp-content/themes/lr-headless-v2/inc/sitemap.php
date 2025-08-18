<?php
/**
 * Custom WordPress API endpoints for sitemap generation
 * Add this code to your theme's functions.php file
 */

// Register custom sitemap API endpoints
add_action('rest_api_init', function () {
    // Posts endpoint
    register_rest_route('sitemap/v1', '/posts', array(
        'methods' => 'GET',
        'callback' => 'sitemap_get_posts',
        'permission_callback' => '__return_true', // Public endpoint
    ));

    // Categories endpoint
    register_rest_route('sitemap/v1', '/categories', array(
        'methods' => 'GET',
        'callback' => 'sitemap_get_categories',
        'permission_callback' => '__return_true', // Public endpoint
    ));

    // Authors endpoint
    register_rest_route('sitemap/v1', '/authors', array(
        'methods' => 'GET',
        'callback' => 'sitemap_get_authors',
        'permission_callback' => '__return_true', // Public endpoint
    ));
});

/**
 * Get posts for sitemap (optimized)
 */
function sitemap_get_posts($request) {
    $page = intval($request->get_param('page')) ?: 1;
    $per_page = intval($request->get_param('per_page')) ?: 10000;
    
    // Limit per_page to prevent memory issues
    $per_page = min($per_page, 10000);
    
    $offset = ($page - 1) * $per_page;
    
    global $wpdb;
    
    // Optimized query to get only the fields we need
    $posts = $wpdb->get_results($wpdb->prepare("
        SELECT 
            post_name as slug,
            post_date as date,
            post_modified as modified
        FROM {$wpdb->posts} 
        WHERE post_status = 'publish' 
        AND post_type = 'post'
        ORDER BY post_date DESC
        LIMIT %d OFFSET %d
    ", $per_page, $offset));
    
    // Add cache headers
    if (!headers_sent()) {
        header('Cache-Control: public, max-age=3600'); // Cache for 1 hour
        header('X-Total-Posts: ' . wp_count_posts()->publish);
    }
    
    return rest_ensure_response($posts);
}

/**
 * Get categories for sitemap (optimized)
 */
function sitemap_get_categories($request) {
    $page = intval($request->get_param('page')) ?: 1;
    $per_page = intval($request->get_param('per_page')) ?: 1000;
    
    // Limit per_page to prevent memory issues
    $per_page = min($per_page, 1000);
    
    $offset = ($page - 1) * $per_page;
    
    global $wpdb;
    
    // Optimized query to get only the fields we need
    $categories = $wpdb->get_results($wpdb->prepare("
        SELECT 
            t.slug,
            tt.count
        FROM {$wpdb->terms} t
        INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
        WHERE tt.taxonomy = 'category'
        AND tt.count > 0
        ORDER BY tt.count DESC
        LIMIT %d OFFSET %d
    ", $per_page, $offset));
    
    // Add cache headers
    if (!headers_sent()) {
        header('Cache-Control: public, max-age=7200'); // Cache for 2 hours
        header('X-Total-Categories: ' . wp_count_terms('category'));
    }
    
    return rest_ensure_response($categories);
}

/**
 * Get authors for sitemap (optimized)
 */
function sitemap_get_authors($request) {
    $page = intval($request->get_param('page')) ?: 1;
    $per_page = intval($request->get_param('per_page')) ?: 1000;
    
    // Limit per_page to prevent memory issues
    $per_page = min($per_page, 1000);
    
    $offset = ($page - 1) * $per_page;
    
    global $wpdb;
    
    // Optimized query to get only authors who have published posts
    $authors = $wpdb->get_results($wpdb->prepare("
        SELECT DISTINCT
            u.user_nicename as slug
        FROM {$wpdb->users} u
        INNER JOIN {$wpdb->posts} p ON u.ID = p.post_author
        WHERE p.post_status = 'publish'
        AND p.post_type = 'post'
        ORDER BY u.user_nicename
        LIMIT %d OFFSET %d
    ", $per_page, $offset));
    
    // Add cache headers
    if (!headers_sent()) {
        header('Cache-Control: public, max-age=7200'); // Cache for 2 hours
        header('X-Total-Authors: ' . count_users()['total_users']);
    }
    
    return rest_ensure_response($authors);
}

/**
 * Add CORS headers for external requests (optional)
 */
add_action('rest_api_init', function() {
    remove_filter('rest_pre_serve_request', 'rest_send_cors_headers');
    add_filter('rest_pre_serve_request', function($value) {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET');
        header('Access-Control-Allow-Credentials: true');
        return $value;
    });
}, 15);

/**
 * Optimize query performance for large datasets
 */
add_action('init', function() {
    // Add database indexes if they don't exist (run once)
    if (!get_option('sitemap_api_indexes_created')) {
        global $wpdb;
        
        // Add index for post queries
        $wpdb->query("
            ALTER TABLE {$wpdb->posts} 
            ADD INDEX IF NOT EXISTS idx_sitemap_posts (post_status, post_type, post_date)
        ");
        
        // Add index for author queries
        $wpdb->query("
            ALTER TABLE {$wpdb->posts} 
            ADD INDEX IF NOT EXISTS idx_sitemap_authors (post_author, post_status, post_type)
        ");
        
        update_option('sitemap_api_indexes_created', true);
    }
});

/**
 * Health check endpoint (optional)
 */
add_action('rest_api_init', function () {
    register_rest_route('sitemap/v1', '/health', array(
        'methods' => 'GET',
        'callback' => function($request) {
            global $wpdb;
            
            $stats = array(
                'status' => 'ok',
                'timestamp' => current_time('mysql'),
                'total_posts' => wp_count_posts()->publish,
                'total_categories' => wp_count_terms('category'),
                'total_authors' => count_users()['total_users'],
                'memory_usage' => memory_get_usage(true),
                'memory_limit' => ini_get('memory_limit'),
            );
            
            return rest_ensure_response($stats);
        },
        'permission_callback' => '__return_true',
    ));
});

/**
 * WordPress Cron Job for Daily Sitemap Regeneration
 * Add this code to your theme's functions.php file
 */

// Register the cron job when WordPress initializes
add_action('init', 'lr_setup_sitemap_cron');

function lr_setup_sitemap_cron() {
    // Check if the cron job is already scheduled
    if (!wp_next_scheduled('lr_regenerate_sitemap_daily')) {
        // Schedule it to run daily at 3:00 AM
        wp_schedule_event(
            strtotime('03:00:00'), // 3 AM
            'daily',
            'lr_regenerate_sitemap_daily'
        );
    }
}

// Hook the actual function to the cron event
add_action('lr_regenerate_sitemap_daily', 'lr_regenerate_sitemap');

function lr_regenerate_sitemap() {
    // Configuration
    $nextjs_url = 'https://www.larepublica.net'; // Your Next.js site URL
    $api_token = '1234567890'; // Same as SITEMAP_REGENERATE_TOKEN
    
    // Log the start of the process
    error_log('[Sitemap Cron] Starting daily sitemap regeneration at ' . date('Y-m-d H:i:s'));
    
    try {
        // Make the HTTP request to your Next.js API
        $response = wp_remote_get($nextjs_url . '/api/regenerate-sitemap?token=' . urlencode($api_token), array(
            'timeout' => 300, // 5 minutes timeout
            'headers' => array(
                'User-Agent' => 'WordPress-Sitemap-Cron/1.0'
            )
        ));
        
        // Check for errors
        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            error_log('[Sitemap Cron] HTTP Error: ' . $error_message);
            
            // Send email notification on error (optional)
            lr_send_sitemap_error_notification('HTTP Error: ' . $error_message);
            return;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        if ($response_code === 200) {
            $data = json_decode($response_body, true);
            
            if ($data && isset($data['success']) && $data['success']) {
                $duration = isset($data['duration']) ? $data['duration'] : 'unknown';
                error_log('[Sitemap Cron] ✅ Sitemap regenerated successfully in ' . $duration);
                
                // Update last successful run timestamp
                update_option('lr_sitemap_last_success', current_time('mysql'));
                update_option('lr_sitemap_last_duration', $duration);
                
                // Send success notification (optional)
                lr_send_sitemap_success_notification($duration);
            } else {
                error_log('[Sitemap Cron] ❌ API returned success=false: ' . $response_body);
                lr_send_sitemap_error_notification('API returned success=false: ' . $response_body);
            }
        } else {
            error_log('[Sitemap Cron] ❌ HTTP Error ' . $response_code . ': ' . $response_body);
            lr_send_sitemap_error_notification('HTTP ' . $response_code . ': ' . $response_body);
        }
        
    } catch (Exception $e) {
        error_log('[Sitemap Cron] Exception: ' . $e->getMessage());
        lr_send_sitemap_error_notification('Exception: ' . $e->getMessage());
    }
}

// Optional: Send email notification on successful regeneration
function lr_send_sitemap_success_notification($duration) {
    $admin_email = get_option('admin_email');
    $site_name = get_bloginfo('name');
    
    $subject = '[' . $site_name . '] Sitemap regenerated successfully';
    $message = "The sitemap has been regenerated successfully.\n\n";
    $message .= "Duration: " . $duration . "\n";
    $message .= "Time: " . current_time('mysql') . "\n";
    $message .= "Site: " . home_url() . "\n\n";
    $message .= "Sitemap URL: " . home_url('/sitemap.xml') . "\n";
    
    // Only send email once per day to avoid spam
    $last_success_email = get_option('lr_sitemap_last_success_email');
    if (!$last_success_email || (time() - strtotime($last_success_email)) > 86400) {
        // wp_mail($admin_email, $subject, $message);
        update_option('lr_sitemap_last_success_email', current_time('mysql'));
    }
}

// Optional: Send email notification on error
function lr_send_sitemap_error_notification($error_message) {
    $admin_email = get_option('admin_email');
    $site_name = get_bloginfo('name');
    
    $subject = '[' . $site_name . '] Sitemap regeneration failed';
    $message = "The sitemap regeneration failed with the following error:\n\n";
    $message .= $error_message . "\n\n";
    $message .= "Time: " . current_time('mysql') . "\n";
    $message .= "Site: " . home_url() . "\n\n";
    $message .= "Please check the logs and fix the issue.\n";
    
    // wp_mail($admin_email, $subject, $message);
}

// Add admin page to monitor sitemap regeneration status
add_action('admin_menu', 'lr_sitemap_admin_menu');

function lr_sitemap_admin_menu() {
    add_options_page(
        'Sitemap Regeneration Status',
        'Sitemap Cron',
        'manage_options',
        'sitemap-cron-status',
        'lr_sitemap_admin_page'
    );
}

function lr_sitemap_admin_page() {
    $last_success = get_option('lr_sitemap_last_success', 'Never');
    $last_duration = get_option('lr_sitemap_last_duration', 'Unknown');
    $next_scheduled = wp_next_scheduled('lr_regenerate_sitemap_daily');
    $next_run = $next_scheduled ? date('Y-m-d H:i:s', $next_scheduled) : 'Not scheduled';
    
    ?>
    <div class="wrap">
        <h1>Sitemap Regeneration Status</h1>
        
        <table class="form-table">
            <tr>
                <th scope="row">Last Successful Run</th>
                <td><?php echo esc_html($last_success); ?></td>
            </tr>
            <tr>
                <th scope="row">Last Duration</th>
                <td><?php echo esc_html($last_duration); ?></td>
            </tr>
            <tr>
                <th scope="row">Next Scheduled Run</th>
                <td><?php echo esc_html($next_run); ?></td>
            </tr>
        </table>
        
        <h2>Manual Trigger</h2>
        <p>You can manually trigger the sitemap regeneration by clicking the button below:</p>
        
        <form method="post" action="">
            <?php wp_nonce_field('lr_manual_sitemap_regeneration'); ?>
            <p>
                <input type="submit" name="trigger_sitemap" class="button-primary" value="Regenerate Sitemap Now" />
            </p>
        </form>
        
        <?php
        // Handle manual trigger
        if (isset($_POST['trigger_sitemap']) && wp_verify_nonce($_POST['_wpnonce'], 'lr_manual_sitemap_regeneration')) {
            echo '<div class="notice notice-info"><p>Sitemap regeneration triggered manually. Check the logs for results.</p></div>';
            
            // Run the regeneration function
            lr_regenerate_sitemap();
        }
        ?>
    </div>
    <?php
}

// Clean up the cron job when the plugin/theme is deactivated
register_deactivation_hook(__FILE__, 'lr_cleanup_sitemap_cron');

function lr_cleanup_sitemap_cron() {
    // Remove the scheduled event
    wp_clear_scheduled_hook('lr_regenerate_sitemap_daily');
}

// Add custom cron schedules if needed (optional)
add_filter('cron_schedules', 'lr_add_custom_cron_schedules');

function lr_add_custom_cron_schedules($schedules) {
    // Add twice daily schedule
    $schedules['twicedaily'] = array(
        'interval' => 12 * HOUR_IN_SECONDS,
        'display' => __('Twice Daily')
    );
    
    // Add every 6 hours schedule
    $schedules['sixhourly'] = array(
        'interval' => 6 * HOUR_IN_SECONDS,
        'display' => __('Every 6 Hours')
    );
    
    return $schedules;
}

// Debug function to check cron status
function lr_debug_cron_status() {
    if (current_user_can('manage_options') && isset($_GET['debug_sitemap_cron'])) {
        echo '<pre>';
        echo "Current time: " . current_time('mysql') . "\n";
        echo "Next scheduled: " . date('Y-m-d H:i:s', wp_next_scheduled('lr_regenerate_sitemap_daily')) . "\n";
        echo "Cron schedules: " . print_r(wp_get_schedules(), true) . "\n";
        echo "All cron jobs: " . print_r(_get_cron_array(), true) . "\n";
        echo '</pre>';
        die();
    }
}
add_action('init', 'lr_debug_cron_status');