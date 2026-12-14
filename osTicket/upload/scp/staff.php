<?php
/*********************************************************************
    staff.php

    This page is a React screen (scp/app); the classic page was removed.
    Old links and bookmarks land here and are sent on.
**********************************************************************/
require('admin.inc.php');
$id = (int) ($_REQUEST['id'] ?? 0);
$a = $_REQUEST['a'] ?? '';
if ($a == 'export') Http::redirect(ROOT_PATH.'scp/app-api.php?r=adminagentexport');
$to = '#/admin/agents';
if ($a == 'add') $to .= '/new';
elseif ($id) $to .= '/'.$id;
Http::redirect(ROOT_PATH.'scp/app/'.$to);
