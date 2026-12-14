<?php

require_once INCLUDE_DIR . 'class.plugin.php';
require_once 'config.php';

/**
 * Cloudflare Turnstile as a login challenge.
 *
 * The sign-in pages announce two signals:
 *   login.challenge.render  (object: the scope - agent, client or status)
 *       draw whatever the visitor must complete, inside the form
 *   login.challenge.verify  (data: array('scope' => ..., 'error' => null))
 *       check it; set 'error' to refuse the attempt before any password is tried
 * and the React agent sign-in calls window.stTurnstileReset() after a failed
 * attempt, because a Turnstile token can be used only once.
 */
class TurnstilePlugin extends Plugin {
    var $config_class = 'TurnstileConfig';

    const VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    function bootstrap() {
        $cfg = $this->getConfig();
        $site = trim((string) $cfg->get('site_key'));
        $secret = trim((string) $cfg->get('secret_key'));
        if ($site === '' || $secret === '')
            return;
        $on = function ($scope) use ($cfg) {
            return (bool) $cfg->get('scope_' . $scope, true);
        };
        // a choice is stored as {"key":"label"}
        $theme = $cfg->get('theme');
        if (is_string($theme) && ($j = json_decode($theme, true)) && is_array($j))
            $theme = key($j);
        $theme = in_array($theme, array('light', 'dark'), true) ? $theme : 'auto';

        Signal::connect('login.challenge.render', function ($scope) use ($on, $site, $theme) {
            if (!is_string($scope) || !$on($scope))
                return;
            echo self::widget($site, $theme);
        });

        Signal::connect('login.challenge.verify', function ($obj, &$data) use ($on, $secret) {
            $scope = is_array($data) && isset($data['scope']) ? $data['scope'] : '';
            if (!$on($scope) || !empty($data['error']))
                return;
            $token = isset($_POST['cf-turnstile-response']) && is_string($_POST['cf-turnstile-response'])
                ? $_POST['cf-turnstile-response'] : '';
            if ($token === '' || strlen($token) > 2048) {
                $data['error'] = __('Please complete the security check');
                return;
            }
            $ok = self::check($secret, $token, isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
            if ($ok === null)
                $data['error'] = __('The security check could not be verified. Please try again.');
            elseif (!$ok)
                $data['error'] = __('The security check failed. Please try again.');
        });
    }

    static function widget($site, $theme) {
        $h = function ($s) { return Format::htmlchars($s); };
        // the page reloads this script when it is drawn again; load it once
        return '<div class="cf-turnstile" data-sitekey="' . $h($site) . '" data-theme="' . $h($theme)
            . '" data-language="auto"></div>'
            . '<script>window.stTurnstileReset=function(){try{if(window.turnstile)turnstile.reset();}catch(e){}};</script>'
            . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
    }

    /** true = passed, false = refused, null = could not ask Cloudflare */
    static function check($secret, $token, $ip) {
        $post = array('secret' => $secret, 'response' => $token);
        if ($ip)
            $post['remoteip'] = $ip;
        $body = null;
        if (function_exists('curl_init')) {
            $ch = curl_init(self::VERIFY);
            curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post),
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4));
            $body = curl_exec($ch);
            curl_close($ch);
        } else {
            $body = @file_get_contents(self::VERIFY, false, stream_context_create(array('http' => array(
                'method' => 'POST', 'header' => 'Content-Type: application/x-www-form-urlencoded',
                'content' => http_build_query($post), 'timeout' => 8))));
        }
        $res = is_string($body) ? json_decode($body, true) : null;
        if (!is_array($res))
            return null;
        return !empty($res['success']);
    }
}
