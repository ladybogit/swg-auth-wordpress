(() => {
    const root = document.getElementById('swg-command-reference');
    if (!root) return;
    const get = selector => root.querySelector(selector);
    const search = get('input[type=search]');
    const group = get('#swg-command-group');
    const source = get('#swg-command-source');
    const rows = Array.from(root.querySelectorAll('tbody tr'), row => ({
        row, text: (Array.from(row.querySelectorAll('code'), code => code.textContent).join(' ') +
            ' ' + row.cells[1].textContent).toLowerCase()
    }));
    const size = 30;
    let page = 0;
    function draw() {
        const terms = search.value.toLowerCase().trim().split(/\s+/);
        let count = 0;
        for (const {row, text} of rows) {
            const match = (!group.value || group.value === row.dataset.group)
                && (!source.value || row.dataset.source === 'Both' || row.dataset.source === source.value)
                && terms.every(term => text.includes(term));
            row.hidden = !match || Math.floor(count / size) !== page;
            if (match) count++;
        }
        get('.swg-results strong').textContent = count + ' of ' + rows.length + ' commands';
        get('[data-empty]').hidden = !!count;
        get('table').hidden = !count;
        get('.swg-pager').hidden = count <= size;
        get('[data-page]').textContent = (page + 1) + ' / ' + Math.ceil(count / size);
        get('[data-prev]').disabled = page === 0;
        get('[data-next]').disabled = (page + 1) * size >= count;
        get('[data-feedback]').textContent = '';
    }
    function filter() { page = 0; draw(); }
    search.addEventListener('input', filter);
    group.addEventListener('change', filter);
    source.addEventListener('change', filter);
    get('[data-clear]').onclick = () => {
        search.value = group.value = source.value = '';
        filter();
        search.focus();
    };
    get('[data-prev]').onclick = () => { page--; draw(); };
    get('[data-next]').onclick = () => { page++; draw(); };
    get('tbody').addEventListener('click', async event => {
        const button = event.target.closest('[data-copy]');
        if (!button) return;
        const code = button.previousElementSibling;
        try {
            await navigator.clipboard.writeText(code.textContent);
            get('[data-feedback]').textContent = 'Copied ' + code.querySelector('b').textContent;
        } catch {
            const range = document.createRange();
            range.selectNodeContents(code);
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
            get('[data-feedback]').textContent = 'Syntax selected. Press Ctrl+C or ⌘C to copy.';
        }
    });
    root.querySelectorAll('[data-copy]').forEach(button => { button.hidden = false; });
    get('.swg-filter').hidden = false;
    filter();
})();
