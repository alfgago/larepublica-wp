<?php
// Register the REST route

add_action('rest_api_init', function () {
    register_rest_route('custom/v1', '/import-revistas', [
        'methods'  => 'GET',
        'callback' => 'import_suplementos',
        'permission_callback' => '__return_true', // Adjust for production
    ]);
});

if (defined('WP_CLI') && WP_CLI) {
    /**
     * Import revistas from JSON
     */
    WP_CLI::add_command('revistas import', function ($args, $assoc_args) {

        $json_url = 'https://wpapi.larepublica.net/exportar-revistas.json';
        $json_data = file_get_contents($json_url);

        if (!$json_data) {
            WP_CLI::error("No JSON data found at {$json_url}");
            return;
        }

        $decoded_data = json_decode($json_data, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            WP_CLI::error("Invalid JSON format: " . json_last_error_msg());
            return;
        }

        $results = import_posts_from_json_cli($decoded_data);

        WP_CLI::success("Import completed.");
        WP_CLI::log(print_r($results, true));
    });
}

function import_posts_from_json_cli($posts) {
    $results = [];
    $min_date = strtotime('2024-01-01');

    foreach ($posts as $post_data) {
        $publish_date = $post_data['publish_date'];
        if (strtotime($publish_date) < $min_date) {
            continue;
        }

        $imported_id = $post_data['id'];
        WP_CLI::log("Processing post {$imported_id} …");

        $featured_image = $post_data['featured_image'];
        $gallery        = $post_data['gallery'];
        $excerpt        = $post_data['preview'];
        $slug           = basename($post_data['link']);

        // Find or create author
        if (isset($post_data['author'])) {
            $author_email = $post_data['author']['email'];
            $author_name  = $post_data['author']['name'];
        } else {
            $author_email = 'redaccion@larepublica.net';
            $author_name  = 'Redacción La República';
        }
        $author_id = get_author_id_by_email($author_email, $author_name);

        // Find existing post
        $existing_post = get_page_by_path($slug, OBJECT, 'post') ?: get_post_by_imported_id($imported_id);

        $post_args = [
            'post_title'   => $post_data['title'],
            'post_content' => '',
            'post_excerpt' => $excerpt,
            'post_date'    => $publish_date,
            'post_status'  => 'publish',
            'post_type'    => 'post',
            'post_author'  => $author_id,
        ];

        if ($existing_post) {
            $post_args['ID'] = $existing_post->ID;
            wp_update_post($post_args);
            $post_id = $existing_post->ID;
            WP_CLI::log("→ Updated post {$post_id}");
            $results[] = ['id' => $imported_id, 'status' => 'updated'];
        } else {
            $post_id = wp_insert_post($post_args);
            WP_CLI::log("→ Created post {$post_id}");
            $results[] = ['id' => $imported_id, 'status' => 'created'];
        }

        // Featured image
        if ($featured_image && !get_transient("processed_image_{$featured_image}")) {
            $attachment_id = attach_local_or_remote_image($featured_image, $post_id);
            if ($attachment_id) {
                set_post_thumbnail($post_id, $attachment_id);
                set_transient("processed_image_{$featured_image}", true, HOUR_IN_SECONDS);
                WP_CLI::log("→ Featured image set ({$attachment_id})");
            } else {
                WP_CLI::warning("→ Failed featured image {$featured_image}");
            }
        }

        // ACF fields
        if (function_exists('update_field')) {
            update_field('imported_id', $imported_id, $post_id);
            update_field('bajada', $excerpt, $post_id);

            // Gallery
            $gallery_ids = [];
            $gallery_images = explode(',', $gallery);
            foreach ($gallery_images as $image_url) {
                if (!get_transient("processed_gal_images_{$image_url}")) {
                    $attachment_id = attach_local_or_remote_image($image_url, $post_id);
                    if ($attachment_id) {
                        $gallery_ids[] = $attachment_id;
                        set_transient("processed_gal_images_{$image_url}", true, HOUR_IN_SECONDS);
                        WP_CLI::log("→ Added gallery image {$attachment_id}");
                    } else {
                        WP_CLI::warning("→ Failed gallery image {$image_url}");
                    }
                }
            }
            if (!empty($gallery_ids)) {
                update_field('imagenes_de_revista', $gallery_ids, $post_id);
                WP_CLI::log("→ Gallery updated with " . count($gallery_ids) . " images");
            }
        }

        // Category
        $cat = get_category_by_slug('suplementos');
        if ($cat) {
            wp_set_post_categories($post_id, [$cat->term_id]);
            WP_CLI::log("→ Category 'suplementos' set");
        }

        // Mark processed
        set_transient("processed_posti_{$imported_id}", true, HOUR_IN_SECONDS);
    }

    return $results;
}

