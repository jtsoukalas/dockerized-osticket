<?php
require_once INCLUDE_DIR . 'class.export.php';

class Auth2FABackend extends TwoFactorAuthenticationBackend {
    static $id = "auth.agent";
    static $name = "Authenticator";

    static $desc = /* @trans */ 'Verification codes are located in the Authenticator app of your choice on your phone';
    static $custom_issuer;

    var $secretKey;

    protected function getSetupOptions() {
        global $thisstaff;

        $auth2FA = new Auth2FABackend;
        $qrCodeURL = $auth2FA->getQRCode($thisstaff);
        if ($auth2FA->validateQRCode($thisstaff)) {
            return array(
                '' => new FreeTextField(array(
                    'configuration' => array(
                        'content' => sprintf(
                            '<input type="hidden" name="email" value="%s" />
                            <em>Use an Authenticator application on your phone to scan
                                the QR Code below. If you lose the QR Code
                                on the app, you will need to have your 2FA configurations reset by
                                a helpdesk Administrator.</em>
                            </br>
                            <tr>
                                <td>
                                <img src="%s" alt="QR Code" />
                                </td>
                            </tr>',
                            $thisstaff->getEmail(), $qrCodeURL),
                    )
                )),
            );
        }
    }

    protected function getInputOptions() {
        return array(
            'token' => new TextboxField(array(
                'id'=>1, 'label'=>__('Verification Code'), 'required'=>true, 'default'=>'',
                'validator'=>'number',
                'hint'=>__('Please enter the code from your Authenticator app'),
                'configuration'=>array(
                    'size'=>40, 'length'=>40,
                    'autocomplete' => 'one-time-code',
                    'inputmode' => 'numeric',
                    'pattern' => '[0-9]*',
                    'validator-error' => __('Invalid Code format'),
                    ),
            )),
        );
    }

    function validate($form, $user) {
        // Make sure form is valid and token exists
        if (!($form->isValid()
                    && ($clean=$form->getClean())
                    && $clean['token']))
            return false;

        if (!$this->validateLoginCode($clean['token']))
            return false;

        // upstream validation might throw an exception due to expired token
        // or too many attempts (timeout). It's the responsibility of the
        // caller to catch and handle such exceptions.
        $secretKey = $this->getSecretKey();
        if (!$this->_validate($secretKey))
            return false;

        // Validator doesn't do house cleaning - it's our responsibility
        $this->onValidate($user);

        return true;
    }

    function send($user) {
        global $cfg;

        // Get backend configuration for this user
        if (!$cfg || !($info = $user->get2FAConfig($this->getId())))
            return false;

        // get configuration
        $config = $info['config'];

        // Generate Secret Key
        if (!$this->secretKey)
            $this->secretKey = $this->getSecretKey($user);

        $this->store($this->secretKey);

        return true;
    }

    function store($secretKey) {
       global $thisstaff;

       $store =  &$_SESSION['_2fa'][$this->getId()];
       $store = ['otp' => $secretKey, 'time' => time(), 'strikes' => 0];

       if ($thisstaff) {
           $config = array('config' => array('key' => $secretKey, 'external2fa' => true));
           $_config = new Config('staff.'.$thisstaff->getId());
           $_config->set($this->getId(), JsonDataEncoder::encode($config));
           $thisstaff->_config = $_config->getInfo();
           $errors['err'] = '';
       }

       return $store;
    }

    function validateLoginCode($code) {
        $auth2FA = new \Sonata\GoogleAuthenticator\GoogleAuthenticator();
        $secretKey = $this->getSecretKey();

        return $auth2FA->checkCode($secretKey, $code);
    }

