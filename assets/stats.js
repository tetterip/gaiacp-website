/* gaiacp.digital/stats: the public totals of GaiaCP's usage statistics, from /stats/summary.php (stats/lib.php).
   Texts come from data- attributes on the section, so the English and Greek pages share this script. */
(() => {
    const section = document.querySelector('[data-stats]');
    if (!section) return;

    const lang = document.documentElement.lang || 'en';
    const text = (name, values = {}) => Object.entries(values)
        .reduce((out, [key, value]) => out.replace(':' + key, value), section.dataset[name] || '');
    const status = section.querySelector('[data-status]');
    const number = new Intl.NumberFormat(lang);
    const names = (type) => { try { return new Intl.DisplayNames([lang], { type }); } catch { return null; } };
    const regions = names('region');
    const languages = names('language');

    const label = (list, name) => {
        if (name === 'Other') return text('other');
        if (list === 'countries') return name === '-' ? '–' : (regions?.of(name) || name);
        if (list === 'languages') { try { return languages?.of(name.replace('_', '-')) || name; } catch { return name; } }
        return name;
    };

    const render = (summary) => {
        const active = summary.active || 0;
        section.querySelector('[data-total="active"]').textContent = number.format(active);
        section.querySelector('[data-total="new"]').textContent = number.format(summary.new || 0);

        const updated = new Date(summary.updated);
        status.textContent = text('updated', {
            date: isNaN(updated) ? summary.updated : updated.toLocaleDateString(lang, { day: 'numeric', month: 'long', year: 'numeric' }),
            days: summary.active_days,
        });

        section.querySelectorAll('[data-list]').forEach((list) => {
            const name = list.dataset.list;
            const rows = (summary[name] || []).filter((row) => row.count > 0 || ['clients', 'services', 'servers'].includes(name));
            list.replaceChildren();

            if (!active || !rows.length) {
                const empty = document.createElement('li');
                empty.className = 'bars-empty';
                empty.textContent = text('none');
                list.append(empty);
                return;
            }

            rows.forEach((row) => {
                const item = document.createElement('li');
                const share = Math.round((row.count / active) * 100);
                const title = document.createElement('span');
                title.className = 'bar-name';
                title.textContent = label(name, row.name);
                const value = document.createElement('span');
                value.className = 'bar-value';
                value.textContent = number.format(row.count);
                value.title = text(row.count === 1 ? 'installsOne' : 'installsMany', { n: number.format(row.count) });
                const bar = document.createElement('span');
                bar.className = 'bar';
                bar.style.setProperty('--share', share + '%');
                item.append(title, value, bar);
                list.append(item);
            });
        });
    };

    fetch('/stats/summary.php', { headers: { Accept: 'application/json' } })
        .then((response) => (response.ok ? response.json() : Promise.reject(response.status)))
        .then(render)
        .catch(() => { status.textContent = text('error'); });
})();
