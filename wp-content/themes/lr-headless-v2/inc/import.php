<?php

function custom_add_categories_and_tags($post_id, $article, $cached_categories, $cached_tags) {
    $categories = [];
    $tags = [];

    // Add main_category as a category
    if (!empty($article['main_category'])) {
        $slug = $article['main_category']['slug'];

        if (isset($cached_categories[$slug])) {
            $categories[] = $cached_categories[$slug];
        } else {
            // If not in cache, insert term and update cache
            $main_category = wp_insert_term(
                $article['main_category']['name'],
                'category',
                ['slug' => $slug]
            );

            if (!is_wp_error($main_category)) {
                $categories[] = $main_category['term_id'];
                $cached_categories[$slug] = $main_category['term_id']; // Update cache
            }
        }

        // Set Yoast Primary Category
        if (class_exists('WPSEO_Primary_Term')) {
            $primary_category = new WPSEO_Primary_Term('category', $post_id);
            $primary_category->set_primary_term($categories[0]);
        }
    }

    // Add other categories
    foreach ($article['categories'] as $category) {
        $slug = $category['slug'];

        if (isset($cached_categories[$slug])) {
            $categories[] = $cached_categories[$slug];
        } else {
            $category_term = wp_insert_term($category['name'], 'category', ['slug' => $slug]);

            if (!is_wp_error($category_term)) {
                $categories[] = $category_term['term_id'];
                $cached_categories[$slug] = $category_term['term_id']; // Update cache
            }
        }
    }

    // Add tags
    foreach ($article['tags'] as $tag) {
        $slug = $tag['slug'];

        if (isset($cached_tags[$slug])) {
            $tags[] = $cached_tags[$slug];
        } else {
            $tag_term = wp_insert_term($tag['name'], 'post_tag', ['slug' => $slug]);

            if (!is_wp_error($tag_term)) {
                $tags[] = $tag_term['term_id'];
                $cached_tags[$slug] = $tag_term['term_id']; // Update cache
            }
        }
    }

    // Assign categories and tags to the post
    wp_set_post_terms($post_id, $categories, 'category');
    wp_set_post_terms($post_id, $tags, 'post_tag');
}

