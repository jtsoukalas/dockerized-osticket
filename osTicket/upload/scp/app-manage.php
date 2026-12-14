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

/* ---- schedules: plain values for the entry form (the classic one went through date widgets) ---- */
function sc_clean_time($v) { $t = DateTime::createFromFormat('!H:i', trim((string) $v)); return $t ? $t : null; }
// the entry as the form shows it
function sc_entry_values($e) {
    $i = $e->getInfo();
    $starts = $e->getStartsDatetime(); $ends = $e->getEndsDatetime();
    $v = array('name' => (string) $e->getName(), 'repeats' => (string) $i['repeats'], 'starts_on' => $starts->format('Y-m-d'), 'starts_at' => $starts->format('H:i'), 'ends_at' => $ends->format('H:i'),
        'allday' => (bool) $e->isFullDay(), 'stops_on' => $i['stops_on'] ? $e->getStopsDatetime()->format('Y-m-d') : '',
        'weekly_day' => '', 'monthly' => 'day', 'monthly_day' => '', 'yearly' => 'date', 'yearly_month' => '', 'yearly_day' => '');
    switch ($i['repeats']) {
    case 'weekly': $v['weekly_day'] = (string) $i['day']; break;
    case 'weekdays': case 'weekends': $v['weekly_day'] = $i['repeats']; $v['repeats'] = 'weekly'; break;
    case 'monthly': $v['monthly'] = $i['week'] ? (string) $i['week'] : 'day'; $v['monthly_day'] = (string) $i['day']; break;
    case 'yearly': $v['yearly'] = $i['week'] ? (string) $i['week'] : 'date'; $v['yearly_month'] = (string) $i['month']; $v['yearly_day'] = (string) $i['day']; break;
    }
    return $v;
}
function sc_entry_fields($tz, $holidays) {
    $req = __('Selection required');
    $weeks = array('1' => __('First'), '2' => __('Second'), '3' => __('Third'), '4' => __('Fourth'), '5' => __('Fifth'), '-1' => __('Last'));
    $days = mg_opts(ScheduleEntry::getTranslatedDays(), true);
    $rep = array('repeats', 'weekly'); 
    return array(
        array('k' => 'name', 'label' => __('Name'), 'type' => 'text'),
        array('k' => 'starts_on', 'label' => __('Starts on'), 'type' => 'date'),
        array('k' => 'allday', 'label' => __('All Day'), 'type' => 'check', 'text' => __('Full 24-hour day')),
        array('k' => 'starts_at', 'label' => __('Starts at'), 'type' => 'time', 'when' => array('allday', false)),
        array('k' => 'ends_at', 'label' => __('Ends at'), 'type' => 'time', 'when' => array('allday', false)),
        array('k' => 'repeats', 'label' => __('Repeats'), 'type' => 'select', 'options' => mg_opts(ScheduleEntry::getFrequencies(), true)),
        array('k' => 'stops_on', 'label' => __('Until'), 'type' => 'date', 'help' => __('Forever'), 'when' => array('repeats', array('daily', 'weekly', 'monthly', 'yearly'))),
        array('k' => 'weekly_day', 'label' => __('Day of the Week'), 'type' => 'select', 'options' => array_merge($days, array(array('id' => 'weekdays', 'name' => sprintf('%s (%s)', __('Weekdays'), __('Mon-Fri'))), array('id' => 'weekends', 'name' => sprintf('%s (%s)', __('Weekends'), __('Sat-Sun'))))), 'none' => __('Select Day of the Week'), 'when' => array('repeats', 'weekly')),
        array('k' => 'monthly', 'label' => __('On the'), 'type' => 'select', 'options' => mg_opts(array('day' => __('Day of the Month Entered')) + $weeks, true), 'when' => array('repeats', 'monthly')),
        array('k' => 'monthly_day', 'label' => __('Day'), 'type' => 'select', 'options' => $days, 'none' => __('Day'), 'when' => array(array('repeats', 'monthly'), array('monthly', 'day', true))),
        array('k' => 'yearly', 'label' => __('On the'), 'type' => 'select', 'options' => mg_opts(array('date' => __('Date Entered')) + $weeks, true), 'when' => array('repeats', 'yearly')),
        array('k' => 'yearly_day', 'label' => __('Day'), 'type' => 'select', 'options' => $days, 'none' => __('Day'), 'when' => array(array('repeats', 'yearly'), array('yearly', 'date', true))),
        array('k' => 'yearly_month', 'label' => __('In'), 'type' => 'select', 'options' => mg_opts(ScheduleEntry::getMonths(), true), 'none' => __('Month'), 'when' => array(array('repeats', 'yearly'), array('yearly', 'date', true))));
}
// the same checks and the same columns as ScheduleEntryForm::process()
function sc_entry_process($sch, $in, $eid, &$errors) {
    $req = __('Selection required'); $need = __('This is a required field');
    $name = trim(mg_s($in, 'name')); $rep = mg_s($in, 'repeats'); $all = mg_b($in, 'allday');
    if ($name === '') $errors['name'] = $need;
    if (!isset(ScheduleEntry::getFrequencies()[$rep])) $errors['repeats'] = $req;
    $startsOn = DateTime::createFromFormat('!Y-m-d', mg_s($in, 'starts_on'));
    if (!$startsOn) $errors['starts_on'] = __('Valid Start Date required');
    $stopsOn = null;
    if ($rep !== 'never' && mg_s($in, 'stops_on') !== '') {
        $stopsOn = DateTime::createFromFormat('!Y-m-d', mg_s($in, 'stops_on'));
        if (!$stopsOn) $errors['stops_on'] = __('Valid Start Date required');
        elseif ($startsOn && $stopsOn->getTimestamp() <= $startsOn->getTimestamp()) $errors['stops_on'] = __('Must be in the future');
    }
    $sa = '00:00'; $ea = '23:59';
    if (!$all) {
        $a = sc_clean_time(mg_s($in, 'starts_at')); $b = sc_clean_time(mg_s($in, 'ends_at'));
        if (!$a) $errors['starts_at'] = $need;
        if (!$b) $errors['ends_at'] = $need;
        if ($a && $b) { if ($a->getTimestamp() >= $b->getTimestamp() + 59) $errors['ends_at'] = __('Invalid time span'); $sa = $a->format('H:i'); $ea = $b->format('H:i'); }
    }
    $wd = mg_s($in, 'weekly_day'); $mo = mg_s($in, 'monthly'); $yr = mg_s($in, 'yearly');
    if ($rep === 'weekly' && !in_array($wd, array('1', '2', '3', '4', '5', '6', '7', 'weekdays', 'weekends'), true)) $errors['weekly_day'] = $req;
    if ($rep === 'monthly') { if ($mo === '') $errors['monthly'] = $req; elseif ($mo !== 'day' && !isset(ScheduleEntry::getTranslatedDays()[(int) mg_s($in, 'monthly_day')])) $errors['monthly_day'] = $req; }
    if ($rep === 'yearly') {
        if ($yr === '') $errors['yearly'] = $req;
        elseif ($yr !== 'date') {
            if (!isset(ScheduleEntry::getTranslatedDays()[(int) mg_s($in, 'yearly_day')])) $errors['yearly_day'] = $req;
            if (!isset(ScheduleEntry::getMonths()[(int) mg_s($in, 'yearly_month')])) $errors['yearly_month'] = $req;
        }
    }
    if ($errors) return false;
    $vars = array('name' => $name, 'repeats' => $rep);
    $dt = DateTimeImmutable::createFromMutable($startsOn);
    list($h, $m) = explode(':', $sa); $starts = $dt->setTime($h, $m, 0);
    list($h, $m) = explode(':', $ea); $ends = $dt->setTime($h, $m, $m == '00' ? 0 : 59);
    $vars['starts_on'] = $starts->format('Y-m-d'); $vars['starts_at'] = $starts->format('H:i:s');
    $vars['ends_on'] = $ends->format('Y-m-d'); $vars['ends_at'] = $ends->format('H:i:s');
    if ($stopsOn) $vars['stops_on'] = $stopsOn->format('Y-m-d H:i:s');
    switch ($rep) {
    case 'weekly':
        if ($wd === 'weekdays' || $wd === 'weekends') $vars['repeats'] = $wd; else $vars['day'] = (int) $wd;
        break;
    case 'monthly':
        if ($mo === 'day') $vars['day'] = (int) $startsOn->format('d'); else { $vars['week'] = (int) $mo; $vars['day'] = (int) mg_s($in, 'monthly_day'); }
        break;
    case 'yearly':
        if ($yr === 'date') { $vars['day'] = (int) $startsOn->format('d'); $vars['month'] = (int) $startsOn->format('m'); }
        else { $vars['week'] = (int) $yr; $vars['day'] = (int) mg_s($in, 'yearly_day'); $vars['month'] = (int) mg_s($in, 'yearly_month'); }
        break;
    }
    $chk = $vars; if ($eid) $chk['id'] = $eid;
    if (!$sch->isEntryUnique($chk, $errors)) return false;
    // columns this kind of entry does not use are cleared
    return $vars + array('stops_on' => null, 'day' => null, 'week' => null, 'month' => null);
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

    case 'schedule':
        $sorts = array('name' => 'name', 'type' => 'flags', 'created' => 'created', 'updated' => 'updated');
        return array('title' => __('Schedules'), 'add' => __('Add New Schedule'), 'one' => 'selected schedule', 'many' => 'selected schedules', 'what' => __('this schedule'), 'sorts' => $sorts, 'defsort' => 'name',
            'cols' => array(array('name', __('Name'), 'name'), array('type', __('Type'), 'type'), array('created', __('Created'), 'created'), array('updated', __('Last Updated'), 'updated')),
            'query' => function () { return Schedule::objects(); },
            'row' => function ($o) {
                return array('id' => (int) $o->getId(), 'locked' => false, 'name' => $o->getName() . ' (' . $o->getNumEntries() . ')', 'type' => (string) $o->getTypeDesc(), 'created' => (string) Format::date($o->getCreated()), 'updated' => (string) Format::datetime($o->getUpdated()));
            },
            'acts' => array(array('delete', __('Delete'), true, '1')),
            'fields' => function ($o) {
                $tz = array(); foreach (DateTimeZone::listIdentifiers() as $z) $tz[] = array('id' => $z, 'name' => str_replace('/', ' / ', $z));
                return array(
                    array('k' => 'name', 'label' => __('Name'), 'type' => 'text'),
                    $o ? array('k' => 'type', 'label' => __('Type'), 'type' => 'readonly') : array('k' => 'type', 'label' => __('Type'), 'type' => 'select', 'options' => mg_opts(Schedule::getTypes(), true)),
                    array('k' => 'timezone', 'label' => __('Timezone'), 'type' => 'select', 'options' => $tz, 'none' => __("Schedule's timezone"), 'zero' => '', 'help' => __('Leave selection empty for Floating Timezone')),
                    array('k' => 'description', 'label' => __('Description'), 'type' => 'textarea'));
            },
            'values' => function ($o) {
                if (!$o) return array('name' => '', 'type' => 'bizhrs', 'timezone' => '', 'description' => '', 'holidays' => array());
                return array('name' => (string) $o->getName(), 'type' => (string) $o->getTypeDesc(), 'timezone' => (string) $o->timezone, 'description' => (string) $o->description, 'holidays' => array_map('intval', $o->getHolidays() ?: array()));
            },
            'clone' => function ($src, $v) { $v['type'] = $src->isBusinessHours() ? 'bizhrs' : 'hdays'; $v['timezone'] = (string) $src->timezone; $v['description'] = 'Copy of ' . $src->getName(); $v['clone_from'] = (int) $src->getId(); return $v; },
            'extra' => function ($o) {
                if (!$o) return array('entries' => array(), 'bizhrs' => false);
                $ents = array();
                foreach (ScheduleEntry::objects()->filter(array('schedule_id' => $o->getId()))->order_by('sort', 'name') as $e)
                    $ents[] = array('id' => (int) $e->getId(), 'name' => (string) $e->getName(), 'desc' => html_entity_decode(strip_tags($e->getDesc()), ENT_QUOTES, 'UTF-8'), 'updated' => (string) Format::datetime($e->getUpdated()));
                $hol = array();
                if ($o->isBusinessHours()) foreach (HolidaysSchedule::getSchedules() as $h) $hol[] = array('id' => (int) $h->getId(), 'name' => (string) $h->getName(), 'n' => (int) $h->getNumEntries());
                return array('entries' => $ents, 'bizhrs' => (bool) $o->isBusinessHours(), 'holidays' => $hol, 'tz' => (string) $o->getTimezone());
            },
            'save' => function ($in, &$errors, $o) {
                $name = trim(mg_s($in, 'name')); $tz = mg_s($in, 'timezone');
                if ($name === '') $errors['name'] = __('This is a required field');
                elseif (($same = Schedule::getIdByName($name)) && (!$o || $same != $o->getId())) $errors['name'] = __('Name already in use');
                if ($tz !== '' && !in_array($tz, DateTimeZone::listIdentifiers(), true)) $errors['timezone'] = __('Selection required');
                $type = mg_s($in, 'type'); $src = null;
                if (!$o) {
                    if (!isset(Schedule::getTypes()[$type])) $errors['type'] = __('Selection required');
                    if (($cid = (int) mg_s($in, 'clone_from')) && ($src = Schedule::lookup($cid)) && !$errors && strcasecmp($src->getType(), $type))
                        $errors['type'] = sprintf(__('Type must be of %s to clone this Schedule'), $src->getTypeDesc());
                }
                if ($errors) return false;
                $hol = array(); foreach ((array) (isset($in['holidays']) ? $in['holidays'] : array()) as $h) if (is_numeric($h)) $hol[] = (int) $h;
                if ($o) {
                    foreach (array('name' => $name, 'timezone' => $tz ?: null, 'description' => mg_s($in, 'description')) as $k => $v) $o->set($k, $v);
                    if (!$o->save(true)) return false;
                    if ($o->isBusinessHours()) $o->saveConfiguration(array('holidays' => $hol));
                    return $o;
                }
                $s = Schedule::create(array('name' => $name, 'timezone' => $tz ?: null, 'description' => mg_s($in, 'description')));
                if (!$s) return false;
                $s->setFlag(Schedule::FLAG_BIZHRS, $type == 'bizhrs');
                if (!$s->save()) return false;
                if ($s->isBusinessHours()) $s->saveConfiguration(array('holidays' => $hol));
                if ($src) $s->cloneEntries($src);
                return $s;
            },
            'delete' => function ($o) { $id = (int) $o->getId(); if (!$o->delete()) return false; db_query('DELETE FROM ' . CONFIG_TABLE . ' WHERE namespace=' . db_input('schedule.' . $id)); return true; },
            'lookup' => function ($id) { return Schedule::lookup($id); },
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

/* ---- schedules: entries and the diagnostic ---- */
if ($route === 'managescheduleentry' || $route === 'managesaveentry' || $route === 'managescheduleentries' || $route === 'managediagnostic') {
    $in = $route === 'managesaveentry' || $route === 'managescheduleentries' ? app_body() : $_GET;
    if (in_array($route, array('managesaveentry', 'managescheduleentries')) && $_SERVER['REQUEST_METHOD'] !== 'POST') app_json(array('error' => 'method', 'message' => 'Wrong method'), 405);
    $sch = Schedule::lookup((int) mg_s($in, 'id'));
    if (!$sch) app_json(array('error' => 'item', 'message' => sprintf(__('%s: Unknown or invalid ID.'), __('Schedule'))), 404);
    $eid = (int) mg_s($in, 'xid'); $e = null;
    if ($eid && (!($e = ScheduleEntry::lookup($eid)) || $e->getScheduleId() != $sch->getId())) app_json(array('error' => 'item', 'message' => __('Unknown Entry')), 404);
    if ($route === 'managescheduleentry') {
        $v = $e ? sc_entry_values($e) : array('name' => '', 'repeats' => 'weekly', 'starts_on' => date('Y-m-d'), 'starts_at' => $sch->isBusinessHours() ? '08:00' : '00:00', 'ends_at' => $sch->isBusinessHours() ? '17:00' : '23:59', 'allday' => !$sch->isBusinessHours(),
            'stops_on' => '', 'weekly_day' => '', 'monthly' => 'day', 'monthly_day' => '', 'yearly' => 'date', 'yearly_month' => '', 'yearly_day' => '');
        app_json(array('isNew' => !$e, 'title' => $e ? $e->getName() : __('Add New Entry'), 'tabs' => null, 'fields' => sc_entry_fields($sch->getTimezone(), !$sch->isBusinessHours()), 'values' => $v,
            'note' => sprintf(__('All times are in %s timezone'), $sch->getTimezone() ?: __('Floating')), 'csrf' => $ost->getCSRFToken()));
    }
    if ($route === 'managesaveentry') {
        $errors = array();
        if (!($vars = sc_entry_process($sch, $in, $eid, $errors))) {
            if (isset($errors['error'])) { $errors['err'] = $errors['error']; unset($errors['error']); }
            app_json(array('error' => 'invalid', 'message' => isset($errors['err']) ? $errors['err'] : __('Correct any errors below and try again.'), 'errors' => (object) $errors), 422);
        }
        if ($e) { foreach ($vars as $k => $val) $e->set($k, $val); $ok = $e->save(); }
        else { $vars['schedule_id'] = $sch->getId(); $e = ScheduleEntry::create($vars); $ok = (bool) $e; }
        if (!$ok) app_json(array('error' => 'invalid', 'message' => sprintf(__('Unable to update %s.'), __('this schedule'))), 422);
        app_json(array('ok' => true, 'id' => (int) $sch->getId(), 'message' => sprintf(__('Successfully updated %s.'), $sch->getName())));
    }
    if ($route === 'managescheduleentries') {
        $ids = mg_ids($in);
        $n = $sch->entries->filter(array('id__in' => $ids))->delete();
        app_json(array('ok' => true, 'count' => (int) $n));
    }
    // the diagnostic: the working hours counted from a moment
    if (!$sch->isBusinessHours()) app_json(array('error' => 'item', 'message' => __('No such schedule')), 404);
    $bh = BusinessHoursSchedule::lookup($sch->getId());
    $when = trim(str_replace('T', ' ', mg_s($in, 'date'))); $hours = mg_s($in, 'hours');
    $errors = array();
    $dt = null;
    try { $dt = $when !== '' ? new DateTime($when, $bh->getDatetimeZone()) : null; } catch (Exception $x) { }
    if (!$dt) $errors['date'] = __('Valid Start Date required');
    if (!is_numeric($hours) || $hours < 0) $errors['hours'] = __('Enter a valid number');
    if ($errors) app_json(array('error' => 'invalid', 'message' => __('Correct any errors below and try again.'), 'errors' => (object) $errors), 422);
    $timeline = array();
    $bh->addWorkingHours($dt, (float) $hours, $timeline);
    app_json(array('timeline' => array_map(function ($l) { return html_entity_decode(strip_tags((string) $l), ENT_QUOTES, 'UTF-8'); }, array_values($timeline))));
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
    $values = $R['values']($o);
    if (!$id && isset($R['clone']) && ($cid = (int) (isset($_GET['clone']) ? $_GET['clone'] : 0)) && ($cs = $R['lookup']($cid))) $values = $R['clone']($cs, $values);
    $out = array('isNew' => !$id, 'title' => $id ? $R['what'] : $R['add'], 'tabs' => isset($R['tabs']) ? $R['tabs'] : null, 'fields' => $R['fields']($o), 'values' => $values, 'csrf' => $ost->getCSRFToken());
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
