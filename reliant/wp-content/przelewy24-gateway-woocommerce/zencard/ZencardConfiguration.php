<?php
/**
 *
 * ZencardConfiguration
 *
 * @package Zencard
 * @author  Łukasz Lewandowski <lukasz.metys.lewandowski@gmail.com>
 *
 */

defined('ZENCARD_PATH')
    or define( 'ZENCARD_PATH', dirname(__FILE__) );

require_once ZENCARD_PATH.'/Zencard/Profile/Encoder.php';

final class ZencardConfiguration
{
    /**
     * Profile encoder
     * @var Zencard_Profile_Encoder
     */
	private $_profileEncoder;

    /**
     * ZenCard API url
     * @var string
     */
	private $_apiUrl = 'https://b2b.zencard.pl/api';

    /**
     * ZenCard API user name
     * @var string
     */
	private $_apiUser;

    /**
     * ZenCard API password
     * @var string
     */
	private $_apiPassword;

    /**
     * Creates ZencardConfiguration instance.
     *
     * @static
     *
     * @param  string $publicKey   ZenCard API public key
     * @param  string $merchantKey merchant key
     * @param  string $apiUser     ZenCard API user name
     * @param  string $apiPassword ZenCard API password
     * @return ZencardConfiguration instance
     */
	public static function create( $publicKey, $merchantKey, $apiUser, $apiPassword ) {

		$profileEncoder = Zencard_Profile_Encoder::create( $publicKey, $merchantKey );

        return new self( $profileEncoder, $apiUser, $apiPassword );
    }

    /**
     * Creates ZencardConfiguration instance from array.
     *
     * @static
     *
     * @param  array $configuration configuration
     * @return ZencardConfiguration instance
     */
    public static function createFromArray( array $configuration )
    {
        $publicKey = isset( $configuration['publicKey'] )
            ? (string) $configuration['publicKey'] : '';

        $merchantKey = isset( $configuration['merchantKey'] )
            ? (string) $configuration['merchantKey'] : '';

        $apiUser = isset( $configuration['apiUser'] )
            ? (string) $configuration['apiUser'] : '';

        $apiPassword = isset( $configuration['apiPassword'] )
            ? (string) $configuration['apiPassword'] : '';

        return self::create( $publicKey, $merchantKey, $apiUser, $apiPassword );
    }

    /**
     * Sets ZenCard API url.
     *
     * @param  string $apiUrl api url
     * @return ZencardConfiguration
     */
    public function withApiUrl( $apiUrl )
    {
        $apiUrl = rtrim( (string) $apiUrl, '/' );

        $this->_apiUrl = $apiUrl;

        return $this;
    }

    /**
     * Returns Zencard_Profile_Encoder instance
     *
     * @return Zencard_Profile_Encoder
     */
    public function getProfileEncoder()
    {
    	return $this->_profileEncoder;
    }

    /**
     * Returns ZenCard API url.
     *
     * @return string api url
     */
    public function getApiUrl()
    {
    	return $this->_apiUrl;
    }

    /**
     * Returns ZenCard API user name.
     *
     * @return string api user name
     */
    public function getApiUser()
    {
    	return $this->_apiUser;
    }

    /**
     * Returns ZenCard API password.
     *
     * @return string api password
     */
    public function getApiPassword()
    {
    	return $this->_apiPassword;
    }

    /**
     * Costructor.
     *
     * @internal
     * @access private
     *
     * @param  Zencard_Profile_Encoder $profileEmcoder profile encoder
     * @param  string                  $apiUser        ZenCard API user name
     * @param  string                  $apiPassword    ZenCard API password
     */
    private function __construct( Zencard_Profile_Encoder $profileEncoder, $apiUser, $apiPassword )
    {
		$this->_profileEncoder = $profileEncoder;
    	$this->_apiUser        = $apiUser;
    	$this->_apiPassword    = $apiPassword;
    }
}