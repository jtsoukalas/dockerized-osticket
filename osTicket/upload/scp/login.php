<?php
/*********************************************************************
    login.php

    The sign-in screen is a React page (scp/app); the classic page was
    removed. Old links and bookmarks land here and are sent on. Single
    sign-on backends and the "?do=ext" links still start here, because
    they have to run before anything is drawn. The password itself is
    checked by signin-api.php.
**********************************************************************/
require_once('../main.inc.php');
if (!defined('INCLUDE_DIR')) die('Fatal Error. Kwaheri!');

TextDomain::configureForUser();
require_once(INCLUDE_DIR.'class.staff.php');
require_once(INCLUDE_DIR.'class.csrf.php');

$thisstaff = StaffAuthenticationBackend::getUser();
$dest = $_SESSION['_staff']['auth']['dest'] ?? null;
$dest = ($dest && (!strstr($dest, 'login.php') && !strstr($dest, 'ajax.php'))) ? $dest : 'index.php';
$errors = array();

if (isset($_GET['do']) && $_GET['do'] == 'ext') {
    // an external backend (for example single sign-on) starts here
    if (($bk = StaffAuthenticationBackend::getBackend($_GET['bk'] ?? '')))
        $bk->triggerAuth();
}
elseif (!$thisstaff || !($thisstaff->getId() || $thisstaff->isValid())) {
    // single sign-on backends may sign the agent in without a form
    if (($user = StaffAuthenticationBackend::processSignOn($errors, false))
            && ($user instanceof StaffSession)) {
        session_write_close();
        Http::redirect($dest);
    }
}
elseif ($thisstaff->isValid()) {
    session_write_close();
    Http::redirect($dest);
}
Http::redirect(ROOT_PATH.'scp/app/#/login');
