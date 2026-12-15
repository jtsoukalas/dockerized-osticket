<?php
/*********************************************************************
    include/client/api/kb.php

    The public knowledge base of the React portal: the categories, a
    category, the search and one article. Included by client-api.php.
**********************************************************************/
if (!defined('OSTCLIENTINC') || !function_exists('cl_json'))
    die('Access Denied');

if (strpos($route, 'kb') === 0 || $route === 'faq') {
    // as the classic pages: nothing here when the knowledge base is off or empty
    if (!cl_has_kb())
        cl_fail(__('Page Not Found'), 404);
}

// the list of FAQ questions with the search box's choices (topics and categories)
function cl_kb_filters() {
    $topics = array();
    foreach (Topic::objects()->annotate(array('faqs_count' => SqlAggregate::COUNT('faqs')))->filter(array('faqs_count__gt' => 0)) as $T)
        $topics[] = array('id' => (int) $T->getId(), 'name' => (string) $T->getFullName());
    $cats = array();
    foreach (Category::objects()
            ->exclude(Q::any(array('ispublic' => Category::VISIBILITY_PRIVATE)))
            ->annotate(array('faqs_count' => SqlAggregate::COUNT('faqs')))
            ->filter(array('faqs_count__gt' => 0)) as $C)
        $cats[] = array('id' => (int) $C->getId(), 'name' => (string) $C->getLocalName());
    return array('topics' => $topics, 'categories' => $cats);
}

if ($route === 'kb') {
    $categories = Category::objects()
        ->exclude(Q::any(array(
            'ispublic' => Category::VISIBILITY_PRIVATE,
            Q::all(array(
                'faqs__ispublished' => FAQ::VISIBILITY_PRIVATE,
                'children__ispublic' => Category::VISIBILITY_PRIVATE,
                'children__faqs__ispublished' => FAQ::VISIBILITY_PRIVATE,
            ))
        )))
        ->annotate(array('faq_count' => SqlAggregate::COUNT(
            SqlCase::N()->when(array('faqs__ispublished__gt' => FAQ::VISIBILITY_PRIVATE), 1)->otherwise(null))))
        ->annotate(array('children_faq_count' => SqlAggregate::COUNT(
            SqlCase::N()->when(array('children__faqs__ispublished__gt' => FAQ::VISIBILITY_PRIVATE), 1)->otherwise(null))));
    $out = array();
    foreach ($categories as $C) {
        // a subcategory is shown under its parent
        if (($p = $C->parent) && $categories->findFirst(array('category_id' => $p->getId())))
            continue;
        $subs = array();
        foreach ((array) $C->getPublicSubCategories() as $c)
            $subs[] = array('id' => (int) $c->getId(), 'name' => (string) $c->getLocalName(), 'count' => (int) $c->faq_count);
        $faqs = array();
        foreach ($C->faqs->exclude(array('ispublished' => FAQ::VISIBILITY_PRIVATE))->limit(5) as $F)
            $faqs[] = array('id' => (int) $F->getId(), 'question' => (string) ($F->getLocalQuestion() ?: $F->getQuestion()));
        $out[] = array(
            'id' => (int) $C->getId(), 'name' => (string) $C->getLocalName(),
            'count' => (int) ($C->faq_count + $C->children_faq_count),
            'description' => (string) Format::safe_html($C->getLocalDescriptionWithImages()),
            'subs' => $subs, 'faqs' => $faqs,
        );
    }
    $topics = array();
    foreach (Topic::objects()->annotate(array('has_faqs' => SqlAggregate::COUNT('faqs')))->filter(array('has_faqs__gt' => 0)) as $T)
        $topics[] = array('id' => (int) $T->getId(), 'name' => (string) $T->getFullName());
    cl_json(array('categories' => $out, 'topics' => $topics));
}

