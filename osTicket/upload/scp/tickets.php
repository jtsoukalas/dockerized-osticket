<?php
/*************************************************************************
    tickets.php

    Handles all tickets related actions.

    Peter Rotich <peter@osticket.com>
    Copyright (c)  2006-2013 osTicket
    http://www.osticket.com

    Released under the GNU General Public License WITHOUT ANY WARRANTY.
    See LICENSE.TXT for details.

    vim: expandtab sw=4 ts=4 sts=4:
**********************************************************************/

require('staff.inc.php');
require_once(INCLUDE_DIR.'class.ticket.php');
require_once(INCLUDE_DIR.'class.dept.php');
require_once(INCLUDE_DIR.'class.filter.php');
require_once(INCLUDE_DIR.'class.canned.php');
require_once(INCLUDE_DIR.'class.json.php');
require_once(INCLUDE_DIR.'class.dynamic_forms.php');
require_once(INCLUDE_DIR.'class.export.php');       // For paper sizes



// The ticket list is the React screens (scp/app) when they are installed. ?classic=1 keeps this
// agent on the classic list for the rest of the login; ?classic=0 goes back to the new screens.
if (isset($_GET['classic']))
    $_SESSION[':classic-list'] = (int) $_GET['classic'];
if (!$_POST && empty($_SESSION[':classic-list']) && is_file(ROOT_DIR.'scp/app/index.html')
        && !array_diff(array_keys($_GET), array('queue', 'classic'))) {
    $qid = (int) (isset($_GET['queue']) ? $_GET['queue'] : 0);
    Http::redirect(ROOT_PATH.'scp/app/'.($qid ? '#/queue/'.$qid : ''));
}

// Fetch ticket queues organized by root and sub-queues
$queues = CustomQueue::getHierarchicalQueues($thisstaff);

$page='';
$ticket = $user = null; //clean start.
$redirect = false;
//LOCKDOWN...See if the id provided is actually valid and if the user has access.
if(isset($_REQUEST['id']) || isset($_REQUEST['number'])) {
    if($_REQUEST['id'] && !($ticket=Ticket::lookup($_REQUEST['id'])))
         $errors['err']=sprintf(__('%s: Unknown or invalid ID.'), __('ticket'));
    elseif($_REQUEST['number'] && !($ticket=Ticket::lookup(array('number' => $_REQUEST['number']))))
         $errors['err']=sprintf(__('%s: Unknown or invalid number.'), __('ticket'));
     elseif(!$ticket || !$ticket->checkStaffPerm($thisstaff)) {
         $errors['err']=__('Access denied. Contact admin if you believe this is in error');
         $ticket=null; //Clear ticket obj.
     }
}

// A ticket (or the new-ticket form) is a React screen. Printing and the ZIP/audit exports stay here.
if (!$_POST && is_file(ROOT_DIR.'scp/app/index.html')) {
    $act = isset($_GET['a']) ? $_GET['a'] : '';
    if ($ticket && !in_array($act, array('print', 'zip', 'export'), true))
        Http::redirect(ROOT_PATH.'scp/app/#/ticket/'.$ticket->getId());
    if (!$ticket && $act === 'open' && $thisstaff->hasPerm(Ticket::PERM_CREATE, false))
        Http::redirect(ROOT_PATH.'scp/app/#/new');
}

