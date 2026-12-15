<?php
/*********************************************************************
    app-upgrade.php

    The upgrade wizard for the React panel. Required from app-api.php for
    the routes that start with "upgrade". While a database upgrade is
    pending these are the only routes staff.inc.php lets through.

        upgradestate          GET   where the wizard is, and what the screen needs to show it
        upgradeprereq         POST  the "Start Upgrade Now" button: check the requirements
        upgradestep           POST  apply the next patch or task; the screen calls it until it says "done"
**********************************************************************/
if (!defined('OSTSCPINC') || !$thisstaff)
    die('Access Denied');
if (!$thisstaff->isAdmin())
    app_json(array('error' => 'denied', 'message' => __('Access Denied')), 403);

require_once INCLUDE_DIR.'class.upgrader.php';

function up_errors($u) {
    $out = array();
    $e = $u->getErrors();
    if (is_array($e)) {
        if (!empty($e['err'])) $out[] = (string) $e['err'];
        unset($e['err']);
        foreach ($e as $m) $out[] = (string) $m;
    }
    return $out;
}

function up_state($u, &$notice) {
    global $ost, $cfg;
    $notice = '';
    switch (strtolower((string) $u->getState())) {
    case 'aborted': return 'aborted';
    case 'upgrade': return 'upgrade';
    case 'done': return 'done';
    }
    if ($u->isAborted()) return 'aborted';
    if (!strcasecmp(basename(CONFIG_FILE), 'settings.php')) return 'rename';
    if (!$ost->isUpgradePending()) {
        $notice = sprintf(__('Nothing to do! System already upgraded to %s with no pending patches to apply.'), $ost->getVersion());
        return 'nothing';
    }
    if (!$u->isUpgradable()) {
        $notice = sprintf(__('The upgrader does NOT support upgrading from the current patch [%s]!'), $cfg->getSchemaSignature());
        return 'unsupported';
    }
    return 'prereq';
}

$u = new Upgrader(TABLE_PREFIX, UPGRADE_DIR.'streams/');

if ($route === 'upgradestate') {
    $state = up_state($u, $notice);
    $patches = array();
    if ($state === 'upgrade' || $state === 'prereq') {
        foreach ((array) $u->getPatches() as $p) {
            $i = $u->readPatchInfo($p);
            $patches[] = array('version' => (string) $i['version'], 'title' => (string) ($i['title'] ?? ''));
        }
    }
    $stream = $u->getCurrentStream();
    app_json(array(
        'state' => $state,
        'notice' => $notice,
        'errors' => $state === 'aborted' ? up_errors($u) : array(),
        'version' => THIS_VERSION,
        'stream' => $stream ? (string) $stream->name : '',
        'action' => $state === 'upgrade' && $stream ? (string) $u->getNextAction() : '',
        'patches' => $patches,
        'checks' => array(
            array('ok' => version_compare(PHP_VERSION, SetupWizard::getPHPVersion()) >= 0, 'label' => sprintf(__('%s or later'), 'PHP v'.SetupWizard::getPHPVersion()), 'have' => PHP_VERSION),
            array('ok' => extension_loaded('mysqli'), 'label' => __('MySQLi extension for PHP'), 'have' => extension_loaded('mysqli') ? __('module loaded') : __('missing!')),
            array('ok' => version_compare(db_version(), SetupWizard::getMySQLVersion()) >= 0, 'label' => sprintf(__('%s or later'), 'MySQL v'.SetupWizard::getMySQLVersion()), 'have' => db_version()),
        ),
        'csrf' => $ost->getCSRFToken(),
    ));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST')
    app_json(array('error' => 'method', 'message' => 'POST required'), 405);

if ($route === 'upgradeprereq') {
    $err = '';
    if ($u->isAborted()) $err = __('Upgrade aborted due to errors. Any errors at this stage are fatal.');
    elseif (!$ost->isUpgradePending()) $err = __('Nothing to do! System already upgraded to the current version');
    elseif (!$u->isUpgradable()) $err = __('The upgrader does NOT support upgrading from the current version!');
    elseif (!$u->check_prereq()) $err = __('Minimum requirements not met! Refer to Release Notes for more information');
    elseif (!strcasecmp(basename(CONFIG_FILE), 'settings.php')) $err = __('Config file rename required to continue!');
    if ($err)
        app_json(array('error' => 'invalid', 'message' => $err), 422);
    $u->setState('upgrade');
    app_json(array('ok' => true));
}

if ($route === 'upgradestep') {
    // one slice of work; the screen calls this again until the answer is "done" or "aborted"
    $aborted = function () use ($u) {
        return app_json(array('status' => 'aborted', 'errors' => up_errors($u)));
    };
    // only after the wizard was started with "Start Upgrade Now"; "done" creates the upgrade ticket
    if (strcasecmp((string) $u->getState(), 'upgrade') && !$u->isAborted())
        app_json(array('error' => 'state', 'message' => __('Unknown action')), 409);
    if ($u->isAborted())
        $aborted();
    if ($u->getTask() && $u->doTask())
        app_json(array('status' => 'more', 'action' => (string) $u->getNextAction()));
    if ($ost->isUpgradePending()) {
        if ($u->isUpgradable()) {
            $version = $u->getNextVersion();
            if ($u->upgrade())
                app_json(array('status' => 'more', 'action' => sprintf(__('Upgraded to %s ... post-upgrade checks!'), $version)));
        } else {
            $u->abort(sprintf(__('Upgrade Failed: Invalid or wrong hash [%s]'), $ost->getDBSignature()));
        }
    } else {
        $u->setState('done');
        $_SESSION['ost_upgrader'] = null;
        app_json(array('status' => 'done'));
    }
    if ($u->isAborted() || $u->getErrors())
        $aborted();
    app_json(array('status' => 'more', 'action' => (string) $u->getNextAction()));
}

app_json(array('error' => 'route', 'message' => 'Unknown route'), 404);
