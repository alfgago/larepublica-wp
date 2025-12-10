<?php
function acf_get_group_values($post_id, $group_key)
{
    if (!function_exists('acf_get_fields') || !function_exists('get_field')) return [];
    $fields = acf_get_fields($group_key);
    if (!$fields || !is_array($fields)) return [];
    $out = [];
    foreach ($fields as $f) {
        if (empty($f['name'])) continue;
        $out[$f['name']] = get_field($f['name'], $post_id);
    }
    return $out;
}
function getForms($title)
{
  $forms = array();

  $args = array(
    'post_type' => 'wpcf7_contact_form',
    'posts_per_page' => 1,
    'post_status' => 'publish',
    'title' => $title, 
  );

  $formsQuery = get_posts($args);


  if (!empty($formsQuery)) {
    $form = $formsQuery[0];
    $formId = $form->ID;
    $formTitle = $form->post_title;
    $cf7 = WPCF7_ContactForm::get_instance($formId);
    $fields = $cf7->scan_form_tags();

    $forms[] = [
      'id' => $formId,
      'title' => $formTitle,
      'fields' => $fields,
    ];
  }

  return rest_ensure_response($forms);
}
function getPage($request)
{
    $slug = $request->get_param('slug');

    $pages = get_posts([
        'name'           => $slug,
        'posts_per_page' => 1,
        'post_type'      => 'page',
        'post_status'    => 'publish',
    ]);

    if (empty($pages)) {
        return new WP_Error('page_not_found', 'Page not found.', ['status' => 404]);
    }

    $page = $pages[0];

    $blocks     = processPostBlocks($page->post_content);
    $yoast_head = get_yoast_post_head($page->ID);
    $acf_fields = get_fields($page->ID);

    $response = [
        'ID'     => $page->ID,
        'title'  => $page->post_title,
        'yoast'  => $yoast_head,
        'blocks' => $blocks,
    ];

    if ((int)$page->ID === 1256141) {
        $response['recicla']  = acf_get_group_values($page->ID, 'group6906a0f653d5e');
        $response['name']     = $page->post_title;
        $response['date']     = get_the_date('Y-m-d', $page); 
        $response['authors']  = function_exists('get_post_authors') ? get_post_authors($page) : [];
        $response['form']     = getForms('Newsletter');
        $thumb_id = get_post_thumbnail_id($page->ID);
        
        if ($thumb_id) {
            $full = wp_get_attachment_image_src($thumb_id, 'full');
            $response['thumbnail'] = $full ? $full[0] : null; // solo URL
        } else {
            $response['thumbnail'] = null;
        }
    }

    $response['customFields'] = ($slug === 'inicio' && function_exists('formatHomeACF'))
        ? formatHomeACF($acf_fields)
        : $acf_fields;

    return rest_ensure_response($response);
}


function formatHomeACF($acf_fields)
{
    $formatted = [
        'featuredPost' => getPostDetailsWithAuthor($acf_fields['featuredPost']),
        'secondSection' => getLastPostExcludingUltimaHora(4, $acf_fields['secondSection']),
        'thirdSection' => processThirdSection($acf_fields['thirdSection']),
        'extraSection' => processSection($acf_fields['extraSection']),
        'fourthSection' => processSection($acf_fields['fourthSection']),
        'fifthSection' => processSection($acf_fields['fifthSection']),
    ];

    return $formatted;
}

