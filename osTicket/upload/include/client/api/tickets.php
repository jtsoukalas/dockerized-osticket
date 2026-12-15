<?php
/*********************************************************************
    include/client/api/tickets.php

    The tickets of the React portal: the list, one ticket with its
    thread, replying, editing, and opening a new ticket. Included by
    client-api.php.
**********************************************************************/
if (!defined('OSTCLIENTINC') || !function_exists('cl_json'))
    die('Access Denied');

// the files a person sent belong to the message they came with
function cl_attach($entry, $files) {
    $stored = array();
    foreach ($files as $f)
        if (($AF = AttachmentFile::create($f)))
            $stored[] = array('id' => $AF->getId(), 'file' => $AF, 'name' => $f['name'], 'inline' => false);
    if ($stored && $entry)
        $entry->createAttachments($stored);
}

// a ticket the signed-in person may see, or fail
function cl_ticket($id) {
    $client = cl_user();
    if ($client->isGuest())
        $id = $client->getTicketId();
    // a generic message on purpose: do not tell which numbers exist
    if (!($ticket = Ticket::lookup((int) $id)) || !$ticket->checkUserAccess($client))
        cl_fail(__('Unknown or invalid ticket ID.'), 404);
    return $ticket;
}

if ($route === 'tickets') {
    $client = cl_user();
    if ($client->isGuest())
        cl_json(array('guestTicket' => (int) $client->getTicketId()));
    $q = $_GET;
    $keywords = trim((string) (isset($q['keywords']) ? $q['keywords'] : ''));
    $topicId = (int) (isset($q['topic_id']) ? $q['topic_id'] : 0);
    $status = isset($q['status']) && strtolower($q['status']) === 'closed' ? 'closed' : 'open';
    $org = $client->canSeeOrgTickets();

    if ($keywords !== '')
        $open = $closed = -1;
    elseif ($topicId) {
        $open = $client->getNumTopicTicketsInState($topicId, 'open', $org);
        $closed = $client->getNumTopicTicketsInState($topicId, 'closed', $org);
    }
    else {
        $open = $client->getNumOpenTickets($org);
        $closed = $client->getNumClosedTickets($org);
    }

    $sorts = array('id' => 'number', 'subject' => 'cdata__subject', 'status' => 'status__name', 'dept' => 'dept__name', 'date' => 'created');
    $sort = isset($q['sort']) && isset($sorts[strtolower($q['sort'])]) ? strtolower($q['sort']) : 'date';
    $asc = isset($q['order']) && strtoupper($q['order']) === 'ASC';

    $tickets = Ticket::objects();
    $basic = Ticket::objects();
    if ($topicId)
        $basic = $basic->filter(array('topic_id' => $topicId));
    $basic->filter(array('status__state' => $status));

    $visibility = $basic->copy()->values_flat('ticket_id')->filter(array('user_id' => $client->getId()));
    if ($cfg->collaboratorTicketsVisibility())
        $visibility = $visibility->union($basic->copy()->values_flat('ticket_id')->filter(array('thread__collaborators__user_id' => $client->getId())), false);
    if ($org)
        $visibility = $visibility->union($basic->copy()->values_flat('ticket_id')->filter(array('user__org_id' => $client->getOrgId())), false);

    if ($keywords !== '') {
        if (is_numeric($keywords))
            $tickets->filter(array('number__startswith' => $keywords));
        elseif (strlen($keywords) > 2)
            $tickets = $ost->searcher->find($keywords, $tickets, true, array('boolean' => false));
    }
    $tickets->distinct('ticket_id');
    TicketForm::ensureDynamicDataView();

    $total = $visibility->count();
    $page = max(1, (int) (isset($q['p']) ? $q['p'] : 1));
    $tickets->filter(array('ticket_id__in' => $visibility));
    $pageNav = new Pagenate($total, $page, PAGE_LIMIT);
    $pageNav->paginate($tickets);
    $tickets->order_by(($asc ? '' : '-').$sorts[$sort]);
    $tickets->values('ticket_id', 'number', 'created', 'isanswered', 'source', 'status_id', 'status__state', 'status__name', 'cdata__subject', 'dept_id', 'dept__name', 'dept__ispublic', 'user__default_email__address', 'user_id');

    $subjectField = TicketForm::objects()->one()->getField('subject');
    $defaultDept = Dept::getDefaultDeptName();
    $rows = array();
    foreach ($tickets as $T) {
        $rows[] = array(
            'id' => (int) $T['ticket_id'],
            'number' => (string) $T['number'],
            'date' => Format::date($T['created']),
            'status' => (string) TicketStatus::getLocalById($T['status_id'], 'value', $T['status__name']),
            'state' => strtolower((string) $T['status__state']),
            'subject' => cl_text($subjectField->display($subjectField->to_php($T['cdata__subject']) ?: $T['cdata__subject'])),
            'dept' => (string) ($T['dept__ispublic'] ? Dept::getLocalById($T['dept_id'], 'name', $T['dept__name']) : $defaultDept),
            'unread' => (bool) ($T['isanswered'] && !strcasecmp($T['status__state'], 'open')),
            'collab' => $client->getId() != $T['user_id'],
        );
    }
    $topics = array();
    foreach (Topic::getHelpTopics(true) as $id => $name) {
        $n = $client->getNumTopicTickets($id, $org);
        if ($n)
            $topics[] = array('id' => (int) $id, 'name' => (string) $name, 'count' => (int) $n);
    }
    cl_json(array(
        'rows' => $rows, 'total' => (int) $total, 'page' => $page,
        'pages' => (int) max(1, ceil($total / PAGE_LIMIT)), 'limit' => (int) PAGE_LIMIT,
        'open' => (int) $open, 'closed' => (int) $closed, 'status' => $status, 'sort' => $sort, 'order' => $asc ? 'asc' : 'desc',
        'topics' => $topics,
    ));
}

