(() => {
    function enhance(root) {
        for (const input of root.querySelectorAll('input[type=password]:not([data-eye])')) {
            input.dataset.eye = '1';
            const wrap = document.createElement('span');
            wrap.className = 'password-control';
            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.setAttribute('aria-label', 'Tampilkan password');
            toggle.setAttribute('aria-pressed', 'false');
            toggle.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-slash" d="m3 3 18 18"/></svg>';
            toggle.onclick = () => {
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                toggle.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
                toggle.setAttribute('aria-pressed', String(show));
            };
            input.before(wrap);
            wrap.append(input, toggle);
        }
    }
    enhance(document);
    new MutationObserver(records => {
        for (const record of records) for (const node of record.addedNodes) {
            if (node.nodeType === 1 && node.querySelector('input[type=password]:not([data-eye])')) enhance(node);
        }
    }).observe(document.body, {subtree:true, childList:true});
})();
