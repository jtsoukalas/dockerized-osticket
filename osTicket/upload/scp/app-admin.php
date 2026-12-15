<?php
/*********************************************************************
    app-admin.php

    The admin panel's JSON endpoints for the React screens: agents, teams,
    roles and departments, plus the dashboard's system logs and information. Included by app-api.php for the routes that
    start with "admin"; only administrators get past the first line.

        GET  r=adminagents[&did=&tid=&sort=&order=&p=]   list         POST r=adminagentmass {action, ids[]}
        GET  r=adminagent&id=N (or none for a new one)    the form     POST r=adminagentsave {id?, ...}
        POST r=adminagentpasswd {id, passwd1, passwd2}    set password POST r=adminagentreset2fa {id}
        GET  r=adminagentexport                           CSV download
        the same for adminteam(s), adminrole(s) and admindept(s)
**********************************************************************/
if (!$thisstaff->isAdmin())
    app_json(array('error' => 'denied', 'message' => __('Access Denied')), 403);

require_once(INCLUDE_DIR.'class.staff.php');
require_once(INCLUDE_DIR.'class.team.php');
require_once(INCLUDE_DIR.'class.role.php');
require_once(INCLUDE_DIR.'class.dept.php');
require_once(INCLUDE_DIR.'class.user.php');
require_once(INCLUDE_DIR.'class.organization.php');
require_once(INCLUDE_DIR.'class.canned.php');
require_once(INCLUDE_DIR.'class.faq.php');
require_once(INCLUDE_DIR.'class.email.php');
require_once(INCLUDE_DIR.'class.report.php');
require_once(INCLUDE_DIR.'class.thread.php');
require_once(INCLUDE_DIR.'class.sla.php');
require_once(INCLUDE_DIR.'class.pagenate.php');

function ad_post() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST')
        app_json(array('error' => 'method', 'message' => 'POST required'), 405);
}
function ad_fail($errors, $what, $verb='update') {
    $msg = isset($errors['err']) ? $errors['err'] : sprintf('%s %s',
        $verb == 'add' ? sprintf(__('Unable to add %s.'), $what) : sprintf(__('Unable to update %s.'), $what),
        __('Correct any errors below and try again.'));
    app_json(array('error' => 'invalid', 'message' => $msg, 'errors' => (object) $errors), 422);
}
function ad_page($count, $per=null) {
    global $cfg;
    $per = $per ?: max(1, (int) $cfg->getPageSize());
    $p = isset($_GET['p']) && is_numeric($_GET['p']) ? max(1, (int) $_GET['p']) : 1;
    $pages = max(1, (int) ceil($count / $per));
    $p = min($p, $pages);
    return array($p, $per, $pages, ($p - 1) * $per);
}
function ad_order($options, $default) {
    $sort = isset($_GET['sort']) && isset($options[strtolower($_GET['sort'])]) ? strtolower($_GET['sort']) : $default;
    $dir = isset($_GET['order']) && strtoupper($_GET['order']) === 'DESC' ? 'DESC' : 'ASC';
    return array($sort, $dir);
}
function ad_ids($in) {
    $ids = array();
    foreach ((array) (isset($in['ids']) ? $in['ids'] : array()) as $i) if (is_numeric($i)) $ids[] = (int) $i;
    if (!$ids) app_json(array('error' => 'invalid', 'message' => sprintf(__('You must select at least %s.'), __('one item'))), 422);
    return $ids;
}
function ad_opts($map) {
    $o = array();
    foreach ((array) $map as $id => $name) $o[] = array('id' => (int) $id, 'name' => (string) $name);
    return $o;
}
function ad_flag($in, $k) { return !empty($in[$k]) && $in[$k] !== 'false' && $in[$k] !== '0'; }
function ad_str($in, $k) { return isset($in[$k]) && is_scalar($in[$k]) ? (string) $in[$k] : ''; }
function ad_idmap($in, $k) {
    // {"5": 1} or [5] from the form: keep ids that are numbers
    $o = array();
    foreach ((array) (isset($in[$k]) ? $in[$k] : array()) as $a => $b) $o[(string) $a] = $b;
    return $o;
}
function ad_perm_groups($primary) {
    $out = array();
    foreach (RolePermission::allPermissions() as $g => $perms) {
        $list = array();
        foreach ($perms as $k => $P) {
            if (!empty($P['primary']) != $primary) continue;
            $list[] = array('key' => $k, 'title' => __($P['title']), 'desc' => __($P['desc']));
        }
        if ($list) $out[] = array('group' => __($g), 'perms' => $list);
    }
    return $out;
}
function ad_msg($count, $num, $one, $verb) {
    // the same wording as the classic pages: "Successfully <done> <what>" or "n of m <what> <done>"
    $done = array('activated' => __('Successfully activated %s'), 'enabled' => __('Successfully enabled %s'), 'disabled' => __('Successfully disabled %s'),
        'archived' => __('Successfully archived %s'), 'deleted' => __('Successfully deleted %s.'), 'updated' => __('Successfully updated %s.'),
        'public' => __('Successfully made %s PUBLIC'), 'private' => __('Successfully made %s PRIVATE'));
    $part = array('activated' => __('%1$d of %2$d %3$s activated'), 'enabled' => __('%1$d of %2$d %3$s enabled'), 'disabled' => __('%1$d of %2$d %3$s disabled'),
        'archived' => __('%1$d of %2$d %3$s archived'), 'deleted' => __('%1$d of %2$d %3$s deleted'), 'updated' => __('%1$d of %2$d %3$s updated'),
        'public' => __('%1$d of %2$d %3$s made PUBLIC'), 'private' => __('%1$d of %2$d %3$s made PRIVATE'));
    $fail = array('activated' => __('Unable to activate %s'), 'enabled' => __('Unable to enable %s'), 'disabled' => __('Unable to disable %s'), 'archived' => __('Unable to archive %s'),
        'deleted' => __('Unable to delete %s.'), 'updated' => __('Unable to update %s.'), 'public' => __('Unable to make %s PUBLIC.'), 'private' => __('Unable to make %s private. Possibly already private!'));
    if ($num && $num == $count) return array('ok' => true, 'message' => sprintf($done[$verb], $one));
    if ($num) return array('ok' => true, 'warn' => sprintf($part[$verb], $num, $count, $one));
    app_json(array('error' => 'invalid', 'message' => sprintf($fail[$verb], $one)), 422);
}

