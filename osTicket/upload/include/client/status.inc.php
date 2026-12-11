<?php
if (!defined('OSTCLIENTINC')) die('Access Denied');
$h = function($s) { return Format::htmlchars((string) $s); };
$when = function($ts) { return $ts ? Format::datetime($ts) : ''; };
$sevName = array(0 => __('No issues'), 1 => __('Informational'), 2 => __('Minor'), 3 => __('Major'), 4 => __('Critical outage'));

$flash = function() use ($h, &$notice, &$error) {
    if ($notice) echo '<div class="status-flash ok" role="status">'.$h($notice).'</div>';
    if ($error) echo '<div class="status-flash err" role="alert">'.$h($error).'</div>';
};
$tabs = function() use ($view) { ?>
    <nav class="status-tabs">
        <a href="status.php"<?php if ($view == 'overview') echo ' class="active"'; ?>><?php echo __('Current status'); ?></a>
        <a href="status.php?a=history"<?php if ($view == 'history') echo ' class="active"'; ?>><?php echo __('History'); ?></a>
    </nav>
<?php };
$subscribeForm = function($issueId=0) use ($h) { $fid = 'sub-email-'.(int) $issueId; ?>
    <form method="post" action="status.php" class="status-subscribe">
        <?php csrf_token(); ?>
        <input type="hidden" name="a" value="subscribe">
        <input type="hidden" name="issue" value="<?php echo (int) $issueId; ?>">
        <label for="<?php echo $fid; ?>"><?php echo $issueId ? __('Get emailed about this issue') : __('Subscribe to updates by email'); ?></label>
        <?php if (!$issueId && ($svcs = Issue::services())) { ?>
        <fieldset class="status-sub-services">
            <legend><?php echo __('Which services? Leave all unticked for everything.'); ?></legend>
            <?php foreach ($svcs as $sv) { ?>
                <label><input type="checkbox" name="services[]" value="<?php echo (int) $sv['id']; ?>"> <?php echo $h($sv['name']); ?></label>
            <?php } ?>
        </fieldset>
        <?php } ?>
        <?php Signal::send('login.challenge.render', 'status'); ?>
        <div class="row">
            <input id="<?php echo $fid; ?>" type="email" name="email" required maxlength="255" autocomplete="email" placeholder="<?php echo __('you@example.com'); ?>">
            <button type="submit"><?php echo __('Subscribe'); ?></button>
        </div>
    </form>
<?php };
$issueRow = function($i, $showResolved=false) use ($h, $when) {
    $u = Issue::latestPublicUpdate($i['id']);
    $sv = Issue::issueServices($i['id']); ?>
    <div class="status-issue">
        <div class="status-issue-head">
            <a href="status.php?id=<?php echo (int) $i['id']; ?>"><strong><?php echo $h($i['title']); ?></strong></a>
            <span class="status-badge stage-<?php echo $h($i['stage']); ?>"><?php echo $h(Issue::stageLabel($i['stage'])); ?></span>
            <span class="status-badge sev-<?php echo $h($i['severity']); ?>"><?php echo $h(Issue::severityLabel($i['severity'])); ?></span>
        </div>
        <?php if ($sv) { ?><div class="status-affects"><?php echo __('Affects'); ?>:
            <?php foreach ($sv as $s) echo '<span class="status-chip">'.$h($s['name']).'</span>'; ?></div><?php } ?>
        <?php if ($u) { ?>
            <p class="status-update"><?php echo nl2br($h($u['body'])); ?></p>
            <div class="status-time"><?php echo $h($when($u['created'])); ?></div>
        <?php } ?>
        <?php if ($showResolved && $i['resolved']) { ?>
            <div class="status-time"><?php echo sprintf(__('Resolved %s'), $h($when($i['resolved']))); ?></div>
        <?php } ?>
    </div>
<?php };
?>
<div class="status-page">
<?php $flash();

if ($view == 'message') { ?>
    <p><a href="status.php">&larr; <?php echo __('Back to system status'); ?></a></p>
<?php }

