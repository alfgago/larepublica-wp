<?php
function getSection($request) {
    $slug = $request->get_param('slug');
    switch ($slug) {
        case 'videos':
            return getVideos($request);
        case 'blog':
            return getBlog($request);
        default:
            return getSectionBySlug($request, $slug);
    }
}

function getSectionBySlug($request, $slug) {
    $args = buildQueryArgs($request, $slug);
    return processQuery($args, $slug);
}

function getBlog($request) {
    $args = buildQueryArgs($request, 'blog', 'post', [207, 56]);
    return processQuery($args, 'blog', 'Blog');
}

function buildQueryArgs($request, $slug, $post_type = 'post', $category = null) {
    $current_page = $request->get_param('page') ?? 1;
    $posts_per_page = 48;
    
    $args = [
        'post_type'      => $post_type,
        'post_status'    => 'publish',
        'posts_per_page' => $posts_per_page,
        'paged'          => $current_page,
    ];

    // Si se pasa un arreglo de IDs de categoría, se asume que se quiere filtrar por ellos.
    if ($category) {
        $args['category__in'] = $category;
    } else {
        // Usamos tax_query para filtrar por slug y evitar incluir categorías hijas.
        $args['tax_query'] = [
            [
                'taxonomy'        => 'category',
                'field'           => 'slug',
                'terms'           => $slug,
                'include_children'=> false, // Esto evita que se incluyan posts de categorías hijas.
            ]
        ];
    }
    
    return $args;
}

function getVideos($request) {
    $args = buildQueryArgsForVideos($request);
    return processQuery($args, 'videos', 'Videos', true);
}

function buildQueryArgsForVideos($request) {
    $current_page = $request->get_param('page') ?? 1;
    $posts_per_page = 15;
    return [
        'post_type' => 'videos',
        'post_status' => 'publish',
        'posts_per_page' => $posts_per_page,
        'paged' => $current_page
    ];
}

function processQuery($args, $taxonomy_slug, $name = null, $include_taxonomy_data = true) {
    $query = new WP_Query($args);
    $posts_data = fetchPostsData($query, $name);
    $pagination = calculatePagination($query->found_posts, $args['posts_per_page'], $args['paged']);
    $metadata = $include_taxonomy_data && $taxonomy_slug ? get_yoast_taxonomy_head(get_category_by_slug($taxonomy_slug)->term_id, 'category') : [];
    
    $color = get_field('color', 'category_' . get_category_by_slug($taxonomy_slug)->term_id) ?? 'azul';

    return [
        'sectionName' => $name ?? ($taxonomy_slug ? get_category_by_slug($taxonomy_slug)->name : ''),
        'pagination' => $pagination,
        'posts' => $posts_data,
        'yoast' => $metadata,
        'color' => $color
    ];
}

function fetchPostsData($query, $name) {
    $posts_data = [];
    if ($query->have_posts()) {
        while ($query->have_posts()) {
            $query->the_post();
            
            if ( $name == 'Videos' ) {
              $posts_data[] = getVideoDetails(get_post());  
            } else {
              $posts_data[] = getPostDetailsWithAuthor(get_post());  
            }
            
        }
    }
    wp_reset_postdata();
    return $posts_data;
}

function calculatePagination($total_posts, $posts_per_page, $current_page) {
    $total_pages = ceil($total_posts / $posts_per_page);
    $next_page = $current_page < $total_pages ? $current_page + 1 : null;
    $prev_page = $current_page > 1 ? $current_page - 1 : null;
    return [
        'currentPage' => (int) $current_page,
        'totalPages' => $total_pages,
        'nextPage' => $next_page,
        'prevPage' => $prev_page,
    ];
}
function getVideoDetails($post) {
    // Obtener campos ACF del post
    $acf_fields = get_field('url', $post->ID);

    // Verificar y estructurar específicamente el campo de URL del video
    // $url_video = isset($acf_fields['url']) ? $acf_fields['url'] : null;

    return [
        'title' => $post->post_title,
        'date' => $post->post_date,
        'videoFields' => [
            'urlVideo' => $acf_fields,
        ],
    ];
}
