<?php
/*********************************************************************
    include/client/api/account.php

    Signing in, registering, the profile, changing the email address and
    the password reset of the React portal. Included by client-api.php.
**********************************************************************/
if (!defined('OSTCLIENTINC') || !function_exists('cl_json'))
    die('Access Denied');

require_once(INCLUDE_DIR.'class.client.php');
require_once(INCLUDE_DIR.'class.user.php');
require_once(INCLUDE_DIR.'class.emailchange.php');

// the answer after a sign-in step: the page moves on, with a fresh token (it changes after every sign-in post)
function cl_done($url) {
    global $ost;
    $ost->getCSRF()->rotate();
    $csrf = $ost->getCSRFToken();
    // write the session before the browser follows the redirect
    session_write_close();
    cl_json(array('status' => 'ok', 'redirect' => $url, 'csrf' => $csrf));
}

// the details of a person an external service (single sign-on) knows, kept for the registration page
function cl_import_start($request) {
    $bk = $request->getBackend();
    $info = $request->getInfo();
    unset($_SESSION['_client']['registration_import'], $_SESSION['_client']['registration_info']);
    if (isset($info['email']) && is_string($info['email']) && Validator::is_email($info['email'])) {
        if (!isset($_SESSION['_client']) || !is_array($_SESSION['_client']))
            $_SESSION['_client'] = array();
        $_SESSION['_client']['registration_import'] = array(
            'token' => Misc::randCode(48), 'backend' => $bk->getBkId(), 'username' => $request->getUsername(),
            'email' => $info['email'], 'expires' => time() + 900,
        );
    }
    $_SESSION['_client']['registration_info'] = array_intersect_key($info, array('email' => 1, 'name' => 1));
}

if ($route === 'login') {
    cl_post();
    $in = cl_body();
    $errors = array();
    $challenge = array('scope' => 'client', 'error' => null);
    Signal::send('login.challenge.verify', null, $challenge);
    $luser = cl_s($in, 'luser');
    $suggest = false;

    if (isset($in['luser'])) {
        // an account: username or email, and password
        $pw = isset($in['lpasswd']) && is_string($in['lpasswd']) ? substr($in['lpasswd'], 0, 128) : '';
        if ($challenge['error'])
            $err = $challenge['error'];
        elseif ($luser === '')
            $err = __('Valid username or email address is required');
        elseif (Validator::is_userid($luser, $errors['err'], false)
                && ($user = UserAuthenticationBackend::process($luser, $pw, $errors))) {
            if ($user instanceof ClientCreateRequest) {
                if (!$cfg->isClientRegistrationEnabled())
                    cl_fail(__('Access Denied. Contact your help desk administrator to have an account registered for you'), 403);
                if ($user->attemptAutoRegister())
                    cl_done(ROOT_PATH.'tickets.php');
                cl_import_start($user);
                cl_done(ROOT_PATH.'account.php?do=import');
            }
            $dest = cl_dest();
            unset($_SESSION['_client']['auth']['dest']);
            cl_done($dest);
        }
        else
            $err = !empty($errors['err']) ? $errors['err'] : sprintf('%s - %s', __('Invalid username or password'), __('Please try again!'));
        cl_json(array('message' => (string) $err, 'showReset' => !$challenge['error'] && $cfg->allowPasswordReset()), 401);
    }

    // a guest looks up one ticket with the email address and the ticket number
    $email = cl_s($in, 'lemail');
    $number = cl_s($in, 'lticket');
    if ($challenge['error'])
        $err = $challenge['error'];
    elseif (!Validator::is_email($email))
        $err = __('Valid email address and ticket number required');
    elseif (($user = UserAuthenticationBackend::process($email, $number, $errors))) {
        if (!$cfg->isClientEmailVerificationRequired())
            cl_done(ROOT_PATH.'tickets.php');
        if (($ticket = Ticket::lookupByNumber($number, $email))) {
            $ticket->sendAccessLink($user);
            $ost->getCSRF()->rotate();
            cl_json(array('status' => 'link', 'csrf' => $ost->getCSRFToken(),
                'message' => sprintf(__("%s - access link sent to your email!"), $user->getName()->getFirst())));
        }
        $err = sprintf('%s - %s', __('Invalid email or ticket number'), __('Please try again!'));
    }
    else
        $err = !empty($errors['err']) ? $errors['err'] : sprintf('%s - %s', __('Invalid email or ticket number'), __('Please try again!'));
    cl_json(array('message' => (string) $err), 401);
}

