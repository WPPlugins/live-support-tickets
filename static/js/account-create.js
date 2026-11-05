(function () {
	'use strict';
	const config = window.vwsAccountCreate;
	const search = document.getElementById('vws-contact-search');
	const results = document.getElementById('vws-contact-results');
	const contact = document.getElementById('contactId');
	const name = document.getElementById('name');
	const token = document.getElementById('token');
	const tokenStatus = document.getElementById('vws-token-status');
	const update = document.getElementById('vws-token-update');
	if (!config || !search || !results || !contact || !name || !token || !update) return;
	let timer;
	let sequence = 0;
	let generated = false;
	function markTokenStale() {
		if (generated) tokenStatus.textContent = config.tokenStale;
	}
	name.addEventListener('input', markTokenStale);
	contact.addEventListener('input', markTokenStale);
	async function request(action, fields) {
		const body = new URLSearchParams({ action, nonce: config.nonce, ...fields });
		const response = await fetch(config.url, { method: 'POST', credentials: 'same-origin', body });
		const data = await response.json();
		if (!response.ok || !data.success) throw new Error('request failed');
		return data.data;
	}
	search.addEventListener('input', function () {
		clearTimeout(timer);
		const current = ++sequence;
		const term = search.value.trim();
		results.replaceChildren();
		if (term.length < 2) {
			if (term.length) results.textContent = config.shortTerm;
			return;
		}
		timer = setTimeout(async function () {
			try {
				const rows = await request('vws_account_contact_search', { term });
				if (current !== sequence) return;
				if (!rows.length) { results.textContent = config.noResults; return; }
				const list = document.createElement('ul');
				rows.forEach(function (row) {
					const item = document.createElement('li');
					const button = document.createElement('button');
					button.type = 'button';
					button.className = 'button button-link';
					button.textContent = '#' + row.id + ' — ' + row.name + ' (' + row.contact + ')';
					button.addEventListener('click', function () {
						contact.value = row.id;
						markTokenStale();
						search.value = row.name + ' (' + row.contact + ')';
						++sequence;
						results.replaceChildren();
					});
					item.appendChild(button);
					list.appendChild(item);
				});
				results.replaceChildren(list);
			} catch (error) { if (current === sequence) results.textContent = config.failure; }
		}, 300);
	});
	update.addEventListener('click', async function () {
		const accountName = name.value.trim();
		const contactId = contact.value.trim();
		if (!accountName || !/^[1-9][0-9]{0,9}$/.test(contactId)) {
			tokenStatus.textContent = config.tokenInput;
			return;
		}
		update.disabled = true;
		tokenStatus.textContent = '';
		try {
			const data = await request('vws_account_token', { name: accountName, contact_id: contactId });
			if (name.value.trim() !== accountName || contact.value.trim() !== contactId) {
				tokenStatus.textContent = config.tokenInput;
				return;
			}
			token.value = data.token;
			generated = true;
			tokenStatus.textContent = config.tokenUpdated;
		} catch (error) { tokenStatus.textContent = config.failure; }
		finally { update.disabled = false; }
	});
}());
