<?php
/*********************************************************************
    issues.php

    Issues and system status (agent side)
**********************************************************************/
require('staff.inc.php');
require_once(INCLUDE_DIR.'class.issue.php');
Issue::ensureSchema();

$errors = array();
$id = (int) ($_REQUEST['id'] ?? 0);
$a = $_REQUEST['a'] ?? '';
$issue = $id ? Issue::get($id) : null;
if ($id && !$issue)
    Http::redirect('issues.php');

if ($_POST) {
    if (!$ost->checkCSRFToken()) {
        Http::response(400, __('Valid CSRF Token Required'));
    }
    $do = $_POST['do'] ?? '';
    switch ($do) {
    case 'create':
        $title = trim($_POST['title'] ?? '');
        if ($title === '')
            $errors['title'] = __('A title is required');
        else {
            $nid = Issue::create($title, trim($_POST['description'] ?? ''),
                $_POST['severity'] ?? 'minor', $thisstaff->getId(),
                (array) ($_POST['services'] ?? array()));
            if (trim($_POST['description'] ?? '') !== '')
                Issue::addUpdate($nid, trim($_POST['description']), true, 'investigating', $thisstaff->getId());
            Http::redirect('issues.php?id='.$nid);
        }
        $a = 'new';
        break;
    case 'update':
        $body = trim($_POST['body'] ?? '');
        $stage = $_POST['stage'] ?? '';
        if ($issue && ($body !== '' || ($stage && $stage != $issue['stage']))) {
            if ($body === '') $body = sprintf(__('Status changed to %s'), Issue::stageLabel($stage));
            Issue::addUpdate($id, $body, !empty($_POST['is_public']), $stage ?: null, $thisstaff->getId());
        }
        Http::redirect('issues.php?id='.$id);
        break;
    case 'service-add':
    case 'service-state':
    case 'service-delete':
        if ($thisstaff->isAdmin()) {
            if ($do == 'service-add' && trim($_POST['name'] ?? '') !== '')
                Issue::addService(trim($_POST['name']), trim($_POST['description'] ?? ''));
            elseif ($do == 'service-state')
                Issue::setServiceState((int) $_POST['service_id'], $_POST['state'] ?? '');
            elseif ($do == 'service-delete')
                Issue::deleteService((int) $_POST['service_id']);
        }
        Http::redirect('issues.php?a=services');
        break;
    }
}

$nav->setTabActive('issues');
$page = 'issues.inc.php';
require(STAFFINC_DIR.'header.inc.php');
require(STAFFINC_DIR.$page);
include(STAFFINC_DIR.'footer.inc.php');
