<?php

class Przelewy24Generator
{
    const INSTALMENT_303 = 303;
    /**
     * @var WC_Gateway_Przelewy24
     */
    private $gateway;

    /**
     * Przelewy24Generator constructor.
     *
     * @param WC_Gateway_Przelewy24 $gateway The class that provide configuration.
     */
    public function __construct(WC_Gateway_Przelewy24 $gateway) {
        $this->gateway = $gateway;
    }

    /**
     * Generate przelewy24 button link
     *
     * @param WC_Order $order
     * @param string|null $transaction_id
     * @return array|false
     * @throws Exception
     */
    public function generate_fields_array($order, $transaction_id = null)
    {
        if (!$order) return false;

        global $locale;

        $localization = !empty($locale) ? explode("_", $locale) : 'pl';

        /* We need raw order id integer to generate transaction and get metadata. */
        $order_id = (int) $order->get_id();

        if (is_null($transaction_id)) {
            $transaction_id = P24_Order_Generator_Support::generate_transaction($order);
        }

        $config = $this->gateway->load_settings_from_db_formatted( $order->get_currency() );
        $config->access_mode_to_strict();

        $desc = P24_Order_Generator_Support::get_description($config->is_p24_operation_mode( 'sandbox' ), $order);

        $status_page = add_query_arg(array('wc-api' => 'WC_Gateway_Przelewy24'), home_url('/'));

        /*Form send to przelewy24*/

        $amount = $order->get_total() * 100;
        $amount = number_format($amount, 0, "", "");

        $currency = strtoupper($order->get_currency());
        $przelewy24_arg = array(
            'p24_session_id' => addslashes($transaction_id),
            'p24_merchant_id' => (int) $config->get_merchant_id(),
            'p24_pos_id' => (int) $config->get_shop_id(),
            'p24_email' => filter_var($order->get_billing_email(), FILTER_SANITIZE_EMAIL),
            'p24_amount' => (int)$amount,
            'p24_currency' => htmlspecialchars($currency),
            'p24_description' => addslashes($desc),
            'p24_language' => htmlspecialchars($localization[0]),
            'p24_client' => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
            'p24_address' => $order->get_billing_address_1(),
            'p24_city' => $order->get_billing_city(),
            'p24_zip' => $order->get_billing_postcode(),
            'p24_country' => $order->get_billing_country(),
            'p24_encoding' => 'UTF-8',
            'p24_url_status' => filter_var($status_page, FILTER_SANITIZE_URL),
            'p24_url_return' => filter_var(WC_Gateway_Przelewy24::getReturnUrlStatic($order), FILTER_SANITIZE_URL),
            'p24_api_version' => P24_VERSION,
            'p24_ecommerce' => 'woocommerce_' . WOOCOMMERCE_VERSION,
            'p24_ecommerce2' => '1.0.27',
            'p24_method' => (int)$order->get_meta('p24_method'),
            'p24_shipping' => number_format($order->get_shipping_total() * 100, 0, '', ''),
            'p24_wait_for_result' => (int) $config->get_p24_wait_for_result(),
            'p24_provided_blik_code' => $order->get_meta(P24_Extra_Gateway::BLIK_CODE_META_KEY),
            'p24_channel' => '',
        );

        if ($this->activateChannel2ki($przelewy24_arg)) {
            $przelewy24_arg['p24_channel'] = 2048;
        }

        $productsInfo = array();
        foreach ($order->get_items() as $product) {
            $productsInfo[] = array(
                'name' => htmlspecialchars($product['name']),
                'description' => strip_tags(get_post($product['product_id'])->post_content),
                'quantity' => (int)$product['qty'],
                'price' => round(($product['subtotal'] + $product['subtotal_tax']) * 100),
                'number' => (int)$product['product_id'],
            );
        }

        $shipping = number_format($order->get_shipping_total() * 100, 0, '', '');
        $translations = array(
            'virtual_product_name' => __('Dodatkowe kwoty [VAT, rabaty]', 'przelewy24'),
            'cart_as_product' => __('Twoje zamówienie', 'przelewy24'),
        );
        $p24Product = new Przelewy24Product($translations);
        $p24ProductItems = $p24Product->prepareCartItems($amount, $productsInfo, $shipping);
        $przelewy24_arg = array_merge($przelewy24_arg, $p24ProductItems);

        Przelewy24Class::checkMandatoryFieldsForAction($przelewy24_arg);

        return $przelewy24_arg;
    }

