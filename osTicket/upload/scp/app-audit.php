<?php
/*********************************************************************
    app-audit.php

    The audit logs of the "Help Desk Audit" plugin for the React panel.
    Included by app-admin.php (administrators only) for the routes:

        GET r=adminaudits[&type=&state=&startDate=&endDate=&order=&p=]   the log, as a list
        GET r=adminaudits&scope=ticket|staff|user&id=N[&order=&p=]        what happened to one ticket, agent or user
        GET r=adminauditexport[same filters]                              CSV download

    The plugin's own class does the querying; it reads its filters from
    $_REQUEST, so they are put there first.
**********************************************************************/
if (!defined('OSTSCPINC') || !isset($thisstaff))
    die('Access Denied');

if (!PluginManager::auditPlugin())
    app_json(array('error' => 'plugin', 'message' => __('The Help Desk Audit plugin is not enabled'), 'active' => false), 404);
require_once('phar://' . INCLUDE_DIR . '/plugins/audit.phar/class.audit.php');
require_once(INCLUDE_DIR.'class.pagenate.php');

// "Staff <b>Name</b> viewed <a href=..>…</a>" as plain parts: text, bold and links (only to this panel's own pages)
function au_parts($html) {
    $out = array();
    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
    $walk = function ($n, $bold, $href) use (&$walk, &$out) {
        foreach ($n->childNodes as $c) {
            if ($c->nodeType === XML_TEXT_NODE) {
                if ($c->nodeValue !== '') $out[] = array('t' => $c->nodeValue) + ($bold ? array('b' => true) : array()) + ($href ? array('href' => $href) : array());
            } elseif ($c->nodeType === XML_ELEMENT_NODE) {
                $h = $href;
                if (strtolower($c->nodeName) === 'a') {
                    $v = $c->getAttribute('href');
                    $h = preg_match('/^[\w\-]+\.php(\?[\w=&%.\-]*)?$/', $v) ? $v : null;
                }
                $walk($c, $bold || in_array(strtolower($c->nodeName), array('b', 'strong'), true), $h);
            }
        }
    };
    $root = $doc->getElementsByTagName('div')->item(0);
    if ($root) $walk($root, false, null);
    return $out;
}

// the scope: whose entries, as the plugin's getQwhere() understands it
$scope = isset($_GET['scope']) ? $_GET['scope'] : '';
$sid = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$object = 'AuditEntry'; $otype = '';
if ($scope === 'ticket') { $object = $sid; $otype = 'T'; }
elseif ($scope === 'staff') { $object = Staff::lookup($sid); }
elseif ($scope === 'user') { $object = User::lookup($sid); }
elseif ($scope !== '') app_json(array('error' => 'invalid', 'message' => 'Unknown scope'), 400);
if ($scope !== '' && !$object)
    app_json(array('error' => 'missing', 'message' => __('Unknown or invalid ID')), 404);

// the filters, for the all-events list
$types = array();
foreach (AuditEntry::getTypes() as $abbrev => $info)
    $types[] = array('id' => $abbrev, 'name' => (string) AuditEntry::getObjectName($info[0]));
$_REQUEST['type'] = $_GET['type'] = isset($_GET['type']) && isset(AuditEntry::getTypes()[$_GET['type']]) ? $_GET['type'] : 'D';
$states = Event::getStates(true);
$state = isset($_GET['state']) && in_array($_GET['state'], $states, true) ? $_GET['state'] : 'All';
$_REQUEST['state'] = $_GET['state'] = $state;
$notice = '';
$day = function ($k) { return isset($_GET[$k]) && strlen($_GET[$k]) >= 8 ? strtotime($_GET[$k]) : 0; };
$from = $day('startDate'); $to = $day('endDate');
if ($to) { $to += 86399; $_GET['endDate'] = $_REQUEST['endDate'] = date('Y-m-d H:i:s', $to); }
if (($from && $from > time()) || ($from > $to && $to > 0)) {
    $notice = __('Entered date span is invalid. Selection ignored.');
    unset($_GET['startDate'], $_GET['endDate'], $_REQUEST['startDate'], $_REQUEST['endDate']);
}
$_REQUEST['order'] = $_GET['order'] = isset($_GET['order']) && strtoupper($_GET['order']) === 'ASC' ? 'ASC' : 'DESC';
unset($_GET['sort'], $_REQUEST['sort']);   // always by time

if ($route === 'adminauditexport') {
    $q = AuditEntry::getQuery(array(), $object, null, true, $otype);
    $res = db_query($q);
    $name = $scope ?: 'audit';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '-audits-' . date('Ymd') . '.csv"');
    $fp = fopen('php://output', 'w');
    fputcsv($fp, array(__('Description'), __('Timestamp'), __('IP Address')));
    while ($res && ($e = db_fetch_array($res)))
        fputcsv($fp, array(AuditEntry::getDescription($e, true), Format::datetime($e['timestamp']), $e['ip']));
    fclose($fp);
    exit;
}

$total = db_count('SELECT count(*) FROM ' . AUDIT_TABLE . ' audit ' . AuditEntry::getQwhere($object, false, $otype));
$per = max(1, (int) PAGE_LIMIT);   // the plugin pages by this
$_GET['p'] = isset($_GET['p']) && is_numeric($_GET['p']) ? max(1, (int) $_GET['p']) : 1;
$pages = max(1, (int) ceil($total / $per));
$page = min($_GET['p'], $pages);
$_GET['p'] = $page;
$rows = array();
foreach (AuditEntry::getTableInfo($object, false, $otype) as $r)
    $rows[] = array('id' => (int) $r['id'], 'parts' => au_parts($r['description']), 'time' => (string) $r['timestamp'], 'ip' => (string) $r['ip']);

app_json(array('active' => true, 'rows' => $rows, 'total' => (int) $total, 'page' => $page, 'pages' => $pages, 'order' => $_REQUEST['order'],
    'types' => $types, 'states' => array_map(function ($s) { return array('id' => $s, 'name' => __($s)); }, $states),
    'type' => $_REQUEST['type'], 'state' => $state, 'notice' => $notice));
