<?php
/*********************************************************************
    pwreset.php
    Password reset. React portal page: the form asks for the mail and the
    new password. The link in the mail lands here, and what must happen
    before anything is drawn (confirming a new account, signing in with the
    link) happens here too.
**********************************************************************/
require_once('client.inc.php');
if (!defined('INCLUDE_DIR')) die('Fatal Error');
require_once(INCLUDE_DIR.'class.client.php');
require_once(CLIENTINC_DIR.'shell.inc.php');

if (!empty($_GET['token']) && is_string($_GET['token'])) {
    $_config = new Config('pwreset');
    if (!($ts = $_config->lastModified($_GET['token']))
            || ($ost->getConfig()->getPwResetWindow() < (time() - strtotime($ts))))
        Http::redirect('index.php');
    if (($id = $_config->get($_GET['token']))
            && ($acct = ClientAccount::lookup(array('user_id' => substr($id, 1))))) {
        if (!$acct->isConfirmed()) {
            // the link in the mail that follows a registration: confirm, sign in, and ask for a password
            $acct->confirm();
            ModelInstanceManager::uncache($acct);
            $errors = array();
            if (UserAuthenticationBackend::processSignOn($errors)) {
                if ($acct->hasPassword() && !$acct->get('backend')) {
                    $acct->cancelResetTokens();
                }
                else {
                    $_SESSION['_client']['reset-token'] = $_GET['token'];
                    $acct->forcePasswdReset();
                }
                Http::redirect('account.php?confirmed');
            }
        }
    }
    elseif (!$id || !User::lookup($id))
        Http::redirect('index.php');
}
client_app_shell();
