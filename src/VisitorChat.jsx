import React, { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { ArrowUp, ArrowUpRight, MessageSquareText, RotateCcw, X as CloseIcon } from 'lucide-react';
import { MessageCircle } from './Icons3D';
import brandLogo from './assets/rumahijo-brand-logo.png';
import { liveChatSessionKey, maxChatLength, maxChatMessages, restoreLiveConversation } from './chatDemoState';
import './visitorChat.css';

const QUICK_PROMPTS = [
  'Kamar kosong',
  'Harga sewa',
  'Fasilitas',
  'Jadwal survei',
];

const WELCOME_MESSAGE = 'Halo! Ada yang bisa dibantu soal kamar kosong, harga sewa, fasilitas, atau jadwal survei di RumahIjo?';
const clock = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit' });

function readConversation() {
  try { return restoreLiveConversation(sessionStorage.getItem(liveChatSessionKey)); }
  catch { return []; }
}

function getXsrfToken() {
  const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return match ? decodeURIComponent(match[1]) : '';
}

export default function VisitorChat({ suspended = false }) {
  const [open, setOpen] = useState(false);
  const [showGreeting, setShowGreeting] = useState(false);
  const [greetingDismissed, setGreetingDismissed] = useState(false);
  const [messages, setMessages] = useState(readConversation);
  const [draft, setDraft] = useState('');
  const [sending, setSending] = useState(false);
  const launcherRef = useRef(null);
  const inputRef = useRef(null);
  const logRef = useRef(null);
  const atLimit = messages.length >= maxChatMessages;

  useEffect(() => {
    const timer = setTimeout(() => setShowGreeting(true), 5000);
    return () => clearTimeout(timer);
  }, []);

  useEffect(() => {
    try {
      sessionStorage.setItem(liveChatSessionKey, JSON.stringify(messages));
    } catch {
      // Ignore storage quota errors in private browsing modes.
    }
  }, [messages]);

  useEffect(() => {
    if (!open || suspended) return;
    requestAnimationFrame(() => inputRef.current?.focus({ preventScroll: true }));
  }, [open, suspended]);

  useEffect(() => {
    if (open && logRef.current) {
      logRef.current.scrollTop = logRef.current.scrollHeight;
    }
  }, [open, messages, sending]);

  function closeChat() {
    setOpen(false);
    launcherRef.current?.focus({ preventScroll: true });
  }

  function toggleChat() {
    if (open) closeChat();
    else {
      setOpen(true);
      setGreetingDismissed(true);
    }
  }

  function resetChat() {
    if (sending) return;
    setMessages([]);
    setDraft('');
    inputRef.current?.focus({ preventScroll: true });
  }

  async function dispatchMessage(rawText) {
    const text = rawText.trim();
    if (!text || text.length > maxChatLength || sending || atLimit) return;

    const userMsg = { role: 'user', text, createdAt: Date.now(), actions: [] };
    const historyPayload = messages.slice(-8).map(item => ({ role: item.role, text: item.text }));

    setMessages(current => [...current, userMsg]);
    setDraft('');
    setSending(true);

    try {
      const response = await fetch('/api/chat', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-XSRF-TOKEN': getXsrfToken(),
        },
        body: JSON.stringify({ message: text, history: historyPayload }),
      });

      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      const data = await response.json();
      const replyText = typeof data.reply === 'string' && data.reply.trim()
        ? data.reply.trim()
        : 'Maaf, saya belum bisa memproses pesanmu saat ini. Kamu bisa langsung hubungi pengelola lewat WhatsApp.';
      const actions = Array.isArray(data.actions) ? data.actions : [];

      setMessages(current => [...current, {
        role: 'assistant',
        text: replyText,
        createdAt: Date.now(),
        actions,
      }]);
    } catch {
      setMessages(current => [...current, {
        role: 'assistant',
        text: 'Koneksi sedang terganggu. Coba kirim ulang sebentar lagi atau hubungi pengelola langsung lewat WhatsApp.',
        createdAt: Date.now(),
        actions: [{
          label: 'Hubungi via WhatsApp',
          href: `https://wa.me/6285117473635?text=${encodeURIComponent(`Halo RumahIjo, ${text}`)}`,
          external: true,
        }],
      }]);
    } finally {
      setSending(false);
      requestAnimationFrame(() => inputRef.current?.focus({ preventScroll: true }));
    }
  }

  function handleSubmit(event) {
    event.preventDefault();
    dispatchMessage(draft);
  }

  return createPortal(
    <aside className="visitor-chat" hidden={suspended} aria-label="Chat RumahIjo">
      {!open && showGreeting && !greetingDismissed && (
        <div className="visitor-chat-teaser">
          <button
            type="button"
            className="visitor-chat-teaser-dismiss"
            aria-label="Tutup sapaan"
            onClick={() => setGreetingDismissed(true)}
          >
            <CloseIcon size={14} strokeWidth={2.2} aria-hidden="true"/>
          </button>
          <button type="button" className="visitor-chat-teaser-open" onClick={toggleChat}>
            <strong>Lagi cari kamar kost?</strong>
            <span>Tanya kamar kosong & harga langsung di sini.</span>
          </button>
        </div>
      )}

      {open && (
        <div
          id="visitor-chat-panel"
          className="visitor-chat-panel"
          role="dialog"
          aria-modal="false"
          aria-labelledby="visitor-chat-title"
          onKeyDown={event => {
            if (event.key === 'Escape') {
              event.stopPropagation();
              closeChat();
            }
          }}
        >
          <div className="vc-header">
            <div className="vc-brand">
              <span className="vc-avatar">
                <img src={brandLogo} alt="" width="26" height="26"/>
              </span>
              <div className="vc-brand-copy">
                <h2 id="visitor-chat-title">RumahIjo</h2>
                <span className="vc-status">
                  <i aria-hidden="true"/>
                  Online
                </span>
              </div>
            </div>
            <div className="vc-header-actions">
              {messages.length > 0 && (
                <button
                  type="button"
                  className="vc-icon-btn"
                  aria-label="Mulai percakapan baru"
                  title="Percakapan baru"
                  onClick={resetChat}
                  disabled={sending}
                >
                  <RotateCcw size={16} strokeWidth={2.1} aria-hidden="true"/>
                </button>
              )}
              <button
                type="button"
                className="vc-icon-btn"
                aria-label="Tutup chat"
                onClick={closeChat}
              >
                <CloseIcon size={18} strokeWidth={2.2} aria-hidden="true"/>
              </button>
            </div>
          </div>

          <div
            className="vc-messages"
            ref={logRef}
            role="log"
            aria-label="Percakapan RumahIjo"
            aria-live="polite"
            aria-relevant="additions"
            tabIndex={0}
          >
            <div className="vc-bubble vc-bubble-assistant">
              <p>{WELCOME_MESSAGE}</p>
            </div>

            {messages.map((message, index) => (
              <div
                key={`${message.createdAt}-${index}`}
                className={`vc-bubble ${message.role === 'user' ? 'vc-bubble-user' : 'vc-bubble-assistant'}`}
              >
                <p>{message.text}</p>
                {message.actions?.length > 0 && (
                  <div className="vc-bubble-actions">
                    {message.actions.map(action => (
                      <a
                        key={action.href}
                        href={action.href}
                        target={action.external ? '_blank' : undefined}
                        rel={action.external ? 'noopener noreferrer' : undefined}
                        className="vc-action-link"
                      >
                        <span>{action.label}</span>
                        <ArrowUpRight size={14} strokeWidth={2.2} aria-hidden="true"/>
                      </a>
                    ))}
                  </div>
                )}
                <time className="vc-time" dateTime={new Date(message.createdAt).toISOString()}>
                  {clock.format(message.createdAt)}
                </time>
              </div>
            ))}

            {sending && (
              <div className="vc-bubble vc-bubble-assistant vc-typing" aria-label="RumahIjo sedang mengetik">
                <span/>
                <span/>
                <span/>
              </div>
            )}
          </div>

          <form className="vc-composer" onSubmit={handleSubmit}>
            {messages.length === 0 && (
              <div className="vc-quick-row" aria-label="Pertanyaan cepat">
                {QUICK_PROMPTS.map(prompt => (
                  <button
                    key={prompt}
                    type="button"
                    className="vc-quick-chip"
                    disabled={sending}
                    onClick={() => dispatchMessage(prompt)}
                  >
                    {prompt}
                  </button>
                ))}
              </div>
            )}

            <div className="vc-input-bar">
              <label className="visitor-chat-sr-only" htmlFor="visitor-chat-message">Tulis pesan</label>
              <textarea
                id="visitor-chat-message"
                ref={inputRef}
                rows={1}
                maxLength={maxChatLength}
                placeholder={atLimit ? 'Mulai percakapan baru untuk lanjut' : 'Tulis pesan…'}
                value={draft}
                disabled={sending || atLimit}
                onChange={event => setDraft(event.target.value)}
                onKeyDown={event => {
                  if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
                    event.preventDefault();
                    dispatchMessage(draft);
                  }
                }}
              />
              <button
                className="vc-send-btn"
                type="submit"
                aria-label="Kirim pesan"
                disabled={!draft.trim() || sending || atLimit}
              >
                <ArrowUp size={18} strokeWidth={2.5} aria-hidden="true"/>
              </button>
            </div>
          </form>
        </div>
      )}

      <button
        ref={launcherRef}
        type="button"
        className={`visitor-chat-launcher${open ? ' is-open' : ''}`}
        aria-label={open ? 'Tutup chat RumahIjo' : 'Buka chat RumahIjo'}
        aria-expanded={open}
        aria-controls={open ? 'visitor-chat-panel' : undefined}
        onClick={toggleChat}
      >
        {open ? (
          <CloseIcon size={19} strokeWidth={2.3} aria-hidden="true"/>
        ) : (
          <MessageCircle size={36}/>
        )}
        <span>{open ? 'Tutup' : 'Chat RumahIjo'}</span>
        {!open && <MessageSquareText size={15} className="vc-launcher-badge" aria-hidden="true"/>}
      </button>
    </aside>,
    document.body,
  );
}
