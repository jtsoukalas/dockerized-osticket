<?php
/*********************************************************************
    open.php
    Opening a new ticket. React portal page; the ticket is created by
    client-api.php.
**********************************************************************/
require('client.inc.php');
require_once(CLIENTINC_DIR.'shell.inc.php');

// where signing in is required, the page asks for it before anything is typed
if ($cfg->isClientLoginRequired()) {
    if ($cfg->getClientRegistrationMode() == 'disabled')
        Http::redirect('view.php');
    elseif (!$thisclient)
        require_once 'secure.inc.php';
    elseif ($thisclient->isGuest())
        Http::redirect('login.php');
}
client_app_shell();
