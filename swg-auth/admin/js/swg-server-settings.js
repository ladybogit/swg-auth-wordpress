(() => {
    const root = document.querySelector('#swg-cfg');
    if (!root) return;
    const galaxy = root.querySelector('.cfg-head select[name=galaxy]');
    if (galaxy) galaxy.addEventListener('change', () => galaxy.form.submit());
    const search = root.querySelector('input[type=search]');
    if (!search) return;
    const section = root.querySelector('#cfg-section');
    const filter = root.querySelector('#cfg-filter');
    const total = root.querySelector('#cfg-total');
    const editor = root.querySelector('.cfg-editor');
    const apply = root.querySelector('.cfg-apply');
    if (apply) {
        const button = apply.querySelector('button[type=submit]');
        const checked = () => [...apply.querySelectorAll('input[name="changes[]"]:checked')];
        function updateSelection() {
            const count = checked().length;
            button.disabled = !count;
            button.textContent = count ? 'Apply selected changes (' + count + ') and restart galaxy'
                : 'Select changes to restart galaxy';
        }
        apply.addEventListener('change', updateSelection);
        apply.addEventListener('submit', event => {
            const summary = checked().map(input => {
                const [key, [before, after]] = JSON.parse(input.value);
                return key + '   ' + before + ' → ' + after;
            });
            if (!summary.length || !window.confirm('Apply these changes and restart ' +
                apply.elements.galaxy.value + ' after a five-minute warning?\n\n' + summary.join('\n'))) {
                event.preventDefault();
            }
        });
        updateSelection();
    }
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