function preload_existing_images() {
    global $wpdb;

    // Query all existing imported paths
    $images = $wpdb->get_results("
        SELECT post_id, meta_value as imported_path
        FROM $wpdb->postmeta 
        WHERE meta_key = 'imported_path'
    ");

    $image_lookup = [];
    foreach ($images as $image) {
        // Add lookup by full path
        $image_lookup[$image->imported_path] = $image->post_id;
    }

    // Add a fallback query for filenames if imported_path is not found
    $attachments = $wpdb->get_results("
        SELECT ID, guid
        FROM $wpdb->posts
        WHERE post_type = 'attachment'
    ");

    foreach ($attachments as $attachment) {
        $filename = basename($attachment->guid);

        // Only add to the lookup if not already present
        if (!isset($image_lookup[$filename])) {
            $image_lookup[$filename] = $attachment->ID;
        }
    }

    return $image_lookup;
}


function batch_download_and_import_images($images, $existing_images) {
    $image_ids = [];
    $downloaded_images = [];

    // Batch download all images first
    foreach ($images as $image) {
        $image_path = $image['path'];
        $filename = basename($image_path);
        $local_storage_base = '/srv/vhost/larepu/sites/panel.larepublica.net/storage/app/public';

        // Check for exact match by full path or fallback to filename
        if (isset($existing_images[$image_path])) {
            // Match found by full path
            $image_ids[] = [
                'id' => $existing_images[$image_path],
                'path' => $image_path
            ];
            error_log('FOUND BY IMAGE PATH');
            continue;
        } elseif (isset($existing_images[$filename])) {
            // Match found by filename
            $image_ids[] = [
                'id' => $existing_images[$filename],
                'path' => $image_path
            ];
            error_log('FOUND BY FILENAME');
            continue;
        }

        // Check if the file exists in the local storage
        $local_storage_path = str_replace(
            'https://www.larepublica.net/storage',
            $local_storage_base,
            $image_path
        );

        $upload_dir = wp_upload_dir();
        $year_month_path = date('Y/m', strtotime($image['created_at']));
        $uploads_target_dir = $upload_dir['basedir'] . '/' . $year_month_path;
        $uploads_target_file = $uploads_target_dir . '/' . $filename;

        if (file_exists($local_storage_path)) {
            // Copy from local storage
            wp_mkdir_p($uploads_target_dir); // Ensure the target directory exists

            if (copy($local_storage_path, $uploads_target_file)) {
                // Get attachment metadata
                $attachment_id = wp_insert_attachment([
                    'post_mime_type' => mime_content_type($uploads_target_file),
                    'post_title'     => sanitize_file_name($filename),
                    'post_content'   => '',
                    'post_status'    => 'inherit',
                ], $uploads_target_file);

                if (!is_wp_error($attachment_id)) {
                    $image_ids[] = [
                        'id' => $attachment_id,
                        'path' => $image_path,
                    ];

                    // Update metadata
                    wp_update_attachment_metadata($attachment_id, wp_generate_attachment_metadata($attachment_id, $uploads_target_file));
                    update_field('imported_path', $image_path, $attachment_id);
                    update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($image['alt_text']));

                    //error_log("Copied local file for image ID: $attachment_id from: $local_storage_path");
                    continue;
                } else {
                    error_log("Failed to insert attachment for local file: $local_storage_path");
                }
            } else {
                error_log("Failed to copy local file from: $local_storage_path");
            }
        }
    
        // If no match is found, add to the download queue
        $downloaded_images[] = [
            'url' => $image_path,
            'caption' => $image['caption'],
            'alt_text' => $image['alt_text'],
            'created_at' => $image['created_at']
        ];
    }

    // Process each downloaded image
    foreach ($downloaded_images as $download) {
        $image_id = sideload_image_organized(
            $download['url'],
            $download['caption'],
            $download['alt_text'],
            $download['created_at']
        );

        if (!is_wp_error($image_id)) {
            $image_ids[] = [
                'id' => $image_id,
                'path' => $download['url']
            ];
        }
    }

    return $image_ids;
}

function sideload_image_organized($url, $caption, $alt_text, $created_at) {
    // Parse the date for organizing directories
    $date = DateTime::createFromFormat('Y-m-d\TH:i:s.uZ', $created_at);

    if ($date) {
        $year = $date->format('Y');
        $month = $date->format('m');
    } else {
        error_log("Invalid date format for created_at: $created_at");
        $year = date('Y');
        $month = date('m');
    }

    // Sideload the image to the default location
    $image_id = media_sideload_image($url, 0, $caption, 'id');

    if (!is_wp_error($image_id)) {
        // Get the current file path
        $file_path = get_attached_file($image_id);
        $upload_dir = wp_upload_dir();
        $target_dir = $upload_dir['basedir'] . '/' . $year . '/' . $month;

        // Ensure the target directory exists
        if (!file_exists($target_dir)) {
            wp_mkdir_p($target_dir);
        }

        // Move the file to the desired directory
        $new_file_path = $target_dir . '/' . basename($file_path);
        if (rename($file_path, $new_file_path)) {
            // Update attachment metadata with the new file path
            update_attached_file($image_id, $new_file_path);

            // Update the imported_path field
            if (function_exists('update_field')) {
                $updated = update_field('imported_path', $url, $image_id);
                if ($updated) {
                    error_log("ACF field 'imported_path' updated successfully for image ID: $image_id.");
                } else {
                    error_log("Failed to update ACF field 'imported_path' for image ID: $image_id.");
                }
            }
        } else {
            error_log("Failed to move file to: $new_file_path");
        }

        // Update alt text metadata
        update_post_meta($image_id, '_wp_attachment_image_alt', sanitize_text_field($alt_text));
    } else {
        error_log("Failed to sideload image from URL: $url");
    }

    return $image_id;
}



function custom_import_author($author_data) {
    if (empty($author_data['email'])) {
        return 1; // Default to admin if no email is provided
    }

    $user = get_user_by('email', $author_data['email']);
    if (!$user) {
        // Create the author if they don't exist
        $user_id = wp_insert_user([
            'user_login' => sanitize_user($author_data['name']),
            'user_email' => $author_data['email'],
            'display_name' => $author_data['name'],
            'description' => $author_data['description'],
            'role' => 'author'
        ]);
    } else {
        $user_id = $user->ID;
    }

    return $user_id;
}

function custom_download_image($image_url, $caption, $alt_text, $article_date = "2021-01-01") {
    $date = DateTime::createFromFormat('Y-m-d', $article_date);
    $year = $date->format('Y');
    $month = $date->format('m');

    $image_filename = basename(parse_url($image_url, PHP_URL_PATH));
    $existing_image_id = custom_find_existing_image_by_url($image_url);

    if ($existing_image_id) {
        $current_alt_text = get_post_meta($existing_image_id, '_wp_attachment_image_alt', true);
        $current_caption = wp_get_attachment_caption($existing_image_id);

        if (empty($current_alt_text) && !empty($alt_text)) {
            update_post_meta($existing_image_id, '_wp_attachment_image_alt', sanitize_text_field($alt_text));
        }

        if (empty($current_caption) && !empty($caption)) {
            wp_update_post([
                'ID' => $existing_image_id,
                'post_excerpt' => sanitize_text_field($caption),
            ]);
        }

        return $existing_image_id;
    }

    // Filter the upload directory
    $upload_dir_filter = function ($dirs) use ($year, $month) {
        $dirs['path'] = $dirs['basedir'] . '/' . $year . '/' . $month;
        $dirs['url'] = $dirs['baseurl'] . '/' . $year . '/' . $month;

        if (!file_exists($dirs['path'])) {
            wp_mkdir_p($dirs['path']);
        }

        return $dirs;
    };
    add_filter('upload_dir', $upload_dir_filter);

    $image_id = media_sideload_image($image_url, 0, $caption, 'id');
    remove_filter('upload_dir', $upload_dir_filter);

    if (!is_wp_error($image_id) && $image_id > 0) {
        update_post_meta($image_id, '_wp_attachment_image_alt', sanitize_text_field($alt_text));
        $updated = update_field('imported_path', $image_url, $image_id);

        if ($updated) {
            error_log('ACF field "imported_path" updated successfully.');
        } else {
            error_log('Failed to update ACF field "imported_path".');
        }
    } else {
        error_log('Invalid attachment ID: ' . print_r($image_id, true));
    }

    return $image_id;
}



function custom_set_featured_image($post_id, $featured_image_url, $image_data) {
    // Search for the image in the imported images based on the path
    foreach ($image_data as $image) {
        if ($image['path'] === $featured_image_url) {
            // Set the featured image if a match is found
            set_post_thumbnail($post_id, $image['id']);
            //error_log("Set featured image ID: " . $image['path'] . " for post ID: $post_id");

            break;
        }
    }
}


function custom_import_article_images($images) {
    // Preload existing images into a lookup table
    $existing_images = preload_existing_images();

    // Batch download and import new images
    return batch_download_and_import_images($images, $existing_images);
}

function custom_find_existing_image_by_url($imported_path) {
    global $wpdb;

    // Step 1: Check if the image exists by 'imported_path' custom field
    $query_by_imported_path = $wpdb->prepare("
        SELECT post_id 
        FROM $wpdb->postmeta 
        WHERE meta_key = 'imported_path' 
        AND meta_value = %s
    ", $imported_path);

    $existing_image_id = $wpdb->get_var($query_by_imported_path);

    // Step 2: If not found by imported_path, check by filename in the 'guid' (URL of the attachment)
    if (!$existing_image_id) {
    	$image_filename = basename(parse_url($imported_path, PHP_URL_PATH));
        $query_by_filename = $wpdb->prepare("
            SELECT ID 
            FROM $wpdb->posts 
            WHERE post_type = 'attachment' 
            AND guid LIKE %s
        ", '%' . $wpdb->esc_like($image_filename));

        $existing_image_id = $wpdb->get_var($query_by_filename);
    }

    return $existing_image_id ? (int) $existing_image_id : false;
}


function custom_replace_content_images($content, $image_data) {
    // Loop through the content to find images and replace them with the imported ones
    foreach ($image_data as $image) {
        $image_url = $image['path'];  // Original image URL from the API
        $image_id = $image['id'];   // Attachment ID in WordPress

        // Get the large size URL if available, otherwise fallback to full size
        $attachment_large_url = wp_get_attachment_image_url($image_id, 'large');
        $attachment_full_url = wp_get_attachment_url($image_id);

        // Use the large URL if available, otherwise fallback to the full URL
        $attachment_url = $attachment_large_url ? $attachment_large_url : $attachment_full_url;

        // Replace the original image URL in the content with the new image tag
        $content = str_replace($image_url, $attachment_url, $content);
        //error_log("REPLACED IMAGE $image_url with $attachment_url");
    }

    return $content;
}

function get_cached_terms($taxonomy) {
    $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);
    $term_cache = [];
    foreach ($terms as $term) {
        $term_cache[$term->slug] = $term->term_id;
    }
    return $term_cache;
}

function fetch_api_data_with_curl($api_url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 120); // timeout in seconds

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        return [
            'status' => 'error',
            'message' => 'cURL request failed',
            'errors' => curl_error($ch),
        ];
    }

    curl_close($ch);

    if ($http_code !== 200) {
        return [
            'status' => 'error',
            'message' => 'API returned an error',
            'http_code' => $http_code,
            'response_body' => $response,
        ];
    }

    return json_decode($response, true);
}


