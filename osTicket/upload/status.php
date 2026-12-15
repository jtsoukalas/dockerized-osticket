<?php
/*********************************************************************
    status.php
    The public system status page (React portal), the links in the
    subscription emails, and the heartbeat address the monitoring checks
    call. What changes something before the page is drawn happens here.
**********************************************************************/
require('client.inc.php');
require_once(INCLUDE_DIR.'class.issue.php');
require_once(CLIENTINC_DIR.'shell.inc.php');

$a = isset($_REQUEST['a']) ? $_REQUEST['a'] : '';
if (!Issue::isPublic() && $a != 'beat' && $a != 'unsub')
    Http::response(404, __('Page not found'));

if ($a == 'beat') {
    header('Content-Type: text/plain');
    if (Issue::heartbeat(isset($_REQUEST['t']) ? $_REQUEST['t'] : '')) { echo "ok\n"; }
    else { header('HTTP/1.1 404 Not Found'); echo "unknown token\n"; }
    exit;
}
elseif ($a == 'confirm' || $a == 'unsub') {
    // the result is shown by the page
    $t = isset($_GET['t']) ? $_GET['t'] : '';
    if ($a == 'confirm')
        $_SESSION['status_flash'] = Issue::confirm($t)
            ? array('type' => 'notice', 'text' => __('Your subscription is confirmed. You will get an email when this status changes.'))
            : array('type' => 'error', 'text' => __('This confirmation link is not valid.'));
    else
        $_SESSION['status_flash'] = Issue::unsubscribe($t)
            ? array('type' => 'notice', 'text' => __('You have been unsubscribed.'))
            : array('type' => 'error', 'text' => __('This link is no longer valid. You may already be unsubscribed.'));
    Http::redirect('status.php');
}
elseif ($a == 'history')
    // the old address of the history page: show everything
    Http::redirect('status.php?range=all');
client_app_shell();
