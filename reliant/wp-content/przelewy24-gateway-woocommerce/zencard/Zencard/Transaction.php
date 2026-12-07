<?php
/**
 *
 * Zencard_Transaction
 *
 * @package Zencard
 * @author  Łukasz Lewandowski <lukasz.metys.lewandowski@gmail.com>
 *
 */

require_once ZENCARD_PATH.'/Zencard/Discount.php';
require_once ZENCARD_PATH.'/Zencard/Formatter.php';

final class Zencard_Transaction
{
	/**
	 * User identity.
	 * @var Zencard_Identity
	 */
	private $_identity;

	/**
	 * Informs about status of transaction verification.
	 * @var boolean
	 */
	private $_verified;

	/**
	 * Informs about status of transaction confirmation.
	 * @var boolean
	 */
	private $_confirmed;

	/**
	 * ZenCard discount.
	 * @var Zencard_Discount|null
	 */
	private $_discount;

	/**
	 * Information about ZenCard coupon existence.
	 * @var boolean
	 */
	private $_zencard;

	/**
	 * Coupon information.
	 * @var StdClass|null
	 */
	private $_info;

	/**
	 * Transaction amount.
	 * @var integer
	 */
	private $_amount;

	/**
	 * Transaction amount with discount.
	 * @var integer
	 */
	private $_amountWithDiscount;

	/**
	 * Creates verified transaction.
	 *
	 * @param  Zencard_Identity $identity user identity
	 * @param  string           $zCode
	 * @param  integer          $amount
	 * @param  integer          $amountWithDiscount
	 *
	 * @return Zencard_Transaction instance
	 */
	static public function createVerified( Zencard_Identity $identity, $zCode, $amount, $amountWithDiscount )
	{
		return new self(
			$identity,
			true,
			false,
			Zencard_Discount::create( $amount, $amountWithDiscount ),
			(bool) $zCode,
			null,
			$amount,
			$amountWithDiscount
		);
	}

	/**
	 * Creates confirmed transaction.
	 *
	 * @param  Zencard_Identity $identity user identity
	 * @param  string           $zCode
	 * @param  integer          $amount
	 * @param  integer          $amountWithDiscount
	 * @param  string           $info
	 *
	 * @return Zencard_Transaction instance
	 */
	static public function createConfirmed( Zencard_Identity $identity, $zCode, $amount, $amountWithDiscount, $info )
	{
		return new self(
			$identity,
			true,
			true,
			Zencard_Discount::create( $amount, $amountWithDiscount ),
			(bool) $zCode,
			$info,
			$amount,
			$amountWithDiscount
		);
	}

	/**
	 * Creates not-confirmed transaction.
	 *
	 * @param  Zencard_Identity $identity user identity
	 * @param  string           $zCode
	 * @param  integer          $amount
	 * @param  integer          $amountWithDiscount
	 *
	 * @return Zencard_Transaction instance
	 */
	static public function createNotConfirmed( Zencard_Identity $identity, $zCode, $amount, $amountWithDiscount )
	{
		return new self(
			$identity,
			true,
			false,
			Zencard_Discount::create( $amount, $amountWithDiscount ),
			(bool) $zCode,
			null,
			$amount,
			$amountWithDiscount
		);
	}

	/**
	 * Creates verified - empty transaction.
	 *
	 * @param  Zencard_Identity $identity user identity
	 * @param  integer          $amount
	 *
	 * @return Zencard_Transaction instance
	 */
	static public function createVerifiedEmpty( Zencard_Identity $identity, $amount )
	{
		return new self(
			$identity,
			true,
			false,
			null,
			false,
			null,
			$amount,
			$amount
		);
	}

	/**
	 * Creates verified - illegal transaction.
	 *
	 * @param  Zencard_Identity $identity user identity
	 * @param  integer          $amount
	 * @param  integer          $amountWithDiscount
	 *
	 * @return Zencard_Transaction instance
	 */
	static public function createVerifiedIllegal( Zencard_Identity $identity, $amount, $amountWithDiscount )
	{
		return new self(
			$identity,
			false,
			false,
			null,
			false,
			null,
			$amount,
			$amountWithDiscount
		);
	}

	/**
	 * Returns user identity.
	 *
	 * @return Zencard_Identity
	 */
	public function getUserIdentity()
	{
		return $this->_identity;
	}

	/**
	 * Returns information about status of the transaction verification by the ZenCard side.
	 *
	 * @return boolean
	 */
	public function isVerified()
	{
		return $this->_verified;
	}

	/**
	 * Returns information about status of the transaction confirmation by the ZenCard side.
	 *
	 * @return boolean
	 */
	public function isConfirmed()
	{
		return $this->_confirmed;
	}

	/**
	 * Returns information about ZenCard discount existence.
	 *
	 * @return boolean
	 */
	public function hasDiscount()
	{
		return (bool) isset( $this->_discount );
	}

	/**
	 * Returns discount instance.
	 *
	 * @return Zencard_Disccount instance
	 */
	public function getDiscount()
	{
		return $this->_discount;
	}

	/**
	 * Return informaction about existence of ZenCard coupon in current transaction.
	 *
	 * @return boolean
	 */
	public function withZencard()
	{
		return $this->_zencard;
	}

	/**
	 * Returns transaction information.
	 *
	 * @return StdClass
	 */
	public function getInfo()
	{
		return $this->_info;
	}

	/**
	 * Returns transaction amount.
	 *
	 * @return integer amount
	 */
	public function getAmount()
	{
		return $this->_amount;
	}

	/**
	 * Returns formatted transaction amount.
	 *
	 * @return string amount
	 */
	public function getAmountString()
	{
		return Zencard_Formatter::formatAmount( $this->_amount );
	}

	/**
	 * Returns transaction amount with discount.
	 *
	 * @return integer amount with discount
	 */
	public function getAmountWithDiscount()
	{
		return $this->_amountWithDiscount;
	}

	/**
	 * Returns formatted transaction amount with discount.
	 *
	 * @return string amount with discount
	 */
	public function getAmountWithDiscountString()
	{
		return Zencard_Formatter::formatAmount( $this->_amountWithDiscount );
	}

	/**
	 * Constructor.
	 *
	 * @internal
	 * @access private
	 *
	 * @param  Zencard_Identity $identity           user identity
	 * @param  boolean          $verified           is transaction verified
	 * @param  boolean          $confirmed          is transaction confirmed
	 * @param  Zencard_Discount $discount           transaction discount
	 * @param  boolean          $zencard            is ZenCard code in use
	 * @param  StdClass|null    $info               coupon info
	 * @param  integer          $amount             transaction amount
	 * @param  integer          $amountWithDiscount transaction amount with discount
	 */
	private function __construct( Zencard_Identity $identity, $verified, $confirmed, Zencard_Discount $discount = null, $zencard, $info, $amount, $amountWithDiscount )
	{
		$this->_identity  = $identity;
		$this->_verified  = (bool) $verified;
		$this->_confirmed = (bool) $confirmed;
		$this->_zencard   = (bool) $zencard;

		$this->_discount = $discount;

		// TODO: validate $info value
		$this->_info = $info;

		$this->_amount             = (int) $amount;
		$this->_amountWithDiscount = (int) $amountWithDiscount;
	}
}