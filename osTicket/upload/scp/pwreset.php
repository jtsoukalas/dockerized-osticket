<?php
/*********************************************************************
    pwreset.php

    The password reset screens are React pages (scp/app); the classic
    pages were removed. The link in the reset email still points here: it
    is checked and sent on. Sending the email and setting the new password
    are done by signin-api.php.
**********************************************************************/
require_once('../main.inc.php');
if (!defined('INCLUDE_DIR')) die('Fatal Error. Kwaheri!');

TextDomain::configureForUser();
require_once(INCLUDE_DIR.'class.staff.php');
require_once(INCLUDE_DIR.'class.csrf.php');

if (!empty($_GET['token']) && is_string($_GET['token'])) {
    $_config = new Config('pwreset');
    if (($id = $_config->get($_GET['token']))
            && is_numeric($id)
            && ($staff = Staff::lookup((int) $id))
            && ($cfg->allowPasswordReset() || !$staff->hasPassword()))
        Http::redirect(ROOT_PATH.'scp/app/#/reset/'.rawurlencode($_GET['token']));
    Http::redirect('index.php');
}
if (!$cfg->allowPasswordReset()) {
    $_SESSION['_staff']['auth']['msg'] = __('Password resets are disabled');
    Http::redirect('index.php');
}
Http::redirect(ROOT_PATH.'scp/app/#/reset');
