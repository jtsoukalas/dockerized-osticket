<?php
require_once(INCLUDE_DIR . 'class.plugin.php');
require_once(INCLUDE_DIR . 'class.forms.php');
require_once(INCLUDE_DIR . 'class.i18n.php');
require_once('config.php');

class TurnstileField extends FormField {
    static $cf_site_key; 
    static $cf_secret_key;
    static $protect = array('agent' => false, 'client' => false, 'status' => false);

    /**
     * Ask Cloudflare whether a token is valid.
     * Returns null when it is, otherwise a message safe to show the user.
     */
    static function verifyToken($token) {
        $token = is_string($token) ? trim($token) : '';
        if ($token === '')
            return __('Please complete the security check.');

        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(array(
            'secret' => trim(self::$cf_secret_key),
            'response' => $token,
            'remoteip' => $_SERVER['REMOTE_ADDR'],
        )));
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $result = json_decode((string) $response);

        if ($http_code !== 200 || !$result) {
            error_log("Turnstile: could not reach Cloudflare (HTTP $http_code)");
            return __('The security check could not be verified. Please try again.');
        }
        if (!empty($result->success))
            return null;
        $codes = isset($result->{'error-codes'}) ? implode(', ', (array) $result->{'error-codes'}) : 'unknown';
        error_log("Turnstile: verification failed ($codes)");
        return __('The security check failed. Please try again.');
    }

    static $widget = 'TurnstileWidget';

    function validateEntry($value) {
        parent::validateEntry($value);

        static $was_validated = false;
        if ($was_validated) return;

        if (!$value && isset($_POST['cf-turnstile-response'])) {
            $value = $_POST['cf-turnstile-response'];
        }

        if (!$value) {
            $this->addError(__('Please complete the security check.'));
            return;
        }

        if (count(parent::errors()) === 0) {
            $url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
            
            $post_data = array(
                'secret' => trim(self::$cf_secret_key),
                'response' => $value,
                'remoteip' => $_SERVER['REMOTE_ADDR']
            );

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            
            $response = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            $result = json_decode($response);

            if ($http_code !== 200 || !$result) {
                error_log("Turnstile Error: Could not connect to Cloudflare. HTTP $http_code");
                $this->addError('Verification server unreachable.');
            } elseif ($result->success) {
                $was_validated = true; 
            } else {
                $errors = isset($result->{'error-codes'}) ? implode(', ', $result->{'error-codes'}) : 'unknown';
                error_log("Turnstile Validation Failed for help.elke.hua.gr: $errors");
                $this->addError('Security check failed ('.$errors.'). Please try again.');
            }
        }
    }

    function getConfigurationOptions() {
        return array(
            'mode' => new ChoiceField(array(
                'label' => 'Turnstile Mode Preset',
                'hint' => 'Select the same mode configured for your widget in Cloudflare.',
                'choices' => array(
                    'managed' => 'Managed (recommended)',
                    'non-interactive' => 'Non-Interactive',
                    'invisible' => 'Invisible'
                ),
                'default' => 'managed',
            )),
        );
    }
}

class TurnstileWidget extends Widget {
    static $script_loaded = false;

    function render() {
        $fconfig = $this->field->getConfiguration();

        $presets = array(
            'managed' => array(
                'theme' => 'auto',
                'size' => 'normal',
                'appearance' => 'always',
                'execution' => 'render',
            ),
            'non-interactive' => array(
                'theme' => 'auto',
                'size' => 'normal',
                'appearance' => 'always',
                'execution' => 'render',
            ),
            'invisible' => array(
                'theme' => 'auto',
                'size' => 'normal',
                'appearance' => 'execute',
                'execution' => 'render',
            ),
        );

        $mode = $fconfig['mode'] ?? 'managed';
        if (!isset($presets[$mode])) {
            $mode = 'managed';
        }

        $theme = $fconfig['theme'] ?? $presets[$mode]['theme'];
        $size = $fconfig['size'] ?? $presets[$mode]['size'];
        $appearance = $fconfig['appearance'] ?? $presets[$mode]['appearance'];
        $execution = $fconfig['execution'] ?? $presets[$mode]['execution'];
        $widget_id = $this->id;
        ?>
        <div 
            id="<?php echo $widget_id; ?>" 
            class="cf-turnstile" 
            data-sitekey="<?php echo TurnstileField::$cf_site_key; ?>" 
            data-theme="<?php echo $theme ?: 'auto'; ?>" 
            data-size="<?php echo $size ?: 'normal'; ?>"
            data-appearance="<?php echo $appearance ?: 'always'; ?>"
            data-execution="<?php echo $execution ?: 'render'; ?>"
            <?php if (!empty($fconfig['action'])) { ?>data-action="<?php echo $fconfig['action']; ?>"<?php } ?>
            <?php if (!empty($fconfig['cdata'])) { ?>data-cdata="<?php echo $fconfig['cdata']; ?>"<?php } ?>
        >
        </div>
        <script>
        // Render Turnstile widget - works on initial load and after form errors
        (function() {
            function renderTurnstile() {
                var element = document.getElementById('<?php echo $widget_id; ?>');
                if (element && typeof window.turnstile !== 'undefined') {
                    // Clear any existing widget and render fresh
                    window.turnstile.remove('#<?php echo $widget_id; ?>');
                    window.turnstile.render('#<?php echo $widget_id; ?>', {
                        sitekey: '<?php echo TurnstileField::$cf_site_key; ?>',
                        theme: '<?php echo $theme ?: 'auto'; ?>',
                        size: '<?php echo $size ?: 'normal'; ?>',
                        appearance: '<?php echo $appearance ?: 'always'; ?>',
                        execution: '<?php echo $execution ?: 'render'; ?>'
                        <?php if (!empty($fconfig['action'])) { ?>,action: '<?php echo $fconfig['action']; ?>'<?php } ?>
                        <?php if (!empty($fconfig['cdata'])) { ?>,cData: '<?php echo $fconfig['cdata']; ?>'<?php } ?>
                    });
                }
            }
            
            if (typeof window.turnstile !== 'undefined') {
                renderTurnstile();
            } else {
                // Wait for Turnstile to load if not available yet
                var maxAttempts = 50;
                var attempts = 0;
                var interval = setInterval(function() {
                    attempts++;
                    if (typeof window.turnstile !== 'undefined') {
                        renderTurnstile();
                        clearInterval(interval);
                    } else if (attempts >= maxAttempts) {
                        clearInterval(interval);
                    }
                }, 100);
            }
        })();
        </script>
        <?php
        // Only load the script once per page
        if (!self::$script_loaded) {
            self::$script_loaded = true;
            ?>
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            <?php
        }
    }

