<?php
/*********************************************************************
    signin-api.php

    JSON endpoints for the React sign-in screens (frontend/src/SignIn.tsx).
    Nobody is signed in yet, so unlike app-api.php this does not require a
    staff session. It uses the same authentication backends, lockouts and
    CSRF checks as the classic login.php and pwreset.php did.

        GET  signin-api.php?r=config                  banner, message, CSRF token, extras for the form
        GET  signin-api.php?r=strings                 the app's texts in the system/browser language
        POST signin-api.php?r=login                   userid, passwd (+ any challenge fields)
        POST signin-api.php?r=twofa                   the second-step fields
        POST signin-api.php?r=resetmail               userid
        POST signin-api.php?r=resetpass               userid, token

    POSTs need the X-CSRFToken header. Answers are JSON; a failure carries
    {"message": "..."} with status 401 (or 400/403/405).
**********************************************************************/
require_once('../main.inc.php');
if (!defined('INCLUDE_DIR')) die('Fatal Error. Kwaheri!');

// Nobody is logged in yet: use the system or browser default language
TextDomain::configureForUser();

require_once(INCLUDE_DIR.'class.staff.php');
require_once(INCLUDE_DIR.'class.csrf.php');

function si_json($data, $code=200) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// where to go after signing in: the page asked for before, else the tickets.
// The session keeps it as the request path without the leading slash ("scp/tickets.php?id=3").
function si_dest() {
    $dest = isset($_SESSION['_staff']['auth']['dest']) ? (string) $_SESSION['_staff']['auth']['dest'] : '';
    if ($dest === '' || strstr($dest, 'login.php') || strstr($dest, 'ajax.php') || strstr($dest, 'signin-api.php') || strstr($dest, 'app-api.php'))
        $dest = 'index.php';
    // only places on this site (the value comes from our own session)
    if (preg_match('~^[a-z][a-z0-9+.-]*:|^//~i', $dest))
        $dest = 'index.php';
    $dest = ltrim($dest, '/');
    $site = ltrim(ROOT_PATH, '/') . 'scp/';
    return strpos($dest, $site) === 0 ? '/' . $dest : ROOT_PATH . 'scp/' . $dest;
}

function si_done($url) {
    // write the session before the browser follows the redirect
    session_write_close();
    si_json(array('status' => 'ok', 'redirect' => $url));
}

function si_post() {
    global $ost;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST')
        si_json(array('message' => 'POST required'), 405);
    if (!$ost->checkCSRFToken())
        si_json(array('message' => __('Valid CSRF Token Required'), 'reload' => true), 400);
}

$route = isset($_GET['r']) ? (string) $_GET['r'] : '';
$thisstaff = StaffAuthenticationBackend::getUser();

if ($route === 'strings') {
    // scp/app/strings.json is written at build time: every text the React code passes to t()
    $keys = json_decode((string) @file_get_contents(__DIR__ . '/app/strings.json'), true);
    $out = array();
    foreach ((is_array($keys) ? $keys : array()) as $k)
        $out[$k] = __($k);
    si_json(array('strings' => (object) $out));
}

if ($route === 'config') {
    $content = Page::lookupByType('banner-staff');
    // messages left by the page that sent us here (for example "session expired")
    $msg = isset($_SESSION['_staff']['auth']['msg']) ? (string) $_SESSION['_staff']['auth']['msg'] : '';
    unset($_SESSION['_staff']['auth']['msg']);
    $out = array(
        'message' => $msg ?: ($content ? $content->getLocalName() : __('Authentication Required')),
        'banner' => $content ? (string) Format::display($content->getLocalBody(), true, true, $content->getInlineImageOptions()) : '',
        'csrf' => $ost->getCSRFToken(),
        'allowReset' => (bool) $cfg->allowPasswordReset(),
        'company' => (string) ($ost->company ?: date('Y')),
        'logo' => ROOT_PATH.'scp/logo.php?login',
        'home' => ROOT_PATH.'index.php',
        'signedIn' => (bool) ($thisstaff && $thisstaff->isValid()),
        'dest' => si_dest(),
        'twofa' => null, 'challenge' => '', 'external' => array(),
    );
    if ($thisstaff && $thisstaff->is2FAPending() && ($bk = $thisstaff->get2FABackend())) {
        $fields = array();
        try {
            $form = $bk->getInputForm(array());
            foreach ($form->getFields() as $f)
                $fields[] = array('name' => $f->getFormName(), 'label' => (string) $f->get('label'), 'hint' => (string) $f->get('hint'));
        } catch (Exception $x) { }
        $out['twofa'] = array('fields' => $fields);
        $out['message'] = __('Authentication Required');
    } else {
        // optional bot check (for example the Cloudflare Turnstile plugin) draws its own widget
        ob_start();
        Signal::send('login.challenge.render', 'agent');
        $out['challenge'] = (string) ob_get_clean();
        foreach ((array) StaffAuthenticationBackend::getExternal() as $bk) {
            ob_start();
            $bk->renderExternalLink();
            $out['external'][] = (string) ob_get_clean();
        }
    }
    si_json($out);
}

