<?php
/**
 * 404 Not Found template styled in Pantone Aqua Splash (#00A8B5).
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="main" class="iz-404-main site-main" role="main">
	<div class="iz-container">
		<section class="iz-404-card">
			<span class="iz-404-card__code">Błąd 404</span>
			<h1 class="iz-404-card__title">Ups! Nie znaleziono takiej strony.</h1>
			<p class="iz-404-card__desc">Adres mógł ulec zmianie lub zawiera literówkę. Skorzystaj z wyszukiwarki albo przejdź bezpośrednio do wybranego produktu.</p>

			<form class="iz-inline-search-form iz-inline-search-form--center" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
				<input type="search" name="s" placeholder="Wpisz np. wizytówki, ulotki, plakaty..." aria-label="Szukaj w iZebra.pl">
				<button type="submit">Szukaj</button>
			</form>

			<div class="iz-404-card__links">
				<a class="iz-aqua-cta-btn iz-aqua-cta-btn--primary" href="<?php echo esc_url( home_url( '/' ) ); ?>">Powrót na stronę główną</a>
				<a class="iz-aqua-cta-btn iz-aqua-cta-btn--soft" href="<?php echo esc_url( home_url( '/produkt/wizytowka/' ) ); ?>">Wizytówki</a>
				<a class="iz-aqua-cta-btn iz-aqua-cta-btn--soft" href="<?php echo esc_url( home_url( '/produkt/ulotki/' ) ); ?>">Ulotki</a>
				<a class="iz-aqua-cta-btn iz-aqua-cta-btn--soft" href="<?php echo esc_url( home_url( '/centrum-pomocy/' ) ); ?>">Centrum pomocy</a>
				<a class="iz-aqua-cta-btn iz-aqua-cta-btn--outline" href="<?php echo esc_url( home_url( '/kontakt/' ) ); ?>">Kontakt</a>
			</div>
		</section>
	</div>
</main>
<?php
get_footer();
