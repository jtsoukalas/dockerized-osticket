<?php
if (!$nav || !($subnav=$nav->getSubMenu()) || !is_array($subnav))
    return;

$activeMenu=$nav->getActiveMenu();
if ($activeMenu>0 && !isset($subnav[$activeMenu-1]))
    $activeMenu=0;

$info = $nav->getSubNavInfo();
?>
<?php // scp/index.php (the page after login and the logo link) simply shows the ticket list too
$onTickets = in_array(basename($_SERVER['SCRIPT_NAME']), array('tickets.php', 'index.php')); ?>
<nav class="<?php echo @$info['class']; ?>" id="<?php echo $info['id']; ?>">
  <ul id="sub_nav"<?php if ($onTickets) echo ' class="has-tools"'; ?>>
<?php if ($onTickets) { ?>
    <li class="sn-crumbs" aria-label="<?php echo Format::htmlchars(__('Breadcrumb')); ?>"><span><?php echo __('Agent panel'); ?></span><i class="sn-sep" aria-hidden="true">&rsaquo;</i><a href="tickets.php"><?php echo __('Tickets'); ?></a><span class="sn-tail"><i class="sn-sep" aria-hidden="true">&rsaquo;</i><b class="sn-current"></b></span></li>
    <li class="sn-search"><form action="tickets.php" method="get" role="search" id="topsearch">
      <input type="hidden" name="a" value="search"><input type="hidden" name="search-type" value="">
      <i class="icon-search" aria-hidden="true"></i>
      <input type="text" name="query" autocomplete="off" value="<?php echo Format::htmlchars($_REQUEST['query'] ?? '', true); ?>"
        placeholder="<?php echo Format::htmlchars(__('Search tickets, users, or content...')); ?>"
        aria-label="<?php echo Format::htmlchars(__('Search')); ?>">
      <a href="#" class="sn-adv" onclick="$.dialog('ajax.php/tickets/search', 201); return false;"><?php echo __('advanced'); ?></a>
    </form></li>
<?php } ?>
<?php
    foreach($subnav as $k=> $item) {
        if (is_callable($item)) {
            if ($item($nav) && !$activeMenu)
                $activeMenu = 'x';
            continue;
        }
        if(isset($item['droponly'])) continue;
        $class=$item['iconclass'];
        if ($activeMenu && $k+1==$activeMenu
                or (!$activeMenu
                    && (strpos(strtoupper($item['href']),strtoupper(basename($_SERVER['SCRIPT_NAME']))) !== false
                        or ($item['urls']
                            && in_array(basename($_SERVER['SCRIPT_NAME']),$item['urls'])
                            )
                        )))
            $class="$class active";
        if (!($id=$item['id']))
            $id="subnav$k";

        //Extra attributes
        $attr = '';
        if (isset($item['attr']))
            foreach ($item['attr'] as $name => $value)
                $attr.=  sprintf("%s='%s' ", $name, $value);

        $desc = $item['desc'];
        if ($onTickets && strpos($item['href'], 'a=open') !== false) {
            $class .= ' create-btn';
            $desc = '<span class="plus" aria-hidden="true">+</span> '.Format::htmlchars(__('Create Ticket'));
        }
        echo sprintf('<li><a class="%s" href="%s" title="%s" id="%s" %s>%s</a></li>',
                $class, $item['href'], $item['title'], $id, $attr, $desc);
    }
?>
  </ul>
</nav>
<?php if ($onTickets) { ?>
<script type="text/javascript">
+function() {
  // breadcrumb ends with the name of the list on screen; search runs without reloading the whole page, like the list's own box did
  function crumb() {
    // the breadcrumb only gains a last part while a ticket is open: in the split pane, or on a ticket's own page
    var num = '', m;
    var $sel = $('table.queue tbody tr.split-sel').first();
    if ($('#split-pane iframe').length && $sel.length) num = $.trim($sel.find('td.c-number').text());
    else if (!$('.views-main').length && (m = /#\d+/.exec($('#content .sticky.bar h2').first().text() || ''))) num = m[0];
    if (num && num.charAt(0) !== '#') num = '#' + num;
    if (!$('.views-main').length) $('#sub_nav li.sn-view').remove();
    $('.sn-current').text(num);
    $('.sn-crumbs').toggleClass('no-cur', !num);
  }
  $(document).off('st:crumb.sn').on('st:crumb.sn', crumb);
  $(crumb);
  $(document).off('pjax:end.sncrumb').on('pjax:end.sncrumb', crumb);
  $('#topsearch').off('submit.sn').on('submit.sn', function() {
    var q = $.trim($(this).find('[name=query]').val());
    var url = 'tickets.php?' + $(this).serialize();
    if (!$.pjax) return true;
    $.pjax({url: url, container: '#pjax-container', timeout: 0});
    return false;
  });
}();
</script>
<?php } ?>