if ($route === 'login') {
    si_post();
    $errors = array();
    $username = trim((string) (isset($_POST['userid']) ? $_POST['userid'] : ''));
    $passwd = is_string(isset($_POST['passwd']) ? $_POST['passwd'] : null) ? substr($_POST['passwd'], 0, 128) : '';
    // Optional bot check before any password is tried
    $challenge = array('scope' => 'agent', 'error' => null);
    Signal::send('login.challenge.verify', null, $challenge);
    if (!$challenge['error']
            && Validator::is_userid($username, $errors['err'], false)
            && ($user = StaffAuthenticationBackend::process($username, $passwd, $errors))) {
        if ($user->isValid())
            si_done(si_dest());
        // signed in as far as the password goes, but a second step is pending
        session_write_close();
        si_json(array('status' => 'twofa'));
    }
    si_json(array('message' => $challenge['error'] ?: ($errors['err'] ?: __('Invalid login')),
        'showReset' => !$challenge['error'] && $cfg->allowPasswordReset()), 401);
}

if ($route === 'twofa') {
    si_post();
    if (!($thisstaff && $thisstaff->is2FAPending() && ($auth = $thisstaff->get2FABackend())))
        si_json(array('message' => __('Authentication Required'), 'reload' => true), 401);
    try {
        $form = $auth->getInputForm($_POST);
        if ($form->isValid() && $auth->validate($form, $thisstaff))
            si_done(si_dest());
    } catch (ExpiredOTP $ex) {
        // expired or too many attempts: start again
        $thisstaff->logOut();
        si_json(array('message' => __('Invalid Code'), 'reload' => true), 401);
    }
    si_json(array('message' => __('Invalid Code')), 401);
}

if ($route === 'resetmail') {
    si_post();
    if (!$cfg->allowPasswordReset())
        si_json(array('message' => __('Password resets are disabled')), 403);
    $start = microtime(true);
    $userid = is_string(isset($_POST['userid']) ? $_POST['userid'] : null) ? $_POST['userid'] : '';
    $msg = '';
    if ($userid !== '' && Validator::is_userid($userid) && ($staff = Staff::lookup($userid))) {
        if (!$staff->hasPassword()
                || (($bk = $staff->getAuthBackend()) && !($bk instanceof osTicketStaffAuthentication)))
            $msg = __('Unable to reset password. Contact your administrator');
        else
            $staff->sendResetEmail();
    }
    // Take about the same time whether or not the account exists
    $target = 1.4 + random_int(0, 250) / 1000;
    $elapsed = microtime(true) - $start;
    if ($elapsed < $target)
        usleep((int) (($target - $elapsed) * 1000000));
    if ($msg)
        si_json(array('message' => $msg), 422);
    si_json(array('status' => 'sent'));
}

if ($route === 'resetpass') {
    si_post();
    if (!isset($_POST['userid'], $_POST['token']) || !is_string($_POST['userid']) || !is_string($_POST['token']))
        si_json(array('message' => 'Bad request'), 400);
    $errors = array();
    if (StaffAuthenticationBackend::processSignOn($errors))
        si_done(ROOT_PATH.'scp/index.php');
    si_json(array('message' => isset($errors['msg']) ? $errors['msg'] : __('Invalid login')), 401);
}

si_json(array('message' => 'Unknown route'), 404);