    function getValue() {
        if ($data = $this->field->getSource()) {
            if (isset($data['cf-turnstile-response'])) return $data['cf-turnstile-response'];
        }
        return $_POST['cf-turnstile-response'] ?? null;
    }
}

class CloudflareTurnstile extends Plugin {
    var $config_class = "CloudflareTurnstileConfig";
    
    function bootstrap() {
        $config = $this->getConfig();
        TurnstileField::$cf_site_key = $config->get('cf-site-key'); 
        TurnstileField::$cf_secret_key = $config->get('cf-secret-key'); 
        
        TurnstileField::$protect = array(
            'agent' => (bool) $config->get('protect-agent-login'),
            'client' => (bool) $config->get('protect-client-login'),
            'status' => (bool) $config->get('protect-status-subscribe'),
        );
        if (TurnstileField::$cf_site_key && TurnstileField::$cf_secret_key
                && (TurnstileField::$protect['agent'] || TurnstileField::$protect['client']
                    || TurnstileField::$protect['status'])) {
            // Login pages announce themselves with these signals (see
            // scp/login.php and login.php); no code of ours runs there when
            // this plugin is disabled.
            Signal::connect('login.challenge.render', array('TurnstileLogin', 'render'));
            Signal::connect('login.challenge.verify', array('TurnstileLogin', 'verify'));
        }

        FormField::addFieldTypes(__('Verification'), function () {
            return array(
                'turnstile' => array('Cloudflare Turnstile', 'TurnstileField')
            );
        });
    }
}


/**
 * Turnstile on the login pages. $scope is 'agent' or 'client'.
 */
class TurnstileLogin {
    static function render($scope, &$data=null) {
        if (empty(TurnstileField::$protect[$scope]))
            return;
        static $script = false;
        $key = Format::htmlchars(TurnstileField::$cf_site_key);
        ?>
        <div class="cf-turnstile login-turnstile" data-sitekey="<?php echo $key; ?>"
            data-theme="auto" data-callback="stTurnstileDone"
            data-expired-callback="stTurnstileReset" data-timeout-callback="stTurnstileReset"></div>
        <?php
        if (!$script) {
            $script = true;
            ?>
        <script>
        // The sign-in button stays disabled until Cloudflare has issued a token,
        // so nobody submits before the check has finished.
        (function() {
            var done = false;
            function box() { return document.querySelector('.login-turnstile'); }
            function form() { var b = box(); return b ? b.closest('form') : null; }
            function lock(on) {
                var f = form();
                if (!f) return;
                [].forEach.call(f.querySelectorAll('button[type=submit]'), function(b) {
                    b.disabled = on;
                    b.classList.toggle('ts-wait', on);

                });
            }
            function hasToken() {
                var f = form(), i = f && f.querySelector('[name="cf-turnstile-response"]');
                return !!(i && i.value);
            }
            window.stTurnstileDone = function() { done = true; lock(false); };
            // Called by the login pages after a failed attempt: tokens are single use
            window.stTurnstileReset = function() {
                done = false; lock(true);
                if (window.turnstile) try { turnstile.reset(); } catch (e) {}
            };
            document.addEventListener('DOMContentLoaded', function() {
                var f = form();
                if (!f) return;
                lock(true);
                // Safety net: submit/Enter without a token never reaches the server
                f.addEventListener('submit', function(e) {
                    if (!hasToken()) { e.preventDefault(); e.stopImmediatePropagation(); }
                }, true);
                // If Cloudflare cannot be reached at all, re-enable the button after a
                // while so the server can answer with a clear message instead of a dead button
                setTimeout(function() { if (!done) lock(false); }, 20000);
            });
        })();
        </script>
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            <?php
        }
    }

    /** $data['scope'] in, $data['error'] out (message, or left empty when ok) */
    static function verify($unused, &$data) {
        $scope = $data['scope'] ?? '';
        if (empty(TurnstileField::$protect[$scope]))
            return;
        $err = TurnstileField::verifyToken($_POST['cf-turnstile-response'] ?? '');
        if ($err)
            $data['error'] = $err;
    }
}
