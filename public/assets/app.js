'use strict';

const $ = s => document.querySelector(s);

let csrf = '',
    settings = { poll_seconds: 15 },
    subscribers = [],
    snapshot = null,
    busy = false,
    timer = null;

function notice(text, error = false) {
    $('#notice').textContent = text;
    $('#notice').classList.toggle('error', error);
}

async function api(route, body) {
    const options = {
        cache: 'no-store',
        credentials: 'same-origin',
        signal: AbortSignal.timeout(300000),
    };

    if (body !== undefined) {
        options.method = 'POST';
        options.headers = {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrf,
        };
        options.body = JSON.stringify(body);
    }

    const response = await fetch('index.php?api=' + encodeURIComponent(route), options);
    const data = await response.json();

    if (!response.ok || data.ok !== true) {
        throw Error(data.error || ('HTTP ' + response.status));
    }

    return data;
}

function button(text, callback, disabled = false) {
    const b = document.createElement('button');
    b.type = 'button';
    b.textContent = text;
    b.disabled = disabled;
    if (callback) b.addEventListener('click', callback);
    return b;
}

function cell(row, text, cls = '') {
    const td = document.createElement('td');
    td.textContent = text;
    td.className = cls;
    row.append(td);
    return td;
}

function date(ts) {
    return Number.isFinite(ts) ? new Date(ts * 1000).toLocaleString('ru-RU') : '—';
}

function duration(p) {
    if (!Number.isFinite(p.firstSeenAt) || !Number.isFinite(p.lastSeenAt)) return '—';
    const s = Math.max(0, p.lastSeenAt - p.firstSeenAt);
    return [Math.floor(s / 3600), Math.floor(s % 3600 / 60), s % 60]
        .map(x => String(x).padStart(2, '0'))
        .join(':');
}

function edit(number = '', name = '', vksp = '', original = '') {
    $('#editor').hidden = false;
    $('#editorTitle').textContent = original ? 'Изменить абонента' : 'Добавить абонента';
    $('#editorError').textContent = '';

    const form = $('#subscriberForm');
    for (const [k, v] of Object.entries({ number, name, vksp, originalNumber: original })) {
        form.elements[k].value = v;
    }

    $('#editor').scrollIntoView({ behavior: 'smooth', block: 'center' });
    form.elements.number.focus();
}

function editPerson(p) {
    edit(p.number, p.name || '', p.vksp || '', p.known ? p.number : '');
}

function renderRooms() {
    const root = $('#rooms');
    root.replaceChildren();
    if (!snapshot) return;

    if (!snapshot.conferences.length) {
        const d = document.createElement('div');
        d.className = 'card empty';
        d.textContent = 'Активных конференций нет.';
        root.append(d);
        return;
    }

    for (const c of snapshot.conferences) {
        const card = document.createElement('article');
        card.className = 'card';

        const title = document.createElement('div');
        title.className = 'roomtitle';

        const label = document.createElement('strong');
        label.textContent = 'Конференция ' + c.number;

        const count = document.createElement('span');
        count.textContent = 'Участников: ' + c.participantsCount;

        title.append(label, count);
        card.append(title);

        const scroll = document.createElement('div');
        scroll.className = 'scroll';

        const table = document.createElement('table');

        const head = document.createElement('thead');
        const hr = document.createElement('tr');
        for (const t of ['Телефон', 'Имя', 'ВКСП', 'Время в созвоне', 'Действия']) {
            const th = document.createElement('th');
            th.textContent = t;
            hr.append(th);
        }
        head.append(hr);
        table.append(head);

        const body = document.createElement('tbody');

        for (const p of c.participants) {
            const tr = document.createElement('tr');
            cell(tr, p.number);
            cell(tr, p.name || '—');
            cell(tr, p.vksp || '—');
            cell(tr, duration(p), 'time');

            const actions = cell(tr, '');
            const wrap = document.createElement('div');
            wrap.className = 'actions';
            wrap.append(
                button(p.known ? 'Изменить' : 'Добавить в базу', () => editPerson(p)),
                button('Микрофон', null, true),
                button('Исключить', null, true)
            );
            actions.append(wrap);
            body.append(tr);
        }

        if (!c.participants.length) {
            const tr = document.createElement('tr');
            const td = cell(tr, 'Нет участников');
            td.colSpan = 5;
            body.append(tr);
        }

        table.append(body);
        scroll.append(table);
        card.append(scroll);
        root.append(card);
    }
}

function renderDirectory() {
    const root = $('#directoryRows');
    root.replaceChildren();
    const q = $('#search').value.toLocaleLowerCase();

    for (const p of subscribers) {
        if (![p.number, p.name, p.vksp].join(' ').toLocaleLowerCase().includes(q)) continue;

        const tr = document.createElement('tr');
        cell(tr, p.number);
        cell(tr, p.name || '—');
        cell(tr, p.vksp || '—');
        cell(tr, '').append(
            button('Изменить', () => edit(p.number, p.name, p.vksp, p.number)),
            button('Удалить из базы', () => deletePerson(p.number))
        );
        root.append(tr);
    }
}

