<?php
/*********************************************************************
    app-queue.php

    The ticket queue editor of the React admin panel as JSON. Included by
    app-manage.php (administrators only) for the routes

        GET  r=managequeueitem&id=N | &parent=N | &clone=N   the queue, ready to edit
        POST r=managequeuesave                               {id?, ...}
        POST r=managequeuepreview                            the same body, nothing is saved
        GET  r=managequeuecolumn&id=N     POST r=managequeuesavecolumn     a column definition
        GET  r=managequeuesort&id=N       POST r=managequeuesavesort       a sort definition

    The queue is saved the way CustomQueue::update() does it, except that the
    search criteria arrive as a list of [field, method, value] instead of the
    classic form's input names.
**********************************************************************/
if (!defined('OSTSCPINC') || !isset($thisstaff))
    die('Access Denied');

require_once(INCLUDE_DIR.'class.queue.php');
require_once(INCLUDE_DIR.'class.search.php');

// every searchable field with its methods and what each method asks for
function qe_choices($c) {
    $o = array();
    foreach ((array) $c as $k => $v) {
        if (is_array($v)) { foreach ($v as $k2 => $v2) $o[] = array('id' => (string) $k2, 'name' => (string) $v2, 'group' => (string) $k); }
        else $o[] = array('id' => (string) $k, 'name' => (string) $v);
    }
    return $o;
}
function qe_widget($w) {
    if (!$w) return array('w' => 'none');
    list($class, $args) = $w;
    $c = strtolower($class);
    if ($c === 'choicefield') return array('w' => !empty($args['configuration']['multiselect']) ? 'multi' : 'select', 'choices' => qe_choices(isset($args['choices']) ? $args['choices'] : array()));
    if ($c === 'textboxfield') return array('w' => 'text');
    if ($c === 'datetimefield') return array('w' => !empty($args['configuration']['time']) ? 'datetime' : 'date');
    if ($c === 'inlineformfield') {
        $f = isset($args['form']) ? $args['form'] : array();
        if (isset($f['left'], $f['right'])) { $cf = $f['left']->getConfiguration(); return array('w' => !empty($cf['time']) ? 'between-time' : 'between'); }
        if (isset($f['until'], $f['int'])) return array('w' => 'ndays', 'choices' => qe_choices($f['int']->getChoices()));
    }
    return array('w' => 'text');
}
function qe_fields() {
    static $out = null;
    if ($out !== null) return $out;
    $out = array();
    foreach (CustomQueue::getSearchableFields('Ticket') as $path => $F) {
        list($label, $field) = $F;
        $methods = $field->getSearchMethods();
        if (in_array($field->getLabel(), DateTimeField::getPastPresentLabels())) unset($methods['ndays'], $methods['future'], $methods['distfut']);
        $widgets = $field->getSearchMethodWidgets();
        $m = array();
        foreach ($methods as $id => $name) $m[] = array('id' => (string) $id, 'name' => (string) $name, 'in' => qe_widget(isset($widgets[$id]) ? $widgets[$id] : null));
        $out[$path] = array('path' => (string) $path, 'label' => (string) ($label ?: $field->getLocal('label')), 'methods' => $m);
    }
    return $out;
}

// a value as the editor shows it <-> as the queue stores it
function qe_ui($in, $v) {
    switch ($in['w']) {
    case 'multi': return array_map('strval', array_keys((array) $v));
    case 'between': case 'between-time': return array('left' => (string) (isset($v['left']) ? $v['left'] : ''), 'right' => (string) (isset($v['right']) ? $v['right'] : ''));
    case 'ndays': return array('until' => (string) (isset($v['until']) ? $v['until'] : ''), 'int' => (string) (isset($v['int']) ? $v['int'] : 'd'));
    case 'none': return null;
    default: return is_scalar($v) ? (string) $v : '';
    }
}
function qe_store($in, $v) {
    switch ($in['w']) {
    case 'none': return null;
    case 'multi':
        $names = array(); foreach ($in['choices'] as $c) $names[$c['id']] = $c['name'];
        $o = array(); foreach ((array) $v as $id) if (isset($names[(string) $id])) $o[(string) $id] = $names[(string) $id];
        return $o ?: null;
    case 'between': case 'between-time': $v = (array) $v; return array('left' => qe_date(isset($v['left']) ? $v['left'] : ''), 'right' => qe_date(isset($v['right']) ? $v['right'] : ''));
    case 'ndays': $v = (array) $v; return array('until' => trim((string) (isset($v['until']) ? $v['until'] : '')), 'int' => (string) (isset($v['int']) && $v['int'] !== '' ? $v['int'] : 'd'));
    case 'date': case 'datetime': return qe_date($v);
    default: return is_scalar($v) ? trim((string) $v) : '';
    }
}
function qe_date($v) { $v = trim(str_replace('T', ' ', (string) $v)); return $v !== '' && strlen($v) == 16 ? $v . ':00' : $v; }

