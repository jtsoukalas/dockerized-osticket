<?php
/*********************************************************************
    app-settings.php

    The Settings menu for the React admin panel: every tab is a plain list of
    fields (key, label, type) whose values come from the configuration and are
    saved through Config::updateSettings(), exactly as the classic pages did.
    Used by app-manage.php as the resources "set<tab>" (setemails, setkb,
    setusers, setagents, settasks).
**********************************************************************/
if (!defined('OSTSCPINC') || !isset($thisstaff))
    die('Access Denied');


function st_opts($rows) { $o = array(); foreach ($rows as $id => $name) $o[] = array('id' => (string) $id, 'name' => (string) $name); return $o; }
function st_range($from, $to) { $o = array(); for ($i = $from; $i <= $to; $i++) $o[] = array('id' => (string) $i, 'name' => (string) $i); return $o; }
function st_names() { $o = array(); foreach (PersonsName::allFormats() as $n => $f) $o[] = array('id' => (string) $n, 'name' => (string) __($f[0])); return $o; }
function st_avatars() {
    require_once INCLUDE_DIR . 'class.avatar.php';
    $o = array();
    foreach (AvatarSource::allSources() as $id => $class) {
        if (($modes = $class::getModes())) foreach ($modes as $mid => $mname) $o[] = array('id' => "$id.$mid", 'name' => $class::getName() . ' / ' . $mname);
        else $o[] = array('id' => (string) $id, 'name' => (string) $class::getName());
    }
    return $o;
}
function st_policies() { $o = array(array('id' => ' ', 'name' => __('All Active Policies'))); foreach (PasswordPolicy::allActivePolicies() as $P) $o[] = array('id' => (string) $P->getBkId(), 'name' => (string) $P->getName()); return $o; }
function st_emails($except = 0) {
    $o = array(); $r = db_query('SELECT email_id,email,name FROM ' . EMAIL_TABLE . ($except ? ' WHERE email_id != ' . db_input($except) : ''));
    while ($r && ($x = db_fetch_row($r))) $o[] = array('id' => (string) $x[0], 'name' => $x[2] ? "$x[2] <$x[1]>" : (string) $x[1]);
    return $o;
}
// the page types listed on the agents and users tabs, each opening its page in the Pages editor
function st_pages($which) {
    $titles = array('agents' => array('registration-staff' => __('Agent Welcome Email'), 'banner-staff' => __('Sign-in Login Banner'), 'pwreset-staff' => __('Password Reset Email'), 'email2fa-staff' => __('Two Factor Authentication Email')),
        'users' => array('access-link' => __('Guest Ticket Access'), 'banner-client' => __('Sign-In Page'), 'pwreset-client' => __('Password Reset Email'), 'registration-confirm' => __('Please Confirm Email Address Page'),
            'registration-client' => __('Account Confirmation Email'), 'registration-thanks' => __('Account Confirmed Page')));
    $have = array();
    $r = db_query('select distinct(`type`), id, notes, name, updated from ' . PAGE_TABLE . ' where isactive=1 group by `type`');
    while ($r && ($x = db_fetch_row($r))) $have[$x[0]] = $x;
    $out = array();
    foreach ($titles[$which] as $type => $title) if (isset($have[$type])) {
        $n = explode('. ', (string) $have[$type][2]);
        $out[] = array('id' => (int) $have[$type][1], 'title' => (string) $title, 'notes' => (string) $n[0], 'updated' => (string) Format::datetime($have[$type][4]));
    }
    return $out;
}

// the uploaded logos and backdrops of the Company tab, and which one each place uses
function st_logos() {
    global $cfg;
    $pick = function ($rows, $cur) { $o = array(); foreach ($rows as $l) { $id = (int) $l->getId(); $o[] = array('id' => $id, 'url' => (string) $l->getDownloadUrl(), 'used' => in_array($id, $cur, true)); } return $o; };
    return array(
        'logos' => $pick(AttachmentFile::allLogos(), array((int) $cfg->getClientLogoId(), (int) $cfg->getStaffLogoId(), (int) $cfg->getStaffDarkLogoId())),
        'backdrops' => $pick(AttachmentFile::allBackdrops(), array((int) $cfg->getStaffLoginBackdropId())),
        'defaults' => array('client' => ROOT_PATH . 'assets/default/images/logo.png', 'staff' => ROOT_PATH . 'scp/images/ost-logo.png', 'backdrop' => ROOT_PATH . 'scp/images/login-headquarters.jpg'));
}

// routes of the Company tab: upload and delete an image (POST, as a form for the upload)
function st_logo_route($route) {
    global $cfg;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') app_json(array('error' => 'method', 'message' => 'POST required'), 405);
    if ($route === 'managelogoupload') {
        $pl = isset($_POST['payload']) ? json_decode((string) $_POST['payload'], true) : $_POST;
        $kind = is_array($pl) && isset($pl['kind']) && $pl['kind'] === 'backdrop' ? 'backdrop' : 'logo';
        if (!isset($_FILES['file']) && isset($_FILES['files'])) $_FILES['file'] = $_FILES['files'];
        $error = false;
        list($file) = (array) AttachmentFile::format(isset($_FILES['file']) ? $_FILES['file'] : null) + array(null);
        if (!$file) app_json(array('error' => 'invalid', 'message' => __('Select an image to upload')), 422);
        if (!empty($file['error'])) app_json(array('error' => 'invalid', 'message' => (string) $file['error']), 422);
        $ok = $kind === 'backdrop' ? AttachmentFile::uploadBackdrop($file, $error) : AttachmentFile::uploadLogo($file, $error);
        if (!$ok) app_json(array('error' => 'invalid', 'message' => sprintf($kind === 'backdrop' ? __('Unable to upload backdrop image: %s') : __('Unable to upload logo image: %s'), $error)), 422);
        app_json(array('ok' => true, 'logos' => st_logos(), 'message' => __('Uploaded')));
    }
    $in = app_body();
    $id = isset($in['id']) ? (int) $in['id'] : 0;
    $used = array((int) $cfg->getClientLogoId(), (int) $cfg->getStaffLogoId(), (int) $cfg->getStaffDarkLogoId(), (int) $cfg->getStaffLoginBackdropId());
    $f = $id ? AttachmentFile::lookup($id) : null;
    if (!$f || in_array($id, $used, true)) app_json(array('error' => 'invalid', 'message' => __('This image is in use')), 422);
    $f->delete();
    app_json(array('ok' => true, 'logos' => st_logos(), 'message' => __('Deleted')));
}

