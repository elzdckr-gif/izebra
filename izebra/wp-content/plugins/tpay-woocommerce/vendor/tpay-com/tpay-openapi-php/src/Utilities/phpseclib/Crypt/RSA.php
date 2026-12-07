<?php

namespace Tpay\OpenApi\Utilities\phpseclib\Crypt;

use RuntimeException;

if (class_exists('Tpay\Vendor\phpseclib3\Crypt\RSA')) {
    abstract class RSA extends \Tpay\Vendor\phpseclib3\Crypt\RSA {}
} elseif (class_exists('Tpay\Vendor\phpseclib\Crypt\RSA')) {
    class RSA extends \Tpay\Vendor\phpseclib\Crypt\RSA {}
} else {
    throw new RuntimeException('Cannot find supported phpseclib/phpseclib library');
}
