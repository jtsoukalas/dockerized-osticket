<?php
/*********************************************************************
    status.php

    Public system status: overview, history, single issue and email
    subscriptions (double opt-in). Only public updates are ever shown.
**********************************************************************/
require_once('client.inc.php');
define('CLIENTINC_DIR', INCLUDE_DIR.'client/');
define('OSTCLIENTINC', TRUE);
require_once(INCLUDE_DIR.'class.issue.php');
Issue::ensureSchema();

if (!Issue::isPublic() && ($_REQUEST['a'] ?? '') != 'beat' && ($_REQUEST['a'] ?? '') != 'unsub') {
    // switched off by an administrator: behave as if the page does not exist
    Http::response(404, __('Page not found'));
}

$view = 'overview';
$notice = $error = null;
$a = $_REQUEST['a'] ?? '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $a == 'subscribe') {
    // Optional bot check (e.g. Cloudflare Turnstile plugin) before anything is sent
    $challenge = array('scope' => 'status', 'error' => null);
    Signal::send('login.challenge.verify', null, $challenge);
    if (!$ost->checkCSRFToken())
        $error = __('Your session expired. Please try again.');
    elseif ($challenge['error'])
        $error = $challenge['error'];
    elseif (Issue::subscribe($_POST['email'] ?? '', (int) ($_POST['issue'] ?? 0), $_POST['services'] ?? array()))
        // same answer whether or not the address was known
        $notice = __('Almost done. If that address is valid we have sent a message with a link to confirm your subscription.');
    else
        $error = __('Please enter a valid email address.');
    $view = !empty($_POST['issue']) ? 'issue' : 'overview';
    $_GET['id'] = (int) ($_POST['issue'] ?? 0);
}
elseif ($a == 'confirm') {
    $view = 'message';
    if (Issue::confirm($_GET['t'] ?? ''))
        $notice = __('Your subscription is confirmed. You will get an email when this status changes.');
    else
        $error = __('This confirmation link is not valid.');
}
elseif ($a == 'unsub') {
    $view = 'message';
    if (Issue::unsubscribe($_GET['t'] ?? ''))
        $notice = __('You have been unsubscribed.');
    else
        $error = __('This link is no longer valid. You may already be unsubscribed.');
}
elseif ($a == 'beat') {
    // heartbeat from a monitored system; the token is the credential
    header('Content-Type: text/plain');
    if (Issue::heartbeat($_REQUEST['t'] ?? '')) { echo "ok\n"; }
    else { header('HTTP/1.1 404 Not Found'); echo "unknown token\n"; }
    exit;
}
elseif ($a == 'history') // old address of the history page: show everything
    $_GET['range'] = 'all';

if (!empty($_GET['id']) && $view != 'message') {
    $issue = Issue::get((int) $_GET['id']);
    if ($issue) $view = 'issue';
    elseif ($view == 'issue') $view = 'overview';
    else { header('HTTP/1.1 404 Not Found'); $error = __('That issue does not exist.'); $view = 'message'; }
}

$nav = new UserNav();
$nav->setActiveNav('system-status');

require CLIENTINC_DIR.'header.inc.php';
require CLIENTINC_DIR.'status.inc.php';
require CLIENTINC_DIR.'footer.inc.php';