if (!$ticket) {
    // Display a ticket queue. Decide the contents
    $queue_id = null;

    // Search for user
    if (isset($_REQUEST['uid']))
        $user = User::lookup($_REQUEST['uid']);

    if (isset($_REQUEST['email']))
        $user = User::lookupByEmail($_REQUEST['email']);

    if ($user
            && $_GET['a'] !== 'open'
    ) {
        $criteria = [
            ['user__emails__address', 'equal', $user->getDefaultEmailAddress()],
            ['user_id', 'equal', $user->id],
        ];
        if ($S = $_GET['status'])
            // The actual state is tracked by the key
            $criteria[] = ['status__state', 'includes', [$S => $S]];
        $_SESSION['advsearch']['uid'] = $criteria;
        $queue_id = "adhoc,uid";
    }
    // Search for organization tickets
    elseif (isset($_GET['orgid'])
        && ($org = Organization::lookup($_GET['orgid']))
    ) {
        $criteria = [
            ['user__org__name', 'equal', $org->name],
            ['user__org_id', 'equal', $org->id],
        ];
        if ($S = $_GET['status'])
            $criteria[] = ['status__state', 'includes', [$S => $S]];
        $_SESSION['advsearch']['orgid'] = $criteria;
        $queue_id = "adhoc,orgid";
    }
    // Basic search (click on 🔍 )
    elseif (isset($_GET['a']) && $_GET['a'] === 'search'
        && ($_GET['query'])
    ) {
        $wc = mb_str_wc($_GET['query']);
        if ($wc < 4) {
            $key = substr(md5($_GET['query']), -10);
            if ($_GET['search-type'] == 'typeahead'
                    || Validator::is_emailish($_GET['query'])) {
                // Use a faster index
                $criteria = [
                    'user__emails__address',
                    Validator::is_valid_email($_GET['query']) ? 'equal' : 'contains',
                    $_GET['query']
                ];
            } elseif (Validator::is_numeric($_GET['query'])) {
                $criteria = ['number', 'contains', $_GET['query']];
            } else {
                $criteria = [':keywords', null, $_GET['query']];
            }
            $_SESSION['advsearch'][$key] = [$criteria];
            $queue_id = "adhoc,{$key}";
        } else {
            $errors['err'] = sprintf(
                    __('Search term cannot have more than %d keywords'), 4);
        }
    }

    $queue_key = sprintf('::Q:%s', ObjectModel::OBJECT_TYPE_TICKET);
    $queue_id = $queue_id ?: @$_GET['queue'] ?: $_SESSION[$queue_key]
        ?? $thisstaff->getDefaultTicketQueueId() ?: $cfg->getDefaultTicketQueueId();

    // Recover advanced search, if requested
    if (isset($_SESSION['advsearch'])
        && strpos($queue_id, 'adhoc') === 0
    ) {
        list(,$key) = explode(',', $queue_id, 2);
        // For queue=queue, use the most recent search
        if (!$key) {
            reset($_SESSION['advsearch']);
            $key = key($_SESSION['advsearch']);
        }

        $queue = AdhocSearch::load($key);
    }

    if ((int) $queue_id && !isset($queue))
        $queue = SavedQueue::lookup($queue_id);

    if (!$queue && ($qid=$cfg->getDefaultTicketQueueId()))
        $queue = SavedQueue::lookup($qid);

    if (!$queue && $queues)
        list($queue,) = $queues[0];

    if ($queue) {
        // Set the queue_id for navigation to turn a top-level item bold
        $_REQUEST['queue'] = $queue->getId();
        // Make the current queue sticky
         $_SESSION[$queue_key] = $queue->getId();
    }
}

// Configure form for file uploads
$response_form = new SimpleForm(array(
    'attachments' => new FileUploadField(array('id'=>'attach',
        'name'=>'attach:response',
        'configuration' => array('extensions'=>'')))
));
$note_form = new SimpleForm(array(
    'attachments' => new FileUploadField(array('id'=>'attach',
        'name'=>'attach:note',
        'configuration' => array('extensions'=>'')))
));

$enableTestTicketGeneration = in_array(
    strtolower(trim((string) getenv('OST_ENABLE_TEST_TICKET_GENERATION'))),
    array('1', 'true', 'yes', 'on'),
    true
);
$canGenerateTestTickets = ($enableTestTicketGeneration
    && $thisstaff
    && $thisstaff->isAdmin()
    && $thisstaff->hasPerm(Ticket::PERM_CREATE, false));

