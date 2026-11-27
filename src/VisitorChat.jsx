import React, { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { ArrowUpRight, MessageCircle, X } from './Icons3D';
import brandLogo from './assets/rumahijo-brand-logo.png';
import { chatSessionKey, maxChatLength, maxChatMessages, restoreChatMessages } from './chatDemoState';
import './visitorChat.css';

const suggestions = ['Tanya kamar kosong', 'Tanya harga sewa', 'Jadwal survei'];
const clock = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit' });

function readMessages() {
  try { return restoreChatMessages(sessionStorage.getItem(chatSessionKey)); }
  catch { return []; }
}

export default function VisitorChat({ suspended = false }) {
  const [open, setOpen] = useState(false);
  const [showGreeting, setShowGreeting] = useState(false);
  const [greetingDismissed, setGreetingDismissed] = useState(false);
  const [messages, setMessages] = useState(readMessages);
  const [draft, setDraft] = useState('');
  const [savedInTab, setSavedInTab] = useState(true);
  const launcherRef = useRef(null);
  const closeRef = useRef(null);
  const inputRef = useRef(null);
  const logRef = useRef(null);
  const atLimit = messages.length >= maxChatMessages;

  useEffect(() => {
    const timer = setTimeout(() => setShowGreeting(true), 5000);
    return () => clearTimeout(timer);
  }, []);

  useEffect(() => {
    try {
      sessionStorage.setItem(chatSessionKey, JSON.stringify(messages));
      setSavedInTab(true);
    } catch { setSavedInTab(false); }
  }, [messages]);

  useEffect(() => {
    if (!open || suspended) return;
    closeRef.current?.focus({ preventScroll: true });
  }, [open, suspended]);

  useEffect(() => {
    if (open && logRef.current) logRef.current.scrollTop = messages.length ? logRef.current.scrollHeight : 0;
  }, [open, messages]);

  function closeChat() {
    setOpen(false);
    launcherRef.current?.focus({ preventScroll: true });
  }

  function toggleChat() {
    if (open) closeChat();
    else { setOpen(true); setGreetingDismissed(true); }
  }

  function sendMessage(event) {
    event.preventDefault();
    const text = draft.trim();
    if (!text || text.length > maxChatLength || atLimit) return;
    setMessages(current => [...current, { text, createdAt: Date.now() }]);
    setDraft('');
    inputRef.current?.focus({ preventScroll: true });
  }

  return createPortal(
    <aside className="visitor-chat" hidden={suspended} aria-label="Chat RumahIjo">
      {!open && showGreeting && !greetingDismissed && <div className="visitor-chat-teaser">
        <button type="button" className="visitor-chat-teaser-dismiss" aria-label="Tutup sapaan chat" onClick={() => setGreetingDismissed(true)}><X size={12}/></button>
        <button type="button" className="visitor-chat-teaser-open" onClick={toggleChat}><strong>Lagi cari tempat pulang?</strong><span>Yuk, tanya tentang RumahIjo.</span></button>
      </div>}

      {open && <div id="visitor-chat-panel" className="visitor-chat-panel" role="dialog" aria-modal="false" aria-labelledby="visitor-chat-title" aria-describedby="visitor-chat-demo" onKeyDown={event => {
        if (event.key === 'Escape') { event.stopPropagation(); closeChat(); }
      }}>
        <div className="visitor-chat-header">
          <img src={brandLogo} alt="" width="46" height="46"/>
          <div><h2 id="visitor-chat-title">Chat RumahIjo<span>.</span></h2><p>Tempat bertanya, sebelum pulang.</p></div>
          <button ref={closeRef} type="button" className="visitor-chat-close" aria-label="Minimalkan chat" onClick={closeChat}><X size={19}/></button>
        </div>

        <div id="visitor-chat-demo" className="visitor-chat-demo"><span>DEMO</span><p>Pesan percobaan belum diteruskan ke pemilik.</p></div>

        <div className="visitor-chat-log" ref={logRef} role="log" aria-label="Percakapan RumahIjo" aria-live="polite" aria-relevant="additions" tabIndex={0}>
          <div className="visitor-chat-day">Percakapanmu dimulai di sini</div>
          <div className="visitor-chat-welcome"><MessageCircle size={48}/><div><h3>Halo, calon penghuni!</h3><p>Tanya dulu, biar makin yakin.</p></div></div>
          <div className="visitor-chat-message visitor-chat-message-owner"><span className="visitor-chat-sender">RUMAHIJO</span><p>Halo! Selamat datang di RumahIjo 👋 Mau tanya ketersediaan kamar, harga sewa, atau jadwal survei?</p><small>Pesan sambutan otomatis</small></div>
          {messages.map((message, index) => <div key={`${message.createdAt}-${index}`} className="visitor-chat-message visitor-chat-message-guest"><p>{message.text}</p><small><time dateTime={new Date(message.createdAt).toISOString()}>{clock.format(message.createdAt)}</time> · {savedInTab ? 'Disimpan di tab ini' : 'Demo lokal'}</small></div>)}
        </div>

        <form className="visitor-chat-composer" onSubmit={sendMessage}>
          {!messages.length && <div className="visitor-chat-suggestions" aria-label="Pilihan pertanyaan">{suggestions.map(suggestion => <button key={suggestion} type="button" onClick={() => { setDraft(suggestion); inputRef.current?.focus({ preventScroll: true }); }}>{suggestion}</button>)}</div>}
          <div className="visitor-chat-input-row"><label className="visitor-chat-sr-only" htmlFor="visitor-chat-message">Pesan untuk RumahIjo</label><textarea id="visitor-chat-message" ref={inputRef} rows="2" maxLength={maxChatLength} placeholder="Tulis pertanyaanmu…" value={draft} disabled={atLimit} onChange={event => setDraft(event.target.value)} onKeyDown={event => {
            if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) { event.preventDefault(); sendMessage(event); }
          }}/><button className="visitor-chat-send" type="submit" aria-label="Kirim pesan demo" disabled={!draft.trim() || atLimit}><ArrowUpRight size={25}/></button></div>
          <div className="visitor-chat-composer-meta"><span>{atLimit ? 'Batas 50 pesan demo tercapai.' : 'Enter untuk kirim · Shift + Enter untuk baris baru'}</span>{draft.length > 800 && <span>{draft.length}/{maxChatLength}</span>}</div>
        </form>

        <div className="visitor-chat-footer"><span>Ingin langsung menghubungi pemilik?</span><a href="https://wa.me/6285117473635" target="_blank" rel="noopener noreferrer">WhatsApp <ArrowUpRight size={14}/></a></div>
      </div>}

      <button ref={launcherRef} type="button" className={`visitor-chat-launcher${open ? ' is-open' : ''}`} aria-label={open ? 'Tutup chat RumahIjo' : 'Buka chat RumahIjo'} aria-expanded={open} aria-controls={open ? 'visitor-chat-panel' : undefined} onClick={toggleChat}>{open ? <X size={23}/> : <MessageCircle size={41}/>}<span>{open ? 'Tutup chat' : 'Chat RumahIjo'}</span>{!open && <span className="visitor-chat-launcher-mark" aria-hidden="true">↗</span>}</button>
    </aside>, document.body,
  );
}