/* ---------------------------------------------------------------- agents */

function ad_agent_values($s) {
    $teams = array(); $access = array();
    foreach ($s->teams as $m) if ($m->team) $teams[] = array('id' => (int) $m->team_id, 'name' => (string) $m->team->getName(), 'alerts' => (bool) ($m->flags & TeamMember::FLAG_ALERTS));
    foreach ($s->dept_access as $a) if ($a->dept_id && $a->dept) $access[] = array('id' => (int) $a->dept_id, 'name' => (string) $a->dept->getName(), 'role' => (int) $a->role_id, 'alerts' => (bool) ($a->flags & StaffDeptAccess::FLAG_ALERTS));
    $perms = array();
    foreach (ad_perm_groups(true) as $g) foreach ($g['perms'] as $p) if ($s->hasPerm($p['key'])) $perms[] = $p['key'];
    return array('id' => (int) $s->getId(), 'firstname' => (string) $s->firstname, 'lastname' => (string) $s->lastname, 'email' => (string) $s->email,
        'phone' => (string) $s->phone, 'phone_ext' => (string) $s->phone_ext, 'mobile' => (string) $s->mobile, 'username' => (string) $s->username,
        'backend' => (string) $s->backend, 'isadmin' => (bool) $s->isadmin, 'locked' => !$s->isactive, 'assigned_only' => (bool) $s->assigned_only,
        'onvacation' => (bool) $s->onvacation, 'notes' => (string) Format::viewableImages($s->notes), 'dept_id' => (int) $s->dept_id, 'role_id' => (int) $s->role_id,
        'assign_use_pri_role' => (bool) $s->usePrimaryRoleOnAssignment(), 'perms' => $perms, 'access' => $access, 'teams' => $teams);
}

if ($route === 'adminagents') {
    $sortOptions = array('name' => array('firstname', 'lastname'), 'username' => 'username', 'status' => 'isactive', 'dept' => 'dept__name', 'created' => 'created', 'login' => 'lastlogin');
    if (in_array($cfg->getAgentNameFormat(), array('last', 'lastfirst', 'legal')))
        $sortOptions['name'] = array('lastname', 'firstname');
    list($sort, $dir) = ad_order($sortOptions, 'name');
    $agents = Staff::objects()->annotate(array('teams_count' => SqlAggregate::COUNT('teams', true)))->select_related('dept', 'group');
    $minus = $dir === 'DESC' ? '-' : '';
    foreach ((array) $sortOptions[$sort] as $c) $agents->order_by($minus . $c);
    $f = array();
    if (!empty($_GET['did']) && is_numeric($_GET['did'])) $f['dept_id'] = (int) $_GET['did'];
    if (!empty($_GET['tid']) && is_numeric($_GET['tid'])) $f['teams__team_id'] = (int) $_GET['tid'];
    if ($f) $agents->filter($f);
    $count = $agents->count();
    list($p, $per, $pages, $start) = ad_page($count);
    $agents->limit($per)->offset($start);
    $rows = array();
    foreach ($agents as $a)
        $rows[] = array('id' => (int) $a->getId(), 'name' => (string) $a->getName(), 'username' => (string) $a->getUserName(), 'active' => (bool) $a->isActive(), 'vacation' => (bool) $a->onvacation,
            'admin' => (bool) $a->isadmin, 'deptId' => (int) $a->getDeptId(), 'dept' => (string) $a->dept, 'created' => (string) Format::date($a->created),
            'login' => $a->lastlogin ? (string) Format::relativeTime(Misc::db2gmtime($a->lastlogin)) : '', 'self' => $a->getId() == $thisstaff->getId());
    app_json(array('rows' => $rows, 'total' => $count, 'page' => $p, 'pages' => $pages, 'sort' => $sort, 'order' => $dir,
        'depts' => ad_opts(Dept::getDepartments()), 'teams' => ad_opts(Team::getTeams()), 'roles' => ad_opts(Role::getRoles()),
        'permGroups' => ad_perm_groups(true), 'csrf' => $ost->getCSRFToken()));
}

