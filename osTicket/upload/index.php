<?php
/*********************************************************************
    index.php
    The support center home page. The page itself is the React portal
    (include/client/shell.inc.php); client-api.php supplies its data.
**********************************************************************/
require('client.inc.php');
require_once(CLIENTINC_DIR.'shell.inc.php');
client_app_shell();
