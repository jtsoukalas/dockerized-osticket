<?php
/*********************************************************************
    audits.php

    The audit logs (Help Desk Audit plugin) are a React screen (scp/app,
    see app-audit.php); the classic page was removed. Old links and
    bookmarks land here and are sent on.
**********************************************************************/
require('admin.inc.php');
Http::redirect(ROOT_PATH.'scp/app/#/admin/audits');
