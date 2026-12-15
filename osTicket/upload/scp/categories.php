<?php
/*********************************************************************
    categories.php

    The FAQ category list is a React screen (scp/app); the classic page was removed.
    Old links, e-mails and bookmarks land here and are sent on.
**********************************************************************/
require('staff.inc.php');
$app = ROOT_PATH.'scp/app/';
$api = ROOT_PATH.'scp/app-api.php';
$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
$cid = isset($_REQUEST['cid']) ? (int) $_REQUEST['cid'] : 0;
$a = isset($_REQUEST['a']) ? $_REQUEST['a'] : '';
Http::redirect($app.'#/kb/categories'.($id ? '/'.$id : ''));
