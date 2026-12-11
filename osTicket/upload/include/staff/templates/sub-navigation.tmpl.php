<?php
if (!$nav || !($subnav=$nav->getSubMenu()) || !is_array($subnav))
    return;

$activeMenu=$nav->getActiveMenu();
if ($activeMenu>0 && !isset($subnav[$activeMenu-1]))
    $activeMenu=0;

$info = $nav->getSubNavInfo();
?>
<?php $drawer = (@$info['id'] != 'customQ_nav'); // the ticket queue bar keeps its own overflow menu
if ($drawer) { ?>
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

        echo sprintf('<li><a class="%s" href="%s" title="%s" id="%s" %s>%s</a></li>',
                $class, $item['href'], $item['title'], $id, $attr, $item['desc']);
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