if ($route === 'adminagent') {
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if ($id) {
        if (!($s = Staff::lookup($id))) app_json(array('error' => 'agent', 'message' => sprintf(__('%s: Unknown or invalid ID.'), __('agent'))), 404);
    } else {
        $s = Staff::create(array('isactive' => true));
        $s->updatePerms(array(User::PERM_CREATE, User::PERM_EDIT, User::PERM_DELETE, User::PERM_MANAGE, User::PERM_DIRECTORY, Organization::PERM_CREATE,
            Organization::PERM_EDIT, Organization::PERM_DELETE, FAQ::PERM_MANAGE, Dept::PERM_DEPT, Staff::PERM_STAFF));
    }
    $bks = array();
    foreach ((array) StaffAuthenticationBackend::getInteractive() as $ab) $bks[] = array('id' => (string) $ab->getBkId(), 'name' => (string) $ab->getName());
    $bk = $id ? $s->getAuthBackend() : null;
    $twofa = null;
    if ($id && Staff2FABackend::allRegistered() && ($cur = $s->get2FABackend())) $twofa = (string) $cur->getName();
    $depts = Dept::getDepartments(array('activeonly' => true, 'publiconly' => true));
    $v = ad_agent_values($s);
    if ($v['dept_id'] && !isset($depts[$v['dept_id']]) && $s->dept) $depts[$v['dept_id']] = (string) $s->dept;
    app_json(array('audit' => PluginManager::auditPlugin() ? true : false, 'values' => $v, 'isNew' => !$id, 'name' => $id ? (string) $s->getName() : '', 'primaryDepts' => ad_opts($depts), 'allDepts' => ad_opts(Dept::getDepartments()),
        'roles' => ad_opts(Role::getRoles()), 'teams' => ad_opts(Team::getTeams()), 'backends' => $bks, 'canSetPassword' => !$bk || $bk->supportsPasswordChange(),
        'twofa' => $twofa, 'permGroups' => ad_perm_groups(true), 'self' => $id == $thisstaff->getId(), 'csrf' => $ost->getCSRFToken()));
}

if ($route === 'adminagentsave') {
    ad_post();
    $in = app_body();
    $id = !empty($in['id']) ? (int) $in['id'] : 0;
    $staff = null;
    if ($id && !($staff = Staff::lookup($id))) app_json(array('error' => 'agent', 'message' => sprintf(__('%s: Unknown or invalid ID.'), __('agent'))), 404);
    $v = array('id' => $id ?: '', 'firstname' => ad_str($in, 'firstname'), 'lastname' => ad_str($in, 'lastname'), 'email' => ad_str($in, 'email'), 'phone' => ad_str($in, 'phone'),
        'phone_ext' => ad_str($in, 'phone_ext'), 'mobile' => ad_str($in, 'mobile'), 'username' => ad_str($in, 'username'), 'backend' => ad_str($in, 'backend'),
        'notes' => ad_str($in, 'notes'), 'dept_id' => (int) ad_str($in, 'dept_id'), 'role_id' => (int) ad_str($in, 'role_id'),
        'perms' => array_values(array_filter((array) (isset($in['perms']) ? $in['perms'] : array()), 'is_string')));
    if (ad_flag($in, 'isadmin')) $v['isadmin'] = '1';
    if (ad_flag($in, 'locked')) $v['islocked'] = '1';
    foreach (array('assigned_only', 'onvacation', 'assign_use_pri_role') as $k) if (ad_flag($in, $k)) $v[$k] = 'on';
    // extended access and team membership, in the shape Staff::update reads
    $v['dept_access'] = $v['teams'] = array(); $v['dept_access_role'] = $v['dept_access_alerts'] = $v['team_alerts'] = array();
    foreach ((array) (isset($in['access']) ? $in['access'] : array()) as $a) {
        if (empty($a['id'])) continue;
        $d = (int) $a['id'];
        $v['dept_access'][] = $d; $v['dept_access_role'][$d] = (int) (isset($a['role']) ? $a['role'] : 0);
        if (!empty($a['alerts'])) $v['dept_access_alerts'][$d] = 1;
    }
    foreach ((array) (isset($in['teams']) ? $in['teams'] : array()) as $t) {
        if (empty($t['id'])) continue;
        $d = (int) $t['id'];
        $v['teams'][] = $d;
        if (!empty($t['alerts'])) $v['team_alerts'][$d] = 1;
    }
    $errors = array();
    if (!$id) {
        // a new agent gets either a password or a welcome email to choose one
        $p1 = ad_str($in, 'passwd1');
        if ($p1 !== '') {
            if ($p1 !== ad_str($in, 'passwd2')) $errors['passwd2'] = __('Passwords do not match');
            else { try { Staff::checkPassword($p1, null); } catch (BadPassword $ex) { $errors['passwd1'] = $ex->getMessage(); } }
            $v['passwd1'] = $p1; $v['passwd2'] = $p1;
            if (ad_flag($in, 'change_passwd')) $v['change_passwd'] = 1;
        } elseif (!$v['backend'] || $v['backend'] == 'local')
            $v['welcome_email'] = 1;
        $staff = Staff::create();
    }
    if ($errors) { $staff->update($v, $errors); ad_fail($errors, __('this agent'), $id ? 'update' : 'add'); }
    if (!$staff->update($v, $errors)) ad_fail($errors, __('this agent'), $id ? 'update' : 'add');
    if (!$id) { $type = array('type' => 'created'); Signal::send('object.created', $staff, $type); }
    app_json(array('ok' => true, 'id' => (int) $staff->getId(), 'message' => $id ? sprintf(__('Successfully updated %s.'), __('this agent')) : sprintf(__('Successfully added %s.'), Format::htmlchars($v['firstname']))));
}

