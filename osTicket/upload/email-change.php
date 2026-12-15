<?php
/*********************************************************************
    email-change.php
    Asking for a new email address, and confirming it from the link in the
    email. React portal page; the work is done by client-api.php.
**********************************************************************/
require('client.inc.php');
require_once(CLIENTINC_DIR.'shell.inc.php');
// the page that holds a confirmation link does not tell where it came from
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
client_app_shell();