    /**
     * Generate payload for REST transaction.
     *
     * @param WC_Order $order
     * @param null|string $transaction_id
     * @param null|int $method
     * @return array
     * @throws Exception
     */
    public function generate_payload_for_rest( $order, $transaction_id = null, $method = null, $regulations_accept = false ) {
        $args = $this->generate_fields_array( $order, $transaction_id );
        $status_page = add_query_arg(array('wc-api' => 'WC_Gateway_Przelewy24', 'status' => 'REST'), home_url('/'));

        if ($method) {
            $usedMethod = $method;
        } elseif ($args['p24_method']) {
            $usedMethod = $args['p24_method'];
        } else {
            $usedMethod = null;
        }

        $ret = array(
            "merchantId" => (int)$args['p24_merchant_id'],
            "posId" => (int)$args['p24_pos_id'],
            "sessionId" => (string)$args["p24_session_id"],
            "amount" => (int)$args["p24_amount"],
            "currency" => (string)$args["p24_currency"],
            "description" => (string)$args["p24_description"],
            "email" => (string)$args["p24_email"],
            "client" => (string)$args["p24_client"],
            "address" => (string)$args["p24_address"],
            "zip" => (string)$args["p24_zip"],
            "city" => (string)$args["p24_city"],
            "country" => (string)$args["p24_country"],
            "language" => (string)$args["p24_language"],
            "urlReturn" => (string)$args["p24_url_return"],
            "urlStatus" => (string)filter_var($status_page, FILTER_SANITIZE_URL),
            'waitForResult' => (bool)$args['p24_wait_for_result'],
            'regulationAccept' => $regulations_accept,
            "shipping" => (int)$args["p24_shipping"],
            "encoding" => (string)$args["p24_encoding"],
            "method" => (int)$usedMethod,
        );

        $config = $this->gateway->load_settings_from_db_formatted( $order->get_currency() );
        $strict_config = clone $config;
        $strict_config->access_mode_to_strict();

        if ($strict_config->get_pass_cart()) {
            $ret['cart'] = $this->extract_products_for_rest($args);
        }

        return $ret;
    }

    /**
     * Extract products for REST.
     *
     * @param array $input Array with input data.
     * @return array
     */
    private function extract_products_for_rest($input)
    {
        $ret = [];
        for ($i = 1; isset($input['p24_name_' . $i]); $i++) {
            $ret[] = [
                'sellerId' => (string)$input['p24_merchant_id'],
                'sellerCategory' => 'common',
                'name' => (string)$input['p24_name_' . $i],
                'description' => (string)$input['p24_description_' . $i],
                'quantity' => (int)$input['p24_quantity_' . $i],
                'price' => (int)$input['p24_price_' . $i],
                'number' => (string)$input['p24_number_' . $i],
            ];
        }

        return $ret;
    }

