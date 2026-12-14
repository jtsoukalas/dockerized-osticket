<?php
/*********************************************************************
    emails.php

    This page is a React screen (scp/app); the classic page was removed.
    Old links and bookmarks land here and are sent on. The one thing still
    handled here is the return from an OAuth2 consent screen
    (do=autho), which starts the provider's authorization.
**********************************************************************/
require('admin.inc.php');
require_once(INCLUDE_DIR.'class.email.php');
$id = (int) ($_REQUEST['id'] ?? 0);
$to = '#/admin/manage/email';
if (($_GET['do'] ?? '') == 'autho') {
    // Lookup external oauth2 backend
    if (($bk = OAuth2AuthorizationBackend::getBackend($_GET['bk'] ?? ''))) {
        $bk->triggerEmailAuth($_GET['bk']);
        exit;
    }
    $_SESSION['::sysmsgs']['error'] = sprintf('%s: %s', __('Unknown Authorization Backend'), __('OAuth2 Plugin must be enabled'));
}
if ($id)
    $to .= '/'.$id;
elseif (($_REQUEST['a'] ?? '') == 'add')
    $to .= '/new';
Http::redirect(ROOT_PATH.'scp/app/'.$to);