function processSection($section)
{
    $posts = [];
    $categoryPosts = [];

    // Verifica si la sección debe mostrar posts de una categoría o posts manuales
    if (isset($section['notas']['displayOption']) && $section['notas']['displayOption'] === 'category' && is_array($section['notas']['categoryPost'])) {

        $posts = getLastPostByCategory($section['notas']['categoryPost']);
    } elseif (isset($section['notas']['manualPost']) && is_array($section['notas']['manualPost'])) {
        $posts = array_map(function ($post) {
            return getPostDetailsWithAuthor($post); // Asegúrate de obtener el objeto post correctamente
        }, $section['notas']['manualPost']);
    }

    // Procesa firstPost y secondPost si existen
    if (isset($section['firstPost']) && is_array($section['firstPost'])) {
        $firstPosts = array_map('getPostDetailsWithAuthor', $section['firstPost']);
        $posts = array_merge($posts, $firstPosts);
    }
    if (isset($section['secondPost']) && is_array($section['secondPost'])) {
        $secondPosts = array_map('getPostDetailsWithAuthor', $section['secondPost']);
        $posts = array_merge($posts, $secondPosts);
    }

    $firstCategory = "";

    // Procesa firstPost si existe
    if (isset($section['first_category_post'])) {
        $firstCategory = $section['first_category_post'];
        $firstPostsRaw = get_posts([
            'posts_per_page' => 1,
            'category' => $firstCategory,
            'post_status' => 'publish',
        ]);

        $firstPosts = array_map('getPostDetailsWithAuthor', $firstPostsRaw);
        $categoryPosts = array_merge($categoryPosts, $firstPosts);
    }

    // Procesa secondPost si existe
    if (isset($section['second_category_post'])) {
        $secondCategory = $section['second_category_post'];
        $postsPerPage = ($firstCategory === $secondCategory) ? 2 : 1;

        $secondPostsRaw = get_posts([
            'posts_per_page' => $postsPerPage,
            'category' => $secondCategory,
            'post_status' => 'publish',
        ]);

        if (!empty($secondPostsRaw)) {
            $selectedSecondPost = ($firstCategory === $secondCategory && count($secondPostsRaw) > 1)
                ? [$secondPostsRaw[1]] // Penúltimo
                : [$secondPostsRaw[0]]; // Último

            $secondPostsCat = array_map('getPostDetailsWithAuthor', $selectedSecondPost);
            $categoryPosts = array_merge($categoryPosts, $secondPostsCat);
        }
    }
    return [
        'title' => $section['titulo'] ?? '',
        'urlTitle' => $section['url_title'] ?? '',
        'posts' => $posts,
        'categoryPosts'  => $categoryPosts
    ];
}

function getLastPostByCategory($category_id)
{
    $args = [
        'posts_per_page' => 4,
        'category'       => $category_id,
        'post_status'    => 'publish'
    ];

    $posts = get_posts($args);

    if (!empty($posts)) {
        $result = [];
        foreach ($posts as $post) {
            $result[] = getPostDetailsWithAuthor($post);
        }
        return $result;
    }

    return [];
}

function getLastPostExcludingUltimaHora($count = 1, $section)
{
    // Slugs de las categorías a excluir
    $excluded_slugs = ['ultima-hora', 'ultima-hora-2', 'bbc-news-mundo', 'comunicados-digitales'];

    // Convertir slugs en IDs
    $excluded_ids = array_filter(array_map(function ($slug) {
        $cat = get_category_by_slug($slug);
        return $cat ? $cat->term_id : null;
    }, $excluded_slugs));

    $args = [
        'posts_per_page' => $count,
        'category__not_in' => $excluded_ids,
        'post_status' => 'publish',
    ];

    $posts = get_posts($args);

    if (!empty($posts)) {

        return [
            'title' => $section['titulo'] ?? '',
            'urlTitle' => $section['url_title'] ?? '',
            'posts' => array_map('getPostDetailsWithAuthor', $posts)
        ];
    }

    return [];
}

function processThirdSection($section)
{
    // Inicia con datos básicos de la sección
    $sectionData = [
        'habiltar_seleccionar_especial' =>  $section['habiltar_seleccionar_especial'],
        'desplegar_al_inicio_de_pagina' => $section['desplegar_al_inicio_de_pagina'],
        'ocultar_seccion' => $section['ocultar_seccion'],
        'title' => $section['titulo'] ?? '',
        'url_title' => $section['url_del_titulo'] ?? '',
        'promotionImage' => $section['promotionImage'] ?? false,
        'special' => (object)[] // Inicializa como objeto vacío
    ];

    // Verifica y procesa 'selectSpecial' si existe
    if (isset($section['selectSepcial']) && is_object($section['selectSepcial'])) {
        $specialCategoryAcf = getCategoryAcf($section['selectSepcial']->term_id);
        $sectionData['special'] = (object)[
            'name' => $section['selectSepcial']->name,
            'slug' => $section['selectSepcial']->slug,
            'acf' => $specialCategoryAcf
        ];
    }

    return $sectionData;
}

function getCategoryAcf($categoryId)
{
    // Obtiene los Advanced Custom Fields para una categoría específica
    $acf = get_fields("category_" . $categoryId); // Asegúrate de que este prefijo coincide con cómo se almacenan los ACF de categorías
    return $acf;
}
