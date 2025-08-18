<?php

function getSidebar($request)
{
    $slug = "barra-lateral-1";

    $pages = get_posts([
        'name'           => $slug,
        'posts_per_page' => 1,
        'post_type'      => 'barra_lateral',
        'post_status'    => 'publish',
    ]);

    if (empty($pages)) {
        return new WP_Error('page_not_found', 'Page not found.', ['status' => 404]);
    }

    $page = $pages[0];
    $acf_fields = get_fields($page->ID);

    // Procesar sección de videos
    $video_details = [];
    $video_section = $acf_fields['seccion_de_videos'];
    
    if (!empty($video_section['selecciona_videos'])) {
        foreach ($video_section['selecciona_videos'] as $video) {
            $video_details[] = getPostDetails($video); // Procesar detalles del video
        }
    } else {
        // Obtener el video más reciente del post_type 'videos'
        $latest_video = get_posts([
            'post_type'      => 'videos',
            'posts_per_page' => 1,
            'post_status'    => 'publish',
        ]);

        if (!empty($latest_video)) {
            $video_details[] = getPostDetails($latest_video[0]);
        }
    }

    // Procesar sección de opinión
    $posts_details = [];
    $opinion_section = $acf_fields['seccion_de_opinion'];

    if ($opinion_section['cards']['mostrar_por'] === 'category') {
        $category_id = $opinion_section['cards']['categoryPost'][0];
        $posts = get_posts([
            'category'        => $category_id,
            'posts_per_page'  => 5,
            'post_status'     => 'publish',
        ]);
        foreach ($posts as $post) {
            $posts_details[] = getPostDetailsWithAuthor($post);
        }
    } elseif ($opinion_section['cards']['mostrar_por'] === 'manual') {
        $manual_posts = $opinion_section['cards']['manualPost'];
        foreach ($manual_posts as $post) {
            $posts_details[] = getPostDetailsWithAuthor($post);
        }
    }

    // Crear la respuesta personalizada con los campos especificados
    $response = [
        'videoDetails' => $video_details,
        'opinionPosts' => $posts_details,
    ];

    return rest_ensure_response($response);
}
