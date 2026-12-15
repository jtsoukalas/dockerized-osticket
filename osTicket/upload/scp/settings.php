<?php
/*********************************************************************
    settings.php

    Every settings tab is a React screen (scp/app); the classic pages were
    removed. Old links and bookmarks land here and are sent on.
**********************************************************************/
require('admin.inc.php');
$to = array('pages' => 'setpages', 'system' => 'setsystem', 'tickets' => 'settickets', 'tasks' => 'settasks', 'agents' => 'setagents',
    'users' => 'setusers', 'kb' => 'setkb', 'webhooks' => 'webhook');
$t = isset($_REQUEST['t']) ? (string) $_REQUEST['t'] : 'system';
$res = isset($to[$t]) ? $to[$t] : 'setsystem';
$url = ROOT_PATH.'scp/app/#/admin/manage/'.$res;
if ($res === 'webhook') {
    if (!empty($_REQUEST['id'])) $url .= '/'.(int) $_REQUEST['id'];
    elseif (isset($_REQUEST['a']) && $_REQUEST['a'] == 'add') $url .= '/new';
}
Http::redirect($url);
