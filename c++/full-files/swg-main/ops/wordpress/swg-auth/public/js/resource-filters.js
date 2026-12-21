(() => {
    document.querySelectorAll('.swg-crate form').forEach(form => {
        form.addEventListener('dblclick', event => {
            const choice = event.target.closest('.crate-option');
            if (!choice) return;
            choice.querySelector('input').checked = true;
            form.requestSubmit();
        });
    });
    const names = {
        OQ: 'Overall Quality', CD: 'Conductivity', CR: 'Cold Resistance',
        DR: 'Decay Resistance', HR: 'Heat Resistance', MA: 'Malleability',
        SR: 'Shock Resistance', UT: 'Unit Toughness', ER: 'Entangle Resistance',
        PE: 'Potential Energy', PF: 'Potential Flavor'
    };
    document.querySelectorAll('.swg-stat-sort').forEach(panel => {
        const table = panel.nextElementSibling;
        if (!table || !table.matches('table.crate-list')) return;
        const available = new Set();
        const rows = Array.from(table.rows, row => {
            const stats = new Map();
            row.querySelectorAll('[data-stat]').forEach(cell => {
                available.add(cell.dataset.stat);
                stats.set(cell.dataset.stat, Number(cell.dataset.value));
            });
            return { row, stats };
        });
        if (!available.size) return;

        const stat = panel.querySelector('[data-stat-key]');
        const order = panel.querySelector('[data-order]');
        for (const [code, name] of Object.entries(names)) {
            if (available.has(code)) stat.add(new Option(name + ' (' + code + ')', code));
        }
        if (!stat.length) return;

        function sortRows() {
            const direction = order.value === 'high' ? -1 : 1;
            const sorted = rows.slice().sort((a, b) => {
                const x = a.stats.get(stat.value);
                const y = b.stats.get(stat.value);
                if (x === undefined) return y === undefined ? 0 : 1;
                if (y === undefined) return -1;
                return direction * (x - y);
            });
            const fragment = document.createDocumentFragment();
            for (const {row} of sorted) fragment.append(row);
            table.tBodies[0].append(fragment);
        }

        panel.addEventListener('change', sortRows);
        panel.hidden = false;
        sortRows();
    });
})();