function applySettings(values, fill = false) {
    settings = values;
    document.title = values.title;
    $('#appTitle').textContent = values.title;
    $('#appSubtitle').textContent = values.subtitle;
    $('#testBadge').hidden = !values.test_mode;

    if (fill) {
        for (const [k, v] of Object.entries(values)) {
            const el = $('#settingsForm').elements[k];
            if (!el) continue;
            if (el.type === 'checkbox') el.checked = v;
            else el.value = v;
        }
    }
}

function enrichSnapshot() {
    if (!snapshot) return;
    const map = new Map(subscribers.map(p => [p.number, p]));

    for (const room of snapshot.conferences) {
        for (const p of room.participants) {
            const row = map.get(p.number);
            p.name = row?.name || '';
            p.vksp = row?.vksp || '';
            p.known = !!row;
        }
    }

    renderRooms();
}

async function deletePerson(number) {
    if (!confirm('Удалить номер ' + number + ' из базы? Участник останется в конференции.')) return;

    try {
        await api('subscribers/delete', { number });
        $('#editor').hidden = true;
        await loadDirectory();
        enrichSnapshot();
        notice('Номер удалён из базы. Соединение не изменено.');
    } catch (e) {
        notice(e.message, true);
    }
}

async function loadDirectory() {
    const data = await api('subscribers');
    subscribers = data.subscribers;
    renderDirectory();
}

function plan() {
    clearTimeout(timer);
    timer = setTimeout(refresh, settings.poll_seconds * 1000);
}

async function refresh() {
    if (busy) return;
    busy = true;
    clearTimeout(timer);
    $('#refresh').disabled = true;

    try {
        const d = await api('conferences');
        snapshot = d;
        applySettings(d.settings);
        renderRooms();
        notice(
            (d.mode === 'test' ? 'ТЕСТОВЫЙ РЕЖИМ. ' : '') +
            'Последнее наблюдение: ' + date(d.fetchedAt)
        );
    } catch (e) {
        notice(
            'Ошибка обновления. Показанные данные устарели; время не увеличивается. ' + e.message,
            true
        );
    } finally {
        busy = false;
        $('#refresh').disabled = false;
        plan();
    }
}

document.querySelectorAll('[data-tab]').forEach(b => b.addEventListener('click', () => {
    document.querySelectorAll('.tab').forEach(s => s.hidden = s.id !== b.dataset.tab);
    document.querySelectorAll('[data-tab]').forEach(x => x.classList.toggle('active', x === b));
    if (b.dataset.tab === 'directory') loadDirectory().catch(e => notice(e.message, true));
}));

$('#refresh').addEventListener('click', refresh);
$('#add').addEventListener('click', () => edit());
$('#cancel').addEventListener('click', () => $('#editor').hidden = true);
$('#search').addEventListener('input', renderDirectory);

$('#subscriberForm').addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.currentTarget,
        b = form.querySelector('[type=submit]');
    b.disabled = true;

    try {
        const input = {};
        for (const k of ['number', 'name', 'vksp', 'originalNumber']) input[k] = form.elements[k].value;
        await api('subscribers', input);
        $('#editor').hidden = true;
        await loadDirectory();

        if (snapshot) {
            const map = new Map(subscribers.map(p => [p.number, p]));
            for (const room of snapshot.conferences) {
                for (const p of room.participants) {
                    const row = map.get(p.number);
                    p.name = row?.name || '';
                    p.vksp = row?.vksp || '';
                    p.known = !!row;
                }
            }
            renderRooms();
        }

        notice('Абонент сохранён.');
    } catch (error) {
        $('#editorError').textContent = error.message;
    } finally {
        b.disabled = false;
    }
});

$('#settingsForm').addEventListener('submit', async e => {
    e.preventDefault();
    const f = e.currentTarget,
        b = f.querySelector('[type=submit]');
    b.disabled = true;

    try {
        const values = {};
        for (const k of ['poll_seconds', 'cache_ttl', 'timeout', 'command_timeout']) {
            values[k] = Number(f.elements[k].value);
        }
        values.title = f.elements.title.value;
        values.subtitle = f.elements.subtitle.value;
        values.test_mode = f.elements.test_mode.checked;

        const d = await api('settings', values);
        applySettings(d.settings, true);
        snapshot = null;
        renderRooms();
        $('#editor').hidden = true;
        await loadDirectory();
        await refresh();
    } catch (error) {
        notice(error.message, true);
    } finally {
        b.disabled = false;
    }
});

(async () => {
    try {
        const data = await api('bootstrap');
        csrf = data.csrf;
        applySettings(data.settings, true);
        await loadDirectory();
        await refresh();
    } catch (e) {
        notice('Ошибка запуска: ' + e.message, true);
    }
})();