function custom_import_articles_api(WP_REST_Request $request) {
     
    // Fetch the current page from the request, default to 1 if not provided
    $current_page = $request->get_param('page') ? (int) $request->get_param('page') : 1;
    return process_import($current_page);
    
}
function process_import($current_page, $ranges = "2025-01-01&to=2025-12-12"){
    if (!function_exists('media_sideload_image')) {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }


    $api_url = 'https://origin.larepublica.net/api/exportar?from='.$ranges.'&page=' . $current_page;
    $data = fetch_api_data_with_curl($api_url);
    
    if (isset($data['status']) && $data['status'] === 'error') {
        $data = fetch_api_data_with_curl($api_url);
        
        if (isset($data['status']) && $data['status'] === 'error') {
            $data = fetch_api_data_with_curl($api_url);
        
            if (isset($data['status']) && $data['status'] === 'error') {
                return new WP_REST_Response($data, 400);
            }
        }
    }
    
    if (empty($data['data'])) {
        return new WP_REST_Response([
            'status' => 'error',
            'message' => 'No articles found on page ' . $current_page,
            'url' => $api_url,
            'response_body' => $data, // Log the actual body for debugging
        ], 400);
    }

    $success_titles = [];
    $errors = [];
    
    // Fetch all imported IDs once
    $imported_ids = custom_get_all_imported_ids();
    // Continue fetching until we've processed all pages
        wp_defer_term_counting(true);
        wp_defer_comment_counting(true);
        wp_suspend_cache_invalidation(true);
    $cached_categories = get_cached_terms('category');
    $cached_tags = get_cached_terms('post_tag');

    foreach ($data['data'] as $article) {
         // Check if the article has already been imported based on imported_id
        if (in_array($article['id'], $imported_ids)) {
            WP_CLI::warning($article['id']." Already exists");
           continue;
           /* $existing_post_id = $wpdb->get_var($wpdb->prepare("
                SELECT post_id
                FROM $wpdb->postmeta
                WHERE meta_key = 'imported_id'
                AND meta_value = %s
                LIMIT 1
            ", (string)$article['id']));

            if ($existing_post_id && $article['updated_at'] != $article['created_at']) {
            WP_CLI::warning("Updating existing post ID: " . $existing_post_id);

                // Import/update images, update content image URLs
                $image_data = custom_import_article_images($article['images']);
                $content = custom_replace_content_images($article['content'], $image_data);

                wp_update_post([
                    'ID'            => $existing_post_id,
                    'post_title'    => $article['title'],
                    'post_content'  => wp_unslash($content),
                    'post_excerpt'  => $article['subtitle'],
                ]);

                // Update custom meta
                update_post_meta($existing_post_id, 'preview', $article['preview']);
                update_post_meta($existing_post_id, 'pretitle', $article['pretitle']);

                // (NEW) Update featured image if available
                if (!empty($article['featured_image'])) {
                    custom_set_featured_image($existing_post_id, $article['featured_image'], $image_data);
                }

                // (OPTIONAL: If you want tags/categories always in sync)
                custom_add_categories_and_tags($existing_post_id, $article, $cached_categories, $cached_tags);

                $success_titles[] = $article['title'] . ' (updated)';
                WP_CLI::warning("Updated: " . $existing_post_id);
            }
            continue;*/
        }
        
        
        // Check if the article is already being imported using transient
        $transient_key = 'imported_id_' . $article['id'];
        if (get_transient($transient_key)) {
            // $errors[] = 'Almost added duplicate "' . $article['id'];
            continue;
        }
        // Set a transient for this imported ID
        set_transient($transient_key, true, 300); // 5 minute
        
        // Import the article (assuming this function returns the post ID)
        $post_id = custom_import_single_article($article, $cached_categories, $cached_tags);
        $imported_ids[] = $article['id'];
        
        if (is_wp_error($post_id)) {
            $errors[] = 'Error importing article "' . $article['title'] . '": ' . $post_id->get_error_message();
        } else {
            $success_titles[] = $article['title'];
        }
    }

    $last_page = $data['last_page'] ?? $current_page;
    
        wp_defer_term_counting(false);
        wp_defer_comment_counting(false);
        wp_suspend_cache_invalidation(false);

    return new WP_REST_Response([
        'status' => empty($errors) ? 'success' : 'error',
        'message' => 'Batch import for page ' . $current_page . ' completed' . (empty($errors) ? ' successfully' : ' with some errors'),
        'success_titles' => $success_titles,
        'errors' => $errors,
        'last_page' => $last_page,
        'next_page' => $current_page < $last_page ? $current_page + 1 : null, // Indicate if there's another page
    ], 200);
}


