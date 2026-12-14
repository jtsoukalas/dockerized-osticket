<?php
/*********************************************************************
    users.php

    The user directory is a React screen (scp/app); the classic page was
    removed. Old links and bookmarks land here and are sent on.
**********************************************************************/
require('staff.inc.php');

if (!$thisstaff->hasPerm(User::PERM_DIRECTORY))
    Http::redirect('index.php');

$id = (isset($_GET['id']) && ctype_digit((string) $_GET['id'])) ? (int) $_GET['id'] : 0;
Http::redirect(ROOT_PATH.'scp/app/#/users'.($id ? '/user/'.$id : ''));
