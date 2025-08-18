<div class="custom-block select-post">
  
</div>

<?php 
  if ( is_admin() && function_exists('wp_editor')  ): 
    echo '<style>
            .block-editor__container .select-post:after {
              content: "Nota relacionada";
            }
          </style>';
  endif; 
?>