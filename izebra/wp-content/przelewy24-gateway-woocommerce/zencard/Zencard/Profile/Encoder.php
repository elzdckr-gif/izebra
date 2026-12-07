<?php
/**
 *
 * Zencard_Profile_Encoder
 *
 * @package Zencard
 * @author  Łukasz Lewandowski <lukasz.metys.lewandowski@gmail.com>
 *
 */

require_once ZENCARD_PATH.'/Zencard/Profile/Encoder/Exception.php';

class Zencard_Profile_Encoder
{
	/**
	 * ZenCard public key
	 * @var string
	 */
	private $_publicKey;

	/**
	 * Merchant key
	 * @var string
	 */
	private $_merchantKey;

	/**
	 * Creates Zencard_Profile_Encoder instance.
	 *
	 * @param  string $publicKey   ZenCard public key
	 * @param  string $merchantKey merchant key
	 * @return Zencard_Profile_Encoder instance
	 */
	public static function create( $publicKey, $merchantKey )
	{
		return new self( $publicKey, $merchantKey );
	}

	/**
	 * Encodes user profile.
	 *
	 * @param  Zencard_Profile user profile
	 * @return string encoded profile
	 *
	 * @throws Zencard_Profile_Encoder_Exception
	 */
	public function encode( Zencard_Profile $profile )
	{
		if ( ! extension_loaded('openssl') ) {
			throw new Zencard_Profile_Encoder_Exception('Zencard_Profile_Encoder requires openssl');
		}

		// @see Zencard_Profile::__toString
		$message = (string) $profile;
		
		$s = sprintf( '%s:%s', $this->_merchantKey, $message );

		$symetricKey = openssl_random_pseudo_bytes(32);
		$iv          = openssl_random_pseudo_bytes( openssl_cipher_iv_length('AES-256-CBC') );

       	if ( ! openssl_public_encrypt(
       		$symetricKey,
       		$encryptedSymetricKey,
       		$this->_publicKey,
       		OPENSSL_PKCS1_OAEP_PADDING
       	)) {
			throw new Zencard_Profile_Encoder_Exception( openssl_error_string() );
		}

		$encryptedSymetricKey = base64_encode( $encryptedSymetricKey );

		$encryptedMessage = openssl_encrypt( $s, "AES-256-CBC", $symetricKey, 0, $iv );

		if ( ! $encryptedMessage ) {
			throw new Zencard_Profile_Encoder_Exception( openssl_error_string() );
		}

		$packet = sprintf( 'T2.%s.%s.%s',
			$encryptedSymetricKey,
			$encryptedMessage,
			base64_encode($iv)
		);

		return $packet;
	}

	/**
	 * Constructor.
	 *
	 * @internal
	 * @access private
	 *
	 * @param  string  $publicKey   ZenCard public key
	 * @param  string  $merchantKey merchant key
	 */
	private function __construct( $publicKey, $merchantKey )
	{
		$this->_publicKey   = $publicKey;
		$this->_merchantKey = $merchantKey;
	}
}