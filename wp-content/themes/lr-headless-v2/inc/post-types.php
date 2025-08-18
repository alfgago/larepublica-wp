<?php


// Función para registrar el Custom Post Type "Barra Lateral"
function registrar_barra_lateral_post_type() {
    $labels = array(
        'name'                  => _x( 'Barras Laterales', 'Post Type General Name', 'text_domain' ),
        'singular_name'         => _x( 'Barra Lateral', 'Post Type Singular Name', 'text_domain' ),
        'menu_name'             => __( 'Barras Laterales', 'text_domain' ),
        'name_admin_bar'        => __( 'Barra Lateral', 'text_domain' ),
        'archives'              => __( 'Archivo de Barras Laterales', 'text_domain' ),
        'attributes'            => __( 'Atributos de Barra Lateral', 'text_domain' ),
        'parent_item_colon'     => __( 'Barra Lateral Padre:', 'text_domain' ),
        'all_items'             => __( 'Todas las Barras Laterales', 'text_domain' ),
        'add_new_item'          => __( 'Añadir Nueva Barra Lateral', 'text_domain' ),
        'add_new'               => __( 'Añadir Nueva', 'text_domain' ),
        'new_item'              => __( 'Nueva Barra Lateral', 'text_domain' ),
        'edit_item'             => __( 'Editar Barra Lateral', 'text_domain' ),
        'update_item'           => __( 'Actualizar Barra Lateral', 'text_domain' ),
        'view_item'             => __( 'Ver Barra Lateral', 'text_domain' ),
        'view_items'            => __( 'Ver Barras Laterales', 'text_domain' ),
        'search_items'          => __( 'Buscar Barra Lateral', 'text_domain' ),
        'not_found'             => __( 'No encontrada', 'text_domain' ),
        'not_found_in_trash'    => __( 'No encontrada en la papelera', 'text_domain' ),
        'featured_image'        => __( 'Imagen Destacada', 'text_domain' ),
        'set_featured_image'    => __( 'Establecer Imagen Destacada', 'text_domain' ),
        'remove_featured_image' => __( 'Eliminar Imagen Destacada', 'text_domain' ),
        'use_featured_image'    => __( 'Usar como Imagen Destacada', 'text_domain' ),
        'insert_into_item'      => __( 'Insertar en Barra Lateral', 'text_domain' ),
        'uploaded_to_this_item' => __( 'Subido a esta Barra Lateral', 'text_domain' ),
        'items_list'            => __( 'Lista de Barras Laterales', 'text_domain' ),
        'items_list_navigation' => __( 'Navegación de lista de Barras Laterales', 'text_domain' ),
        'filter_items_list'     => __( 'Filtrar lista de Barras Laterales', 'text_domain' ),
    );
    $args = array(
        'label'                 => __( 'Barra Lateral', 'text_domain' ),
        'description'           => __( 'Post Type para Barras Laterales', 'text_domain' ),
        'labels'                => $labels,
        'supports'              => array( 'title', 'editor', 'thumbnail' ),
        'taxonomies'            => array( 'category', 'post_tag' ),
        'hierarchical'          => false,
        'public'                => false,
        'show_ui'               => true,
        'show_in_menu'          => true,
        'menu_position'         => 5,
        'show_in_admin_bar'     => true,
        'show_in_nav_menus'     => true,
        'can_export'            => true,
        'has_archive'           => false,
        'exclude_from_search'   => true,
        'publicly_queryable'    => true,
        'capability_type'       => 'post',  
        'show_in_rest'          => true,
        'show_in_graphql'       => true,
        'graphql_single_name'   => 'sidebar',  
		'template'              => array(
			array( 'core/paragraph', array(
				'placeholder' => 'Agregue aquí su contenido',
			) ),
		),
    );
    register_post_type( 'barra_lateral', $args );
}
add_action( 'init', 'registrar_barra_lateral_post_type', 0 );


// Función para registrar el Custom Post Type "Videos"
function registrar_videos_post_type() {
    $labels = array(
        'name'                  => _x( 'Videos', 'Post Type General Name', 'text_domain' ),
        'singular_name'         => _x( 'Video', 'Post Type Singular Name', 'text_domain' ),
        'menu_name'             => __( 'Videos', 'text_domain' ),
        'name_admin_bar'        => __( 'Video', 'text_domain' ),
        'archives'              => __( 'Archivo de Videos', 'text_domain' ),
        'attributes'            => __( 'Atributos de Video', 'text_domain' ),
        'parent_item_colon'     => __( 'Video Padre:', 'text_domain' ),
        'all_items'             => __( 'Todos los Videos', 'text_domain' ),
        'add_new_item'          => __( 'Añadir Nuevo Video', 'text_domain' ),
        'add_new'               => __( 'Añadir Nuevo', 'text_domain' ),
        'new_item'              => __( 'Nuevo Video', 'text_domain' ),
        'edit_item'             => __( 'Editar Video', 'text_domain' ),
        'update_item'           => __( 'Actualizar Video', 'text_domain' ),
        'view_item'             => __( 'Ver Video', 'text_domain' ),
        'view_items'            => __( 'Ver Videos', 'text_domain' ),
        'search_items'          => __( 'Buscar Video', 'text_domain' ),
        'not_found'             => __( 'No encontrado', 'text_domain' ),
        'not_found_in_trash'    => __( 'No encontrado en la papelera', 'text_domain' ),
        'featured_image'        => __( 'Imagen Destacada', 'text_domain' ),
        'set_featured_image'    => __( 'Establecer Imagen Destacada', 'text_domain' ),
        'remove_featured_image' => __( 'Eliminar Imagen Destacada', 'text_domain' ),
        'use_featured_image'    => __( 'Usar como Imagen Destacada', 'text_domain' ),
        'insert_into_item'      => __( 'Insertar en Video', 'text_domain' ),
        'uploaded_to_this_item' => __( 'Subido a este Video', 'text_domain' ),
        'items_list'            => __( 'Lista de Videos', 'text_domain' ),
        'items_list_navigation' => __( 'Navegación de lista de Videos', 'text_domain' ),
        'filter_items_list'     => __( 'Filtrar lista de Videos', 'text_domain' ),
    );
    $args = array(
        'label'                 => __( 'Video', 'text_domain' ),
        'description'           => __( 'Post Type para Videos', 'text_domain' ),
        'labels'                => $labels,
        'supports'              => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
        'taxonomies'            => array( 'category', 'post_tag' ),
        'hierarchical'          => false,
        'public'                => true,
        'show_ui'               => true,
        'show_in_menu'          => true,
        'menu_position'         => 5,
        'show_in_admin_bar'     => true,
        'show_in_nav_menus'     => true,
        'can_export'            => true,
        'has_archive'           => true,
        'exclude_from_search'   => false,
        'publicly_queryable'    => true,
        'capability_type'       => 'post',
        'show_in_graphql'          => true,
        'graphql_single_name'   => 'video',
        'graphql_plural_name'   => 'videos',
        'menu_icon'             => 'dashicons-video-alt3', // Icono en el menú de administración
    );
    register_post_type( 'videos', $args );
}
add_action( 'init', 'registrar_videos_post_type', 0 );


