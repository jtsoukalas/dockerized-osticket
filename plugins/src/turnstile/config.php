<?php

require_once INCLUDE_DIR . 'class.plugin.php';
require_once INCLUDE_DIR . 'class.forms.php';

class TurnstileConfig extends PluginConfig {

    function getOptions() {
        return array(
            'keys' => new SectionBreakField(array(
                'label' => __('Cloudflare Turnstile keys'),
                'hint' => __('The defaults are Cloudflare\'s public test keys: the check always passes. Replace them with the keys of your own widget before going live.'),
            )),
            'site_key' => new TextboxField(array(
                'label' => __('Site Key'),
                'required' => true,
                'default' => '1x00000000000000000000AA',
                'configuration' => array('size' => 50, 'length' => 100, 'autocomplete' => 'off'),
                'hint' => __('Test keys: 1x00000000000000000000AA always passes, 2x00000000000000000000AB always blocks, 3x00000000000000000000FF always asks the visitor.'),
            )),
            'secret_key' => new TextboxField(array(
                'label' => __('Secret Key'),
                'required' => true,
                'widget' => 'PasswordWidget',
                'configuration' => array('size' => 50, 'length' => 100),
                'hint' => __('Test secrets (type one in): 1x0000000000000000000000000000000AA always passes, 2x0000000000000000000000000000000AA always fails.'),
            )),
            'theme' => new ChoiceField(array(
                'label' => __('Theme'),
                'default' => 'auto',
                'choices' => array('auto' => __('Match the page'), 'light' => __('Light'), 'dark' => __('Dark')),
            )),
            'where' => new SectionBreakField(array('label' => __('Where to ask'))),
            'scope_agent' => new BooleanField(array(
                'label' => __('Agent sign-in'), 'default' => true,
                'configuration' => array('desc' => __('Staff control panel login')),
            )),
            'scope_client' => new BooleanField(array(
                'label' => __('Customer sign-in'), 'default' => true,
                'configuration' => array('desc' => __('Login of end users on the portal')),
            )),
            'scope_status' => new BooleanField(array(
                'label' => __('Status page'), 'default' => true,
                'configuration' => array('desc' => __('Subscribing to status e-mails')),
            )),
        );
    }

    function pre_save(&$config, &$errors) {
        global $msg;
        if ($errors)
            return true;
        if (!function_exists('curl_init') && !ini_get('allow_url_fopen')) {
            $errors['err'] = __('The server cannot make outgoing requests (curl or allow_url_fopen is needed).');
            return false;
        }
        $msg = __('Configuration updated successfully');
        return true;
    }
}
