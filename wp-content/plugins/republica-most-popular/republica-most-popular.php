<?php
/**
 * Plugin Name: Republica Most Popular
 * Description: A plugin to track and sync post views from PostHog for Republica.
 * Version: 1.1.1
 * Author: Your Name
 */

if (!defined('ABSPATH')) exit;

function cleanNbspRecursiveTest($value) {
    if (is_string($value)) {
        return preg_replace('/&nbsp;+/u', ' ', $value);
    } elseif (is_array($value)) {
        return array_map('cleanNbspRecursiveTest', $value);
    }
    return $value;
}

class RepublicaMostPopular {
    private $table_name;
    private $posthog_url = "https://us.i.posthog.com/api/projects/105170/query/";
    private $posthog_key = "phx_zbJbtEWnxncZO0qaIMo51s3ZsyZWns6eE2M67tuwvwDINBI";

    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'post_views';

        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_action('admin_post_republica_export_xls', ['RepublicaMostPopular', 'handle_export_xls']);
        add_action('admin_post_nopriv_republica_export_xls', ['RepublicaMostPopular', 'handle_export_xls']);

        add_action('trashed_post', [$this, 'purge_popular_transients']);
        add_action('deleted_post', [$this, 'purge_popular_transients']);
        add_action('transition_post_status', [$this, 'purge_popular_transients_on_status_change'], 10, 3);
    }

    public function register_rest_routes() {
        register_rest_route('republica/v1', '/sync-post-views', [
            'methods'  => 'GET',
            'callback' => [$this, 'sync_post_views'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route('republica/v1', '/popular-posts', [
            'methods'  => 'GET',
            'callback' => [$this, 'get_popular_posts'],
            'permission_callback' => '__return_true',
        ]);
    }

    private function get_param($request, $key, $def = null) {
        $v = $request->get_param($key);
        if ($v === null) return $def;
        if (is_string($v)) $v = trim($v);
        return $v;
    }

    private function valid_date($s) {
        if (!$s) return false;
        $d = date_create_from_format('Y-m-d', $s);
        return $d && $d->format('Y-m-d') === $s;
    }

    public function purge_popular_transients($post_id = null) {
        global $wpdb;

        if ($post_id) {
            $p = get_post($post_id);
            if (!$p || $p->post_type !== 'post') return;
        }

        $like1 = $wpdb->esc_like('_transient_populars_') . '%';
        $like2 = $wpdb->esc_like('_transient_timeout_populars_') . '%';

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $like1,
                $like2
            )
        );

        delete_transient('republica_last_sync');
    }

    public function purge_popular_transients_on_status_change($new_status, $old_status, $post) {
        if (!$post || $post->post_type !== 'post') return;

        if (
            in_array($new_status, ['trash', 'draft', 'private'], true) ||
            $old_status === 'trash'
        ) {
            $this->purge_popular_transients($post->ID);
        }
    }

    public function get_popular_posts($request) {
        global $wpdb;

        $sort_by   = $this->get_param($request, 'sort', 'post_views_7d');
        $limit     = max(1, (int)$this->get_param($request, 'limit', 100));
        $category  = sanitize_text_field($this->get_param($request, 'category', ''));
        $startDate = $this->get_param($request, 'start_date', '');
        $endDate   = $this->get_param($request, 'end_date', '');

        $categoriesAllow = [
            'ultima-hora','pagina-2','nacionales','accion','opinion','tano','magazine',
            'impulso-pyme','bbc-new-mundo','sostenibilidad','ranking','mujer-emprendedora'
        ];

        $is_custom = $this->valid_date($startDate) && $this->valid_date($endDate);

        if ($is_custom) {
            $tkey = 'populars_custom_' . md5(json_encode([$startDate,$endDate,$limit,$category]));
            $cached = get_transient($tkey);
            if ($cached) {
                $cached = cleanNbspRecursiveTest($cached);
                return rest_ensure_response(['status'=>'success','data'=>$cached,'cached'=>true]);
            }

            $rows = $this->fetch_posthog_range($startDate, $endDate, $limit*3);
            $posts = [];
            $bbc_included = false;

            foreach ($rows as $r) {
                $pathname = (string)($r['pathname'] ?? ($r[0] ?? ''));
                $views    = (int)($r['views'] ?? ($r[1] ?? 0));
                if (!$pathname || $views <= 0) continue;

                $slug = basename($pathname);
                $post = get_page_by_path($slug, OBJECT, 'post');
                if (!$post || $post->post_status !== 'publish') continue;

                $cats = get_the_category($post->ID);
                $cat_slugs = array_map(fn($c)=>$c->slug, $cats);
                if (!array_intersect($categoriesAllow, $cat_slugs)) continue;

                if ($category && $category !== 'all' && !in_array($category, $cat_slugs, true)) continue;

                if (in_array('bbc-new-mundo', $cat_slugs, true)) {
                    if ($bbc_included) continue;
                    $bbc_included = true;
                }

                $primary_category = '';
                if (class_exists('WPSEO_Primary_Term')) {
                    $primary_term = new WPSEO_Primary_Term('category', $post->ID);
                    $primary_id = $primary_term->get_primary_term();
                    if ($primary_id) {
                        $pt = get_term($primary_id);
                        $primary_category = $pt ? ['slug'=>$pt->slug,'name'=>$pt->name] : '';
                    }
                }

                $posts[] = [
                    'slug' => $slug,
                    'title' => get_the_title($post),
                    'featured_image' => get_the_post_thumbnail_url($post, 'medium'),
                    'featured_full' => get_the_post_thumbnail_url($post, 'large'),
                    'excerpt' => wp_trim_words(get_the_excerpt($post), 20),
                    'categories' => array_map(fn($c)=>['slug'=>$c->slug,'name'=>$c->name], $cats),
                    'tags' => $this->map_tags($post->ID),
                    'yoast_primary_category' => $primary_category,
                    'views' => $views,
                    'posthog_path' => $pathname,
                    'date' => $post->post_date,
                    'authors' => $this->get_post_author($post)
                ];

                if (count($posts) >= $limit) break;
            }

            if (count($posts) < $limit) {
                $remain = $limit - count($posts);
                $recent = get_posts([
                    'numberposts' => $remain,
                    'category_name' => implode(',', $categoriesAllow),
                    'orderby' => 'date',
                    'order' => 'DESC',
                    'post_status' => 'publish',
                ]);
                foreach ($recent as $rp) {
                    $cats = get_the_category($rp->ID);
                    $cat_slugs = array_map(fn($c)=>$c->slug, $cats);
                    if ($category && $category !== 'all' && !in_array($category, $cat_slugs, true)) continue;

                    $primary_category = '';
                    if (class_exists('WPSEO_Primary_Term')) {
                        $primary_term = new WPSEO_Primary_Term('category', $rp->ID);
                        $primary_id = $primary_term->get_primary_term();
                        if ($primary_id) {
                            $pt = get_term($primary_id);
                            $primary_category = $pt ? ['slug'=>$pt->slug,'name'=>$pt->name] : '';
                        }
                    }

                    $posts[] = [
                        'slug' => $rp->post_name,
                        'title' => get_the_title($rp),
                        'featured_image' => get_the_post_thumbnail_url($rp->ID, 'medium'),
                        'featured_full' => get_the_post_thumbnail_url($rp->ID, 'large'),
                        'excerpt' => wp_trim_words(get_the_excerpt($rp), 20),
                        'categories' => array_map(fn($c)=>['slug'=>$c->slug,'name'=>$c->name], $cats),
                        'tags' => $this->map_tags($rp->ID),
                        'yoast_primary_category' => $primary_category,
                        'views' => 0,
                        'posthog_path' => '',
                        'date' => $rp->post_date,
                        'authors' => $this->get_post_author($rp)
                    ];
                    if (count($posts) >= $limit) break;
                }
            }

            set_transient($tkey, $posts, 2 * HOUR_IN_SECONDS);
            $posts = cleanNbspRecursiveTest($posts);
            return rest_ensure_response(['status'=>'success','data'=>$posts,'cached'=>false]);
        }

        $allowed_sorts = ['post_views_day','post_views_12h','post_views_24h','post_views_7d','post_views_30d'];
        if (!in_array($sort_by, $allowed_sorts, true)) {
            return rest_ensure_response(['status'=>'error','message'=>'Invalid sort parameter.']);
        }

        $tkey = "populars_post_{$sort_by}_{$limit}_" . ($category ?: 'all');
        $cached = get_transient($tkey);
        if ($cached) {
            $cached = cleanNbspRecursiveTest($cached);
            return rest_ensure_response(['status'=>'success','data'=>$cached,'cached'=>true]);
        }

        if (!get_transient('republica_last_sync')) {
            $this->sync_post_views();
            set_transient('republica_last_sync', time(), 4 * HOUR_IN_SECONDS);
        }

        $q = "SELECT slug, post_views_day, post_views_12h, post_views_24h, post_views_7d, post_views_30d FROM {$this->table_name}";
        if ($category && $category !== 'all') {
            $like = '%' . $wpdb->esc_like($category) . '%';
            $q .= $wpdb->prepare(" WHERE slug LIKE %s", $like);
        }
        $q .= " ORDER BY {$sort_by} DESC LIMIT %d";
        $rows = $wpdb->get_results($wpdb->prepare($q, $limit*2));

        $posts = [];
        $bbc_included = false;

        foreach ($rows as $row) {
            $slug = basename($row->slug);
            $post = get_page_by_path($slug, OBJECT, 'post');
            if (!$post || $post->post_status !== 'publish') continue;

            $cats = get_the_category($post->ID);
            $cat_slugs = array_map(fn($c)=>$c->slug, $cats);
            if (!array_intersect($categoriesAllow, $cat_slugs)) continue;

            $now = time();
            $pub = strtotime($post->post_date);
            $out = false;
            switch ($sort_by) {
                case 'post_views_day':
                case 'post_views_12h':
                case 'post_views_24h':
                    if ($pub < strtotime('-48 hours', $now)) $out = true;
                    break;
                case 'post_views_7d':
                    if ($pub < strtotime('-7 days', $now)) $out = true;
                    break;
                case 'post_views_30d':
                    if ($pub < strtotime('-30 days', $now)) $out = true;
                    break;
            }
            if ($out) continue;

            if (in_array('bbc-new-mundo', $cat_slugs, true)) {
                if ($bbc_included) continue;
                $bbc_included = true;
            }

            $primary_category = '';
            if (class_exists('WPSEO_Primary_Term')) {
                $primary_term = new WPSEO_Primary_Term('category', $post->ID);
                $primary_id = $primary_term->get_primary_term();
                if ($primary_id) {
                    $pt = get_term($primary_id);
                    $primary_category = $pt ? ['slug'=>$pt->slug,'name'=>$pt->name] : '';
                }
            }

            $posts[] = [
                'slug' => $slug,
                'title' => get_the_title($post),
                'featured_image' => get_the_post_thumbnail_url($post, 'medium'),
                'featured_full' => get_the_post_thumbnail_url($post, 'large'),
                'excerpt' => wp_trim_words(get_the_excerpt($post), 20),
                'categories' => array_map(fn($c)=>['slug'=>$c->slug,'name'=>$c->name], $cats),
                'tags' => $this->map_tags($post->ID),
                'yoast_primary_category' => $primary_category,
                'post_views_day'  => (int)$row->post_views_day,
                'post_views_12h'  => (int)$row->post_views_12h,
                'post_views_24h'  => (int)$row->post_views_24h,
                'post_views_7d'   => (int)$row->post_views_7d,
                'post_views_30d'  => (int)$row->post_views_30d,
                'posthog_path' => $row->slug,
                'date' => $post->post_date,
                'authors' => $this->get_post_author($post)
            ];

            if (count($posts) >= $limit) break;
        }

        if (count($posts) < $limit) {
            $remain = $limit - count($posts);
            $recent = get_posts([
                'numberposts' => $remain,
                'category_name' => implode(',', $categoriesAllow),
                'orderby' => 'date',
                'order' => 'DESC',
                'post_status' => 'publish',
            ]);
            foreach ($recent as $rp) {
                $cats = get_the_category($rp->ID);
                $cat_slugs = array_map(fn($c)=>$c->slug, $cats);
                if ($category && $category !== 'all' && !in_array($category, $cat_slugs, true)) continue;

                $primary_category = '';
                if (class_exists('WPSEO_Primary_Term')) {
                    $primary_term = new WPSEO_Primary_Term('category', $rp->ID);
                    $primary_id = $primary_term->get_primary_term();
                    if ($primary_id) {
                        $pt = get_term($primary_id);
                        $primary_category = $pt ? ['slug'=>$pt->slug,'name'=>$pt->name] : '';
                    }
                }

                $posts[] = [
                    'slug' => $rp->post_name,
                    'title' => get_the_title($rp),
                    'featured_image' => get_the_post_thumbnail_url($rp->ID, 'medium'),
                    'featured_full' => get_the_post_thumbnail_url($rp->ID, 'large'),
                    'excerpt' => wp_trim_words(get_the_excerpt($rp), 20),
                    'categories' => array_map(fn($c)=>['slug'=>$c->slug,'name'=>$c->name], $cats),
                    'tags' => $this->map_tags($rp->ID),
                    'yoast_primary_category' => $primary_category,
                    'post_views_day' => 0,
                    'post_views_12h' => 0,
                    'post_views_24h' => 0,
                    'post_views_7d' => 0,
                    'post_views_30d' => 0,
                    'posthog_path' => '',
                    'date' => $rp->post_date,
                    'authors' => $this->get_post_author($rp)
                ];
                if (count($posts) >= $remain) break;
            }
        }

        set_transient($tkey, $posts, HOUR_IN_SECONDS * 2);
        $posts = cleanNbspRecursiveTest($posts);
        return rest_ensure_response(['status'=>'success','data'=>$posts,'cached'=>false]);
    }

    private function map_tags($post_id) {
        $tags = get_the_tags($post_id);
        if (!$tags) return [];
        return array_map(fn($t)=>['slug'=>$t->slug,'name'=>$t->name], $tags);
    }

    function get_post_author($post) {
        if (!function_exists('get_coauthors')) return [];
        $coauthors = get_coauthors($post->ID);
        $out = [];
        foreach ($coauthors as $a) {
            $o = new stdClass();
            if (isset($a->type) && $a->type === 'guest-author') {
                $o->name = $a->display_name ?? '';
                $o->email = $a->user_email ?? 'No email provided';
                $o->description = $a->description ?? '';
                $o->avatar = get_avatar_url($a->ID ?? 'default');
            } elseif (isset($a->data) && is_object($a->data)) {
                $o->name = $a->data->display_name ?? '';
                $o->email = $a->data->user_email ?? 'No email provided';
                $o->description = $a->data->description ?? '';
                $o->avatar = get_avatar_url($a->ID ?? 'default');
            }
            if (!empty($o->name)) $out[] = $o;
        }
        return $out;
    }

    public function create_table() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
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
        ) $charset;";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("DROP TABLE IF EXISTS {$this->table_name}");
        dbDelta($sql);
    }

    public function sync_post_views() {
        global $wpdb;
        $wpdb->query("TRUNCATE TABLE {$this->table_name}");
        $data = $this->fetch_posthog_aggregates();
        $results = [];
        foreach ($data as $row) {
            $slug = $row[0] ?? null;
            $views_30d = (int)($row[2] ?? 0);
            $views_7d  = (int)($row[3] ?? 0);
            $views_24h = (int)($row[4] ?? 0);
            $views_12h = (int)($row[5] ?? 0);
            $views_day = (int)($row[6] ?? 0);
            if (!$slug) continue;
            $wpdb->insert($this->table_name, [
                'slug' => $slug,
                'post_views_day' => $views_day,
                'post_views_12h' => $views_12h,
                'post_views_24h' => $views_24h,
                'post_views_7d'  => $views_7d,
                'post_views_30d' => $views_30d,
            ], ['%s','%d','%d','%d','%d','%d']);
            $results[$slug] = ['day'=>$views_day,'12h'=>$views_12h,'24h'=>$views_24h,'7d'=>$views_7d,'30d'=>$views_30d];
        }
        return rest_ensure_response(['status'=>'success','data'=>$results]);
    }

    private function fetch_posthog_aggregates() {
        $body = [
            'query' => [
                'kind' => 'HogQLQuery',
                'query' => "
                    SELECT 
                        properties.\$pathname AS pathname,
                        COUNT(*) AS total_events,
                        SUM(CASE WHEN timestamp > now() - INTERVAL 30 DAY THEN 1 ELSE 0 END) AS last_30_days,
                        SUM(CASE WHEN timestamp > now() - INTERVAL 7 DAY  THEN 1 ELSE 0 END) AS last_7_days,
                        SUM(CASE WHEN timestamp > now() - INTERVAL 24 HOUR THEN 1 ELSE 0 END) AS last_24_hours,
                        SUM(CASE WHEN timestamp > now() - INTERVAL 12 HOUR THEN 1 ELSE 0 END) AS last_12_hours,
                        SUM(CASE WHEN toDate(timestamp) = toDate(now()) THEN 1 ELSE 0 END) AS current_day
                    FROM events
                    WHERE event = '\$pageview'
                      AND properties.\$pathname LIKE '/noticia/%'
                    GROUP BY properties.\$pathname
                    ORDER BY last_30_days DESC
                    LIMIT 6000
                ",
            ],
        ];
        return $this->posthog_query($body);
    }

    private function fetch_posthog_range($startDate, $endDate, $limit = 500) {
        $start = $startDate . " 00:00:00";
        $end   = $endDate   . " 23:59:59";
        $body = [
            'query' => [
                'kind' => 'HogQLQuery',
                'query' => "
                    SELECT 
                        properties.\$pathname AS pathname,
                        COUNT(*) AS views
                    FROM events
                    WHERE event = '\$pageview'
                      AND properties.\$pathname LIKE '/noticia/%'
                      AND timestamp >= parseDateTimeBestEffort('$start')
                      AND timestamp <= parseDateTimeBestEffort('$end')
                    GROUP BY properties.\$pathname
                    ORDER BY views DESC
                    LIMIT $limit
                ",
            ],
        ];
        $rows = $this->posthog_query($body);
        $out = [];
        foreach ($rows as $r) {
            if (is_array($r)) {
                if (isset($r['pathname'])) {
                    $out[] = ['pathname'=>$r['pathname'], 'views'=>(int)($r['views'] ?? 0)];
                } else {
                    $out[] = ['pathname'=>$r[0] ?? '', 'views'=>(int)($r[1] ?? 0)];
                }
            }
        }
        return $out;
    }

    private function posthog_query($body) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->posthog_url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer {$this->posthog_key}",
            "Content-Type: application/json",
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        curl_setopt($ch, CURLOPT_TIMEOUT, 25);
        $response = curl_exec($ch);
        if (curl_errno($ch)) { curl_close($ch); return []; }
        curl_close($ch);
        $data = json_decode($response, true);
        return isset($data['results']) && is_array($data['results']) ? $data['results'] : [];
    }

    public static function handle_export_xls() {
        wp_die('Not implemented here');
    }
}

require_once __DIR__ . '/reportes-page.php';
new RepublicaMostPopular();