// the whole page of one ticket
function cl_ticket_page($ticket) {
    global $cfg, $thisclient, $ost;
    $client = $thisclient;
    $dept = $ticket->getDept();
    // do not leak internal department names
    if (!$dept || !$dept->isPublic())
        $dept = $cfg->getDefaultDept();
    $subjectField = TicketForm::getInstance()->getField('subject');

    $sections = array();
    foreach (DynamicFormEntry::forTicket($ticket->getId()) as $form) {
        $answers = $form->getAnswers()->exclude(Q::any(array(
            'field__flags__hasbit' => DynamicFormField::FLAG_EXT_STORED,
            'field__name__in' => array('subject', 'priority'),
            Q::not(array('field__flags__hasbit' => DynamicFormField::FLAG_CLIENT_VIEW)),
        )));
        $rows = array();
        foreach ($answers as $a)
            if (($v = $a->display()))
                $rows[] = array('label' => (string) $a->getField()->get('label'), 'html' => (string) Format::safe_html((string) $v));
        if ($rows)
            $sections[] = array('title' => (string) $form->getTitle(), 'rows' => $rows);
    }

    $clientId = ($u = TicketUser::lookupByEmail($client->getUserName())) ? $u->getId() : $client->getId();
    $thread = $ticket->getThread();
    $entries = $thread->getEntries();
    $entries->filter(Q::any(array('type__in' => array('M', 'R'), 'user_id' => $clientId)));
    AttachmentFile::objects()->filter(array('attachments__thread_entry__thread__id' => $thread->getId()))->all();

    $eventIds = array();
    foreach (array('created', 'closed', 'reopened', 'edited', 'collab', 'merged') as $st)
        $eventIds[] = ThreadEventType::getIdByName($st);
    $events = array();
    foreach ($thread->getEvents()->filter(array('event_id__in' => $eventIds))->order_by('id') as $ev)
        $events[] = $ev;

    $items = array();
    $flushEvents = function ($before) use (&$events, &$items) {
        while ($events && ($before === null || $events[0]->timestamp < $before)) {
            $ev = array_shift($events);
            $typed = $ev->getTypedEvent();
            $desc = $typed ? (string) $typed->getDescription(ThreadEvent::MODE_CLIENT) : '';
            if ($desc !== '')
                $items[] = array('kind' => 'event', 'id' => -((int) $ev->id), 'html' => (string) Format::safe_html($desc), 'created' => Format::datetime($ev->timestamp));
        }
    };
    $types = ThreadEntry::getTypes();
    foreach (ThreadEntry::sortEntries($entries, $ticket) as $e) {
        $flushEvents($e->created);
        $who = $e->getUser() ?: $e->getStaff();
        $name = ($e->staff && $cfg->hideStaffName()) ? __('Staff') : ($who ? (string) $who->getName() : (string) $e->poster);
        $files = array();
        foreach ($e->attachments as $A) {
            if ($A->inline) continue;
            $files[] = array('name' => (string) $A->getFilename(), 'size' => (int) $A->file->size, 'url' => (string) $A->file->getDownloadUrl(array('id' => $A->getId())));
        }
        $items[] = array(
            'kind' => 'entry', 'id' => (int) $e->getId(),
            'type' => isset($types[$e->type]) ? (string) $types[$e->type] : 'message',
            'who' => (string) $name, 'mine' => (bool) ($e->getUserId() && $e->getUserId() == $clientId),
            'avatar' => cl_avatar($e->staff && $cfg->hideStaffName() ? null : $who),
            'title' => (string) $e->title, 'created' => Format::datetime($e->created),
            'edited' => (bool) ($e->flags & ThreadEntry::FLAG_EDITED),
            'html' => (string) $e->getBody()->toHtml(), 'files' => $files,
        );
    }
    $flushEvents(null);

    $blockedBy = ($ticket->isChild() && $ticket->getMergeType() != 'visual') ? (int) $ticket->getPid() : 0;
    $closedFinal = $ticket->isClosed() && !$ticket->isReopenable();
    $tform = $ticket->getThread() ? TicketForm::getInstance() : null;
    $msgField = $tform ? $tform->getField('message') : null;
    $allowed = array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $cfg->getAllowedFileTypes())));

    $info = array(
        'id' => (int) $ticket->getId(), 'number' => (string) $ticket->getNumber(),
        'subject' => cl_text($subjectField->display($ticket->getSubject())),
        'status' => ($S = $ticket->getStatus()) ? (string) $S->getLocalName() : '',
        'state' => $ticket->isClosed() ? 'closed' : 'open',
        'dept' => $dept instanceof Dept ? (string) $dept->getName() : '',
        'created' => Format::datetime($ticket->getCreateDate()),
        'name' => mb_convert_case((string) $ticket->getName(), MB_CASE_TITLE),
        'email' => (string) $ticket->getEmail(),
        'phone' => cl_text($ticket->getPhoneNumber()),
        'sections' => $sections, 'thread' => $items,
        'canReply' => !$closedFinal && !$blockedBy,
        'reopens' => (bool) ($ticket->isClosed() && $ticket->isReopenable()),
        'closedFinal' => $closedFinal, 'mergedInto' => $blockedBy,
        // only the owner edits the details, and only when a field may be changed by the user
        'canEdit' => (bool) ($ticket->hasClientEditableFields() && $client->getId() == $ticket->getUserId()),
        'pdf' => ROOT_PATH.'tickets.php?a=print&id='.$ticket->getId(),
        'richText' => (bool) $cfg->isRichTextEnabled(),
        'files' => array(
            'enabled' => (bool) ($msgField && $msgField->isAttachmentsEnabled()),
            'max' => (int) $cfg->getMaxFileSize(),
            'types' => $allowed ? array_values($allowed) : array(),
        ),
    );
    // a signed-in guest may want an account
    $info['offerAccount'] = (bool) ($client->isGuest() && $cfg->isClientRegistrationEnabled());
    return $info;
}

