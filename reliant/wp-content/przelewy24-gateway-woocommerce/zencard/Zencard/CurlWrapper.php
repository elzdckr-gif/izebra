<?php
/**
 *
 * Zencard_CurlWrapper
 *
 * @package Zencart
 * @author  Łukasz Lewandowski <lukasz.metys.lewandowski@gmail.com>
 *
 */

require_once ZENCARD_PATH.'/Zencard/vendor/CurlWrapper.php';

final class Zencard_CurlWrapper extends CurlWrapper
{
	const ZENCARD_API_VERSION = '1.0';

	/**
	 * setDefaultHeaders
	 * @see CurlWrapper::setDefaultHeaders()
	 */
	public function setDefaultHeaders()
	{
		parent::setDefaultheaders();

		$this->addHeader(array(
			'Zencard-Api-Version' => self::ZENCARD_API_VERSION,
			'Content-Type'        => 'application/json'
		));
	}

	/**
	 * setDefaultOptions
	 * @see CurlWrapper::setDefaultHeaders()
	 */
	public function setDefaultOptions()
	{
		parent::setDefaultOptions();

		/**
		 * TODO: perform real ssl verification with:
		 * - CURLOPT_SSL_VERIFYPEER => ...,
		 * - CURLOPT_SSL_VERIFYHOST => ...,
		 * - CURLOPT_CAINFO         => ...
		 **/
		$this->addOption(array(
			CURLOPT_SSL_VERIFYPEER => false,
			CURLOPT_SSL_VERIFYHOST => false
		));
	}

	/**
	 * setDefaults
	 * @see CurlWrapper::setDefaults
	 */
	public function setDefaults( $userAgent = null )
	{
		$userAgent = "Zencard PHP ".self::ZENCARD_API_VERSION;
		
		parent::setDefaults($userAgent);
	}
}