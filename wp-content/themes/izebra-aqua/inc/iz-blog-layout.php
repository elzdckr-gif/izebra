<?php
/**
 * iZebra.pl — Nowoczesny układ 2-kolumnowy archiwum bloga (/blog/, /blog/page/N/, kategorie/tagi)
 *
 * - Wspólny kontener .iz-blog-container (max-width: 1320px, padding: 0 24px) obejmujący hero, siatkę, sidebar i boks SEO
 * - Strona 1: 1 wyróżniony poziomy artykuł + 6 kart w parzystej siatce 2x3 (= 7 wpisów)
 * - Strony 2+: 6 kart w parzystej siatce 2x3 (brak pustych luk na końcu rzędów)
 * - Prawy przypięty sidebar (sticky): Starsze i polecane poradniki (miniaturki 72x54), Tematy DTP, CTA kreatora wizytówek
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'iz_blog_is_blog_archive_query' ) ) {
	function iz_blog_is_blog_archive_query( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return false;
		}
		if ( $query->is_post_type_archive( 'product' ) || $query->is_tax( array( 'product_cat', 'product_tag' ) ) ) {
			return false;
		}
		return ( $query->is_home() || $query->is_category() || $query->is_tag() || $query->is_author() || $query->is_date() );
	}
}

/**
 * Parzysta siatka wpisów: strona 1 = 7 wpisów (1 wyróżniony + 6 w siatce 2x3), strony 2+ = 6 wpisów (siatka 2x3).
 */
add_action( 'pre_get_posts', function( $query ) {
	if ( ! iz_blog_is_blog_archive_query( $query ) ) {
		return;
	}
	$paged = max( 1, (int) $query->get( 'paged' ) );
	if ( $paged <= 1 ) {
		$query->set( 'posts_per_page', 7 );
	} else {
		$query->set( 'posts_per_page', 6 );
		$query->set( 'offset', 7 + ( $paged - 2 ) * 6 );
	}
	$query->set( 'iz_blog_even_pagination', 1 );
}, 20 );

/**
 * Korekta found_posts, aby paginate_links() wyliczało dokładną liczbę stron przy układzie 7 + 6 + 6...
 */
add_filter( 'found_posts', function( $found_posts, $query ) {
	if ( ! $query->get( 'iz_blog_even_pagination' ) ) {
		return $found_posts;
	}
	$total = (int) $found_posts;
	if ( $total <= 7 ) {
		return $total;
	}
	$paged       = max( 1, (int) $query->get( 'paged' ) );
	$total_pages = 1 + (int) ceil( ( $total - 7 ) / 6 );
	$per_page    = ( $paged <= 1 ) ? 7 : 6;
	return $total_pages * $per_page;
}, 20, 2 );

/**
 * Renderuje kartę wyróżnionego najnowszego artykułu (poziomy układ 45% miniaturka / 55% treść).
 */
if ( ! function_exists( 'iz_blog_render_featured_card' ) ) {
	function iz_blog_render_featured_card() {
		$cats     = get_the_category();
		$cat_name = ( ! empty( $cats ) && isset( $cats[0]->name ) ) ? $cats[0]->name : 'Poradnik DTP';
		$cat_link = ( ! empty( $cats ) && isset( $cats[0]->term_id ) ) ? get_category_link( $cats[0]->term_id ) : '';
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class( 'iz-blog-featured' ); ?>>
			<a class="iz-blog-featured__media" href="<?php the_permalink(); ?>" aria-label="<?php the_title_attribute(); ?>">
				<?php if ( has_post_thumbnail() ) : ?>
					<?php the_post_thumbnail( 'large', array( 'class' => 'iz-blog-featured__img', 'loading' => 'eager' ) ); ?>
				<?php else : ?>
					<div class="iz-blog-card__placeholder" aria-hidden="true">iZEBRA.PL • DTP &amp; Druk</div>
				<?php endif; ?>
				<span class="iz-blog-featured__badge">Najnowszy artykuł</span>
			</a>
			<div class="iz-blog-featured__body">
				<div class="iz-blog-card__meta">
					<?php if ( $cat_link !== '' ) : ?>
						<a class="iz-blog-card__cat" href="<?php echo esc_url( $cat_link ); ?>"><?php echo esc_html( $cat_name ); ?></a>
					<?php else : ?>
						<span class="iz-blog-card__cat"><?php echo esc_html( $cat_name ); ?></span>
					<?php endif; ?>
					<time class="iz-blog-card__date" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
				</div>
				<h2 class="entry-title iz-blog-featured__title">
					<a href="<?php the_permalink(); ?>" rel="bookmark"><?php the_title(); ?></a>
				</h2>
				<div class="entry-content iz-blog-featured__excerpt">
					<?php echo wp_kses_post( wp_trim_words( get_the_excerpt(), 34, '...' ) ); ?>
				</div>
				<div class="iz-blog-featured__foot">
					<a class="iz-blog-featured__more" href="<?php the_permalink(); ?>">Czytaj poradnik <span aria-hidden="true">→</span></a>
				</div>
			</div>
		</article>
		<?php
	}
}

