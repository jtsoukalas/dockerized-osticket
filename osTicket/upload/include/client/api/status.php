<?php
/*********************************************************************
    include/client/api/status.php

    The public system status page of the React portal: the overview, one
    issue, and subscribing to updates. Included by client-api.php.
**********************************************************************/
if (!defined('OSTCLIENTINC') || !function_exists('cl_json'))
    die('Access Denied');

if ($route === 'status' || $route === 'statussubscribe') {
    if (!Issue::isPublic())
        cl_fail(__('Page not found'), 404);
}

// one issue as the page lists it
function cl_issue_row($i) {
    $u = Issue::latestPublicUpdate($i['id']);
    $svc = array();
    foreach (Issue::issueServices($i['id']) as $s)
        $svc[] = (string) $s['name'];
    return array(
        'id' => (int) $i['id'], 'title' => (string) $i['title'], 'stage' => (string) $i['stage'], 'severity' => (string) $i['severity'],
        'stageLabel' => (string) Issue::stageLabel($i['stage']), 'severityLabel' => (string) Issue::severityLabel($i['severity']),
        'services' => $svc,
        'update' => $u ? (string) $u['body'] : '', 'updated' => $u && $u['created'] ? Format::datetime($u['created']) : '',
        'resolved' => !empty($i['resolved']) ? Format::datetime($i['resolved']) : '',
    );
}

if ($route === 'status') {
    // a message left by a link in an email (confirm or unsubscribe)
    $flash = null;
    if (isset($_SESSION['status_flash'])) {
        $flash = $_SESSION['status_flash'];
        unset($_SESSION['status_flash']);
    }
    if (!empty($_GET['id'])) {
        $issue = Issue::get((int) $_GET['id']);
        if (!$issue)
            cl_fail(__('That issue does not exist.'), 404);
        $iid = (int) $issue['id'];
        $updates = array();
        foreach (Issue::updates($iid) as $u)
            if ($u['is_public'])
                $updates[] = array('stage' => (string) $u['stage'], 'stageLabel' => $u['stage'] ? (string) Issue::stageLabel($u['stage']) : '',
                    'body' => (string) $u['body'], 'created' => Format::datetime($u['created']));
        $row = cl_issue_row($issue);
        $row['created'] = Format::datetime($issue['created']);
        cl_json(array('view' => 'issue', 'issue' => $row, 'updates' => $updates, 'flash' => $flash, 'subscribe' => $issue['stage'] != 'resolved'));
    }

    $services = array();
    foreach (Issue::services() as $sv) {
        $mine = array();
        foreach (Issue::activeForService($sv['id']) as $m)
            $mine[] = array('id' => (int) $m['id'], 'title' => (string) $m['title'], 'stage' => (string) $m['stage'], 'stageLabel' => (string) Issue::stageLabel($m['stage']));
        $services[] = array('id' => (int) $sv['id'], 'name' => (string) $sv['name'], 'description' => (string) $sv['description'],
            'state' => (string) $sv['state'], 'stateLabel' => (string) Issue::stateLabel($sv['state']), 'issues' => $mine);
    }
    $overall = Issue::overall();
    list($active, $unused) = Issue::publicIssues();
    // an open issue always counts as at least "experiencing issues"
    if ($active && $overall == 'operational')
        $overall = 'degraded';
    $range = isset($_GET['range']) && in_array($_GET['range'], array('7', '30', 'all'), true) ? $_GET['range'] : '30';
    $health = array();
    foreach (array_reverse(Issue::dailyHealth(90), true) as $day => $lvl)
        $health[] = array('day' => Format::date($day), 'level' => (int) $lvl);
    $updated = Issue::lastUpdated();
    $svcList = array();
    foreach (Issue::services() as $sv)
        $svcList[] = array('id' => (int) $sv['id'], 'name' => (string) $sv['name']);
    cl_json(array(
        'view' => 'overview', 'overall' => $overall, 'flash' => $flash, 'range' => $range,
        'updated' => $updated ? (string) $updated : '',
        'ago' => $updated ? max(0, time() - strtotime($updated)) : 0,
        'health' => $health, 'services' => $services, 'serviceChoices' => $svcList,
        'active' => array_map('cl_issue_row', (array) $active),
        'history' => array_map('cl_issue_row', (array) Issue::resolvedHistory($range == 'all' ? 0 : (int) $range)),
    ));
}

if ($route === 'statussubscribe') {
    cl_post();
    $in = cl_body();
    $challenge = array('scope' => 'status', 'error' => null);
    Signal::send('login.challenge.verify', null, $challenge);
    if ($challenge['error'])
        cl_fail((string) $challenge['error'], 422);
    $svcs = array();
    foreach ((array) (isset($in['services']) ? $in['services'] : array()) as $s)
        $svcs[] = (int) $s;
    if (!Issue::subscribe(cl_s($in, 'email'), (int) cl_s($in, 'issue'), $svcs))
        cl_fail(__('Please enter a valid email address.'), 422);
    cl_json(array('ok' => true, 'message' => __('Almost done. If that address is valid we have sent a message with a link to confirm your subscription.')));
}

if ($route === 'statuschallenge') {
    // the bot check of the subscribe form, when a plugin provides one
    ob_start();
    Signal::send('login.challenge.render', 'status');
    cl_json(array('challenge' => (string) ob_get_clean()));
}