//At this stage we know the access status. we can process the post.
if($_POST && !$errors):

    if($ticket && $ticket->getId()) {
        // tickets are changed through scp/app-api.php (the React screens)
        $errors['err']=__('Unknown action');
    }elseif($_POST['a']) {

        switch($_POST['a']) {
            case 'generate_test_tickets':
                if (!$canGenerateTestTickets) {
                    $errors['err'] = __('Permission denied. Administrator access is required.');
                    break;
                }

                $count = (int) ($_POST['generate_count'] ?? 0);
                if ($count < 100 || $count > 200) {
                    $errors['err'] = __('Please select a ticket count between 100 and 200.');
                    break;
                }

                $confirmText = trim((string) ($_POST['confirm_generate_text'] ?? ''));
                if ($confirmText !== 'GENERATE') {
                    $errors['err'] = __('Confirmation text mismatch. Type GENERATE to proceed.');
                    break;
                }

                $confirmCount = (int) ($_POST['confirm_generate_count'] ?? 0);
                if ($confirmCount !== $count) {
                    $errors['err'] = __('Confirmation count mismatch. Please retry and confirm the same ticket count.');
                    break;
                }

                $deptId = 0;
                $defaultDeptId = (int) ($thisstaff->getDeptId() ?: $cfg->getDefaultDeptId());
                if ($depts = $thisstaff->getDepartmentNames(true)) {
                    foreach ($depts as $id => $name) {
                        if (!($role = $thisstaff->getRole($id))
                                || !$role->hasPerm(Ticket::PERM_CREATE))
                            continue;
                        if ((int) $id === $defaultDeptId) {
                            $deptId = (int) $id;
                            break;
                        }
                        if (!$deptId)
                            $deptId = (int) $id;
                    }
                }

                $topicId = 0;
                $defaultTopicId = (int) $cfg->getDefaultTopicId();
                if ($topics = $thisstaff->getTopicNames(false, false)) {
                    if ($defaultTopicId && isset($topics[$defaultTopicId]))
                        $topicId = $defaultTopicId;
                    else {
                        $topicIds = array_keys($topics);
                        $topicId = (int) reset($topicIds);
                    }
                }

                if (!$deptId || !$topicId) {
                    $errors['err'] = __('Unable to determine default department or help topic for test ticket generation.');
                    break;
                }

                $created = 0;
                $failed = 0;
                $firstFailureErrors = array();
                $batch = date('YmdHis');
                $seedUser = null;
                try {
                    $seedUser = User::objects()->order_by('id')->one();
                } catch (Exception $e) {
                    $seedUser = null;
                }

                if (!$seedUser) {
                    $seedUser = User::fromVars(array(
                        'name' => 'Load Test User',
                        'email' => sprintf('loadtest+%s@example.invalid', $batch),
                    ), true);
                }

                if (!$seedUser) {
                    $errors['err'] = __('Unable to prepare a test user for ticket generation. Please create at least one end user first.');
                    break;
                }

                $baseVars = array(
                    'uid' => $seedUser->getId(),
                    'deptId' => $deptId,
                    'topicId' => $topicId,
                    'source' => 'Phone',
                );

                for ($i = 1; $i <= $count; $i++) {
                    $vars = $baseVars;
                    $vars['name'] = sprintf('Test User %03d', $i);
                    $vars['email'] = sprintf('test-ticket+%s-%03d@example.invalid', $batch, $i);
                    $vars['subject'] = sprintf('Auto Test Ticket %s #%03d', $batch, $i);
                    $vars['message'] = sprintf(
                        'This is an auto-generated test ticket (%d of %d) created at %s for system testing.',
                        $i,
                        $count,
                        date('c')
                    );

                    $ticketErrors = array();
                    if (Ticket::open($vars, $ticketErrors))
                        $created++;
                    else {
                        $failed++;
                        if (!$firstFailureErrors)
                            $firstFailureErrors = $ticketErrors;
                    }
                }

                if (!$created) {
                    $detail = '';
                    if ($firstFailureErrors) {
                        $parts = array();
                        foreach ($firstFailureErrors as $v) {
                            if (is_string($v) && trim($v))
                                $parts[] = trim($v);
                            if (count($parts) >= 2)
                                break;
                        }
                        if ($parts)
                            $detail = ' ' . implode(' ', $parts);
                    }
                    $errors['err'] = __('Unable to generate test tickets. Please review your ticket form requirements.') . $detail;
                    break;
                }

                if ($failed) {
                    $msg = sprintf(
                        __('Created %1$d of %2$d test tickets. %3$d failed due to validation requirements.'),
                        $created,
                        $count,
                        $failed
                    );
                } else {
                    $msg = sprintf(__('Created %d test tickets successfully.'), $created);
                }

                $redirect = 'tickets.php';
                if (!empty($_REQUEST['queue'])) {
                    $redirect .= '?queue=' . urlencode($_REQUEST['queue']);
                }
                break;
        }
    }
    if(!$errors)
        $thisstaff ->resetStats(); //We'll need to reflect any changes just made!
endif;

if ($redirect) {
    if ($msg)
        Messages::success($msg);
    Http::redirect($redirect);
}

// Clear advanced search upon request
if (isset($_GET['clear_filter']))
    unset($_SESSION['advsearch']);

//Navigation
$nav->setTabActive('tickets');
$nav->addSubNavInfo('jb-overflowmenu', 'customQ_nav');

