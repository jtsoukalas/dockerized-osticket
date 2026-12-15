<?php
/*********************************************************************
    account.php
    Registering for an account (and, when signed in, the profile). React
    portal page; the account is made by client-api.php.
**********************************************************************/
require 'client.inc.php';
require_once(CLIENTINC_DIR.'shell.inc.php');
if (!$cfg || !$cfg->isClientRegistrationEnabled())
    Http::redirect('index.php');
client_app_shell();