if ($route === 'adminagentpasswd') {
    ad_post();
    $in = app_body();
    if (!($s = Staff::lookup((int) (isset($in['id']) ? $in['id'] : 0)))) app_json(array('error' => 'agent', 'message' => __('No such agent')), 404);
    if (ad_flag($in, 'welcome_email')) {
        $s->sendResetEmail();
        $s->save();
        app_json(array('ok' => true, 'message' => __('Successfully updated')));
    }
    $p1 = ad_str($in, 'passwd1');
    if ($p1 === '' || $p1 !== ad_str($in, 'passwd2'))
        app_json(array('error' => 'invalid', 'message' => __('Passwords do not match')), 422);
    try {
        Staff::checkPassword($p1, null);
        $s->setPassword($p1, null);
        if (ad_flag($in, 'change_passwd')) $s->change_passwd = 1;
        if ($s->save()) app_json(array('ok' => true, 'message' => __('Successfully updated')));
    } catch (BadPassword $ex) {
        app_json(array('error' => 'invalid', 'message' => $ex->getMessage()), 422);
    } catch (PasswordUpdateFailed $ex) {
        app_json(array('error' => 'invalid', 'message' => __('Password update failed:') . ' ' . $ex->getMessage()), 422);
    }
    app_json(array('error' => 'invalid', 'message' => __('Internal error occurred')), 500);
}

if ($route === 'adminagentreset2fa') {
    ad_post();
    $in = app_body();
    $sid = (int) (isset($in['id']) ? $in['id'] : 0);
    $def = ConfigItem::getConfigsByNamespace('staff.' . $sid, 'default_2fa');
    if ($def && $def->delete() && ($s = Staff::lookup($sid)))
        Signal::send('auth.clean', $s, $thisstaff);
    app_json(array('ok' => true));
}

if ($route === 'adminagentmass') {
    ad_post();
    $in = app_body();
    $ids = ad_ids($in);
    $act = strtolower(ad_str($in, 'action'));
    $one = _N('selected agent', 'selected agents', count($ids));
    if (in_array($act, array('disable', 'delete')) && in_array($thisstaff->getId(), $ids))
        app_json(array('error' => 'invalid', 'message' => __('You can not disable/delete yourself - you could be the only admin!')), 422);
    $members = Staff::objects()->filter(array('staff_id__in' => $ids));
    $n = 0;
    switch ($act) {
    case 'enable': $n = $members->update(array('isactive' => 1)); app_json(ad_msg(count($ids), $n, $one, 'activated'));
    case 'disable': $n = $members->update(array('isactive' => 0)); app_json(ad_msg(count($ids), $n, $one, 'disabled'));
    case 'delete':
        foreach ($members as $s) if ($s->staff_id != $thisstaff->getId()) { $s->delete(); $n++; }
        app_json(ad_msg(count($ids), $n, $one, 'deleted'));
    case 'permissions':
        $errors = array();
        $perms = array_values(array_filter((array) (isset($in['perms']) ? $in['perms'] : array()), 'is_string'));
        foreach ($members as $s) if ($s->updatePerms($perms, $errors) && $s->save()) $n++;
        app_json(ad_msg(count($ids), $n, $one, 'updated'));
    case 'department':
        $d = (int) ad_str($in, 'dept_id'); $r = (int) ad_str($in, 'role_id');
        if (!$d || !$r || !Dept::lookup($d) || !Role::lookup($r)) app_json(array('error' => 'invalid', 'message' => __('Internal error occurred')), 422);
        foreach ($members as $s) {
            $s->setDepartmentId($d, ad_flag($in, 'eavesdrop'));
            $s->role_id = $r;
            if ($s->save() && $s->dept_access->saveAll()) $n++;
        }
        app_json(ad_msg(count($ids), $n, $one, 'updated'));
    }
    app_json(array('error' => 'invalid', 'message' => __('Unknown action')), 422);
}

if ($route === 'adminagentexport') {
    if (!Staff::export()) app_json(array('error' => 'export', 'message' => sprintf(__('Unable to export %s.'), __('Agents'))), 500);
    exit;
}

/* ----------------------------------------------------------------- teams */