    function getSecretKey($staff=false) {
        if (!$staff) {
            $s = StaffAuthenticationBackend::getUser();
            $staff = Staff::lookup($s->getId());
        }

        if (!$token = ConfigItem::getConfigsByNamespace('staff.'.$staff->getId(), static::$id)) {
            $auth2FA = new \Sonata\GoogleAuthenticator\GoogleAuthenticator();
            $this->secretKey = $auth2FA->generateSecret();
            $this->store($this->secretKey);
        }

        $key = $token->value ?: $this->secretKey;
        if (strpos($key, 'config')) {
            $key = json_decode($key, true);
            $key = $key['config']['key'];
        }

        return $key;
    }

    /*
     * Returns the enrolment QR code as a data: URI rendered on this server.
     *
     * The QR code carries the TOTP secret, so it must never be built by an
     * external service (the bundled GoogleQrUrl sends it to api.qrserver.com).
     */
    function getQRCode($staff=false) {
        $staffEmail = $staff->getEmail();
        $secretKey = $this->getSecretKey($staff);
        $title = preg_replace('/[^A-Za-z0-9]/', '', self::$custom_issuer ?: __('osTicket'));

        $options = new \chillerlan\QRCode\QROptions(array(
            'outputType'   => \chillerlan\QRCode\Output\QROutputInterface::GDIMAGE_PNG,
            'eccLevel'     => \chillerlan\QRCode\Common\EccLevel::M,
            'scale'        => 5,
            'outputBase64' => true,
        ));

        return (new \chillerlan\QRCode\QRCode($options))->render(
            self::getOtpAuthUri($staffEmail, $secretKey, $title));
    }

    /*
     * Builds the otpauth:// key URI exactly as GoogleQrUrl::generate() did,
     * so existing authenticator apps see the same label and issuer.
     */
    static function getOtpAuthUri($accountName, $secret, $issuer=null) {
        if ('' === $accountName || false !== strpos($accountName, ':'))
            throw \Sonata\GoogleAuthenticator\RuntimeException::InvalidAccountName($accountName);

        if ('' === $secret)
            throw \Sonata\GoogleAuthenticator\RuntimeException::InvalidSecret();

        if (null === $issuer)
            return sprintf('otpauth://totp/%s?secret=%s', $accountName, $secret);

        if ('' === $issuer || false !== strpos($issuer, ':'))
            throw \Sonata\GoogleAuthenticator\RuntimeException::InvalidIssuer($issuer);

        return sprintf('otpauth://totp/%s:%s?secret=%s&issuer=%s',
            $issuer, $accountName, $secret, $issuer);
    }

    function validateQRCode($staff=false) {
        $auth2FA = new \Sonata\GoogleAuthenticator\GoogleAuthenticator();
        $secretKey = $this->getSecretKey($staff);
        $code = self::getCode();

        return $auth2FA->checkCode($secretKey, $code);
    }

    /*
     * Removes osTicket's built-in Email 2FA from the backend registry, so it
     * is no longer offered, configurable or used at login.
     */
    static function unregisterEmail2FA() {
        unset(parent::$registry[Email2FABackend::$id]);
    }

    /*
     * Clears every agent's Email 2FA setup and any Default 2FA pointing at it.
     *
     * Once Email 2FA is unregistered, an agent whose default is still Email
     * would log in without any second factor; with these rows gone,
     * Staff::force2faConfig() sends them to set up another method instead.
     * Returns the number of agents whose default was Email.
     */
    static function retireEmail2FA() {
        $id = Email2FABackend::$id;

        $count = ConfigItem::objects()->filter(array(
            'namespace__startswith' => 'staff.',
            'key' => 'default_2fa',
            'value' => $id,
        ))->delete();

        ConfigItem::objects()->filter(array(
            'namespace__startswith' => 'staff.',
            'key' => $id,
        ))->delete();

        return $count;
    }

    static function getCode() {
        $auth2FA = new \Sonata\GoogleAuthenticator\GoogleAuthenticator();
        $self = new Auth2FABackend();
        $secretKey = $self->getSecretKey();

        return $auth2FA->getCode($secretKey);
    }
}
