<?php
/*********************************************************************
    emailsettings.php

    This page is a React screen (scp/app); the classic page was removed.
    Old links and bookmarks land here and are sent on.
**********************************************************************/
require('admin.inc.php');
Http::redirect(ROOT_PATH.'scp/app/#/admin/manage/setemails');