function custom_get_all_imported_ids() {
    global $wpdb;

    $imported_ids = $wpdb->get_col("
        SELECT meta_value 
        FROM $wpdb->postmeta 
        WHERE meta_key = 'imported_id'
    ");

    return array_map('intval', $imported_ids); // Convert to an array of integers
}

function custom_import_single_article($article, $cached_categories, $cached_tags) {
    // Import the author
    try{

	    $post_date = date('Y-m-d H:i:s', strtotime($article['publish_date']));
	    $post_date_gmt = get_gmt_from_date($post_date);
	    // Import the author
	    $author_id = custom_import_author($article['author']);
	
	    // Import and attach all images (before content replacement)
    	$image_data = custom_import_article_images($article['images']);
    	
        $content = custom_replace_content_images($article['content'], $image_data);
        
        $url_path = parse_url($article['link'], PHP_URL_PATH); // Get the path portion of the URL
        $slug = basename($url_path);

        $post_id = insert_article_with_sql($content, $article, $author_id, $image_data, $post_date, $post_date_gmt, $cached_categories, $cached_tags, $slug);
        // $post_id = 0;

        if(!$post_id){
            // Insert the article into WordPress
            $post_id = wp_insert_post([
                'post_title'   => $article['title'],
                'post_name'    => $slug,
                'post_content' => wp_unslash($content),
                'post_excerpt' => $article['subtitle'],  // Set subtitle as excerpt
                'post_status'  => 'publish',
                'post_author'  => $author_id,
                'post_date'    => $post_date, // Set the correct publish date
                'post_date_gmt' => $post_date_gmt, // Set the GMT date
                'meta_input'   => [
                    'preview' => $article['preview'],
                    'imported_id' => $article['id'],
                    'pretitle'    => $article['pretitle'],  // ACF field for pretitle
                    'publish_date' => $article['publish_date'], // Store the original publish date
                
                ]
            ]);
        
            // Check for errors
            if (is_wp_error($post_id)) {
                return $post_id; // Return the error
            }
        
            // Add categories, tags, featured image, etc.
            custom_add_categories_and_tags($post_id, $article, $cached_categories, $cached_tags);
        
            // Set featured image if available
            if (!empty($article['featured_image'])) {
                custom_set_featured_image($post_id, $article['featured_image'], $image_data);
            }
        }
	
	    return $post_id; // Return the post ID on success
    } catch (Exception $e) {
        return new WP_Error('import_error', $e->getMessage());
    }
}

function insert_article_with_sql($content, $article, $author_id, $image_data, $post_date, $post_date_gmt, $cached_categories, $cached_tags, $slug) {
    global $wpdb;

    try {
        // *** PREVENT DUPLICATE SLUGS ***
        $existing_id = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = 'post' AND post_status = 'publish' LIMIT 1",
            $slug
        ));
        if ($existing_id) {
            WP_CLI::warning("insert_article_with_sql: Slug '$slug' already exists as post ID $existing_id. Skipping insert.");
            return $existing_id; // Or return $existing_id;
        }

        // Start database transaction
        $wpdb->query('START TRANSACTION');

        // Insert post data directly into wp_posts
        $post_data = [
            'post_title'     => $article['title'],
            'post_content'   => wp_unslash($content),
            'post_excerpt'   => $article['subtitle'],
            'post_status'    => 'publish',
            'post_author'    => $author_id,
            'post_date'      => $post_date,
            'post_date_gmt'  => $post_date_gmt,
            'post_type'      => 'post',
            'comment_status' => 'open',
            'ping_status'    => 'open',
            'post_name'      => $slug, // Add the slug here
        ];
        
        $wpdb->insert($wpdb->posts, $post_data, [
            '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s',
        ]);

        $post_id = $wpdb->insert_id;

        if (!$post_id) {
            error_log('Error inserting article ID');
            throw new Exception('Failed to insert post.');
        }

        // Insert meta data into wp_postmeta
        $meta_data = [
            'preview'      => $article['preview'],
            'imported_id'  => $article['id'],
            'pretitle'     => $article['pretitle'],
            'publish_date' => $article['publish_date'],
        ];

        foreach ($meta_data as $key => $value) {
            $wpdb->insert(
                $wpdb->postmeta,
                [
                    'post_id'    => $post_id,
                    'meta_key'   => $key,
                    'meta_value' => maybe_serialize($value),
                ],
                ['%d', '%s', '%s']
            );
        }

        // Insert categories
        $categories = [];
        if (!empty($article['main_category'])) {
            $slug = $article['main_category']['slug'];

            if (isset($cached_categories[$slug])) {
                $categories[] = $cached_categories[$slug];
            } else {
                $main_category = wp_insert_term(
                    $article['main_category']['name'],
                    'category',
                    ['slug' => $slug]
                );

                if (!is_wp_error($main_category)) {
                    $categories[] = $main_category['term_id'];
                    $cached_categories[$slug] = $main_category['term_id'];
                }
            }
        }

        foreach ($article['categories'] as $category) {
            $slug = $category['slug'];

            if (isset($cached_categories[$slug])) {
                $categories[] = $cached_categories[$slug];
            } else {
                $category_term = wp_insert_term($category['name'], 'category', ['slug' => $slug]);

                if (!is_wp_error($category_term)) {
                    $categories[] = $category_term['term_id'];
                    $cached_categories[$slug] = $category_term['term_id'];
                }
            }
        }

        $tags = [];
        foreach ($article['tags'] as $tag) {
            $slug = $tag['slug'];

            if (isset($cached_tags[$slug])) {
                $tags[] = $cached_tags[$slug];
            } else {
                $tag_term = wp_insert_term($tag['name'], 'post_tag', ['slug' => $slug]);

                if (!is_wp_error($tag_term)) {
                    $tags[] = $tag_term['term_id'];
                    $cached_tags[$slug] = $tag_term['term_id'];
                }
            }
        }

        // Assign categories and tags to post
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->term_relationships} (object_id, term_taxonomy_id)
            SELECT %d, term_id FROM {$wpdb->term_taxonomy}
            WHERE term_id IN (%s)",
            $post_id,
            implode(',', array_merge($categories, $tags))
        ));

        // Set featured image
        if (!empty($article['featured_image'])) {
            foreach ($image_data as $image) {
                if ($image['path'] === $article['featured_image']) {
                    $wpdb->insert(
                        $wpdb->postmeta,
                        [
                            'post_id'    => $post_id,
                            'meta_key'   => '_thumbnail_id',
                            'meta_value' => $image['id'],
                        ],
                        ['%d', '%s', '%d']
                    );
                    break;
                }
            }
        }

        // Commit transaction
        $wpdb->query('COMMIT');

        error_log('Optimized insert success: ' . $post_id);
        return $post_id;
    } catch (Exception $e) {
        $wpdb->query('ROLLBACK');
        error_log('Error inserting article: ' . $e->getMessage());
        return false;
    }
}


