<?php
/*********************************************************************
    login.php
    Signing in. React portal page; the password is checked by
    client-api.php. Single sign-on backends start here, because they have
    to run before anything is drawn.
**********************************************************************/
require_once('client.inc.php');
if (!defined('INCLUDE_DIR')) die('Fatal Error');
require_once(INCLUDE_DIR.'class.client.php');
require_once(INCLUDE_DIR.'class.ticket.php');
require_once(CLIENTINC_DIR.'shell.inc.php');
$errors = array();

if (isset($_GET['do']) && $_GET['do'] == 'ext') {
    // an external backend starts here
    if (($bk = UserAuthenticationBackend::getBackend(isset($_GET['bk']) ? $_GET['bk'] : '')) && ($result = $bk->triggerAuth())
            && $result instanceof AccessDenied)
        $_SESSION['_client']['auth']['msg'] = $result->getMessage();
}
elseif (!$_POST && ($user = UserAuthenticationBackend::processSignOn($errors, false))) {
    if ($user instanceof TicketUser && $user->getTicketId()) {
        session_write_close();
        Http::redirect('tickets.php?id='.$user->getTicketId());
    }
    elseif ($user instanceof ClientCreateRequest) {
        if ($cfg && $cfg->isClientRegistrationEnabled()) {
            if ($user->attemptAutoRegister()) {
                session_write_close();
                Http::redirect('tickets.php');
            }
            // the registration page starts with what the service knows about the person
            $_SESSION['_client']['registration_info'] = array_intersect_key($user->getInfo(), array('email' => 1, 'name' => 1));
            $info = $user->getInfo();
            if (isset($info['email']) && is_string($info['email']) && Validator::is_email($info['email']))
                $_SESSION['_client']['registration_import'] = array(
                    'token' => Misc::randCode(48), 'backend' => $user->getBackend()->getBkId(), 'username' => $user->getUsername(),
                    'email' => $info['email'], 'expires' => time() + 900);
            session_write_close();
            Http::redirect('account.php?do=import');
        }
        $_SESSION['_client']['auth']['msg'] = __('Access Denied. Contact your help desk administrator to have an account registered for you');
    }
    elseif ($user instanceof AuthenticatedUser) {
        $dest = isset($_SESSION['_client']['auth']['dest']) ? $_SESSION['_client']['auth']['dest'] : '';
        unset($_SESSION['_client']['auth']['dest']);
        if (empty($dest) || strpos($dest, 'login.php') !== false || preg_match('~^[a-z][a-z0-9+.-]*:|^//~i', $dest))
            $dest = 'tickets.php';
        session_write_close();
        Http::redirect($dest);
    }
}
client_app_shell();
