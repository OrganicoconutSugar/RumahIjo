import React from 'react';
import {Head, Link, router, useForm, usePoll} from '@inertiajs/react';
import OwnerLayout, {StatusBadge} from './OwnerLayout.jsx';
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

    return <OwnerLayout page="tiket" title={ticket.subject} subtitle={ticket.category + (ticket.priority === 'tinggi' ? ' · Prioritas tinggi' : ' · Prioritas normal')}>
        <Head title={`${ticket.subject} | Ticketing Pemilik`}/>

        <Link className="return-link" href="/pemilik/tiket">Semua tiket</Link>
        <section className="panel chat-panel">
            <div className="panel-heading">
                <div>
                    <Link className="row-link" href={`/pemilik/penyewa/${tenant.id}`}>{tenant.name}</Link>
                    {tenant.room_number ? ` (Kamar ${tenant.room_number})` : ''}
                </div>
                <div className="status-edit">
                    <StatusBadge status={ticket.status}/>
                    <select className="compact-select" aria-label="Ubah status tiket" value="" onChange={e =>
                        router.patch(`/pemilik/tiket/${ticket.id}/status`, {status: e.target.value}, {preserveScroll: true})
                    }>
                        <option value="" disabled>Ubah status</option>
                        {statusOptions.map(([value, label]) => <option key={value} value={value} disabled={ticket.status === value}>{label}</option>)}
                    </select>
                </div>
            </div>

            <div className="chat-list">
                {messages.map(msg => {
                    const isOwner = msg.role === 'owner';
                    return <div className={`bubble ${isOwner ? 'mine' : ''}`} key={msg.id}>
                        <strong>{isOwner ? 'Kamu' : msg.name}</strong>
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
                        placeholder="Tulis balasan…"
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
                        disabled={form.processing}
                />
                {Object.values(form.errors).map((err, i) => <p className="error" role="alert" key={i}>{err}</p>)}
            </form>
        </section>
    </OwnerLayout>;
}