if ($route === 'kbsearch') {
    $q = trim((string) (isset($_GET['q']) ? $_GET['q'] : ''));
    $cid = (int) (isset($_GET['cid']) ? $_GET['cid'] : 0);
    $tid = (int) (isset($_GET['topicId']) ? $_GET['topicId'] : 0);
    $faqs = FAQ::allPublic()
        ->annotate(array('attachment_count' => SqlAggregate::COUNT('attachments'), 'topic_count' => SqlAggregate::COUNT('topics')))
        ->order_by('question');
    if ($cid) $faqs->filter(array('category_id' => $cid));
    if ($tid) $faqs->filter(array('topics__topic_id' => $tid));
    if ($q !== '')
        $faqs->filter(Q::all(array(Q::ANY(array(
            'question__contains' => $q, 'answer__contains' => $q, 'keywords__contains' => $q,
            'category__name__contains' => $q, 'category__description__contains' => $q,
        )))));
    $out = array();
    foreach ($faqs as $F)
        $out[] = array('id' => (int) $F->getId(), 'question' => (string) $F->getLocalQuestion());
    cl_json(array('faqs' => $out) + cl_kb_filters());
}

if ($route === 'kbcat') {
    $C = Category::lookup((int) (isset($_GET['cid']) ? $_GET['cid'] : 0));
    if (!$C || !$C->isPublic())
        cl_fail(sprintf(__('%s: Unknown or invalid'), __('FAQ category')), 404);
    $subs = array();
    foreach ((array) $C->getSubCategories(array('public' => true)) as $c)
        $subs[] = array('id' => (int) $c->getId(), 'name' => (string) $c->getLocalName(), 'count' => (int) $c->getNumFAQs());
    $faqs = array();
    $list = FAQ::objects()->filter(array('category' => $C))->exclude(array('ispublished' => FAQ::VISIBILITY_PRIVATE))
        ->annotate(array('has_attachments' => SqlAggregate::COUNT(SqlCase::N()->when(array('attachments__inline' => 0), 1)->otherwise(null))))
        ->order_by('-ispublished', 'question');
    foreach ($list as $F)
        $faqs[] = array('id' => (int) $F->getId(), 'question' => (string) $F->question, 'files' => (bool) $F->has_attachments);
    $topics = array();
    foreach (Topic::objects()->filter(array('faqs__faq__category__category_id' => $C->getId()))->distinct('topic_id') as $T)
        $topics[] = array('id' => (int) $T->getId(), 'name' => (string) $T->getFullName());
    cl_json(array(
        'id' => (int) $C->getId(), 'name' => (string) $C->getFullName(),
        'description' => (string) Format::safe_html($C->getLocalDescriptionWithImages()),
        'subs' => $subs, 'faqs' => $faqs, 'hasChildren' => (bool) $C->children, 'topics' => $topics,
    ));
}

if ($route === 'faq') {
    $F = FAQ::lookup((int) (isset($_GET['id']) ? $_GET['id'] : 0));
    if (!$F || !$F->isPublished())
        cl_fail(sprintf(__('%s: Unknown or invalid'), __('FAQ article')), 404);
    $C = $F->getCategory();
    $files = array();
    foreach ($F->getLocalAttachments()->all() as $att)
        $files[] = array('name' => (string) $att->getFilename(), 'url' => (string) $att->file->getDownloadUrl(array('id' => $att->getId())));
    $topics = array();
    foreach ($F->getHelpTopics() as $T)
        $topics[] = (string) $T->topic->getFullName();
    cl_json(array(
        'id' => (int) $F->getId(),
        'question' => (string) $F->getLocalQuestion(),
        'html' => (string) Format::safe_html($F->getLocalAnswerWithImages()),
        'updated' => (string) Format::relativeTime(Misc::db2gmtime($F->getUpdateDate())),
        'category' => $C ? array('id' => (int) $C->getId(), 'name' => (string) $C->getFullName()) : null,
        'files' => $files, 'topics' => $topics,
    ) + cl_kb_filters());
}
