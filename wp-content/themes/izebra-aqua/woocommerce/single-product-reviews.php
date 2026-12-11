<?php
/**
 * Single Product Reviews (Opinie o produkcie) - Aqua Splash Child Theme
 *
 * @package suave-child
 */

defined( 'ABSPATH' ) || exit;

global $product;

if ( ! comments_open() ) {
	return;
}

$count     = $product ? (int) $product->get_review_count() : 0;
$commenter = wp_get_current_commenter();
$req       = (bool) get_option( 'require_name_email' );
$req_attr  = $req ? ' required aria-required="true"' : '';
$req_mark  = $req ? ' <span class="required">*</span>' : '';
?>
<div id="reviews" class="woocommerce-Reviews iz-reviews-card">
	<div id="comments" class="iz-reviews-comments">
		<h2 class="woocommerce-Reviews-title">
			<?php
			if ( $count > 0 ) {
				echo esc_html( sprintf( 'Opinie (%d)', $count ) );
			} else {
				echo esc_html( 'Opinie' );
			}
			?>
		</h2>

		<?php if ( have_comments() ) : ?>
			<ol class="commentlist">
				<?php wp_list_comments( apply_filters( 'woocommerce_product_review_list_args', array( 'callback' => 'woocommerce_comments' ) ) ); ?>
			</ol>

			<?php if ( get_comment_pages_count() > 1 && get_option( 'page_comments' ) ) : ?>
				<nav class="woocommerce-pagination">
					<?php
					paginate_comments_links(
						apply_filters(
							'woocommerce_comment_pagination_args',
							array(
								'prev_text' => '&larr;',
								'next_text' => '&rarr;',
								'type'      => 'list',
							)
						)
					);
					?>
				</nav>
			<?php endif; ?>
		<?php else : ?>
			<p class="woocommerce-noreviews">Brak jeszcze opinii o tym produkcie.</p>
		<?php endif; ?>
	</div>

	<?php if ( get_option( 'woocommerce_review_rating_verification_required' ) === 'no' || wc_customer_bought_product( '', get_current_user_id(), $product->get_id() ) ) : ?>
		<div id="review_form_wrapper" class="iz-reviews-form-wrap">
			<div id="review_form">
				<?php
				$title_reply = have_comments()
					? 'Dodaj opinię'
					: sprintf( 'Bądź pierwszą osobą, która oceni produkt „%s”', get_the_title() );

				$fields = array(
					'author'  => '<p class="comment-form-author"><label for="author">Imię' . $req_mark . '</label><input id="author" name="author" type="text" value="' . esc_attr( $commenter['comment_author'] ) . '" size="30"' . $req_attr . ' /></p>',
					'email'   => '<p class="comment-form-email"><label for="email">Adres e-mail' . $req_mark . '</label><input id="email" name="email" type="email" value="' . esc_attr( $commenter['comment_author_email'] ) . '" size="30"' . $req_attr . ' /></p>',
					'cookies' => '<p class="comment-form-cookies-consent"><input id="wp-comment-cookies-consent" name="wp-comment-cookies-consent" type="checkbox" value="yes"' . ( empty( $commenter['comment_author_email'] ) ? '' : ' checked="checked"' ) . ' /><label for="wp-comment-cookies-consent">Zapamiętaj moje imię i adres e-mail w przeglądarce podczas pisania kolejnych opinii.</label></p>',
				);

				$comment_field = '';
				if ( wc_review_ratings_enabled() ) {
					$comment_field .= '<div class="comment-form-rating"><label for="rating">Twoja ocena' . ( wc_review_ratings_required() ? '&nbsp;<span class="required">*</span>' : '' ) . '</label><select name="rating" id="rating" required>'
						. '<option value="">Oceń…</option>'
						. '<option value="5">Doskonały</option>'
						. '<option value="4">Dobry</option>'
						. '<option value="3">Przeciętny</option>'
						. '<option value="2">Nie najlepszy</option>'
						. '<option value="1">Bardzo słaby</option>'
						. '</select></div>';
				}

				$comment_field .= '<p class="comment-form-comment"><label for="comment">Treść opinii&nbsp;<span class="required">*</span></label><textarea id="comment" name="comment" cols="45" rows="4" required></textarea></p>';

				$comment_form = array(
					'title_reply'          => esc_html( $title_reply ),
					'title_reply_to'       => 'Odpowiedz na opinię %s',
					'title_reply_before'   => '<span id="reply-title" class="comment-reply-title">',
					'title_reply_after'    => '</span>',
					'comment_notes_before' => '<p class="comment-notes">Twój adres e-mail nie zostanie opublikowany. Wymagane pola są oznaczone <span class="required">*</span></p>',
					'comment_notes_after'  => '',
					'fields'               => $fields,
					'label_submit'         => 'Wyślij opinię',
					'logged_in_as'         => '',
					'comment_field'        => $comment_field,
				);

				comment_form( apply_filters( 'woocommerce_product_review_comment_form_args', $comment_form ) );
				?>
			</div>
		</div>
	<?php else : ?>
		<p class="woocommerce-verification-required">Tylko zalogowani klienci, którzy kupili ten produkt, mogą napisać opinię.</p>
	<?php endif; ?>

	<div class="clear"></div>
</div>
