<?php
if (!defined('OSTSTAFFINC') || !$thisstaff || !$thisstaff->isStaff()) die('Access Denied');
$h = function($s) { return Format::htmlchars((string) $s); };
$when = function($ts) { return $ts ? Format::datetime($ts) : ''; };
$services = Issue::services();
$staffName = function($id) {
    static $c = array();
    if (!$id) return __('System');
    if (!isset($c[$id])) $c[$id] = ($s = Staff::lookup($id)) ? $s->getName() : __('Agent');
    return (string) $c[$id];
};
$stageBadge = function($stage) use ($h) {
    return '<span class="issue-badge stage-'.$h($stage).'">'.$h(Issue::stageLabel($stage)).'</span>';
};
$sevBadge = function($sev) use ($h) {
    return '<span class="issue-badge sev-'.$h($sev).'">'.$h(Issue::severityLabel($sev)).'</span>';
};
?>
<div class="issues-page">
<div class="issues-head">
    <h2><?php echo __('Issues & System Status'); ?></h2>
    <div class="issues-tabs">
        <a href="issues.php" class="<?php echo (!$a && !$issue) ? 'active' : ''; ?>"><?php echo __('Issues'); ?></a>
        <a href="issues.php?a=services" class="<?php echo $a == 'services' ? 'active' : ''; ?>"><?php echo __('Services'); ?></a>
        <a href="issues.php?a=new" class="button-link <?php echo $a == 'new' ? 'active' : ''; ?>"><i class="icon-plus"></i> <?php echo __('New issue'); ?></a>
    </div>
</div>

