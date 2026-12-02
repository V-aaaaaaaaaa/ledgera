/* LEDGERA Experience V2 — shortcut for the existing catalog search. */
(() => {
    const search = document.querySelector('.cat-workspace .cat-search input[type="search"]');
    if (!search) return;
    document.addEventListener('keydown', event => {
        if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey || event.repeat) return;
        if (document.querySelector('dialog[open], .op-shell.mobile-open, #modalReporte:not([hidden])')) return;
        const target = event.target;
        if (target instanceof Element && (target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])') || target.isContentEditable)) return;
        event.preventDefault();
        search.focus();
        search.select();
    });
})();