// the rows of criteria / conditions the editor sent -> [field, method, value], with errors by row
function qe_rows($rows, &$errors, $key) {
    $F = qe_fields(); $out = array();
    foreach ((array) $rows as $r) {
        $path = isset($r['path']) ? (string) $r['path'] : ''; $method = isset($r['method']) ? (string) $r['method'] : '';
        if (!isset($F[$path])) continue;
        $in = null; foreach ($F[$path]['methods'] as $m) if ($m['id'] === $method) $in = $m['in'];
        if ($in === null) { $errors[$key] = sprintf(__('%s: select a search method'), $F[$path]['label']); continue; }
        $v = qe_store($in, isset($r['value']) ? $r['value'] : null);
        if ($in['w'] !== 'none' && ($v === null || $v === '' || (is_array($v) && !array_filter($v, function ($x) { return $x !== ''; })))) { $errors[$key] = sprintf(__('%s: a value is required'), $F[$path]['label']); continue; }
        $row = array($path, $method, $v);
        if ($key === 'conditions') $row = array('crit' => $row, 'prop' => isset($r['props']) && is_array($r['props']) ? array_filter(array_map('strval', $r['props']), 'strlen') : array());
        $out[] = $row;
    }
    return $out;
}

// the queue as the editor needs it
function qe_queue_json($q, $isNew) {
    $F = qe_fields();
    $self = (int) $q->getId();
    $parents = array();
    foreach (CustomQueue::queues() as $cq) {
        if ($self && ($cq->id == $self || strpos((string) $cq->path, "/{$self}/") !== false)) continue;
        $parents[] = array('id' => (int) $cq->id, 'name' => (string) $cq->getFullName());
    }
    $filters = array(); foreach ($q->getSupportedFilters() as $path => $f) $filters[] = array('id' => (string) $path, 'name' => (string) $f[0]);
    $parent = $q->parent;
    $qf = $parent && ($x = $parent->getQuickFilterField()) ? $x->getLabel() : '';
    $ds = $parent && ($x = $parent->getDefaultSort()) ? $x->getName() : '';
    $sortOpts = array(); foreach ($q->getSortOptions() as $s) $sortOpts[] = array('id' => (int) $s->id, 'name' => (string) $s->getName());
    $criteria = array(); $keywords = '';
    foreach ($q->getCriteria() as $c) {
        list($path, $method, $value) = $c;
        if ($path === ':keywords') { $keywords = (string) $value; continue; }
        if (!isset($F[$path])) continue;
        $in = array('w' => 'text'); foreach ($F[$path]['methods'] as $m) if ($m['id'] === $method) $in = $m['in'];
        $criteria[] = array('path' => $path, 'method' => (string) $method, 'value' => qe_ui($in, $value));
    }
    $conds = array();
    foreach ((array) $q->getConditions() as $c) {
        list($path, $method, $value) = $c->getCriteria();
        if (!isset($F[$path])) continue;
        $in = array('w' => 'text'); foreach ($F[$path]['methods'] as $m) if ($m['id'] === $method) $in = $m['in'];
        $conds[] = array('path' => $path, 'method' => (string) $method, 'value' => qe_ui($in, $value), 'props' => (object) array_map('strval', (array) $c->getProperties()));
    }
    $cols = array();
    foreach ($q->columns as $c) $cols[] = array('id' => (int) $c->column_id, 'heading' => (string) $c->heading, 'width' => (int) $c->width, 'sortable' => (bool) $c->isSortable(), 'name' => (string) $c->name);
    $std = array(); if ($q->parent || $q instanceof SavedQueue) foreach ($q->getStandardColumns() as $c) $std[] = array('heading' => (string) $c->heading, 'name' => (string) $c->name);
    $avail = array(); foreach (QueueColumn::objects() as $c) $avail[] = array('id' => (int) $c->id, 'name' => (string) $c->name);
    $sorts = array(); foreach ($q->sorts as $s) $sorts[] = (int) $s->sort_id;
    $sortAvail = array(); foreach (QueueSort::objects() as $s) $sortAvail[] = array('id' => (int) $s->id, 'name' => (string) $s->getName());
    $exp = array(); foreach ($q->exports as $e) $exp[] = array('path' => (string) $e->path, 'heading' => (string) $e->getHeading());
    $expAvail = array(); foreach (CustomQueue::getExportableFields() as $p => $l) $expAvail[] = array('path' => (string) $p, 'name' => (string) $l);
    $props = array(); foreach (QueueColumnConditionProperty::getProperties() as $p) {
        $f = QueueColumnConditionProperty::getField($p);
        $props[] = array('name' => (string) $p, 'choices' => ($f instanceof ColorChoiceField) ? null : qe_choices($f ? $f->getChoices() : array()));
    }
    return array(
        'describe' => (string) $q->describeCriteria(), 'ownFilter' => (string) (($x = $q->getQuickFilterField()) ? $x->getLabel() : ''), 'ownSort' => (string) (($x = $q->getDefaultSort()) ? $x->getName() : ''),
        'isNew' => $isNew, 'id' => $self, 'name' => (string) $q->getName(), 'full' => $self ? (string) $q->getFullName() : '',
        'parent_id' => (int) $q->parent_id, 'parents' => $parents, 'parentCriteria' => $parent ? (string) $parent->describeCriteria() : '',
        'filter' => (string) $q->filter, 'filters' => $filters, 'parentFilter' => (string) $qf,
        'sort_id' => $q->isDefaultSortInherited() ? '::' : ($q->sort_id ? (string) $q->sort_id : ''), 'sortOptions' => $sortOpts, 'parentSort' => (string) $ds,
        'fields' => array_values($F), 'criteria' => $criteria, 'keywords' => $keywords, 'conditions' => $conds, 'properties' => $props,
        'columns' => array('inherit' => $q->parent ? ($q->inheritColumns() || count($q->columns) === 0) : false, 'rows' => $cols, 'standard' => $std, 'available' => $avail),
        'sorting' => array('inherit' => (bool) $q->inheritSorting(), 'selected' => $sorts, 'available' => $sortAvail),
        'exports' => array('inherit' => $q->parent ? (bool) $q->inheritExport() : false, 'rows' => $exp, 'available' => $expAvail),
    );
}