add_action('rest_api_init', function () {
    register_rest_route('custom/v1', '/import', [
        'methods' => 'GET',
        'callback' => 'custom_import_articles_api',
    ]);
    register_rest_route('custom/v1', '/single-import', [
        'methods' => 'POST',
        'callback' => 'custom_import_single_article',
        'args' => [
            'article' => [
                'required' => true,
                'validate_callback' => function ($param) {
                    return is_array($param);
                }
            ],
        ]
    ]);
    
});


if (defined('WP_CLI') && WP_CLI) {
    /**
     * Custom WP-CLI command to process imports.
     */
    WP_CLI::add_command('lr_posts_import', function ($args, $assoc_args) {
        $current_page = isset($assoc_args['page']) ? intval($assoc_args['page']) : 1;

        WP_CLI::line("Processing page {$current_page}...");
        
        // Call the process_import function
        $response = process_import($current_page);

        if (is_wp_error($response)) {
            WP_CLI::error("Error on page {$current_page}");
        } else {
            $response_data = $response->get_data();
            if ($response_data['status'] === 'success') {
                $nextPage = $response_data['last_page'];
                WP_CLI::success("Page {$current_page} / {$nextPage} processed successfully.");
                WP_CLI::success(json_encode($response_data['success_titles']));
            } else {
                WP_CLI::warning("Page {$current_page} processed with errors.");
            }
        }

        WP_CLI::success("Import process completed.");
    });
}
if (defined('WP_CLI') && WP_CLI) {
    /**
     * Custom WP-CLI command to process imports.
     */
    WP_CLI::add_command('lr_posts_import2014', function ($args, $assoc_args) {
        $current_page = isset($assoc_args['page']) ? intval($assoc_args['page']) : 1;


        WP_CLI::line("Processing page {$current_page}...");
        
        // Call the process_import function
        $response = process_import($current_page,"1990-01-01&to=2014-01-01");

        if (is_wp_error($response)) {
            WP_CLI::error("Error on page {$current_page}");
        } else {
            $response_data = $response->get_data();
            if ($response_data['status'] === 'success') {
                $nextPage = $response_data['last_page'];
                WP_CLI::success("Page {$current_page} / {$nextPage} processed successfully.");
                WP_CLI::success(json_encode($response_data['success_titles']));
            } else {
                WP_CLI::warning("Page {$current_page} processed with errors.");
            }
        }

        WP_CLI::success("Import process completed.");
    });
}
if (defined('WP_CLI') && WP_CLI) {
    /**
     * Custom WP-CLI command to process imports.
     */
    WP_CLI::add_command('lr_posts_import2024', function ($args, $assoc_args) {
        $current_page = isset($assoc_args['page']) ? intval($assoc_args['page']) : 1;


        WP_CLI::line("Processing page {$current_page}...");
        
        // Call the process_import function
        $response = process_import($current_page,"2025-01-01&to=2025-12-12");

        if (is_wp_error($response)) {
            WP_CLI::error("Error on page {$current_page}");
        } else {
            $response_data = $response->get_data();
            if ($response_data['status'] === 'success') {
                $nextPage = $response_data['last_page'];
                WP_CLI::success("Page {$current_page} / {$nextPage} processed successfully.");
                WP_CLI::success(json_encode($response_data['success_titles']));
            } else {
                WP_CLI::warning("Page {$current_page} processed with errors.");
            }
        }

        WP_CLI::success("Import process completed.");
    });
}



