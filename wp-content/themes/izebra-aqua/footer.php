<?php
/**
 * Standalone Footer template for iZebra Aqua.
 */
defined( 'ABSPATH' ) || exit;

global $cg_options;
$cg_opts                 = is_array( $cg_options ) ? $cg_options : array();
$cg_below_body_widget    = isset( $cg_opts['cg_below_body_widget'] ) ? $cg_opts['cg_below_body_widget'] : 'no';
$cg_footer_message       = isset( $cg_opts['cg_footer_message'] ) ? $cg_opts['cg_footer_message'] : '';
$cg_footer_top_active    = isset( $cg_opts['cg_footer_top_active'] ) ? $cg_opts['cg_footer_top_active'] : 'yes';
$cg_footer_bottom_active = isset( $cg_opts['cg_footer_bottom_active'] ) ? $cg_opts['cg_footer_bottom_active'] : 'yes';

if ( 'yes' === $cg_below_body_widget && is_active_sidebar( 'below-body' ) ) : ?>
	<section class="below-body-widget-area">
		<div class="container">
			<?php dynamic_sidebar( 'below-body' ); ?>
		</div>
	</section>
<?php endif; ?>

<footer class="footercontainer" role="contentinfo">
	<?php if ( 'yes' === $cg_footer_top_active && is_active_sidebar( 'first-footer' ) ) : ?>
		<div class="lightwrapper">
			<div class="container">
				<div class="row">
					<?php dynamic_sidebar( 'first-footer' ); ?>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<?php if ( 'yes' === $cg_footer_bottom_active && is_active_sidebar( 'second-footer' ) ) : ?>
		<div class="subfooter">
			<div class="container">
				<div class="row">
					<?php dynamic_sidebar( 'second-footer' ); ?>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<div class="footer">
		<div class="container">
			<div class="row">
				<div class="bottom-footer-left col-lg-12 col-md-12 col-sm-12 col-xs-12">
					<div class="iz-footer-bar">
						<?php
						if ( '' !== $cg_footer_message ) {
							echo '<div class="footer-copyright">';
							echo apply_filters( 'iz_footer_copyright_html', $cg_footer_message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							echo '</div>';
						}
						$iz_socials = function_exists( 'iz_get_official_social_profiles' )
							? iz_get_official_social_profiles()
							: array(
								'instagram' => 'https://www.instagram.com/poligrafia_izebra/',
								'facebook'  => 'https://www.facebook.com/izebrapl',
							);
						?>
						<nav class="iz-footer-social" aria-label="Oficjalne profile iZebra.pl w mediach społecznościowych">
							<a class="iz-footer-social__link iz-footer-social__link--ig" href="<?php echo esc_url( $iz_socials['instagram'] ); ?>" target="_blank" rel="noopener noreferrer me" aria-label="Instagram @poligrafia_izebra">
								<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line></svg>
								<span class="iz-footer-social__text">Instagram</span>
							</a>
							<a class="iz-footer-social__link iz-footer-social__link--fb" href="<?php echo esc_url( $iz_socials['facebook'] ); ?>" target="_blank" rel="noopener noreferrer me" aria-label="Facebook iZebra.pl">
								<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"></path></svg>
								<span class="iz-footer-social__text">Facebook</span>
							</a>
							<button type="button" id="iz-open-cookie-settings" class="iz-footer-cookie-link">Ustawienia plików cookie</button>
							<span class="iz-footer-lang" style="font-size:12px;opacity:.85;margin-left:8px;white-space:nowrap;">
								<a href="<?php echo esc_url( home_url( '/vizytivky-varshava/' ) ); ?>" hreflang="uk" lang="uk" style="color:inherit;text-decoration:underline;">UA</a>
								<span aria-hidden="true"> / </span>
								<a href="<?php echo esc_url( home_url( '/vizitki-varshava/' ) ); ?>" hreflang="ru" lang="ru" style="color:inherit;text-decoration:underline;">RU</a>
							</span>
						</nav>
					</div>
				</div>
			</div>
		</div>
	</div>
</footer>
</div><!-- /wrapper -->
</div><!-- /#cg-page-wrap -->

<?php wp_footer(); ?>

<?php /* Minimalny, niezależny od arkuszy styl paska cookie (działa nawet przy opóźnionym/scalonym CSS przez Autoptimize / WPFC). Pełny wygląd: custom-izebra.css. */ ?>
<style id="iz-consent-critical">
#iz-consent-bar.iz-consent-bar--visible{position:fixed;left:0;right:0;bottom:0;z-index:999999;width:100%;box-sizing:border-box;padding:12px 24px;background:#111827;color:#f8fafc}
#iz-consent-bar.iz-consent-bar--visible a{color:#4dd0e1}
</style>
<div id="iz-consent-bar" class="iz-consent-bar" role="dialog" aria-label="Zgoda na pliki cookie" style="display:none;">
	<div class="iz-consent-bar__inner">
		<div class="iz-consent-bar__text">
			Korzystamy z plików cookie, aby zapewnić prawidłowe działanie sklepu, realizację zamówień oraz statystyki odwiedzin. Szczegóły znajdziesz w naszej <a href="<?php echo esc_url( home_url( '/polityka-prywatnosci/' ) ); ?>">Polityce prywatności</a>.
		</div>
		<div class="iz-consent-bar__actions">
			<button type="button" id="iz-consent-accept" class="iz-consent-btn iz-consent-btn--accept">Akceptuj</button>
			<button type="button" id="iz-consent-deny" class="iz-consent-btn iz-consent-btn--deny">Odrzuć / Tylko niezbędne</button>
		</div>
	</div>
</div>
<script data-noptimize="1">
(function() {
  try {
    var bar = document.getElementById('iz-consent-bar');
    if (!bar) return;
    var hasLs = false;
    try { hasLs = !!localStorage.getItem('iz_cookie_consent'); } catch (e) {}
    var hasCk = document.cookie.indexOf('iz_cookie_consent=') !== -1 || document.cookie.indexOf('cmplz_banner-status=dismissed') !== -1;
    window.izConsentNeeded = (!hasLs && !hasCk);
    if (window.izConsentNeeded) {
      bar.style.setProperty('display', 'block', 'important');
      bar.classList.add('iz-consent-bar--visible');
    }
  } catch (e) {}
})();
</script>
</body>
</html>
