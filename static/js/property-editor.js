(function () {
	'use strict';

	// Keep each top-level value as source text, including unknown values and large numbers.
	function parseObject(source) {
		if (!source.trim()) source = '{}';
		const decoded = JSON.parse(source);
		if (!decoded || Array.isArray(decoded) || typeof decoded !== 'object') throw new Error('object required');
		let i = 0;
		const skip = () => { while (/\s/.test(source[i] || '') && i < source.length) i++; };
		const stringEnd = () => {
			i++;
			while (i < source.length) {
				if (source[i] === '\\') { i += 2; continue; }
				if (source[i++] === '"') return;
			}
			throw new Error('unterminated string');
		};
		skip();
		if (source[i++] !== '{') throw new Error('object required');
		const entries = [];
		const keys = new Set();
		for (;;) {
			skip();
			if (source[i] === '}') break;
			const start = i;
			if (source[i] !== '"') throw new Error('invalid key');
			stringEnd();
			const key = JSON.parse(source.slice(start, i));
			if (keys.has(key)) throw new Error('duplicate key');
			keys.add(key);
			skip();
			if (source[i++] !== ':') throw new Error('invalid separator');
			skip();
			const valueStart = i;
			let depth = 0;
			while (i < source.length) {
				const c = source[i];
				if (c === '"') { stringEnd(); continue; }
				if (c === '{' || c === '[') depth++;
				if (c === '}' || c === ']') { if (depth === 0) break; depth--; }
				if (c === ',' && depth === 0) break;
				i++;
			}
			entries.push({ key, raw: source.slice(valueStart, i).trim() });
			if (source[i] === ',') { i++; continue; }
			if (source[i] === '}') break;
			throw new Error('invalid object');
		}
		return entries;
	}

	document.querySelectorAll('.vws-property-editor').forEach(function (root, rootIndex) {
		const config = JSON.parse(root.dataset.config);
		const details = root.querySelector('.vws-properties-details');
		const rawArea = root.querySelector('.vws-properties-raw');
		const textarea = rawArea.querySelector('textarea');
		const fields = root.querySelector('.vws-properties-fields');
		const status = root.querySelector('.vws-properties-status');
		const review = root.querySelector('.vws-properties-review');
		const baselineRaw = textarea.value;
		let baseline;
		try { baseline = parseObject(baselineRaw); } catch (error) { baseline = null; }
		const form = root.closest('form');
		if (form) form.classList.add('vws-properties-form');
		let entries = [];
		let invalid = false;
		const submit = config.bulk && form.querySelector('[data-vws-bulk-submit]');
		details.hidden = false;
		function write() {
			textarea.value = '{' + entries.map(e => JSON.stringify(e.key) + ':' + e.raw).join(',') + '}';
			const list = review.querySelector('ul');
			list.replaceChildren();
			if (baseline) {
				const keys = new Set(baseline.map(e => e.key).concat(entries.map(e => e.key)));
				keys.forEach(function (key) {
					const before = baseline.find(e => e.key === key);
					const after = entries.find(e => e.key === key);
					if ((before && before.raw) === (after && after.raw)) return;
					const item = document.createElement('li');
					item.textContent = key + ': ' + (before ? before.raw : config.removed) + ' → ' + (after ? after.raw : config.removed);
					list.appendChild(item);
				});
			}
			review.hidden = !list.childElementCount;
			if (submit) submit.disabled = invalid || !entries.length;
		}
		function apply(key, type, input) {
			const value = input.value;
			let replacement = null;
			try {
				if (type === 'download') replacement = config.bulk ? (value || null) : (input.checked ? '1' : '0');
				else if (value !== '') {
					if (type === 'number') {
						if (!/^-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?$/.test(value)) throw new Error('number');
						replacement = value;
					} else if (type === 'boolean') {
						if (value !== 'true' && value !== 'false') throw new Error('boolean');
						replacement = value;
					} else if (type === 'json') {
						JSON.parse(value);
						replacement = value;
					} else replacement = JSON.stringify(value);
				}
				input.setCustomValidity('');
			} catch (error) { input.setCustomValidity(config.invalidValue); }
			invalid = Array.from(fields.querySelectorAll('input, select')).some(el => !el.checkValidity());
			status.textContent = invalid ? config.invalidValue : '';
			if (submit) submit.disabled = invalid || !entries.length;
			if (input.validationMessage) return;
			if (key === 'frameRate') entries = entries.filter(e => e.key !== 'framerate');
			const index = entries.findIndex(e => e.key === key);
			if (replacement === null) { if (index >= 0) entries.splice(index, 1); }
			else if (index >= 0) entries[index].raw = replacement;
			else entries.push({ key, raw: replacement });
			write();
		}
		function renderFields() {
			if (!details.open) {
				if (invalid) { details.open = true; return; }
				rawArea.hidden = config.bulk;
				return;
			}
			try { entries = parseObject(textarea.value); }
			catch (error) { status.textContent = config.invalid; details.open = false; rawArea.hidden = false; return; }
			status.textContent = '';
			fields.replaceChildren();
			let fieldIndex = 0;
			function renderField(key, target) {
				const checkbox = config.downloadCheckboxes && config.downloadKeys.includes(key);
				const type = checkbox ? 'download' : config.fields[key];
				const row = document.createElement('div');
				row.className = 'vws-properties-field';
				row.dataset.propertyKey = key;
				const label = document.createElement('label');
				label.textContent = config.downloadNames?.[key] || config.fieldLabels?.[key] || key;
				const choices = config.fieldChoices?.[key];
				const radios = config.bulk && (checkbox || type === 'boolean') && !choices;
				const input = document.createElement(!radios && (type === 'boolean' || choices) ? 'select' : 'input');
				input.id = 'vws-property-' + rootIndex + '-' + fieldIndex++;
				label.htmlFor = input.id;
				let current = entries.find(e => e.key === key);
				if (key === 'frameRate') {
					const candidates = entries.filter(e => e.key === 'frameRate' || e.key === 'framerate');
					const limits = candidates.filter(e => ['number', 'string'].includes(typeof JSON.parse(e.raw)) && Number.isFinite(Number(JSON.parse(e.raw))) && Number(JSON.parse(e.raw)) > 0);
					current = limits.length ? limits.reduce((a,b) => Number(JSON.parse(a.raw)) <= Number(JSON.parse(b.raw)) ? a : b) : current || candidates[0];
				}
				if (radios) {
					input.type = 'radio';
				} else if (choices) {
					input.append(new Option(config.notSet, ''));
					for (const [value, label] of Object.entries(choices)) {
						input.append(new Option(label, value));
					}
					const stored = current ? JSON.parse(current.raw) : '';
					input.value = Object.hasOwn(choices, stored) ? stored : '';
				} else if (checkbox) {
					input.type = 'checkbox';
					const parsed = current ? JSON.parse(current.raw) : null;
					input.checked = parsed === true || (typeof parsed === 'number' && Number.isFinite(parsed) && Number.isInteger(parsed) && parsed > 0) || (typeof parsed === 'string' && /^\d+$/.test(parsed) && Number(parsed) > 0);
				} else if (type === 'boolean') {
					[['', config.notSet], ['true', config.yes], ['false', config.no]].forEach(function ([v, t]) {
						const option = document.createElement('option'); option.value = v; option.textContent = t; input.appendChild(option);
					});
					if (current && current.raw !== 'true' && current.raw !== 'false') {
						const option = document.createElement('option'); option.value = 'existing'; option.textContent = current.raw; input.appendChild(option); input.value = 'existing';
					} else input.value = current ? current.raw : '';
				} else {
					input.type = 'text'; input.className = 'regular-text';
					if (type === 'number') input.inputMode = 'decimal';
					if (current) {
						const parsed = JSON.parse(current.raw);
						input.value = type === 'text' && typeof parsed === 'string' ? parsed : current.raw;
					}
				}
				if (config.bulk) {
					const keepLabel = document.createElement('label');
					const keep = document.createElement('input');
					keep.type = 'checkbox';
					keep.checked = !current;
					keepLabel.append(keep, ' ' + config.keep);
					keepLabel.className = 'vws-properties-keep';
					const edit = (control) => {
						keep.checked = control.value === '';
						apply(key, type, control);
					};
					const controls = [];
					if (radios) {
						const group = document.createElement('fieldset');
						const legend = document.createElement('legend');
						legend.textContent = label.textContent;
						group.append(legend);
						(checkbox ? ['1', '0'] : ['true', 'false']).forEach((value, index) => {
							const radio = index === 0 ? input : document.createElement('input');
							radio.type = 'radio';
							radio.name = input.id;
							radio.value = value;
							radio.checked = !!current && current.raw === value;
							const option = document.createElement('label');
							option.append(radio, ' ' + (index === 0 ? config.enabled : config.disabled));
							group.append(option);
							controls.push(radio);
							radio.addEventListener('change', () => edit(radio));
						});
						row.append(group);
					} else {
						controls.push(input);
						row.append(label, input);
						input.addEventListener('input', () => edit(input));
						input.addEventListener('change', () => edit(input));
					}
					keep.addEventListener('change', () => {
						if (!keep.checked) return;
						controls.forEach(control => {
							if (radios) control.checked = false;
							else control.value = '';
							control.setCustomValidity('');
						});
						entries = entries.filter(entry => entry.key !== key);
						invalid = Array.from(fields.querySelectorAll('input, select')).some(el => !el.checkValidity());
						status.textContent = invalid ? config.invalidValue : '';
						write();
					});
					row.append(keepLabel);
				} else if (checkbox) {
					label.prepend(input);
					row.appendChild(label);
				} else {
					row.appendChild(label);
					row.appendChild(input);
				}
				if (!config.bulk) {
					input.addEventListener('input', () => apply(key, type, input));
					input.addEventListener('change', () => apply(key, type, input));
				}
				const hint = document.createElement('p');
				hint.className = 'description';
				const helpKey = key.replace(/_/g, '-');
				hint.textContent = config.fieldHelp && (config.fieldHelp[key] || config.fieldHelp[helpKey]) ? (config.fieldHelp[key] || config.fieldHelp[helpKey]) : config.typeHelp[type] || '';
				if (config.downloadKeys.includes(key)) {
					const identifier = document.createElement('code');
					identifier.textContent = key;
					hint.replaceChildren(identifier);
				}
				row.appendChild(hint);
				target.appendChild(row);
			}
			const groups = Object.entries(config.groups || {});
			if (groups.length) {
				groups.forEach(function ([name, group]) {
					const section = document.createElement('details');
					section.className = 'vws-properties-group';
					section.dataset.propertyGroup = name;
					const summary = document.createElement('summary');
					summary.textContent = group.label;
					const help = document.createElement('p');
					help.className = 'description';
					help.textContent = group.help;
					const container = document.createElement('div');
					container.className = 'vws-properties-group-fields';
					group.keys.forEach(key => renderField(key, container));
					section.append(summary, help, container);
					section.addEventListener('toggle', function () {
						if (!section.open && Array.from(container.querySelectorAll('input, select')).some(el => !el.checkValidity())) section.open = true;
					});
					fields.appendChild(section);
				});
			} else Object.keys(config.fields).forEach(key => renderField(key, fields));
			rawArea.hidden = true;
		}
		details.addEventListener('toggle', renderFields);
		if (config.bulk) renderFields();
		if (form) form.addEventListener('submit', function (event) {
			if (invalid) { event.preventDefault(); details.open = true; status.textContent = config.invalidValue; }
		});
	});
}());
