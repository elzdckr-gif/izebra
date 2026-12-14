<?php
/**
 * Full-width page content (O nas, Centrum pomocy, Projekty, Kontakt ...) with the unified Aqua Splash hero.
 *
 * The parent template printed a bare H1 (or hid it) and these pages carry their own H1 + subtitle inside
 * the builder content. We pull that H1/subtitle out of the content and render it in the same
 * .iz-page-hero block that Blog, Regulamin, Konto etc. already use, so all pages share ONE header.
 */
defined( 'ABSPATH' ) || exit;

$iz_pid         = (int) get_the_ID();
$iz_is_front    = is_front_page();

ob_start();
the_content();
$iz_content = ob_get_clean();

$iz_title = get_the_title();
$iz_sub   = '';

if ( $iz_is_front ) {
	// Front page renders its own hero inside the page content; never print a "Strona główna" hero bar.
} elseif ( 70837 === $iz_pid ) {
	// Centrum pomocy keeps its illustrated intro card; demote the in-card H1 so the page keeps a single H1.
	$iz_content = preg_replace_callback(
		'/<h1\b([^>]*)>(.*?)<\/h1>/is',
		function ( $m ) {
			return '<h2' . $m[1] . '>' . $m[2] . '</h2>';
		},
		$iz_content,
		1
	);
	$iz_sub = 'Pliki DTP, terminy realizacji i dostawa – odpowiedzi na najczęstsze pytania.';
} elseif ( preg_match( '/<h1\b[^>]*>(.*?)<\/h1>(\s*<p\b[^>]*>(.*?)<\/p>)?/is', $iz_content, $iz_m ) ) {
	$iz_h1_text = trim( wp_strip_all_tags( $iz_m[1] ) );
	if ( '' !== $iz_h1_text ) {
		$iz_title = $iz_m[1];
		if ( ! empty( $iz_m[3] ) && strlen( wp_strip_all_tags( $iz_m[3] ) ) < 320 ) {
			$iz_sub = $iz_m[3];
		} else {
			// Subtitle was not consumed: keep that paragraph in the content.
			$iz_m[0] = preg_replace( '/<\/h1>.*$/is', '</h1>', $iz_m[0] );
		}
		$iz_pos = strpos( $iz_content, $iz_m[0] );
		if ( false !== $iz_pos ) {
			$iz_content = substr_replace( $iz_content, '', $iz_pos, strlen( $iz_m[0] ) );
		}
	}
}
?>
<?php if ( ! $iz_is_front ) : ?>
<div class="iz-page-hero iz-page-hero--compact iz-page-hero--static">
	<div class="iz-container">
		<?php if ( function_exists( 'rank_math_the_breadcrumbs' ) ) : ?>
			<div class="iz-breadcrumb-wrap"><?php rank_math_the_breadcrumbs(); ?></div>
		<?php endif; ?>
		<h1 class="iz-page-hero__title"><?php echo wp_kses_post( $iz_title ); ?></h1>
		<?php if ( '' !== $iz_sub ) : ?>
			<p class="iz-page-hero__sub"><?php echo wp_kses_post( $iz_sub ); ?></p>
		<?php endif; ?>
	</div>
</div>
<?php endif; ?>

<?php
$iz_carousel_html     = '';
$iz_carousel_injected = false;
$iz_gallery_html      = '';
if ( is_page( 'projekty' ) ) {
	if ( function_exists( 'iz_child_render_projects_carousel' ) ) {
		ob_start();
		iz_child_render_projects_carousel();
		$iz_carousel_html = ob_get_clean();
	}
	if ( '' !== $iz_carousel_html ) {
		// Place carousel directly BELOW "Projekty i realizacje druku..." + "Zobacz wybrane realizacje..." and ABOVE "Zamów indywidualny projekt graficzny...".
		if ( preg_match( '/Zobacz\s+wybrane\s+realizacje[\s\S]*?<\/p>/iu', $iz_content, $cm, PREG_OFFSET_CAPTURE ) ) {
			$ins_pos              = $cm[0][1] + strlen( $cm[0][0] );
			$iz_content           = substr_replace( $iz_content, "\n" . $iz_carousel_html . "\n", $ins_pos, 0 );
			$iz_carousel_injected = true;
		} elseif ( preg_match( '/<div[^>]+(?:id=["\']metaslider|class=["\'][^"\']*\bmetaslider\b)[^>]*>/i', $iz_content, $cm, PREG_OFFSET_CAPTURE ) ) {
			$iz_content           = substr_replace( $iz_content, "\n" . $iz_carousel_html . "\n", $cm[0][1], 0 );
			$iz_carousel_injected = true;
		} elseif ( preg_match( '/<h[1-6][^>]*>[^<]*Zam[óo]w\s+indywidualny\s+projekt/iu', $iz_content, $cm, PREG_OFFSET_CAPTURE ) ) {
			$iz_content           = substr_replace( $iz_content, "\n" . $iz_carousel_html . "\n", $cm[0][1], 0 );
			$iz_carousel_injected = true;
		}
	}
	if ( function_exists( 'iz_child_render_projects_gallery' ) ) {
		ob_start();
		$iz_gallery_ok  = iz_child_render_projects_gallery();
		$iz_gallery_out = ob_get_clean();
		if ( $iz_gallery_ok ) {
			$iz_gallery_html = $iz_gallery_out;
		} elseif ( current_user_can( 'manage_options' ) ) {
			echo $iz_gallery_out; // debug comment only (admins, ?izp_debug=1)
		}
	}
}
if ( function_exists( 'iz_child_wrap_orphan_seo_dtp_blocks' ) ) {
	$iz_content = iz_child_wrap_orphan_seo_dtp_blocks( $iz_content );
}
$iz_article_class = 'iz-fullwidth-page' . ( ( '' !== $iz_gallery_html || '' !== $iz_carousel_html ) ? ' iz-projects-page' : '' );
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( $iz_article_class ); ?>>
	<?php if ( '' !== $iz_carousel_html && ! $iz_carousel_injected ) : ?>
		<?php echo $iz_carousel_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php endif; ?>
	<div class="entry-content">
		<?php echo $iz_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php
		wp_link_pages( array(
			'before' => '<div class="page-links">' . __( 'Pages:', 'commercegurus' ),
			'after'  => '</div>',
		) );
		?>
	</div><!-- .entry-content -->
	<?php if ( '' !== $iz_gallery_html ) : ?>
		<h2 class="izp-heading iz-container">Galeria realizacji</h2>
		<?php echo $iz_gallery_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php endif; ?>
	<div class="container">
		<?php edit_post_link( __( 'Edit', 'commercegurus' ), '<footer class="entry-meta"><span class="edit-link">', '</span></footer>' ); ?>
	</div>
</article><!-- #post-## -->
