<?php
/*********************************************************************
    upgrade.php

    The upgrade wizard is a React screen (scp/app, see app-upgrade.php);
    the classic wizard was removed. Old links and bookmarks land here and
    are sent on.
**********************************************************************/
require_once 'admin.inc.php';
Http::redirect(ROOT_PATH.'scp/app/#/upgrade');
