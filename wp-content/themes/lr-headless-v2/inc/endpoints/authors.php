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

    return [
        'author' => [
            'ID' => $author->ID,
            'display_name' => $author->display_name,
            'user_nicename' => $author->user_nicename,
            'user_email' => $author->user_email,
        ],
        'pagination' => $pagination,
        'posts' => $posts_data,
    ];
}
