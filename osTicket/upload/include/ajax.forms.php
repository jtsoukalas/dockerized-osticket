<?php

require_once(INCLUDE_DIR . 'class.topic.php');
require_once(INCLUDE_DIR . 'class.dynamic_forms.php');
require_once(INCLUDE_DIR . 'class.forms.php');

class DynamicFormsAjaxAPI extends AjaxController {
    function getForm($form_id) {
        $form = DynamicForm::lookup($form_id);
        if (!$form) return;

        foreach ($form->getFields() as $field) {
            $field->render();
        }
    }

    function getFormsForHelpTopic($topic_id, $client=false) {
        if (!$_SERVER['HTTP_REFERER'])
            Http::response(403, 'Forbidden.');

        if (!($topic = Topic::lookup($topic_id))
                || ($client && !isset(Topic::getPublicHelpTopics()[$topic->getId()])))
            Http::response(404, 'No such help topic');

        if ($_GET || isset($_SESSION[':form-data'])) {
            if (!is_array($_SESSION[':form-data']))
                $_SESSION[':form-data'] = array();
            $data = $_GET;
            unset($data['ticketId'], $data['taskId'], $data['eid'],
                $data['timestamp'], $data['tid'], $data['type']);
            $_SESSION[':form-data'] = array_merge($_SESSION[':form-data'],
                    Format::htmlchars($data));
        }

        foreach ($topic->getForms() as $form) {
            if ($form->isDeleted() || !$form->hasAnyVisibleFields())
                continue;

            ob_start();
            $form->getForm($_SESSION[':form-data'])->render(array(
                'staff' => !$client,
                'mode' => 'create'));
            $html .= ob_get_clean();
            ob_start();
            print $form->getMedia();
            $media .= ob_get_clean();
        }
        return $this->encode(array(
            'media' => $media,
            'html' => $html,
        ));
    }

    function getClientFormsForHelpTopic($topic_id) {
        return $this->getFormsForHelpTopic($topic_id, true);
    }

    function deleteAnswer($entry_id, $field_id) {
        global $thisstaff;

        if (!$thisstaff)
            Http::response(403, 'Login required');

        $ent = DynamicFormEntryAnswer::lookup(array(
            'entry_id'=>$entry_id, 'field_id'=>$field_id));
        if (!$ent)
            Http::response(404, 'Answer not found');

        $entry = $ent->getEntry();
        if (!$entry)
            Http::response(404, 'Answer not found');

        if ($entry->object_type == 'C') {
            $allowed = $thisstaff->isAdmin();
        } else {
            $owner = ObjectModel::lookup(
                $entry->object_id, $entry->object_type);
            if (!$owner)
                Http::response(404, 'Answer not found');

            switch ($entry->object_type) {
            case ObjectModel::OBJECT_TYPE_TICKET:
                $allowed = $owner->checkStaffPerm($thisstaff, Ticket::PERM_EDIT);
                break;
            case ObjectModel::OBJECT_TYPE_TASK:
                $allowed = $owner->checkStaffPerm($thisstaff, Task::PERM_EDIT);
                break;
            case ObjectModel::OBJECT_TYPE_USER:
                $allowed = $thisstaff->hasPerm(User::PERM_EDIT);
                break;
            case ObjectModel::OBJECT_TYPE_ORG:
                $allowed = $thisstaff->hasPerm(Organization::PERM_EDIT);
                break;
            default:
                $allowed = false;
            }
        }
        if (!$allowed)
            Http::response(403, 'Permission Denied');

        // The editor exposes this action only for stale answers from fields
        // removed from their form. Current or read-only answers must remain.
        $fields = $entry->getFields();
        $field = isset($fields[$field_id]) ? $fields[$field_id] : null;
        $answer = $field ? $field->getAnswer() : null;
        if (!$field || !$field->isEnabled() || !$field->isStorable()
                || !$field->isEditableToStaff() || !$answer
                || !$answer->isDeleted())
            Http::response(403, 'Permission Denied');

        $ent->delete();
    }


    function searchListItems($list_id) {
        global $thisstaff;

        if (!$thisstaff)
            Http::response(403, 'Login required');
        elseif (!($list = DynamicList::lookup($list_id)))
            Http::response(404, 'No such list');
        elseif (!($q = $_GET['q']))
            Http::response(400, '"q" query arg is required');

        $list = CustomListHandler::forList($list);
        $items = $list->search($q);

        $results = array();
        foreach ($items as $I) {
            $display = $I->getValue();
            if (isset($I->extra))
              $display .= " ({$I->extra})";
            $results[] = array(
                'value' => $I->getValue(),
                'display' => $display,
                'id' => $I->id,
                'list_id' => $list->getId(),
            );
        }
        return $this->encode($results);
    }

    function upload($id) {
        if (!$field = DynamicFormField::lookup($id))
            Http::response(400, 'No such field');

        $impl = $field->getImpl();
        if (!$impl instanceof FileUploadField)
            Http::response(400, 'Upload to a non file-field');

        header('Content-Type: application/json; charset=UTF-8');
        return JsonDataEncoder::encode(
            array('id'=>$impl->ajaxUpload())
        );
    }

    function attach($object=null) {
        $filter = array('type__contains'=>'thread');
        // Determine if for Ticket/Task/Custom
        if ($object && is_string($object)) {
            if ($object == 'ticket')
                $filter['form_id'] = TicketForm::objects()->one()->id;
            elseif ($object == 'task')
                $filter['form_id'] = TaskForm::objects()->one()->id;
        }
        $config = DynamicFormField::objects()
            ->filter($filter)
            ->order_by('id')
            ->first()->getConfiguration();
        $field = new FileUploadField();
        $field->_config = $config;
        header('Content-Type: application/json; charset=UTF-8');
        return JsonDataEncoder::encode(
            array('id'=>$field->ajaxUpload())
        );
    }

    function getAllFields($id) {
        global $thisstaff;

        if (!$thisstaff)
            Http::response(403, 'Login required');
        elseif (!$form = DynamicForm::lookup($id))
            Http::response(400, 'No such form');

        // XXX: Fetch the form via the list!
        ob_start();
        include STAFFINC_DIR . 'templates/dynamic-form-fields-view.tmpl.php';
        $html = ob_get_clean();

        return $this->encode(array(
            'success'=>true,
            'html' => $html,
        ));
    }
}
?>
