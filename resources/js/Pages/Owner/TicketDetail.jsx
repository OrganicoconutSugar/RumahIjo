import React from 'react';
import {Head, Link, router, useForm, usePoll} from '@inertiajs/react';
import OwnerLayout, {StatusBadge, statusLabels} from './OwnerLayout.jsx';
import TicketAttachmentPicker from '../TicketAttachmentPicker.jsx';

const statusOptions = [
    ['open', 'Terbuka'],
    ['in_progress', 'Sedang dikerjakan'],
    ['approved', 'Disetujui'],
    ['rejected', 'Ditolak'],
    ['resolved', 'Selesai'],
    ['closed', 'Ditutup'],
];

export default function TicketDetail({ticket, tenant, messages}) {
    const form = useForm({body: '', attachments: []});
    usePoll(5000, {only: ['messages', 'ticket', 'owner']});

    return <OwnerLayout page="tiket" title={ticket.subject} subtitle={`${tenant.name}${tenant.room_number ? ` · Kamar ${tenant.room_number}` : ''} · ${ticket.category}`}>
        <Head title={`${ticket.subject} | Ticketing Pemilik`}/>

        <section className="panel chat-panel">
            <Link className="text-link" href="/pemilik/tiket">Semua tiket penyewa</Link>

            <div className="panel-heading" style={{marginTop: 12}}>
                <div>
                    <small>{ticket.category.toUpperCase()} · {ticket.priority === 'tinggi' ? 'PRIORITAS TINGGI' : 'NORMAL'}</small>
                    <h2>{ticket.subject}</h2>
                    <p style={{margin: 0}}>
                        Penyewa: <Link className="text-link" href={`/pemilik/penyewa/${tenant.id}`}>{tenant.name}</Link>
                        {tenant.room_number ? ` (Kamar ${tenant.room_number})` : ''}
                    </p>
                </div>
                <StatusBadge status={ticket.status}/>
            </div>

            <div className="owner-filter-bar" style={{marginBottom: 4}}>
                <span className="eyebrow-label">UBAH STATUS TIKET:</span>
                <div className="owner-chips">
                    {statusOptions.map(([value, label]) => (
                        <button
                            type="button"
                            key={value}
                            className={ticket.status === value ? 'is-active' : ''}
                            onClick={() => router.patch(`/pemilik/tiket/${ticket.id}/status`, {status: value}, {preserveScroll: true})}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            </div>

            <div className="chat-list">
                {messages.map(msg => {
                    const isOwner = msg.role === 'owner';
                    return <div className={`bubble ${isOwner ? 'mine' : ''}`} key={msg.id}>
                        <strong>{isOwner ? `${msg.name} (Pemilik)` : msg.name}</strong>
                        <p>{msg.body}</p>
                        {msg.attachments?.map((url, idx) => (
                            <a key={idx} href={url} target="_blank" rel="noopener noreferrer">
                                <img className="chat-attachment" src={url} alt={`Lampiran ${idx + 1}`} loading="lazy" decoding="async"/>
                            </a>
                        ))}
                        <small>
                            {msg.created_at?.slice(0, 16)}
                            {isOwner && (msg.read_at ? ' · Dibaca penyewa' : ' · Terkirim')}
                        </small>
                    </div>;
                })}
            </div>

            <form style={{marginTop: 14}} onSubmit={e => {
                e.preventDefault();
                form.post(`/pemilik/tiket/${ticket.id}/pesan`, {
                    forceFormData: true,
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}>
                <div className="chat-form">
                    <textarea
                        placeholder={`Balas tiket (${statusLabels[ticket.status] || ticket.status})…`}
                        value={form.data.body}
                        onChange={e => form.setData('body', e.target.value)}
                        aria-label="Balasan pemilik"
                    />
                    <button className="primary-action" disabled={form.processing}>
                        {form.processing ? 'Mengirim…' : 'Kirim'}
                    </button>
                </div>
                <TicketAttachmentPicker
                    files={form.data.attachments}
                    onChange={files => form.setData('attachments', files)}
                    label="Lampiran gambar (opsional · maks. 3 foto)"
                    disabled={form.processing}
                />
                {Object.values(form.errors).map((err, i) => <p className="error" role="alert" key={i}>{err}</p>)}
            </form>
        </section>
    </OwnerLayout>;
}
