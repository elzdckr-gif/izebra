<?php
/**
 * Forward single product sidebar variants directly to the unified 3-column Viperprint template.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
wc_get_template_part( 'content', 'single-product-no-sidebar' );
