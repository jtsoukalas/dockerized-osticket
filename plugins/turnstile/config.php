<?php 
require_once INCLUDE_DIR . 'class.plugin.php';

class CloudflareTurnstileConfig extends PluginConfig {
    function getOptions() {       
        return array(
            'cloudflare' => new SectionBreakField(array(
                'label' => 'Cloudflare Turnstile Settings',
            )),
            'cf-site-key' => new TextboxField(array(
                'label' => 'Site Key',
                'required'=> true,
                'configuration' => array('size'=>60, 'length'=>100, 'autocomplete'=>'off'),
            )),
            'cf-secret-key' => new TextboxField(array(
                'widget'=>'PasswordWidget',
                'required'=>true,
                'label' => 'Secret Key',
                'configuration' => array('size'=>60, 'length'=>100),
            )),
            'login-break' => new SectionBreakField(array(
                'label' => 'Login pages',
                'hint' => 'Ask for the Turnstile check before the password is tried. Single sign-on (Keycloak/OAuth2) is not affected.',
            )),
            'protect-agent-login' => new BooleanField(array(
                'label' => 'Agent login',
                'default' => false,
                'configuration' => array('desc' => 'Require the check on the agent (staff) login page'),
            )),
            'protect-client-login' => new BooleanField(array(
                'label' => 'End-user login',
                'default' => false,
                'configuration' => array('desc' => 'Require the check on the end-user login and "check ticket status" pages'),
            )),
            'protect-status-subscribe' => new BooleanField(array(
                'label' => 'Status page subscriptions',
                'default' => false,
                'configuration' => array('desc' => 'Require the check on the "Subscribe by email" form of the public system status page (stops bots from making the site send confirmation emails)'),
            )),
        );
    }
    function pre_save(&$config, &$errors) {
        if (!function_exists('curl_init')) {
            Messages::error('CURL extension is required');
            return false;
        }
        return true;
    }
}