if ($route === 'adminteams') {
    $sortOptions = array('name' => 'name', 'status' => 'flags', 'members' => 'members_count', 'lead' => 'lead__lastname', 'created' => 'created', 'updated' => 'updated');
    list($sort, $dir) = ad_order($sortOptions, 'name');
    $teams = Team::objects()->annotate(array('members_count' => SqlAggregate::COUNT('members')))->order_by(($dir === 'DESC' ? '-' : '') . $sortOptions[$sort]);
    $count = $teams->count();
    list($p, $per, $pages, $start) = ad_page($count);
    $teams->limit($per)->offset($start);
    $rows = array();
    foreach ($teams as $t)
        $rows[] = array('id' => (int) $t->getId(), 'name' => (string) $t->getName(), 'active' => (bool) $t->isActive(), 'members' => (int) $t->members_count,
            'leadId' => (int) $t->getLeadId(), 'lead' => (string) ($t->lead ?: ''), 'created' => (string) Format::date($t->created), 'updated' => (string) Format::datetime($t->updated));
    app_json(array('rows' => $rows, 'total' => $count, 'page' => $p, 'pages' => $pages, 'sort' => $sort, 'order' => $dir, 'csrf' => $ost->getCSRFToken()));
}

if ($route === 'adminteam') {
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $t = $id ? Team::lookup($id) : Team::create();
    if (!$t) app_json(array('error' => 'team', 'message' => sprintf(__('%s: Unknown or invalid'), __('team'))), 404);
    $members = array();
    if ($id) foreach ($t->members as $m) if ($m->staff) $members[] = array('id' => (int) $m->staff_id, 'name' => (string) $m->staff->getName(), 'alerts' => (bool) ($m->flags & TeamMember::FLAG_ALERTS));
    app_json(array('isNew' => !$id, 'values' => array('id' => $id, 'name' => (string) $t->name, 'isenabled' => $id ? (bool) $t->isEnabled() : true, 'lead_id' => (int) $t->lead_id,
        'noalerts' => $id ? !$t->alertsEnabled() : false, 'notes' => (string) $t->notes, 'members' => $members), 'agents' => ad_opts(Staff::getStaffMembers()), 'csrf' => $ost->getCSRFToken()));
}

if ($route === 'adminteamsave') {
    ad_post();
    $in = app_body();
    $id = !empty($in['id']) ? (int) $in['id'] : 0;
    $t = $id ? Team::lookup($id) : Team::create();
    if (!$t) app_json(array('error' => 'team', 'message' => sprintf(__('%s: Unknown or invalid'), __('team'))), 404);
    $v = array('id' => $id ?: '', 'name' => ad_str($in, 'name'), 'isenabled' => ad_flag($in, 'isenabled') ? 1 : 0, 'lead_id' => (int) ad_str($in, 'lead_id'), 'notes' => ad_str($in, 'notes'), 'members' => array(), 'member_alerts' => array());
    if (ad_flag($in, 'noalerts')) $v['noalerts'] = 1;
    foreach ((array) (isset($in['members']) ? $in['members'] : array()) as $m) {
        if (empty($m['id'])) continue;
        $v['members'][] = (int) $m['id'];
        if (!empty($m['alerts'])) $v['member_alerts'][(int) $m['id']] = 1;
    }
    $errors = array();
    if (!$t->update($v, $errors)) ad_fail($errors, __('this team'), $id ? 'update' : 'add');
    if (!$id) { $type = array('type' => 'created'); Signal::send('object.created', $t, $type); }
    app_json(array('ok' => true, 'id' => (int) $t->getId(), 'message' => $id ? sprintf(__('Successfully updated %s.'), __('this team')) : sprintf(__('Successfully added %s.'), Format::htmlchars($v['name']))));
}

if ($route === 'adminteammass') {
    ad_post();
    $in = app_body();
    $ids = ad_ids($in);
    $act = strtolower(ad_str($in, 'action'));
    $one = _N('selected team', 'selected teams', count($ids));
    $q = Team::objects()->filter(array('team_id__in' => $ids));
    if ($act === 'enable') app_json(ad_msg(count($ids), $q->update(array('flags' => SqlExpression::bitor(new SqlField('flags'), Team::FLAG_ENABLED))), $one, 'activated'));
    if ($act === 'disable') app_json(ad_msg(count($ids), $q->update(array('flags' => SqlExpression::bitand(new SqlField('flags'), ~Team::FLAG_ENABLED))), $one, 'disabled'));
    if ($act === 'delete') {
        $n = 0;
        foreach ($ids as $i) if (($t = Team::lookup($i))) { $t->delete(); $n++; }
        app_json(ad_msg(count($ids), $n, $one, 'deleted'));
    }
    app_json(array('error' => 'invalid', 'message' => __('Unknown action')), 422);
}

/* ----------------------------------------------------------------- roles */

if ($route === 'adminroles') {
    $count = Role::objects()->count();
    list($p, $per, $pages, $start) = ad_page($count);
    $rows = array();
    foreach (Role::objects()->order_by('name')->limit($per)->offset($start) as $r)
        $rows[] = array('id' => (int) $r->getId(), 'name' => (string) $r->getName(), 'active' => (bool) $r->isEnabled(), 'created' => (string) Format::date($r->getCreateDate()),
            'updated' => (string) Format::datetime($r->getUpdateDate()), 'deletable' => (bool) $r->isDeleteable());
    app_json(array('rows' => $rows, 'total' => $count, 'page' => $p, 'pages' => $pages, 'csrf' => $ost->getCSRFToken()));
}

