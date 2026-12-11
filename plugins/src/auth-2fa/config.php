<?php

require_once INCLUDE_DIR . 'class.plugin.php';
require_once INCLUDE_DIR.'class.forms.php';

class Auth2FAConfig extends PluginConfig {

    // Provide compatibility function for versions of osTicket prior to
    // translation support (v1.9.4)
    function translate() {
        if (!method_exists('Plugin', 'translate')) {
            return array(
                function($x) { return $x; },
                function($x, $y, $n) { return $n != 1 ? $y : $x; },
            );
        }
        return Plugin::translate('2fa-auth');
    }

    function getOptions() {
        return array(
            'custom_issuer' => new TextboxField(array(
                'label' => __('Issuer'),
                'required' => false,
                'configuration' => array('size'=>40),
                'hint' => __('Customize the Issuer shown in your Authenticator app after scanning a QR Code.'),
            )),
            'disable_email_2fa' => new BooleanField(array(
                'label' => __('Email 2FA'),
                'default' => false,
                'configuration' => array(
                    'desc' => __('Disable the Email option so agents must use an Authenticator app'),
                ),
                'hint' => __('Agents who use Email as their Default 2FA have it cleared and must set up an Authenticator app (when 2FA is required) the next time they load a page.'),
            )),
        );
    }

    function pre_save(&$config, &$errors) {
        global $msg;

        if ($errors)
            return true;

        $msg = __('Configuration updated successfully');
        if (!empty($config['disable_email_2fa'])
                && ($n = Auth2FABackend::retireEmail2FA()))
            $msg .= ' ' . sprintf(__('Email 2FA cleared for %d agent(s).'), $n);

        return true;
    }
}
