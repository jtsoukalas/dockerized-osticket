<?php
/*********************************************************************
    issues.php

    This page is a React screen (scp/app); the classic page was removed.
    Old links and bookmarks land here and are sent on.
**********************************************************************/
require('staff.inc.php');
$id = (int) ($_REQUEST['id'] ?? 0);
$a = $_REQUEST['a'] ?? '';
$to = '#/issues';
if ($a == 'new')
    $to .= '/new';
elseif ($a == 'services')
    $to .= '/services';
elseif ($id)
    $to .= '/'.$id.($a == 'edit' ? '/edit' : '');
Http::redirect(ROOT_PATH.'scp/app/'.$to);