// what CustomQueue::update() does, from the editor's JSON; false when there is something to correct
// CustomQueue::setFlag() is protected
function qe_flag($q, $flag, $on = true) {
    static $f = null;
    if (!$f) $f = Closure::bind(function ($q, $flag, $on) { $q->setFlag($flag, $on); }, null, 'CustomQueue');
    $f($q, $flag, (bool) $on);
}
function qe_has($q, $flag) {
    static $f = null;
    if (!$f) $f = Closure::bind(function ($q, $flag) { return $q->hasFlag($flag); }, null, 'CustomQueue');
    return $f($q, $flag);
}
function qe_apply($q, $in, &$errors) {
    $title = isset($in['name']) ? trim((string) $in['name']) : '';
    $parent_id = isset($in['parent_id']) ? (int) $in['parent_id'] : 0;
    if ($title === '') $errors['name'] = __('A title is required');
    elseif (($o = CustomQueue::lookup(array('title' => Format::htmlchars($title), 'parent_id' => $parent_id, 'staff_id' => $q->staff_id))) && $o->getId() != $q->getId())
        $errors['name'] = __('Saved queue with same name exists');
    $q->title = Format::htmlchars($title);
    $q->parent_id = $parent_id;
    if ($parent_id && !$q->parent) $errors['parent_id'] = __('Select a valid queue');
    if ($parent_id && $q->getId()) { $P = $q; while ($P = $P->parent) if ($P->parent_id == $q->getId()) $errors['parent_id'] = __('Cannot be a descendent of itself'); }

    $filter = isset($in['filter']) ? (string) $in['filter'] : '';
    $q->filter = $filter;
    $sortId = isset($in['sort_id']) ? (string) $in['sort_id'] : '';
    if ($sortId !== '' && $sortId !== '0') {
        if ($filter === '::') { if (!$q->parent) $errors['filter'] = __('No parent selected'); }
        elseif ($filter && !array_key_exists($filter, CustomQueue::getSearchableFields($q->getRoot()))) $errors['filter'] = __('Select an item from the list');
    }
    $q->path = $q->buildPath();
    qe_flag($q, CustomQueue::FLAG_INHERIT_CRITERIA, $q->parent_id);
    $inh = function ($k) use ($in, $q) { return $q->parent_id > 0 && !empty($in[$k]); };
    qe_flag($q, CustomQueue::FLAG_INHERIT_COLUMNS, $inh('inherit_columns'));
    qe_flag($q, CustomQueue::FLAG_INHERIT_EXPORT, $inh('inherit_exports'));
    qe_flag($q, CustomQueue::FLAG_INHERIT_SORTING, $inh('inherit_sorting'));
    if (empty($in['columns']) && $q->parent) qe_flag($q, CustomQueue::FLAG_INHERIT_COLUMNS);

    if ($q->getId() && !empty($in['columns']) && !qe_has($q, CustomQueue::FLAG_INHERIT_COLUMNS)) {
        $cols = array();
        foreach ((array) $in['columns'] as $c) { $id = (int) $c['id']; if ($id && QueueColumn::lookup($id)) $cols[$id] = array('column_id' => $id, 'heading' => (string) $c['heading'], 'width' => (int) $c['width'], 'sortable' => !empty($c['sortable'])); }
        if ($cols && $q->columns->updateColumns($cols, $errors, array('queue_id' => $q->getId(), 'staff_id' => $q->staff_id))) $q->columns->reset();
    }
    if (!empty($in['exports']) && !qe_has($q, CustomQueue::FLAG_INHERIT_EXPORT)) {
        $ex = array(); foreach ((array) $in['exports'] as $e) $ex[(string) $e['path']] = array('heading' => (string) $e['heading']);
        $q->updateExports($ex, false);
    }
    if (!count($q->exports) && $q->parent) qe_flag($q, CustomQueue::FLAG_INHERIT_EXPORT);
    if (isset($in['sorts']) && !qe_has($q, CustomQueue::FLAG_INHERIT_SORTING)) {
        $order = array_values(array_map('intval', (array) $in['sorts'])); $new = $order;
        foreach ($q->sorts as $sort) {
            $idx = array_search((int) $sort->sort_id, $order, true);
            if ($idx === false) $q->sorts->remove($sort);
            else { $sort->set('sort', $idx); unset($new[$idx]); }
        }
        foreach ($new as $id) {
            if (!($sort = QueueSort::lookup($id))) continue;
            $q->sorts->add($sort, new QueueSortGlue(array('sort_id' => $id, 'queue' => $q, 'sort' => array_search($id, $order, true))));
        }
        $q->sorts->sort(function ($c) { return $c->sort; });
    }
    if (!count($q->sorts) && $q->parent) qe_flag($q, CustomQueue::FLAG_INHERIT_SORTING);

    qe_flag($q, CustomQueue::FLAG_INHERIT_DEF_SORT, $q->parent && $sortId === '::');
    if ($sortId !== '' && $sortId !== '0') {
        if ($sortId === '::') { if (!$q->parent) $errors['sort_id'] = __('No parent selected'); else $q->sort_id = 0; }
        elseif (QueueSort::lookup((int) $sortId)) $q->sort_id = (int) $sortId;
        else $errors['sort_id'] = __('Select an item from the list');
    } else $q->sort_id = 0;

    $criteria = qe_rows(isset($in['criteria']) ? $in['criteria'] : array(), $errors, 'criteria');
    $kw = isset($in['keywords']) ? trim((string) $in['keywords']) : '';
    if ($kw !== '') { if (mb_str_wc($kw) > 3) $errors['criteria'] = __('Search term cannot have more than 3 keywords'); $criteria[] = array(':keywords', null, $kw); }
    if (!$criteria && empty($errors['criteria'])) $errors['criteria'] = __('No fields selected for searching');
    $conds = qe_rows(isset($in['conditions']) ? $in['conditions'] : array(), $errors, 'conditions');
    if (!$errors) {
        $q->config = JsonDataEncoder::encode(array('criteria' => $criteria, 'conditions' => $conds));
        $q->criteria = $q->_conditions = null;
    }
    return !$errors;
}