if ($route === 'adminrole') {
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $r = $id ? Role::lookup($id) : null;
    if ($id && !$r) app_json(array('error' => 'role', 'message' => sprintf(__('%s: Unknown or invalid ID.'), __('Role'))), 404);
    $set = $r ? $r->getPermissionInfo() : array();
    $perms = array();
    foreach (ad_perm_groups(false) as $g) foreach ($g['perms'] as $pm) if (!empty($set[$pm['key']])) $perms[] = $pm['key'];
    app_json(array('isNew' => !$id, 'values' => array('id' => $id, 'name' => $r ? (string) $r->getName() : '', 'notes' => $r ? (string) $r->notes : '', 'perms' => $perms),
        'permGroups' => ad_perm_groups(false), 'csrf' => $ost->getCSRFToken()));
}

if ($route === 'adminrolesave') {
    ad_post();
    $in = app_body();
    $id = !empty($in['id']) ? (int) $in['id'] : 0;
    $r = $id ? Role::lookup($id) : Role::create();
    if (!$r) app_json(array('error' => 'role', 'message' => sprintf(__('%s: Unknown or invalid ID.'), __('Role'))), 404);
    $v = array('id' => $id ?: '', 'name' => ad_str($in, 'name'), 'notes' => ad_str($in, 'notes'),
        'perms' => array_values(array_filter((array) (isset($in['perms']) ? $in['perms'] : array()), 'is_string')));
    $errors = array();
    if (!$r->update($v, $errors)) {
        if (!$errors) $errors['err'] = sprintf('%s %s', sprintf(__('Unable to update %s.'), __('this role')), __('Internal error occurred'));
        ad_fail($errors, __('this role'), $id ? 'update' : 'add');
    }
    if (!$id) { $type = array('type' => 'created'); Signal::send('object.created', $r, $type); }
    app_json(array('ok' => true, 'id' => (int) $r->getId(), 'message' => $id ? __('Role updated successfully') : sprintf(__('Successfully added %s.'), __('role'))));
}

if ($route === 'adminrolemass') {
    ad_post();
    $in = app_body();
    $ids = ad_ids($in);
    $act = strtolower(ad_str($in, 'action'));
    $one = _N('selected role', 'selected roles', count($ids));
    $q = Role::objects()->filter(array('id__in' => $ids));
    if ($act === 'enable') app_json(ad_msg(count($ids), $q->update(array('flags' => SqlExpression::bitor(new SqlField('flags'), Role::FLAG_ENABLED))), $one, 'enabled'));
    if ($act === 'disable') app_json(ad_msg(count($ids), $q->update(array('flags' => SqlExpression::bitand(new SqlField('flags'), (~Role::FLAG_ENABLED)))), $one, 'disabled'));
    if ($act === 'delete') {
        $n = 0;
        foreach ($ids as $i) if (($r = Role::lookup($i)) && $r->isDeleteable() && $r->delete()) $n++;
        if (!$n) app_json(array('error' => 'invalid', 'message' => sprintf(__('Unable to delete %s. They may be in use.'), $one)), 422);
        app_json(ad_msg(count($ids), $n, $one, 'deleted'));
    }
    app_json(array('error' => 'invalid', 'message' => __('Unknown action')), 422);
}

/* ----------------------------------------------------------- departments */

function ad_dept_values($d) {
    global $cfg;
    $members = array();
    foreach ($d->getPrimaryMembers() as $m)
        $members[] = array('id' => (int) $m->getId(), 'name' => (string) $m->getName(), 'role' => (int) $m->role_id, 'alerts' => (bool) $m->get('alerts', 0), 'primary' => $m->dept_id == $d->getId());
    foreach ($d->getExtendedMembers() as $m)
        $members[] = array('id' => (int) $m->getId(), 'name' => (string) $m->getName(), 'role' => (int) $m->role_id, 'alerts' => (bool) $m->get('alerts', 0), 'primary' => false);
    $new = !$d->getId();
    return array('id' => (int) $d->getId(), 'name' => (string) $d->name, 'pid' => (int) $d->pid, 'status' => $new ? 'active' : ($d->isActive() ? 'active' : (($d->flags & Dept::FLAG_ARCHIVED) ? 'archived' : 'disabled')),
        'ispublic' => $new ? true : (bool) $d->isPublic(), 'sla_id' => (int) $d->sla_id, 'schedule_id' => (int) $d->schedule_id, 'manager_id' => (int) $d->manager_id,
        'assignment_flag' => (string) ($new ? 'all' : $d->getAssignmentFlag()), 'disable_auto_claim' => $new ? false : (bool) $d->disableAutoClaim(),
        'disable_reopen_auto_assign' => $new ? false : (bool) $d->disableReopenAutoAssign(), 'email_id' => (int) $d->email_id, 'tpl_id' => (int) $d->tpl_id,
        'ticket_auto_response' => $new ? true : (bool) $d->ticket_auto_response, 'message_auto_response' => $new ? true : (bool) $d->message_auto_response,
        'autoresp_email_id' => (int) $d->autoresp_email_id, 'group_membership' => (int) ($new ? Dept::ALERTS_DEPT_AND_EXTENDED : $d->group_membership), 'signature' => (string) $d->signature,
        'members' => $members, 'isDefault' => !$new && $d->getId() == $cfg->getDefaultDeptId());
}

