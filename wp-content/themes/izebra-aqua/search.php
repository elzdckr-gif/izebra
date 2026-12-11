<?php
/**
 * Search Results template in Aqua Splash (clean Polish UI + grid + quote CTA).
 */
defined( 'ABSPATH' ) || exit;

get_header();
global $wp_query;
$query_str = get_search_query();
?>
<div class="iz-page-hero">
	<div class="iz-container">
		<h1 class="iz-page-hero__title">
			<?php
			if ( $query_str !== '' ) {
				printf( 'Wyniki wyszukiwania dla: „%s”', esc_html( $query_str ) );
			} else {
				echo 'Wyszukiwarka produktów i poradników';
			}
			?>
		</h1>
		<p class="iz-page-hero__sub">
			<?php
			printf( 'Znaleziono łącznie %d wyników w ofercie i artykułach.', (int) $wp_query->found_posts );
			?>
		</p>
		<form class="iz-inline-search-form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<input type="search" name="s" value="<?php echo esc_attr( $query_str ); ?>" placeholder="Szukaj np. wizytówki, ulotki, plakaty, spady..." aria-label="Szukaj w sklepie i na blogu">
			<button type="submit">Szukaj</button>
		</form>
	</div>
</div>

<main id="main" class="iz-search-main site-main" role="main">
	<div class="iz-container">
		<?php if ( have_posts() ) : ?>
			<div class="iz-blog-grid iz-search-grid">
				<?php while ( have_posts() ) : the_post(); ?>
					<?php get_template_part( 'content', 'search' ); ?>
				<?php endwhile; ?>
			</div>

			<nav class="iz-pagination" aria-label="Nawigacja wyników wyszukiwania">
				<?php
				echo wp_kses_post( paginate_links( array(
					'type'      => 'list',
					'prev_text' => '← Poprzednia',
					'next_text' => 'Następna →',
				) ) );
				?>
			</nav>
		<?php else : ?>
			<div class="iz-empty-search-card">
				<h2>Brak dopasowań dla „<?php echo esc_html( $query_str ); ?>”</h2>
				<p>Sprawdź pisownię lub przejdź bezpośrednio do najczęściej zamawianych produktów poligraficznych:</p>
				<div class="iz-empty-search-links">
					<a href="<?php echo esc_url( home_url( '/produkt/wizytowka/' ) ); ?>">Wizytówki</a>
					<a href="<?php echo esc_url( home_url( '/produkt/wizytowki-expres/' ) ); ?>">Wizytówki EXPRESS 24h</a>
					<a href="<?php echo esc_url( home_url( '/produkt/ulotki/' ) ); ?>">Ulotki</a>
					<a href="<?php echo esc_url( home_url( '/produkt/plakaty/' ) ); ?>">Plakaty</a>
					<a href="<?php echo esc_url( home_url( '/produkt/kalendarze/' ) ); ?>">Kalendarze</a>
					<a href="<?php echo esc_url( home_url( '/produkt/teczki-ofertowe/' ) ); ?>">Teczki ofertowe</a>
				</div>
			</div>
		<?php endif; ?>

		<?php
		if ( function_exists( 'iz_child_render_blog_cta_box' ) ) {
			iz_child_render_blog_cta_box();
		}
		?>
	</div>
</main>
<?php
get_footer();