// what the sign-in page needs: its banner, the bot check, single sign-on links
if ($route === 'logininfo') {
    $content = Page::lookupByType('banner-client');
    $opts = $content ? $content->getInlineImageOptions() : array();
    if ($content)
        list($title, $body) = $ost->replaceTemplateVariables(array($content->getLocalName(), $content->getLocalBody()));
    else {
        $title = __('Sign In');
        $body = __('To better serve you, we encourage our clients to register for an account.');
    }
    $msg = isset($_SESSION['_client']['auth']['msg']) ? (string) $_SESSION['_client']['auth']['msg'] : '';
    unset($_SESSION['_client']['auth']['msg']);
    ob_start();
    Signal::send('login.challenge.render', 'client');
    $challenge = (string) ob_get_clean();
    $external = array();
    foreach (UserAuthenticationBackend::allRegistered() as $bk) {
        if (!($bk instanceof ExternalAuthentication)) continue;
        ob_start();
        $bk->renderExternalLink();
        $external[] = (string) ob_get_clean();
    }
    cl_json(array(
        'title' => (string) Format::display($title, true, true, $opts), 'body' => (string) Format::display($body, true, true, $opts),
        'message' => $msg, 'challenge' => $challenge, 'external' => $external,
        'lookupOnly' => $cfg->getClientRegistrationMode() == 'disabled',
    ));
}

// ---- registration and the profile share the contact form of the user directory
function cl_zones() {
    return DateTimeZone::listIdentifiers();
}