    /**
     * @param WC_Order $order
     * @param bool $autoSubmit
     * @param bool $makeRecurringForm
     * @return string
     * @throws Exception
     */
    public function generate_przelewy24_form($order, $autoSubmit = true, $makeRecurringForm = false)
    {
        $przelewy24_arg = $this->generate_fields_array($order);
        $config = $this->gateway->load_settings_from_db_formatted( $order->get_currency() );
        $strict_config = clone $config;
        $strict_config->access_mode_to_strict();

        $blik_code = '';
        if ($strict_config->get_p24_payinshop()) {
            $blik_code .= '<input type="hidden" name="p24_url_return" value="' . $przelewy24_arg['p24_url_return'] . '" />'."\n";
        }
        if ((int)$przelewy24_arg['p24_method'] === (int)P24_Extra_Gateway::BLIK_METHOD && $przelewy24_arg['p24_provided_blik_code']) {
            $blik_code .= '<input type="hidden" name="p24_provided_blik_code" value="' . $przelewy24_arg['p24_provided_blik_code'] . '" />'."\n";
        }

        $accept_in_shop = '';
        if ( $config->get_p24_acceptinshop() === 'yes' && $config->get_p24_show_methods_confirmation() === 'yes' ) {
            $accept_in_shop = '<p><label><input type="checkbox" required="required" name="p24_regulation_accept" value="1" />' .
                __('Tak, przeczytałem i akceptuję', 'przelewy24') .
                ' <a href="http://www.przelewy24.pl/regulamin.htm" target="_blank">' .
                __('regulamin Przelewy24', 'przelewy24') .
                '</a>.</label></p>';
        }

        if ($autoSubmit) {
            $redirectMessage = '<div id="p24-dynamic-whole-background"><div class="content">' . "\n" .
                __('Dziękujemy za złożenie zamówienia. Za chwilę nastąpi przekierowanie na stronę przelewy24.pl', 'przelewy24') . "\n" .
                '</div></div>';
            $buttonStyle = 'visibility: hidden;';
        } else {
            $redirectMessage = '';
            $buttonStyle = '';
        }

        $hasher = new P24_Hasher( $strict_config );
        $hashed_order_id = $hasher->hash( $order->get_id() );

        $return = '<div id="payment" style="background: none"> ' .
            '<form action="" method="post" id="przelewy_payment_form"'.
            ($autoSubmit ? '' : ' onSubmit="return p24_processPayment()" ') .
            '><input type="hidden" name="order_id" value="'.((int) $order->get_id()).'"> ' .
            "<input type=\"hidden\" name=\"p24_hashed_order_id\" value=\"{$hashed_order_id}\" />".
            "<input type=\"hidden\" name=\"p24_session_id\" value=\"{$przelewy24_arg['p24_session_id']}\" />".
            "<input type=\"hidden\" name=\"p24_method\" value=\"{$przelewy24_arg['p24_method']}\" />".
            "<input type=\"hidden\" name=\"p24_api_url\" value=\"".get_rest_url(null,'/przelewy24/v1/create-payment')."\" />".
            $blik_code .
            $accept_in_shop .
            '<input type="submit" class="button alt" id="place_order" value="' . __('Potwierdzam zamówienie', 'przelewy24') . '" style="' . $buttonStyle . '" /> ' .
            '<p style="text-align:right; float:right; width:100%; font-size:12px;">' . __('Złożenie zamówienia wiąże się z obowiązkiem zapłaty', 'przelewy24') . '</p>' .
            '<a class="button cancel" href="' . $order->get_cancel_order_url() . '">' . __('Anuluj zamówienie', 'przelewy24') . '</a>' .
            $redirectMessage .
            '</form>' .
            '</div>' .
            '';
        if (!!$makeRecurringForm) {
            $return .= <<<FORMRECURING
                        <form method="post" id="przelewy24FormRecuring" name="przelewy24FormRecuring" accept-charset="utf-8">
                            <input type="hidden" name="p24_session_id" value="{$przelewy24_arg['p24_session_id']}" />
                            <input type="hidden" name="p24_regulation_accept" />
                            <input type="hidden" name="p24_cc" />
                        </form>
FORMRECURING;
        }

        return $return;
    }

    /**
     * Check if activate channel 2024.
     *
     * @param array $przelewy24_arg
     *
     * @return bool
     */
    private function activateChannel2ki(array $przelewy24_arg)
    {
        $hasInstalmentSelected = self::INSTALMENT_303 === $przelewy24_arg['p24_method'];
        /* The p24_amount is PLN * 100. */
        $isAmount = (int)$przelewy24_arg['p24_amount'] <= (100 * 50000) && (int)$przelewy24_arg['p24_amount'] >= (100 * 100);
        $isCurrency = $przelewy24_arg['p24_currency'] == "PLN";

        return $isCurrency && $isAmount && $hasInstalmentSelected;
    }
}