// the webhooks: a list of outgoing hooks, each with the events and help topics it fires for
function st_webhook() {
    require_once INCLUDE_DIR . 'class.webhook.php';
    $topics = function () { $o = array(); foreach (Topic::getHelpTopics(false, true) as $id => $name) $o[$id] = $name; return $o; };
    $ev = array('event_new_ticket' => __('New Ticket'), 'event_ticket_closed' => __('Ticket Closed'), 'event_staff_reply' => __('Staff Reply'), 'event_client_reply' => __('Client Reply'), 'event_staff_note' => __('Internal Note by Staff'));
    $short = array('event_new_ticket' => __('New Ticket'), 'event_ticket_closed' => __('Closed'), 'event_staff_reply' => __('Staff Reply'), 'event_client_reply' => __('Client Reply'), 'event_staff_note' => __('Staff Note'));
    return array('title' => __('Webhooks'), 'add' => __('Add New Webhook'), 'one' => 'selected webhook', 'many' => 'selected webhooks', 'what' => __('this webhook'), 'sorts' => array('name' => 'name'), 'defsort' => 'name',
        'cols' => array(array('name', __('Name')), array('url', __('URL')), array('events', __('Active Events')), array('topics', __('Help Topics')), array('status', __('Status'))),
        'all' => function () { $o = array(); $r = db_query('SELECT id FROM ' . TABLE_PREFIX . 'webhook ORDER BY name'); while ($r && ($x = db_fetch_row($r))) if (($w = Webhook::lookup($x[0]))) $o[] = $w; return $o; },
        'row' => function ($w) use ($topics, $short) {
            $names = $topics(); $t = array(); foreach ($w->getTopicIds() as $i) $t[] = isset($names[$i]) ? $names[$i] : '#' . $i;
            $e = array(); foreach ($short as $k => $l) if (!empty($w->ht[$k])) $e[] = $l;
            $u = (string) $w->getUrl();
            return array('id' => (int) $w->getId(), 'locked' => false, 'name' => (string) $w->getName(), 'url' => strlen($u) > 50 ? substr($u, 0, 50) . '...' : $u, 'events' => implode(', ', $e), 'topics' => $t ? implode(', ', $t) : __('All'), 'status' => mg_badge($w->getStatus(), __('Active'), __('Disabled')));
        },
        'acts' => array(array('enable', __('Enable')), array('disable', __('Disable'), true), array('delete', __('Delete'), true, '1')),
        'fields' => function ($o) use ($topics, $ev) {
            $f = array(array('k' => 'name', 'label' => __('Name'), 'type' => 'text', 'required' => true), array('k' => 'status', 'label' => __('Status'), 'type' => 'check', 'text' => __('Active')),
                array('k' => 'url', 'label' => __('Payload URL'), 'type' => 'text', 'required' => true, 'help' => 'https://slack.com/api/webhooks/...'),
                array('k' => 'headers', 'label' => __('Custom Headers'), 'type' => 'textarea', 'help' => __('One per line')),
                array('k' => 'timeout', 'label' => __('Timeout'), 'type' => 'number', 'help' => __('seconds')),
                array('k' => 'max_retries', 'label' => __('Retries'), 'type' => 'number', 'help' => __('Failed deliveries are retried by cron with increasing delays (1m, 5m, 15m, 1h, 6h). 0 disables retries.')),
                array('k' => 'topic_ids', 'label' => __('Only for'), 'type' => 'multi', 'options' => st_opts($topics()), 'help' => __('Leave all unchecked to send events for all help topics.')),
                array('k' => 'i0', 'label' => __('Trigger Events'), 'type' => 'info'));
            foreach ($ev as $k => $l) $f[] = array('k' => $k, 'label' => '', 'type' => 'check', 'text' => $l);
            return $f;
        },
        'values' => function ($o) use ($ev) {
            $h = $o ? $o->ht : array();
            $v = array('name' => (string) ($o ? $h['name'] : ''), 'status' => $o ? !empty($h['status']) : true, 'url' => (string) ($o ? $h['url'] : ''), 'headers' => (string) ($o ? $h['headers'] : ''), 'timeout' => (string) ($o && $h['timeout'] ? $h['timeout'] : 10),
                'max_retries' => (string) ($o && isset($h['max_retries']) ? (int) $h['max_retries'] : 3), 'topic_ids' => $o ? array_map('strval', $o->getTopicIds()) : array());
            foreach ($ev as $k => $l) $v[$k] = $o ? !empty($h[$k]) : false;
            return $v;
        },
        'save' => function ($in, &$errors, $o) use ($ev) {
            $vars = array('name' => trim(mg_s($in, 'name')), 'url' => trim(mg_s($in, 'url')), 'headers' => mg_s($in, 'headers'), 'timeout' => (int) mg_s($in, 'timeout') ?: 10, 'max_retries' => mg_s($in, 'max_retries'), 'topic_ids' => array_map('intval', (array) (isset($in['topic_ids']) ? $in['topic_ids'] : array())));
            if (mg_b($in, 'status')) $vars['status'] = 1;
            foreach ($ev as $k => $l) if (mg_b($in, $k)) $vars[$k] = 1;
            if ($o) return $o->update($vars, $errors) ? $o : false;
            if (!($w = Webhook::create($vars, $errors))) { if (empty($errors)) $errors['err'] = __('Unable to create Webhook. Correct errors below.'); return false; }
            return $w;
        },
        'delete' => function ($o) { return $o->delete(); },
        'lookup' => function ($id) { return Webhook::lookup($id); },
        'enable' => function ($ids) { $n = 0; foreach ($ids as $i) if (db_query('UPDATE ' . TABLE_PREFIX . 'webhook SET status=1 WHERE id=' . db_input((int) $i))) $n++; return $n; },
        'disable' => function ($ids) { $n = 0; foreach ($ids as $i) if (db_query('UPDATE ' . TABLE_PREFIX . 'webhook SET status=0 WHERE id=' . db_input((int) $i))) $n++; return $n; },
    );
}