if ($route === 'register') {
    if (!$cfg->isClientRegistrationEnabled())
        cl_fail(__('Page Not Found'), 404);
    $client = $thisclient && $thisclient->isValid() ? $thisclient : null;
    $import = isset($_SESSION['_client']['registration_import']) ? $_SESSION['_client']['registration_import'] : null;
    $importOk = is_array($import) && isset($import['expires']) && $import['expires'] >= time();
    $info = isset($_SESSION['_client']['registration_info']) && is_array($_SESSION['_client']['registration_info']) ? $_SESSION['_client']['registration_info'] : array();
    if ($client && !$client->isGuest()) {
        // already registered: the profile is the place for this
        cl_json(array('registered' => true));
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = cl_body();
        $doImport = cl_s($in, 'do') === 'import';
        $vars = cl_field_vars($in, array('email', 'name', 'phone'));
        if ($doImport) {
            if (!$importOk || !isset($in['import_token']) || !is_string($in['import_token'])
                    || !hash_equals((string) $import['token'], $in['import_token'])
                    || !UserAuthenticationBackend::getBackend($import['backend']))
                cl_fail(__('Access denied'), 403);
            $vars['backend'] = $import['backend'];
            $vars['username'] = $import['username'];
        }
        else {
            unset($_SESSION['_client']['registration_import']);
        }
        $vars['timezone'] = cl_s($in, 'timezone');
        $form = UserForm::getUserForm()->getForm($vars);
        $emailField = $form->getField('email');
        if ($client) {
            // a guest who registers keeps the address the tickets belong to
            $emailField->configure('disabled', true);
            $vars['email'] = $client->getEmail();
            foreach ($emailField->getFormNames() as $n) unset($vars[$n]);
            $vars['email'] = $client->getEmail();
            $form = UserForm::getUserForm()->getForm($vars);
            $emailField = $form->getField('email');
            $emailField->value = $client->getEmail();
        }
        if ($doImport) {
            $addr = $emailField->getClean();
            if (!is_string($addr) || strcasecmp($addr, $import['email']))
                cl_fail(__('Access denied'), 403);
            $vars['email'] = $import['email'];
            $form = UserForm::getUserForm()->getForm($vars);
            $emailField = $form->getField('email');
        }
        $errors = array();
        if (!$form->isValid(function ($f) { return $f->isVisibleToUsers(); })) {
            foreach ($form->errors() as $k => $v)
                $errors[$k] = is_array($v) ? implode(' ', $v) : (string) $v;
            $errors['err'] = __('Incomplete client information');
        }
        elseif (($addr = $emailField->getClean()) && ClientAccount::lookupByUsername($addr)) {
            $errors['email'] = __('Email already registered. Would you like to sign in?');
            $errors['err'] = __('Unable to register account. See messages below');
        }
        elseif (!$addr)
            $errors['email'] = sprintf(__('%s is a required field'), $emailField->getLocal('label'));
        elseif (!$form->getField('name')->getClean())
            $errors['name'] = sprintf(__('%s is a required field'), $form->getField('name')->getLocal('label'));
        else {
            $user = null;
            $e2 = array();
            // somebody else's record is not rewritten by a registration: only a signed-in guest changes their own details
            $existing = User::lookupByEmail($addr);
            $own = $existing && $client && (int) $existing->getId() === (int) $client->getId();
            if ($existing && $own && !$existing->updateInfo($vars, $e2))
                $errors = $e2 + array('err' => __('Unable to register account. See messages below'));
            elseif ($existing)
                $user = $existing;
            elseif ($doImport && !($user = User::fromVars($form->getClean())))
                $errors['err'] = __('Unable to create local account. See messages below');
            elseif (!$user && !($user = $client ?: User::fromForm($form)))
                $errors['err'] = __('Unable to register account. See messages below');
            $created = false;
            if (!$errors) {
                $acct = ClientAccount::createForUser($user);
                $e3 = array();
                if (!$acct)
                    $errors['err'] = __('Unable to create new account.').' '.__('Internal error occurred');
                elseif (!$acct->update($vars + array('passwd1' => '', 'passwd2' => ''), $e3))
                    $errors = $e3 + array('err' => __('Errors configuring your profile. See messages below'));
                else
                    $created = true;
            }
            if (!$created && $user && $user != $client && !$existing)
                $user->delete();
            if ($created) {
                if ($doImport) {
                    $bk = UserAuthenticationBackend::getBackend($import['backend']);
                    $cl = new ClientSession(new EndUser($user));
                    if (!$bk->supportsInteractiveAuthentication())
                        $acct->set('backend', null);
                    $acct->confirm();
                    unset($_SESSION['_client']['registration_import'], $_SESSION['_client']['registration_info']);
                    if ($bk->login($cl, $bk))
                        cl_done(ROOT_PATH.'tickets.php');
                }
                else {
                    $acct->sendConfirmEmail();
                    $page = Page::lookupByType('registration-confirm');
                    $ost->getCSRF()->rotate();
                    cl_json(array('ok' => true, 'csrf' => $ost->getCSRFToken(),
                        'title' => $page ? (string) $page->getLocalName() : __('Account registration'),
                        'html' => $page ? (string) Format::viewableImages($page->getLocalBody(), array('type' => 'P')) : ''));
                }
            }
        }
        $flat = array();
        foreach ($errors as $k => $v) $flat[$k] = is_array($v) ? implode(' ', array_filter($v, 'is_string')) : (string) $v;
        cl_fail(isset($flat['err']) ? $flat['err'] : __('Unable to register account. See messages below'), 422, array('errors' => $flat));
    }

    // the empty form; a guest keeps the email address; a person arriving from a single sign-on service has details to start with
    $form = $client ? null : UserForm::getUserForm()->getForm();
    $fields = array();
    if ($client) {
        foreach ($client->getForms() as $f)
            if ($f->get('object_type') == 'U')
                $form = $f;
    }
    if ($form) {
        foreach ($form->getFields() as $f) {
            if (!$f->isEnabled() || !$f->isVisibleToUsers()) continue;
            $v = null;
            $n = $f->get('name');
            if ($n === 'email' && $client) $v = (string) $client->getEmail();
            elseif ($n === 'email' && isset($info['email'])) $v = (string) $info['email'];
            elseif ($n === 'name' && isset($info['name'])) $v = is_scalar($info['name']) ? (string) $info['name'] : (string) $info['name'];
            elseif ($client) { $v = $f->getClean(false); $v = is_scalar($v) ? (string) $v : ''; }
            $row = cl_field($f, $v);
            if ($n === 'email' && ($client || $importOk)) $row['locked'] = true;
            $fields[] = $row;
        }
    }
    $backend = '';
    if ($importOk)
        foreach (UserAuthenticationBackend::allRegistered() as $bk)
            if ($bk->getBkId() == $import['backend']) { $backend = (string) $bk->getName(); break; }
    cl_json(array(
        'fields' => $fields, 'zones' => cl_zones(),
        'import' => $importOk ? array('token' => (string) $import['token'], 'backend' => $backend) : null,
    ));
}