/**
 * Renderuje przypięty prawy pasek boczny (Starsze i polecane poradniki + Tematy DTP + CTA kreatora wizytówek).
 */
if ( ! function_exists( 'iz_blog_render_sidebar' ) ) {
	function iz_blog_render_sidebar( $exclude_ids = array() ) {
		$exclude_ids = array_values( array_filter( array_map( 'intval', (array) $exclude_ids ) ) );

		// Pobierz 7 starszych/polecanych wpisów spoza bieżącej strony
		$older_q = new WP_Query(
			array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'posts_per_page'      => 7,
				'post__not_in'        => $exclude_ids,
				'offset'              => 6,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);
		if ( ! $older_q->have_posts() ) {
			$older_q = new WP_Query(
				array(
					'post_type'           => 'post',
					'post_status'         => 'publish',
					'posts_per_page'      => 7,
					'post__not_in'        => $exclude_ids,
					'orderby'             => 'date',
					'order'               => 'ASC',
					'ignore_sticky_posts' => true,
					'no_found_rows'       => true,
				)
			);
		}
		?>
		<aside class="iz-blog-sidebar" aria-label="Starsze poradniki i tematy DTP">
			<?php if ( $older_q->have_posts() ) : ?>
				<section class="iz-blog-widget iz-blog-widget--older">
					<h3 class="iz-blog-widget__title">Starsze i polecane poradniki</h3>
					<ul class="iz-blog-mini-list">
						<?php
						while ( $older_q->have_posts() ) :
							$older_q->the_post();
							?>
							<li class="iz-blog-mini-item">
								<a class="iz-blog-mini-item__link" href="<?php the_permalink(); ?>">
									<span class="iz-blog-mini-item__thumb">
										<?php if ( has_post_thumbnail() ) : ?>
											<?php the_post_thumbnail( 'thumbnail', array( 'class' => 'iz-blog-mini-item__img', 'loading' => 'lazy' ) ); ?>
										<?php else : ?>
											<span class="iz-blog-mini-item__placeholder" aria-hidden="true">DTP</span>
										<?php endif; ?>
									</span>
									<span class="iz-blog-mini-item__info">
										<span class="iz-blog-mini-item__title"><?php the_title(); ?></span>
										<time class="iz-blog-mini-item__date" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
									</span>
								</a>
							</li>
							<?php
						endwhile;
						wp_reset_postdata();
						?>
					</ul>
				</section>
			<?php endif; ?>

			<section class="iz-blog-widget iz-blog-widget--topics">
				<h3 class="iz-blog-widget__title">Tematy i poradniki DTP</h3>
				<div class="iz-blog-topics">
					<?php
					$rendered_labels = array();
					$categories      = get_categories(
						array(
							'hide_empty' => true,
							'number'     => 10,
							'orderby'    => 'count',
							'order'      => 'DESC',
						)
					);
					if ( ! empty( $categories ) && ! is_wp_error( $categories ) ) {
						foreach ( $categories as $cat ) {
							if ( strtolower( (string) $cat->slug ) === 'uncategorized' || strtolower( (string) $cat->slug ) === 'bez-kategorii' ) {
								continue;
							}
							$rendered_labels[] = mb_strtolower( (string) $cat->name, 'UTF-8' );
							echo '<a class="iz-blog-topic-pill" href="' . esc_url( get_category_link( $cat->term_id ) ) . '">' . esc_html( $cat->name ) . '</a>';
						}
					}

					$curated_topics = array(
						array( 'label' => 'Wizytówki', 'url' => home_url( '/produkt/wizytowka/' ) ),
						array( 'label' => 'Spady i PDF', 'url' => home_url( '/centrum-pomocy/' ) ),
						array( 'label' => 'Druk Express 24h', 'url' => home_url( '/produkt/wizytowki-expres/' ) ),
						array( 'label' => 'Ulotki i Plakaty', 'url' => home_url( '/drukujemy/' ) ),
					);
					foreach ( $curated_topics as $topic ) {
						$low = mb_strtolower( $topic['label'], 'UTF-8' );
						if ( ! in_array( $low, $rendered_labels, true ) ) {
							echo '<a class="iz-blog-topic-pill" href="' . esc_url( $topic['url'] ) . '">' . esc_html( $topic['label'] ) . '</a>';
						}
					}
					?>
				</div>
			</section>

			<section class="iz-blog-sidebar-cta" aria-label="Kreator wizytówek online">
				<span class="iz-blog-sidebar-cta__badge">112 szablonów • CMYK w krzywych</span>
				<h3 class="iz-blog-sidebar-cta__title">Zaprojektuj wizytówkę online</h3>
				<p class="iz-blog-sidebar-cta__desc">Wybierz gotowy szablon, wpisz dane firmy, dodaj logo i kod QR — wygenerujemy plik PDF ze spadami 3 mm gotowy do druku.</p>
				<a class="iz-blog-sidebar-cta__btn" href="<?php echo esc_url( home_url( '/wygeneruj-projekt/' ) ); ?>">Otwórz kreator wizytówek →</a>
			</section>
		</aside>
		<?php
	}
}

