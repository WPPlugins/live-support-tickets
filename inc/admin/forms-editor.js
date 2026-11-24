/* global wp */
(() => {
    'use strict';
    const root = document.getElementById('vws-form-settings');
    if (!root) return;
    const { __ } = wp.i18n;
    const visual = root.querySelector('.vws-editor-visual');
    const ini = root.querySelector('.vws-editor-ini');
    const mode = root.querySelector('[name="vws_forms_mode"]');
    const payload = root.querySelector('[name="vws_forms_model"]');
    const toolbar = root.querySelector('.vws-editor-switch');
    const saved = JSON.parse(root.dataset.saved);
    const draft = JSON.parse(root.dataset.draft);
    const fromSaved = (kind) => Object.entries(saved[kind]).map(([name, settings]) => ({ name, settings }));
    const model = {
        fields: Array.isArray(draft?.fields) ? draft.fields : fromSaved('fields'),
        forms: Array.isArray(draft?.forms) ? draft.forms : fromSaved('forms')
    };
    const types = {
        text: __('Text', 'live-support-tickets'),
        textarea: __('Long text', 'live-support-tickets'),
        select: __('Single choice', 'live-support-tickets'),
        multiselect: __('Multiple choices', 'live-support-tickets'),
        toggle: __('Checkbox', 'live-support-tickets')
    };
    const labels = {
        type: __('Type', 'live-support-tickets'),
        options: __('Choices separated by |', 'live-support-tickets'),
        instructions: __('Instructions', 'live-support-tickets'),
        placeholder: __('Placeholder', 'live-support-tickets'),
        required: __('Required', 'live-support-tickets'),
        fields: __('Fields in display order, separated by |', 'live-support-tickets'),
        terms: __('Terms notice', 'live-support-tickets'),
        termsUrl: __('Terms URL', 'live-support-tickets'),
        unconfirmed: __('Unconfirmed contact instructions', 'live-support-tickets'),
        actions: __('Form actions', 'live-support-tickets'),
        done: __('Completion message', 'live-support-tickets'),
        doneUrl: __('Completion URL', 'live-support-tickets'),
        gtag: __('Analytics event after submission', 'live-support-tickets'),
        gtagView: __('Analytics event on form view', 'live-support-tickets')
    };
    const keys = {
        fields: ['type', 'instructions', 'placeholder', 'options', 'required'],
        forms: ['fields', 'instructions', 'terms', 'termsUrl', 'unconfirmed', 'actions', 'done', 'doneUrl', 'gtag', 'gtagView']
    };
    function element(tag, text) {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        return node;
    }
    function button(text, onClick) {
        const node = element('button', text);
        node.type = 'button';
        node.className = 'button';
        node.addEventListener('click', onClick);
        return node;
    }
    function control(container, name, input) {
        const label = element('label', name + ' ');
        label.append(input);
        const row = element('p');
        row.append(label);
        container.append(row);
    }
    function updateChoices(select) {
        select.replaceChildren(new Option(__('Add a field…', 'live-support-tickets'), ''));
        model.fields.filter((field) => field.name.trim()).forEach(({name}) => select.add(new Option(name, name)));
    }
    function setting(container, item, key) {
        const isType = key === 'type';
        const input = element(isType ? 'select' : ['instructions', 'terms', 'done', 'unconfirmed'].includes(key) ? 'textarea' : 'input');
        if (isType) {
            Object.entries(types).forEach(([value, title]) => input.add(new Option(title, value)));
        } else {
            input.className = 'regular-text';
        }
        if (key === 'required') input.type = 'checkbox';
        const value = item.settings[key] ?? (isType ? 'text' : '');
        if (key === 'required') input.checked = ['1', 'yes', 'true'].includes(value);
        else input.value = value;
        input.addEventListener('input', () => {
            item.settings[key] = key === 'required' ? (input.checked ? '1' : '0') : input.value;
        });
        control(container, labels[key] ?? key, input);
        if (key === 'fields') {
            const picker = element('select');
            picker.setAttribute('aria-label', __('Add an existing field', 'live-support-tickets'));
            updateChoices(picker);
            picker.addEventListener('focus', () => updateChoices(picker));
            picker.addEventListener('change', () => {
                const names = input.value.split('|').map((name) => name.trim()).filter(Boolean);
                if (picker.value && !names.includes(picker.value)) names.push(picker.value);
                item.settings.fields = input.value = names.join('|');
                picker.value = '';
            });
            container.append(picker);
        }
    }
    function panel(kind) {
        const panel = element('section');
        const rows = element('div');
        const heading = kind === 'fields' ? __('Fields', 'live-support-tickets') : __('Forms', 'live-support-tickets');
        const unnamed = kind === 'fields' ? __('New field', 'live-support-tickets') : __('New form', 'live-support-tickets');
        function renderRow(item, open = false) {
            const entry = element('details');
            entry.open = open;
            const summary = element('summary', item.name || unnamed);
            entry.append(summary);
            const name = element('input');
            name.className = 'regular-text';
            name.value = item.name;
            name.maxLength = 150;
            name.addEventListener('input', () => {
                item.name = name.value;
                summary.textContent = name.value || unnamed;
            });
            control(entry, __('Name', 'live-support-tickets'), name);
            const main = element('div');
            const extra = element('details');
            extra.append(element('summary', __('Additional settings', 'live-support-tickets')));
            const primary = keys[kind].slice(0, kind === 'fields' ? 5 : 4);
            const all = new Set([...keys[kind], ...Object.keys(item.settings)]);
            all.forEach((key) => setting(primary.includes(key) ? main : extra, item, key));
            entry.append(main);
            if (all.size > primary.length) entry.append(extra);
            entry.append(button(__('Remove entry', 'live-support-tickets'), () => {
                model[kind] = model[kind].filter((value) => value !== item);
                entry.remove();
            }));
            rows.append(entry);
            if (open) name.focus();
        }
        model[kind].forEach((item) => renderRow(item));
        panel.append(element('h4', heading), rows, button(unnamed, () => {
            const item = {name: '', settings: {}};
            model[kind].push(item);
            renderRow(item, true);
        }));
        return panel;
    }
    visual.append(panel('fields'), panel('forms'));
    function setMode(selected) {
        mode.value = selected;
        visual.hidden = selected !== 'visual';
        ini.hidden = selected !== 'ini';
        toolbar.querySelectorAll('button').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.mode === selected));
        });
    }
    toolbar.querySelectorAll('button').forEach((button) => {
        button.addEventListener('click', () => setMode(button.dataset.mode));
    });
    root.closest('form').addEventListener('submit', () => {
        if (mode.value === 'visual') payload.value = JSON.stringify(model);
    });
    toolbar.hidden = false;
    setMode(root.dataset.mode);
})();
