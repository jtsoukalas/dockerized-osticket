<?php
if($nav && ($tabs=$nav->getTabs()) && is_array($tabs)){
    // Switch between the Agent Panel and the Admin Panel: a button at the top of the rail, admins only
    global $thisstaff;
    if ($thisstaff && $thisstaff->isAdmin()) {
        $toAdmin = !defined('ADMINPAGE');
        echo sprintf('<li class="nav-switch"><a class="no-pjax" href="%s" title="%s"><i class="%s" aria-hidden="true"></i><span>%s</span></a></li>',
            ROOT_PATH.'scp/'.($toAdmin ? 'admin.php' : 'index.php'),
            Format::htmlchars($toAdmin ? __('Switch to the Admin Panel') : __('Switch to the Agent Panel')),
            $toAdmin ? 'icon-cog' : 'icon-inbox',
            $toAdmin ? __('Admin') : __('Agent'));
    }
    // One clear "New Ticket" button at the top of the sidebar (the old top bar no longer repeats it)
    if ($thisstaff && isset($tabs['tickets']) && !defined('ADMINPAGE') && $thisstaff->hasPerm(Ticket::PERM_CREATE, false)) {
        echo sprintf('<li class="nav-new"><a href="%s" title="%s"><i class="icon-plus" aria-hidden="true"></i><span>%s</span></a></li>',
            ROOT_PATH.'scp/tickets.php?a=open', Format::htmlchars(__('Open a New Ticket')), Format::htmlchars(__('New Ticket')));
    }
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
        echo sprintf('<li class="%s %s" data-tab="%s"><a href="%s" title="%s"><i class="%s" aria-hidden="true"></i><span>%s</span></a></li>',
            isset($tab['active']) ? 'active':'inactive',
            @$tab['class'] ?: '', Format::htmlchars($name),
            $tab['href'], Format::htmlchars($tab['title'] ?? $tab['desc']),
            $tabIcon, $tab['desc']);
        // The tab's sub-menu lives in the rail too: clicking the tab swaps the rail's
        // contents for these entries (see the script below), the back arrow restores it.
        if (($subnav = $nav->getSubMenu($name)) && is_array($subnav)) {
            require_once STAFFINC_DIR.'templates/subnav-icons.php';
            $dn = Format::htmlchars($name);
            echo sprintf('<li class="rail-back" data-for="%s"><a href="#" data-rail-back title="%s"><i aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></i><span>%s</span></a></li>',
                $dn, __('Back to main menu'), Format::htmlchars($tab['desc']));
            foreach ($subnav as $k => $item) {
                if (!is_array($item) || isset($item['droponly'])) continue;
                if ($item['href'][0] != '/')
                    $item['href'] = ROOT_PATH . 'scp/' . $item['href'];
                $cur = (isset($tab['active']) && $nav->getActiveMenu() == $k + 1) ? ' current server' : '';
                // links of the section we are in show under it in the wide sidebar ("New Ticket" has its own button)
                if (isset($tab['active']) && strpos($item['href'], 'a=open') === false) $cur .= ' act';
                echo sprintf('<li class="rail-sub%s" data-for="%s"><a href="%s" title="%s"><i aria-hidden="true">%s</i><span>%s</span></a></li>',
                    $cur, $dn, $item['href'], Format::htmlchars($item['title'] ?? ''), st_sub_icon($item['desc']), $item['desc']);
            }
        }

    }
    // Add custom asset upload link for admins, only on admin panel
    global $thisstaff;
    if (defined('ADMINPAGE') && $thisstaff && $thisstaff->isAdmin()) {
        echo '<li class="inactive"><a href="' . ROOT_PATH . 'scp/admin-upload.php" target="_blank" title="Custom Asset Upload"><i class="icon-upload" aria-hidden="true"></i><span>Assets</span></a></li>';
    }

    // Wide sidebar <-> compact icon rail (the choice is remembered in this browser)
    echo sprintf('<li class="nav-collapse"><button type="button" data-rail-toggle data-l-collapse="%s" data-l-expand="%s"><i class="icon-chevron-left" aria-hidden="true"></i><span>%s</span></button></li>',
        Format::htmlchars(__('Collapse menu')), Format::htmlchars(__('Expand menu')), Format::htmlchars(__('Collapse menu')));

    // Account menu at the bottom of the navigation rail (staff-modern.css)
    global $ost;
    if ($thisstaff && is_object($ost)) {
        $acctName = trim($thisstaff->getName() ?: $thisstaff->getFirstName());
        $acctInitial = Format::htmlchars(mb_strtoupper(mb_substr($acctName, 0, 1)) ?: '?');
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
    <a role="menuitem" class="no-pjax" href="<?php echo ROOT_PATH; ?>scp/logout.php?auth=<?php echo $ost->getLinkToken(); ?>"><i class="icon-signout" aria-hidden="true"></i> <?php echo __('Log Out'); ?></a>
  </div>
</li>
<?php
    }
}
?>
