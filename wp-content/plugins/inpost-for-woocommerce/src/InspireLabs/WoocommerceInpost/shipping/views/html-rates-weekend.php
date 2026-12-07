<?php

use InspireLabs\WoocommerceInpost\EasyPack;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$inpost_for_woocommerce_field = $this->get_field_key( $key );

?>

<tr valign="top">
    <th scope="row" class="titledesc">
        <label for="woocommerce_easypack_parcel_machines_weekend_rates"><?php echo esc_html( $data['title'] ); ?></label>
    </th>
    <td class="forminp">
        <table id="<?php echo esc_attr( $inpost_for_woocommerce_field ); ?>" class="easypack_rates wc_input_table sortable widefat">
            <thead>
            <tr>
                <th class="sort">&nbsp;</th>
                <th><?php esc_html_e( 'Min', 'inpost-for-woocommerce' ); ?></th>
                <th><?php esc_html_e( 'Max', 'inpost-for-woocommerce' ); ?></th>
                <th><?php esc_html_e( 'Cost', 'inpost-for-woocommerce' ); ?></th>
                <th><?php esc_html_e( 'Action', 'inpost-for-woocommerce' ); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php $inpost_for_woocommerce_count = 0; ?>
            <?php if( is_array( $rates ) ): ?>
                <?php foreach ( $rates as $inpost_for_woocommerce_rate_key => $inpost_for_woocommerce_rate) : $inpost_for_woocommerce_count++; ?>
                    <?php if( is_array( $inpost_for_woocommerce_rate ) ): ?>
                        <tr>
                            <td class="sort"></td>
                            <td>
                                <input class="input-text regular-input" type="number" style="" value="<?php echo  esc_attr ($inpost_for_woocommerce_rate['min'] ); ?>" placeholder="0.00" step="any" min="0" name=rates[<?php echo esc_attr( $inpost_for_woocommerce_count ); ?>][min]>
                            </td>
                            <td>
                                <input class="input-text regular-input" type="number" style="" value="<?php echo esc_attr( $inpost_for_woocommerce_rate['max'] ); ?>" placeholder="0.00" step="any" min="0" name=rates[<?php echo esc_attr( $inpost_for_woocommerce_count ); ?>][max]>
                            </td>
                            <td>
                                <input class="input-text regular-input" type="number" style="" value="<?php echo esc_attr( $inpost_for_woocommerce_rate['cost'] ); ?>" placeholder="0.00" step="any" min="0" name=rates[<?php echo esc_attr( $inpost_for_woocommerce_count ); ?>][cost]>
                            </td>
                            <td>
                                <a id="delete_rate_<?php echo esc_attr( $inpost_for_woocommerce_count ); ?>" href="#" class="button delete_rate" data-id="<?php echo esc_attr( $inpost_for_woocommerce_count ); ?>"><?php esc_html_e( 'Delete row', 'inpost-for-woocommerce' ); ?></a>
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
            <tfoot>
            <tr>
                <th colspan="5">
                    <a id="insert_rate" href="#" class="button plus insert"><?php esc_html_e( 'Insert row', 'inpost-for-woocommerce' ); ?></a>
                </th>
            </tr>
            </tfoot>
        </table>
        <script type="text/javascript">
            function append_row( id ) {
                var code = '<tr class="new">\
								<td class="sort"></td>\
								<td>\
									<input id="rates_'+id+'_min" class="input-text regular-input" type="number" style="" value="" placeholder="0.00" step="any" min="0" name=rates[' + id + '][min]>\
								</td>\
								<td>\
									<input class="input-text regular-input" type="number" style="" value="" placeholder="0.00" step="any" min="0" name=rates[' + id + '][max]>\
								</td>\
								<td>\
									<input class="input-text regular-input" type="number" style="" value="" placeholder="0.00" step="any" min="0" name=rates[' + id + '][cost]>\
								</td>\
								<td>\
									<a id="delete_rate_'+id+'" href="#" class="button delete_rate" data-id="'+id+'"><?php esc_html_e( 'Delete row', 'inpost-for-woocommerce' ); ?></a>\
								</td>\
							</tr>';
                var $tbody = jQuery('.easypack_rates').find('tbody');
                $tbody.append( code );
            }

            function display_rates(select_position) {
                if(select_position === 'size') {

                    jQuery('#woocommerce_easypack_parcel_machines_weekend_rates').closest('tr').hide();
                    jQuery('#woocommerce_easypack_parcel_machines_weekend_rates').hide();
                    jQuery('.easypack_gabaryt_a').closest('tr').show();
                    jQuery('.easypack_gabaryt_b').closest('tr').show();
                    jQuery('.easypack_gabaryt_c').closest('tr').show();
                    jQuery('#easypack_dimensions_warning').parent('p').show();
                } else {
                    jQuery('#easypack_dimensions_warning').parent('p').hide();
                    jQuery('.easypack_gabaryt_a').closest('tr').hide();
                    jQuery('.easypack_gabaryt_b').closest('tr').hide();
                    jQuery('.easypack_gabaryt_c').closest('tr').hide();
                    jQuery('#woocommerce_easypack_parcel_machines_weekend_rates').show();
                    jQuery('#woocommerce_easypack_parcel_machines_weekend_rates').closest('tr').show();
                }
            }

            jQuery(document).ready(function() {

                let easypack_flat_rate = jQuery('.easypack_flat_rate');

                if( typeof easypack_flat_rate != 'undefined' && easypack_flat_rate !== null ) {
                    jQuery(easypack_flat_rate).change(function () {
                        let select_position = jQuery('#woocommerce_easypack_parcel_machines_weekend_based_on').val();

                        display_rates(select_position);
                    });
                }

                var $tbody = jQuery('.easypack_rates').find('tbody');
                var append_id = $tbody.find('tr').length;
                var size = $tbody.find('tr').length;
                if ( size == 0 ) {
                    append_id = append_id+1;
                    append_row(append_id);
                }
                jQuery('#insert_rate').click(function() {
                    append_id = append_id+1;
                    append_row(append_id);
                    jQuery('#rates_'+append_id+'_min').focus();
                    return false;
                });
                jQuery(document).on('click', '.delete_rate',  function() {
                    if (confirm('<?php esc_html_e( 'Are you sure?' , 'inpost-for-woocommerce' ); ?>')) {
                        jQuery(this).closest('tr').remove();
                    }
                    return false;
                });

                // show-hide gabaryt fields
                let select_position = jQuery('#woocommerce_easypack_parcel_machines_weekend_based_on').val();

                display_rates(select_position);

                jQuery('#woocommerce_easypack_parcel_machines_weekend_based_on').on('change', function () {
                    display_rates(jQuery(this).val());
                });
            });
        </script>
    </td>
</tr>



