<?php

function get_specials( $data ) {
    $parent_category_id = 85;

    $suplemento_category_slug = 'suplementos';
    $suplemento_category = get_category_by_slug( $suplemento_category_slug );

    if ( !$suplemento_category ) {
        return new WP_Error( 'invalid_category', 'La categoría "Suplemento" no existe.', [ 'status' => 404 ] );
    }

    $suplemento_category_id = $suplemento_category->term_id;

    $categories = get_categories([
        'parent'     => $parent_category_id,
        'hide_empty' => false,
    ]);

    $results = [];

    foreach ( $categories as $category ) {
        $special_date  = get_field( 'specialDate', 'category_' . $category->term_id );
        $special_cover = get_field( 'specialCover', 'category_' . $category->term_id );

        if ( empty( $special_date ) ) {
            $latest = get_posts([
                'category'    => $category->term_id,
                'numberposts' => 1,
                'orderby'     => 'date',
                'order'       => 'DESC',
                'post_status' => 'publish',
            ]);
            $special_date = !empty($latest) ? get_the_date('d/m/Y', $latest[0]->ID) : null;
        }

        $results[] = [
            'name'      => $category->name,
            'slug'      => $category->slug,
            'type'      => 'Especial',
            'thumbnail' => $special_cover ?: null,
            'date'      => $special_date ?: null,
        ];
    }

    $posts = get_posts([
        'category'    => $suplemento_category_id,
        'numberposts' => -1,
        'orderby'     => 'date',
        'order'       => 'DESC',
        'post_status' => 'publish',
    ]);

    foreach ( $posts as $post ) {
        $thumbnail = get_the_post_thumbnail_url( $post->ID, 'medium' );

        $results[] = [
            'name'      => $post->post_title,
            'slug'      => $post->post_name,
            'type'      => 'Lector',
            'thumbnail' => $thumbnail ?: null,
            'date'      => get_the_date( 'd/m/Y', $post ),
        ];
    }

    usort($results, function($a, $b) {
        $dateA = !empty($a['date']) ? DateTime::createFromFormat('d/m/Y', $a['date']) : false;
        $dateB = !empty($b['date']) ? DateTime::createFromFormat('d/m/Y', $b['date']) : false;

        if (!$dateA || !$dateB) {
            if (!$dateA && !$dateB) return 0;
            return !$dateA ? 1 : -1;
        }

        return $dateB <=> $dateA;
    });

    $page = isset( $data['page'] ) ? intval( $data['page'] ) : 1;
    $per_page = isset( $data['per_page'] ) ? intval( $data['per_page'] ) : 12;

    $total_items = count( $results );
    $offset = ( $page - 1 ) * $per_page;
    $paged_results = array_slice( $results, $offset, $per_page );

    return [
        'data'         => $paged_results,
        'total_items'  => $total_items,
        'total_pages'  => ceil( $total_items / $per_page ),
        'current_page' => $page,
        'per_page'     => $per_page,
    ];
}
