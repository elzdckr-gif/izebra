<?php
/**
 *
 * Zencard_Profile
 *
 * @package Zencard
 * @author  Łukasz Lewandowski <lukasz.metys.lewandowski@gmail.com>
 *
 */

require_once ZENCARD_PATH.'/Zencard/Identity/Exception.php';

final class Zencard_Profile
{
	const GENDER_FEMALE = 'FEMALE';
	const GENDER_MALE   = 'MALE';

    /**
     * Gender available values
     * @access protected
     * @static
     * @var array
     */
    static protected $_availableGenderValues = array(
        self::GENDER_MALE,
        self::GENDER_FEMALE
    );

    /**
     * Gender
     * @var string|null
     */
    private $_gender;

    /**
     * Email address
     * @var string|null
     */
	private $_email;

    /**
     * Phone number
     * @var string|null
     */
	private $_phone;

    /**
     * Year of birth
     * @var integer|null
     */
	private $_yearOfBirth;

    /**
     * Post code
     * @var string|null
     */
	private $_postCode;

    /**
     * City
     * @var string|null
     */
	private $_city;

    /**
     * Country
     * @var string|null
     */
	private $_country;

    /**
     * Creates Zencard_Identity instance.
     *
     * @param  array $options user data
     * @return Zencard_Identity instance
     *
     * @throws Zencard_Identity_Exception
     */
    static public function create( $options )
    {
        if ( !is_array($options))
            throw new Zencard_Identity_Exception('Attribute $options must be an array.');

        $gender = null;
        if ( isset( $options['gender'] ) ) {
            $gender = (string) $options['gender'];
        }

        $email = null;
        if ( isset( $options['email'] ) )
            $email = strtolower( (string) $options['email'] );

        $phone = null;
        if ( isset( $options['phone'] ) )
            $phone = (string) $options['phone'];

        $yearOfBirth = null;
        if ( isset( $options['yearOfBirth'] ) )
            $yearOfBirth = (int) $options['yearOfBirth'];

        $postCode = null;
        if ( isset( $options['postCode'] ) )
            $postCode = (string) $options['postCode'];

        $city = null;
        if ( isset( $options['city'] ) )
            $city = (string) $options['city'];

        $country = null;
        if ( isset( $options['country'] ) )
            $country = strtolower( (string) $options['country'] );

        // XXX: unset 0-length string values

        return new self( $gender, $email, $phone, $yearOfBirth, $postCode, $city, $country );
    }

    /**
     * Returns gender.
     *
     * @return string|null
     */
    public function getGender()
    {
        return $this->_gender;
    }

    /**
     * Returns email address.
     *
     * @return string|null
     */
    public function getEmail()
    {
        return $this->_email;
    }

    /**
     * Returns phone number.
     *
     * @return string|null
     */
    public function getPhone()
    {
        return $this->_phone;
    }

    /**
     * Returns year of birth.
     *
     * @return integer|null
     */
    public function getYearOfBirth()
    {
        return $this->_yearOfBirth;
    }

    /**
     * Returns post code.
     *
     * @return string|null
     */
    public function getPostCode()
    {
        return $this->_postCode;
    }

    /**
     * Returns country.
     *
     * @return string|null
     */
    public function getCountry()
    {
        return $this->_country;
    }

    /**
     * Validates profile data.
     *
     * @return boolean
     *
     * @throws Zencard_Identity_Exception
     */
    public function validate()
    {
        if ( empty($this->_email) && empty($this->_phone) )
            throw new Zencard_Identity_Exception('At least one of: email and phone number, cannot be empty.');

        if ( isset($this->_gender) ) {
            if ( !in_array( $this->_gender, self::$_availableGenderValues ) )
                throw new Zencard_Identity_Exception('Invalid gender value.');
        }

        if ( isset($this->_yearOfBirth) ) {
            if ( $this->_yearOfBirth < 1900 || $this->_yearOfBirth > (int) date('Y') )
                throw new Zencard_Identity_Exception('Invalid year of birth value.');
        }

        if ( isset($this->_country) ) {
            if ( !preg_match( '/^[a-z]{2}$/', $this->_country ) )
                throw new Zencard_Identity_Exception('Invalid country value.');
        }
    }

    /**
     * Returns profile as JSON string.
     *
     * @return string
     */
    public function __toString()
    {
        $data = array();

        foreach ( array( 'gender', 'email', 'phone', 'yearOfBirth', 'postCode', 'country' ) as $key ) {

            $attribute = '_' . $key;

            $value = $this->$attribute;

            if ( isset($value) )
                $data[$key] = $value;
        }

    	return json_encode($data);
    }

    /**
     * Constructor.
     *
     * @internal
     * @access private
     * 
     * @param   string|null $gender      gender
     * @param   string|null $email       email address
     * @param   string|null $prone       phone number
     * @param  integer|null $yearOfBirth year of birth
     * @param   string|null $postCode    post code
     * @param   string|null $city        city
     * @param   string|null $country     country
     *
     * @throws Zencard_Identity_Exception
     */
    private function __construct( $gender, $email, $phone, $yearOfBirth, $postCode, $city, $country )
    {
        $this->_gender      = $gender;
        $this->_email       = $email;
        $this->_phone       = $phone;
        $this->_yearOfBirth = $yearOfBirth;
        $this->_postCode    = $postCode;
        $this->_city        = $city;
        $this->_country     = $country;

        $this->validate();
    }
}