if ($route === 'accountconfirmed') {
    // shown after the link in the registration mail was followed
    cl_user();
    $page = Page::lookupByType('registration-thanks');
    cl_json(array('title' => $page ? (string) $page->getLocalName() : '', 'html' => $page ? (string) Format::viewableImages($page->getLocalBody(), array('type' => 'P')) : ''));
}

// ---- the profile of a registered user
function cl_profile_user() {
    $client = cl_user();
    if ($client->isGuest())
        cl_fail(__('Access denied'), 403);
    return array($client, User::lookup($client->getId()));
}

if ($route === 'profile') {
    list($client, $user) = cl_profile_user();
    $acct = $client->getAccount();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = cl_body();
        $vars = cl_field_vars($in, array('email', 'name', 'phone'));
        foreach (array('timezone', 'lang', 'cpasswd', 'passwd1', 'passwd2') as $k)
            $vars[$k] = isset($in[$k]) && is_string($in[$k]) ? $in[$k] : '';
        $errors = array();
        if ($acct)
            $acct->update($vars, $errors);
        if (!$errors && $user->updateInfo($vars, $errors)) {
            unset($_SESSION['_client']['reset-token']);
            cl_json(array('ok' => true));
        }
        $flat = array();
        foreach ($errors as $k => $v) $flat[$k] = is_array($v) ? implode(' ', array_filter($v, 'is_string')) : (string) $v;
        cl_fail(isset($flat['err']) ? $flat['err'] : __('Correct any errors below and try again.'), 422, array('errors' => $flat));
    }

    $groups = array();
    foreach ($user->getForms() as $entry) {
        $fields = array();
        foreach ($entry->getFields() as $f) {
            if (!$f->isEnabled() || !$f->isVisibleToUsers()) continue;
            $v = $f->getClean(false);
            $v = is_scalar($v) ? (string) $v : (is_array($v) ? array_map('strval', array_keys($v)) : '');
            if ($f instanceof DatetimeField && is_numeric($v) && $v) $v = date('Y-m-d H:i', (int) $v);
            $row = cl_field($f, $v);
            if ($entry->getDynamicForm()->get('type') == 'U' && $f->get('name') === 'email')
                $row['locked'] = true;
            $fields[] = $row;
        }
        if ($fields)
            $groups[] = array('title' => (string) $entry->getTitle(), 'fields' => $fields);
    }
    $pending = ClientEmailChange::canRequest($user) ? ClientEmailChange::pending($user) : null;
    $langs = array();
    if ($cfg->getSecondaryLanguages())
        foreach ((array) Internationalization::getConfiguredSystemLanguages() as $l)
            $langs[] = array('code' => (string) $l['code'], 'name' => (string) Internationalization::getLanguageDescription($l['code']));
    $info = $acct ? $acct->getInfo() : array();
    cl_json(array(
        'groups' => $groups, 'zones' => cl_zones(),
        'timezone' => isset($info['timezone']) ? (string) $info['timezone'] : '',
        'lang' => isset($info['lang']) ? (string) $info['lang'] : '', 'langs' => $langs,
        'canPassword' => (bool) ($acct && $acct->isPasswdResetEnabled()),
        'needsCurrent' => !isset($_SESSION['_client']['reset-token']),
        'canChangeEmail' => (bool) ClientEmailChange::canRequest($user),
        'pendingEmail' => $pending ? (string) $pending['address'] : '',
    ));
}

