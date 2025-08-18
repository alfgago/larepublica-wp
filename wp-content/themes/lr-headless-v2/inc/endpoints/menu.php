<?php

function processMenuItem($item) {
  // Crear una estructura básica con title, url y classes
  $processedItem = new stdClass(); // Crear un objeto vacío para mantener la estructura similar
  $processedItem->title = $item->title;
  $processedItem->url = $item->url;
  $processedItem->color = "gray";

  // Agregar las clases del menú
  $processedItem->classes = implode(' ', $item->classes);

  return $processedItem;
}


function buildMenuTree($items, $parent_id = 0) 
{
  $branch = array();

  foreach ($items as $item) {
      if ($item->menu_item_parent == $parent_id) {
          $children = buildMenuTree($items, $item->ID);
          $processedItem = processMenuItem($item); // Usar la función para procesar el ítem

          // Si hay hijos, adjuntarlos al ítem procesado
          if ($children) {
              $processedItem->childrens = $children;
          }
          
          $branch[] = $processedItem; 
      }
  }

  return $branch;
}

function getMenu($name) {
    $menu = wp_get_nav_menu_object($name);

    if (!$menu) {
        return new WP_Error('not_found', 'Menu not found', array('status' => 404));
    }

    // Obtener campos personalizados asociados con el menú
    $customFields = [];
    if (function_exists('get_fields')) {
        $customFields = get_fields('nav_menu_' . $menu->term_id);
    }

    $menu_data = array(
        'id' => $menu->term_id,
        'name' => $menu->name,
        'slug' => $menu->slug,
        'items' => buildMenuTree(wp_get_nav_menu_items($menu->term_id)),
    );

    // Procesar categorías para obtener el último post de cada una sólo si el menú es 'header'
    $latestPosts = []; // Preparar un arreglo para almacenar todos los posts procesados
    if ($name === 'header' && !empty($customFields['categorias_menu'])) {
        foreach ($customFields['categorias_menu'] as $category) {
            $term_id = $category['categoria']->term_id; // Acceso correcto al term_id como propiedad del objeto
            $posts = get_posts([
                'category' => $term_id,
                'posts_per_page' => 1, // Sólo el último post
                'post_status' => 'publish'
            ]);

            if (!empty($posts)) {
                $postDetails = getPostDetails($posts[0]); // Procesar el último post
                $latestPosts[] = $postDetails; // Añadir los detalles procesados al arreglo de latestPosts
            }
        }
    }
    $menu_data['latestPosts'] = $latestPosts; // Incluir los últimos posts procesados

    return $menu_data;
}


function getHeader()
{
  return [
    'menu' => getMenu('header'),
  ];
}

function getFooter()
{
  return [
    'menu' => getMenu('Footer'),
  ];
}

function get_global_acf_fields() {
    // Obtener el campo 'redes_sociales' desde la página de opciones ACF
    $socialMediaSettings = get_field('redes_sociales', 'option');

    $socialMedia = [];
    if (!empty($socialMediaSettings)) {
        foreach ($socialMediaSettings as $key => $media) {
            if (!empty($media)) {
                $socialMedia[$key] = [
                    'title' => $media['title'] ?? '',
                    'url' => $media['url'] ?? '',
                    'target' => $media['target'] ?? '_self'
                ];
            }
        }
    }

    return [
        'globals' => [
            'socialMedia' => $socialMedia
        ]
    ];
}



function getLayoutMenu($request)
{
    $name = $request->get_param('type');
    
    if ($name == 'footer') {
        return [
            'menu' => getMenu('footer'),
        ];
    } elseif ($name == 'socials') {
        return 
            get_global_acf_fields();
    
    }

    return [
        'menu' => getMenu('header'),
    ];
}
