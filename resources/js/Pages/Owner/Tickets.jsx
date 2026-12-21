import React, {useState} from 'react';
import {Head, Link} from '@inertiajs/react';
import OwnerLayout, {formatDateTime, StatusBadge} from './OwnerLayout.jsx';
import {StatusFilters, PanelTitle} from '../PortalUI.jsx';

export default function Tickets({tickets}) {
    const [status, setStatus] = useState('all');
    const [query, setQuery] = useState('');

    const filtered = tickets.filter(ticket => (
        status === 'all' || ticket.status === status
    ) && `${ticket.subject} ${ticket.tenant_name} ${ticket.category} ${ticket.room_number || ''}`.toLowerCase().includes(query.toLowerCase().trim()));

    return <OwnerLayout page="tiket">
        <Head title="Ticketing Pemilik | RumahIjo"/>

        <section className="panel">
            <div className="panel-heading">
                <PanelTitle icon="tiket">Tiket penyewa</PanelTitle>
                <input
                    type="search"
                    className="owner-search" aria-label="Cari tiket"
                    placeholder="Cari subjek, penyewa, kamar…"
                    value={query}
                    onChange={e => setQuery(e.target.value)}
                />
            </div>

            <StatusFilters label="Filter status tiket" items={tickets} value={status} onChange={setStatus}
                options={[
                    ['all', 'Semua'],
                    ['open', 'Terbuka'],
                    ['in_progress', 'Sedang dikerjakan'],
                    ['approved', 'Disetujui'],
                    ['rejected', 'Ditolak'],
                    ['resolved', 'Selesai'],
                    ['closed', 'Ditutup'],
                ]}/>

            {filtered.map(ticket => (
                <Link className="ticket-line" href={`/pemilik/tiket/${ticket.id}`} key={ticket.id}>
                    <span className="avatar" aria-hidden="true">{ticket.tenant_name?.charAt(0)}</span>
                    <div>
                        <strong>{ticket.subject}</strong>
                        <p>
                            {ticket.tenant_name}{ticket.room_number ? ` (Kamar ${ticket.room_number})` : ''} · {ticket.category}
                            {ticket.priority === 'tinggi' ? ' · Prioritas tinggi' : ''}
                            {ticket.unread_count > 0 && <strong> · {ticket.unread_count} pesan baru</strong>}
                        </p>
                    </div>
                    <time>{formatDateTime(ticket.last_message_at)}</time>
                    <StatusBadge status={ticket.status}/>
                </Link>
            ))}
            {filtered.length === 0 && <div className="owner-empty">Tidak ada tiket yang cocok dengan filter ini.</div>}
        </section>
    </OwnerLayout>;
}
