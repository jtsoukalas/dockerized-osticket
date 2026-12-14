<?php
/*********************************************************************
    templates.php

    This page is a React screen (scp/app); the classic page was removed.
    Old links and bookmarks land here and are sent on.
**********************************************************************/
require('admin.inc.php');
require_once(INCLUDE_DIR.'class.template.php');
$to = '#/admin/manage/tplset';
if (!empty($_REQUEST['default_for'])) {
    // "edit the default template for ..." links (e.g. from the departments page)
    $sql = 'SELECT id FROM '.EMAIL_TEMPLATE_TABLE.' WHERE tpl_id='.db_input($cfg->getDefaultTemplateId())
        .' AND code_name='.db_input($_REQUEST['default_for']);
    if (db_result(db_query($sql)))
        $to .= '/'.(int) $cfg->getDefaultTemplateId().'/tpl/'.rawurlencode($_REQUEST['default_for']);
}
elseif (!empty($_REQUEST['id']) && ($t = EmailTemplate::lookup((int) $_REQUEST['id'])))
    $to .= '/'.(int) $t->getTplId().'/tpl/'.rawurlencode($t->getCodeName());
elseif (!empty($_REQUEST['tpl_id'])) {
    $to .= '/'.(int) $_REQUEST['tpl_id'];
    if (!empty($_REQUEST['code_name']))
        $to .= '/tpl/'.rawurlencode($_REQUEST['code_name']);
}
elseif (($_REQUEST['a'] ?? '') == 'add')
    $to .= '/new';
Http::redirect(ROOT_PATH.'scp/app/'.$to);
