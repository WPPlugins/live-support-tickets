import React, { useState } from 'react';

export function ConversationTools({ messages, attention, txt, jump, change, preferencesURL }) {
  const [panel, setPanel] = useState('');
  const [query, setQuery] = useState('');
  const term = query.trim().toLocaleLowerCase();
  const entries = messages.filter(message => Number(message?.ID) > 0 && !message.notification && !message.modeText);
  const matches = panel === 'search' && term
    ? entries.filter(message => String(message.text || '').toLocaleLowerCase().includes(term)).slice(0, 100)
    : [];
  const attachments = panel === 'files' ? entries.flatMap(message => {
    const files = (message.files || []).map(file => file.file_name || txt('Attachment'));
    if (message.privateRecording || message.video || message.audio || message.picture) files.unshift(message.privateRecording?.file_name || txt('Media'));
    return files.length ? [{ id: message.ID, names: files }] : [];
  }) : [];
  const snoozed = Number(attention?.snoozedUntil) * 1000 > Date.now();

  return (
    <section className="vwsConversationTools" aria-label={txt('Conversation tools')}>
      <button type="button" className="ui mini basic button" aria-expanded={panel === 'search'} onClick={() => setPanel(panel === 'search' ? '' : 'search')}>{txt('Find in conversation')}</button>
      <button type="button" className="ui mini basic button" aria-expanded={panel === 'files'} onClick={() => setPanel(panel === 'files' ? '' : 'files')}>{txt('Attachments')}</button>
      {attention && <>
        <button type="button" className="ui mini basic button" disabled={attention.marked} onClick={() => change('unread')}>{txt(attention.marked ? 'Marked unread' : 'Mark unread')}</button>
        <button type="button" className="ui mini basic button" aria-pressed={attention.pinned} onClick={() => change(attention.pinned ? 'unpin' : 'pin')}>{txt(attention.pinned ? 'Unpin' : 'Pin')}</button>
        <button type="button" className="ui mini basic button" aria-pressed={snoozed} onClick={() => change(snoozed ? 'unsnooze' : 'snooze')}>{txt(snoozed ? 'Unsnooze' : 'Snooze for one hour')}</button>
      </>}
      {preferencesURL && <a className="ui mini basic button" href={preferencesURL}>{txt('Notification preferences')}</a>}
      {panel === 'search' && <div className="vwsToolsPanel">
        <label>{txt('Search messages')} <input type="search" value={query} onChange={event => setQuery(event.target.value)} /></label>
        {term && !matches.length && <p role="status">{txt('No matching messages.')}</p>}
        <ul>{matches.map(message => <li key={message.ID}><button type="button" className="ui mini basic button" onClick={() => jump(message.ID)}>{String(message.text).slice(0, 140)}</button></li>)}</ul>
      </div>}
      {panel === 'files' && <div className="vwsToolsPanel">
        {!attachments.length && <p role="status">{txt('No attachments in this conversation.')}</p>}
        <ul>{attachments.map(item => <li key={item.id}><button type="button" className="ui mini basic button" onClick={() => jump(item.id)}>{item.names.join(', ')}</button></li>)}</ul>
      </div>}
    </section>
  );
}

export function ReplyDelivery({ delivery, choice, update }) {
  return <fieldset className="vwsReplyDelivery">
    <legend>{delivery.title}</legend>
    <ul>{delivery.rows.map(row => <li key={row.id}>
      {row.name && <strong>{row.name} </strong>}
      {row.detail}
      {row.until > 0 && <time dateTime={new Date(row.until * 1000).toISOString()}> {new Date(row.until * 1000).toLocaleString()}</time>}
      {row.status && <span className="ui mini label">{row.status}</span>}
    </li>)}</ul>
    {delivery.choices && <label>{delivery.choiceLabel} <select value={choice || delivery.defaultChoice} onChange={event => update(event.target.value)}>
      {Object.entries(delivery.choices).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
    </select></label>}
  </fieldset>;
}
