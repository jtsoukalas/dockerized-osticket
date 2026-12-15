<?php
/*********************************************************************
    faq.php

    The FAQ article page is a React screen (scp/app); the classic page was removed.
    Old links, e-mails and bookmarks land here and are sent on.
**********************************************************************/
require('staff.inc.php');
$app = ROOT_PATH.'scp/app/';
$api = ROOT_PATH.'scp/app-api.php';
$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
$cid = isset($_REQUEST['cid']) ? (int) $_REQUEST['cid'] : 0;
$a = isset($_REQUEST['a']) ? $_REQUEST['a'] : '';
if ($id) {
    if ($a === 'print')
        Http::redirect($api.'?r=faqprint&id='.$id);
    Http::redirect($app.'#/kb/faq/'.$id.($a === 'edit' ? '/edit' : ''));
}
if ($a === 'add')
    Http::redirect($app.'#/kb/faq/new'.($cid ? '/'.$cid : ''));
Http::redirect($app.'#/kb'.($cid ? '/cat/'.$cid : ''));