// ticket queues: only the mass actions, the list itself is drawn by the Tickets settings
function st_queue() {
    global $cfg;
    return array('title' => __('Ticket Queues'), 'add' => '', 'one' => 'selected queue', 'many' => 'selected queues', 'what' => __('this queue'), 'sorts' => array('x' => 'x'), 'defsort' => 'x', 'cols' => array(), 'acts' => array(),
        'lookup' => function ($id) { return CustomQueue::lookup($id); },
        'delete' => function ($q) use ($cfg) { return $q->getId() != $cfg->getDefaultTicketQueueId() && $q->delete(); },
        'enable' => function ($ids) { $n = 0; foreach (CustomQueue::objects()->filter(array('id__in' => $ids)) as $q) { $q->enable(); if ($q->save()) $n++; } return $n; },
        'disable' => function ($ids) { $n = 0; foreach (CustomQueue::objects()->filter(array('id__in' => $ids)) as $q) { $q->disable(); if ($q->save()) $n++; } return $n; },
    );
}

function st_res($name) {
    global $cfg, $ost;
    $t = substr($name, 3);
    $F = array();
    $check = function ($k, $label, $text = '') { return array('k' => $k, 'label' => $label, 'type' => 'check', 'text' => $text ?: __('Enable')); };
    $on = array(array('id' => '1', 'name' => __('Enable')), array('id' => '0', 'name' => __('Disable')));
    $extra = null; $tabs = null; $title = ''; $ov = null; $prep = null; $after = null;
    switch ($t) {
    case 'emails':
        $title = __('Email Settings and Options');
        $sets = array(); $r = db_query('SELECT tpl_id, name FROM ' . EMAIL_TEMPLATE_GRP_TABLE . ' WHERE isactive =1 ORDER BY name'); while ($r && ($x = db_fetch_row($r))) $sets[$x[0]] = $x[1];
        $smtp = array(array('id' => '0', 'name' => __('None: Use PHP mail function')));
        foreach (SmtpAccount::objects()->filter(['active' => 1]) as $a) if (($e = $a->getEmail())) $smtp[] = array('id' => (string) $a->getId(), 'name' => sprintf('%s <%s>', $e->getName(), $e->getEmail()));
        $F = array(
            array('k' => 'i0', 'label' => __('Note that some of the global settings can be overridden at department/email level.'), 'type' => 'info'),
            array('k' => 'default_template_id', 'label' => __('Default Template Set'), 'type' => 'select', 'options' => st_opts($sets), 'none' => __('Select Default Email Template Set')),
            array('k' => 'default_email_id', 'label' => __('Default System Email'), 'type' => 'select', 'options' => st_emails(), 'none' => __('Select One')),
            array('k' => 'alert_email_id', 'label' => __('Default Alert Email'), 'type' => 'select', 'options' => st_emails((int) $cfg->get('default_email_id')), 'none' => __('Use Default System Email (above)')),
            array('k' => 'admin_email', 'label' => __("Admin's Email Address"), 'type' => 'text'),
            $check('verify_email_addrs', __('Verify Email Addresses'), __('Verify email address domain')),
            array('k' => 'i1', 'label' => __('Incoming Emails'), 'type' => 'info'),
            $check('enable_mail_polling', __('Email Fetching')),
            $check('enable_auto_cron', '', __('Fetch on auto-cron')),
            $check('strip_quoted_reply', __('Strip Quoted Reply')),
            array('k' => 'reply_separator', 'label' => __('Reply Separator Tag'), 'type' => 'text'),
            $check('use_email_priority', __('Emailed Tickets Priority')),
            $check('accept_unregistered_email', __('Accept All Emails'), __('Accept email from unknown Users')),
            $check('add_email_collabs', __('Accept Email Collaborators'), __('Automatically add collaborators from email fields')),
            array('k' => 'i2', 'label' => __('Outgoing Emails'), 'type' => 'info'),
            array('k' => 'default_smtp_id', 'label' => __('Default MTA'), 'type' => 'select', 'options' => $smtp),
            $check('email_attachments', __('Attachments'), __('Email attachments to the user')));
        break;
    case 'kb':
        $title = __('Knowledge Base Settings and Options');
        $F = array(array('k' => 'i0', 'label' => __("Disabling knowledge base disables clients' interface."), 'type' => 'info'),
            $check('enable_kb', __('Knowledge Base Status'), __('Enable Knowledge Base')), $check('restrict_kb', '', __('Require Client Login')), $check('enable_premade', __('Canned Responses'), __('Enable Canned Responses')));
        break;
    case 'users':
        $title = __('User Settings and Options');
        $tabs = array(array('settings', __('Settings')), array('templates', __('Templates')));
        $reg = array(array('id' => 'disabled', 'name' => __('Disabled — All users are guests')), array('id' => 'public', 'name' => __('Public — Anyone can register')), array('id' => 'closed', 'name' => __('Private — Only agents can register users')));
        $F = array(
            array('k' => 'i0', 'label' => __('General Settings'), 'type' => 'info', 'tab' => 'settings'),
            array('k' => 'client_name_format', 'label' => __('Name Formatting'), 'type' => 'select', 'options' => st_names(), 'tab' => 'settings'),
            array('k' => 'client_avatar', 'label' => __('Avatar Source'), 'type' => 'select', 'options' => st_avatars(), 'tab' => 'settings'),
            array('k' => 'i1', 'label' => __('Authentication Settings'), 'type' => 'info', 'tab' => 'settings'),
            array('k' => 'clients_only', 'label' => __('Registration Required'), 'type' => 'check', 'text' => __('Require registration and login to create tickets'), 'tab' => 'settings'),
            array('k' => 'client_registration', 'label' => __('Registration Method'), 'type' => 'select', 'options' => $reg, 'tab' => 'settings'),
            array('k' => 'client_passwd_policy', 'label' => __('Password Policy'), 'type' => 'select', 'options' => st_policies(), 'tab' => 'settings'),
            array('k' => 'client_max_logins', 'label' => __('User Excessive Logins'), 'type' => 'select', 'options' => st_range(1, 10), 'tab' => 'settings', 'help' => __('failed login attempt(s) allowed before a lock-out is enforced')),
            array('k' => 'client_login_timeout', 'label' => '', 'type' => 'select', 'options' => st_range(1, 10), 'tab' => 'settings', 'help' => __('minutes locked out')),
            array('k' => 'client_session_timeout', 'label' => __('User Session Timeout'), 'type' => 'number', 'tab' => 'settings', 'help' => __('minutes')),
            array('k' => 'client_session_max_lifetime', 'label' => __('User Session Lifetime'), 'type' => 'number', 'tab' => 'settings', 'help' => __('minutes') . ' ' . __('(0 to disable)')),
            array('k' => 'allow_auth_tokens', 'label' => __('Authentication Token'), 'type' => 'check', 'text' => __('Enable use of authentication tokens to auto-login users'), 'tab' => 'settings'),
            array('k' => 'client_verify_email', 'label' => __('Client Quick Access'), 'type' => 'check', 'text' => __('Require email verification on "Check Ticket Status" page'), 'tab' => 'settings'));
        $extra = array('pages' => st_pages('users'));
        break;
    case 'agents':
        $title = __('Agent Settings and Options');
        $tabs = array(array('settings', __('Settings')), array('templates', __('Templates')));
        $F = array(
            array('k' => 'i0', 'label' => __('General Settings'), 'type' => 'info', 'tab' => 'settings'),
            array('k' => 'agent_name_format', 'label' => __('Name Formatting'), 'type' => 'select', 'options' => st_names(), 'tab' => 'settings'),
            array('k' => 'hide_staff_name', 'label' => __('Agent Identity Masking'), 'type' => 'check', 'text' => __("Hide agent's name on responses."), 'tab' => 'settings'),
            array('k' => 'agent_avatar', 'label' => __('Avatar Source'), 'type' => 'select', 'options' => st_avatars(), 'tab' => 'settings'),
            array('k' => 'disable_agent_collabs', 'label' => __('Disable Agent Collaborators'), 'type' => 'check', 'text' => __('Enable'), 'tab' => 'settings'),
            array('k' => 'i1', 'label' => __('Authentication Settings'), 'type' => 'info', 'tab' => 'settings'),
            array('k' => 'agent_passwd_policy', 'label' => __('Password Policy'), 'type' => 'select', 'options' => st_policies(), 'tab' => 'settings'),
            array('k' => 'allow_pw_reset', 'label' => __('Allow Password Resets'), 'type' => 'check', 'text' => __('Enable'), 'tab' => 'settings'),
            array('k' => 'pw_reset_window', 'label' => __('Reset Token Expiration'), 'type' => 'number', 'tab' => 'settings', 'help' => __('minutes')),
            array('k' => 'require_agent_2fa', 'label' => __('Multifactor Authentication'), 'type' => 'check', 'text' => __('Require agents to turn on 2FA'), 'tab' => 'settings'),
            array('k' => 'staff_max_logins', 'label' => __('Agent Excessive Logins'), 'type' => 'select', 'options' => st_range(1, 10), 'tab' => 'settings', 'help' => __('failed login attempt(s) allowed before a lock-out is enforced')),
            array('k' => 'staff_login_timeout', 'label' => '', 'type' => 'select', 'options' => st_range(1, 10), 'tab' => 'settings', 'help' => __('minutes locked out')),
            array('k' => 'staff_session_timeout', 'label' => __('Agent Session Timeout'), 'type' => 'number', 'tab' => 'settings', 'help' => __('minutes')),
            array('k' => 'staff_session_max_lifetime', 'label' => __('Agent Session Lifetime'), 'type' => 'number', 'tab' => 'settings', 'help' => __('minutes')),
            array('k' => 'staff_ip_binding', 'label' => __('Bind Agent Session to IP'), 'type' => 'check', 'text' => __('Enable'), 'tab' => 'settings'));
        $extra = array('pages' => st_pages('agents'));
        break;
    case 'tasks':
        $title = __('Task Settings and Options');
        $tabs = array(array('settings', __('Settings')), array('alerts', html_entity_decode(__('Alerts &amp; Notices'))));
        $seq = array(array('id' => '0', 'name' => __('Random'))); foreach (Sequence::objects() as $s) $seq[] = array('id' => (string) $s->id, 'name' => (string) $s->name);
        $pri = array(); $r = db_query('SELECT priority_id,priority_desc FROM ' . TICKET_PRIORITY_TABLE); while ($r && ($x = db_fetch_row($r))) $pri[$x[0]] = $x[1];
        $st = function ($k, $label, $checks) {
            $f = array(array('k' => $k, 'label' => $label, 'type' => 'select', 'options' => array(array('id' => '1', 'name' => __('Enable')), array('id' => '0', 'name' => __('Disable'))), 'tab' => 'alerts'));
            foreach ($checks as $ck => $cl) $f[] = array('k' => $ck, 'label' => '', 'type' => 'check', 'text' => $cl, 'tab' => 'alerts');
            return $f;
        };
        $adm = __('Admin Email') . ' (' . $cfg->getAdminEmail() . ')'; $mgr = __('Department Manager'); $mem = __('Department Members'); $asg = __('Assigned Agent / Team');
        $F = array_merge(array(
            array('k' => 'i0', 'label' => __('Global default task settings and options.'), 'type' => 'info', 'tab' => 'settings'),
            array('k' => 'task_number_format', 'label' => __('Default Task Number Format'), 'type' => 'text', 'tab' => 'settings'),
            array('k' => 'task_sequence_id', 'label' => __('Default Task Number Sequence'), 'type' => 'select', 'options' => $seq, 'tab' => 'settings'),
            array('k' => 'default_task_priority_id', 'label' => __('Default Priority'), 'type' => 'select', 'options' => st_opts($pri), 'tab' => 'settings'),
            array('k' => 'i1', 'label' => __('Attachments'), 'type' => 'info', 'tab' => 'settings')),
            $st('task_alert_active', __('New Task Alert'), array('task_alert_admin' => $adm, 'task_alert_dept_manager' => $mgr, 'task_alert_dept_members' => $mem)),
            $st('task_activity_alert_active', __('New Activity Alert'), array('task_activity_alert_laststaff' => __('Last Respondent'), 'task_activity_alert_assigned' => $asg, 'task_activity_alert_dept_manager' => $mgr)),
            $st('task_assignment_alert_active', __('Task Assignment Alert'), array('task_assignment_alert_staff' => $asg, 'task_assignment_alert_team_lead' => __('Team Lead'), 'task_assignment_alert_team_members' => __('Team Members'))),
            $st('task_transfer_alert_active', __('Task Transfer Alert'), array('task_transfer_alert_assigned' => $asg, 'task_transfer_alert_dept_manager' => $mgr, 'task_transfer_alert_dept_members' => $mem)),
            $st('task_overdue_alert_active', __('Overdue Task Alert'), array('task_overdue_alert_assigned' => $asg, 'task_overdue_alert_dept_manager' => $mgr, 'task_overdue_alert_dept_members' => $mem)));
        // the attachment settings are the configuration of the task description field
        $tf = TaskForm::objects()->one(); $df = $tf ? $tf->getForm()->getField('description') : null;
        $extra = array('fieldConfig' => $df ? array('form' => (int) $tf->get('id'), 'field' => (int) $df->get('id')) : null);
        break;
    case 'system':
        require_once INCLUDE_DIR . 'class.updatecheck.php';
        $title = __('System Settings and Preferences');
        $tabs = array(array('general', __('General')), array('datetime', __('Date and Time')), array('languages', __('System Languages')), array('files', __('Attachments')), array('updates', __('Updates')));
        $depts = array(); foreach ((array) Dept::getPublicDepartments() as $id => $name) $depts[$id] = $name;
        $sched = array(array('id' => '0', 'name' => '— ' . __('None') . ' —')); if (($ss = BusinessHoursSchedule::getSchedules())) foreach ($ss as $x) $sched[] = array('id' => (string) $x->getId(), 'name' => (string) $x->getName());
        $zones = array(); foreach (DateTimeZone::listIdentifiers() as $z) $zones[$z] = str_replace('/', ' / ', $z);
        $locales = array(array('id' => '', 'name' => __('Use Language Preference'))); foreach (Internationalization::allLocales() as $c => $n) $locales[] = array('id' => (string) $c, 'name' => (string) $n);
        $langs = array(); $langOpts = array(); foreach (Internationalization::availableLanguages() as $l) { $langs[] = $l['code']; $langOpts[] = array('id' => (string) $l['code'], 'name' => (string) Internationalization::getLanguageDescription($l['code'])); }
        $stor = array(); foreach ((array) FileStorageBackend::allRegistered() as $ch => $class) $stor[] = array('id' => (string) $ch, 'name' => (string) $class::$desc);
        $sizes = array(array('id' => '262144', 'name' => '— ' . __('Small') . ' —'));
        $next = 512 << 10; $max = strtoupper(ini_get('upload_max_filesize')); $limit = (int) $max;
        if (!$limit) $limit = 2 << 20; elseif (strpos($max, 'K')) $limit <<= 10; elseif (strpos($max, 'M')) $limit <<= 20; elseif (strpos($max, 'G')) $limit <<= 30;
        while ($next <= $limit) { $sizes[] = array('id' => (string) $next, 'name' => (string) Format::file_size($next)); $next *= 2; }
        if ($next < $limit * 2) $sizes[] = array('id' => (string) $limit, 'name' => (string) Format::file_size($limit));
        $logs = array(array('id' => '0', 'name' => __('None (Disable Logger)')), array('id' => '3', 'name' => __('DEBUG')), array('id' => '2', 'name' => __('WARN')), array('id' => '1', 'name' => __('ERROR')));
        $purge = array(array('id' => '0', 'name' => __('Never Purge Logs'))); for ($i = 1; $i <= 12; $i++) $purge[] = array('id' => (string) $i, 'name' => sprintf(_N('After %d month', 'After %d months', $i), $i));
        $acl = array(); foreach ($cfg->getACLBackendOpts() as $k => $v) $acl[] = array('id' => (string) $k, 'name' => (string) $v);
        $fmts = array(array('id' => '', 'name' => __('Locale Defaults')), array('id' => '24', 'name' => __('Locale Defaults, 24-hour Time')), array('id' => 'custom', 'name' => '— ' . __('Advanced') . ' —'));
        $pages = array(array('id' => '10', 'name' => '10'));
        $tab = function ($tb, $fields) { foreach ($fields as &$f) $f['tab'] = $tb; return $fields; };
        $F = array_merge(
            $tab('general', array(
                array('k' => 'isonline', 'label' => __('Helpdesk Status'), 'type' => 'select', 'options' => array(array('id' => '1', 'name' => __('Online')), array('id' => '0', 'name' => __('Offline')))),
                array('k' => 'helpdesk_url', 'label' => __('Helpdesk URL'), 'type' => 'text', 'required' => true),
                array('k' => 'helpdesk_title', 'label' => __('Helpdesk Name/Title'), 'type' => 'text', 'required' => true),
                array('k' => 'default_dept_id', 'label' => __('Default Department'), 'type' => 'select', 'options' => st_opts($depts), 'none' => __('Select Default Department'), 'required' => true),
                array('k' => 'force_https', 'label' => __('Force HTTPS'), 'type' => 'check', 'text' => __('Force all requests through HTTPS.')),
                array('k' => 'autolock_minutes', 'label' => __('Collision Avoidance Duration'), 'type' => 'number', 'help' => __('minutes')),
                array('k' => 'max_page_size', 'label' => __('Default Page Size'), 'type' => 'select', 'options' => st_opts(array_combine(range(5, 50, 5), range(5, 50, 5)))),
                array('k' => 'log_level', 'label' => __('Default Log Level'), 'type' => 'select', 'options' => $logs),
                array('k' => 'log_graceperiod', 'label' => __('Purge Logs'), 'type' => 'select', 'options' => $purge),
                array('k' => 'enable_avatars', 'label' => __('Show Avatars'), 'type' => 'check', 'text' => __('Show Avatars on thread view.')),
                array('k' => 'enable_richtext', 'label' => __('Enable Rich Text'), 'type' => 'check', 'text' => __('Enable html in thread entries and email correspondence.')),
                array('k' => 'allow_iframes', 'label' => __('Allow System iFrame'), 'type' => 'text', 'help' => 'eg. https://domain.tld, *.domain.tld'),
                array('k' => 'embedded_domain_whitelist', 'label' => __('Embedded Domain Whitelist'), 'type' => 'text', 'help' => 'eg. domain.tld, sub.domain.tld'),
                array('k' => 'acl', 'label' => __('ACL'), 'type' => 'text', 'help' => 'eg. 192.168.1.1, 192.168.2.2, 192.168.3.3'),
                array('k' => 'acl_backend', 'label' => __('Apply To'), 'type' => 'select', 'options' => $acl),
                array('k' => 'i0', 'label' => __('Theme Branding'), 'type' => 'info', 'text' => __('Custom colors for the header and footer.')),
                array('k' => 'header_color', 'label' => __('Header Color'), 'type' => 'color'),
                array('k' => 'footer_color', 'label' => __('Footer Color'), 'type' => 'color'),
                array('k' => 'landing_image_url', 'label' => __('Landing Image URL'), 'type' => 'text', 'help' => __('Full URL for the image displayed on the homepage.')))),
            $tab('datetime', array(
                array('k' => 'default_locale', 'label' => __('Default Locale'), 'type' => 'select', 'options' => $locales),
                array('k' => 'default_timezone', 'label' => __('Default Time Zone'), 'type' => 'select', 'options' => st_opts($zones)),
                array('k' => 'date_formats', 'label' => __('Date and Time Format'), 'type' => 'select', 'options' => $fmts),
                array('k' => 'time_format', 'label' => __('Time Format'), 'type' => 'text', 'when' => array('date_formats', 'custom'), 'help' => (string) Format::time('now')),
                array('k' => 'date_format', 'label' => __('Date Format'), 'type' => 'text', 'when' => array('date_formats', 'custom'), 'help' => (string) Format::date('now')),
                array('k' => 'datetime_format', 'label' => __('Date and Time Format'), 'type' => 'text', 'when' => array('date_formats', 'custom'), 'help' => (string) Format::datetime('now')),
                array('k' => 'daydatetime_format', 'label' => __('Day, Date and Time Format'), 'type' => 'text', 'when' => array('date_formats', 'custom'), 'help' => (string) Format::daydatetime('now')),
                array('k' => 'schedule_id', 'label' => sprintf('%s %s', __('Default'), __('Schedule')), 'type' => 'select', 'options' => $sched))),
            $tab('languages', array_merge(array(
                array('k' => 'system_language', 'label' => __('Primary Language'), 'type' => 'select', 'options' => $langOpts, 'none' => __('Select a Language')),
                array('k' => 'secondary_langs', 'label' => __('Secondary Languages'), 'type' => 'multi', 'options' => $langOpts),
                array('k' => 'i1', 'label' => __('Language-Specific Logos'), 'type' => 'info', 'text' => __('Configure custom logo URLs for each language (leave empty to use default logo)'))),
                array_map(function ($c) { return array('k' => 'lang_logo_' . $c, 'label' => Internationalization::getLanguageDescription($c), 'type' => 'text', 'help' => "https://example.com/logo-$c.png"); }, $langs))),
            $tab('files', array(
                array('k' => 'default_storage_bk', 'label' => __('Store Attachments'), 'type' => 'select', 'options' => $stor),
                array('k' => 'max_file_size', 'label' => __('Agent Maximum File Size'), 'type' => 'select', 'options' => $sizes),
                array('k' => 'files_req_auth', 'label' => __('Login required'), 'type' => 'check', 'text' => __('Require login to view any attachments')))),
            $tab('updates', array(
                array('k' => 'update_check', 'label' => __('New Version Notice'), 'type' => 'check', 'text' => __('Tell administrators when a new version is available'), 'help' => sprintf(__('About twice a day this server asks GitHub (%s) for the latest release. Nothing is sent about your helpdesk and nothing is installed automatically. This option saves as soon as you change it.'), UpdateCheck::REPO)),
                array('k' => 'i2', 'label' => __('Version'), 'type' => 'info', 'text' => sprintf(__('Installed: %s'), UpdateCheck::version()) . (UpdateCheck::available() ? ' — ' . __('Update available') : '')))));
        $ov = function ($info) use ($cfg) {
            $o = array('secondary_langs' => array_map('strval', (array) $cfg->getSecondaryLanguages()), 'update_check' => (bool) UpdateCheck::enabled());
            $ll = $cfg->get('lang_logos'); $ll = $ll ? json_decode($ll, true) : array();
            foreach (Internationalization::availableLanguages() as $l) $o['lang_logo_' . $l['code']] = isset($ll[$l['code']]) ? (string) $ll[$l['code']] : '';
            return $o;
        };
        $prep = function ($vars, $in) use ($langs) {
            $vars['secondary_langs'] = array_values(array_map('strval', (array) (isset($in['secondary_langs']) ? $in['secondary_langs'] : array()))); $vars['add_secondary_language'] = '';
            $vars['lang_logos'] = array(); foreach ($langs as $c) $vars['lang_logos'][$c] = mg_s($in, 'lang_logo_' . $c);
            return $vars;
        };
        $after = function ($in) { UpdateCheck::setEnabled(mg_b($in, 'update_check')); };
        break;
    case 'tickets':
        $title = __('Ticket Settings and Options');
        $tabs = array(array('settings', __('Settings')), array('autoresp', __('Autoresponder')), array('alerts', __('Alerts and Notices')), array('queues', __('Queues')));
        $seq = array(array('id' => '0', 'name' => '— ' . __('Random') . ' —')); foreach (Sequence::objects() as $x) $seq[] = array('id' => (string) $x->id, 'name' => (string) $x->name);
        $stat = array(); foreach (TicketStatusList::getStatuses(array('states' => array('open'))) as $x) $stat[$x->getId()] = $x->getName() . ($x->isEnabled() ? '' : ' ' . __('(disabled)'));
        $pri = array(); $r = db_query('SELECT priority_id,priority_desc FROM ' . TICKET_PRIORITY_TABLE); while ($r && ($x = db_fetch_row($r))) $pri[$x[0]] = $x[1];
        $sla = array(array('id' => '0', 'name' => '— ' . __('None') . ' —')); foreach ((array) SLA::getSLAs() as $id => $name) $sla[] = array('id' => (string) $id, 'name' => (string) $name);
        $top = array(array('id' => '0', 'name' => '— ' . __('None') . ' —')); foreach (Topic::getHelpTopics(false, Topic::DISPLAY_DISABLED) as $id => $name) $top[] = array('id' => (string) $id, 'name' => (string) $name);
        $lock = array(array('id' => (string) Lock::MODE_DISABLED, 'name' => __('Disabled')), array('id' => (string) Lock::MODE_ON_VIEW, 'name' => __('Lock on view')), array('id' => (string) Lock::MODE_ON_ACTIVITY, 'name' => __('Lock on activity')));
        $qs = array(); foreach (CustomQueue::queues() as $q) $qs[$q->id] = $q->getFullName();
        $tab = function ($tb, $fields) { foreach ($fields as &$f) $f['tab'] = $tb; return $fields; };
        $tfield = ($tf0 = TicketForm::objects()->one()) ? $tf0->getForm()->getField('message') : null;
        $adm = __('Admin Email') . ' (' . $cfg->getAdminEmail() . ')'; $mgr = __('Department Manager'); $mem = __('Department Members'); $asg = __('Assigned Agent / Team'); $last = __('Last Respondent'); $acct = __('Organization Account Manager');
        $grp = function ($k, $label, $checks) { $f = array(array('k' => $k, 'label' => $label, 'type' => 'select', 'options' => array(array('id' => '1', 'name' => __('Enable')), array('id' => '0', 'name' => __('Disable'))))); foreach ($checks as $ck => $cl) $f[] = array('k' => $ck, 'label' => '', 'type' => 'check', 'text' => $cl); return $f; };
        $F = array_merge(
            $tab('settings', array(
                array('k' => 'i0', 'label' => __('System-wide default ticket settings and options.'), 'type' => 'info'),
                array('k' => 'ticket_number_format', 'label' => __('Default Ticket Number Format'), 'type' => 'text'),
                array('k' => 'ticket_sequence_id', 'label' => __('Default Ticket Number Sequence'), 'type' => 'select', 'options' => $seq),
                array('k' => 'queue_bucket_counts', 'label' => __('Top-Level Ticket Counts'), 'type' => 'check', 'text' => __('Enable')),
                array('k' => 'default_ticket_status_id', 'label' => __('Default Status'), 'type' => 'select', 'options' => st_opts($stat), 'required' => true),
                array('k' => 'default_priority_id', 'label' => __('Default Priority'), 'type' => 'select', 'options' => st_opts($pri), 'required' => true),
                array('k' => 'default_sla_id', 'label' => __('Default SLA'), 'type' => 'select', 'options' => $sla),
                array('k' => 'default_help_topic', 'label' => __('Default Help Topic'), 'type' => 'select', 'options' => $top),
                array('k' => 'ticket_lock', 'label' => __('Lock Semantics'), 'type' => 'select', 'options' => $lock),
                array('k' => 'default_ticket_queue', 'label' => __('Default Ticket Queue'), 'type' => 'select', 'options' => st_opts($qs)),
                array('k' => 'max_open_tickets', 'label' => __('Maximum Open Tickets'), 'type' => 'number', 'help' => __('per end user')),
                array('k' => 'min_staff_reply_chars', 'label' => __('Minimum Staff Reply Length'), 'type' => 'number', 'help' => __('characters (0 disables minimum length check)')),
                array('k' => 'enable_captcha', 'label' => __('Human Verification'), 'type' => 'check', 'text' => __('Enable CAPTCHA on new web tickets.')),
                array('k' => 'collaborator_ticket_visibility', 'label' => __('Collaborator Tickets Visibility'), 'type' => 'check', 'text' => __('Enable')),
                array('k' => 'auto_claim_tickets', 'label' => __('Claim on Response'), 'type' => 'check', 'text' => __('Enable')),
                array('k' => 'auto_refer_closed', 'label' => __('Auto-refer on Close'), 'type' => 'check', 'text' => __('Enable')),
                array('k' => 'require_topic_to_close', 'label' => __('Require Help Topic to Close'), 'type' => 'check', 'text' => __('Enable')),
                array('k' => 'allow_external_images', 'label' => __('Allow External Images'), 'type' => 'check', 'text' => __('Enable')),
                array('k' => 'i1', 'label' => __('Attachments'), 'type' => 'info', 'text' => __('Size and maximum uploads setting mainly apply to web tickets.')))),
            $tab('autoresp', array(
                array('k' => 'i2', 'label' => __('Global setting - can be disabled at department or email level.'), 'type' => 'info'),
                array('k' => 'ticket_autoresponder', 'label' => __('New Ticket'), 'type' => 'check', 'text' => __('Ticket Owner')),
                array('k' => 'ticket_notice_active', 'label' => __('New Ticket by Agent'), 'type' => 'check', 'text' => __('Ticket Owner')),
                array('k' => 'message_autoresponder', 'label' => __('New Message'), 'type' => 'check', 'text' => __('Submitter: Send receipt confirmation')),
                array('k' => 'message_autoresponder_collabs', 'label' => '', 'type' => 'check', 'text' => __('Participants: Send new activity notice')),
                array('k' => 'overlimit_notice_active', 'label' => __('Overlimit Notice'), 'type' => 'check', 'text' => __('Ticket Submitter')))),
            $tab('alerts', array_merge(
                array(array('k' => 'i3', 'label' => __('New Ticket Alert'), 'type' => 'info')),
                $grp('ticket_alert_active', __('Status'), array('ticket_alert_admin' => $adm, 'ticket_alert_dept_manager' => $mgr, 'ticket_alert_dept_members' => $mem, 'ticket_alert_acct_manager' => $acct)),
                array(array('k' => 'i4', 'label' => __('New Message Alert'), 'type' => 'info')),
                $grp('message_alert_active', __('Status'), array('message_alert_laststaff' => $last, 'message_alert_assigned' => $asg, 'message_alert_dept_manager' => $mgr, 'message_alert_acct_manager' => $acct)),
                array(array('k' => 'i5', 'label' => __('New Internal Activity Alert'), 'type' => 'info')),
                $grp('note_alert_active', __('Status'), array('note_alert_laststaff' => $last, 'note_alert_assigned' => $asg, 'note_alert_dept_manager' => $mgr)),
                array(array('k' => 'i6', 'label' => __('Ticket Assignment Alert'), 'type' => 'info')),
                $grp('assigned_alert_active', __('Status'), array('assigned_alert_staff' => __('Assigned Agent'), 'assigned_alert_team_lead' => __('Team Lead'), 'assigned_alert_team_members' => __('Team Members'))),
                array(array('k' => 'i7', 'label' => __('Ticket Transfer Alert'), 'type' => 'info')),
                $grp('transfer_alert_active', __('Status'), array('transfer_alert_assigned' => $asg, 'transfer_alert_dept_manager' => $mgr, 'transfer_alert_dept_members' => $mem)),
                array(array('k' => 'i8', 'label' => __('Overdue Ticket Alert'), 'type' => 'info')),
                $grp('overdue_alert_active', __('Status'), array('overdue_alert_assigned' => $asg, 'overdue_alert_dept_manager' => $mgr, 'overdue_alert_dept_members' => $mem)),
                array(array('k' => 'i9', 'label' => __('System Alerts'), 'type' => 'info', 'text' => __('System Errors') . ' ' . __('(enabled by default)')),
                    array('k' => 'send_sql_errors', 'label' => '', 'type' => 'check', 'text' => __('SQL errors')),
                    array('k' => 'send_login_errors', 'label' => '', 'type' => 'check', 'text' => __('Excessive failed login attempts'))))));
        foreach ($F as &$ff) if ($ff['tab'] === 'alerts' && !empty($ff['k']) && $ff['type'] === 'info') unset($ff['text']);
        unset($ff);
        // the queues: their order is saved with the form, the rest is done on the queue itself
        $qrows = function () use ($cfg) {
            $all = CustomQueue::queues()->getIterator(); $out = array();
            $walk = function ($qs, $level) use ($all, &$walk, &$out, $cfg) {
                $qs->sort(function ($a) { return $a->sort; });
                foreach ($qs as $q) {
                    $out[] = array('id' => (int) $q->id, 'level' => $level, 'name' => (string) $q->getFullName(), 'creator' => (string) ($q->staff ? $q->staff->getName() : __('SYSTEM')), 'status' => (string) $q->getStatus(), 'created' => (string) Format::date($q->created), 'sort' => (int) $q->sort, 'default' => $q->getId() == $cfg->getDefaultTicketQueueId());
                    $walk($all->findAll(array('parent_id' => $q->id)), $level + 1);
                }
            };
            $walk($all->findAll(array('parent_id' => 0)), 0);
            return $out;
        };
        $extra = array('queues' => $qrows(), 'fieldConfig' => $tfield ? array('form' => (int) $tf0->get('id'), 'field' => (int) $tfield->get('id')) : null);
        $ov = function ($info) use ($qrows) { $o = array('qsort' => new stdClass); $m = array(); foreach ($qrows() as $q) $m[(string) $q['id']] = $q['sort']; if ($m) $o['qsort'] = $m; return $o; };
        $prep = function ($vars, $in) { $vars['qsort'] = array(); foreach ((array) (isset($in['qsort']) ? $in['qsort'] : array()) as $id => $n) $vars['qsort'][(int) $id] = (int) $n; return $vars; };
        break;
    case 'pages':
        $title = __('Company Profile');
        $tabs = array(array('basic', __('Basic Information')), array('site', __('Site Pages')), array('logos', __('Logos')), array('backdrops', __('Login Backdrop')));
        $form = $ost->company->getForm(); $form->addMissingFields();
        $pgs = function ($type) { $o = array(); foreach (Page::getPages() as $p) if (!strcasecmp($p->getType(), $type)) $o[$p->getId()] = $p->getName(); return st_opts($o); };
        $F = array_merge(fb_fields($form, 'basic'), array(
            array('k' => 'landing_page_id', 'label' => __('Landing Page'), 'type' => 'select', 'options' => $pgs('landing'), 'none' => __('Select Landing Page'), 'tab' => 'site', 'required' => true),
            array('k' => 'offline_page_id', 'label' => __('Offline Page'), 'type' => 'select', 'options' => $pgs('offline'), 'none' => __('Select Offline Page'), 'tab' => 'site', 'required' => true),
            array('k' => 'thank-you_page_id', 'label' => __('Default Thank-You Page'), 'type' => 'select', 'options' => $pgs('thank-you'), 'none' => __('Select Thank-You Page'), 'tab' => 'site', 'required' => true)));
        $extra = array('logos' => st_logos());
        $ov = function ($info) use ($form, $cfg) {
            return fb_values($form) + array('selected-logo' => (string) (int) $cfg->getClientLogoId(), 'selected-logo-scp' => (string) (int) $cfg->getStaffLogoId(), 'selected-logo-dark' => (string) (int) $cfg->getStaffDarkLogoId(), 'selected-backdrop' => (string) (int) $cfg->getStaffLoginBackdropId());
        };
        $prep = function ($vars, $in) use ($form) {
            $_POST = fb_source($form, $in) + $_POST;
            foreach (array('selected-logo', 'selected-logo-scp', 'selected-logo-dark', 'selected-backdrop') as $k) $vars[$k] = mg_s($in, $k);
            return $vars;
        };
        break;
    }
    return array('title' => $title, 'add' => $title, 'one' => 'settings', 'many' => 'settings', 'what' => $title, 'sorts' => array('x' => 'x'), 'defsort' => 'x', 'cols' => array(), 'acts' => array(), 'single' => true, 'tabs' => $tabs,
        'done' => function () use ($title) { return sprintf(__('Successfully updated %s.'), $title); },
        'fields' => function ($o) use ($F) { return $F; },
        'values' => function ($o) use ($F, $cfg, $ov) {
            $info = $cfg->getConfigInfo(); $v = array();
            foreach ($F as $f) {
                if ($f['type'] === 'info' || $f['type'] === 'multi') continue;
                $x = isset($info[$f['k']]) ? $info[$f['k']] : '';
                $v[$f['k']] = $f['type'] === 'check' ? !empty($x) : (string) $x;
                if ($f['type'] === 'select' && !isset($f['none']) && !empty($f['options'])) {   // a value that is not set shows as the first choice, or "Disable"
                    $ids = array_map(function ($o) { return (string) $o['id']; }, $f['options']);
                    if (!in_array($v[$f['k']], $ids, true)) $v[$f['k']] = in_array('0', $ids, true) ? '0' : $ids[0];
                }
            }
            if ($ov) $v = $ov($info) + $v;
            return $v;
        },
        'extra' => function ($o) use ($extra) { return $extra ?: new stdClass; },
        'save' => function ($in, &$errors, $o) use ($F, $t, $cfg, $prep, $after) {
            $vars = array('t' => $t);
            foreach ($F as $f) {
                if ($f['type'] === 'info') continue;
                if ($t === 'pages' && isset($f['tab']) && $f['tab'] === 'basic') continue;   // the company form is saved by itself
                if ($f['type'] === 'check') { if (mg_b($in, $f['k'])) $vars[$f['k']] = 'on'; continue; }
                $vars[$f['k']] = mg_s($in, $f['k']);
            }
            $_POST = $vars; $_FILES = array();
            if ($prep) $vars = $prep($vars, $in);
            if ($t !== 'pages') $_POST = $vars;
            else $_POST = $_POST + $vars;
            if ($cfg->updateSettings($vars, $errors)) { if ($after) $after($in); return 1; }
            if (empty($errors['err'])) $errors['err'] = sprintf('%s %s', __('Unable to update settings.'), __('Correct any errors below and try again.'));
            return false;
        },
        'lookup' => function ($id) { return null; },
    );
}
