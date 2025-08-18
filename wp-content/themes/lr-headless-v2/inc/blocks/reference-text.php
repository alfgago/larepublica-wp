<div class="custom-block reference-text">
  
</div>

<?php 
  if ( is_admin() && function_exists('wp_editor')  ): 
    echo '<style>
            .block-editor__container .reference-text:after {
              content: "Referenciar texto al hacer click";
            }
          </style>';
  endif; 
?>