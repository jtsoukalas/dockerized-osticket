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

// Tickets are the React screens (scp/app). This file only keeps the old addresses working - the
// menu, e-mails, the webhook and links from other pages all point here - by forwarding them.
$app = ROOT_PATH.'scp/app/';

if (!empty($_GET['id']) || !empty($_GET['number'])) {
    $ticket = !empty($_GET['id'])
        ? Ticket::lookup((int) $_GET['id'])
        : Ticket::lookup(array('number' => $_GET['number']));
    if ($ticket && $ticket->checkStaffPerm($thisstaff))
        Http::redirect($app.'#/ticket/'.$ticket->getId());
    Messages::error(__('Access denied. Contact admin if you believe this is in error'));
    Http::redirect($app);
}

if (isset($_GET['a']) && $_GET['a'] === 'open') {
    if ($thisstaff->hasPerm(Ticket::PERM_CREATE, false))
        Http::redirect($app.'#/new');
    Http::redirect($app);
}

// the tickets of a user or an organization are on their pages
if (isset($_GET['uid']) && ($user = User::lookup((int) $_GET['uid'])))
    Http::redirect($app.'#/users/user/'.$user->getId());
if (isset($_GET['email']) && ($user = User::lookupByEmail($_GET['email'])))
    Http::redirect($app.'#/users/user/'.$user->getId());
if (isset($_GET['orgid']) && ($org = Organization::lookup((int) $_GET['orgid'])))
    Http::redirect($app.'#/orgs/org/'.$org->getId());

if (isset($_GET['a']) && $_GET['a'] === 'search' && !empty($_GET['query']))
    Http::redirect($app.'#/search/'.rawurlencode($_GET['query']));

$qid = isset($_GET['queue']) ? (int) $_GET['queue'] : 0;
Http::redirect($app.($qid ? '#/queue/'.$qid : ''));
