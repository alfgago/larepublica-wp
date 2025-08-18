<?php

function getPost($request) {
    $slug = $request->get_param('slug');
    $slug = str_replace('$', '', $slug);
    $slug = str_replace('¢', 'c', $slug);
    $slug = str_replace('₵', 'c', $slug); 
    $slug = str_replace('₡', 'c', $slug); 
    
    if ($slug == 'latest') {
        return getLatestPosts();
    }
    // Si el slug es numérico, buscar por ID e incluir drafts y pending.
    if (is_numeric($slug)) {
        return getPostById((int)$slug);
    }
    
    return getPostBySlug($slug);
}


function getPostBySlug($slug) {
    $posts = get_posts([
        'name'           => $slug,
        'posts_per_page' => 1,
        'post_type'      => 'post',
        'post_status'    => 'publish',
    ]);

    if (empty($posts)) {
        return ['code' => 'post_not_found'];
    }

    $post = $posts[0];

    return getDetails($post);
    
}

function getPostById($id) {
    $post = get_post($id, OBJECT, 'raw');

    if (!$post) {
        $post = getPostByImportedId($id);
        if (!$post) {
            return ['code' => 'post_not_found'];
        }
    }
    return getDetails($post);
}

function getPostByImportedId($imported_id) {
    $args = [
        'post_type'      => 'post',
        'posts_per_page' => 1,
        'meta_query'     => [
            [
                'key'   => 'imported_id',
                'value' => $imported_id,
            ]
        ],
        'post_status'    => ['publish', 'draft', 'pending'], // Puedes agregar otros estados si ocupás
    ];
    $posts = get_posts($args);
    return !empty($posts) ? $posts[0] : null;
}
    
function getDetails($post) {
    // Simplificación de la obtención de datos, evitando llamadas repetidas a la base de datos.
    $acf_fields = get_fields($post->ID);
    $thumbnail_data = getThumbnailData($post->ID);
    $post_authors = get_post_authors($post);
    $yoast_head = get_yoast_post_head($post->ID);

    $final_blocks = processPostBlocks($post->post_content);

    return [
        'ID'           => $post->ID,
        'slug' => $post->post_name,
        'title'   => $post->post_title,
        'thumbnail'    => $thumbnail_data,
        'date'         => date("M j, Y", strtotime($post->post_date)),
        'categories'   => getPostCategories($post->ID),
        'author'       => $post_authors,
        'customFields' => $acf_fields,
        'editorBlocks'       => $final_blocks,
        'content'      => $post->post_content,
        'yoast'        => $yoast_head
    ];
}

function getThumbnailData($postId) {
    $thumbnail_id = get_post_thumbnail_id($postId);
    return $thumbnail_id ? getImageData($thumbnail_id) : null;
}


function getLatestPosts() {
    $latest_posts = get_posts([
        'posts_per_page' => 30,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'category_name'  => 'ultima-hora',
        'post_type'      => 'post',
        'post_status'    => 'publish',
    ]);

    return array_map('getPostDetails', $latest_posts);
}