if ($route === 'ticket') {
    $ticket = cl_ticket(isset($_GET['id']) ? $_GET['id'] : 0);
    $viewInfo = array('type' => 'viewed');
    Signal::send('object.view', $ticket, $viewInfo);
    cl_json(cl_ticket_page($ticket));
}

if ($route === 'reply') {
    cl_post();
    $in = cl_body();
    $ticket = cl_ticket(isset($in['id']) ? $in['id'] : 0);
    if ($ticket->isClosed() && !$ticket->isReopenable())
        cl_fail(sprintf(__('%s is marked as closed and cannot be reopened.'), __('This ticket')), 403);
    if ($ticket->isChild() && $ticket->getMergeType() != 'visual')
        cl_fail(sprintf(__('This Ticket is Merged into another Ticket. Please go to the %s%d%s to reply.'), '', $ticket->getPid(), ''), 403);

    $html = cl_s($in, 'html');
    $message = ($html !== '' && $cfg->isRichTextEnabled()) ? $html : cl_s($in, 'text');
    $message = ThreadEntryBody::clean($message, null, true);
    $upErrors = array();
    $files = cl_uploads($upErrors);
    if ($upErrors)
        cl_fail(reset($upErrors), 422, array('errors' => $upErrors));
    if ((!$message || trim(strip_tags($message)) === '') && !$files)
        cl_fail(__('Message cannot be empty. Please enter a message before submitting.'), 422, array('errors' => array('message' => __('Message required'))));

    $client = cl_user();
    $vars = array('userId' => $client->getId(), 'poster' => (string) $client->getName(), 'message' => $message);
    if (!($entry = $ticket->postMessage($vars, 'Web')))
        cl_fail(sprintf('%s %s', __('Unable to post the message.'), __('Correct any errors below and try again.')));
    cl_attach($entry, $files);
    Draft::deleteForNamespace('ticket.client.'.$ticket->getId());
    $ticket = Ticket::lookup($ticket->getId());
    cl_json(array('ok' => true, 'message' => __('Message Posted Successfully'), 'ticket' => cl_ticket_page($ticket)));
}