/**
 * Główny renderer strony archiwum bloga w spójnym kontenerze .iz-blog-container.
 */
if ( ! function_exists( 'iz_blog_render_archive_page' ) ) {
	function iz_blog_render_archive_page( $args = array() ) {
		global $wp_query;

		$defaults = array(
			'title'            => 'Blog i Poradniki DTP',
			'subtitle'         => 'Praktyczne poradniki przygotowania plików PDF, porównania papierów 350g, druku EXPRESS 24h i realizacji z naszej drukarni.',
			'show_breadcrumbs' => true,
			'show_intro'       => false,
			'query'            => null,
			'paged'            => max( 1, (int) get_query_var( 'paged' ) ),
			'pagination_label' => 'Nawigacja stron bloga',
		);
		$opts = wp_parse_args( $args, $defaults );

		$q          = ( $opts['query'] instanceof WP_Query ) ? $opts['query'] : $wp_query;
		$paged      = max( 1, (int) $opts['paged'] );
		$is_first_p = ( $paged <= 1 );
		$shown_ids  = array();
		?>
		<main id="main" class="iz-blog-main site-main" role="main">
			<div class="iz-blog-container">
				<header class="iz-blog-header">
					<?php if ( ! empty( $opts['show_breadcrumbs'] ) && function_exists( 'rank_math_the_breadcrumbs' ) ) : ?>
						<div class="iz-breadcrumb-wrap"><?php rank_math_the_breadcrumbs(); ?></div>
					<?php endif; ?>
					<h1 class="iz-blog-header__title"><?php echo esc_html( (string) $opts['title'] ); ?></h1>
					<?php if ( ! empty( $opts['subtitle'] ) ) : ?>
						<div class="iz-blog-header__sub"><?php echo wp_kses_post( (string) $opts['subtitle'] ); ?></div>
					<?php endif; ?>
				</header>

				<div class="iz-blog-layout-2col">
					<div class="iz-blog-primary">
						<?php if ( $q && $q->have_posts() ) : ?>
							<?php
							$idx         = 0;
							$grid_opened = false;
							while ( $q->have_posts() ) :
								$q->the_post();
								$shown_ids[] = get_the_ID();
								if ( $is_first_p && $idx === 0 ) {
									iz_blog_render_featured_card();
								} else {
									if ( ! $grid_opened ) {
										echo '<div class="iz-blog-grid iz-blog-grid--2col">';
										$grid_opened = true;
									}
									get_template_part( 'content' );
								}
								$idx++;
							endwhile;
							if ( $grid_opened ) {
								echo '</div>';
							}
							?>

							<nav class="iz-pagination" aria-label="<?php echo esc_attr( (string) $opts['pagination_label'] ); ?>">
								<?php
								$pag_args = array(
									'type'      => 'list',
									'prev_text' => '← Poprzednia',
									'next_text' => 'Następna →',
								);
								if ( $opts['query'] instanceof WP_Query ) {
									$pag_args['total']   = max( 1, (int) $q->max_num_pages );
									$pag_args['current'] = $paged;
								}
								echo wp_kses_post( paginate_links( $pag_args ) );
								?>
							</nav>
							<?php
							if ( $opts['query'] instanceof WP_Query ) {
								wp_reset_postdata();
							}
							?>
						<?php else : ?>
							<?php get_template_part( 'no-results', 'index' ); ?>
						<?php endif; ?>
					</div>

					<?php iz_blog_render_sidebar( $shown_ids ); ?>
				</div>

				<?php
				if ( ! empty( $opts['show_intro'] ) && function_exists( 'iz_render_blog_page_intro' ) ) {
					iz_render_blog_page_intro();
				}
				if ( function_exists( 'iz_child_render_blog_cta_box' ) ) {
					iz_child_render_blog_cta_box();
				}
				?>
			</div>
		</main>
		<?php
	}
}
