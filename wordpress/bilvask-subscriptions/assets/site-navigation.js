// The theme copies desktop anchors into the mobile drawer. Restore their groups
// from the editable desktop hierarchy, reusing links and their existing handlers.
(() => {
  const primary = document.querySelector('.bv-primary-nav');
  const panel = document.querySelector('#mobile-menu-panel nav');
  if (!primary || !panel) return;
  primary.querySelectorAll('.wp-block-navigation-submenu').forEach(item => {
    const parent = item.querySelector(':scope > a');
    const children = item.querySelector(':scope > .wp-block-navigation__submenu-container');
    if (!parent || !children) return;
    const links = [...panel.querySelectorAll(':scope > a')];
    const copiedParent = links.find(link => link.href === parent.href);
    if (!copiedParent) return;
    const group = document.createElement('div');
    group.className = 'bv-mobile-submenu';
    group.setAttribute('role', 'group');
    group.setAttribute('aria-label', parent.textContent.trim());
    children.querySelectorAll('a').forEach(child => {
      const copy = links.find(link => link.href === child.href);
      if (copy && copy !== copiedParent) group.append(copy);
    });
    if (group.childElementCount) copiedParent.after(group);
  });
})();
