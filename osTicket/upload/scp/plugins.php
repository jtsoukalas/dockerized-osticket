<?php
/*********************************************************************
    plugins.php

    This page is a React screen (scp/app); the classic page was removed.
    Old links and bookmarks land here and are sent on.
**********************************************************************/
require('admin.inc.php');
$id = (int) ($_REQUEST['id'] ?? 0);
$xid = (int) ($_REQUEST['xid'] ?? 0);
$a = $_REQUEST['a'] ?? '';
$to = '#/admin/manage/plugin';
if ($id) {
    $to .= '/'.$id;
    if ($xid) $to .= '/instance/'.$xid;
    elseif ($a == 'add-instance') $to .= '/instance/new';
}
Http::redirect(ROOT_PATH.'scp/app/'.$to);