if ($route === 'admindepts') {
    $sortOptions = array('name' => 'name', 'status' => 'flags', 'type' => 'ispublic', 'members' => 'members_count', 'email' => 'email__name', 'manager' => 'manager__lastname', 'created' => 'created');
    list($sort, $dir) = ad_order($sortOptions, 'name');
    $depts = Dept::objects()->annotate(array('members_count' => SqlAggregate::COUNT('members')))->order_by(($dir === 'DESC' ? '-' : '') . $sortOptions[$sort]);
    $count = Dept::objects()->count();
    list($p, $per, $pages, $start) = ad_page($count);
    $depts->limit($per)->offset($start);
    $rows = array();
    foreach ($depts as $d) {
        $em = $d->email ? ($d->email->name ? $d->email->name . ' <' . $d->email->email . '>' : (string) $d->email->email) : '';
        $rows[] = array('id' => (int) $d->getId(), 'name' => (string) Dept::getNameById($d->getId()), 'status' => (string) $d->getStatus(), 'active' => (bool) $d->isActive(),
            'public' => (bool) $d->isPublic(), 'members' => (int) $d->members_count, 'email' => (string) $em, 'manager' => $d->manager_id ? (string) $d->manager : '', 'managerId' => (int) $d->manager_id,
            'created' => (string) $d->created, 'default' => $d->getId() == $cfg->getDefaultDeptId());
    }
    app_json(array('rows' => $rows, 'total' => $count, 'page' => $p, 'pages' => $pages, 'sort' => $sort, 'order' => $dir, 'csrf' => $ost->getCSRFToken()));
}

if ($route === 'admindept') {
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $d = $id ? Dept::lookup($id) : Dept::create();
    if (!$d) app_json(array('error' => 'dept', 'message' => sprintf(__('%s: Unknown or invalid ID.'), __('Department'))), 404);
    $parents = Dept::getPublicDepartments();
    if ($d->pid && !isset($parents[$d->pid])) $parents[$d->pid] = Dept::getNameById($d->pid);
    unset($parents[$d->getId()]);
    $emails = array();
    if (($res = db_query('SELECT email_id,email,name FROM ' . EMAIL_TABLE . ' email ORDER by name')))
        while (list($eid, $email, $name) = db_fetch_row($res)) $emails[] = array('id' => (int) $eid, 'name' => $name ? "$name <$email>" : $email);
    $tpls = array();
    if (($res = db_query('SELECT tpl_id,name FROM ' . EMAIL_TEMPLATE_GRP_TABLE . ' tpl WHERE isactive=1 ORDER by name')))
        while (list($tid, $name) = db_fetch_row($res)) $tpls[] = array('id' => (int) $tid, 'name' => $name);
    $sch = array();
    if (($ss = BusinessHoursSchedule::getSchedules())) foreach ($ss as $s) $sch[] = array('id' => (int) $s->getId(), 'name' => (string) $s->getName());
    $v = ad_dept_values($d);
    $gm = array();
    foreach (array(Dept::ALERTS_DISABLED => __("No one (disable Alerts and Notices)"), Dept::ALERTS_ADMIN_ONLY => __("Admin Email Only"),
        Dept::ALERTS_DEPT_ONLY => __("Department members only"), Dept::ALERTS_DEPT_AND_EXTENDED => __("Department and extended access members")) as $k => $label)
        $gm[] = array('id' => (int) $k, 'name' => $label);
    if (!$id) $v['group_membership'] = (int) Dept::ALERTS_DEPT_AND_EXTENDED;
    app_json(array('isNew' => !$id, 'values' => $v, 'parents' => ad_opts($parents), 'slas' => ad_opts(SLA::getSLAs()), 'schedules' => $sch, 'agents' => ad_opts(Staff::getStaffMembers()),
        'emails' => $emails, 'templates' => $tpls, 'roles' => ad_opts(Role::getRoles()), 'groupModes' => $gm, 'csrf' => $ost->getCSRFToken()));
}