add_action('init', 'register_analytics_tag_taxonomy');
function register_analytics_tag_taxonomy() {
    $labels = [
        'name'              => _x('Analytics Tags', 'taxonomy general name'),
        'singular_name'     => _x('Analytics Tag', 'taxonomy singular name'),
        'search_items'      => __('Search Analytics Tags'),
        'all_items'         => __('All Analytics Tags'),
        'edit_item'         => __('Edit Analytics Tag'),
        'update_item'       => __('Update Analytics Tag'),
        'add_new_item'      => __('Add New Analytics Tag'),
        'new_item_name'     => __('New Analytics Tag Name'),
        'menu_name'         => __('Analytics Tag'),
    ];

    $args = [
        'hierarchical'      => false,
        'labels'            => $labels,
        'show_ui'           => true,
        'show_admin_column' => true,
        'query_var'         => true,
        'rewrite'           => ['slug' => 'analytics-tag'],
    ];

    register_taxonomy('analytics_tag', ['post'], $args);
}

// Función para registrar el Custom Post Type "Autos"
function registrar_autos_post_type() {
    $labels = array(
        'name'                  => _x( 'Autos Electricos', 'Post Type General Name', 'text_domain' ),
        'singular_name'         => _x( 'Auto', 'Post Type Singular Name', 'text_domain' ),
        'menu_name'             => __( 'Autos Electricos', 'text_domain' ),
        'name_admin_bar'        => __( 'Auto', 'text_domain' ),
        'archives'              => __( 'Archivo de Autos', 'text_domain' ),
        'attributes'            => __( 'Atributos de Auto', 'text_domain' ),
        'parent_item_colon'     => __( 'Auto Padre:', 'text_domain' ),
        'all_items'             => __( 'Todos los Autos', 'text_domain' ),
        'add_new_item'          => __( 'Añadir Nuevo Auto', 'text_domain' ),
        'add_new'               => __( 'Añadir Nuevo', 'text_domain' ),
        'new_item'              => __( 'Nuevo Auto', 'text_domain' ),
        'edit_item'             => __( 'Editar Auto', 'text_domain' ),
        'update_item'           => __( 'Actualizar Auto', 'text_domain' ),
        'view_item'             => __( 'Ver Auto', 'text_domain' ),
        'view_items'            => __( 'Ver Autos', 'text_domain' ),
        'search_items'          => __( 'Buscar Auto', 'text_domain' ),
        'not_found'             => __( 'No encontrado', 'text_domain' ),
        'not_found_in_trash'    => __( 'No encontrado en la papelera', 'text_domain' ),
        'featured_image'        => __( 'Imagen Destacada', 'text_domain' ),
        'set_featured_image'    => __( 'Establecer Imagen Destacada', 'text_domain' ),
        'remove_featured_image' => __( 'Eliminar Imagen Destacada', 'text_domain' ),
        'use_featured_image'    => __( 'Usar como Imagen Destacada', 'text_domain' ),
        'insert_into_item'      => __( 'Insertar en Auto', 'text_domain' ),
        'uploaded_to_this_item' => __( 'Subido a este Auto', 'text_domain' ),
        'items_list'            => __( 'Lista de Autos', 'text_domain' ),
        'items_list_navigation' => __( 'Navegación de lista de Autos', 'text_domain' ),
        'filter_items_list'     => __( 'Filtrar lista de Autos', 'text_domain' ),
    );
    $args = array(
        'label'                 => __( 'Auto', 'text_domain' ),
        'description'           => __( 'Post Type para Autos', 'text_domain' ),
        'labels'                => $labels,
        'supports'              => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
        'taxonomies'            => array( 'category', 'post_tag' ),
        'hierarchical'          => false,
        'public'                => true,
        'show_ui'               => true,
        'show_in_menu'          => true,
        'menu_position'         => 5,
        'show_in_admin_bar'     => true,
        'show_in_nav_menus'     => true,
        'can_export'            => true,
        'has_archive'           => true,
        'exclude_from_search'   => false,
        'publicly_queryable'    => true,
        'capability_type'       => 'post',
        'show_in_graphql'          => true,
        'menu_icon'             => 'dashicons-sos', // Icono en el menú de administración
    );
    register_post_type( 'autos', $args );
}
add_action( 'init', 'registrar_autos_post_type', 0 );