// Start with all the top-level (container) queues
foreach ($queues as $_) {
    list($q, $children) = $_;
    if ($q->isPrivate())
        continue;
    $nav->addSubMenu(function() use ($q, $queue, $children) {
        // A queue is selected if it is the one being displayed. It is
        // "child" selected if its ID is in the path of the one selected
        $_selected = ($queue && $queue->getId() == $q->getId());
        $child_selected = $queue
            && ($queue->parent_id == $q->getId()
                || false !== strpos($queue->getPath(), "/{$q->getId()}/"));
        include STAFFINC_DIR . 'templates/queue-navigation.tmpl.php';

        return ($child_selected || $_selected);
    });
}

// Add my advanced searches
$nav->addSubMenu(function() use ($queue) {
    global $thisstaff;
    $selected = false;
    // A queue is selected if it is the one being displayed. It is
    // "child" selected if its ID is in the path of the one selected
    $child_selected = $queue instanceof SavedSearch;
    include STAFFINC_DIR . 'templates/queue-savedsearches-nav.tmpl.php';
    return ($child_selected || $selected);
});


if ($thisstaff->hasPerm(Ticket::PERM_CREATE, false)) {
    $nav->addSubMenu(array('desc'=>__('New Ticket'),
                           'title'=> __('Open a New Ticket'),
                           'href'=>'tickets.php?a=open',
                           'iconclass'=>'newTicket',
                           'id' => 'new-ticket'),
                        (isset($_REQUEST['a']) && $_REQUEST['a']=='open'));
}


$ost->addExtraHeader('<script type="text/javascript" src="js/ticket.js?53339df"></script>');
$ost->addExtraHeader('<script type="text/javascript" src="js/thread.js?53339df"></script>');
$ost->addExtraHeader('<meta name="tip-namespace" content="tickets.queue" />',
    "$('#content').data('tipNamespace', 'tickets.queue');");

if($ticket) {
    $ost->setPageTitle(sprintf(__('Ticket #%s'),$ticket->getNumber()));
    $nav->setActiveSubMenu(-1);
    if ($_REQUEST['a'] == 'print') {
        if (!extension_loaded('mbstring'))
            $errors['err'] = sprintf('%s %s',
                'mbstring',
                __('extension required to print ticket to PDF'));
        elseif (!$ticket->pdfExport($_REQUEST['psize'], $_REQUEST['notes'], $_REQUEST['events']))
            $errors['err'] = __('Unable to export the ticket to PDF for print.')
                .' '.__('Internal error occurred');
    } elseif ($_GET['a'] == 'zip' && !$ticket->zipExport($_REQUEST['notes'], $_REQUEST['tasks'])) {
        $errors['err'] = __('Unable to export the ticket to ZIP.')
            .' '.__('Internal error occurred');
    } elseif (PluginManager::auditPlugin() && $_REQUEST['a'] == 'export' && strtolower($_REQUEST['t']) == 'audits') {
      require_once(sprintf('phar:///%s/plugins/audit.phar/class.audit.php', INCLUDE_DIR));
      $show = AuditEntry::$show_view_audits;
      $filename = sprintf('%s-audits-%s.csv',
              $ticket->getNumber(), date('Ymd'));
      $tableInfo = AuditEntry::getTableInfo($ticket, true);
      if (!Export::audits('ticket', $filename, $tableInfo, $ticket, 'csv', $show))
          $errors['err'] = __('Unable to dump query results.')
              .' '.__('Internal error occurred');
    }
    // the export did not produce a file (a successful one has ended the request by now): back to the ticket
    if ($errors['err'])
        Messages::error($errors['err']);
    Http::redirect(ROOT_PATH.'scp/app/#/ticket/'.$ticket->getId());
} else {
    $inc = 'templates/queue-tickets.tmpl.php';
    if ($queue) {
        // XXX: Check staff access?
        $quick_filter = @$_REQUEST['filter'];
        $tickets = $queue->getQuery(false, $quick_filter);
    }

    //set refresh rate if the user has it configured
    if(!$_POST && !isset($_REQUEST['a']) && ($min=(int)$thisstaff->getRefreshRate())) {
        $js = "+function(){ var qq = setInterval(function() { if ($.refreshTicketView === undefined) return; clearInterval(qq); $.refreshTicketView({$min}*60000); }, 200); }();";
        $ost->addExtraHeader('<script type="text/javascript">'.$js.'</script>',
            $js);
    }
}

require_once(STAFFINC_DIR.'header.inc.php');
require_once(STAFFINC_DIR.$inc);
print $response_form->getMedia();
require_once(STAFFINC_DIR.'footer.inc.php');
