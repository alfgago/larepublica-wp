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

// 1. Metabox para CUSTOM EMBED
add_action('add_meta_boxes', function() {
    add_meta_box(
        'custom_embed_box',
        'Custom Embeds',
        'render_custom_embed_metabox',
        ['post', 'page'],
        'advanced',
        'high'
    );
});

function render_custom_embed_metabox($post) {
    $blocks = get_post_meta($post->ID, '_custom_embed_blocks', true);
    if (!is_array($blocks)) $blocks = [];
    ?>
    <div id="custom-embed-container">
    <?php foreach ($blocks as $i => $block): 
        $decoded = isset($block['html']) ? base64_decode($block['html']) : '';
        $id = $i;
    ?>
        <div class="custom-embed-block" style="margin-bottom:1em;border:1px solid #eee;padding:1em;position:relative;">
            <label><b>Embed HTML:</b></label><br>
            <textarea class="custom-embed-textarea" data-block-id="<?=esc_attr($id)?>" rows="4" style="width:100%;font-family:monospace;"><?=esc_textarea($decoded)?></textarea>
            <input type="hidden" class="encrypted" name="custom_embed_blocks[<?=$id?>][html]" value="<?=esc_attr($block['html'] ?? '')?>">
            <br>
            <button type="button" class="button copy-custom-embed-shortcode" style="margin-top:4px;" 
                data-shortcode="[custom_embed id='<?=$id?>' post_id='<?=$post->ID?>']">
                Copiar Shortcode
            </button>
        </div>
    <?php endforeach; ?>
    </div>
    <button type="button" class="button" id="add-custom-embed-block">Agregar Embed</button>
    <script>
    function encodeBase64(str) {
        try { return btoa(unescape(encodeURIComponent(str))); }
        catch(e){ return ''; }
    }
    function decodeBase64(str) {
        try { return decodeURIComponent(escape(atob(str))); }
        catch(e){ return ''; }
    }
    // Actualiza todos los .encrypted a partir del textarea
    function syncEncryptedInputs() {
        document.querySelectorAll('.custom-embed-block').forEach(function(block){
            var textarea = block.querySelector('.custom-embed-textarea');
            var hidden = block.querySelector('.encrypted');
            if (textarea && hidden) {
                // Si el valor NO está cifrado (no parece base64), cifrarlo y ponerlo en hidden
                if (textarea.value && (textarea.value.includes('<') || textarea.value.includes('iframe') || textarea.value.includes('script'))) {
                    hidden.value = encodeBase64(textarea.value);
                }
                // Si el textarea está vacío pero el hidden tiene base64, decodifica al editar
                if (!textarea.value && hidden.value && !hidden.value.includes('<')) {
                    textarea.value = decodeBase64(hidden.value);
                }
            }
        });
    }
    setInterval(syncEncryptedInputs, 1000);

    document.addEventListener('DOMContentLoaded', function(){
        // Agregar nuevo bloque
        document.getElementById('add-custom-embed-block').onclick = function(e){
            e.preventDefault();
            const container = document.getElementById('custom-embed-container');
            const id = Date.now();
            // Obtén el postId del contexto global (solo en backend)
            const postId = <?= isset($post->ID) ? intval($post->ID) : 0 ?>;
            let html = `
            <div class="custom-embed-block" style="margin-bottom:1em;border:1px solid #eee;padding:1em;position:relative;">
                <label><b>Embed HTML:</b></label><br>
                <textarea class="custom-embed-textarea" data-block-id="${id}" rows="4" style="width:100%;font-family:monospace;"></textarea>
                <input type="hidden" class="encrypted" name="custom_embed_blocks[${id}][html]" value="">
                <br>
                <button type="button" class="button copy-custom-embed-shortcode" style="margin-top:4px;" 
                    data-shortcode="[custom_embed id='${id}' post_id='${postId}']">
                    Copiar Shortcode
                </button>
            </div>`;
            container.insertAdjacentHTML('beforeend', html);
        };

        // Copiar shortcode
        document.addEventListener('click', function(e){
            if(e.target.classList.contains('copy-custom-embed-shortcode')){
                e.preventDefault();
                const shortcode = e.target.getAttribute('data-shortcode');
                navigator.clipboard.writeText(shortcode);
                e.target.textContent = '¡Copiado!';
                setTimeout(() => e.target.textContent = 'Copiar Shortcode', 1200);
            }
        });
    });
    </script>
    <?php
}

// 2. Guardar los campos (sin volver a cifrar)
add_action('save_post', function($post_id){
    if (!isset($_POST['custom_embed_blocks'])) {
        delete_post_meta($post_id, '_custom_embed_blocks');
        return;
    }
    $data = [];
    foreach ($_POST['custom_embed_blocks'] as $id => $block) {
        $data[$id] = ['html' => $block['html']];
    }
    update_post_meta($post_id, '_custom_embed_blocks', $data);
});

// 3. Shortcode handler
function render_custom_embed_shortcode($atts) {
    $atts = shortcode_atts(['id'=>'', 'post_id'=>''], $atts);
    $post_id = $atts['post_id'] ?: (get_the_ID() ?: (is_admin() && isset($_GET['post']) ? $_GET['post'] : null));
    if (!$atts['id'] || !$post_id) return '';
    $blocks = get_post_meta($post_id, '_custom_embed_blocks', true);
    if (!isset($blocks[$atts['id']]['html'])) return '';
    $html = base64_decode($blocks[$atts['id']]['html']);
    // NO wp_kses_post, NO filtering!
    return '<div class="custom-embed">'.$html.'</div>';
}
add_shortcode('custom_embed', 'render_custom_embed_shortcode');

