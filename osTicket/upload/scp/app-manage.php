<?php
/*********************************************************************
    app-manage.php

    The Manage menu of the admin panel as JSON for the React screens.
    Included by app-api.php for the routes that start with "manage";
    only administrators get past the first line. One small description
    per kind of thing (help topics, SLA plans, API keys, pages ...):

        GET  r=managelist&res=sla[&p=&sort=&order=]   rows, columns, actions
        GET  r=manageitem&res=sla[&id=N]              form fields and values
        POST r=managesave&res=sla                     {id?, ...values}
        POST r=managemass&res=sla                     {action, ids[]}
**********************************************************************/
if (!$thisstaff->isAdmin())
    app_json(array('error' => 'denied', 'message' => __('Access Denied')), 403);

require_once(INCLUDE_DIR.'class.sla.php');
require_once(INCLUDE_DIR.'class.api.php');
require_once(INCLUDE_DIR.'class.page.php');
require_once(INCLUDE_DIR.'class.topic.php');
require_once(INCLUDE_DIR.'class.dept.php');
require_once(INCLUDE_DIR.'class.team.php');
require_once(INCLUDE_DIR.'class.dynamic_forms.php');
require_once(INCLUDE_DIR.'class.pagenate.php');
require_once(INCLUDE_DIR.'class.schedule.php');

function mg_fail($errors, $what, $verb) {
    $msg = isset($errors['err']) ? $errors['err'] : sprintf('%s %s',
        $verb == 'add' ? sprintf(__('Unable to add %s.'), $what) : sprintf(__('Unable to update %s.'), $what), __('Correct any errors below and try again.'));
    app_json(array('error' => 'invalid', 'message' => $msg, 'errors' => (object) $errors), 422);
}
function mg_opts($map, $keepKeys=false) {
    $o = array();
    foreach ((array) $map as $id => $name) $o[] = array('id' => $keepKeys ? (string) $id : (int) $id, 'name' => (string) $name);
    return $o;
}
function mg_s($in, $k) { return isset($in[$k]) && is_scalar($in[$k]) ? (string) $in[$k] : ''; }
function mg_b($in, $k) { return !empty($in[$k]) && $in[$k] !== 'false' && $in[$k] !== '0'; }
function mg_badge($on, $yes, $no) { return array('badge' => (bool) $on, 'label' => $on ? $yes : $no); }
function mg_ids($in) {
    $ids = array();
    foreach ((array) (isset($in['ids']) ? $in['ids'] : array()) as $i) if (is_numeric($i)) $ids[] = (int) $i;
    if (!$ids) app_json(array('error' => 'invalid', 'message' => sprintf(__('You must select at least %s.'), __('one item'))), 422);
    return $ids;
}
// the same wording as the classic pages
function mg_msg($count, $num, $one, $verb) {
    $done = array('enabled' => __('Successfully enabled %s'), 'disabled' => __('Successfully disabled %s'), 'archived' => __('Successfully archived %s'),
        'deleted' => __('Successfully deleted %s.'), 'activated' => __('Successfully activated %s'));
    $part = array('enabled' => __('%1$d of %2$d %3$s enabled'), 'disabled' => __('%1$d of %2$d %3$s disabled'), 'archived' => __('%1$d of %2$d %3$s archived'),
        'deleted' => __('%1$d of %2$d %3$s deleted'), 'activated' => __('%1$d of %2$d %3$s activated'));
    $fail = array('enabled' => __('Unable to enable %s'), 'disabled' => __('Unable to disable %s'), 'archived' => __('Unable to archive %s'),
        'deleted' => __('Unable to delete %s. They may be in use.'), 'activated' => __('Unable to activate %s'));
    if ($num && $num == $count) return array('ok' => true, 'message' => sprintf($done[$verb], $one));
    if ($num) return array('ok' => true, 'warn' => sprintf($part[$verb], $num, $count, $one));
    app_json(array('error' => 'invalid', 'message' => sprintf($fail[$verb], $one)), 422);
}

// the fields of a form with the same columns as the classic table; $disabled lists the ones switched off
function ad_form_fields($F, $disabled) {
    $out = array();
    foreach ($F->getDynamicFields() as $f) {
        $t = FormField::getFieldType($f->get('type'));
        $out[] = array('id' => (int) $f->get('id'), 'label' => (string) $f->get('label'), 'type' => (string) __($t[0]), 'visibility' => (string) $f->getVisibilityDescription(), 'name' => (string) $f->get('name'));
    }
    return $out;
}
// enable, disable or archive help topics, keeping the ticket filters that point at them in step
function mg_topic_flags($ids, $how) {
    global $cfg;
    $n = 0;
    $q = Topic::objects()->filter(array('topic_id__in' => $ids));
    if ($how != 'enable') $q->exclude(array('topic_id' => $cfg->getDefaultTopicId()));
    if ($how != 'enable') {
        $active = Topic::getHelpTopics(false, false);
        if (count(array_intersect($ids, array_keys($active))) == count($active) || count($ids) >= count(Topic::getAllHelpTopics()))
            app_json(array('error' => 'invalid', 'message' => __('At least one Topic must be Active')), 422);
    }
    foreach ($q as $t) {
        $t->setFlag(Topic::FLAG_ARCHIVED, $how == 'archive');
        $t->setFlag(Topic::FLAG_ACTIVE, $how == 'enable');
        $fa = FilterAction::objects()->filter(array('type' => 'topic', 'configuration' => '{"topic_id":' . $t->getId() . '}'));
        FilterAction::setFilterFlags($fa, 'Filter::FLAG_INACTIVE_HT', $how != 'enable');
        if ($t->save()) { $type = array('type' => 'edited', 'status' => $how == 'enable' ? 'Active' : ($how == 'archive' ? 'Archived' : 'Disabled')); Signal::send('object.edited', $t, $type); $n++; }
    }
    return $n;
}

