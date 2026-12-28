/* Keep all links visible without JavaScript. Collapse just the narrow layout. */
(() => {
    const panel = document.querySelector('.app > .sidebar');
    const nav = panel?.querySelector('nav');
    const brand = panel?.querySelector('.brand');
    if (!nav || !brand || document.body.classList.contains('admin-embed')) return;

    const compact = matchMedia('(max-width: 860px)');
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'staff-menu-toggle';
    button.setAttribute('aria-controls', nav.id);
    brand.append(button);
    function setExpanded(open) {
        button.setAttribute('aria-expanded', String(open));
        button.textContent = open ? 'Close' : 'Menu';
        panel.classList.toggle('nav-collapsed', compact.matches && !open);
    }
    setExpanded(false);
    compact.addEventListener('change', () => setExpanded(false));
    button.addEventListener('click', () => setExpanded(panel.classList.contains('nav-collapsed')));
    nav.addEventListener('click', event => {
        if (compact.matches && event.target.closest('a')) {
            setExpanded(false);
            button.focus({preventScroll:true});
        }
    });
    panel.addEventListener('keydown', event => {
        if (compact.matches && event.key === 'Escape') {
            setExpanded(false);
            button.focus();
        }
    });
})();