// the fields of a ticket the owner may change
function cl_edit_forms($ticket) {
    $forms = DynamicFormEntry::forTicket($ticket->getId());
    foreach ($forms as $form) {
        $form->filterFields(function ($f) { return !$f->isStorable(); });
        $form->addMissingFields();
    }
    return $forms;
}

if ($route === 'ticketedit') {
    $ticket = cl_ticket(isset($_GET['id']) ? $_GET['id'] : (isset(cl_body()['id']) ? cl_body()['id'] : 0));
    $client = cl_user();
    if (!$ticket->hasClientEditableFields() || $client->getId() != $ticket->getUserId())
        cl_fail(__('Access Denied. Possibly invalid ticket ID'), 403);
    $forms = cl_edit_forms($ticket);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = cl_body();
        $vars = cl_field_vars($in, array());
        $errors = array();
        foreach ($forms as $form) {
            $form->setSource($vars);
            if (!$form->isValidForClient(true))
                $errors = array_merge($errors, $form->errors());
        }
        if ($errors) {
            $flat = array();
            foreach ($errors as $k => $v)
                $flat[$k] = is_array($v) ? implode(' ', $v) : (string) $v;
            cl_fail(__('Correct any errors below and try again.'), 422, array('errors' => $flat));
        }
        $editable = function ($f) { return $f->isVisibleToUsers() && $f->isEditableToUsers(); };
        $changes = array();
        foreach ($forms as $form) {
            $changes += $form->getChanges($editable);
            $form->saveAnswers($editable);
        }
        if ($changes)
            $ticket->logEvent('edited', array('fields' => $changes), User::lookup($client->getId()));
        cl_json(array('ok' => true, 'ticket' => cl_ticket_page(Ticket::lookup($ticket->getId()))));
    }

    $groups = array();
    foreach ($forms as $form) {
        $fields = array();
        foreach ($form->getFields() as $f) {
            if (!$f->isVisibleToUsers() || !$f->isEditableToUsers())
                continue;
            $a = $form->getAnswer($f->get('name')) ?: null;
            $value = null;
            if ($a) {
                $v = $a->getValue();
                if (is_array($v)) $v = array_map('strval', array_keys($v));
                elseif (is_object($v) && method_exists($v, 'getId')) $v = (string) $v->getId();
                elseif ($f instanceof DatetimeField && is_numeric($v)) $v = date('Y-m-d H:i', (int) $v);
                $value = is_scalar($v) || is_array($v) ? $v : '';
                if ($f instanceof TextareaField) $value = cl_text(str_replace(array('<br>', '<br/>', '</p>'), "\n", (string) $value));
            }
            $fields[] = cl_field($f, $value);
        }
        if ($fields)
            $groups[] = array('title' => (string) $form->getTitle(), 'fields' => $fields);
    }
    cl_json(array('id' => (int) $ticket->getId(), 'number' => (string) $ticket->getNumber(), 'groups' => $groups));
}

// ---- a new ticket
if ($route === 'openinfo') {
    $topics = array();
    foreach (Topic::getPublicHelpTopics() as $id => $name)
        $topics[] = array('id' => (int) $id, 'name' => (string) $name);
    $need = null;
    if ($cfg->isClientLoginRequired()) {
        if ($cfg->getClientRegistrationMode() == 'disabled')
            $need = 'lookup';
        elseif (!$thisclient || $thisclient->isGuest())
            $need = 'login';
    }
    $contact = array();
    if (!$thisclient)
        $contact = cl_form_groups(array(UserForm::getUserForm()));
    cl_json(array(
        'topics' => $topics,
        'need' => $need,
        'contact' => $contact ? $contact[0]['fields'] : array(),
        'captcha' => (bool) (!$thisclient && $cfg->isCaptchaEnabled()),
        'richText' => (bool) $cfg->isRichTextEnabled(),
        'defaultTopic' => (int) $cfg->getDefaultTopicId(),
        'files' => array(
            'enabled' => true,
            'max' => (int) $cfg->getMaxFileSize(),
            'types' => array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $cfg->getAllowedFileTypes())))),
        ),
    ));
}

