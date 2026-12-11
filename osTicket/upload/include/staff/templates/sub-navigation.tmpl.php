<?php
if (!$nav || !($subnav=$nav->getSubMenu()) || !is_array($subnav))
    return;

$activeMenu=$nav->getActiveMenu();
if ($activeMenu>0 && !isset($subnav[$activeMenu-1]))
    $activeMenu=0;

$info = $nav->getSubNavInfo();
$drawer = (@$info['id'] != 'customQ_nav'); // the ticket queue bar keeps its own overflow menu

// Line icon for a menu entry, picked from its label (falls back to a plain dot)
$subIcon = function($label) {
    static $map = array(
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'profile' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
        'user' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 3-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14c2.2.6 3.5 2.4 3.5 5"/>',
        'agent' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 3-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14c2.2.6 3.5 2.4 3.5 5"/>',
        'director' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 3-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14c2.2.6 3.5 2.4 3.5 5"/>',
        'team' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 3-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14c2.2.6 3.5 2.4 3.5 5"/>',
        'system' => '<circle cx="12" cy="12" r="3"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M5.3 18.7l2.1-2.1M16.6 7.4l2.1-2.1"/>',
        'setting' => '<circle cx="12" cy="12" r="3"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M5.3 18.7l2.1-2.1M16.6 7.4l2.1-2.1"/>',
        'company' => '<path d="M4 21V5l8-2v18M12 9h8v12M4 21h16M8 8h1M8 12h1M8 16h1M16 13h1M16 17h1"/>',
        'organi' => '<path d="M4 21V5l8-2v18M12 9h8v12M4 21h16M8 8h1M8 12h1M8 16h1M16 13h1M16 17h1"/>',
        'department' => '<path d="M4 21V5l8-2v18M12 9h8v12M4 21h16M8 8h1M8 12h1M8 16h1M16 13h1M16 17h1"/>',
        'ticket' => '<path d="M3 8a2 2 0 002-2h14a2 2 0 002 2v2a2 2 0 000 4v2a2 2 0 00-2 2H5a2 2 0 00-2-2v-2a2 2 0 000-4z"/><path d="M13 6v12" stroke-dasharray="2 2.5"/>',
        'queue' => '<path d="M4 6h16M4 12h16M4 18h10"/>',
        'task' => '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M3.5 6l1.2 1.2L6.8 5M3.5 12l1.2 1.2L6.8 11M3.5 18l1.2 1.2L6.8 17"/>',
        'knowledge' => '<path d="M4 4.5A2.5 2.5 0 016.5 2H20v17H6.5A2.5 2.5 0 004 21.5z"/><path d="M4 21.5V4.5M8 7h8"/>',
        'faq' => '<path d="M4 4.5A2.5 2.5 0 016.5 2H20v17H6.5A2.5 2.5 0 004 21.5z"/><path d="M4 21.5V4.5M8 7h8"/>',
        'categor' => '<path d="M4 4.5A2.5 2.5 0 016.5 2H20v17H6.5A2.5 2.5 0 004 21.5z"/><path d="M4 21.5V4.5M8 7h8"/>',
        'webhook' => '<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>',
        'email' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'template' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'log' => '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 13h7M9 17h7"/>',
        'api' => '<path d="M8 8l-4 4 4 4M16 8l4 4-4 4M13.5 5l-3 14"/>',
        'plugin' => '<path d="M9 3v4M15 3v4M7 7h10v5a5 5 0 01-10 0zM12 17v4"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 114 2c-.8.6-1.5 1-1.5 2M12 17v.1"/>',
        'filter' => '<path d="M4 5h16l-6 8v6l-4-2v-4z"/>',
        'sla' => '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l3 2M9 2h6"/>',
        'schedule' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'custom' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'form' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
    );
    $l = mb_strtolower($label);
    foreach ($map as $k => $svg)
        if (strpos($l, $k) !== false)
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$svg.'</svg>';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="3"/></svg>';
};
?>
<?php if ($drawer) { ?>
<div class="subnav-bar">
  <button type="button" class="subnav-open" aria-haspopup="dialog" aria-expanded="false" aria-controls="subnav-drawer">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
    <span class="subnav-label"><?php echo __('Menu'); ?></span>
  </button>
</div>
<div class="subnav-backdrop" hidden></div>
<?php } ?>
<nav class="<?php echo trim(@$info['class'].($drawer ? ' subnav-drawer' : '')); ?>" id="<?php echo $drawer ? 'subnav-drawer' : $info['id']; ?>"<?php if ($drawer) echo ' aria-label="'.__('Sections').'" role="dialog" aria-modal="true" aria-hidden="true"'; ?>>
<?php if ($drawer) { ?>
  <div class="subnav-head">
    <button type="button" class="subnav-close" aria-label="<?php echo __('Back to main menu'); ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
    <strong class="subnav-title"><?php echo __('Menu'); ?></strong></div>
<?php } ?>
  <ul id="sub_nav">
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

        echo sprintf('<li><a class="%s" href="%s" title="%s" id="%s" %s>%s%s</a></li>',
                $class, $item['href'], $item['title'], $id, $attr,
                $drawer ? '<span class="subnav-ico">'.$subIcon($item['desc']).'</span>' : '',
                $item['desc']);
    }
?>
  </ul>
</nav>
<?php if ($drawer) { ?>
<script type="text/javascript">
(function () {
  if (window.__subnavBound) return;
  window.__subnavBound = true;
  var last = null;
  function els() { return { nav: document.getElementById('subnav-drawer'), bd: document.querySelector('.subnav-backdrop'), btn: document.querySelector('.subnav-open') }; }
  function setOpen(open) {
    var e = els(); if (!e.nav) return;
    e.nav.classList.toggle('open', open);
    e.nav.setAttribute('aria-hidden', open ? 'false' : 'true');
    if (e.bd) e.bd.hidden = !open;
    if (e.btn) e.btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) { last = document.activeElement; var f = e.nav.querySelector('a.active, li.active > a, a'); if (f) f.focus(); }
    else if (last && document.contains(last)) { last.focus(); }
  }
  document.addEventListener('click', function (ev) {
    if (ev.target.closest('.subnav-open')) setOpen(true);
    else if (ev.target.closest('.subnav-close') || ev.target.classList.contains('subnav-backdrop')) setOpen(false);
    else if (ev.target.closest('#subnav-drawer a')) setOpen(false);
  });
  document.addEventListener('keydown', function (ev) {
    var e = els();
    if (ev.key === 'Escape' && e.nav && e.nav.classList.contains('open')) setOpen(false);
    // keep Tab inside the open panel
    if (ev.key === 'Tab' && e.nav && e.nav.classList.contains('open')) {
      var f = [].slice.call(e.nav.querySelectorAll('a, button')), i = f.indexOf(document.activeElement);
      if (ev.shiftKey && i <= 0) { ev.preventDefault(); f[f.length - 1].focus(); }
      else if (!ev.shiftKey && i === f.length - 1) { ev.preventDefault(); f[0].focus(); }
    }
  });
  function title() { var a = document.querySelector('#nav > li.active > a span'), t = document.querySelector('.subnav-title'); if (a && t) t.textContent = a.textContent; }
  title();
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest('#nav > li.active > a');
    if (a && els().nav) { ev.preventDefault(); ev.stopPropagation(); setOpen(true); }
  }, true);
  function label() { var a = document.querySelector('#subnav-drawer a.active'), l = document.querySelector('.subnav-label'); if (a && l) l.textContent = a.textContent; }
  label();
  document.addEventListener('pjax:end', label);
})();
</script>
<?php } ?>
