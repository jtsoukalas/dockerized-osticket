<?php
/*********************************************************************
    schedules.php

    This page is a React screen (scp/app); the classic page was removed.
    Old links and bookmarks land here and are sent on.
**********************************************************************/
require('admin.inc.php');
$id = (int) ($_REQUEST['id'] ?? 0);
$to = '#/admin/manage/schedule';
if ($id)
    $to .= '/'.$id;
elseif (($_REQUEST['a'] ?? '') == 'add')
    $to .= '/new';
Http::redirect(ROOT_PATH.'scp/app/'.$to);