if ($route === 'emailchange') {
    // asking for a new address (signed in), and confirming it from the link in the email
    cl_post();
    $in = cl_body();
    $errors = array();
    if (cl_s($in, 'do') === 'confirm') {
        $done = ClientEmailChange::confirm(cl_s($in, 'user'), cl_s($in, 'token'), $errors);
        if ($done)
            cl_json(array('ok' => true));
    }
    elseif (cl_s($in, 'do') === 'request' && $thisclient && !$thisclient->isGuest()) {
        if (ClientEmailChange::request($thisclient, cl_s($in, 'email'), isset($in['password']) && is_string($in['password']) ? $in['password'] : '', $errors))
            cl_json(array('ok' => true));
    }
    else
        $errors['err'] = __('Access denied');
    $flat = array();
    foreach ($errors as $k => $v) $flat[$k] = is_array($v) ? implode(' ', array_filter($v, 'is_string')) : (string) $v;
    cl_fail(isset($flat['err']) ? $flat['err'] : __('Correct any errors below and try again.'), 422, array('errors' => $flat));
}

// ---- password reset: a mail with a link, and the link itself
if ($route === 'pwsend') {
    cl_post();
    if (!$cfg->allowPasswordReset())
        cl_fail(__('Password resets are disabled'), 403);
    $in = cl_body();
    $start = microtime(true);
    $userid = cl_s($in, 'userid');
    $banner = '';
    if (Validator::is_userid($userid) && ($acct = ClientAccount::lookupByUsername($userid))) {
        if (!$acct->isPasswdResetEnabled())
            $banner = __('Password reset is not enabled for your account. Contact your administrator');
        elseif (!$acct->hasPassword() || (($bk = $acct->backend) && ($bk !== 'client')))
            $banner = __('Unable to reset password. Contact your administrator');
        elseif (!$acct->sendResetEmail())
            $banner = __('Unable to send reset email.').' '.__('Internal error occurred');
    }
    // about the same time whether or not the account exists
    $target = 1.4 + random_int(0, 250) / 1000;
    $elapsed = microtime(true) - $start;
    if ($elapsed < $target)
        usleep((int) (($target - $elapsed) * 1000000));
    if ($banner)
        cl_fail($banner, 422);
    cl_json(array('status' => 'sent'));
}

if ($route === 'pwtoken') {
    // is the link still good?
    $token = isset($_GET['token']) ? (string) $_GET['token'] : '';
    $conf = new Config('pwreset');
    $ts = $token !== '' ? $conf->lastModified($token) : null;
    if (!$ts || $ost->getConfig()->getPwResetWindow() < (time() - strtotime($ts)))
        cl_fail(__('This link is no longer valid.'), 404);
    cl_json(array('ok' => true));
}

if ($route === 'pwreset') {
    cl_post();
    $in = cl_body();
    $errors = array();
    // processSignOn reads the token and user id the classic form posts
    $_POST['userid'] = cl_s($in, 'userid');
    $_POST['token'] = cl_s($in, 'token');
    $_POST['do'] = 'reset';
    if (UserAuthenticationBackend::processSignOn($errors))
        cl_done(ROOT_PATH.'index.php');
    cl_fail(isset($errors['msg']) ? $errors['msg'] : __('Invalid username or password'), 401);
}
