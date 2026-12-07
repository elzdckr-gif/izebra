<?php
/**
 *
 * Zencard_Identity
 *
 * @package Zencart
 * @author  Łukasz Lewandowski <lukasz.metys.lewandowski@gmail.com>
 *
 */

final class Zencard_Identity
{
	const TYPE_EMAIL = 'EMAIL';
	const TYPE_PHONE = 'PHONE';

	/**
	 * User email or phone number
	 * @var string
	 */
	private $_user;

	/**
	 * Identity type
	 * @var string
	 */
	private $_type;

	/**
	 * Creates identity based on email address.
	 *
	 * @static
	 *
	 * @param string $email user email
	 * @return Zencard_Identity
	 */
	static public function createByEmail( $email )
	{
		return self::create( (string) $email, self::TYPE_EMAIL );
	}

	/**
	 * Creates identity based on phone number.
	 *
	 * @static
	 *
	 * @param string $phone user pnone number
	 * @return Zencard_Identity
	 */
	static public function createByPhone( $phone )
	{
		return self::create( (string) $phone, self::TYPE_PHONE );
	}

	/**
	 * Returns user email address or phone number.
	 *
	 * @return string user identity
	 */
	public function getUser()
	{
		return $this->_user;
	}

	/**
	 * Returns identity type.
	 *
	 * @return string identity type
	 */
	public function getType()
	{
		return $this->_type;
	}

	/**
	 * Returns identity attributes as array.
	 *
	 * @return array identity attributes
	 */
	public function toArray()
	{
		return array(
			'user' => $this->_user,
			'type' => $this->_type
		);
	}

	/**
	 * Constructor.
	 *
	 * @internal
	 * @access private
	 *
	 * @param srting $user user identity
	 * @param string $type identity type
	 */
	private function __construct( $user, $type )
	{
		$this->_user = $user;
		$this->_type = $type;
	}

	/**
	 * Creates Zencard_Identity instance
	 *
	 * @static
	 * @access private
	 *
	 * @param string $user user identity
	 * @param string $type identity type
	 * @return Zencard_Identity instance
	 */
	static private function create( $user, $type )
	{
		return new self( $user, $type );
	}
}