/* ---- osTicket Form objects (plugin settings, schedule entries ...) <-> the generic field description ---- */
// the stable name of a field (the form name is a per-session hash)
function fb_key($f) { return $f->get('name') ?: $f->getFormName(); }
function fb_type($f) {
    if ($f instanceof BooleanField) return 'check';
    if ($f instanceof TextareaField) return 'textarea';
    if ($f instanceof ChoiceField) { $c = $f->getConfiguration(); return !empty($c['multiple']) ? 'multi' : 'select'; }
    if ($f instanceof DatetimeField) return 'date';
    if ($f instanceof TimeField) return 'time';
    if ($f instanceof SectionBreakField) return 'info';
    if ($f->get('widget') === 'PasswordWidget') return 'password';
    if ($f instanceof IntegerField) return 'number';
    return 'text';
}
function fb_fields($form, $tab = null) {
    $out = array();
    foreach ($form->getFields() as $f) {
        $t = fb_type($f);
        $c = $f->getConfiguration();
        $e = array('k' => fb_key($f), 'label' => (string) $f->getLocal('label'), 'type' => $t, 'required' => (bool) $f->get('required'), 'help' => (string) $f->getLocal('hint'));
        if ($tab) $e['tab'] = $tab;
        if ($t === 'select' || $t === 'multi') {
            $e['options'] = array();
            foreach ((array) $f->getChoices() as $k => $v) {
                if (is_array($v)) { foreach ($v as $k2 => $v2) $e['options'][] = array('id' => (string) $k2, 'name' => (string) $v2, 'group' => (string) $k); }
                else $e['options'][] = array('id' => (string) $k, 'name' => (string) $v);
            }
            if ($t === 'select' && !empty($c['prompt'])) $e['none'] = (string) $c['prompt'];
        }
        if ($t === 'check') $e['text'] = isset($c['desc']) ? (string) $c['desc'] : '';
        if ($t === 'info') $e['text'] = (string) $f->getLocal('hint');
        $out[] = $e;
    }
    return $out;
}
// what each field shows right now
function fb_values($form, $stored = array()) {
    $v = array();
    foreach ($form->getFields() as $f) {
        $t = fb_type($f);
        $w = $f->getWidget(); $w->parseValue(); $val = isset($w->value) ? $w->value : null;
        $k = fb_key($f);
        if ($t === 'check') $v[$k] = (bool) $val;
        elseif ($t === 'multi') $v[$k] = array_map('strval', array_keys((array) $val));
        elseif ($t === 'password') { $v[$k] = ''; if (!empty($stored[$k])) $v['_keep_' . $k] = true; }
        elseif ($t === 'select') { $v[$k] = is_array($val) ? (string) key($val) : (string) $val; }
        elseif ($t !== 'info') $v[$k] = is_scalar($val) ? (string) $val : '';
    }
    return $v;
}
// the request the classic page would have received
function fb_source($form, $in, $stored = array()) {
    $src = array();
    foreach ($form->getFields() as $f) {
        $k = fb_key($f); $sk = $f->getFormName();
        switch (fb_type($f)) {
        case 'check': if (!empty($in[$k]) && $in[$k] !== 'false') $src['_field-checkboxes'][] = $f->get('id'); break;
        case 'multi': $src[$sk] = $src[$k] = array_map('strval', (array) (isset($in[$k]) ? $in[$k] : array())); break;
        case 'info': break;
        case 'password':
            // left empty = keep what is stored
            $val = isset($in[$k]) && is_scalar($in[$k]) ? (string) $in[$k] : '';
            if ($val === '' && isset($stored[$k]) && is_scalar($stored[$k])) $val = (string) $stored[$k];
            $src[$sk] = $src[$k] = $val; break;
        default: $src[$sk] = $src[$k] = isset($in[$k]) && is_scalar($in[$k]) ? (string) $in[$k] : '';
        }
    }
    return $src;
}
function fb_errors($form) {
    $e = array();
    foreach ($form->getFields() as $f) if (($m = $f->errors())) $e[fb_key($f)] = is_array($m) ? implode(' ', $m) : (string) $m;
    return $e;
}
$mg_status = array(array('id' => 1, 'name' => __('Active')), array('id' => 0, 'name' => __('Disabled')));

/* One description per resource.
   cols:   [key, label, sort-key?]            row(o): values by column key (+ id, locked?)
   rows(): the objects for one page           count(): how many in all
   fields: [k, label, type, ...]              values(o): current values
   save(in, errors, o): the saved object or false; delete(o): true/false */
