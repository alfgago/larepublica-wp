<?php
/**
 * LR Headless functions and definitions
 *
 * @link https://developer.wordpress.org/themes/basics/theme-functions/
 *
 * @package LR_Headless
 */

if ( ! defined( '_S_VERSION' ) ) {
	// Replace the version number of the theme on each release.
	define( '_S_VERSION', '1.0.0' );
}

/**
 * Sets up theme defaults and registers support for various WordPress features.
 *
 * Note that this function is hooked into the after_setup_theme hook, which
 * runs before the init hook. The init hook is too late for some features, such
 * as indicating support for post thumbnails.
 */
function lr_headless_setup() {
	/*
		* Make theme available for translation.
		* Translations can be filed in the /languages/ directory.
		* If you're building a theme based on LR Headless, use a find and replace
		* to change 'lr-headless' to the name of your theme in all the template files.
		*/
	load_theme_textdomain( 'lr-headless', get_template_directory() . '/languages' );

	// Add default posts and comments RSS feed links to head.
	add_theme_support( 'automatic-feed-links' );

	/*
		* Let WordPress manage the document title.
		* By adding theme support, we declare that this theme does not use a
		* hard-coded <title> tag in the document head, and expect WordPress to
		* provide it for us.
		*/
	add_theme_support( 'title-tag' );

	/*
		* Enable support for Post Thumbnails on posts and pages.
		*
		* @link https://developer.wordpress.org/themes/functionality/featured-images-post-thumbnails/
		*/
	add_theme_support( 'post-thumbnails' );

	// This theme uses wp_nav_menu() in one location.
    register_nav_menus(
        array(
            'header-menu' => esc_html__( 'Header', 'lr-headless' ),
            'footer-menu' => esc_html__( 'Footer', 'lr-headless' ),
        )
    );

	/*
		* Switch default core markup for search form, comment form, and comments
		* to output valid HTML5.
		*/
	add_theme_support(
		'html5',
		array(
			'search-form',
			'comment-form',
			'comment-list',
			'gallery',
			'caption',
			'style',
			'script',
		)
	);

	// Set up the WordPress core custom background feature.
	add_theme_support(
		'custom-background',
		apply_filters(
			'lr_headless_custom_background_args',
			array(
				'default-color' => 'ffffff',
				'default-image' => '',
			)
		)
	);

	// Add theme support for selective refresh for widgets.
	add_theme_support( 'customize-selective-refresh-widgets' );

	/**
	 * Add support for core custom logo.
	 *
	 * @link https://codex.wordpress.org/Theme_Logo
	 */
	add_theme_support(
		'custom-logo',
		array(
			'height'      => 250,
			'width'       => 250,
			'flex-width'  => true,
			'flex-height' => true,
		)
	);
}
add_action( 'after_setup_theme', 'lr_headless_setup' );

function get_embed_video_url($video_url) {
    // Check if the URL contains 'https://'
    if (strpos($video_url, 'https://') === false) {
        // If no https://, assume it's a YouTube ID and create an embed link
        return 'https://www.youtube.com/embed/' . esc_attr($video_url);
    }

    // If the URL is already a complete link, return it as-is
    return esc_url($video_url);
}

// Disable plugin update checks everywhere.
/*remove_action('admin_init', 'wp_update_plugins');
add_action('load-plugins.php', 'wp_update_plugins');
remove_action('admin_init', 'wp_update_themes');
add_action('load-themes.php', 'wp_update_themes');*/

/**
 * Set the content width in pixels, based on the theme's design and stylesheet.
 *
 * Priority 0 to make it available to lower priority callbacks.
 *
 * @global int $content_width
 */
function lr_headless_content_width() {
	$GLOBALS['content_width'] = apply_filters( 'lr_headless_content_width', 640 );
}
add_action( 'after_setup_theme', 'lr_headless_content_width', 0 );

/**
 * Register widget area.
 *
 * @link https://developer.wordpress.org/themes/functionality/sidebars/#registering-a-sidebar
 */
