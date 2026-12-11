<?php
/*********************************************************************
    status.php

    Public system status page: service states, active and recent issues.
    Only public updates are ever shown here.
**********************************************************************/
require_once('client.inc.php');
define('CLIENTINC_DIR', INCLUDE_DIR.'client/');
define('OSTCLIENTINC', TRUE);
require_once(INCLUDE_DIR.'class.issue.php');
Issue::ensureSchema();

$nav = new UserNav();
$nav->setActiveNav('system-status');

require CLIENTINC_DIR.'header.inc.php';
require CLIENTINC_DIR.'status.inc.php';
require CLIENTINC_DIR.'footer.inc.php';