function attach_local_or_remote_image($image_url, $post_id) {
    $local_base = ABSPATH . '../origin.larepublica.net/public';
    $relative   = str_replace('https://origin.larepublica.net', '', $image_url);
    $local_path = $local_base . $relative;

    // try local
    if (file_exists($local_path)) {
        $upload_dir = wp_upload_dir();
        $new_path = $upload_dir['path'] . '/' . basename($local_path);

        if (!copy($local_path, $new_path)) {
            WP_CLI::warning("Could not copy {$local_path}");
            return false;
        }

        $filetype = wp_check_filetype(basename($local_path), null);
        $attachment = [
            'guid'           => $upload_dir['url'] . '/' . basename($local_path),
            'post_mime_type' => $filetype['type'],
            'post_title'     => sanitize_file_name(basename($local_path)),
            'post_status'    => 'inherit',
        ];

        $attach_id = wp_insert_attachment($attachment, $new_path, $post_id);
        if (!is_wp_error($attach_id)) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $attach_data = wp_generate_attachment_metadata($attach_id, $new_path);
            wp_update_attachment_metadata($attach_id, $attach_data);
            return $attach_id;
        }
    }

    // fallback: sideload via HTTP
    $id = media_sideload_image($image_url, $post_id, null, 'id');
    return !is_wp_error($id) ? $id : false;
}

// Define the callback function
function import_suplementos(WP_REST_Request $request) {
    if (!function_exists('media_sideload_image')) {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }

    // Fetch JSON data
    $json_data = file_get_contents('https://wpapi.larepublica.net/exportar-revistas.json');
    if (!$json_data) {
        return new WP_Error('no_json_data', 'No JSON data found', ['status' => 404]);
    }

    // Decode the JSON and validate
    $decoded_data = json_decode($json_data, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return new WP_Error('invalid_json', 'Invalid JSON format: ' . json_last_error_msg(), ['status' => 400]);
    }

    // Import posts
    $results = import_posts_from_json($decoded_data);

    return rest_ensure_response([
        'status'  => 'success',
        'message' => 'Import completed.',
        'results' => $results,
    ]);
}

// Import posts from JSON
function import_posts_from_json($posts) {
    $results = [];
    $min_date = strtotime('2022-01-01');

    foreach ($posts as $post_data) {
        $publish_date = $post_data['publish_date'];

        // SKIP if publish_date is before Jan 1, 2025
        if (strtotime($publish_date) < $min_date) {
            continue;
        }

        $imported_id = $post_data['id'];


        // Skip if already processed (use transient for tracking)
        if (get_transient("processed_posti_{$imported_id}")) {
            $results[] = ['id' => $imported_id, 'status' => 'skipped'];
            continue;
        }

        // Extract necessary fields
        $publish_date = $post_data['publish_date'];
        $featured_image = $post_data['featured_image'];
        $gallery = $post_data['gallery'];
        $excerpt = $post_data['preview'];
        $slug = basename($post_data['link']);

        // Find or create the author
        if(isset($post_data['author'])){
            $author_email =  $post_data['author']['email'];
            $author_name = $post_data['author']['name'];
        }else{ 
            $author_email =  'redaccion@larepublica.net';
            $author_name = 'Redacción La República';
        }
        $author_id = get_author_id_by_email($author_email, $author_name);

        // Check if post exists by slug or imported_id
        $existing_post = get_page_by_path($slug, OBJECT, 'post') ?: get_post_by_imported_id($imported_id);

        // Prepare post data
        $post_args = [ 
            'post_title'   => $post_data['title'],
            'post_content' => '', // Content not provided
            'post_excerpt' => $excerpt,
            'post_date'    => $publish_date,
            'post_status'  => 'publish',
            'post_type'    => 'post',
            'post_author'  => $author_id,
        ];

        if ($existing_post) {
            $post_args['ID'] = $existing_post->ID;
            wp_update_post($post_args);
            $post_id = $existing_post->ID;
            $results[] = ['id' => $imported_id, 'status' => 'updated'];
        } else {
            $post_id = wp_insert_post($post_args);
            $results[] = ['id' => $imported_id, 'status' => 'created'];
        }

        // Set featured image
        if ($featured_image && !get_transient("processed_image_{$featured_image}")) {
            $attachment_id = attach_image_to_post($featured_image, $post_id);
            if ($attachment_id) {
                set_post_thumbnail($post_id, $attachment_id);
                set_transient("processed_image_{$featured_image}", true, HOUR_IN_SECONDS);
            }
        }

        // Add ACF fields
        if (function_exists('update_field')) {
            update_field('imported_id', $imported_id, $post_id);
            update_field('bajada', $excerpt, $post_id);

            // Process gallery images
            $gallery_images = explode(',', $gallery);
            $gallery_ids = [];
            /*foreach ($gallery_images as $image_url) {
                if (!get_transient("processed_gal_images_{$image_url}")) {
                    $filename = basename($image_url);
                    $attachment_id = attach_gallery_image($filename, $post_id, $publish_date);
                    if ($attachment_id) {
                        $gallery_ids[] = $attachment_id;
                        set_transient("processed_gal_images_{$image_url}", true, HOUR_IN_SECONDS);
                    }
                }
            }*/
            foreach ($gallery_images as $image_url) {
                if (!get_transient("processed_gal_images_{$image_url}")) {
                    $attachment_id = media_sideload_image($image_url, $post_id, null, 'id');
                    if (!is_wp_error($attachment_id)) {
                        $gallery_ids[] = $attachment_id;
                        set_transient("processed_gal_images_{$image_url}", true, HOUR_IN_SECONDS);
                    } else {
                        error_log("Failed to sideload gallery image: $image_url");
                    }
                }
            }

            update_field('imagenes_de_revista', $gallery_ids, $post_id);
        }

        // Add category
        wp_set_post_categories($post_id, [get_category_by_slug('suplementos')->term_id]);

        // Mark as processed
        set_transient("processed_posti_{$imported_id}", true, HOUR_IN_SECONDS);
    }

    return $results;
}