if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('fix-missing-images', 'Fix_Missing_Images_Command');
}

class Fix_Missing_Images_Command {
    public function __invoke($args, $assoc_args) {
        global $wpdb;

        // Get all attachments with imported_path meta
        $attachments = $wpdb->get_results("
            SELECT p.ID, pm.meta_value AS imported_path, p.guid, af.meta_value AS attached_file
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'imported_path'
            LEFT JOIN {$wpdb->postmeta} af ON af.post_id = p.ID AND af.meta_key = '_wp_attached_file'
            WHERE p.post_type = 'attachment'
        ");

        if (empty($attachments)) {
            WP_CLI::success('No attachments with imported_path or attached_file found.');
            return;
        }

        $uploads_dir = wp_upload_dir();

        foreach ($attachments as $attachment) {
            $attachment_id = $attachment->ID;
            $imported_path = $attachment->imported_path;
            $attached_file = $attachment->attached_file;
            $guid = $attachment->guid;

            if(!$imported_path){continue;}

            // Construct the file path using _wp_attached_file if available
            if ($attached_file) {
                $file_path = $uploads_dir['basedir'] . '/' . $attached_file;
            } else {
                // Fallback to resolving the file path from guid
                $file_path = str_replace($uploads_dir['baseurl'], $uploads_dir['basedir'], $guid);
            }

            if (file_exists($file_path)) {
                WP_CLI::log("File exists for attachment ID {$attachment_id}: {$file_path}");
                continue;
            }

            WP_CLI::warning("File missing for attachment ID {$attachment_id}: {$file_path}");
            $local_storage_path = str_replace(
                'https://www.larepublica.net/storage',
                '/srv/vhost/larepu/sites/panel.larepublica.net/storage/app/public',
                $imported_path
            );

            try {
                if (file_exists($local_storage_path)) {
                    // Copy from local storage
                    wp_mkdir_p(dirname($file_path)); // Ensure the target directory exists

                    if (copy($local_storage_path, $file_path)) {
                        WP_CLI::success("Copied local file for attachment ID {$attachment_id} from: {$local_storage_path}");
                    } else {
                        WP_CLI::warning("Failed to copy local file for attachment ID {$attachment_id} from: {$local_storage_path}");
                        $this->download_image_to_path($imported_path, $file_path, $attachment_id);
                    }
                } else {
                    // Download from imported_path
                    $this->download_image_to_path($imported_path, $file_path, $attachment_id);
                }
            } catch (\Exception $e) {
                WP_CLI::error($e->getMessage());
                continue;
            }
        }

        WP_CLI::success('Finished checking and fixing missing images.');
    }

    private function download_image_to_path($image_url, $destination, $attachment_id) {
        // Download the file
        $temp_file = download_url($image_url);

        if (is_wp_error($temp_file)) {
            WP_CLI::error("Failed to download image for attachment ID {$attachment_id} from: {$image_url}");
            return;
        }

        wp_mkdir_p(dirname($destination)); // Ensure the target directory exists

        // Move the file to the destination
        if (!rename($temp_file, $destination)) {
            @unlink($temp_file); // Cleanup temp file on failure
            WP_CLI::warning("Failed to move the file for attachment ID {$attachment_id} to: {$destination}");
            return;
        }

        WP_CLI::success("Downloaded and saved image for attachment ID {$attachment_id} to: {$destination}");
    }
}



if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('fix-misplaced-images', 'fix_misplaced_images');
}
function fix_misplaced_images() {
    global $wpdb;

    $uploads_dir = wp_upload_dir();
    $misplaced_dir = $uploads_dir['basedir'] . '/2024/11/';

    // Query all attachments to check their file paths
    $attachments = $wpdb->get_results("
        SELECT p.ID, p.guid
        FROM {$wpdb->posts} p
        WHERE p.post_type = 'attachment'
    ");

    foreach ($attachments as $attachment) {
        $attachment_id = $attachment->ID;
        $guid = $attachment->guid;

        // Resolve the expected file path
        $file_path = str_replace($uploads_dir['baseurl'], $uploads_dir['basedir'], $guid);
        $file_path = str_replace(
            '/home/257819.cloudwaysapps.com/pghrtjcwxr/public_html/wp-content',
            '/srv/vhost/larepu/sites/wpapi.larepublica.net/wp-content',
            $file_path
        );

        // Check if the file exists in the expected location
        if (file_exists($file_path)) {
            // WP_CLI::log("File already in correct location for attachment ID {$attachment_id}: {$file_path}");
            continue;
        }

        // Search for the file in the misplaced folder
        $filename = basename($file_path);
        $misplaced_file_path = $misplaced_dir . $filename;

        if (file_exists($misplaced_file_path)) {
            // Ensure the correct directory exists
            wp_mkdir_p(dirname($file_path));

            // Move the file to the correct folder
            if (rename($misplaced_file_path, $file_path)) {
                WP_CLI::success("Moved {$attachment_id} from: {$misplaced_file_path} to: {$file_path}");

                // Optionally regenerate attachment metadata
                wp_update_attachment_metadata($attachment_id, wp_generate_attachment_metadata($attachment_id, $file_path));
            } else {
                WP_CLI::error("Failed {$attachment_id} from: {$misplaced_file_path} to: {$file_path}");
            }
        } else {
            WP_CLI::warning("File not found in misplaced folder for attachment ID {$attachment_id}: {$misplaced_file_path}. Need: {$file_path}");
        }
    }

    WP_CLI::success("Finished checking for misplaced images.");
}


if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('cleanup-unassociated-images', 'Cleanup_Unassociated_Images_Command');
}

