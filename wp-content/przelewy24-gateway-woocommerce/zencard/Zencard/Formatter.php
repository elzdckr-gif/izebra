<?php
/**
 *
 * Zencard_Formatter
 *
 * @package Zencard
 * @author  Łukasz Lewandowski <lukasz.metys.lewandowski@gmail.com>
 *
 */

require_once ZENCARD_PATH.'/ZencardConfiguration.php';

final class Zencard_Formatter
{
	const CURRENCY = 'PLN';

	/**
	 * Formats a number.
	 *
	 * @param  integer $amount transaction amount
	 * @return string amount
	 */
	static public function formatAmount( $amount )
	{
		$amount = (integer) $amount;

		return sprintf( '%s %s',
			number_format( ( $amount/100 ), 2, '.', ' ' ),
			self::CURRENCY
		);
	}

	/**
	 * Constructor.
	 *
	 * @internal
	 * @access private
	 */
	private function __construct()
	{

	}
}