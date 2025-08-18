<?php

function custom_endpoints() {
    register_rest_route('api', '/exchange-rate/', [
        'methods'  => 'GET',
        'callback' => 'fetch_bccr_exchange_rate'
    ]);
    register_rest_route('api', '/specials/', [
        'methods'  => 'GET',
        'callback' => 'get_specials'
    ]);
    register_rest_route('api', '/sidebar/', [
        'methods'  => 'GET',
        'callback' => 'getSidebar'
    ]);
    register_rest_route('api', '/cars/', [
        'methods'  => 'GET',
        'callback' => 'getCars'
    ]);
	register_rest_route(
		'api',
		'/posts/(?P<slug>[a-zA-Z0-9-_]+)',
		array(
			'methods' => 'GET',
			'callback' => 'getPost',
		)
	);
	register_rest_route(
		'api',
		'/pages/(?P<slug>[a-zA-Z0-9-_]+)',
		array(
			'methods' => 'GET',
			'callback' => 'getPage',
		)
	);
	register_rest_route(
		'api',
		'/sections/(?P<slug>[a-zA-Z0-9-]+)/(?P<page>\d+)?',
		array(
			'methods' => 'GET',
			'callback' => 'getSection',
		)
	);
	register_rest_route(
		'api',
		'/layout/(?P<type>[a-zA-Z0-9-]+)',
		array(
			'methods' => 'GET',
			'callback' => 'getLayoutMenu',
		)
	);
}
add_action('rest_api_init', 'custom_endpoints');

/*
function wprc_add_acf_posts_endpoint($allowed_endpoints) {
	$endpoints = [
        'pages',
        'sections',
        'layout',
        'posts',
        'sidebar',
        'specials',
        'exchange-rate',
        'cars'
	];
	foreach ($endpoints as $ep) {
		if (!isset($allowed_endpoints['api']) || !in_array($ep, $allowed_endpoints['api'])) {
			$allowed_endpoints['api'][] = $ep;
		}
	}
	return $allowed_endpoints;
}
add_filter('wp_rest_cache/allowed_endpoints', 'wprc_add_acf_posts_endpoint', 10, 1);
*/

/* Utils
--------------------------------------------- */
require_once(__DIR__ . '/endpoints/utils.php');

/* Exchange
--------------------------------------------- */
require_once(__DIR__ . '/endpoints/exchange.php');

/* Exchange
--------------------------------------------- */
require_once(__DIR__ . '/endpoints/specials.php');

/* Posts
--------------------------------------------- */
require_once(__DIR__ . '/endpoints/posts.php');

/* Sections
--------------------------------------------- */
require_once(__DIR__ . '/endpoints/sections.php');

/* Authors
--------------------------------------------- */
require_once(__DIR__ . '/endpoints/authors.php');

/* Pages
--------------------------------------------- */
require_once(__DIR__ . '/endpoints/pages.php');

/* Sidebar
--------------------------------------------- */
require_once(__DIR__ . '/endpoints/sidebar.php');

/* Menus
--------------------------------------------- */
require_once(__DIR__ . '/endpoints/menu.php');

/* Autos Electricos
--------------------------------------------- */
require_once(__DIR__ . '/endpoints/cars.php');

