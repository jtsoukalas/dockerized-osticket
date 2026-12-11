<?php
if($nav && ($tabs=$nav->getTabs()) && is_array($tabs)){
    foreach($tabs as $name =>$tab) {
        if ($tab['href'][0] != '/')
            $tab['href'] = ROOT_PATH . 'scp/' . $tab['href'];
        // Icon for the navigation rail (staff-modern.css); unknown tabs get a dot
        static $tabIcons = array(
            'dashboard' => 'icon-dashboard', 'users' => 'icon-group',
            'tasks' => 'icon-tasks', 'tickets' => 'icon-inbox',
            'kbase' => 'icon-book', 'issues' => 'icon-warning-sign', 'apps' => 'icon-th-large',
            'settings' => 'icon-cog', 'manage' => 'icon-wrench',
            'emails' => 'icon-envelope', 'staff' => 'icon-user',
        );
        $tabIcon = $tabIcons[$name] ?? 'icon-circle';
        echo sprintf('<li class="%s %s"><a href="%s" title="%s"><i class="%s" aria-hidden="true"></i><span>%s</span></a>',
            isset($tab['active']) ? 'active':'inactive',
            @$tab['class'] ?: '',
            $tab['href'], Format::htmlchars($tab['title'] ?? $tab['desc']),
            $tabIcon, $tab['desc']);
        if(!isset($tab['active']) && ($subnav=$nav->getSubMenu($name))){
            echo "<ul>\n";
            foreach($subnav as $k => $item) {
                if (isset($item['id']) && !($id=$item['id']))
                    $id="nav$k";
                if ($item['href'][0] != '/')
                    $item['href'] = ROOT_PATH . 'scp/' . $item['href'];

                echo sprintf(
                    '<li><a class="%s" href="%s" title="%s" id="%s">%s</a></li>',
                    $item['iconclass'],
                    $item['href'], $item['title'] ?? null,
                    $id ?? null, $item['desc']);
            }
            echo "\n</ul>\n";
        }
        echo "\n</li>\n";
    }
    // Add custom asset upload link for admins, only on admin panel
    global $thisstaff;
    if (defined('ADMINPAGE') && $thisstaff && $thisstaff->isAdmin()) {
        echo '<li class="inactive"><a href="' . ROOT_PATH . 'scp/admin-upload.php" target="_blank" title="Custom Asset Upload"><i class="icon-upload" aria-hidden="true"></i><span>Assets</span></a></li>';
    }

    // Account menu at the bottom of the navigation rail (staff-modern.css)
    global $ost;
    if ($thisstaff && is_object($ost)) {
        $acctName = trim($thisstaff->getName() ?: $thisstaff->getFirstName());
        $acctInitial = Format::htmlchars(mb_strtoupper(mb_substr($acctName, 0, 1)) ?: '?');
        $switchAdmin = $thisstaff->isAdmin() && !defined('ADMINPAGE');
        ?>
<li class="nav-user">
  <button type="button" class="nav-user-btn" aria-haspopup="true" aria-expanded="false"
    title="<?php echo Format::htmlchars($acctName); ?>">
    <span class="nav-avatar" aria-hidden="true"><?php echo $acctInitial; ?></span>
    <span><?php echo Format::htmlchars($thisstaff->getFirstName()); ?></span>
  </button>
  <div class="nav-user-menu" role="menu">
    <div class="nav-user-who"><?php echo Format::htmlchars($acctName); ?></div>
    <div class="nav-theme" role="group" aria-label="<?php echo __('Theme'); ?>">
      <button type="button" data-theme-set="light" title="<?php echo __('Light'); ?>" aria-label="<?php echo __('Light'); ?>"><i class="icon-sun" aria-hidden="true"></i></button>
      <button type="button" data-theme-set="dark" title="<?php echo __('Dark'); ?>" aria-label="<?php echo __('Dark'); ?>"><i class="icon-moon" aria-hidden="true"></i></button>
      <button type="button" data-theme-set="system" title="<?php echo __('System'); ?>" aria-label="<?php echo __('System'); ?>"><i class="icon-desktop" aria-hidden="true"></i></button>
    </div>
    <a role="menuitem" href="<?php echo ROOT_PATH; ?>scp/profile.php"><i class="icon-user" aria-hidden="true"></i> <?php echo __('Profile'); ?></a>
<?php if ($switchAdmin) { ?>
    <a role="menuitem" class="no-pjax" href="<?php echo ROOT_PATH; ?>scp/admin.php"><i class="icon-cog" aria-hidden="true"></i> <?php echo __('Admin Panel'); ?></a>
<?php } else { ?>
    <a role="menuitem" class="no-pjax" href="<?php echo ROOT_PATH; ?>scp/index.php"><i class="icon-inbox" aria-hidden="true"></i> <?php echo __('Agent Panel'); ?></a>
<?php } ?>
    <a role="menuitem" class="no-pjax" href="<?php echo ROOT_PATH; ?>scp/logout.php?auth=<?php echo $ost->getLinkToken(); ?>"><i class="icon-signout" aria-hidden="true"></i> <?php echo __('Log Out'); ?></a>
  </div>
</li>
<?php
    }
}
?>
<script type="text/javascript">
(function() {
  if (window.__navUserBound) return;
  window.__navUserBound = true;
  $(document).on('click', '.nav-user-btn', function(e) {
    e.stopPropagation();
    var $li = $(this).closest('.nav-user'), open = !$li.hasClass('open');
    $li.toggleClass('open', open);
    $(this).attr('aria-expanded', open ? 'true' : 'false');
  });
  $(document).on('click', '.nav-theme button', function(e) {
    e.stopPropagation();
    if (window.stSetTheme) stSetTheme($(this).data('theme-set'));
  });
  $(document).on('click keydown', function(e) {
    if (e.type === 'keydown' && e.key !== 'Escape') return;
    $('.nav-user.open').removeClass('open').find('.nav-user-btn').attr('aria-expanded', 'false');
  });
  // On phones the tab row scrolls sideways: bring the current tab into view
  var cur = document.querySelector('#nav > li.active'), row = cur && cur.parentNode;
  if (row && row.scrollWidth > row.clientWidth)
    row.scrollLeft = cur.offsetLeft - (row.clientWidth - cur.offsetWidth) / 2;
})();
</script>