if ($route === 'topicform') {
    // the fields a help topic adds to the form: its own forms, and the ticket form's custom fields
    $topic = Topic::lookup((int) (isset($_GET['id']) ? $_GET['id'] : 0));
    if (!$topic || !isset(Topic::getPublicHelpTopics()[$topic->getId()]))
        cl_fail(__('No such help topic'), 404);
    $forms = array();
    $hasT = false;
    foreach ($topic->getForms() as $df) {
        if ($df->get('type') == 'T') $hasT = true;
        $forms[] = $df;
    }
    if (!$hasT)
        array_unshift($forms, TicketForm::objects()->one());
    // the page draws these itself; the contact fields are above the topic
    $groups = cl_form_groups($forms, array('email', 'name', 'subject', 'message', 'priority'));
    $core = array('subject' => null, 'message' => null);
    foreach ($forms as $df) {
        if ($df->get('type') != 'T') continue;
        foreach ($df->getFields() as $f)
            if (in_array($f->get('name'), array('subject', 'message'), true) && $f->isEnabled() && $f->isVisibleToUsers())
                $core[$f->get('name')] = cl_field($f);
    }
    cl_json(array('groups' => $groups, 'subject' => $core['subject'], 'message' => $core['message']));
}

if ($route === 'open') {
    cl_post();
    $in = cl_body();
    // as the classic page: where a login is required, a guest cannot open tickets
    if ($cfg->isClientLoginRequired() && (!$thisclient || $thisclient->isGuest()))
        cl_fail(__('Authentication Required'), 401);
    $errors = array();
    $vars = cl_field_vars($in, array('email', 'name', 'phone', 'subject'));
    $vars['topicId'] = (int) cl_s($in, 'topicId');
    // only the help topic is expected from outside
    $vars['deptId'] = $vars['emailId'] = 0;
    if (!isset(Topic::getPublicHelpTopics()[$vars['topicId']]))
        $errors['topicId'] = __('Select a Help Topic');
    if ($thisclient)
        $vars['uid'] = $thisclient->getId();
    elseif ($cfg->isCaptchaEnabled()) {
        $c = cl_s($in, 'captcha');
        if ($c === '')
            $errors['captcha'] = __('Enter text shown on the image');
        elseif (strcmp(isset($_SESSION['captcha']) ? $_SESSION['captcha'] : '', md5(strtoupper($c))))
            $errors['captcha'] = sprintf('%s - %s', __('Invalid'), __('Please try again!'));
    }
    $html = cl_s($in, 'html');
    $vars['message'] = ThreadEntryBody::clean(($html !== '' && $cfg->isRichTextEnabled()) ? $html : cl_s($in, 'text'), null, true);
    $upErrors = array();
    $files = cl_uploads($upErrors);
    $errors += $upErrors;
    $ticket = $errors ? null : Ticket::create($vars, $errors, 'Web');
    if ($ticket && $files && ($entry = ThreadEntry::lookup($ticket->getLastMsgId())))
        cl_attach($entry, $files);
    Draft::deleteForNamespace('ticket.client.'.substr(session_id(), -12));
    if (!$ticket) {
        $flat = array();
        foreach ($errors as $k => $v)
            $flat[$k] = is_array($v) ? implode(' ', array_filter($v, 'is_string')) : (string) $v;
        $msg = !empty($flat['err']) ? $flat['err'] : __('Unable to create the ticket.').' '.__('Correct any errors below and try again.');
        cl_fail($msg, 422, array('errors' => $flat));
    }
    $out = array('ok' => true, 'id' => (int) $ticket->getId(), 'number' => (string) $ticket->getNumber(), 'signedIn' => (bool) ($thisclient && $thisclient->isValid()));
    if ($thisclient && $thisclient->isValid()) {
        $thisclient->regenerateSession();
    }
    else {
        // the thank-you page of the help topic, or the site's
        $page = (($topic = $ticket->getTopic()) && ($p = $topic->getPage())) ? $p : $cfg->getThankYouPage();
        $out['thanks'] = $page ? (string) Format::viewableImages($ticket->replaceVars($page->getLocalBody()), array('type' => 'P')) : '';
        $ost->getCSRF()->rotate();
        $out['csrf'] = $ost->getCSRFToken();
    }
    cl_json($out);
}
