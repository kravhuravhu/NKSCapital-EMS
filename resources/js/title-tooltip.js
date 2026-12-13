const selector = '[title]';
let active = null;
let popup = null;
let previousDescribedBy = null;

function prepare(element) {
    if (!(element instanceof HTMLElement)) return;
    const text = element.getAttribute('title');
    if (!text?.trim()) return;
    element.dataset.nksTooltip = text.trim();
    element.removeAttribute('title');
    if (!element.hasAttribute('aria-description')) element.setAttribute('aria-description', text.trim());
}

function scan(root = document) {
    if (root instanceof HTMLElement && root.matches(selector)) prepare(root);
    root.querySelectorAll?.(selector).forEach(prepare);
}

function hide() {
    if (!active) return;
    if (previousDescribedBy) active.setAttribute('aria-describedby', previousDescribedBy);
    else active.removeAttribute('aria-describedby');
    active = null;
    previousDescribedBy = null;
    popup?.classList.remove('is-visible');
}

function show(element) {
    const text = element?.dataset?.nksTooltip;
    if (!text) return;
    if (!popup) {
        popup = document.createElement('div');
        popup.id = 'nks-tooltip-popup';
        popup.className = 'nks-tooltip-popup';
        popup.setAttribute('role', 'tooltip');
        document.body.appendChild(popup);
    }
    if (active && active !== element) hide();
    active = element;
    previousDescribedBy = element.getAttribute('aria-describedby');
    element.setAttribute('aria-describedby', [previousDescribedBy, popup.id].filter(Boolean).join(' '));
    popup.textContent = text;
    popup.classList.add('is-visible');

    const target = element.getBoundingClientRect();
    const box = popup.getBoundingClientRect();
    const left = Math.max(8, Math.min(target.left + target.width / 2 - box.width / 2, innerWidth - box.width - 8));
    const top = target.top >= box.height + 16 ? target.top - box.height - 8 : Math.min(innerHeight - box.height - 8, target.bottom + 8);
    popup.style.left = `${left}px`;
    popup.style.top = `${Math.max(8, top)}px`;
}

scan();
new MutationObserver((mutations) => {
    mutations.forEach((mutation) => {
        if (mutation.type === 'attributes') prepare(mutation.target);
        mutation.addedNodes.forEach((node) => { if (node instanceof HTMLElement) scan(node); });
    });
}).observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['title'] });

document.addEventListener('pointerover', (event) => {
    const element = event.target.closest?.('[data-nks-tooltip]');
    if (element && !element.contains(event.relatedTarget)) show(element);
});
document.addEventListener('pointerout', (event) => {
    if (active && !active.contains(event.relatedTarget)) hide();
});
document.addEventListener('focusin', (event) => {
    const element = event.target.closest?.('[data-nks-tooltip]');
    if (element) show(element);
});
document.addEventListener('focusout', (event) => {
    if (active && !active.contains(event.relatedTarget)) hide();
});
window.addEventListener('resize', hide);
window.addEventListener('scroll', hide, true);
