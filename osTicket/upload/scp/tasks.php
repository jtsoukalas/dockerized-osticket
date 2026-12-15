<?php
/*********************************************************************
    tasks.php

    The task list and the task pages are React screens (scp/app); the
    classic pages were removed. Old links, e-mails and bookmarks land
    here and are sent on.
**********************************************************************/
require('staff.inc.php');
require_once(INCLUDE_DIR.'class.task.php');

$app = ROOT_PATH.'scp/app/';
$api = ROOT_PATH.'scp/app-api.php';
$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
$a = isset($_REQUEST['a']) ? $_REQUEST['a'] : '';

if ($id) {
    $task = Task::lookup($id);
    if (!$task || !$task->checkStaffPerm($thisstaff)) {
        Messages::error(__('Access denied. Contact admin if you believe this is in error'));
        Http::redirect($app.'#/tasks');
    }
    if ($a === 'print')
        Http::redirect($api.'?r=taskprint&id='.$id.(!empty($_REQUEST['psize']) ? '&psize='.rawurlencode($_REQUEST['psize']) : ''));
    Http::redirect($app.'#/tasks/task/'.$id);
}

if ($a === 'export')
    Http::redirect($api.'?r=tasklist&export=1');

$status = isset($_GET['status']) ? $_GET['status'] : '';
Http::redirect($app.'#/tasks'.(in_array($status, array('assigned', 'overdue', 'closed'), true) ? '/'.$status : ''));
