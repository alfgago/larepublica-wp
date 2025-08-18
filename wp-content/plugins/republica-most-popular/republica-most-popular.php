<?php
/**
 * Plugin Name: Republica Most Popular
 * Description: A plugin to track and sync post views from PostHog for Republica.
 * Version: 1.0.0
 * Author: Your Name
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class RepublicaMostPopular {
    private $table_name;

    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'post_views';

        // Register REST API endpoint
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_post_republica_export_xls', ['RepublicaMostPopular', 'handle_export_xls']);
        add_action('admin_post_nopriv_republica_export_xls', ['RepublicaMostPopular', 'handle_export_xls']);

        // Register WP CLI command
        if (defined('WP_CLI') && WP_CLI) {
            // WP_CLI::add_command('republica create_table', [$this, 'create_table']);
        }

    }

    /**
     * Register REST API endpoint
     */
    public function register_rest_routes() {
        register_rest_route('republica/v1', '/sync-post-views', [
            'methods' => 'GET',
            'callback' => [$this, 'sync_post_views'],
            'permission_callback' => '__return_true', // Allow public access for testing
        ]);
        register_rest_route('republica/v1', '/popular-posts', [
            'methods' => 'GET',
            'callback' => [$this, 'get_popular_posts'],
            'permission_callback' => '__return_true', // Allow public access
        ]);
    }
    
    
    /**
     * Fetch the most popular posts with automatic sync and caching
     */
    public function get_popular_posts($request) {
        global $wpdb;
    
        // Build the transient key based on query parameters
        $sort_by = $request->get_param('sort') ?: 'post_views_7d'; // Default to weekly views
        $limit = $request->get_param('limit') ?: 100; // Default to 100 posts
        $category = $request->get_param('category'); // Category slug or ID
        $categoriesFilter = [
            'ultima-hora', 'pagina-2', 'nacionales', 'accion', 'opinion',
            'tano', 'magazine', 'impulso-pyme', 'bbc-new-mundo',
            'sostenibilidad', 'ranking', 'mujer-emprendedora'
        ];
        $transient_key = "populars_posts_{$sort_by}_{$limit}_" . ($category ?: 'all');
    
        // Check if cached response exists
        $cached_response = get_transient($transient_key);
        if ($cached_response) {
            return rest_ensure_response([
                'status' => 'success',
                'data' => $cached_response,
                'cached' => true,
            ]);
        }
    
        // Check if sync has been performed in the last 1 hours
        if (!get_transient('republica_last_sync')) {
            $this->sync_post_views(); // Perform sync
            set_transient('republica_last_sync', time(), 4 * HOUR_IN_SECONDS); // Set sync transient
        }
    
        // Validate sort parameter
        $allowed_sorts = ['post_views_day', 'post_views_12h', 'post_views_24h', 'post_views_7d', 'post_views_30d'];
        if (!in_array($sort_by, $allowed_sorts)) {
            return rest_ensure_response([
                'status' => 'error',
                'message' => 'Invalid sort parameter. Use post_views_day, post_views_24h, post_views_7d, or post_views_30d.'
            ]);
        }
    
        $query = "SELECT slug, post_views_day, post_views_12h, post_views_24h, post_views_7d, post_views_30d FROM {$this->table_name} ORDER BY {$sort_by} DESC LIMIT %d";
        if($category && $category != 'all'){
            $query = "SELECT slug, post_views_day, post_views_12h, post_views_24h, post_views_7d, post_views_30d FROM {$this->table_name} WHERE slug LIKE '%$category%' ORDER BY {$sort_by} DESC LIMIT %d";    
            //return $query;
        }
        
        // Query the database
        $results = $wpdb->get_results(
            $wpdb->prepare(
                $query,
                $limit*2
            )
        );
    
        // Fetch additional details for each post
        $posts = [];
        $bbc_post_found = true;

        foreach ($results as $row) {
            $slug = basename($row->slug);
            $post = get_page_by_path($slug, OBJECT, 'post');
        
            if ($post) {
                // Get categories
                $categories = get_the_category($post->ID);
                $category_slugs = array_map(function ($category) {
                    return $category->slug;
                }, $categories);
                if (!array_intersect($categoriesFilter, $category_slugs)) {
                    continue; // Skip posts not in allowed categories
                }

                // Filter by publish date
                $publish_date = strtotime($post->post_date);
                $now = time();
                $out = false;
                switch ($sort_by) {
                    case 'post_views_day':
                    case 'post_views_12h':
                    case 'post_views_24h':
                        if ($publish_date < strtotime('-48 hours', $now)){
                            $out = true;
                        } 
                        break;
                    case 'post_views_7d':
                        if ($publish_date < strtotime('-7 days', $now)){
                            $out = true;
                        }
                        break;
                    case 'post_views_30d':
                        if ($publish_date < strtotime('-30 days', $now)){
                            $out = true;
                        }
                        break;
                }

                if($out){
                    continue;
                }

                // Handle "bbc-new-mundo" separately
                if (in_array('bbc-new-mundo', $category_slugs)) {
                    if($bbc_post_found){
                        continue;
                    }
                    $bbc_post_found = true;
                }
                
                $category_names = array_map(function($category) {
                    return [
                        'slug' =>  $category->slug,
                        'name' =>  $category->name,
                    ];
                }, $categories);
        
                // Get tags
                $tags = get_the_tags($post->ID);
                $tag_names = $tags ? array_map(function($tag) {
                    return [
                        'slug' =>  $tag->slug,
                        'name' =>  $tag->name,
                    ];
                }, $tags) : [];
        
                // Get Yoast primary category
                $primary_category = '';
                if (class_exists('WPSEO_Primary_Term')) {
                    $primary_term = new WPSEO_Primary_Term('category', $post->ID);
                    $primary_category_id = $primary_term->get_primary_term();
                    if ($primary_category_id) {
                        $primary_category_term = get_term($primary_category_id);
                        $primary_category = [
                            'slug' =>  $primary_category_term ? $primary_category_term->slug : '',
                            'name' => $primary_category_term ? $primary_category_term->name : '',
                        ];
                    }
                }
        
                // Add to posts array
                $posts[] = [
                    'slug' => $slug,
                    'title' => get_the_title($post),
                    'featured_image' => get_the_post_thumbnail_url($post, 'medium'),
                    'featured_full' => get_the_post_thumbnail_url($post, 'large'),
                    'excerpt' => wp_trim_words(get_the_excerpt($post), 20),
                    'categories' => $category_names,
                    'tags' => $tag_names,
                    'yoast_primary_category' => $primary_category,
                    'post_views_day' => (int) $row->post_views_day,
                    'post_views_24h' => (int) $row->post_views_24h,
                    'post_views_12h' => (int) $row->post_views_24h,
                    'post_views_7d' => (int) $row->post_views_7d,
                    'post_views_30d' => (int) $row->post_views_30d,
                    'post_views_30d' => (int) $row->post_views_30d,
                    'posthog_path' => $row->slug,
                    'date' => $post->post_date,
                ];
            }
        }

        if (count($posts) < $limit) {
            $remaining_limit = $limit - count($posts);
            $recent_posts = get_posts([
                'numberposts' => $remaining_limit,
                'category_name' => implode(',', $categoriesFilter), // Filter by allowed categories
                'orderby' => 'date',
                'order' => 'DESC',
                'post_status' => 'publish',
            ]);
            foreach ($recent_posts as $post) {
                // Get categories
                $publish_date = strtotime($post->post_date);
                $categories = get_the_category($post->ID);
                $category_names = array_map(function($category) {
                    return [
                        'slug' => $category->slug,
                        'name' => $category->name,
                    ];
                }, $categories);
                // Get tags
                $tags = get_the_tags($post->ID);
                $tag_names = $tags ? array_map(function($tag) {
                    return [
                        'slug' =>  $tag->slug,
                        'name' =>  $tag->name,
                    ];
                }, $tags) : [];
        
                // Get Yoast primary category
                $primary_category = '';
                if (class_exists('WPSEO_Primary_Term')) {
                    $primary_term = new WPSEO_Primary_Term('category', $post->ID);
                    $primary_category_id = $primary_term->get_primary_term();
                    if ($primary_category_id) {
                        $primary_category_term = get_term($primary_category_id);
                        $primary_category = [
                            'slug' =>  $primary_category_term ? $primary_category_term->slug : '',
                            'name' => $primary_category_term ? $primary_category_term->name : '',
                        ];
                    }
                }
                $post_slug = $post->post_name;

                $posts[] = [
                    'slug' => $post_slug,
                    'title' => get_the_title($post),
                    'featured_image' => get_the_post_thumbnail_url($post->ID, 'medium'),
                    'featured_full' => get_the_post_thumbnail_url($post->ID, 'large'),
                    'excerpt' => wp_trim_words(get_the_excerpt($post), 20),
                    'categories' => $category_names,
                    'tags' => $tag_names,
                    'yoast_primary_category' => $primary_category,
                    'post_views_day' => 0,
                    'post_views_24h' => 0,
                    'post_views_12h' => 0,
                    'post_views_7d' => 0,
                    'post_views_30d' => 0,
                    'posthog_path' => '',
                    'date' => $post->post_date,
                ];
            }
        }

    
        // Cache the response for 2 hours
        set_transient($transient_key, $posts, 3600);
    
        // Return the response
        return rest_ensure_response([
            'status' => 'success',
            'data' => $posts,
            'cached' => false,
        ]);
    }

    /**
     * Create the custom database table
     */
    public function create_table() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Drop the table if it already exists
        $wpdb->query("DROP TABLE IF EXISTS {$this->table_name}");

        // Create the table
        $sql = "CREATE TABLE {$this->table_name} (
            id INT(11) NOT NULL AUTO_INCREMENT,
            slug VARCHAR(255) NOT NULL UNIQUE,
            post_views_day INT(11) DEFAULT 0,
            post_views_12h INT(11) DEFAULT 0,
            post_views_24h INT(11) DEFAULT 0,
            post_views_7d INT(11) DEFAULT 0,
            post_views_30d INT(11) DEFAULT 0,
            last_updated DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::success("Table {$this->table_name} recreated successfully.");
        } else {
            error_log("Table {$this->table_name} recreated successfully.");
        }
    }


    /**
     * Sync post views from PostHog
     */
    public function sync_post_views() {
        global $wpdb;
    
        // Truncate the table to remove old data
        $wpdb->query("TRUNCATE TABLE {$this->table_name}");
    
        // Fetch data from PostHog using Query API
        $data = $this->fetch_posthog_data();
        $results = [];
    
        // Process the PostHog data
        foreach ($data as $row) {
            // Extract slug and view counts
            $slug = $row[0] ?? null; // The pathname is in the first element of each row
            $views_30d = $row[1] ?? 0;
            $views_7d = $row[2] ?? 0;
            $views_24h = $row[3] ?? 0;
            $views_12h = $row[4] ?? 0;
            $views_day = $row[5] ?? 0;
    
            if ($slug) {
                // Insert data into the custom table
                $wpdb->insert(
                    $this->table_name,
                    [
                        'slug' => $slug,
                        'post_views_day' => $views_day,
                        'post_views_12h' => $views_12h,
                        'post_views_24h' => $views_24h,
                        'post_views_7d' => $views_7d,
                        'post_views_30d' => $views_30d,
                    ],
                    ['%s', '%d', '%d', '%d', '%d']
                );
    
                // Add to results for the response
                $results[$slug] = [
                    'day' => $views_day,
                    '12h' => $views_12h,
                    '24h' => $views_24h,
                    '7d' => $views_7d,
                    '30d' => $views_30d,
                ];
            }
        }
    
        // Return success response
        return rest_ensure_response([
            'status' => 'success',
            'data' => $results,
        ]);
    }


    /**
     * Fetch data from PostHog for a given time range
     */
    private function fetch_posthog_data() {
        $api_url = "https://us.i.posthog.com/api/projects/105170/query/";
        $api_key = "phx_zbJbtEWnxncZO0qaIMo51s3ZsyZWns6eE2M67tuwvwDINBI";
    
        // Query body for HogQL
        $body = [
            'query' => [
                'kind' => 'HogQLQuery',
                'query' => "
                    SELECT 
                        properties.\$pathname AS pathname, 
                        COUNT(*) AS total_events,
                        SUM(
                            CASE 
                                WHEN timestamp > now() - INTERVAL 30 DAY THEN 1 
                                ELSE 0 
                            END
                        ) AS last_30_days,
                        SUM(
                            CASE 
                                WHEN timestamp > now() - INTERVAL 7 DAY THEN 1 
                                ELSE 0 
                            END
                        ) AS last_7_days,
                        SUM(
                            CASE 
                                WHEN timestamp > now() - INTERVAL 24 HOUR THEN 1 
                                ELSE 0 
                            END
                        ) AS last_24_hours,
                        SUM(
                            CASE 
                                WHEN timestamp > now() - INTERVAL 12 HOUR THEN 1 
                                ELSE 0 
                            END
                        ) AS last_12_hours,
                        SUM(
                            CASE 
                                WHEN toDate(timestamp) = toDate(now()) THEN 1 
                                ELSE 0 
                            END
                        ) AS current_day
                    FROM events
                    WHERE event = '\$pageview'
                      AND properties.\$pathname LIKE '/noticia/%'
                    GROUP BY properties.\$pathname
                    ORDER BY last_30_days DESC
                    LIMIT 6000
                ",
            ],
        ];
    
        // Prepare cURL request
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $api_url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer $api_key",
            "Content-Type: application/json",
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    
        // Execute request
        $response = curl_exec($ch);
    
        if (curl_errno($ch)) {
            error_log("cURL Error: " . curl_error($ch));
            curl_close($ch);
            return [];
        }
    
        curl_close($ch);
    
        // Decode the JSON response
        $data = json_decode($response, true);
        if (isset($data['results'])) {
            return $data['results']; // Return the query results
        } else {
            error_log("PostHog Query API Error: " . print_r($data, true));
            return [];
        }
    }

    /**
     * Update the custom database table
     */
    private function update_post_views_table($slug, $views_day, $views_24h, $views_7d, $views_30d) {
        global $wpdb;

        $wpdb->replace(
            $this->table_name,
            [
                'slug' => $slug,
                'post_views_day' => $views_day,
                'post_views_12h' => $views_24h,
                'post_views_24h' => $views_24h,
                'post_views_7d' => $views_7d,
                'post_views_30d' => $views_30d,
            ],
            ['%s', '%d', '%d','%d', '%d', '%d']
        );
    }

    public function add_admin_menu() {
        add_menu_page(
            'Reportes de Popularidad',
            'Reportes',
            'manage_options',
            'republica_most_popular_reportes',
            [$this, 'render_reportes_page'],
            'dashicons-chart-bar',
            3
        );
    }

    public function render_reportes_page() {
        $range = $_GET['range'] ?? '24h'; // 24h, 7d, 30d, custom
        $category = $_GET['category'] ?? '';
        $title = $_GET['title'] ?? '';
        $per_page = $_GET['per_page'] ?? 100; // 100, 500
        $page = max(1, intval($_GET['paged'] ?? 1));
        $offset = ($page - 1) * $per_page;
        $custom_start = $_GET['start_date'] ?? '';
        $custom_end = $_GET['end_date'] ?? '';

        // 1. OPTIMIZACIÓN CON TRANSIENT
        $cache_key = 'rep_pop_' . md5(serialize([
            $range, $category, $title, $per_page, $page, $custom_start, $custom_end
        ]));

        $cache_data = get_transient($cache_key);
        if ($cache_data !== false) {
            $posts = $cache_data['posts'];
            $total = $cache_data['total'];
        } else {
            // 2. OBTENCIÓN NORMAL SI NO EXISTE CACHE
            $api_params = [
                'sort' => match($range) {
                    '24h' => 'post_views_24h',
                    '7d'  => 'post_views_7d',
                    '30d' => 'post_views_30d',
                    default => 'post_views_24h'
                },
                'limit' => 500,
                'category' => $category ?: null,
                'cache-bust' => time() // Evita cacheo de API
            ];

            $api_url = add_query_arg($api_params, site_url('/wp-json/republica/v1/popular-posts'));
            $response = wp_remote_get($api_url);
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);
            $posts = $data['data'] ?? [];
            if ($title) {
                $posts = array_filter($posts, fn($p) => stripos($p['title'], $title) !== false);
            }
            $total = count($posts);

            set_transient($cache_key, ['posts' => $posts, 'total' => $total], 30 * MINUTE_IN_SECONDS);
        }

        $posts_paginated = array_slice($posts, $offset, $per_page);

        // Export XLS solo si se pidió
        if (isset($_GET['export_xls']) && $_GET['export_xls']) {
            $filename = "reporte_popularidad_" . date('Ymd_His') . ".xls";
            header("Content-Type: application/vnd.ms-excel");
            header("Content-Disposition: attachment; filename=\"$filename\"");
            echo "Fecha\tTítulo\tCategoría Principal\tVistas\n";
            foreach($posts as $p) {
                $cat = $p['yoast_primary_category']['name'] ?? ($p['categories'][0]['name'] ?? '');
                $date = date_i18n('d/m/Y H:i', strtotime($p['date']));
                $views = match($range) {
                    '24h' => $p['post_views_24h'],
                    '7d'  => $p['post_views_7d'],
                    '30d' => $p['post_views_30d'],
                    default => $p['post_views_24h']
                };
                echo "$date\t".str_replace(["\t","\n"],[" "," "],$p['title'])."\t$cat\t$views\n";
            }
            exit;
        }

        // Categories for filter
        $categories = get_categories(['hide_empty' => false]);
        // Para el link de XLS con los filtros actuales:
        $xls_url = add_query_arg(
            array_merge($_GET, ['action' => 'republica_export_xls', 'paged' => null]),
            admin_url('admin-post.php')
        );

        ?>
        <div class="wrap">
            <h1 style="margin-bottom: 50px;">Reportes de Popularidad</h1>
            <form method="get" style="margin-bottom:50px;display:flex;gap:2em;">
                <input type="hidden" name="page" value="republica_most_popular_reportes" />
                <div>
                    <label>Rango:</label>
                    <select name="range">
                        <option value="24h" <?php selected($range, '24h'); ?>>24 horas</option>
                        <option value="7d" <?php selected($range, '7d'); ?>>7 días</option>
                        <option value="30d" <?php selected($range, '30d'); ?>>30 días</option>
                    </select>
                </div>
                <div>
                    <label>Categoría:</label>
                    <select name="category">
                        <option value="">Todas</option>
                        <?php foreach($categories as $cat): ?>
                            <option value="<?php echo esc_attr($cat->slug); ?>" <?php selected($category, $cat->slug); ?>>
                                <?php echo esc_html($cat->name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label>Título:</label>
                    <input type="text" name="title" value="<?php echo esc_attr($title); ?>" />
                </div>
                <div>
                    <label>Mostrar:</label>
                    <select name="per_page">
                        <option value="100" <?php selected($per_page, 100); ?>>Top 100</option>
                        <option value="500" <?php selected($per_page, 500); ?>>Top 500</option>
                    </select>
                </div>
                <div>
                    <button type="submit" class="button button-primary">Filtrar</button>
                    <a href="<?php echo esc_url($xls_url); ?>" class="button">Descargar XLS</a>
                </div>
            </form>

            <div class="flex" style="display: flex; gap: 50px; margin-bottom: 20px;">
                <div style="flex: 2; max-width: 1400px;">
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>Fecha</th>
                                <th>Título</th>
                                <th>Categoría Principal</th>
                                <th>Categorías</th>
                                <th>Vistas</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $rank = 1 + $offset;
                        foreach($posts_paginated as $p):
                            $cat = $p['yoast_primary_category']['name'] ?? ($p['categories'][0]['name'] ?? '');
                            $date = date_i18n('d/m/Y H:i', strtotime($p['date']));
                            $views = match($range) {
                                '24h' => $p['post_views_24h'],
                                '7d'  => $p['post_views_7d'],
                                '30d' => $p['post_views_30d'],
                                default => $p['post_views_24h']
                            };
                            // Saca los nombres de categorías, quita la principal
                            $cat_names = array_map(fn($c) => $c['name'], $p['categories']);
                            $cat_names = array_filter($cat_names, fn($cname) => $cname !== $cat);
                            $other_cats = implode(', ', $cat_names);
                            ?>
                            <tr>
                                <td><?php echo $rank++; ?></td>
                                <td><?php echo esc_html($date); ?></td>
                                <td>
                                    <a href="<?php echo esc_url(site_url('/noticia/'.$p['slug'])); ?>" target="_blank">
                                        <?php echo esc_html($p['title']); ?>
                                    </a>
                                </td>
                                <td><?php echo esc_html($cat); ?></td>
                                <td><?php echo esc_html($other_cats); ?></td>
                                <td><?php echo esc_html($views); ?></td>
                            </tr>
                        <?php endforeach; ?>

                        </tbody>
                    </table>
                    <div style="margin-top:1em;">
                        <?php
                        $total_pages = ceil($total / $per_page);
                        for ($i = 1; $i <= $total_pages; $i++) {
                            $url = add_query_arg(array_merge($_GET, ['paged' => $i]), admin_url('admin.php?page=republica_most_popular_reportes'));
                            $is_current = $i === $page;
                            echo $is_current ? "<strong>$i</strong> " : "<a href='$url'>$i</a> ";
                        }
                        ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public static function handle_export_xls() {
        // Aquí debes repetir el cálculo de filtros (usando $_GET, porque admin-post.php recibe los parámetros por GET)
        $range = $_GET['range'] ?? '24h';
        $category = $_GET['category'] ?? '';
        $title = $_GET['title'] ?? '';
        $per_page = $_GET['per_page'] ?? 100;
        $page = max(1, intval($_GET['paged'] ?? 1));
        $offset = ($page - 1) * $per_page;
        $custom_start = $_GET['start_date'] ?? '';
        $custom_end = $_GET['end_date'] ?? '';

        // Igual que en el admin, busca el transient:
        $cache_key = 'rep_pop_' . md5(serialize([
            $range, $category, $title, $per_page, $page, $custom_start, $custom_end
        ]));
        $cache_data = get_transient($cache_key);
        if ($cache_data !== false) {
            $posts = $cache_data['posts'];
        } else {
            // Carga manual si no hay cache (igual que en tu admin):
            $api_params = [
                'sort' => match($range) {
                    '24h' => 'post_views_24h',
                    '7d'  => 'post_views_7d',
                    '30d' => 'post_views_30d',
                    default => 'post_views_24h'
                },
                'limit' => 500,
                'category' => $category ?: null,
            ];
            $api_url = add_query_arg($api_params, site_url('/wp-json/republica/v1/popular-posts'));
            $response = wp_remote_get($api_url);
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);
            $posts = $data['data'] ?? [];
            if ($title) {
                $posts = array_filter($posts, fn($p) => stripos($p['title'], $title) !== false);
            }
        }

        // XLS output with rank number
        $filename = "reporte_popularidad_" . date('Ymd_His') . ".xls";
        header("Content-Type: application/vnd.ms-excel; charset=Windows-1252");
        header("Content-Disposition: attachment; filename=\"$filename\"");

        // BOM para Excel Windows, ayuda con acentos
        echo "\xEF\xBB\xBF";

        echo "#\tFecha\tTítulo\tCategoría Principal\tVistas\n";
        $rank = 1;
        foreach ($posts as $p) {
            $cat = $p['yoast_primary_category']['name'] ?? ($p['categories'][0]['name'] ?? '');
            $date = date_i18n('d/m/Y H:i', strtotime($p['date']));
            $views = match($range) {
                '24h' => $p['post_views_24h'],
                '7d'  => $p['post_views_7d'],
                '30d' => $p['post_views_30d'],
                default => $p['post_views_24h']
            };
            // Convierte cada campo a Windows-1252 y elimina caracteres problemáticos
            $fields = [
                $rank++,
                $date,
                str_replace(["\t","\n"],[" "," "], $p['title']),
                $cat,
                $views
            ];
            $fields = array_map(fn($s) => mb_convert_encoding($s, 'Windows-1252', 'UTF-8'), $fields);
            echo implode("\t", $fields) . "\n";
        }
        exit;
    }


}

new RepublicaMostPopular();