// Find a post by imported_id
function get_post_by_imported_id($imported_id) {
    $query = new WP_Query([
        'post_type'  => 'post',
        'meta_key'   => 'imported_id',
        'meta_value' => $imported_id,
        'fields'     => 'ids',
    ]);

    return $query->have_posts() ? get_post($query->posts[0]) : null;
}

// Attach image to post
function attach_image_to_post($image_url, $post_id) {
    $image_id = media_sideload_image($image_url, $post_id, null, 'id');
    return !is_wp_error($image_id) ? $image_id : false;
}

function attach_gallery_image($filename, $post_id, $publish_date) {
    $date_parts = explode('-', substr($publish_date, 0, 10));
    $year = $date_parts[0];
    $month = $date_parts[1];

    $upload_dir = wp_upload_dir();
    $baseDir = $upload_dir['basedir'];
    $target_dir = "$baseDir/$year/$month";

    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0755, true);
    }

    $new_path = $target_dir . '/' . $filename;
    $existing_path = ABSPATH . 'wp-content/uploads/suplementos-images/pics/' . $filename;
    
    // Check if the file exists in the old path
    if (file_exists($existing_path)) {
        // Move the file to the new path, replacing if necessary
        if (file_exists($new_path)) {
            unlink($new_path); // Remove the existing file
        }

        // Use copy() and unlink() as a fallback for rename()
        if (!@rename($existing_path, $new_path)) {
            // Try copying and then deleting the source file
            if (!@copy($existing_path, $new_path)) {
                error_log("Failed to copy file from $existing_path to $new_path");
                return false;
            }
            if (!@unlink($existing_path)) {
                error_log("Failed to delete source file after copying: $existing_path");
            }
        }
    } else {
        error_log("File not found in the old path: $existing_path");
        return false; // Skip this image
    }

    // $filetype = wp_check_filetype($new_path);
    $attachment = [
        'guid'           => $upload_dir['baseurl'] . "/$year/$month/" . $filename,
        'post_mime_type' => 'image/jpeg',
        'post_title'     => sanitize_file_name($filename),
        'post_content'   => '',
        'post_status'    => 'inherit',
    ];

    $attach_id = wp_insert_attachment($attachment, $new_path, $post_id);
    if (is_wp_error($attach_id)) {
        error_log("Failed to insert attachment: {$filename}");
        return false;
    }

    $attach_data = wp_generate_attachment_metadata($attach_id, $new_path);
    wp_update_attachment_metadata($attach_id, $attach_data);
    error_log("SUCCESS GALLERY: $attach_id");
    error_log(json_encode($attachment));

    return $attach_id;
}


// Create or get author by email
function get_author_id_by_email($email, $name) {
    $user = get_user_by('email', $email);
    if ($user) {
        return $user->ID;
    }

    $random_password = wp_generate_password();
    $user_id = wp_insert_user([
        'user_login'    => sanitize_user($name),
        'user_email'    => sanitize_email($email),
        'display_name'  => sanitize_text_field($name),
        'user_pass'     => $random_password,
        'role'          => 'author',
    ]);

    return !is_wp_error($user_id) ? $user_id : 0;
}

/**
 * Check if an attachment already exists for the given file path.
 *
 * @param string $file_path The file path to check.
 * @return int|false The attachment ID if it exists, or false otherwise.
 */
function attachment_exists($file_path) {
    global $wpdb;

    $attachment = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT ID FROM $wpdb->posts WHERE guid = %s AND post_type = 'attachment'",
            $file_path
        )
    );

    return $attachment ? $attachment->ID : false;
}








