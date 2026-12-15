<?php
/*********************************************************************
    admin-upload.php

    The Asset Manager is a React screen (scp/app, see app-assets.php); the
    classic page was removed. Old links and bookmarks land here and are
    sent on.
**********************************************************************/
require_once 'admin.inc.php';
Http::redirect(ROOT_PATH.'scp/app/#/admin/assets');
