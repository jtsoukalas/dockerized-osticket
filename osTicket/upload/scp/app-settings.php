<?php
/*********************************************************************
    app-settings.php

    The Settings menu for the React admin panel: every tab is a plain list of
    fields (key, label, type) whose values come from the configuration and are
    saved through Config::updateSettings(), exactly as the classic pages did.
    Used by app-manage.php as the resources "set<tab>" (setemails, setkb,
    setusers, setagents, settasks).
**********************************************************************/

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

function st_res($name) {
    global $cfg;
    $t = substr($name, 3);
    $F = array();
    $check = function ($k, $label, $text = '') { return array('k' => $k, 'label' => $label, 'type' => 'check', 'text' => $text ?: __('Enable')); };
    $on = array(array('id' => '1', 'name' => __('Enable')), array('id' => '0', 'name' => __('Disable')));
    $extra = null; $tabs = null; $title = '';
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
    }
    return array('title' => $title, 'add' => $title, 'one' => 'settings', 'many' => 'settings', 'what' => $title, 'sorts' => array('x' => 'x'), 'defsort' => 'x', 'cols' => array(), 'acts' => array(), 'single' => true, 'tabs' => $tabs,
        'done' => function () use ($title) { return sprintf(__('Successfully updated %s.'), $title); },
        'fields' => function ($o) use ($F) { return $F; },
        'values' => function ($o) use ($F, $cfg) {
            $info = $cfg->getConfigInfo(); $v = array();
            foreach ($F as $f) {
                if ($f['type'] === 'info') continue;
                $x = isset($info[$f['k']]) ? $info[$f['k']] : '';
                $v[$f['k']] = $f['type'] === 'check' ? !empty($x) : (string) $x;
                if ($f['type'] === 'select' && !isset($f['none']) && !empty($f['options'])) {   // a value that is not set shows as the first choice, or "Disable"
                    $ids = array_map(function ($o) { return (string) $o['id']; }, $f['options']);
                    if (!in_array($v[$f['k']], $ids, true)) $v[$f['k']] = in_array('0', $ids, true) ? '0' : $ids[0];
                }
            }
            return $v;
        },
        'extra' => function ($o) use ($extra) { return $extra ?: new stdClass; },
        'save' => function ($in, &$errors, $o) use ($F, $t, $cfg) {
            $vars = array('t' => $t);
            foreach ($F as $f) {
                if ($f['type'] === 'info') continue;
                if ($f['type'] === 'check') { if (mg_b($in, $f['k'])) $vars[$f['k']] = 'on'; continue; }
                $vars[$f['k']] = mg_s($in, $f['k']);
            }
            $_POST = $vars;
            if ($cfg->updateSettings($vars, $errors)) return 1;
            if (empty($errors['err'])) $errors['err'] = sprintf('%s %s', __('Unable to update settings.'), __('Correct any errors below and try again.'));
            return false;
        },
        'lookup' => function ($id) { return null; },
    );
}
