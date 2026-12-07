<?php
/**
 *
 * Zencard_Discount
 *
 * @package Zencard
 * @author  Łukasz Lewandowski <lukasz.metys.lewandowski@gmail.com>
 *
 */

// @see Zencard_Formatter
require_once ZENCARD_PATH.'/Zencard/Formatter.php';

final class Zencard_Discount
{
	const UNIT_MONETARY = 'MONETARY';
	const UNIT_PERCENT  = 'PERCENT';

	/**
	 * Discount value
	 * @var integer
	 */
	private $_value;

	/**
	 * Discount unit
	 * @var string
	 */
	private $_unit;

	/**
	 * Creates Zencard_Discount instance.
	 *
	 * @param  integer $amount transaction amount
	 * @param  integer $amountWithDiscount transaction amount with discount
	 * @return Zencard_Discount instance
	 */
	static public function create( $amount, $amountWithDiscount )
	{
		// TODO: check if attributes are integers
		$value = $amount - $amountWithDiscount;
		return new self( $value, self::UNIT_MONETARY );
	}

	/**
	 * Returns true if discount is distinct from 0.
	 *
	 * @return boolean
	 */
	public function hasDiscount()
	{
		return $this->_value != 0;
	}

	/**
	 * Returns discount unit.
	 *
	 * @return string
	 */
	public function getUnit()
	{
		return $this->_unit;
	}

	/**
	 * Returns discount value.
	 *
	 * @return string
	 */
	public function getValue()
	{
		return $this->_value;
	}

	/**
	 * Returns formatted value.
	 *
	 * @return string
	 */
	public function getValueString()
	{
		if ( $this->_unit == self::UNIT_MONETARY )
			return Zencard_Formatter::formatAmount( $this->_value );

		return $this->_value . '%';
	}

	/**
	 * Constructor.
	 *
	 * @internal
	 * @access private
	 *
	 * @param integer $value discount value
	 * @param string  $unit  discount unit
	 */
	private function __construct( $value, $unit )
	{
		$this->_value = $value;
		$this->_unit  = $unit;
	}
}