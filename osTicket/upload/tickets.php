<?php
/*********************************************************************
    tickets.php
    A signed-in person's tickets, and one ticket with its replies. React
    portal page. The PDF of a ticket is made here, because it is a download.
**********************************************************************/
require('secure.inc.php');
if (!is_object($thisclient) || !$thisclient->isValid()) die('Access denied');

if (isset($_REQUEST['a']) && strtolower($_REQUEST['a']) == 'print' && isset($_REQUEST['id'])) {
    require_once(INCLUDE_DIR.'class.ticket.php');
    $id = $thisclient->isGuest() ? $thisclient->getTicketId() : $_REQUEST['id'];
    if (($ticket = Ticket::lookup($id)) && $ticket->checkUserAccess($thisclient)) {
        if ($ticket->pdfExport(isset($_REQUEST['psize']) ? $_REQUEST['psize'] : null))
            exit;
    }
    Http::response(404, __('Unable to print to PDF.').' '.__('Internal error occurred'));
}

require_once(CLIENTINC_DIR.'shell.inc.php');
client_app_shell();
