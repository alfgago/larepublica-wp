<?php

function cleanNbspRecursive($value) {
    if (is_string($value)) {
        return preg_replace('/&nbsp;+/u', ' ', $value);
    } elseif (is_array($value)) {
        return array_map('cleanNbspRecursive', $value);
    }
    return $value;
}


function get_yoast_post_head($post_id) {
    $data = [];

    if (function_exists('YoastSEO')) {
        $meta_helper = YoastSEO()->classes->get(Yoast\WP\SEO\Surfaces\Meta_Surface::class);
        $meta = $meta_helper->for_post($post_id);
        
        if (is_object($meta) && method_exists($meta, 'get_head')) {
            $data = $meta->get_head()->html;
        }
    }
    return $data;
}

function get_yoast_taxonomy_head($term_id, $taxonomy) {
    $data = [];

    if (function_exists('YoastSEO')) {
        $meta_helper = YoastSEO()->classes->get(Yoast\WP\SEO\Surfaces\Meta_Surface::class);
        
        // Obteniendo los metadatos para una taxonomía
        $meta = $meta_helper->for_term($term_id, $taxonomy);

        if (is_object($meta) && method_exists($meta, 'get_head')) {
            $data = $meta->get_head()->html;
        }
    }

    return $data;
}

function getImageData($imageId, $innerHTML = "")
{
    $id = $imageId;
    $full_image = wp_get_attachment_image_src($imageId, 'large');
    $mediumLarge_image = wp_get_attachment_image_src($imageId, 'medium_large');
    $medium_image = wp_get_attachment_image_src($imageId, 'medium');
    $thumbnail_image = wp_get_attachment_image_src($imageId, 'thumbnail');
    $image_alt = get_post_meta($imageId, '_wp_attachment_image_alt', true);

    // Verificar si la URL de la imagen existe
    if (!$thumbnail_image || !$thumbnail_image[0]) {
        return null; // Retorna null si la URL de la imagen es null
    }

    // Obtener el valor del caption de la etiqueta <em> en el innerHTML
    $caption = "";
    if (!empty($innerHTML)) {
        preg_match('/<em>(.*?)<\/em>/', $innerHTML, $matches);
        if (!empty($matches[1])) {
            $caption = $matches[1];
        }
    }

    $image_caption = wp_get_attachment_caption($imageId);

    // Utilizar el caption de <em> si está presente
    if (!empty($caption)) {
        $image_caption = $caption;
    }

    $image_author = get_post_meta($imageId, '_wp_attachment_source_name', true);
    
   return [
        'node' => [
            "sourceUrl" => $medium_image[0],
            "mediumSrc" => $mediumLarge_image[0],
            "fullSrc" => $full_image[0],
            "thumbnailSrc" => $thumbnail_image[0],
            "width" => $medium_image[1],
            "height" => $medium_image[2],
            "altText" => $image_alt,
            "caption" => $image_caption,
            "author" => $image_author,
            "id" => $id,
        ]
    ];
}


function get_post_authors($post) {
    $coauthors = get_coauthors($post->ID);
    $coauthors_info = array();

    foreach ($coauthors as $coauthor) {
        $author_info = new stdClass(); // Crear un objeto para cada coautor

        // Nombre del autor
        if (isset($coauthor->type) && $coauthor->type == 'guest-author') {
            $author_info->name = $coauthor->display_name;
            $author_info->email = isset($coauthor->user_email) ? $coauthor->user_email : 'No email provided';
            $author_info->description = isset($coauthor->description) ? $coauthor->description : '';
        } elseif (isset($coauthor->data) && is_object($coauthor->data)) {
            if (isset($coauthor->data->display_name)) {
                $author_info->name = $coauthor->data->display_name;
            }
            if (isset($coauthor->data->user_email)) {
                $author_info->email = $coauthor->data->user_email;
            } else {
                $author_info->email = 'No email provided';
            }
            if (isset($coauthor->data->description)) {
                $author_info->description = $coauthor->data->description;
            } else {
                $author_info->description = '';
            }
        }

        // Avatar del autor
        if (isset($coauthor->ID)) {
            $author_info->avatar = get_avatar_url($coauthor->ID);
        } else {
            $author_info->avatar = get_avatar_url('default'); // Puede usar un URL por defecto si no hay ID
        }

        if (!empty($author_info->name)) { // Asegurar que solo añadimos autores con nombres
            $coauthors_info[] = $author_info;
        }
    }

    return $coauthors_info;
}


function getSelectedPost($post_id) {
    // Obtener el post basado en el ID proporcionado
    $post = get_post($post_id);
    if (!$post) {
        return null;  // Retorna nulo si no hay un post
    }

    // Obtener el ID de la imagen destacada
    $thumbnail_id = get_post_thumbnail_id($post->ID);

    // Preparar la estructura del post seleccionado
    $selected_post = [
        'id' => $post->ID,
        'slug' => $post->post_name,
        'categories' => [
            'edges' => array_map(function ($cat) {
                return ['node' => ['name' => $cat->name]];
            }, get_the_category($post->ID))
        ],
        'excerpt' => get_the_excerpt($post),
        'featuredImage' => [
            'node' => [
                'sourceUrl' => get_the_post_thumbnail_url($post->ID, 'large'),
                'altText' => get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true) // Obtener el alt text de la imagen
            ]
        ],
        'title' => get_the_title($post)
    ];

    return $selected_post;
}

