<?php
/*********************************************************************
    app-api.php

    JSON endpoints for the React staff screens (frontend/).

    Unlike api/ (which signs in with an API key), these use the agent's own
    staff session, so what a screen may show is exactly what that agent may
    see in the classic panel. Reading is open to any agent who may see the ticket; posting needs the same permission as the classic page.

        scp/app-api.php?r=queues
        scp/app-api.php?r=ticket&id=1
        POST scp/app-api.php?r=post   {id, kind: reply|note, text, replyTo: all|user|none}
                                      (needs the X-CSRFToken header, same as the classic panel)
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

function app_entry($e) {
    $types = array('M' => 'message', 'R' => 'response', 'N' => 'note');
    $who = $e->getUser() ?: $e->getStaff();
    return array(
        'id' => (int) $e->getId(),
        'type' => $e->isSystem() ? 'system' : (isset($types[$e->type]) ? $types[$e->type] : 'message'),
        'poster' => $who ? (string) $who->getName() : (string) $e->getPoster(),
        'title' => (string) $e->getTitle(),
        'created' => Format::datetime($e->getCreateDate()),
        'edited' => (bool) ($e->flags & ThreadEntry::FLAG_EDITED),
        'attachments' => (int) $e->getNumAttachments(),
        // the same sanitised HTML the classic ticket page shows
        'html' => (string) $e->getBody()->toHtml(),
    );
}

function app_body() {
    $in = json_decode(file_get_contents('php://input'), true);
    return is_array($in) ? $in : array();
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

if ($route === 'ticket') {
    $ticket = isset($_GET['id']) ? Ticket::lookup((int) $_GET['id']) : null;
    if (!$ticket || !$ticket->checkStaffPerm($thisstaff))
        app_json(array('error' => 'ticket', 'message' => __('Access denied. Contact admin if you believe this is in error')), 404);

    $name = function ($o) { return $o ? (string) $o->getName() : null; };
    $status = $ticket->getStatus();
    $priority = $ticket->getPriority();
    $due = $ticket->getEstDueDate();

    $thread = array();
    if (($t = $ticket->getThread())) {
        $entries = $t->getEntries()->order_by('id');
        foreach ($entries as $e)
            $thread[] = app_entry(ThreadEntry::lookup($e->id));
    }

    $assignee = $ticket->getAssignee();
    app_json(array(
        'id' => (int) $ticket->getId(),
        'number' => (string) $ticket->getNumber(),
        'subject' => (string) $ticket->getSubject(),
        'status' => $status ? (string) $status->getName() : null,
        'state' => $status ? (string) $status->getState() : null,
        'priority' => $priority ? (string) (method_exists($priority, 'getDesc') ? $priority->getDesc() : $priority) : null,
        'department' => $name($ticket->getDept()),
        'helpTopic' => $ticket->getHelpTopic() ? (string) $ticket->getHelpTopic() : null,
        'source' => (string) $ticket->getSource(),
        'overdue' => (bool) $ticket->isOverdue(),
        'requester' => array('name' => $name($ticket->getOwner()), 'email' => (string) $ticket->getEmail()),
        'assignee' => $assignee ? (string) $assignee->getName() : null,
        'created' => Format::datetime($ticket->getCreateDate()),
        'updated' => Format::datetime($ticket->getUpdateDate()),
        'due' => $due ? Format::datetime($due) : null,
        'thread' => $thread,
        'can' => array(
            'reply' => (bool) (($role = $ticket->getRole($thisstaff)) && $role->hasPerm(Ticket::PERM_REPLY)),
            'note' => true,
        ),
        'csrf' => $ost->getCSRFToken(),
    ));
}

if ($route === 'post') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST')
        app_json(array('error' => 'method', 'message' => 'POST required'), 405);

    $in = app_body();
    $ticket = !empty($in['id']) ? Ticket::lookup((int) $in['id']) : null;
    if (!$ticket || !$ticket->checkStaffPerm($thisstaff))
        app_json(array('error' => 'ticket', 'message' => __('Access denied. Contact admin if you believe this is in error')), 404);

    $kind = isset($in['kind']) ? $in['kind'] : '';
    // The agent types plain text, so it is stored as a plain-text entry (format "text"): what is typed
    // is shown exactly as typed, and a "<b>" stays the characters < b >.
    $plain = trim((string) (isset($in['text']) ? $in['text'] : ''));
    $body = new TextThreadEntryBody($plain);
    $role = $ticket->getRole($thisstaff);
    $errors = array();

    // ticket locks, as in the classic panel: only one agent writes at a time
    if ($cfg->isTicketLockEnabled()) {
        $lock = $ticket->acquireLock($thisstaff->getId());
        if (!$lock)
            app_json(array('error' => 'locked', 'message' => __('Action Denied. Ticket is locked by someone else!')), 409);
    }

    if ($kind === 'reply') {
        if (!$role || !$role->hasPerm(Ticket::PERM_REPLY))
            app_json(array('error' => 'perm', 'message' => __('Action denied. Contact admin for access')), 403);
        $min = $cfg->getMinStaffReplyChars();
        if ($plain === '')
            $errors['response'] = __('Response required');
        elseif ($min && mb_strlen($plain) < $min)
            $errors['response'] = sprintf(__('Response must be at least %d characters'), $min);
        if (!$errors && Banlist::isBanned($ticket->getEmail()))
            $errors['response'] = __('Email is in banlist. Must be removed to reply.');

        $replyTo = isset($in['replyTo']) && in_array($in['replyTo'], array('all', 'user', 'none')) ? $in['replyTo'] : 'all';
        $vars = array('response' => $body, 'reply-to' => $replyTo, 'files' => array());
        if (!empty($in['statusId']))
            $vars['reply_status_id'] = (int) $in['statusId'];

        $entry = $errors ? null : $ticket->postReply($vars, $errors, $replyTo !== 'none');
        if ($entry && !$errors) {
            $ticket->releaseLock($thisstaff->getId());
            Draft::deleteForNamespace('ticket.response.' . $ticket->getId(), $thisstaff->getId());
            app_json(array('ok' => true, 'entry' => app_entry($entry)));
        }
        app_json(array('error' => 'invalid', 'message' => reset($errors) ?: __('Unable to post the reply.'), 'errors' => $errors), 422);
    }

    if ($kind === 'note') {
        if ($plain === '')
            $errors['note'] = __('Note content is required');
        $title = isset($in['title']) ? trim((string) $in['title']) : '';
        $vars = array('note' => $body, 'title' => $title);
        $entry = $errors ? null : $ticket->postNote($vars, $errors, $thisstaff);
        if ($entry && !$errors) {
            $ticket->releaseLock($thisstaff->getId());
            Draft::deleteForNamespace('ticket.note.' . $ticket->getId(), $thisstaff->getId());
            app_json(array('ok' => true, 'entry' => app_entry($entry)));
        }
        app_json(array('error' => 'invalid', 'message' => reset($errors) ?: __('Unable to post internal note - missing or invalid data.'), 'errors' => $errors), 422);
    }

    app_json(array('error' => 'kind', 'message' => 'kind must be reply or note'), 400);
}

app_json(array('error' => 'route', 'message' => 'Unknown route'), 404);
