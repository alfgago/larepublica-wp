<?php

add_action('rest_api_init', function () {
    register_rest_route('custom/v1', '/posts-by-author/', [
        'methods' => 'GET',
        'callback' => 'getPostsByAuthor',
        'permission_callback' => '__return_true',
    ]);
});

function getPostsByAuthor($request) {
    $author_slug = $request->get_param('author_slug');
    if (!$author_slug) {
        return new WP_Error('missing_author_slug', 'Falta el parámetro author_slug', ['status' => 400]);
    }

    $author = get_user_by('slug', $author_slug);
    // Algunos WordPress viejos usan 'user_nicename' en vez de 'slug'
    if (!$author) {
        $author = get_user_by('user_nicename', $author_slug);
    }

    if (!$author) {
        return new WP_Error('author_not_found', 'No se encontró el autor', ['status' => 404]);
    }

    $author_id = $author->ID;
    $current_page = $request->get_param('page') ?? 1;
    $posts_per_page = 24;

    $args = [
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => $posts_per_page,
        'paged'          => $current_page,
        'author'         => $author_id,
    ];

    $query = new WP_Query($args);
    $posts_data = fetchPostsData($query, 'Blog');

    $pagination = calculatePagination($query->found_posts, $posts_per_page, $current_page);

    // Verificar si el autor ha escrito en la categoría "columnistas"
    $columnistas_cat = get_category_by_slug('columnistas');
    $is_columnista = false;

    if ($columnistas_cat) {
        $check_args = [
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => 1, 
            'author'         => $author_id,
            'cat'            => $columnistas_cat->term_id,
        ];
        $check_query = new WP_Query($check_args);
        $is_columnista = $check_query->have_posts();
    }


    return [
        'author' => [
            'ID' => $author->ID,
            'display_name' => $author->display_name,
            'user_nicename' => $author->user_nicename,
            'user_email' => $author->user_email,
            'columnista'    => $is_columnista, 
            'description'   => $author->description,
        ],
        'pagination' => $pagination,
        'posts' => $posts_data,
    ];
}

add_action('rest_api_init', function () {
    register_rest_route('api', '/columnistas-authors', [
        'methods'  => 'GET',
        'callback' => 'custom_get_columnistas_authors',
        'permission_callback' => '__return_true',
    ]);
});

function custom_get_columnistas_authors(WP_REST_Request $req) {
    $slug = sanitize_title($req->get_param('category') ?: 'columnistas');
    $cat  = get_category_by_slug($slug);
    if (!$cat) {
        return new WP_Error('not_found', 'Categoría no encontrada', ['status' => 404]);
    }

    $from_year = (int) ($req->get_param('from_year') ?: 2025);
    if ($from_year < 1970 || $from_year > 2100) $from_year = 2025;
    $date_from = sprintf('%04d-01-01 00:00:00', $from_year);

    global $wpdb;
    $author_ids = $wpdb->get_col($wpdb->prepare("
        SELECT DISTINCT p.post_author
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
        WHERE p.post_status = 'publish'
          AND p.post_type = 'post'
          AND tt.taxonomy = 'category'
          AND tt.term_id = %d
          AND p.post_date >= %s
    ", $cat->term_id, $date_from));

    if (empty($author_ids)) return [];

    $authors = [];
    foreach ($author_ids as $uid) {
        $uid = (int) $uid;
        if ($uid <= 0) continue;
        $u = get_user_by('id', $uid);
        if ($u) {
            $authors[] = [
                'slug' => $u->user_nicename,
                'name' => $u->display_name,
            ];
        }
    }

    usort($authors, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return $authors;
}