if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('backup_nov_2024_images', function () {
        global $wpdb;

        $backup_folder = ABSPATH . 'nov-2024-bk';
        if (!file_exists($backup_folder)) {
            mkdir($backup_folder, 0755, true);
        }

        // Query November 2024 posts
        $posts = $wpdb->get_results("
            SELECT ID, post_content 
            FROM {$wpdb->posts} 
            WHERE post_type = 'post' 
            AND post_status = 'publish' 
            AND post_date >= '2024-11-01' 
            AND post_date < '2024-12-01'
        ");

        if (!$posts) {
            WP_CLI::log("No posts found for November 2024.");
            return;
        }

        $copied_images = [];

        foreach ($posts as $post) {
            $post_id = $post->ID;

            // Get images from post content
            if (preg_match_all('/<img[^>]+src="([^"]+)"/i', $post->post_content, $matches)) {
                foreach ($matches[1] as $image_url) {
                    $image_path = wp_parse_url($image_url, PHP_URL_PATH);
                    backup_image($image_path, $backup_folder, $copied_images);
                }
            }

            // Get featured image
            $featured_image_id = get_post_thumbnail_id($post_id);
            if ($featured_image_id) {
                $featured_image_path = get_attached_file($featured_image_id);
                backup_image($featured_image_path, $backup_folder, $copied_images);
            }

            // Get ACF field images
            if (function_exists('get_field')) {
                $imagenes_de_revista = get_field('imagenes_de_revista', $post_id);
                if ($imagenes_de_revista && is_array($imagenes_de_revista)) {
                    foreach ($imagenes_de_revista as $image_id) {
                        $image_path = get_attached_file($image_id);
                        backup_image($image_path, $backup_folder, $copied_images);
                    }
                }
            }
        }

        WP_CLI::success("Backup completed. Images copied to {$backup_folder}");
    });
}

function backup_image($image_path, $backup_folder, &$copied_images) {
    if ($image_path && !in_array($image_path, $copied_images)) {
        $file_name = basename($image_path);
        $destination = trailingslashit($backup_folder) . $file_name;

        if (file_exists($image_path)) {
            copy($image_path, $destination);
            WP_CLI::log("Copied: {$file_name}");
            $copied_images[] = $image_path;
        } else {
            WP_CLI::warning("Image not found: {$image_path}");
        }
    }
}


add_action('rest_api_init', function () {
    register_rest_route('custom/v1', '/import-videos', [
        'methods'  => 'GET',
        'callback' => 'import_videos_from_json',
        'permission_callback' => '__return_true', // Adjust for production
    ]);
});

function import_videos_from_json(WP_REST_Request $request) {
    // Load ACF if needed
    if (!function_exists('update_field')) {
        return new WP_Error('acf_missing', 'ACF not loaded', ['status' => 500]);
    }

    $json_url = 'https://wpapi.larepublica.net/exportar-videos.json';
    $json_data = file_get_contents($json_url);
    if (!$json_data) {
        return new WP_Error('no_json_data', 'No JSON data found', ['status' => 404]);
    }

    $decoded = json_decode($json_data, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return new WP_Error('invalid_json', 'Invalid JSON format: ' . json_last_error_msg(), ['status' => 400]);
    }

    // If paginated, use $decoded['data'], otherwise $decoded
    $videos = isset($decoded['data']) ? $decoded['data'] : $decoded;

    $results = [];
    $min_date = strtotime('2025-01-01');

    foreach ($videos as $video) {
        $title = trim($video['qtitle']);
        $url = trim($video['qurl']);
        $publish_date = $video['gmtdate'];

        // Only import videos from 2025 and newer
        if (strtotime($publish_date) < $min_date) {
            $results[] = ['title' => $title, 'status' => 'skipped_old'];
            continue;
        }

        // Check if a video post already exists by title
        $existing = get_page_by_title($title, OBJECT, 'videos');
        if ($existing) {
            $results[] = ['title' => $title, 'status' => 'already_exists'];
            continue;
        }

        // Insert the video post
        $post_id = wp_insert_post([
            'post_type'    => 'videos',
            'post_status'  => 'publish',
            'post_title'   => $title,
            'post_content' => '', // No content, just the ACF field
            'post_date'    => $publish_date,
        ]);

        if (is_wp_error($post_id) || !$post_id) {
            $results[] = ['title' => $title, 'status' => 'error'];
            continue;
        }

        // Save the "url" field with ACF
        update_field('url', $url, $post_id);

        $results[] = ['title' => $title, 'status' => 'imported', 'id' => $post_id];
    }

    return rest_ensure_response([
        'status'  => 'success',
        'imported'=> $results,
    ]);
}
