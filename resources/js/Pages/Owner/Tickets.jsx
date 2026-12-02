import React, {useState} from 'react';
import {Head, Link} from '@inertiajs/react';
import OwnerLayout, {formatDateTime, OwnerIcon, StatusBadge} from './OwnerLayout.jsx';

export default function Tickets({tickets}) {
    const [status, setStatus] = useState('all');
    const [query, setQuery] = useState('');

    const filtered = tickets.filter(ticket => (
        status === 'all' || ticket.status === status
    ) && `${ticket.subject} ${ticket.tenant_name} ${ticket.category} ${ticket.room_number || ''}`.toLowerCase().includes(query.toLowerCase().trim()));

    return <OwnerLayout page="tiket" title="Ticketing Penyewa" subtitle="Tanggapi laporan kerusakan, pertanyaan pembayaran, dan permohonan penghuni.">
        <Head title="Ticketing Pemilik | RumahIjo"/>

        <section className="panel">
            <div className="panel-heading">
                <div className="panel-title-group">
                    <OwnerIcon name="tiket" className="panel-title-icon"/>
                    <div>
                        <span className="eyebrow-label">INBOX KELUHAN & PERMINTAAN</span>
                        <h2>{tickets.length} tiket penyewa</h2>
                    </div>
                </div>
                <input
                    type="search"
                    className="owner-search"
                    placeholder="Cari subjek, penyewa, kamar…"
                    value={query}
                    onChange={e => setQuery(e.target.value)}
                />
            </div>

            <div className="owner-filter-bar">
                <div className="owner-chips">
                    {[
                        ['all', 'Semua'],
                        ['open', 'Terbuka'],
                        ['in_progress', 'Sedang dikerjakan'],
                        ['approved', 'Disetujui'],
                        ['rejected', 'Ditolak'],
                        ['resolved', 'Selesai'],
                        ['closed', 'Ditutup'],
                    ].map(([val, label]) => (
                        <button type="button" key={val} className={status === val ? 'is-active' : ''} onClick={() => setStatus(val)}>
                            {label}
                        </button>
                    ))}
                </div>
            </div>

            {filtered.map(ticket => (
                <Link className="list-row" href={`/pemilik/tiket/${ticket.id}`} key={ticket.id}>
                    <div>
                        <strong>{ticket.subject}</strong>
                        <p>
                            {ticket.tenant_name}{ticket.room_number ? ` (Kamar ${ticket.room_number})` : ''} · {ticket.category}
                            {ticket.priority === 'tinggi' ? ' · Prioritas tinggi' : ''}
                            {' · '}{formatDateTime(ticket.last_message_at)}
                            {ticket.unread_count > 0 && <strong> · {ticket.unread_count} pesan baru</strong>}
                        </p>
                    </div>
                    <StatusBadge status={ticket.status}/>
                </Link>
            ))}
            {filtered.length === 0 && <div className="owner-empty">Tidak ada tiket yang cocok dengan filter ini.</div>}
        </section>
    </OwnerLayout>;
}
