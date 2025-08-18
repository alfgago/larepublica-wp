<?php

function get_specials( $data ) {
    // ID de la categoría principal para las subcategorías
    $parent_category_id = 85;

    // ID de la categoría "Suplemento" para los posts
    $suplemento_category_slug = 'suplementos';
    $suplemento_category = get_category_by_slug( $suplemento_category_slug );

    if ( !$suplemento_category ) {
        return new WP_Error( 'invalid_category', 'La categoría "Suplemento" no existe.', [ 'status' => 404 ] );
    }

    $suplemento_category_id = $suplemento_category->term_id;

    // Obtiene las subcategorías
    $categories = get_categories([
        'parent'     => $parent_category_id,
        'hide_empty' => false,
    ]);

    // Array para almacenar los datos combinados
    $results = [];

    // Subcategorías
    foreach ( $categories as $category ) {
        // Obtiene el valor de ACF para cada subcategoría
        $special_date = get_field( 'specialDate', 'category_' . $category->term_id );
        $special_cover = get_field( 'specialCover', 'category_' . $category->term_id );

        $results[] = [
            'name'      => $category->name,
            'slug'      => $category->slug,
            'type'      => 'Especial',
            'thumbnail' => $special_cover ? $special_cover : null,
            'date'      => $special_date ? $special_date : null,
        ];
    }

    // Posts en la categoría "Suplemento"
    $posts = get_posts([
        'category'    => $suplemento_category_id,
        'numberposts' => -1, // Obtener todos los posts (puedes ajustar este valor)
        'orderby'     => 'date',
        'order'       => 'DESC',
    ]);

    foreach ( $posts as $post ) {
        $thumbnail = get_the_post_thumbnail_url( $post->ID, 'medium' );

        $results[] = [
            'name'      => $post->post_title,
            'slug'      => $post->post_name,
            'type'      => 'Lector',
            'thumbnail' => $thumbnail ? $thumbnail : null,
            'date'      => get_the_date( 'd/m/Y', $post ),
        ];
    }

    // Ordena los resultados por fecha
    usort($results, function($a, $b) {
        $dateA = DateTime::createFromFormat('d/m/Y', $a['date']);
        $dateB = DateTime::createFromFormat('d/m/Y', $b['date']);
    
        if (!$dateA || !$dateB) {
            // Handle cases where dates are null or malformed
            if (!$dateA && !$dateB) {
                return 0; // Both dates are invalid, treat them as equal
            }
            return !$dateA ? 1 : -1; // Sort invalid dates to the end
        }
    
        // Convert dates to Y-m-d format for proper comparison
        $formattedDateA = $dateA->format('Y-m-d');
        $formattedDateB = $dateB->format('Y-m-d');
    
        return strcmp($formattedDateB, $formattedDateA);
    });
    
    // Parámetros de paginación
    $page = isset( $data['page'] ) ? intval( $data['page'] ) : 1;
    $per_page = isset( $data['per_page'] ) ? intval( $data['per_page'] ) : 12;

    $total_items = count( $results );
    $offset = ( $page - 1 ) * $per_page;
    $paged_results = array_slice( $results, $offset, $per_page );

    // Devuelve la respuesta con datos combinados y paginados
    return [
        'data'        => $paged_results,
        'total_items' => $total_items,
        'total_pages' => ceil( $total_items / $per_page ),
        'current_page'=> $page,
        'per_page'    => $per_page,
    ];
}