function qe_route($route) {
    global $thisstaff;
    $in = $_SERVER['REQUEST_METHOD'] === 'POST' ? app_body() : array();
    switch ($route) {
    case 'managequeueitem':
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($id) {
            if (!($q = CustomQueue::lookup($id))) app_json(array('error' => 'route', 'message' => __('Unknown or invalid queue')), 404);
            $new = false;
        } else {
            $new = true; $q = null;
            if (!empty($_GET['clone']) && ($src = CustomQueue::lookup((int) $_GET['clone']))) { $q = $src->copy(); unset($q->title); }
            elseif (!empty($_GET['parent']) && ($p = CustomQueue::lookup((int) $_GET['parent']))) $q = new CustomQueue(array('parent' => $p, 'flags' => CustomQueue::FLAG_QUEUE | CustomQueue::FLAG_INHERIT_EVERYTHING));
            if (!$q) $q = CustomQueue::create(array('flags' => CustomQueue::FLAG_QUEUE, 'parent_id' => 0));
        }
        $j = qe_queue_json($q, $new);
        if ($new && empty($j['criteria'])) {   // a new queue starts with the basic fields
            $F = qe_fields();
            if (isset($F['status__state'])) $j['criteria'][] = array('path' => 'status__state', 'method' => 'includes', 'value' => array('open'));
        }
        $j['csrf'] = $GLOBALS['ost']->getCSRFToken();
        app_json($j);
    case 'managequeuesave':
    case 'managequeuepreview':
        $id = !empty($in['id']) ? (int) $in['id'] : 0;
        $errors = array();
        if ($id) { if (!($q = CustomQueue::lookup($id))) app_json(array('error' => 'route', 'message' => __('Unknown or invalid queue')), 404); }
        else $q = CustomQueue::create(array('staff_id' => 0, 'title' => '', 'root' => 'T'));
        $ok = qe_apply($q, $in, $errors);
        if ($route === 'managequeuepreview') {
            if (!$ok) app_json(array('error' => 'invalid', 'message' => implode(' ', array_values($errors)), 'errors' => (object) $errors), 422);
            $form = $q->getForm();
            $t = $q->getQuery($form);
            $t->filter($thisstaff->getTicketsVisibility());
            $t->filter(Q::any(array('ticket_pid' => null, 'flags__hasbit' => Ticket::FLAG_LINKED)));
            if ($ds = $q->getDefaultSort()) $t = $ds->applySort($t);
            $cols = $q->getColumns();
            $head = array(); foreach ($cols as $c) $head[] = (string) $c->getHeading();
            $rows = array(); $n = 0;
            foreach ($t->limit(10) as $T) { $row = array(); foreach ($cols as $c) { list($content) = $c->render($T); $row[] = trim(html_entity_decode(strip_tags((string) $content), ENT_QUOTES, 'UTF-8')); } $rows[] = $row; $n++; }
            app_json(array('head' => $head, 'rows' => $rows, 'criteria' => (string) $q->describeCriteria()));
        }
        if ($ok) $ok = $id ? $q->save() : $q->save(true);
        if ($ok && !$id) {   // the columns, sorting and export fields need the new queue's id
            $errors2 = array();
            if (qe_apply($q, $in, $errors2)) $q->save();
        }
        if (!$ok || $errors) {
            if (empty($errors['err'])) $errors['err'] = sprintf($id ? __('Unable to update %s. Correct error(s) below and try again.') : __('Unable to add %s. Correct error(s) below and try again.'), __('this queue'));
            app_json(array('error' => 'invalid', 'message' => $errors['err'], 'errors' => (object) $errors), 422);
        }
        app_json(array('ok' => true, 'id' => (int) $q->getId(), 'message' => sprintf($id ? __('Successfully updated %s') : __('Successfully added %s'), Format::htmlchars($q->getName()))));
    case 'managequeuecolumn':
    case 'managequeuesavecolumn':
        $id = (int) ($route === 'managequeuecolumn' ? (isset($_GET['id']) ? $_GET['id'] : 0) : (isset($in['id']) ? $in['id'] : 0));
        $col = $id ? QueueColumn::lookup($id) : null;
        if ($id && !$col) app_json(array('error' => 'route', 'message' => __('Unknown or invalid column')), 404);
        $form = $col ? $col->getDataConfigForm() : new QueueColDataConfigForm(array(), array('id' => 0));
        if ($route === 'managequeuecolumn') app_json(array('id' => $id, 'fields' => fb_fields($form), 'values' => fb_values($form), 'csrf' => $GLOBALS['ost']->getCSRFToken()));
        $form = $col ? $col->getDataConfigForm(fb_source($form, $in)) : new QueueColDataConfigForm(fb_source($form, $in), array('id' => 0));
        if (!$form->isValid()) { $fe = fb_errors($form); app_json(array('error' => 'invalid', 'message' => __('Correct any errors below and try again.'), 'errors' => (object) $fe), 422); }
        if (!$col) $col = new QueueColumn(array('flags' => 0));
        foreach ($form->getClean() as $k => $v) $col->set($k, $v);
        if (!$id) { $col->annotations = '[]'; $col->conditions = '[]'; }
        $col->save();
        app_json(array('ok' => true, 'id' => (int) $col->id, 'name' => (string) $col->name, 'message' => __('Saved')));
    case 'managequeuesort':
    case 'managequeuesavesort':
        $id = (int) ($route === 'managequeuesort' ? (isset($_GET['id']) ? $_GET['id'] : 0) : (isset($in['id']) ? $in['id'] : 0));
        $sort = $id ? QueueSort::lookup($id) : null;
        if ($id && !$sort) app_json(array('error' => 'route', 'message' => __('Unknown or invalid sort')), 404);
        if ($route === 'managequeuesort') {
            $paths = $sort ? $sort->getColumnPaths() : array(); $rows = array();
            foreach ($paths as $p => $desc) $rows[] = array('path' => (string) $p, 'desc' => (bool) $desc);
            $fields = array(); foreach (qe_fields() as $f) $fields[] = array('id' => $f['path'], 'name' => $f['label']);
            $ex = $sort ? $sort->getExtra() : null;
            app_json(array('id' => $id, 'name' => $sort ? (string) $sort->name : '', 'rows' => $rows, 'fields' => $fields, 'index' => (string) (is_array($ex) && isset($ex['index']) ? $ex['index'] : ''), 'csrf' => $GLOBALS['ost']->getCSRFToken()));
        }
        $errors = array();
        $name = trim(isset($in['name']) ? (string) $in['name'] : '');
        if ($name === '') $errors['name'] = __('A title is required');
        if (!$sort) $sort = new QueueSort(array('root' => 'T'));
        $vars = array('name' => $name, 'root' => 'T', 'columns' => array());
        foreach ((array) (isset($in['rows']) ? $in['rows'] : array()) as $r) $vars['columns'][(string) $r['path']] = array('descending' => !empty($r['desc']) ? 1 : 0);
        if (isset($in['index']) && $in['index'] !== '') $vars['index'] = (string) $in['index'];
        if (!$errors) {
            $sort->name = $name; $sort->root = 'T';
            $fields = CustomQueue::getSearchableFields('Ticket'); $cols = array();
            foreach ($vars['columns'] as $p => $i) if (isset($fields[$p])) $cols[] = (!empty($i['descending']) ? '-' : '') . $p;
            $sort->columns = JsonDataEncoder::encode($cols);
            $sort->extra = isset($vars['index']) ? JsonDataEncoder::encode(array('index' => $vars['index'])) : null;
            if (!$sort->save()) $errors['err'] = __('Unable to save');
        }
        if ($errors) app_json(array('error' => 'invalid', 'message' => isset($errors['err']) ? $errors['err'] : reset($errors), 'errors' => (object) $errors), 422);
        app_json(array('ok' => true, 'id' => (int) $sort->id, 'name' => (string) $sort->name, 'message' => __('Saved')));
    }
}
