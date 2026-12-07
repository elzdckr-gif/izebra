<?php
/**
 *
 * Zencard
 *
 * Main class for integration with ZenCard service.
 *
 * @package Zencard
 * @author  Łukasz Lewandowski <lukasz.metys.lewandowski@gmail.com>
 *
 */

defined('ZENCARD_PATH')
    or define( 'ZENCARD_PATH', dirname(__FILE__) );

require_once ZENCARD_PATH.'/ZencardConfiguration.php';
require_once ZENCARD_PATH.'/Zencard/Identity.php';
require_once ZENCARD_PATH.'/Zencard/Profile.php';
require_once ZENCARD_PATH.'/Zencard/Transaction.php';
require_once ZENCARD_PATH.'/Zencard/CurlWrapper.php';
require_once ZENCARD_PATH.'/Zencard/Util.php';
require_once ZENCARD_PATH.'/Zencard/Exception.php';

final class Zencard
{
    // name of the cookie with profile information
    const PROFILE_COOKIE = 'zenU';

    /**
     * configuration
     * @var ZencardConfiguration
     */
	private $_configuration;

    /**
     * Private constructor.
     *
     * @internal
     * @access private
     *
     * @param ZencardConfiguration $configuration configuration
     */
	private function __construct( ZencardConfiguration $configuration )
    {
        $this->_configuration = $configuration;
    }

    /**
     * Creates new Zencard instance.
     *
     * @param  ZencardConfiguration|array $configuration configuration
     * @return Zencard instance
     * @throws Zencard_Exception
     */
	static public function create( $configuration )
	{
        if ( is_array($configuration) )
            $configuration = ZencardConfiguration::createFromArray($configuration);

        if ( !( $configuration instanceof ZencardConfiguration ) )
            throw new Zencard_Exception('Attribute $configuration must be an array or ZencardConfiguration instance.');

		return new self($configuration);
    }

    /**
     * Notify about user log in event.
     *
     * This method should be called once, right after user is recognized by the shop.
     *
     * @param  Zend_Profile|array $profile user profile
     * @throws Zencard_Exception
     */
    public function login( $profile )
    {
        if ( is_array($profile) )
            $profile = Zencard_Profile::create($profile);

        if ( !( $profile instanceof Zencard_Profile ) )
            throw new Zencard_Exception('Attribute $profile must be an array or Zencard_Profile instance.');            

    	$profileEncoder = $this->_configuration->getProfileEncoder();
        $encodedProfile = $profileEncoder->encode($profile);
		setcookie( self::PROFILE_COOKIE, $encodedProfile, 0, '/' );
    }

    /**
     * Notify about user log out.
     */
    public function logout()
    {
        setcookie( self::PROFILE_COOKIE, '', time()-7200, '/' );
    }

    /**
     * Validates current transaction and discount amount.
     *
     * This method should be called always when user is ready to place an order, in the last
     * possible moment before user confirms the order and shop accept it for execution.
     * When the returned transaction object points to invalid transaction shop must reject
     * the transaction.
     * The possible reason for rejection can be attempt to fake the discount amount or error
     * on the ZenCard side. Suggested response is to notify user about the problem and ask him
     * about continuation without discount or later attempt. Regardless of this the shop should
     * log information about the problem with the current date and information about user browser. 
     *
     * @param  Zencard_Identity $identity user identity
     * @param  integer          $amount amount
     * @param  integer|null     $amountWithDiscount amount with discount; default null
     * @return Zencard_Transaction instance
     *
     * @throws CurlWrapperException
     * @throws CurlWrapperCurlException
     */
    public function verify( Zencard_Identity $identity, $amount, $amountWithDiscount = null )
    {
        if ( null === $amountWithDiscount ) {
            $amountWithDiscount = Zencard_Util::getAmountWithDiscount($amount);
        }

        $transaction = $this->_createTransactionWithoutDiscount( $identity, $amount, $amountWithDiscount );

        if ( $transaction )
            return $transaction;

        $url = sprintf( '%s/transaction/verify?ip=%s',
            $this->_configuration->getApiUrl(),
            Zencard_Util::getRemoteIp()
        );

        $zcode = Zencard_Util::getZcode();

        $body = $this->_createRequestBody( $identity, $amount, $amountWithDiscount, $zcode );

        $curlWrapper = $this->_getCurlWrapper();

        $response = $curlWrapper->rawPut( $url, $body );

        $transferInfo = $curlWrapper->getTransferInfo();

        if ( 200 == $transferInfo['http_code'] )
            return Zencard_Transaction::createVerified( $identity, $zcode, $amount, $amountWithDiscount );

        return Zencard_Transaction::createVerifiedIllegal( $identity, $amount, $amountWithDiscount );
    }

    /**
     * Validates current transaction amount and discount amount.
     * 
     * This is alternative variant of Zencard::verify, but takes email address
     * instead of Zencard_Identity.
     *
     * @param  string       $email user email address
     * @param  integer      $amount amount
     * @param  integer|null $amount amount with discount
     * @return Zencard_Transaction instance
     *
     * @throws CurlWrapperException
     * @throws CurlWrapperCurlException
     */
    public function verifyByEmail( $email, $amount, $amountWithDiscount = null )
    {
        return $this->verify(
            Zencard_Identity::createByEmail($email),
            $amount,
            $amountWithDiscount
        );
    }