elseif ($view == 'issue') {
    $iid = (int) $issue['id'];
    $pub = array_filter(Issue::updates($iid), function($u) { return $u['is_public']; });
    $sv = Issue::issueServices($iid); ?>
    <p><a href="status.php">&larr; <?php echo __('Back to system status'); ?></a></p>
    <div class="status-card">
        <div class="status-issue-head">
            <h2 style="margin:0"><?php echo $h($issue['title']); ?></h2>
            <span class="status-badge stage-<?php echo $h($issue['stage']); ?>"><?php echo $h(Issue::stageLabel($issue['stage'])); ?></span>
            <span class="status-badge sev-<?php echo $h($issue['severity']); ?>"><?php echo $h(Issue::severityLabel($issue['severity'])); ?></span>
        </div>
        <div class="status-time"><?php echo sprintf(__('Opened %s'), $h($when($issue['created']))); ?>
            <?php if ($issue['resolved']) echo ' · '.sprintf(__('Resolved %s'), $h($when($issue['resolved']))); ?></div>
        <?php if ($sv) { ?><div class="status-affects"><?php echo __('Affects'); ?>:
            <?php foreach ($sv as $s) echo '<span class="status-chip">'.$h($s['name']).'</span>'; ?></div><?php } ?>
    </div>
    <div class="status-card">
        <h2><?php echo __('Updates'); ?></h2>
        <ol class="status-timeline">
        <?php foreach ($pub as $u) { ?>
            <li>
                <div class="status-time"><?php if ($u['stage']) echo '<span class="status-badge stage-'.$h($u['stage']).'">'.$h(Issue::stageLabel($u['stage'])).'</span> '; ?>
                    <?php echo $h($when($u['created'])); ?></div>
                <p class="status-update"><?php echo nl2br($h($u['body'])); ?></p>
            </li>
        <?php } ?>
        </ol>
        <?php if (!$pub) echo '<p class="status-empty">'.__('No updates yet.').'</p>'; ?>
    </div>
    <?php if ($issue['stage'] != 'resolved') { ?><div class="status-card"><?php $subscribeForm($iid); ?></div><?php } ?>
<?php }

elseif ($view == 'history') {
    $stage = $_GET['stage'] ?? '';
    $rows = Issue::history($stage); ?>
    <?php $tabs(); ?>
    <div class="status-card">
        <h2><?php echo __('Issue history'); ?></h2>
        <?php foreach ($rows as $i) $issueRow($i, true); ?>
        <?php if (!$rows) echo '<p class="status-empty">'.__('No issues have been reported.').'</p>'; ?>
    </div>
<?php }

else { // overview
    $services = Issue::services();
    $overall = Issue::overall();
    list($active, $recent) = Issue::publicIssues();
    if ($active && $overall == 'operational')
        $overall = 'degraded';
    $msg = array(
        'operational' => __('All systems operational'),
        'degraded' => __('Some systems are experiencing issues'),
        'outage' => __('Some systems are down'),
    );
    $health = Issue::dailyHealth(30); ?>
    <?php $tabs(); ?>
    <div class="status-banner state-<?php echo $h($overall); ?>" role="status">
        <span class="status-dot"></span> <?php echo $h($msg[$overall]); ?>
    </div>

    <div class="status-card">
        <h2><?php echo __('System status'); ?></h2>
        <div class="status-bar" role="img" aria-label="<?php echo __('Last 30 days'); ?>">
            <?php foreach ($health as $day => $lvl) echo '<span class="bar lvl-'.$lvl.'" title="'.$h($day.' · '.$sevName[$lvl]).'"></span>'; ?>
        </div>
        <div class="status-bar-legend"><span><?php echo __('30 days ago'); ?></span><span><?php echo __('Today'); ?></span></div>
        <?php if ($services) { ?>
        <ul class="status-services">
            <?php foreach ($services as $s) { ?>
            <li>
                <span class="svc-name"><?php echo $h($s['name']); ?>
                    <?php if ($s['description']) echo '<small>'.$h($s['description']).'</small>'; ?></span>
                <span class="status-badge state-<?php echo $h($s['state']); ?>"><?php echo $h(Issue::stateLabel($s['state'])); ?></span>
            </li>
            <?php } ?>
        </ul>
        <?php } else { ?>
            <p class="status-empty"><?php echo __('No services are listed yet.'); ?></p>
        <?php } ?>
    </div>

    <div class="status-card">
        <h2><?php echo __('Active issues'); ?></h2>
        <?php foreach ($active as $i) $issueRow($i); ?>
        <?php if (!$active) echo '<p class="status-empty">'.__('There are no active issues.').'</p>'; ?>
    </div>

    <div class="status-card">
        <h2><?php echo __('Recent issues'); ?></h2>
        <?php foreach ($recent as $i) $issueRow($i, true); ?>
        <?php if (!$recent) echo '<p class="status-empty">'.__('No issues in the last 14 days.').'</p>'; ?>
        <p><a href="status.php?a=history"><?php echo __('View full history'); ?> &rarr;</a></p>
    </div>

    <div class="status-card"><?php $subscribeForm(0); ?></div>
<?php } ?>
</div>