class Cleanup_Unassociated_Images_Command {
    public function __invoke($args, $assoc_args) {
        global $wpdb;

        $uploads_dir = wp_upload_dir();
        $target_dir = $uploads_dir['basedir'] . '/2024/11/';
        $backup_dir = $uploads_dir['basedir'] . '/2024/11-backup/';

        // Ensure the backup directory exists
        wp_mkdir_p($backup_dir);

        // Get all files in /2024/11/
        $files = glob($target_dir . '*');

        if (empty($files)) {
            WP_CLI::success('No files found in /2024/11.');
            return;
        }

        foreach ($files as $file) {
            if (!is_file($file)) {
                continue; // Skip directories or non-files
            }

            $filename = basename($file);

            // Identify all potential versions of the file
            $base_filename = preg_replace('/-\d+x\d+\.(jpg|jpeg|png|gif)$/i', '', $filename); // Remove resize suffix
            $base_file_ext = pathinfo($base_filename, PATHINFO_EXTENSION);
            $original_file = $base_filename . '.' . $base_file_ext;

            // Search for the original file and all resizes
            $associated = $wpdb->get_var($wpdb->prepare("
                SELECT ID
                FROM {$wpdb->posts}
                WHERE post_type = 'attachment'
                AND guid LIKE %s
            ", '%' . $original_file));

            if ($associated) {
                WP_CLI::log("File or its resizes are associated with attachment ID {$associated}: {$file}");
                continue; // Skip files that are associated
            }

            // If unassociated, move all related files to the backup folder
            $related_files = glob($target_dir . $base_filename . '-*.' . $base_file_ext);
            $related_files[] = $file; // Add the original file to the list

            foreach ($related_files as $related_file) {
                $backup_file_path = $backup_dir . basename($related_file);

                if (rename($related_file, $backup_file_path)) {
                    WP_CLI::success("Moved unassociated file to backup: {$related_file} -> {$backup_file_path}");
                } else {
                    WP_CLI::error("Failed to move file to backup: {$related_file}");
                }
            }
        }

        WP_CLI::success('Finished checking and moving unassociated files.');
    }
}

if (defined('WP_CLI') && WP_CLI) {
    /**
     * WP-CLI command to fix posts with missing slugs.
     */
    WP_CLI::add_command('fix_missing_slugs', function ($args, $assoc_args) {
        global $wpdb;

        $post_type = $assoc_args['post_type'] ?? 'post';
        $batch_size = isset($assoc_args['batch_size']) ? intval($assoc_args['batch_size']) : 100;

        WP_CLI::line("Starting to fix missing slugs for post type: {$post_type}...");

        $offset = 0;
        $total_fixed = 0;

        do {
            // Use the 'posts_where' filter to add the post_name condition
            add_filter('posts_where', function ($where) use ($wpdb) {
                return $where . " AND {$wpdb->posts}.post_name = ''";
            });

            // Query posts without slugs, sorted by oldest first
            $query_args = [
                'post_type'      => $post_type,
                'posts_per_page' => $batch_size,
                'post_status'    => 'any',
                'fields'         => 'ids',
                'orderby'        => 'date',
                'order'          => 'ASC', // Oldest first
                'offset'         => $offset,
            ];

            $post_query = new WP_Query($query_args);

            // Remove the 'posts_where' filter after use
            remove_filter('posts_where', function ($where) use ($wpdb) {
                return $where . " AND {$wpdb->posts}.post_name = ''";
            });

            if (!$post_query->have_posts()) {
                WP_CLI::success("No more posts with missing slugs found.");
                break;
            }

            foreach ($post_query->posts as $post_id) {
                $post = get_post($post_id);

                if (empty($post->post_name)) {
                    // Generate slug from the post title
                    $new_slug = sanitize_title($post->post_title);

                    // Update the post slug with SQL
                    $result = $wpdb->update(
                        $wpdb->posts,
                        ['post_name' => $new_slug],
                        ['ID' => $post_id],
                        ['%s'],
                        ['%d']
                    );

                    if ($result === false) {
                        WP_CLI::warning("Failed to update slug for post ID {$post_id}");
                    } else {
                        WP_CLI::success("Slug updated for post ID {$post_id}: {$new_slug}");
                        $total_fixed++;
                    }
                }
            }

            $offset += $batch_size;

        } while ($post_query->found_posts > $offset); // Continue until all posts are processed

        WP_CLI::success("Finished processing posts. Total slugs fixed: {$total_fixed}");
    });
}


function move_posts_to_category_tano() {
    // Get all posts with the tag "tano"
    $posts = get_posts([
        'tag'        => 'tano',
        'post_type'  => 'post',
        'numberposts'=> -1,
    ]);

    // Get or create the "tano" category
    $category = get_term_by('slug', 'tano', 'category');
    if (!$category) {
        $category = wp_insert_term('tano', 'category');
        if (is_wp_error($category)) {
            return 'Error creating category: ' . $category->get_error_message();
        }
        $category_id = $category['term_id'];
    } else {
        $category_id = $category->term_id;
    }

    // Assign category to posts
    foreach ($posts as $post) {
        wp_set_post_categories($post->ID, [$category_id], true);
    }

    return count($posts) . ' posts updated with category "destino-costa-rica-setiembre-2019".';
}

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('move_posts_to_category_tano', function() {
        $result = move_posts_to_category_tano();
        WP_CLI::success($result);
    });
}

function assign_especial_categories_to_posts() {
    global $wpdb;

    // Fetch all categories regardless of count
    $categories = $wpdb->get_results("
        SELECT term_id, slug 
        FROM {$wpdb->terms} 
        WHERE slug LIKE 'especial-%'
    ");

    if (empty($categories)) {
        return 'No categories with "especial" in the slug found.';
    }

    $updated_posts = 0;

    foreach ($categories as $category) {
        // Find posts with a tag matching the category slug
        $posts = get_posts([
            'tag'         => $category->slug,
            'post_type'   => 'post',
            'numberposts' => -1,
        ]);

        // Assign the category to each post
        foreach ($posts as $post) {
            wp_set_post_categories($post->ID, [$category->term_id], true);
            $updated_posts++;
        }
    }

    return "$updated_posts posts updated with their respective 'especial' categories.";
}


if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('assign_especial_categories', function() {
        $result = assign_especial_categories_to_posts();
        WP_CLI::success($result);
    });
}

function fix_video_url($url) {
    // Trim whitespace just to be safe
    $url = trim($url);

    // If it's empty, just return it
    if (empty($url)) {
        return '';
    }

    // If the string does not contain 'https', assume it's just a raw YouTube ID
    if (strpos($url, 'https') === false) {
        return 'https://www.youtube.com/embed/' . $url;
    }

    // Otherwise, return it as is (it’s already a valid URL)
    return $url;
}


if (defined('WP_CLI') && WP_CLI) {

    WP_CLI::add_command('find_duplicate_posts', function($args, $assoc_args) {
        global $wpdb;

        $min_date = '2022-01-01';

        // Find titles with more than one post after 2016
        $duplicates = $wpdb->get_results($wpdb->prepare("
            SELECT post_title, COUNT(*) as cnt
            FROM {$wpdb->posts}
            WHERE post_type = 'post'
              AND post_status = 'publish'
              AND post_date >= %s
            GROUP BY post_title
            HAVING cnt > 1
        ", $min_date));

        if (empty($duplicates)) {
            WP_CLI::success('No duplicate titles found.');
            return;
        }

        $to_review = [];
        $total_duplicates = 0;
        $total_posts = 0;

        foreach ($duplicates as $dup) {
            $posts = $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_title, post_name, post_date
                 FROM {$wpdb->posts}
                 WHERE post_title = %s
                   AND post_type = 'post'
                   AND post_status = 'publish'
                   AND post_date >= %s
                 ORDER BY ID ASC",
                $dup->post_title, $min_date
            ));

            // Group by base slug (removing -2, -3, etc.)
            $base_map = [];
            foreach ($posts as $post) {
                $base_slug = preg_replace('/-\d+$/', '', $post->post_name);
                $base_map[$base_slug][] = $post;
            }

            foreach ($base_map as $base_slug => $post_group) {
                if (count($post_group) > 1) {
                    $to_review[$base_slug] = $post_group;
                    $total_duplicates++;
                    $total_posts += count($post_group);
                }
            }
        }

        if (empty($to_review)) {
            WP_CLI::success('No posts found with duplicate slugs.');
            return;
        }

        WP_CLI::log("Found {$total_duplicates} duplicate groups with a total of {$total_posts} posts.");
        foreach ($to_review as $base_slug => $posts) {
            WP_CLI::log("Base slug: {$base_slug} (" . count($posts) . " posts)");
            foreach ($posts as $post) {
                WP_CLI::log("  ID: {$post->ID} | Date: {$post->post_date} | Title: {$post->post_title} | Slug: {$post->post_name}");
            }
            WP_CLI::log('--------------------');
        }

        WP_CLI::success('Review above output. To delete duplicates, run: wp delete_duplicate_posts --after=2020-01-01');
    });

    WP_CLI::add_command('delete_duplicate_posts', function($args, $assoc_args) {
        global $wpdb;

        $min_date = isset($assoc_args['after']) ? $assoc_args['after'] : '2022-01-01';

        $duplicates = $wpdb->get_results($wpdb->prepare("
            SELECT post_title, COUNT(*) as cnt
            FROM {$wpdb->posts}
            WHERE post_type = 'post'
            AND post_status = 'publish'
            AND post_date >= %s
            GROUP BY post_title
            HAVING cnt > 1
        ", $min_date));

        $deleted = 0;
        $group_deleted = 0;

        foreach ($duplicates as $dup) {
            $posts = $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_title, post_name, post_date
                FROM {$wpdb->posts}
                WHERE post_title = %s
                AND post_type = 'post'
                AND post_status = 'publish'
                AND post_date >= %s
                ORDER BY ID ASC",
                $dup->post_title, $min_date
            ));

            // Group by base slug
            $base_map = [];
            foreach ($posts as $post) {
                $base_slug = preg_replace('/-\d+$/', '', $post->post_name);
                $base_map[$base_slug][] = $post;
            }

            foreach ($base_map as $base_slug => $post_group) {
                if (count($post_group) > 1) {
                    $group_deleted++;
                    // Sort posts in descending order by ID so that the latest post(s) come first
                    usort($post_group, function($a, $b) {
                        return $b->ID - $a->ID;
                    });
                    $keep = false;
                    foreach ($post_group as $post) {
                        if (!$keep) {
                            // Delete this one (highest ID = most recent)
                            wp_trash_post($post->ID);
                            WP_CLI::log("Trashed post ID {$post->ID} (slug: {$post->post_name}, title: {$post->post_title})");
                            $deleted++;
                        } else {
                            // Keep the lowest ID (oldest)
                            break;
                        }
                    }
                }
            }
        }

        WP_CLI::success("Deleted {$deleted} duplicate posts in {$group_deleted} groups (kept oldest per group, moved others to trash).");
    });

}
