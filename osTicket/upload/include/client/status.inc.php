<?php
if (!defined('OSTCLIENTINC')) die('Access Denied');
$h = function($s) { return Format::htmlchars((string) $s); };
$when = function($ts) { return $ts ? Format::datetime($ts) : ''; };
$services = Issue::services();
$overall = Issue::overall();
list($active, $recent) = Issue::publicIssues();
// An open issue with no service marked down still deserves a banner
if ($active && $overall == 'operational')
    $overall = 'degraded';
$msg = array(
    'operational' => __('All systems operational'),
    'degraded' => __('Some systems are experiencing issues'),
    'outage' => __('Some systems are down'),
);
$health = Issue::dailyHealth(30);
$sevName = array(0 => __('No issues'), 1 => __('Informational'), 2 => __('Minor'), 3 => __('Major'), 4 => __('Critical outage'));
$issueRow = function($i, $showResolved=false) use ($h, $when) {
    $u = Issue::latestPublicUpdate($i['id']);
    $sv = Issue::issueServices($i['id']);
    ?>
    <div class="status-issue">
        <div class="status-issue-head">
            <strong><?php echo $h($i['title']); ?></strong>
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
    <?php
};
?>
<div class="status-page">
    <div class="status-banner state-<?php echo $h($overall); ?>" role="status">
        <span class="status-dot"></span> <?php echo $h($msg[$overall]); ?>
    </div>

    <div class="status-card">
        <h2><?php echo __('System status'); ?></h2>
        <div class="status-bar" aria-label="<?php echo __('Last 30 days'); ?>">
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
    </div>
</div>