function lr_headless_widgets_init() {
	register_sidebar(
		array(
			'name'          => esc_html__( 'Sidebar', 'lr-headless' ),
			'id'            => 'sidebar-1',
			'description'   => esc_html__( 'Add widgets here.', 'lr-headless' ),
			'before_widget' => '<section id="%1$s" class="widget %2$s">',
			'after_widget'  => '</section>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
}
add_action( 'widgets_init', 'lr_headless_widgets_init' );

/**
 * Enqueue scripts and styles.
 */
function lr_headless_scripts() {
	wp_enqueue_style( 'lr-headless-style', get_stylesheet_uri(), array(), _S_VERSION );
	wp_style_add_data( 'lr-headless-style', 'rtl', 'replace' );

	wp_enqueue_script( 'lr-headless-navigation', get_template_directory_uri() . '/js/navigation.js', array(), _S_VERSION, true );

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}
add_action( 'wp_enqueue_scripts', 'lr_headless_scripts' );

/**
 * Implement the Custom Header feature.
 */
require get_template_directory() . '/inc/custom-header.php';

/**
 * Custom template tags for this theme.
 */
require get_template_directory() . '/inc/template-tags.php';

/**
 * Functions which enhance the theme by hooking into WordPress.
 */
require get_template_directory() . '/inc/template-functions.php';

/**
 * Customizer additions.
 */
require get_template_directory() . '/inc/customizer.php';


/**
 * Load Jetpack compatibility file.
 */
if ( defined( 'JETPACK__VERSION' ) ) {
	require get_template_directory() . '/inc/jetpack.php';
}

require get_template_directory() . '/inc/post-types.php';

require get_template_directory() . '/inc/blocks-register.php';

require get_template_directory() . '/inc/endpoints-register.php';

require get_template_directory() . '/inc/import.php';

require get_template_directory() . '/inc/import-revistas.php';
require get_template_directory() . '/inc/import-bbc.php';
require get_template_directory() . '/inc/cloudflare.php';
require get_template_directory() . '/inc/newsletter.php';
require get_template_directory() . '/inc/sitemap.php';
require get_stylesheet_directory() . '/inc/acf-fields.php';

add_filter('content_save_pre', function ($content) {
    return preg_replace('/&nbsp;+/u', ' ', $content);
});


function disable_gutenberg_except_posts($can_edit, $post_type) {
    if ($post_type !== 'post') {
        return false; // Disable Gutenberg
    }
    return $can_edit; // Keep Gutenberg enabled for posts
}
add_filter('use_block_editor_for_post_type', 'disable_gutenberg_except_posts', 10, 2);

add_filter('wpseo_json_ld_output', 'add_custom_video_schema', 10, 1);
function add_custom_video_schema($data) {
    if (is_singular('video') && function_exists('get_field')) {
        $video_url = get_field('video_url');
        
        if ($video_url) {
            $data['@type'] = 'VideoObject';
            $data['name'] = get_the_title();
            $data['description'] = get_the_excerpt();
            $data['url'] = get_permalink();
            $data['uploadDate'] = get_the_date('c');
            $data['thumbnailUrl'] = get_the_post_thumbnail_url();
            $data['contentUrl'] = $video_url; // Add the ACF video URL
        }
    }
    return $data;
}




function cfp($atts, $content = null) {
    extract(shortcode_atts(array( "id" => "", "title" => "", "pwd" => "" ), $atts));

    if(empty($id) || empty($title)) return "";

    $cf7 = do_shortcode('[contact-form-7 404 "Not Found"]');

    $pwd = explode(',', $pwd);
    foreach($pwd as $p) {
        $p = trim($p);

        $cf7 = preg_replace('/<input type="text" name="' . $p . '"/usi', '<input type="password" name="' . $p . '"', $cf7);
    }

    return $cf7;
}
add_shortcode('cfp', 'cfp');

// Handles redirect based on post type
add_action('template_redirect', 'custom_redirect_to_frontend');
function custom_redirect_to_frontend()
{
	// Obtener la URL del frontend desde ACF Option Page
	// $frontend_url = get_field('url_frontend', 'option');
	$frontend_url ='https://www.larepublica.net/';

	if (!$frontend_url) {
		// Si no hay URL configurada, no hacer nada
		return;
	}

    $request_uri = $_SERVER['REQUEST_URI'];
    if (preg_match('/\.(xml|json|txt|css|js|jpg|jpeg|png|gif|svg|woff|woff2|ttf|eot|mp4|mp3)$/i', $request_uri)) {
        return;
    }

	if (is_preview() && is_singular('post')) {
		// Es una vista previa de un post en borrador, redirigir a /articles/$id
		$post_id = get_the_ID(); // Obtiene el ID del post actual
		wp_redirect(trailingslashit($frontend_url) . "noticia/$post_id?draft=true", 301);
		exit;
	} elseif (is_singular('post')) {
		// It's a single post, redirect to /articles/
		$slug = get_post_field('post_name', get_post());
		wp_redirect(trailingslashit($frontend_url) . "noticia/$slug", 301);
		exit;
	} elseif (is_singular('videos')) {
		// It's a single 'especiales', redirect to /specials/
		$slug = get_post_field('post_name', get_post());
		wp_redirect(trailingslashit($frontend_url) . "seccion/videos", 301);
		exit;
	} elseif (is_page() || is_front_page()) {
		// It's a page or front page, redirect to /slug-of-the-page or root
		$slug = is_front_page() ? '' : get_post_field('post_name', get_post());
		$url = trailingslashit($frontend_url) . $slug;
		if ($slug === 'busqueda') {
			// If it's the search page, redirect to /search/1?q=
			wp_redirect(trailingslashit($frontend_url) . "search/1?q=Busqueda", 301);
			exit;
		}
		wp_redirect($url, 301);
		exit;
	} elseif (is_search()) {
		// It's a search page, redirect to /search/1?q=search-term
		$search_query = get_search_query();
		wp_redirect(trailingslashit($frontend_url) . "search/1?q=" . urlencode($search_query), 301);
		exit;
	} else {
		// Redirige todas las demás solicitudes al frontend URL base
		//wp_redirect($frontend_url, 301);
		exit;
	}
}


add_filter( 'allowed_block_types_all', function( $allowed_blocks, $editor_context ) {
    $allowed_blocks = [
        // Bloques de texto
        'core/paragraph',
        'core/heading',
        'core/list',
        'core/list-item',
        'core/code',
        'core/quote',
        'core/preformatted',
        'core/pullquote',
        'core/table',

        // Bloques de medios
        'core/image',
        // 'core/gallery',
        // 'core/audio',
        // 'core/video',
        // 'core/file',
        
        // Bloques de diseño
        // 'core/separator',
        // 'core/spacer',
        // 'core/group',
        // 'core/columns',
        // 'core/media-text',
        // 'core/button',
        // 'core/more',
        // 'core/page-break',
        
        // Bloques de widgets
        'core/shortcode',
        'core/html',
        // 'core/latest-posts',
        // 'core/latest-comments',
        // 'core/calendar',
        // 'core/archives',
        // 'core/categories',
        // 'core/tag-cloud',
        // 'core/search',
        // 'core/social-links',

        // Bloques de incrustados
        // 'core/embed/youtube',
        // 'core/embed/twitter',
        // 'core/embed/facebook',
        // 'core/embed/instagram',
        // 'core/embed/vimeo',
        // 'core/embed/soundcloud',
        // 'core/embed/spotify',
        // 'core/embed/tiktok',
        'core/embed',
        'acf/select-post',
        'acf/box',
        'acf/reference-text'
        

        // Bloques adicionales de plugins
        // 'yoast/faq-block',
    ];
    
    return $allowed_blocks;
}, 100, 2 );

function wpb_embedblock() {
    wp_enqueue_script(
        'deny-list-blocks',
        get_template_directory_uri() . '/js/blockembed.js?v=2',
        array( 'wp-blocks', 'wp-dom-ready', 'wp-edit-post' )
    );
}
add_action( 'enqueue_block_editor_assets', 'wpb_embedblock' );

function allow_author_edit_pages_only() {
    // Obtén el rol de 'author'
    $author_role = get_role('author');

    if ($author_role) {
        // Añade las capacidades necesarias para editar páginas
        $author_role->add_cap('edit_pages');            // Permite editar páginas
        $author_role->add_cap('edit_others_pages');     // Permite editar páginas de otros autores

        // Remueve capacidades para crear, publicar o eliminar páginas
        $author_role->remove_cap('publish_pages');      // Evita que publiquen páginas
        $author_role->remove_cap('delete_pages');       // Evita que eliminen páginas
        $author_role->remove_cap('delete_others_pages'); // Evita que eliminen páginas de otros
        $author_role->remove_cap('create_users');       // Evita que creen usuarios regulares
        $author_role->remove_cap('edit_users');         // Evita que editen usuarios regulares
        $author_role->remove_cap('delete_users');       // Evita que eliminen usuarios regulares
    }
}
add_action('init', 'allow_author_edit_pages_only');

add_filter('category_link', 'custom_category_link', 10, 2);

function custom_category_link($category_link, $category_id) {
    // Obtén el objeto de la categoría
    $category = get_category($category_id);

    // Verifica que sea una categoría válida
    if ($category && !is_wp_error($category)) {
        // Construye el nuevo enlace con el prefijo "/seccion/"
        $new_link = home_url('/seccion/' . $category->slug . '/');
        return $new_link;
    }

    // Devuelve el enlace original si no es una categoría válida
    return $category_link;
}

// Actualiza las reglas de reescritura al guardar los enlaces permanentes
add_action('init', 'custom_rewrite_rules');

function custom_rewrite_rules() {
    // Añade una regla de reescritura personalizada
    add_rewrite_rule(
        '^seccion/([^/]+)/?$',
        'index.php?category_name=$matches[1]',
        'top'
    );
}

add_filter( 'http_request_timeout', function( $timeout ) { return 60; });


if (defined('WP_CLI') && WP_CLI) {
    /**
     * Reorganize media files by finding images used in post content and featured images, moving them based on the post's date.
     */
    function wpcli_reorganize_media_by_post_content_and_featured($args, $assoc_args) {
        $batch_size = isset($assoc_args['batch_size']) ? (int) $assoc_args['batch_size'] : 100;
        $offset = isset($assoc_args['offset']) ? (int) $assoc_args['offset'] : 0;

        $query = new WP_Query([
            'post_type' => 'post',
            'posts_per_page' => $batch_size,
            'offset' => $offset,
            'orderby' => 'date', // Order by post date
            'order' => 'DESC',   // Descending order
            'date_query' => [
                [
                    'before' => [
                        'year'  => 2024,
                        'month' => 11,
                        'day'   => 1,
                    ],
                    'inclusive' => true,
                ],
            ],
            'meta_query' => [
                [
                    'key' => 'media_moved',
                    'compare' => 'NOT EXISTS', 
                ],
            ],
        ]);

        if (!$query->have_posts()) {
            WP_CLI::success("No posts found for the given batch.");
            return;
        }

        $uploads_dir = wp_upload_dir();

        while ($query->have_posts()) {
            $query->the_post();
            $post = get_post();

            // Safeguard: Exclude posts with publication dates in November 2024
            $post_date = get_the_date('Y/m', $post->ID);
            if ($post_date === '2024/11') {
                WP_CLI::warning("Skipping post ID {$post->ID} due to unwanted date: {$post_date}");
                continue;
            }

            // Target directory for reorganizing media files
            $target_dir = $uploads_dir['basedir'] . '/' . $post_date;
            if (!file_exists($target_dir)) {
                mkdir($target_dir, 0755, true);
            }

            // Function to move file and update references
            $move_image_file = function($file_path) use ($target_dir) {
                
                if (!str_contains($file_path, '/wp-content/')) {
                    WP_CLI::warning("File not in wp content: " . $file_path);
                    return null;
                }
                if (!str_contains($file_path, '/2024/11/')) {
                    WP_CLI::warning("File not 2024/11. Already moved." . $file_path);
                    return null;
                }

                if (!file_exists($file_path)) {
                    WP_CLI::warning("File not found: " . $file_path);
                    return null;
                }

                $new_file_path = $target_dir . '/' . basename($file_path);
                if (rename($file_path, $new_file_path)) {
                    WP_CLI::log("moving: " . $file_path . " to " . $new_file_path);
                    if (!file_exists($file_path)) {
                        WP_CLI::warning("SUCCESS");
                    }
                    return $new_file_path;
                } else {
                    WP_CLI::warning("Failed to move: " . $file_path);
                    return null;
                }
            };

            // Process images in the post content
            preg_match_all('/<img[^>]+src="([^">]+)"/i', $post->post_content, $matches);
            $image_urls = $matches[1];

            foreach ($image_urls as $image_url) {
                $file_path = str_replace($uploads_dir['baseurl'], $uploads_dir['basedir'], $image_url);
                $new_file_path = $move_image_file($file_path);

                if ($new_file_path) {
                    $new_image_url = str_replace($uploads_dir['basedir'], $uploads_dir['baseurl'], $new_file_path);
                    $post->post_content = str_replace($image_url, $new_image_url, $post->post_content);
                }
            }

            // Process featured image if it exists
            if (has_post_thumbnail($post->ID)) {
                $thumbnail_id = get_post_thumbnail_id($post->ID);
                $file_path = get_attached_file($thumbnail_id);
                $new_file_path = $move_image_file($file_path);

                if ($new_file_path) {
                    // Update the attachment's file path in the database
                    update_attached_file($thumbnail_id, $new_file_path);
                }
            }

            // Update the post content with new image URLs
            wp_update_post([
                'ID' => $post->ID,
                'post_content' => $post->post_content
            ]);
            update_post_meta($post->ID, 'media_moved', true);
             WP_CLI::warning("Updated: " . $post->ID . " - " . $post_date);
        }

        wp_reset_postdata();
        WP_CLI::success("Batch processed: Offset {$offset}, Batch Size {$batch_size}");
    }

    // Register the command with WP-CLI
    WP_CLI::add_command('media reorganize', 'wpcli_reorganize_media_by_post_content_and_featured');
}

add_action('init', function() {
    // Get the current logged-in user
    $current_user = wp_get_current_user();

    // Check if a user is logged in
    if (is_user_logged_in()) {
        // Get the email and domain
        $user_email = $current_user->user_email;

        // Check if the email does not contain @5e.cr
        if(str_contains($user_email, '@5e.cr') || $user_email == 'alfgago@gmail.com'){
            return;
        }
        
        // Get the site domain
        $current_domain = $_SERVER['HTTP_HOST'];

        // If the domain is larepublica.stag.host, redirect the user
        if ($current_domain === 'larepublica.stag.host') {
            wp_redirect('https://wpapi.larepublica.net/wp-admin');
            exit;
        }
        
    }
});


add_filter( 'gettext_with_context', function( $translated_text, $text, $context, $domain ) {
    if ( '_load_textdomain_just_in_time' === $domain ) {
        return '';
    }
    return $translated_text;
}, 10, 4 );


add_action('rest_api_init', function () {
    register_rest_route('republica/v1', '/recent-slugs', array(
        'methods'  => 'GET',
        'callback' => 'get_recent_post_slugs',
        'permission_callback' => '__return_true', // Adjust for permissions as needed
    ));
});

function get_recent_post_slugs($request) {
    // Query for the most recent 1000 posts
    $query_args = array(
        'post_type'      => 'post',
        'posts_per_page' => 5000,
        'post_status'    => 'publish',
        'fields'         => 'ids', // Retrieve only IDs for better performance
        'orderby'        => 'date',
        'order'          => 'DESC',
    );

    $query = new WP_Query($query_args);
    $post_ids = $query->posts;

    // Get slugs for the retrieved posts
    $post_slugs = array_map(function ($post_id) {
        return get_post_field('post_name', $post_id);
    }, $post_ids);

    // Return the response
    return rest_ensure_response($post_slugs);
}

add_action('admin_init', function() {
    // Only run in admin
    if (!is_admin()) return;

    // Get the administrator role
    $admin = get_role('administrator');
    // Roles to restrict: editor, author, contributor, subscriber
    $roles_to_restrict = ['editor', 'author', 'contributor', 'subscriber'];

    foreach ($roles_to_restrict as $role_name) {
        $role = get_role($role_name);
        if ($role && $role->has_cap('manage_categories')) {
            $role->remove_cap('manage_categories');
        }
    }

    // Just to ensure, make sure admin keeps it
    if ($admin && !$admin->has_cap('manage_categories')) {
        $admin->add_cap('manage_categories');
    }
});

add_action('admin_head-edit-tags.php', function() {
    if (!current_user_can('administrator')) {
        echo '<style>
        .term-add { display:none !important; }
        #addtag { display:none !important; }
        </style>';
    }
});

function get_webp_url_if_exists($image_url) {
    if (!$image_url) return null;

    $upload_dir = wp_upload_dir();
    $base_url = $upload_dir['baseurl'];

    if (strpos($image_url, $base_url) === false) {
        return $image_url;
    }

    $relative_path = str_replace($base_url, '', $image_url);
    $webp_file_path = WP_CONTENT_DIR . '/webp-express/webp-images/doc-root/wp-content/uploads' . $relative_path . '.webp';
    $webp_url = content_url('webp-express/webp-images/doc-root/wp-content/uploads' . $relative_path . '.webp');

    return file_exists($webp_file_path) ? $webp_url : $image_url;
}

// Replace in get_the_post_thumbnail_url()
add_filter('post_thumbnail_url', function ($url, $post) {
    return get_webp_url_if_exists($url);
}, 10, 2);

// Replace in wp_get_attachment_image_url()
add_filter('wp_get_attachment_image_url', function ($url, $attachment_id, $size) {
    return get_webp_url_if_exists($url);
}, 10, 3);

// Replace in wp_get_attachment_image_src()
add_filter('wp_get_attachment_image_src', function ($image, $attachment_id, $size, $icon) {
    if (!empty($image[0])) {
        $image[0] = get_webp_url_if_exists($image[0]);
    }
    return $image;
}, 10, 4);

add_filter('wp_insert_post_data', function($data, $postarr) {
    if (isset($data['post_name'])) {
        // Remove everything except a-z, 0-9 and dash
        $data['post_name'] = strtolower(preg_replace('/[^a-z0-9\-]/', '', $data['post_name']));
    }
    return $data;
}, 10, 2);

/**
 * 1) GUTENBERG / REST: bloquea publicar si no hay categorías
 *    o si solo está la categoría por defecto.
 */
function fs_block_publish_without_valid_category( $prepared_post, $request ) {
    $new_status = $request['status'] ?? '';
    if ( ! in_array( $new_status, ['publish','future'], true ) ) return $prepared_post;

    $post_type = $prepared_post->post_type ?? 'post';
    if ( ! is_object_in_taxonomy( $post_type, 'category' ) ) return $prepared_post;

    $default_cat_id = (int) get_option( 'default_category' );

    // Categorías enviadas por Gutenberg o, si no vienen, las actuales.
    $cats = $request['categories'] ?? null;
    if ( ! $cats && ! empty( $request['id'] ) ) {
        $cats = wp_get_post_categories( (int) $request['id'] );
    }
    $cats = is_array( $cats ) ? array_map( 'intval', $cats ) : [];

    $only_default  = ( count( $cats ) === 1 && $cats[0] === $default_cat_id );
    $none_selected = ( count( $cats ) === 0 );

    if ( $none_selected || $only_default ) {
        $default_cat_name = get_cat_name( $default_cat_id ) ?: 'Sin categoría';
        $msg = $none_selected
            ? 'Selecciona al menos una categoría para continuar.'
            : sprintf( 'Selecciona al menos una categoría distinta de «%s» y elimínala para continuar.', $default_cat_name );

        return new WP_Error( 'category_required', $msg, [ 'status' => 400 ] );
    }

    return $prepared_post;
}
add_filter( 'rest_pre_insert_post', 'fs_block_publish_without_valid_category', 10, 2 );


/**
 * 2) CLÁSICO / QUICK EDIT (respaldo):
 *    Solo para peticiones NO-REST. Verifica al final de la transición.
 */
function fs_check_category_on_publish_transition( $new_status, $old_status, $post ) {
    // Si viene de REST (Gutenberg), no hacemos nada aquí
    if ( defined('REST_REQUEST') && REST_REQUEST ) return;

    if ( $new_status !== 'publish' || $old_status === 'publish' ) return;
    if ( wp_is_post_revision( $post->ID ) ) return;
    if ( ! is_object_in_taxonomy( $post->post_type, 'category' ) ) return;

    $default_cat_id = (int) get_option( 'default_category' );

    // Usamos get_the_terms para evitar rarezas y obtenemos IDs
    $terms = get_the_terms( $post->ID, 'category' );
    $cats  = $terms && ! is_wp_error($terms) ? array_map( fn($t) => (int)$t->term_id, $terms ) : [];

    $only_default  = ( count( $cats ) === 1 && $cats[0] === $default_cat_id );
    $none_selected = ( count( $cats ) === 0 );

    if ( $none_selected || $only_default ) {
        remove_action( 'transition_post_status', 'fs_check_category_on_publish_transition', 50 );
        wp_update_post( [ 'ID' => $post->ID, 'post_status' => 'draft' ] );
        add_action( 'transition_post_status', 'fs_check_category_on_publish_transition', 50, 3 );

        add_filter( 'redirect_post_location', function( $location ) use ( $none_selected ) {
            return add_query_arg( $none_selected ? 'cat_none' : 'cat_default', 1, $location );
        } );
    }
}
// prioridad alta para correr bien al final del ciclo clásico
add_action( 'transition_post_status', 'fs_check_category_on_publish_transition', 50, 3 );


/**
 * 3) Avisos en el flujo clásico.
 */
function fs_admin_notices_category_required() {
    if ( isset( $_GET['cat_none'] ) ) {
        echo '<div class="notice notice-error is-dismissible"><p>Selecciona al menos una categoría para continuar. La entrada se guardó como Borrador.</p></div>';
    } elseif ( isset( $_GET['cat_default'] ) ) {
        $default_cat_name = get_cat_name( (int) get_option( 'default_category' ) ) ?: 'Sin categoría';
        printf(
            '<div class="notice notice-error is-dismissible"><p>%s</p></div>',
            esc_html( sprintf(
                'Selecciona al menos una categoría distinta de «%s» y elimínala para continuar. La entrada se guardó como Borrador.',
                $default_cat_name
            ) )
        );
    }
}
add_action( 'admin_notices', 'fs_admin_notices_category_required' );

add_filter('wpcf7_form_action_url', 'remove_unit_tag');

function remove_unit_tag($url){
    $remove_unit_tag = explode('#',$url);
    $new_url = $remove_unit_tag[0];
    return $new_url;
}



// add_action('init', function () {
//     if (!is_admin() && isset($_GET['set_reciclaje']) && current_user_can('manage_options')) {
//         $post_id = 1256141;

//         $pretitulo = 'Reciclaje, Costa Rica, Medio Ambiente';
//         $bajada    = 'Reciclaje en Costa Rica 2025: qué se recicla, dónde y cómo';

//         $icon_que_url  = 'https://wpapi.larepublica.net/wp-content/uploads/2025/11/que.svg';
//         $icon_como_url = 'https://wpapi.larepublica.net/wp-content/uploads/2025/11/como.svg';
//         $icon_pasa_url = 'https://wpapi.larepublica.net/wp-content/uploads/2025/11/pasa.svg';

//         $id_que  = function_exists('attachment_url_to_postid') ? attachment_url_to_postid($icon_que_url)  : 0;
//         $id_como = function_exists('attachment_url_to_postid') ? attachment_url_to_postid($icon_como_url) : 0;
//         $id_pasa = function_exists('attachment_url_to_postid') ? attachment_url_to_postid($icon_pasa_url) : 0;

//         $icon_que  = $id_que  ? $id_que  : $icon_que_url;
//         $icon_como = $id_como ? $id_como : $icon_como_url;
//         $icon_pasa = $id_pasa ? $id_pasa : $icon_pasa_url;

//         $make_data = function ($desc_que, $desc_como, $desc_pasa) use ($icon_que, $icon_como, $icon_pasa) {
//             return [
//                 ['titulo' => '¿Qué se recicla?', 'icono' => $icon_que,  'descripcion' => $desc_que],
//                 ['titulo' => '¿Cómo se recicla?', 'icono' => $icon_como, 'descripcion' => $desc_como],
//                 ['titulo' => '¿Qué pasa con estos residuos?', 'icono' => $icon_pasa, 'descripcion' => $desc_pasa],
//             ];
//         };

//         $sj_que  = 'Cartón, papel, envases plásticos (PET #1-2), latas, tetrabrik y vidrio. No se aceptan bolsas plásticas, envoltorios ni películas protectoras limpias o sucias, ya que causan obstrucción en las líneas de selección.';
//         $sj_como = 'Los materiales deben estar limpios y separados por tipo. La Municipalidad pone a disposición un visor en línea para consultar horarios y rutas de recolección específicas por barrio Facebook e Instagram.';
//         $sj_pasa = 'Son trasladados al Centro de Recuperación de Valorizables donde se clasifican para luego enviar a plantas recicladoras o cooperativas locales.';

//         $al_que  = 'Cartón, papel, vidrio, aluminio, latas, tetrabrik y envases plásticos, incluyendo bolsas limpias de plástico PET reutilizable.';
//         $al_como = 'Cobertura del 100% del cantón, con recolección cada dos semanas en cada distrito según calendario oficial 2025. Empieza entre las 6:00 a.m. y se realiza por rutas definidas, por ejemplo: Ruta 9: Alajuela Centro–Canoas–Sabanilla.';
//         $al_pasa = 'Son recolectados por Costa Rica Waste Service, trasladados y procesados en plantas con permisos legales.';

//         $he_que  = 'Cartón, papel, tetrabrik, envases metálicos, periódicos, botellas de vidrio (se colocan fuera de la bolsa o caja para visibilidad) y plásticos limpios.';
//         $he_como = 'Recolección semanal a partir de las 6:00 a.m., en zonas urbanas como Heredia Centro, Silvia, Bermúdez, Cubujuquí, entre otras. Es indispensable mantener los materiales separados, limpios y secos.';
//         $he_pasa = 'La Municipalidad coordina centros de acopio y trabaja con cooperativas o empresas para su valorización.';

//         $ca_que  = 'Botellas plásticas, tetrapak, hojalata, aluminio, papel y cartón. También reciben pequeños aparatos electrónicos (RAEE) y residuos especiales en campañas específicas.';
//         $ca_como = 'Operan un Centro de Acopio Municipal que recibe valorizables de lunes a viernes de 7:00 a.m. a 3:00 p.m. Debe llevar sus residuos debidamente clasificados y limpios. Además, se realizan campañas periódicas de recolección en diferentes distritos con horarios establecidos y rutas definidas.';
//         $ca_pasa = 'El Centro de Acopio procesa y canaliza los materiales hacia recicladoras o cooperativas; también reciben electrónicos y materiales especiales en campañas.';

//         $de_que  = 'Papel, cartón, vidrio, plástico, algunos residuos electrónicos y especiales como pilas y aceite usado.';
//         $de_como = 'Desamparados es uno de los pocos cantones que cuenta con un programa de reciclaje que cubre el 100% de su territorio y fomenta la generación responsable de residuos sólidos y residuos valorizables especiales.';
//         $de_pasa = 'Los materiales se llevan a centros de valorización municipal. Se promueven iniciativas para reingresar materiales al ciclo productivo y fomentar empleo local.';

//         $lugares = [
//             ['nombre' => 'San José',      'data' => $make_data($sj_que, $sj_como, $sj_pasa)],
//             ['nombre' => 'Municipalidad de Alajuela',      'data' => $make_data($al_que, $al_como, $al_pasa)],
//             ['nombre' => 'Municipalidad de Heredia',       'data' => $make_data($he_que, $he_como, $he_pasa)],
//             ['nombre' => 'Municipalidad de Cartago',       'data' => $make_data($ca_que, $ca_como, $ca_pasa)],
//             ['nombre' => 'Municipalidad de Desamparados',  'data' => $make_data($de_que, $de_como, $de_pasa)],
//         ];

//         $footer_img_url = 'https://wpapi.larepublica.net/wp-content/uploads/2025/11/footer-recicla-1.webp';
//         $pb_img_url     = 'https://wpapi.larepublica.net/wp-content/uploads/2025/11/image-4.png';

//         $footer_img_id = function_exists('attachment_url_to_postid') ? attachment_url_to_postid($footer_img_url) : 0;
//         $pb_img_id     = function_exists('attachment_url_to_postid') ? attachment_url_to_postid($pb_img_url)     : 0;

//         $footer = [
//             'imagen' => $footer_img_id ? $footer_img_id : $footer_img_url,
//             'info'   => '<h2>4 Consejos clave para reciclar</h2>
// <ul>
//  	<li>Lavar y secar los residuos antes de colocarlos en las bolsas.</li>
//  	<li>No incluir residuos orgánicos, sanitarios o mezclados con residuos valorizables.</li>
//  	<li>No se aceptan: colillas de cigarro, empaques sucios, vidrio roto mal empacado.</li>
//  	<li>Reutiliza lo que puedas antes de desechar.</li>
// </ul>'
//         ];

//         if (function_exists('update_field')) {
//             update_field('pretitulo',  $pretitulo,  $post_id);
//             update_field('bajada',     $bajada,     $post_id);
//             update_field('lugares',    $lugares,    $post_id);
//             update_field('footer',     $footer,     $post_id);
//             update_field('powered_by', $pb_img_id ? $pb_img_id : $pb_img_url, $post_id);
//         }

//         clean_post_cache($post_id);
//         wp_die('OK: Lugares + footer + powered_by actualizados.');
//     }
// });


add_action('admin_footer-post.php', 'acf_embed_sync_script');
add_action('admin_footer-post-new.php', 'acf_embed_sync_script');

function acf_embed_sync_script() { ?>
<script>


    window.copyShortcode = (btn) => {
        const parent = btn.parentNode;
        const copyInput = parent.querySelector('.copy-input');

        copyInput.select();
        copyInput.setSelectionRange(0, 99999); // mobile safe
        navigator.clipboard.writeText(copyInput.value);
        btn.textContent = '¡Copiado!';
        setTimeout(()=>btn.textContent='Copiar Shortcode', 1200);
    }

(function(){

  const encodeB64 = str => {
    try { return btoa(unescape(encodeURIComponent(str))); }
    catch(e){ return ''; }
  };

  // copy function

  // main loop
  setInterval(() => {
    document.querySelectorAll('[data-name="embed_html"]').forEach(container => {
      const hidden = container.querySelector('textarea');
      if (!hidden) return;

      // hide original field
      if (!hidden.classList.contains('acf-sync-hidden')) {
        hidden.classList.add('acf-sync-hidden');
        hidden.style.display = 'none';
      }

      // create UI if missing
      let syncDiv = container.querySelector('.sync-div');
      if (!syncDiv) {
        syncDiv = document.createElement('div');
        syncDiv.className = 'sync-div';
        syncDiv.innerHTML = `
          <textarea class="acf-sync-text" rows="5" style="width:100%;font-family:monospace;margin-top:6px;max-width: 800px;" placeholder="Pega tu embed HTML..."></textarea>
          <code style="display:block;margin-top:4px;background:#f6f7f7;padding:3px 6px;border-radius:3px; max-width: 800px; word-break: break-all;"></code>
          <input type="text" class="copy-input" style="margin-top:6px;width:100%;font-family:monospace; scale:0; word-break: break-all;" />
          <button type="button" onclick="window.copyShortcode(this);" class="button copy-shortcode-btn" style="margin-top:6px;">Copiar Shortcode</button>
        `;
        container.appendChild(syncDiv);
      }

      const vis  = syncDiv.querySelector('.acf-sync-text');
      const code = syncDiv.querySelector('code');
      const copyInput = syncDiv.querySelector('.copy-input');

      // update encoded + shortcode
      const encoded = encodeB64(vis.value.trim());
      hidden.value = encoded;
      const shortcode = `[custom_embed code='${encoded}']`;
      code.textContent = shortcode;
      copyInput.value = shortcode;
    });
  }, 1000);

})();
</script>
<?php }


// ============ Shortcode renderer (supports code= and legacy) ============
add_shortcode('custom_embed', function($atts){
  $atts = shortcode_atts(['code'=>'','id'=>'','post_id'=>''], $atts);

  // New: self-contained Base64
  if (!empty($atts['code'])) {
    $decoded = base64_decode($atts['code'], true);
    if ($decoded === false || !preg_match('/<(iframe|script|div|span|p|a|img|h\d|video|object|embed)/i', $decoded)) return '';
    return '<div class="custom-embed">'.$decoded.'</div>';
  }

  // Legacy: ACF repeater by index
  if ($atts['id'] !== '' && !empty($atts['post_id'])) {
    $post_id = (int)$atts['post_id'];
    $index   = (int)$atts['id'];
    $embeds = get_field('custom_embeds', $post_id);
    if (is_array($embeds) && isset($embeds[$index]['embed_html'])) {
      $html = $embeds[$index]['embed_html'];
      if (preg_match('/^[A-Za-z0-9+\/=\s]+$/', $html)) $html = base64_decode($html, true) ?: $html;
      return '<div class="custom-embed">'.$html.'</div>';
    }
    // Legacy meta fallback
    $legacy = get_post_meta($post_id, '_custom_embed_blocks', true);
    if (is_array($legacy) && isset($legacy[$index]['html'])) {
      $html = $legacy[$index]['html'];
      if (preg_match('/^[A-Za-z0-9+\/=\s]+$/', $html)) $html = base64_decode($html, true) ?: $html;
      return '<div class="custom-embed">'.$html.'</div>';
    }
  }

  return '';
});