if ($route === 'admindeptsave') {
    ad_post();
    global $cfg;
    $in = app_body();
    $id = !empty($in['id']) ? (int) $in['id'] : 0;
    $d = $id ? Dept::lookup($id) : Dept::create();
    if (!$d) app_json(array('error' => 'dept', 'message' => sprintf(__('%s: Unknown or invalid ID.'), __('Department'))), 404);
    $v = array('id' => $id ?: '', 'name' => ad_str($in, 'name'), 'pid' => ad_str($in, 'pid'), 'status' => ad_str($in, 'status') ?: 'active', 'ispublic' => ad_flag($in, 'ispublic') ? 1 : 0,
        'sla_id' => (int) ad_str($in, 'sla_id'), 'schedule_id' => (int) ad_str($in, 'schedule_id'), 'manager_id' => (int) ad_str($in, 'manager_id'), 'assignment_flag' => ad_str($in, 'assignment_flag') ?: 'all',
        'email_id' => (int) ad_str($in, 'email_id'), 'tpl_id' => (int) ad_str($in, 'tpl_id'), 'autoresp_email_id' => (int) ad_str($in, 'autoresp_email_id'),
        'group_membership' => ad_str($in, 'group_membership'), 'signature' => ad_str($in, 'signature'), 'members' => array(), 'member_role' => array(), 'member_alerts' => array());
    if (ad_flag($in, 'disable_auto_claim')) $v['disable_auto_claim'] = 'on';
    if (ad_flag($in, 'disable_reopen_auto_assign')) $v['disable_reopen_auto_assign'] = 'on';
    // the form sends 0 to switch an auto-response off and nothing to leave it on
    if (isset($in['ticket_auto_response']) && !ad_flag($in, 'ticket_auto_response')) $v['ticket_auto_response'] = 0;
    if (isset($in['message_auto_response']) && !ad_flag($in, 'message_auto_response')) $v['message_auto_response'] = 0;
    foreach ((array) (isset($in['members']) ? $in['members'] : array()) as $m) {
        if (empty($m['id'])) continue;
        $sid = (int) $m['id'];
        $v['members'][] = $sid; $v['member_role'][$sid] = (int) (isset($m['role']) ? $m['role'] : 0);
        if (!empty($m['alerts'])) $v['member_alerts'][$sid] = 1;
    }
    $errors = array();
    if (!$d->update($v, $errors)) ad_fail($errors, __('this department'), $id ? 'update' : 'add');
    if (!$id) { $type = array('type' => 'created'); Signal::send('object.created', $d, $type); }
    app_json(array('ok' => true, 'id' => (int) $d->getId(), 'message' => $id ? sprintf(__('Successfully updated %s.'), __('this department')) : sprintf(__('Successfully added %s.'), Format::htmlchars($v['name']))));
}

if ($route === 'admindeptmass') {
    ad_post();
    $in = app_body();
    $ids = ad_ids($in);
    $act = strtolower(ad_str($in, 'action'));
    if (in_array($cfg->getDefaultDeptId(), $ids))
        app_json(array('error' => 'invalid', 'message' => __('You cannot disable/delete a default department. Select a new default department and try again.')), 422);
    $one = _N('selected department', 'selected departments', count($ids));
    if ($act === 'make_public' || $act === 'make_private') {
        $n = 0;
        foreach (Dept::objects()->filter(array('id__in' => $ids))->exclude(array('id' => $cfg->getDefaultDeptId())) as $d) {
            $d->ispublic = $act === 'make_public' ? 1 : 0;
            if ($d->save()) $n++;
        }
        app_json(ad_msg(count($ids), $n, $one, $act === 'make_public' ? 'public' : 'private'));
    }
    if (in_array($act, array('enable', 'disable', 'archive'))) {
        $n = 0;
        foreach (Dept::objects()->filter(array('id__in' => $ids))->exclude(array('id' => $cfg->getDefaultDeptId())) as $d) {
            $d->setFlag(Dept::FLAG_ARCHIVED, $act === 'archive');
            $d->setFlag(Dept::FLAG_ACTIVE, $act === 'enable');
            $fa = FilterAction::objects()->filter(array('type' => 'dept', 'configuration' => '{"dept_id":' . $d->getId() . '}'));
            if ($d->save()) {
                FilterAction::setFilterFlags($fa, 'Filter::FLAG_INACTIVE_DEPT', $act !== 'enable');
                $n++;
            }
        }
        app_json(ad_msg(count($ids), $n, $one, $act === 'enable' ? 'enabled' : ($act === 'disable' ? 'disabled' : 'archived')));
    }
    if ($act === 'delete') {
        $n = 0;
        foreach ($ids as $i) if ($i != $cfg->getDefaultDeptId() && ($d = Dept::lookup($i)) && $d->delete()) $n++;
        if (!$n) app_json(array('error' => 'invalid', 'message' => sprintf(__('Unable to delete %s.'), $one) . ' ' . __('Departments with agents cannot be deleted.')), 422);
        app_json(ad_msg(count($ids), $n, $one, 'deleted'));
    }
    app_json(array('error' => 'invalid', 'message' => __('Unknown action')), 422);
}

if ($route === 'admindeptexport') {
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if (!$id || !($d = Dept::lookup($id)) || !Dept::export($d)) app_json(array('error' => 'export', 'message' => sprintf(__('Unable to export %s.'), __('Department'))), 500);
    exit;
}

/* the Asset Manager */
if (strncmp($route, 'adminasset', 10) === 0)
    require(__DIR__ . '/app-assets.php');

/* the Help Desk Audit plugin's logs */
if (strncmp($route, 'adminaudit', 10) === 0)
    require(__DIR__ . '/app-audit.php');

/* the dashboard's system logs and information live in their own file */
if (strncmp($route, 'adminlog', 8) === 0 || strncmp($route, 'adminsystem', 11) === 0)
    require(__DIR__ . '/app-system.php');

app_json(array('error' => 'route', 'message' => 'Unknown route'), 404);
