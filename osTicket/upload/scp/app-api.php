<?php
/*********************************************************************
    app-api.php

    JSON endpoints for the React staff screens (frontend/).

    Unlike api/ (which signs in with an API key), these use the agent's own
    staff session, so what a screen may show is exactly what that agent may
    see in the classic panel. Everything is read-only for now.

        scp/app-api.php?r=queues
        scp/app-api.php?r=tickets&queue=1&p=1[&sort=qs-3&dir=0][&filter=...]

    Errors come back as JSON: {"error": "..."} with the HTTP status set.
**********************************************************************/

// an expired session must answer 401 JSON, not redirect to the login page
function staffLoginPage($msg) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(401);
    echo json_encode(array('error' => 'auth', 'message' => (string) $msg));
    exit;
}
define('AJAX_REQUEST', 1);

require('staff.inc.php');
require_once(INCLUDE_DIR.'class.ticket.php');
require_once(INCLUDE_DIR.'class.dept.php');
require_once(INCLUDE_DIR.'class.filter.php');
require_once(INCLUDE_DIR.'class.dynamic_forms.php');

function app_json($data, $status = 200) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// rendered cell (HTML from the queue column) as plain text
function app_text($html) {
    return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8')));
}

// [queue, [children...]] pairs from getHierarchicalQueues() as a nested list
function app_queue_nodes($pairs) {
    $out = array();
    foreach ($pairs as $pair) {
        list($q, $children) = $pair;
        $out[] = array(
            'id' => (int) $q->getId(),
            'name' => $q->getName(),
            'children' => app_queue_nodes($children),
        );
    }
    return $out;
}

function app_queue_tree($staff) {
    return app_queue_nodes(CustomQueue::getHierarchicalQueues($staff));
}

$route = isset($_GET['r']) ? $_GET['r'] : '';

if ($route === 'queues') {
    app_json(array('queues' => app_queue_tree($thisstaff)));
}

if ($route === 'tickets') {
    $queue = null;
    if (isset($_GET['queue']) && (int) $_GET['queue'])
        $queue = SavedQueue::lookup((int) $_GET['queue']);
    if (!$queue && ($qid = $cfg->getDefaultTicketQueueId()))
        $queue = SavedQueue::lookup($qid);
    if (!$queue) {
        $tree = CustomQueue::getHierarchicalQueues($thisstaff);
        if ($tree) list($queue,) = $tree[0];
    }
    if (!$queue)
        app_json(array('error' => 'queue', 'message' => 'No queue'), 404);

    $quick = isset($_GET['filter']) ? $_GET['filter'] : null;
    $tickets = $queue->getQuery(false, $quick);

    // same visibility rules as the classic list
    if (!$queue->ignoreVisibilityConstraints($thisstaff) || $queue->isAQueue() || $queue->isASubQueue())
        $tickets->filter($thisstaff->getTicketsVisibility());
    if ($queue->isAQueue() || $queue->isASubQueue())
        $tickets->filter(Q::any(array('ticket_pid' => null, 'flags__hasbit' => TICKET::FLAG_LINKED)));

    TicketForm::ensureDynamicDataView();
    $columns = $queue->getColumns();

    // sorting: a queue sort ("qs-N") or the queue's default
    $dir = isset($_GET['dir']) ? (int) $_GET['dir'] : 0;
    $sortApplied = false;
    if (isset($_GET['sort']) && strpos($_GET['sort'], 'qs-') === 0
            && ($qs = QueueSort::lookup((int) substr($_GET['sort'], 3)))) {
        $qs->applySort($tickets, $dir);
        $sortApplied = true;
    } elseif (($qs = $queue->getDefaultSort())) {
        $qs->applySort($tickets, $dir);
        $sortApplied = true;
    }
    if (!$sortApplied)
        $tickets->order_by('-created');

    $page = isset($_GET['p']) && is_numeric($_GET['p']) ? max(1, (int) $_GET['p']) : 1;
    $total = $tickets->count();
    $pageNav = new Pagenate($total, $page, PAGE_LIMIT);
    $tickets = $pageNav->paginateSimple($tickets);
    $tickets->distinct('ticket_id');

    $cols = array();
    foreach ($columns as $C)
        $cols[] = array(
            'id' => (int) $C->id,
            'heading' => $C->getLocalHeading(),
            'kind' => preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $C->primary)),
        );

    $rows = array();
    foreach ($tickets as $T) {
        $cells = array();
        foreach ($columns as $C) {
            list($contents,) = $C->render($T);
            $cells[] = app_text($contents);
        }
        $rows[] = array(
            'id' => (int) $T['ticket_id'],
            'number' => (string) $T['number'],
            'subject' => (string) $T['cdata__subject'],
            'source' => strtolower((string) $T['source']),
            'overdue' => (bool) $T['isoverdue'],
            'threads' => (int) $T['_thread_count'],
            'attachments' => (int) $T['_att_count'],
            'locked' => (bool) $T['_locked'],
            'cells' => $cells,
        );
    }

    $sorts = array();
    foreach ($queue->getSortOptions() as $s)
        $sorts[] = array('id' => 'qs-'.$s->id, 'name' => $s->getName());

    app_json(array(
        'queue' => array('id' => (int) $queue->getId(), 'name' => $queue->getName()),
        'total' => (int) $total,
        'page' => (int) $page,
        'pageSize' => (int) PAGE_LIMIT,
        'columns' => $cols,
        'rows' => $rows,
        'sorts' => $sorts,
        'canManage' => (bool) $thisstaff->hasPerm(Ticket::PERM_CLOSE, false),
    ));
}

app_json(array('error' => 'route', 'message' => 'Unknown route'), 404);
