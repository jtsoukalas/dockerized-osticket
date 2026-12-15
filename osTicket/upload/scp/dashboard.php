<?php
/*********************************************************************
    dashboard.php

    The agent dashboard is a React screen (scp/app); the classic page was
    removed. Old links and bookmarks land here and are sent on.
**********************************************************************/
require('staff.inc.php');
$app = ROOT_PATH.'scp/app/';
// the old statistics export was a form post: send it to the new export link
if (!empty($_POST['export']))
    Http::redirect(ROOT_PATH.'scp/app-api.php?r=dashexport&group='.urlencode($_POST['export'])
        .'&start='.urlencode((string) @$_POST['start']).'&period='.urlencode((string) @$_POST['period']));
Http::redirect($app.'#/dashboard');
