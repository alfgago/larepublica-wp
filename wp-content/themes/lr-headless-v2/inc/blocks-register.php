<?php 

// Styles for CMS side
function custom_blocks_styles() {
  echo '<style>
  .block-editor__container .custom-block > * { display: none; }
  .block-editor__container .custom-block:after {
    display: block;
    border: 1px solid #888161;
    border-radius: 2px;
    font-size: 12px;
    font-family: sans-serif;
    text-transform: uppercase;
    cursor: pointer;
    padding: 20px;
  } 
  </style>';
}
add_action('admin_head', 'custom_blocks_styles');


// Register Custom Blocks
function register_acf_block_types() {
  if( function_exists('acf_register_block') ) {
    acf_register_block_type(array(
      'name'              => 'select-post',
      'title'             => __('Nota relacionada'),
      'description'       => __('Nota relacionada'),
      'category'          => 'custom-blocks',
      'icon'              => 'block-default',
      'render_template'   => '/inc/blocks/select-post.php'
    ));
    acf_register_block_type(array(
      'name'              => 'reference-text',
      'title'             => __('Referenciar texto'),
      'description'       => __('Referenciar texto o titulos, al dar click hace scroll hasta el texto seleccionado'),
      'category'          => 'custom-blocks',
      'icon'              => 'block-default',
      'render_template'   => '/inc/blocks/reference-text.php'
    ));
      acf_register_block_type(array(
      'name'              => 'box',
      'title'             => __('Recuadro'),
      'description'       => __('Recuadro'),
      'category'          => 'custom-blocks',
      'icon'              => 'block-default',
      'render_template'   => '/inc/blocks/box.php'
    ));
  }
}

/*
* ADD BLOCKS CALLS
*/

add_action('acf/init', 'register_acf_block_types');
