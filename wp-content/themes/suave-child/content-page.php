<?php
/**
 * Default page content template for static pages (Regulamin, Polityka prywatnosci, etc.).
 * Prevents fallback to blog card content.php.
 */
defined( 'ABSPATH' ) || exit;
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'iz-static-page-card' ); ?>>
	<div class="entry-content iz-static-page__content">
		<?php the_content(); ?>
		<?php
		wp_link_pages( array(
			'before' => '<div class="page-links">Strony: ',
			'after'  => '</div>',
		) );
		?>
	</div>
	<?php edit_post_link( 'Edytuj stronę', '<footer class="entry-meta"><span class="edit-link">', '</span></footer>' ); ?>
</article>
