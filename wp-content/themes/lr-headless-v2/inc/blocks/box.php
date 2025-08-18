<div class="custom-block box">
  
</div>

<?php 
  if ( is_admin() && function_exists('wp_editor')  ): 
    echo '<style>
            .block-editor__container .box:after {
              content: "Recuadro";
            }
          </style>';
  endif; 
?>