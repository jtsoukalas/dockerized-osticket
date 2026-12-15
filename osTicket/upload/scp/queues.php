<?php
/*********************************************************************
    queues.php

    The ticket queue editor is a React screen (scp/app); the classic page
    was removed. Old links and bookmarks land here and are sent on.
**********************************************************************/
require('admin.inc.php');
$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
$a = isset($_REQUEST['a']) ? strtolower((string) $_REQUEST['a']) : '';
$url = ROOT_PATH.'scp/app/#/admin/manage/queueedit/';
if ($id && $a == 'sub') $url .= 'new/sub/'.$id;
elseif ($id && $a == 'clone') $url .= 'new/clone/'.$id;
elseif ($id) $url .= $id;
elseif ($a == 'add') $url .= 'new';
else $url = ROOT_PATH.'scp/app/#/admin/manage/settickets';
Http::redirect($url);
