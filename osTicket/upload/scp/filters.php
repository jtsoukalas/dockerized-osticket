<?php
/*********************************************************************
    filters.php

    This page is a React screen (scp/app); the classic page was removed.
    Old links and bookmarks land here and are sent on. The system ban
    list is a screen of its own (banlist.php forwards to it).
**********************************************************************/
require('admin.inc.php');
require_once(INCLUDE_DIR.'class.filter.php');
$id = (int) ($_REQUEST['id'] ?? 0);
if ($id && ($f = Filter::lookup($id)) && $f->isSystemBanlist())
    Http::redirect('banlist.php');
$to = '#/admin/manage/filter';
if ($id)
    $to .= '/'.$id;
elseif (($_REQUEST['a'] ?? '') == 'add')
    $to .= '/new';
Http::redirect(ROOT_PATH.'scp/app/'.$to);
