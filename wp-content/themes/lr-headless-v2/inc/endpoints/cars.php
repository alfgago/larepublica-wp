<?php

function getCars() {
    
    $posts = get_posts([
        'posts_per_page' => -1,
        'post_type'      => 'autos',
        'post_status'    => 'publish',
    ]);

    $formatted_posts = [];

    foreach ($posts as $post) {
        $acf_fields = get_fields($post->ID);
        $thumbnail_data = getThumbnailData($post->ID);

        $formatted_posts[] = [
            'ID'           => $post->ID,
            'slug'         => $post->post_name,
            'title'        => $post->post_title,
            'thumbnail'    => $thumbnail_data,
            'customFields' => $acf_fields,
            'content'      => $post->post_content,
        ];
    }

    return $formatted_posts;
}