function mg_res($name) {
    global $cfg, $mg_status;
    switch ($name) {
    case 'sla':
        $sorts = array('name' => 'name', 'status' => 'flags', 'period' => 'grace_period', 'created' => 'created', 'updated' => 'updated');
        return array('title' => __('Service Level Agreements'), 'add' => __('Add New SLA Plan'), 'one' => 'selected SLA plan', 'many' => 'selected SLA plans', 'what' => __('this SLA plan'), 'sorts' => $sorts, 'defsort' => 'name',
            'cols' => array(array('name', __('Name'), 'name'), array('status', __('Status'), 'status'), array('period', __('Grace Period (hrs)'), 'period'), array('created', __('Date Added'), 'created'), array('updated', __('Last Updated'), 'updated')),
            'query' => function () { return SLA::objects(); },
            'row' => function ($o) use ($cfg) {
                return array('id' => (int) $o->getId(), 'locked' => false, 'name' => $o->getName() . ($o->getId() == $cfg->getDefaultSLAId() ? ' (' . __('Default') . ')' : ''),
                    'status' => mg_badge($o->isActive(), __('Active'), __('Disabled')), 'period' => (string) $o->getGracePeriod(), 'created' => (string) Format::date($o->getCreateDate()), 'updated' => (string) Format::datetime($o->getUpdateDate()));
            },
            'acts' => array(array('enable', __('Enable')), array('disable', __('Disable'), true), array('delete', __('Delete'), true, '1')),
            'fields' => function ($o) use ($mg_status) {
                $sch = array(); if (($ss = BusinessHoursSchedule::getSchedules())) foreach ($ss as $s) $sch[] = array('id' => (int) $s->getId(), 'name' => (string) $s->getName());
                return array(
                    array('k' => 'name', 'label' => __('Name'), 'type' => 'text'),
                    array('k' => 'isactive', 'label' => __('Status'), 'type' => 'select', 'options' => $mg_status, 'num' => true),
                    array('k' => 'grace_period', 'label' => __('Grace Period (hrs)'), 'type' => 'number', 'help' => __('Length of time in hours before a ticket becomes overdue.')),
                    array('k' => 'schedule_id', 'label' => __('Schedule'), 'type' => 'select', 'options' => $sch, 'none' => __('24/7'), 'num' => true),
                    array('k' => 'transient', 'label' => __('Transient'), 'type' => 'check', 'help' => __('SLA can be overridden on ticket transfer or help topic change')),
                    array('k' => 'disable_overdue_alerts', 'label' => __('Ticket Overdue Alerts'), 'type' => 'check', 'text' => __('<strong>Disable</strong> overdue alerts notices')),
                    array('k' => 'notes', 'label' => __('Internal Notes'), 'type' => 'textarea'));
            },
            'values' => function ($o) {
                if (!$o) return array('name' => '', 'isactive' => 1, 'grace_period' => '', 'schedule_id' => 0, 'transient' => false, 'disable_overdue_alerts' => false, 'notes' => '');
                $i = $o->getInfo();
                return array('name' => (string) $o->getName(), 'isactive' => $o->isActive() ? 1 : 0, 'grace_period' => (string) $o->getGracePeriod(), 'schedule_id' => (int) $o->schedule_id, 'transient' => (bool) $i['transient'], 'disable_overdue_alerts' => (bool) $i['disable_overdue_alerts'], 'notes' => (string) $o->notes);
            },
            'save' => function ($in, &$errors, $o) {
                $new = !$o; $o = $o ?: SLA::create();
                $v = array('id' => $new ? '' : $o->getId(), 'name' => mg_s($in, 'name'), 'isactive' => (int) mg_s($in, 'isactive'), 'grace_period' => mg_s($in, 'grace_period'), 'schedule_id' => (int) mg_s($in, 'schedule_id'), 'notes' => mg_s($in, 'notes'));
                if (mg_b($in, 'transient')) $v['transient'] = 1;
                if (mg_b($in, 'disable_overdue_alerts')) $v['disable_overdue_alerts'] = 1;
                if ($new) $v['enable_priority_escalation'] = 0;
                else { $i = $o->getInfo(); $v['enable_priority_escalation'] = $i['enable_priority_escalation']; }
                if (!$o->update($v, $errors)) return false;
                return $o;
            },
            'delete' => function ($o) use ($cfg) { return $o->getId() != $cfg->getDefaultSLAId() && $o->delete(); },
            'lookup' => function ($id) { return SLA::lookup($id); },
            'enable' => function ($ids) { return SLA::objects()->filter(array('id__in' => $ids))->update(array('flags' => SqlExpression::bitor(new SqlField('flags'), SLA::FLAG_ACTIVE))); },
            'disable' => function ($ids) { return SLA::objects()->filter(array('id__in' => $ids))->update(array('flags' => SqlExpression::bitand(new SqlField('flags'), ~SLA::FLAG_ACTIVE))); },
        );

    case 'apikey':
        $sorts = array('key' => 'apikey', 'status' => 'isactive', 'ip' => 'ipaddr', 'date' => 'created', 'created' => 'created', 'updated' => 'updated');
        return array('title' => __('API Keys'), 'add' => __('Add New API Key'), 'one' => 'selected API key', 'many' => 'selected API keys', 'what' => __('this API key'), 'sorts' => $sorts, 'defsort' => 'key', 'sql' => array('table' => API_KEY_TABLE, 'cols' => 'id,apikey,ipaddr,isactive,created,updated'),
            'cols' => array(array('key', __('API Key'), 'key'), array('ip', __('IP Address'), 'ip'), array('status', __('Status'), 'status'), array('created', __('Date Added'), 'date'), array('updated', __('Last Updated'), 'updated')),
            'row' => function ($o) { return array('id' => (int) $o['id'], 'locked' => false, 'key' => (string) $o['apikey'], 'ip' => (string) $o['ipaddr'], 'status' => mg_badge($o['isactive'], __('Active'), __('Disabled')), 'created' => (string) Format::date($o['created']), 'updated' => (string) Format::datetime($o['updated'])); },
            'acts' => array(array('enable', __('Enable')), array('disable', __('Disable'), true), array('delete', __('Delete'), true, '1')),
            'fields' => function ($o) use ($mg_status) {
                $f = array();
                if ($o) $f[] = array('k' => 'apikey', 'label' => __('API Key'), 'type' => 'readonly');
                $f[] = array('k' => 'ipaddr', 'label' => __('IP Address'), 'type' => 'text', 'readonly' => (bool) $o, 'help' => $o ? '' : __('Valid IP is required'));
                $f[] = array('k' => 'isactive', 'label' => __('Status'), 'type' => 'select', 'options' => $mg_status, 'num' => true);
                $f[] = array('k' => 'can_create_tickets', 'label' => __('Services'), 'type' => 'check', 'text' => __('Can Create Tickets <em>(XML/JSON/EMAIL)</em>'));
                $f[] = array('k' => 'can_reply_tickets', 'label' => '', 'type' => 'check', 'text' => __('Can Reply to Tickets <em>(JSON)</em>'));
                $f[] = array('k' => 'can_exec_cron', 'label' => '', 'type' => 'check', 'text' => __('Can Execute Cron'));
                $f[] = array('k' => 'notes', 'label' => __('Internal Notes'), 'type' => 'textarea');
                return $f;
            },
            'values' => function ($o) {
                if (!$o) return array('ipaddr' => '', 'isactive' => 1, 'can_create_tickets' => true, 'can_reply_tickets' => false, 'can_exec_cron' => true, 'notes' => '');
                $h = $o->getHashtable();
                return array('apikey' => (string) $h['apikey'], 'ipaddr' => (string) $h['ipaddr'], 'isactive' => (int) (bool) $h['isactive'], 'can_create_tickets' => (bool) $h['can_create_tickets'], 'can_reply_tickets' => (bool) $h['can_reply_tickets'], 'can_exec_cron' => (bool) $h['can_exec_cron'], 'notes' => (string) $h['notes']);
            },
            'save' => function ($in, &$errors, $o) {
                $v = array('ipaddr' => mg_s($in, 'ipaddr'), 'isactive' => (int) mg_s($in, 'isactive'), 'notes' => mg_s($in, 'notes'));
                foreach (array('can_create_tickets', 'can_reply_tickets', 'can_exec_cron') as $k) if (mg_b($in, $k)) $v[$k] = 1;
                if ($o) { return $o->update($v, $errors) ? $o : false; }
                $id = API::add($v, $errors);
                return $id ? API::lookup($id) : false;
            },
            'delete' => function ($o) { return $o->delete(); },
            'lookup' => function ($id) { return API::lookup($id); },
            'enable' => function ($ids) { db_query('UPDATE ' . API_KEY_TABLE . ' SET isactive=1 WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')'); return db_affected_rows(); },
            'disable' => function ($ids) { db_query('UPDATE ' . API_KEY_TABLE . ' SET isactive=0 WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')'); return db_affected_rows(); },
        );

    case 'page':
        $sorts = array('name' => 'name', 'status' => 'isactive', 'created' => 'created', 'updated' => 'updated', 'type' => 'type');
        $types = array('landing' => __('Landing Page'), 'offline' => __('Offline Page'), 'thank-you' => __('Thank-You Page'), 'other' => __('Other'));
        return array('title' => __('Site Pages'), 'add' => __('Add New Page'), 'one' => 'selected site page', 'many' => 'selected site pages', 'what' => __('this site page'), 'sorts' => $sorts, 'defsort' => 'name',
            'cols' => array(array('name', __('Name'), 'name'), array('type', __('Type'), 'type'), array('status', __('Status'), 'status'), array('created', __('Date Added'), 'created'), array('updated', __('Last Updated'), 'updated')),
            'query' => function () { return Page::objects()->filter(array('type__in' => array('other', 'landing', 'thank-you', 'offline'))); },
            'row' => function ($o) use ($types, $cfg) {
                $inuse = $o->isInUse();
                return array('id' => (int) $o->getId(), 'locked' => false, 'name' => $o->getName() . ($inuse ? ' (' . __('in-use') . ')' : ''), 'type' => isset($types[$o->getType()]) ? $types[$o->getType()] : $o->getType(),
                    'status' => mg_badge($o->isActive(), __('Active'), __('Disabled')), 'created' => (string) Format::date($o->getCreateDate()), 'updated' => (string) Format::datetime($o->getUpdateDate()));
            },
            'acts' => array(array('enable', __('Enable')), array('disable', __('Disable'), true), array('delete', __('Delete'), true, '1')),
            'fields' => function ($o) use ($mg_status, $types) {
                return array(
                    array('k' => 'name', 'label' => __('Name'), 'type' => 'text'),
                    array('k' => 'type', 'label' => __('Type'), 'type' => 'select', 'options' => mg_opts($types, true)),
                    array('k' => 'isactive', 'label' => __('Status'), 'type' => 'select', 'options' => $mg_status, 'num' => true),
                    array('k' => 'body', 'label' => __('Page Body'), 'type' => 'rich'),
                    array('k' => 'notes', 'label' => __('Internal Notes'), 'type' => 'textarea'));
            },
            'values' => function ($o) {
                if (!$o) return array('name' => '', 'type' => 'other', 'isactive' => 1, 'body' => '', 'notes' => '');
                return array('name' => (string) $o->getName(), 'type' => (string) $o->getType(), 'isactive' => $o->isActive() ? 1 : 0, 'body' => (string) $o->getBody(), 'notes' => (string) $o->notes);
            },
            'save' => function ($in, &$errors, $o) {
                $new = !$o; $o = $o ?: Page::create();
                $v = array('id' => $new ? '' : $o->getId(), 'name' => mg_s($in, 'name'), 'type' => mg_s($in, 'type'), 'isactive' => (int) mg_s($in, 'isactive'), 'body' => mg_s($in, 'body'), 'notes' => mg_s($in, 'notes'));
                if (!$o->update($v, $errors)) return false;
                return $o;
            },
            'delete' => function ($o) use ($cfg) { return !in_array($o->getId(), $cfg->getDefaultPages()) && $o->delete(); },
            'lookup' => function ($id) { return Page::lookup($id); },
            'enable' => function ($ids) { return Page::objects()->filter(array('id__in' => $ids))->update(array('isactive' => 1)); },
            'disable' => function ($ids) { global $cfg; $n = 0; foreach (Page::objects()->filter(array('id__in' => $ids)) as $p) if (!in_array($p->getId(), $cfg->getDefaultPages()) && $p->disable()) $n++; return $n; },
        );

    case 'plugin':
        global $ost;
        return array('title' => __('Installed Plugins'), 'add' => __('Add New Plugin'), 'one' => 'selected plugin', 'many' => 'selected plugins', 'what' => __('Plugin'), 'sorts' => array('name' => 'name'), 'defsort' => 'name',
            'cols' => array(array('name', sprintf('%s (%s)', __('Plugin Name'), __('Instances'))), array('version', __('Version')), array('status', __('Status')), array('installed', __('Date Installed'))),
            'all' => function () use ($ost) { $o = array(); foreach ($ost->plugins->allInstalled() as $p) if ($p instanceof Plugin) $o[] = $p; return $o; },
            'row' => function ($o) { return array('id' => (int) $o->getId(), 'locked' => false, 'name' => sprintf('%s (%d)', $o->getName(), $o->getNumInstances()) . ($o->isDefunct() ? ' (' . __('defunct — missing') . ')' : ''), 'version' => (string) $o->getVersion(),
                'status' => mg_badge($o->isActive(), __('Enabled'), __('Disabled')), 'installed' => (string) Format::datetime($o->getInstallDate())); },
            'acts' => array(array('enable', __('Enable')), array('disable', __('Disable'), true), array('delete', __('Delete'), true, '1')),
            'fields' => function ($o) use ($mg_status) {
                return array(
                    array('k' => 'info', 'label' => __('Plugin Information'), 'type' => 'info', 'text' => $o ? sprintf('%s %s — %s %s', __('Version'), $o->getVersion(), __('Installed'), Format::datetime($o->getInstallDate())) : ''),
                    array('k' => 'isactive', 'label' => __('Status'), 'type' => 'select', 'options' => array(array('id' => 1, 'name' => __('Active')), array('id' => 0, 'name' => __('Disabled'))), 'num' => true),
                    array('k' => 'notes', 'label' => __('Internal Notes'), 'type' => 'textarea', 'help' => __('Plugin description and instructions')));
            },
            'values' => function ($o) { return array('name' => (string) $o->getName(), 'isactive' => $o->isActive() ? 1 : 0, 'notes' => (string) $o->getNotes()); },
            'available' => function () { global $ost; $installed = $ost->plugins->allInstalled(); $o = array(); foreach ($ost->plugins->allInfos() as $i) { if (isset($installed[$i['install_path']])) continue; $o[] = array('path' => (string) $i['install_path'], 'name' => (string) $i['name'], 'description' => (string) ($i['description'] ?? ''), 'version' => (string) $i['version'], 'ok' => isset($i['ost_version']) ? (bool) PluginManager::isCompatible($i['ost_version']) : true, 'need' => (string) ($i['ost_version'] ?? '')); } return $o; },
            'extra' => function ($o) {
                $inst = array();
                if ($o) foreach ($o->getInstances() as $i) $inst[] = array('id' => (int) $i->getId(), 'name' => (string) $i->getName(), 'enabled' => (bool) $i->isEnabled());
                return array('instances' => $inst, 'warn' => $o && !$o->isCompatible() ? sprintf('%s osTicket v%s+', __('Plugin Requires'), $o->getosTicketVersion()) : '');
            },
            'save' => function ($in, &$errors, $o) { if (!$o) { $errors['err'] = __('Use the list of available plugins to install one.'); return false; } return $o->update(array('isactive' => (int) mg_s($in, 'isactive'), 'notes' => mg_s($in, 'notes')), $errors) ? $o : false; },
            'delete' => function ($o) { $e = array(); return $o->uninstall($e); },
            'lookup' => function ($id) { return PluginManager::lookup((int) $id); },
            'enable' => function ($ids) { $n = Plugin::objects()->filter(array('id__in' => $ids))->update(array('isactive' => 1)); PluginManager::clearCache(); return $n; },
            'disable' => function ($ids) { $n = Plugin::objects()->filter(array('id__in' => $ids))->update(array('isactive' => 0)); PluginManager::clearCache(); return $n; },
        );

    case 'topic':
        $sorts = array('name' => 'topic', 'status' => 'flags', 'type' => 'ispublic', 'priority' => 'priority_id', 'dept' => 'dept_id', 'updated' => 'updated', 'created' => 'created');
        return array('title' => __('Help Topics'), 'add' => __('Add New Help Topic'), 'one' => 'selected help topic', 'many' => 'selected help topics', 'what' => __('this help topic'), 'sorts' => $sorts, 'defsort' => 'name',
            'cols' => array(array('name', __('Help Topic'), 'name'), array('status', __('Status'), 'status'), array('type', __('Type'), 'type'), array('priority', __('Priority')), array('dept', __('Department')), array('updated', __('Last Updated'), 'updated'), array('created', __('Date Added'), 'created')),
            'query' => function () { return Topic::objects(); },
            'row' => function ($o) use ($cfg) {
                $d = $o->getDeptId() ? Dept::getNameById($o->getDeptId()) : '';
                $pr = $o->getPriorityId() ? Priority::lookup($o->getPriorityId()) : null;
                return array('id' => (int) $o->getId(), 'locked' => false, 'name' => (string) Topic::getTopicName($o->getId()) . ($o->getId() == $cfg->getDefaultTopicId() ? ' (' . __('Default') . ')' : ''),
                    'status' => mg_badge($o->isActive(), __($o->getStatus()), __($o->getStatus())), 'type' => $o->isPublic() ? __('Public') : __('Private'),
                    'priority' => $pr ? (string) $pr->getDesc() : '—', 'dept' => (string) ($d ?: '—'), 'updated' => (string) Format::datetime($o->updated), 'created' => (string) Format::datetime($o->created));
            },
            'acts' => array(array('enable', __('Enable')), array('disable', __('Disable'), true), array('archive', __('Archive'), true), array('delete', __('Delete'), true, '1')),
            'tabs' => array(array('info', __('Help Topic Information')), array('new', __('New ticket options')), array('forms', __('Forms'))),
            'fields' => function ($o) {
                $parents = array(); foreach (Topic::getAllHelpTopics() as $tid => $nm) if (!$o || $tid != $o->getId()) $parents[$tid] = $nm;
                $depts = Dept::getDepartments(array('activeonly' => true));
                $seq = array(array('id' => 0, 'name' => __('Random'))); foreach (Sequence::objects() as $s) $seq[] = array('id' => (int) $s->id, 'name' => (string) $s->name);
                $st = array(); foreach (TicketStatusList::getStatuses(array('states' => array('open'))) as $x) $st[] = array('id' => (int) $x->getId(), 'name' => (string) $x->getName() . ($x->isEnabled() ? '' : ' ' . __('(disabled)')));
                $pg = array(); if (($pages = Page::getActiveThankYouPages())) foreach ($pages as $pp) $pg[] = array('id' => (int) $pp->getId(), 'name' => (string) $pp->getName());
                $asg = array(); foreach (Staff::getStaffMembers() as $id => $nm) $asg[] = array('id' => 's' . $id, 'name' => (string) $nm, 'group' => sprintf(__('Agents (%d)'), count(Staff::getStaffMembers())));
                foreach (Team::getTeams() as $id => $nm) $asg[] = array('id' => 't' . $id, 'name' => (string) $nm, 'group' => sprintf(__('Teams (%d)'), count(Team::getTeams())));
                return array(
                    array('k' => 'not_selectable', 'label' => __('Not selectable for ticket'), 'type' => 'check', 'tab' => 'info', 'text' => __('Not selectable for ticket'), 'help' => __('Only used as a parent of other topics')),
                    array('k' => 'topic', 'label' => __('Topic'), 'type' => 'text', 'tab' => 'info'),
                    array('k' => 'status', 'label' => __('Status'), 'type' => 'select', 'tab' => 'info', 'options' => array(array('id' => 'active', 'name' => __('Active')), array('id' => 'disabled', 'name' => __('Disabled')), array('id' => 'archived', 'name' => __('Archived')))),
                    array('k' => 'ispublic', 'label' => __('Type'), 'type' => 'select', 'tab' => 'info', 'num' => true, 'options' => array(array('id' => 1, 'name' => __('Public')), array('id' => 0, 'name' => __('Private/Internal')))),
                    array('k' => 'topic_pid', 'label' => __('Parent Topic'), 'type' => 'select', 'tab' => 'info', 'options' => mg_opts($parents), 'none' => __('Top-Level Topic'), 'num' => true),
                    array('k' => 'notes', 'label' => __('Internal Notes'), 'type' => 'textarea', 'tab' => 'info'),
                    array('k' => 'dept_id', 'label' => __('Department'), 'type' => 'select', 'tab' => 'new', 'options' => mg_opts($depts), 'none' => __('System Default'), 'num' => true),
                    array('k' => 'custom-numbers', 'label' => __('Ticket Number Format'), 'type' => 'select', 'tab' => 'new', 'num' => true, 'options' => array(array('id' => 0, 'name' => __('System Default')), array('id' => 1, 'name' => __('Custom')))),
                    array('k' => 'number_format', 'label' => __('Format'), 'type' => 'text', 'tab' => 'new', 'when' => array('custom-numbers', 1), 'help' => __('e.g.') . ' ######'),
                    array('k' => 'sequence_id', 'label' => __('Sequence'), 'type' => 'select', 'tab' => 'new', 'options' => $seq, 'num' => true, 'when' => array('custom-numbers', 1)),
                    array('k' => 'status_id', 'label' => __('Status'), 'type' => 'select', 'tab' => 'new', 'options' => $st, 'none' => __('System Default'), 'num' => true),
                    array('k' => 'priority_id', 'label' => __('Priority'), 'type' => 'select', 'tab' => 'new', 'options' => mg_opts(Priority::getPriorities()), 'none' => __('System Default'), 'num' => true),
                    array('k' => 'sla_id', 'label' => __('SLA Plan'), 'type' => 'select', 'tab' => 'new', 'options' => mg_opts(SLA::getSLAs()), 'none' => __('System Default'), 'num' => true),
                    array('k' => 'page_id', 'label' => __('Thank-You Page'), 'type' => 'select', 'tab' => 'new', 'options' => $pg, 'none' => __('System Default'), 'num' => true),
                    array('k' => 'assign', 'label' => __('Auto-assign To'), 'type' => 'select', 'tab' => 'new', 'options' => $asg, 'none' => __('Unassigned'), 'zero' => '0'),
                    array('k' => 'noautoresp', 'label' => __('Auto-Response'), 'type' => 'check', 'tab' => 'new', 'text' => __('<strong>Disable</strong> new ticket auto-response')));
            },
            'values' => function ($o) {
                if (!$o) { $df = array(); foreach (TicketForm::objects() as $f) $df[] = (int) $f->get('id');
                  return array('not_selectable' => false, 'topic' => '', 'status' => 'active', 'ispublic' => 1, 'topic_pid' => 0, 'notes' => '', 'dept_id' => 0, 'custom-numbers' => 0, 'number_format' => '', 'sequence_id' => 0, 'status_id' => 0, 'priority_id' => 0, 'sla_id' => 0, 'page_id' => 0, 'assign' => '0', 'noautoresp' => false,
                    'forms' => $df, 'fields' => array()); }
                $i = $o->getInfo();
                $forms = array(); $enabled = array();
                foreach ($o->getForms() as $F) { $forms[] = (int) $F->id; foreach ($F->getDynamicFields() as $f) if (!$f->_disabled) $enabled[] = (int) $f->get('id'); }
                return array('not_selectable' => (bool) $o->get('not_selectable'), 'topic' => (string) $o->topic, 'status' => strtolower((string) $o->getStatus()), 'ispublic' => (int) (bool) $o->ispublic, 'topic_pid' => (int) $o->getPid(), 'notes' => (string) $o->notes,
                    'dept_id' => (int) $o->dept_id, 'custom-numbers' => (int) (bool) $i['custom-numbers'], 'number_format' => (string) $o->number_format, 'sequence_id' => (int) $o->sequence_id, 'status_id' => (int) $o->status_id, 'priority_id' => (int) $o->priority_id,
                    'sla_id' => (int) $o->sla_id, 'page_id' => (int) $o->page_id, 'assign' => $o->staff_id ? 's' . $o->staff_id : ($o->team_id ? 't' . $o->team_id : '0'), 'noautoresp' => (bool) $o->noautoresp, 'forms' => $forms, 'fields' => $enabled);
            },
            'extra' => function ($o) {
                // every form that may be attached, and the fields of the forms already attached
                $all = array();
                foreach (DynamicForm::objects()->filter(array('type' => 'G'))->exclude(array('flags__hasbit' => DynamicForm::FLAG_DELETED))->order_by('title') as $F)
                    $all[(int) $F->get('id')] = array('id' => (int) $F->get('id'), 'title' => (string) $F->getLocal('title'), 'fields' => ad_form_fields($F, array()));
                $forms = $o ? $o->getForms() : TicketForm::objects();
                foreach ($forms as $F) {
                    $dis = array();
                    if ($o) foreach ($F->getDynamicFields() as $f) if ($f->_disabled) $dis[] = (int) $f->get('id');
                    $all[(int) $F->get('id')] = array('id' => (int) $F->get('id'), 'title' => (string) $F->getLocal('title'), 'fields' => ad_form_fields($F, $dis), 'type' => (string) $F->get('type'));
                }
                return array('forms' => array_values($all));
            },
            'save' => function ($in, &$errors, $o) {
                $new = !$o; $o = $o ?: Topic::create();
                $v = array('id' => $new ? '' : $o->getId(), 'topic' => mg_s($in, 'topic'), 'status' => mg_s($in, 'status') ?: 'active', 'ispublic' => (int) mg_s($in, 'ispublic'), 'topic_pid' => (int) mg_s($in, 'topic_pid'), 'notes' => mg_s($in, 'notes'),
                    'dept_id' => (int) mg_s($in, 'dept_id'), 'custom-numbers' => (int) mg_s($in, 'custom-numbers'), 'number_format' => mg_s($in, 'number_format'), 'sequence_id' => (int) mg_s($in, 'sequence_id'),
                    'status_id' => (int) mg_s($in, 'status_id'), 'priority_id' => (int) mg_s($in, 'priority_id'), 'sla_id' => (int) mg_s($in, 'sla_id'), 'page_id' => (int) mg_s($in, 'page_id'), 'assign' => mg_s($in, 'assign'),
                    'not_selectable' => mg_b($in, 'not_selectable') ? 1 : 0,
                    'forms' => array_map('intval', (array) (isset($in['forms']) ? $in['forms'] : array())), 'fields' => array_map('intval', (array) (isset($in['fields']) ? $in['fields'] : array())));
                if (mg_b($in, 'noautoresp')) $v['noautoresp'] = 1;
                if (!$o->update($v, $errors)) return false;
                return $o;
            },
            'delete' => function ($o) use ($cfg) { return $o->getId() != $cfg->getDefaultTopicId() && $o->delete(); },
            'lookup' => function ($id) { return Topic::lookup($id); },
            'enable' => function ($ids) { return mg_topic_flags($ids, 'enable'); },
            'disable' => function ($ids) { return mg_topic_flags($ids, 'disable'); },
            'archive' => function ($ids) { return mg_topic_flags($ids, 'archive'); },
        );
    }
    app_json(array('error' => 'route', 'message' => 'Unknown resource'), 404);
}


/* ---- plugins: install, and the instances of a plugin with their settings ---- */
if ($route === 'manageplugininstall') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') app_json(array('error' => 'method', 'message' => 'POST required'), 405);
    $in = app_body();
    if (!($p = $ost->plugins->install(mg_s($in, 'path')))) app_json(array('error' => 'invalid', 'message' => sprintf(__('Unable to add %s.'), __('Plugin'))), 422);
    app_json(array('ok' => true, 'id' => (int) $p->getId(), 'message' => sprintf(__('Successfully installed %s'), __('a plugin'))));
}
if (in_array($route, array('manageplugininstance', 'managepluginsaveinstance', 'managepluginmass'))) {
    $in = $route === 'manageplugininstance' ? $_GET : app_body();
    $plugin = PluginManager::lookup((int) mg_s($in, 'id'));
    if (!$plugin || $plugin->isDefunct()) app_json(array('error' => 'item', 'message' => sprintf(__('%s: Unknown or invalid ID.'), __('Plugin'))), 404);
    $xid = (int) mg_s($in, 'xid');
    $inst = $xid ? $plugin->getInstance($xid) : null;
    if ($xid && !$inst) app_json(array('error' => 'item', 'message' => sprintf(__('%s: Unknown or invalid ID.'), __('Plugin Instance'))), 404);
    if ($route === 'manageplugininstance') {
        $form = $inst ? $inst->getForm() : $plugin->getConfigForm($plugin->getNewInstanceDefaults($_GET));
        $fields = array(
            array('k' => 'name', 'label' => __('Name'), 'type' => 'text', 'tab' => 'instance'),
            array('k' => 'isactive', 'label' => __('Status'), 'type' => 'select', 'tab' => 'instance', 'num' => true, 'options' => array(array('id' => 1, 'name' => __('Enabled')), array('id' => 0, 'name' => __('Disabled')))),
            array('k' => 'notes', 'label' => __('Internal Notes'), 'type' => 'textarea', 'tab' => 'instance', 'help' => __('Instance description and notes')));
        $values = array('name' => $inst ? (string) $inst->getName() : '', 'isactive' => $inst ? ($inst->isEnabled() ? 1 : 0) : 1, 'notes' => $inst ? (string) $inst->notes : '');
        foreach (fb_fields($form, 'config') as $f) $fields[] = $f;
        $values += fb_values($form, $inst ? (array) $inst->getConfiguration() : array());
        app_json(array('isNew' => !$inst, 'title' => $inst ? __('Update Instance') : __('Add New Instance'), 'fields' => $fields, 'values' => $values, 'tabs' => array(array('instance', __('Instance')), array('config', __('Config'))),
            'plugin' => array('id' => (int) $plugin->getId(), 'name' => (string) $plugin->getName()), 'csrf' => $ost->getCSRFToken()));
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') app_json(array('error' => 'method', 'message' => 'POST required'), 405);
    if ($route === 'managepluginsaveinstance') {
        // the configuration form reads the request itself and numbers its fields as it is built: build it now, from the request,
        // read the field numbers (for the check boxes) from that very form, then hand it the finished data
        $_POST = (array) $in;
        if ($inst) $form = $inst->getForm();
        else $form = $plugin->getConfigForm();
        $vars = fb_source($form, $in, $inst ? (array) $inst->getConfiguration() : array()) + array('name' => mg_s($in, 'name'), 'isactive' => (int) mg_s($in, 'isactive'), 'notes' => mg_s($in, 'notes'));
        $form->data($vars);
        $_POST = $vars;
        $errors = array();
        if ($inst) { $ok = $inst->update($vars, $errors); $form2 = $inst->getForm(); }
        else { $ok = $plugin->addInstance($vars, $errors); $form2 = $plugin->getConfigForm(); }
        if (!$ok) {
            $errors += fb_errors($form2);
            if (!isset($errors['err'])) $errors['err'] = sprintf(__('Unable to %s %s.'), $inst ? __('update') : __('add'), __('Plugin Instance'));
            app_json(array('error' => 'invalid', 'message' => $errors['err'], 'errors' => (object) $errors), 422);
        }
        PluginManager::clearCache();
        app_json(array('ok' => true, 'id' => (int) $plugin->getId(), 'message' => sprintf('%s %s', __('Instance'), __('Updated Successfully'))));
    }
    // mass actions on instances
    $ids = mg_ids($in);
    $act = strtolower(mg_s($in, 'action'));
    $q = $plugin->instances->filter(array('id__in' => $ids));
    $flag = PluginInstance::FLAG_ENABLED;
    if ($act === 'enable') $q->update(array('flags' => SqlExpression::bitor(new SqlField('flags'), $flag)));
    elseif ($act === 'disable') $q->update(array('flags' => SqlExpression::bitand(new SqlField('flags'), ~$flag)));
    elseif ($act === 'delete') foreach ($q as $i) $i->delete();
    else app_json(array('error' => 'invalid', 'message' => __('Unknown Action')), 422);
    PluginManager::clearCache();
    app_json(array('ok' => true, 'message' => __('Successfully updated')));
}

$R = mg_res(isset($_GET['res']) ? (string) $_GET['res'] : '');
$one = $R['one']; $many = $R['many'];
$pick = function ($count) use ($one, $many) { return _N($one, $many, $count); };

if ($route === 'managelist') {
    $sort = isset($_GET['sort']) && isset($R['sorts'][strtolower($_GET['sort'])]) ? strtolower($_GET['sort']) : $R['defsort'];
    $dir = isset($_GET['order']) && strtoupper($_GET['order']) === 'DESC' ? 'DESC' : 'ASC';
    $per = max(1, (int) $cfg->getPageSize());
    if (isset($R['all'])) {
        $all = $R['all'](); $count = count($all);
    } elseif (isset($R['sql'])) {
        $count = db_count('SELECT COUNT(*) FROM ' . $R['sql']['table']);
    } else {
        $q = $R['query']();
        $count = $q->count();
    }
    $pages = max(1, (int) ceil($count / $per));
    $p = min($pages, isset($_GET['p']) && is_numeric($_GET['p']) ? max(1, (int) $_GET['p']) : 1);
    $rows = array();
    if (isset($R['all'])) {
        foreach (array_slice($all, ($p - 1) * $per, $per) as $o) $rows[] = $R['row']($o);
    } elseif (isset($R['sql'])) {
        $res = db_query('SELECT ' . $R['sql']['cols'] . ' FROM ' . $R['sql']['table'] . ' ORDER BY ' . $R['sorts'][$sort] . ' ' . $dir . ' LIMIT ' . (($p - 1) * $per) . ',' . $per);
        while ($res && ($r = db_fetch_array($res))) $rows[] = $R['row']($r);
    } else {
        $q->order_by(($dir === 'DESC' ? '-' : '') . $R['sorts'][$sort])->limit($per)->offset(($p - 1) * $per);
        foreach ($q as $o) $rows[] = $R['row']($o);
    }
    $cols = array(); foreach ($R['cols'] as $c) $cols[] = array('k' => $c[0], 'label' => $c[1], 'sort' => isset($c[2]) ? $c[2] : '');
    $acts = array(); foreach ($R['acts'] as $a) $acts[] = array('id' => $a[0], 'label' => $a[1], 'danger' => !empty($a[2]), 'ask' => isset($a[3]) ? $a[3] : '');
    app_json(array('title' => $R['title'], 'add' => $R['add'], 'cols' => $cols, 'acts' => $acts, 'rows' => $rows, 'total' => (int) $count, 'page' => $p, 'pages' => $pages, 'sort' => $sort, 'order' => $dir, 'available' => isset($R['available']) ? $R['available']() : null, 'csrf' => $ost->getCSRFToken()));
}

if ($route === 'manageitem') {
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $o = null;
    if ($id && !($o = $R['lookup']($id))) app_json(array('error' => 'item', 'message' => sprintf(__('%s: Unknown or invalid ID.'), $R['what'])), 404);
    $out = array('isNew' => !$id, 'title' => $id ? $R['what'] : $R['add'], 'tabs' => isset($R['tabs']) ? $R['tabs'] : null, 'fields' => $R['fields']($o), 'values' => $R['values']($o), 'csrf' => $ost->getCSRFToken());
    if (isset($R['extra'])) $out['extra'] = $R['extra']($o);
    app_json($out);
}

if ($route === 'managesave') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') app_json(array('error' => 'method', 'message' => 'POST required'), 405);
    $in = app_body();
    $id = !empty($in['id']) ? (int) $in['id'] : 0;
    $o = null;
    if ($id && !($o = $R['lookup']($id))) app_json(array('error' => 'item', 'message' => sprintf(__('%s: Unknown or invalid ID.'), $R['what'])), 404);
    $errors = array();
    if (!($saved = $R['save']($in, $errors, $o))) mg_fail($errors, $R['what'], $id ? 'update' : 'add');
    if (!$id && is_object($saved)) { $type = array('type' => 'created'); Signal::send('object.created', $saved, $type); }
    $sid = is_object($saved) ? (int) $saved->getId() : (int) $saved;
    app_json(array('ok' => true, 'id' => $sid, 'message' => $id ? sprintf(__('Successfully updated %s.'), $R['what']) : sprintf(__('Successfully added %s.'), $R['what'])));
}

if ($route === 'managemass') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') app_json(array('error' => 'method', 'message' => 'POST required'), 405);
    $in = app_body();
    $ids = mg_ids($in);
    $act = strtolower(mg_s($in, 'action'));
    $label = $pick(count($ids));
    $n = 0;
    if ($act === 'enable') app_json(mg_msg(count($ids), (int) $R['enable']($ids), $label, 'enabled'));
    if ($act === 'disable') app_json(mg_msg(count($ids), (int) $R['disable']($ids), $label, 'disabled'));
    if ($act === 'archive' && isset($R['archive'])) app_json(mg_msg(count($ids), (int) $R['archive']($ids), $label, 'archived'));
    if ($act === 'delete') {
        foreach ($ids as $i) if (($o = $R['lookup']($i)) && $R['delete']($o)) $n++;
        app_json(mg_msg(count($ids), $n, $label, 'deleted'));
    }
    app_json(array('error' => 'invalid', 'message' => __('Unknown action')), 422);
}

app_json(array('error' => 'route', 'message' => 'Unknown route'), 404);