<?php if ($a == 'new') { ?>
<form method="post" action="issues.php" class="issue-card issue-form">
    <?php csrf_token(); ?>
    <input type="hidden" name="do" value="create">
    <label><?php echo __('Title'); ?>
        <input type="text" name="title" maxlength="200" value="<?php echo $h($_POST['title'] ?? ''); ?>" autofocus
            placeholder="<?php echo __('e.g. Email delivery is delayed'); ?>">
        <?php if (!empty($errors['title'])) echo '<span class="error">'.$h($errors['title']).'</span>'; ?>
    </label>
    <label><?php echo __('What is happening?'); ?>
        <textarea name="description" rows="5" placeholder="<?php echo __('Shown to customers as the first update'); ?>"><?php echo $h($_POST['description'] ?? ''); ?></textarea>
    </label>
    <label><?php echo __('Severity'); ?>
        <select name="severity">
            <?php foreach (Issue::$severities as $k => $v)
                echo '<option value="'.$k.'"'.(($_POST['severity'] ?? 'minor') == $k ? ' selected' : '').'>'.$h(__($v)).'</option>'; ?>
        </select>
    </label>
    <fieldset class="issue-services">
        <legend><?php echo __('Affected services'); ?></legend>
        <?php if (!$services) { ?>
            <p class="faded"><?php echo __('No services yet.'); ?> <a href="issues.php?a=services"><?php echo __('Add services'); ?></a></p>
        <?php } foreach ($services as $s) { ?>
            <label class="check"><input type="checkbox" name="services[]" value="<?php echo (int) $s['id']; ?>"
                <?php if (in_array($s['id'], (array) ($_POST['services'] ?? array()))) echo 'checked'; ?>> <?php echo $h($s['name']); ?></label>
        <?php } ?>
    </fieldset>
    <div class="issue-actions">
        <button type="submit" class="action-button"><?php echo __('Create issue'); ?></button>
        <a href="issues.php" class="button-link"><?php echo __('Cancel'); ?></a>
    </div>
</form>

<?php } elseif ($a == 'services') { ?>
<div class="issue-card">
    <h3><?php echo __('Services'); ?></h3>
    <p class="faded"><?php echo __('The systems customers depend on. Set a service to degraded or outage while an issue affects it.'); ?></p>
    <table class="issue-table">
        <thead><tr><th><?php echo __('Service'); ?></th><th><?php echo __('Status'); ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($services as $s) { ?>
            <tr>
                <td><strong><?php echo $h($s['name']); ?></strong>
                    <?php if ($s['description']) echo '<div class="faded">'.$h($s['description']).'</div>'; ?></td>
                <td>
                    <?php if ($thisstaff->isAdmin()) { ?>
                    <form method="post" action="issues.php" class="inline">
                        <?php csrf_token(); ?>
                        <input type="hidden" name="do" value="service-state">
                        <input type="hidden" name="service_id" value="<?php echo (int) $s['id']; ?>">
                        <select name="state" class="state-<?php echo $h($s['state']); ?>" onchange="this.form.submit()">
                            <?php foreach (Issue::$states as $k => $v)
                                echo '<option value="'.$k.'"'.($s['state'] == $k ? ' selected' : '').'>'.$h(__($v)).'</option>'; ?>
                        </select>
                    </form>
                    <?php } else echo '<span class="issue-badge state-'.$h($s['state']).'">'.$h(Issue::stateLabel($s['state'])).'</span>'; ?>
                </td>
                <td class="right">
                    <?php if ($thisstaff->isAdmin()) { ?>
                    <form method="post" action="issues.php" class="inline" onsubmit="return confirm('<?php echo __('Remove this service?'); ?>')">
                        <?php csrf_token(); ?>
                        <input type="hidden" name="do" value="service-delete">
                        <input type="hidden" name="service_id" value="<?php echo (int) $s['id']; ?>">
                        <button type="submit" class="link-button" title="<?php echo __('Remove'); ?>"><i class="icon-trash"></i></button>
                    </form>
                    <?php } ?>
                </td>
            </tr>
        <?php } if (!$services) echo '<tr><td colspan="3" class="faded">'.__('No services yet.').'</td></tr>'; ?>
        </tbody>
    </table>
    <?php if ($thisstaff->isAdmin()) { ?>
    <form method="post" action="issues.php" class="issue-inline-add">
        <?php csrf_token(); ?>
        <input type="hidden" name="do" value="service-add">
        <input type="text" name="name" maxlength="120" placeholder="<?php echo __('Service name, e.g. Email fetching'); ?>" required>
        <input type="text" name="description" maxlength="255" placeholder="<?php echo __('Short description (optional)'); ?>">
        <button type="submit" class="action-button"><?php echo __('Add service'); ?></button>
    </form>
    <?php } else { ?>
        <p class="faded"><?php echo __('Only administrators can add or change services.'); ?></p>
    <?php } ?>
</div>

<?php } elseif ($issue) {
    // note: header/nav templates reuse $id, so read it from the issue itself
    $iid = (int) $issue['id'];
    $updates = Issue::updates($iid);
    $affected = Issue::issueServices($iid); ?>
<div class="issue-card">
    <div class="issue-title-row">
        <h3><?php echo $h($issue['title']); ?></h3>
        <div><?php echo $sevBadge($issue['severity']).' '.$stageBadge($issue['stage']); ?></div>
    </div>
    <div class="faded"><?php echo sprintf(__('Opened %s by %s'), $h($when($issue['created'])), $h($staffName($issue['staff_id']))); ?>
        <?php if ($issue['resolved']) echo ' · '.sprintf(__('Resolved %s'), $h($when($issue['resolved']))); ?></div>
    <?php if ($affected) { ?>
        <div class="issue-affected"><?php echo __('Affects'); ?>:
            <?php foreach ($affected as $s) echo '<span class="issue-chip">'.$h($s['name']).'</span>'; ?></div>
    <?php } ?>
</div>

<form method="post" action="issues.php?id=<?php echo $iid; ?>" class="issue-card issue-form">
    <?php csrf_token(); ?>
    <input type="hidden" name="do" value="update">
    <h3><?php echo __('Post an update'); ?></h3>
    <textarea name="body" rows="4" placeholder="<?php echo __('What changed, what you are doing, any workaround…'); ?>"></textarea>
    <div class="issue-update-row">
        <label><?php echo __('Stage'); ?>
            <select name="stage">
                <?php foreach (Issue::$stages as $k => $v)
                    echo '<option value="'.$k.'"'.($issue['stage'] == $k ? ' selected' : '').'>'.$h(__($v)).'</option>'; ?>
            </select></label>
        <label class="check"><input type="checkbox" name="is_public" value="1" checked> <?php echo __('Public update (shown on the status page)'); ?></label>
        <button type="submit" class="action-button"><?php echo __('Post update'); ?></button>
    </div>
</form>

<div class="issue-card">
    <h3><?php echo __('Timeline'); ?></h3>
    <?php if (!$updates) echo '<p class="faded">'.__('No updates yet.').'</p>'; ?>
    <ol class="issue-timeline">
    <?php foreach ($updates as $u) { ?>
        <li class="<?php echo $u['is_public'] ? 'public' : 'internal'; ?>">
            <div class="meta">
                <strong><?php echo $h($staffName($u['staff_id'])); ?></strong>
                · <?php echo $h($when($u['created'])); ?>
                <?php if ($u['stage']) echo ' '.$stageBadge($u['stage']); ?>
                <?php if (!$u['is_public']) echo ' <span class="issue-badge internal">'.__('Internal').'</span>'; ?>
            </div>
            <div class="body"><?php echo nl2br($h($u['body'])); ?></div>
        </li>
    <?php } ?>
    </ol>
</div>

<?php } else {
    $issues = Issue::listIssues();
    $overall = Issue::overall(); ?>
<div class="issue-banner state-<?php echo $h($overall); ?>">
    <?php echo $overall == 'operational' ? __('All systems operational')
        : ($overall == 'degraded' ? __('Some systems are degraded') : __('Some systems are down')); ?>
</div>
<div class="issue-card">
    <table class="issue-table">
        <thead><tr><th><?php echo __('Issue'); ?></th><th><?php echo __('Severity'); ?></th><th><?php echo __('Stage'); ?></th><th><?php echo __('Updated'); ?></th></tr></thead>
        <tbody>
        <?php foreach ($issues as $i) { ?>
            <tr>
                <td><a href="issues.php?id=<?php echo (int) $i['id']; ?>"><strong><?php echo $h($i['title']); ?></strong></a></td>
                <td><?php echo $sevBadge($i['severity']); ?></td>
                <td><?php echo $stageBadge($i['stage']); ?></td>
                <td class="faded"><?php echo $h($when($i['updated'])); ?></td>
            </tr>
        <?php } if (!$issues) echo '<tr><td colspan="4" class="faded">'.__('No issues have been reported.').'</td></tr>'; ?>
        </tbody>
    </table>
</div>
<?php } ?>
</div>
