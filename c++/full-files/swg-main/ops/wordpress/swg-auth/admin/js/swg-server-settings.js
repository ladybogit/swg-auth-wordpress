(() => {
    const root = document.querySelector('#swg-cfg');
    if (!root) return;
    const search = root.querySelector('input[type=search]');
    if (!search) return;
    const section = root.querySelector('#cfg-section');
    const filter = root.querySelector('#cfg-filter');
    const total = root.querySelector('#cfg-total');
    const editor = root.querySelector('.cfg-editor');
    const live = new Set(editor ? JSON.parse(editor.dataset.live) : []);
    const rows = [...root.querySelectorAll('tr[data-section], .cfg-editor .form-table tr')];
    for (const row of rows) {
        if ([...row.querySelectorAll('[name]')].some(field => live.has(field.name))) {
            const badge = document.createElement('small');
            badge.textContent = 'Live CFG';
            row.querySelector('th')?.append(badge);
        }
    }
    function update() {
        const query = search.value.trim().toLowerCase();
        let count = 0;
        for (const row of rows) {
            const data = row.dataset;
            const text = row.textContent + ' ' + (row.querySelector('[name]')?.name || '');
            row.hidden = !text.toLowerCase().includes(query) ||
                !!(section?.value && section.value !== data.section) ||
                (filter?.value === 'different' && data.diff !== '1') ||
                (filter?.value === 'conflict' && data.conflict !== '1');
            if (!row.hidden) count++;
        }
        if (total) total.textContent = count + ' of ' + rows.length;
    }
    search.addEventListener('input', update);
    section?.addEventListener('change', update);
    filter?.addEventListener('change', update);
    update();
})();