    /**
     * Validates current transaction amount and discount amount.
     * 
     * This is alternative variant of Zencard::verify, but takes phone number
     * instead of Zencard_Identity.
     *
     * @param  string       $phone user phone number
     * @param  integer      $amount amount
     * @param  integer|null $amount amount with discount
     * @return Zencard_Transaction instance
     *
     * @throws CurlWrapperException
     * @throws CurlWrapperCurlException
     */
    public function verifyByPhone( $email, $amount, $amountWithDiscount = null )
    {
        return $this->verify(
            Zencard_Identity::createByPhone($email),
            $amount,
            $amountWithDiscount
        );
    }

    /**
     * Sends current transaction to ZenCard.
     * 
     * @param  Zencard_Transaction $transaction current transaction
     * @return Zencard_Transaction instance
     *
     * @throws CurlWrapperException
     * @throws CurlWrapperCurlException
     */
    public function confirm( Zencard_Transaction $transaction )
    {
        return $this->_confirm(
            $transaction->getUserIdentity(),
            $transaction->getAmount(),
            $transaction->getAmountWithDiscount()
        );
    }

    /**
     * Sends current transaction to ZenCard.
     *
     * @param  string       $email  email address
     * @param  integer      $amount amount
     * @param  integer|null $amount amount with discount
     * @return Zencard_Transaction instance
     *
     * @throws CurlWrapperException
     * @throws CurlWrapperCurlException
     */
    public function confirmUnsafe( Zencard_Identity $identity, $amount, $amountWithDiscount = null )
    {
        return $this->_confirm(
            $identity,
            $amount,
            $amountWithDiscount
        );
    }

    /**
     * Sends current transaction to ZenCard.
     * 
     * @internal
     * @access private
     *
     * @param  Zencard_Identity $identity user identity
     * @param  integer          $amount amount
     * @param  integer|null     $amountWithDiscount amount with discount
     * @return Zencard_Transaction instance
     *
     * @throws CurlWrapperException
     * @throws CurlWrapperCurlException
     */
    private function _confirm( Zencard_Identity $identity, $amount, $amountWithDiscount = null )
    {
        if ( null === $amountWithDiscount )
            $amountWithDiscount = Zencard_Util::getAmountWithDiscount($amount);

        $url = sprintf( '%s/transaction/confirm?ip=%s',
            $this->_configuration->getApiUrl(),
            Zencard_Util::getRemoteIp()
        );

        $zcode = Zencard_Util::getZcode();

        $body = $this->_createRequestBody( $identity, $amount, $amountWithDiscount, $zcode );

        $curlWrapper = $this->_getCurlWrapper();

        $response = $curlWrapper->rawPut( $url, $body );

        $transferInfo = $curlWrapper->getTransferInfo();

        if ( 200 == $transferInfo['http_code'] ) {
            return Zencard_Transaction::createConfirmed(
                $identity,
                $zcode,
                $amount,
                $amountWithDiscount,
                json_decode($response)
            );
        }

        return Zencard_Transaction::createNotConfirmed(
            $identity,
            $zcode,
            $amount,
            $amountWithDiscount
        );
    }

    /**
     * Creates Zencard_CurlWrapper
     *
     * @return Zencard_CurlWrapper
     */
    private function _getCurlWrapper()
    {
        $curlWrapper = new Zencard_CurlWrapper();

        $curlWrapper->setAuthType();

        $curlWrapper->setAuthCredentials(
            $this->_configuration->getApiUser(),
            $this->_configuration->getApiPassword()
        );

        return $curlWrapper;
    }

    /**
     * Creates vefirication/confirmation request body.
     *
     * @internal
     * @access private
     *
     * @param  Zencard_Identity $identity user identity
     * @param  integer          $amount amount
     * @param  integer          $amountWithDiscount amount with discount
     * @param  null|string      $zcode Zencard code
     * @return JSON string
     */
    private function _createRequestBody( Zencard_Identity $identity, $amount, $amountWithDiscount, $zcode )
    {
        return json_encode(array(
            'identity'           => $identity->toArray(),
            'amount'             => $amount,
            'amountWithDiscount' => $amountWithDiscount,
            'zCode'              => $zcode,
            'extraInfo'          => Zencard_Util::getExtraInfo(),
            'traceInfo'          => Zencard_Util::getTraceInfo()
        ));
    }

    /**
     * If it is possible verifies trnaction locally, without asking ZenCard API.
     *
     * @internal
     * @access private
     *
     * @param  Zencard_Identity $identity user identity
     * @param  integer          $amount
     * @param  integer          $amountWithDiscount
     *
     * @return Zencard_Transaction instance, or null
     */
    private function _createTransactionWithoutDiscount( Zencard_Identity $identity, $amount, $amountWithDiscount )
    {
        $zCode = Zencard_Util::getZcode();

        if ( $zCode )
            return null;

        if ( $amount == $amountWithDiscount )
            return Zencard_Transaction::createVerifiedEmpty( $identity, $amount );

        return Zencard_Transaction::createVerifiedIllegal( $identity, $amount, $amountWithDiscount );
    }
}
