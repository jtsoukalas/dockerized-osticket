<?php
/*********************************************************************
    view.php
    Checking the status of a ticket: the page asks for the email address and
    the ticket number. The link in the "access link" email lands here and
    is handled before anything is drawn.
**********************************************************************/
require_once('client.inc.php');
require_once(CLIENTINC_DIR.'shell.inc.php');
$errors = array();

if (isset($_GET['auth'])
        && $thisclient
        && ($u = TicketUser::lookupByToken($_GET['auth']))
        && ($u->getUserId() == $thisclient->getId())
) {
    // the person is signed in already and follows a link for one of their tickets
    if (($bk = $thisclient->getAuthBackend()) instanceof AuthTokenAuthentication)
        $bk->setAuthKey($u, $bk);
    Http::redirect('tickets.php?id='.$u->getTicketId());
}
elseif (isset($_GET['auth']) || isset($_GET['t'])) {
    $user = UserAuthenticationBackend::processSignOn($errors, false);
    if ($user && is_object($user) && $user->getTicketId())
        Http::redirect('tickets.php?id='.$user->getTicketId());
}
if ($thisclient && isset($_GET['id']) && isset($_GET['t']) && is_numeric($_GET['t']))
    Http::redirect('tickets.php?id='.$_GET['id']);
client_app_shell();