function getPostDetails($post) {
    $thumbnail_id = get_post_thumbnail_id($post->ID);
    $image_data   = getImageData($thumbnail_id);
    $acf_fields   = get_fields($post->ID);
    $categories   = getPostCategories($post->ID);

    $post_details = [
        'title'        => $post->post_title,
        'slug'         => $post->post_name,
        'featuredImage'=> $image_data,
        'excerpt'      => get_the_excerpt($post->ID),
        'date'         => $post->post_date,
        'customFields' => $acf_fields,
        'categories'   => $categories
    ];

    // 🔥 limpieza global de &nbsp;
    return cleanNbspRecursive($post_details);
}

function getPostDetailsWithAuthor($post) {
    $thumbnail_id = get_post_thumbnail_id($post->ID);
    $image_data   = getImageData($thumbnail_id);
    $acf_fields   = get_fields($post->ID);
    $categories   = getPostCategories($post->ID);
    $author       = get_post_authors($post);
    
    $post_details = [
        'title'        => $post->post_title,
        'slug'         => $post->post_name,
        'featuredImage'=> $image_data,
        'excerpt'      => get_the_excerpt($post->ID),
        'date'         => $post->post_date,
        'customFields' => $acf_fields,
        'categories'   => $categories,
        'authors'      => $author
    ];

    // 🔥 limpieza global de &nbsp;
    return cleanNbspRecursive($post_details);
}

function getPostCategories($postID) {
    // Obtiene las categorías del post
    $categories = get_the_category($postID);
    $primary_category_id = get_primary_category_id($postID);  // Obtiene el ID de la categoría principal
    $category_details = [];
    $primary_category_detail = [];

    if (!empty($categories)) {
        foreach ($categories as $category) {
            $color = get_field('color', 'category_' . $category->term_id) ?? 'azul';

            // Prepara los detalles de la categoría
            $details = [
                'name' => $category->name,
                'slug' => $category->slug,
                'color' => $color
            ];

            // Si es la categoría principal, almacénalo para añadirlo primero
            if ($category->term_id == $primary_category_id) {
                $primary_category_detail = $details;
            } else {
                $category_details[] = $details;
            }
        }
    }

    // Asegura que la categoría principal esté al frente si existe
    if (!empty($primary_category_detail)) {
        array_unshift($category_details, $primary_category_detail);
    }

    return ['nodes' => $category_details];  // Encapsula las categorías en un objeto 'nodes'
}


function get_primary_category_id($post_id) {
    if (class_exists('WPSEO_Primary_Term')) {
        $wpseo_primary_term = new WPSEO_Primary_Term('category', $post_id);
        $primary_term_id = $wpseo_primary_term->get_primary_term();

        if ($primary_term_id) {
            return $primary_term_id;
        }
    }

    $categories = get_the_category($post_id);
    return (!empty($categories)) ? $categories[0]->term_id : null;
}



function processPostBlocks($post_content) {
    $blocks = parse_blocks($post_content);
    $processed_blocks = array_map(function ($block) {
        if ($block['blockName'] == 'acf/select-post') {
            $block['attrs']['related_post_data'] = getSelectedPost($block['attrs']['data']['related_post']);
        } elseif ($block['blockName'] == 'core/image' && isset($block['attrs']['id'])) {
            $block['attrs']['image_data'] = getImageData($block['attrs']['id']);
        } elseif  ($block['blockName'] == 'acf/reference-text') {
            $block['attrs'] = transformReferenceTextData($block['attrs']['data']); 
        } elseif ($block['blockName'] === 'core/shortcode') {
            // Soporta bloques con varios shortcodes o saltos de línea
            $shortcode_content = '';
            foreach ($block['innerContent'] as $shortcode) {
                // Limpia etiquetas y espacios
                $shortcode = $shortcode = trim($shortcode);
                if (!empty($shortcode)) {
                    $shortcode_content .= do_shortcode($shortcode);
                }
            }
            $block['renderedHtml'] = $shortcode_content;
        } else {
            $block['renderedHtml'] = renderBlockHtml($block);
        } 
        
        $block = cleanNbspRecursive($block);

        return $block;
    }, array_filter($blocks, function ($block) {
        return $block['blockName'] !== null;
    }));

    return array_values($processed_blocks);
}

function renderBlockHtml($block) {
    if (empty($block['innerContent']) && empty($block['innerBlocks'])) {
        return $block['innerHTML'];
    }

    $output = '';
    foreach ($block['innerContent'] as $index => $contentPiece) {
        if ($contentPiece === null && isset($block['innerBlocks'][$index])) {
            // Renderiza recursivamente los innerBlocks
            $output .= renderBlockHtml($block['innerBlocks'][$index]);
        } else {
            // Directamente agrega el contenido HTML o reemplaza los placeholders con innerBlocks
            $output .= $contentPiece ?? '';
        }
    }
    return $output;
}

function transformReferenceTextData($data) {
    $result = [];
    
    // Determinar cuántos grupos hay (suponiendo que 'referencegroup' contiene el total de grupos)
    $groupCount = $data['referencegroup'];

    for ($i = 0; $i < $groupCount; $i++) {
        // Construir el prefijo basado en el índice actual
        $prefix = "referencegroup_" . $i;
        
        // Crear un objeto (array asociativo) para cada grupo
        $group = [
            'referencetitle' => $data["{$prefix}_referencetitle"] ?? 'N/A',
            'selector' => $data["{$prefix}_selector"] ?? 'N/A',
            // Asumiendo que deseas mantener también los ID de los campos (quitar si no es necesario)
            'referencetitle_field_id' => $data["_{$prefix}_referencetitle"] ?? 'N/A',
            'selector_field_id' => $data["_{$prefix}_selector"] ?? 'N/A',
        ];

        // Agregar el grupo al resultado
        $result[] = $group;
    }

    return $result;
}
