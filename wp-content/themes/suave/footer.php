<?php
/**
 * The template for displaying the footer.
 *
 * Contains the closing of the #content div and all content after
 *
 * @package commercegurus
 */
global $cg_options;
$cg_below_body_widget = '';
$cg_below_body_widget = $cg_options['cg_below_body_widget'];
$cg_footer_message = '';
$cg_footer_message = $cg_options['cg_footer_message'];
$cg_footer_top_active = '';
$cg_footer_top_active = $cg_options['cg_footer_top_active'];
$cg_footer_bottom_active = '';
$cg_footer_bottom_active = $cg_options['cg_footer_bottom_active'];
$cg_footer_cards_display = '';
$cg_footer_cards_display = $cg_options['cg_show_credit_cards'];
$cg_back_to_top = '';
$cg_back_to_top = $cg_options['cg_back_to_top'];

function display_card( $card, $status ) {
    if ( $card == '1' and $status == '1' ) {
        echo do_shortcode( '[cg_card type="visa"]' );
    }
    if ( $card == '2' and $status == '1' ) {
        echo do_shortcode( '[cg_card type="mastercard"]' );
    }
    if ( $card == '3' and $status == '1' ) {
        echo do_shortcode( '[cg_card type="paypal"]' );
    }
    if ( $card == '4' and $status == '1' ) {
        echo do_shortcode( '[cg_card type="amex"]' );
    }
}

if ( $cg_below_body_widget == 'yes' ) {
    ?>
    <section class="below-body-widget-area">
        <div class="container">
            <?php if ( is_active_sidebar( 'below-body' ) ) { ?>
                <?php dynamic_sidebar( 'below-body' ); ?>  
            <?php } ?>
        </div>
    </section>
<?php } ?>

<footer class="footercontainer" role="contentinfo"> 
    <?php if ( $cg_footer_top_active == 'yes' ) { ?>
        <?php if ( is_active_sidebar( 'first-footer' ) ) : ?>
            <div class="lightwrapper">
                <div class="container">
                    <div class="row">
                        <?php dynamic_sidebar( 'first-footer' ); ?>   
                    </div><!-- /.row -->
                </div><!-- /.container -->
            </div><!-- /.lightwrapper -->
        <?php endif; ?>
    <?php } ?>

    <?php if ( $cg_footer_bottom_active == 'yes' ) { ?>
        <?php if ( is_active_sidebar( 'second-footer' ) ) : ?>
            <div class="subfooter">
                <div class="container">
                    <div class="row">
                        <?php dynamic_sidebar( 'second-footer' ); ?>            
                    </div><!-- /.row -->
                </div><!-- /.container -->
            </div><!-- /.subfooter -->
        <?php endif; ?>
    <?php } ?>

    <div class="footer">
        <div class="container">
            <div class="row">
                <div class="bottom-footer-left col-lg-12 col-md-12 col-sm-12 col-xs-12">
                    <div class="iz-footer-bar">
                        <?php
                        if ( $cg_footer_message ) {
                            echo '<div class="footer-copyright">';
                            echo apply_filters( 'iz_footer_copyright_html', $cg_footer_message );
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
                            <span class="iz-footer-social__label">Obserwuj nas:</span>
                            <a class="iz-footer-social__link iz-footer-social__link--ig" href="<?php echo esc_url( $iz_socials['instagram'] ); ?>" target="_blank" rel="noopener noreferrer me" aria-label="Instagram @poligrafia_izebra">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line></svg>
                                <span>Instagram (@poligrafia_izebra)</span>
                            </a>
                            <a class="iz-footer-social__link iz-footer-social__link--fb" href="<?php echo esc_url( $iz_socials['facebook'] ); ?>" target="_blank" rel="noopener noreferrer me" aria-label="Facebook iZebra.pl">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"></path></svg>
                                <span>Facebook (izebrapl)</span>
                            </a>
                            <button type="button" id="iz-open-cookie-settings" class="iz-footer-cookie-link">Ustawienia plików cookie</button>
                        </nav>
                    </div>
                </div>

            </div><!-- /.row -->
        </div><!-- /.container -->
    </div><!-- /.footer -->
    <?php if ( $cg_back_to_top == 'yes' ) { ?>
        <a href="#0" class="cd-top">Top</a>
    <?php } ?>
</footer>
</div><!--/wrapper-->

<style>
.allegro-widget {
	position: fixed;
	top: 40%;
	left:0;
}
</style>


<!--<div class="allegro-widget"><a target="_blank" href="https://allegro.pl/uzytkownik/i-zebra?order=m"><img src="<?php bloginfo('template_directory');?>/images/allegro-widget.jpg" /></a></div>-->

</div><!-- close #cg-page-wrap -->

<?php
//global $cg_live_preview;
//if ( isset( $cg_live_preview ) )
//    include("live-preview.php")
//    ?>
<div style="height: 1px; overflow: hidden; width: 1px;">
    <style>
        h1 {
            background: none !important;
        }
    </style>
    <?php wp_footer(); ?>
</div>

<script>
    jQuery('.single_variation_wrap').prependTo(jQuery('.gform_variation_wrapper'));
</script>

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
    if (!hasLs && !hasCk) {
      bar.style.display = 'block';
      bar.classList.add('iz-consent-bar--visible');
    }
  } catch (e) {}
})();
</script>

</body>
</html>