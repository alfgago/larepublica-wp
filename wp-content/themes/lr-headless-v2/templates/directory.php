<?php


$my_variable = get_query_var( 'my_variable' );
?>

<article>
	<?php echo do_shortcode('[doctor_title id="389725"]'); ?>
	<?php echo printTitle(389725); ?>
	<p><?php echo esc_html( $my_variable ); ?></p>
</article>
