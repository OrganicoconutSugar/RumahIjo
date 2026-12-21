import React from 'react';
import {Head, router, useForm} from '@inertiajs/react';
import OwnerLayout, {formatDate, formatDateTime, StatusBadge} from './OwnerLayout.jsx';
import {PanelTitle} from '../PortalUI.jsx';

export default function Announcements({announcements}) {
    const form = useForm({title: '', body: '', expires_at: ''});

    function submit(event) {
        event.preventDefault();
        form.post('/pemilik/pengumuman', {preserveScroll: true, onSuccess: () => form.reset()});
    }

    return <OwnerLayout page="pengumuman">
        <Head title="Pengumuman | Portal Pemilik"/>

        <div className="page-split">
            <form className="panel" onSubmit={submit}>
                <PanelTitle icon="pengumuman">Tulis pengumuman</PanelTitle>
                <p>Tiga pengumuman aktif terbaru tampil di dashboard penyewa.</p>

                <label className="field">
                    Judul
                    <input required maxLength="150" value={form.data.title} onChange={e => form.setData('title', e.target.value)} placeholder="Contoh: Jadwal pembersihan tandon air"/>
                    {form.errors.title && <span className="error">{form.errors.title}</span>}
                </label>

                <label className="field">
                    Isi
                    <textarea rows="5" required value={form.data.body} onChange={e => form.setData('body', e.target.value)} placeholder="Tulis informasi singkat dan jelas untuk penghuni…"/>
                    {form.errors.body && <span className="error">{form.errors.body}</span>}
                </label>

                <label className="field">
                    Tayang sampai (opsional)
                    <input type="date" value={form.data.expires_at} onChange={e => form.setData('expires_at', e.target.value)}/>
                    {form.errors.expires_at && <span className="error">{form.errors.expires_at}</span>}
                </label>

                <button className="primary-action" disabled={form.processing}>
                    {form.processing ? 'Mempublikasikan…' : 'Publikasikan'}
                </button>
            </form>

            <section className="panel">
                <PanelTitle>Riwayat pengumuman</PanelTitle>
                {announcements.length === 0 && <div className="owner-empty">Belum ada pengumuman yang dibuat.</div>}

                {announcements.map(item => {
                    const expired = item.expires_at && new Date(item.expires_at) <= new Date();
                    return <div className="list-row" key={item.id} style={{alignItems: 'flex-start'}}>
                        <div>
                            <strong>{item.title}</strong>
                            <p style={{whiteSpace: 'pre-wrap', marginTop: 6}}>{item.body}</p>
                            <div className="owner-inline-note" style={{marginTop: 6}}>
                                Dipublikasikan {formatDateTime(item.published_at)} oleh {item.author_name}
                                {item.expires_at ? ` · Berlaku s.d. ${formatDate(item.expires_at)}` : ''}
                            </div>
                        </div>
                        <div className="row-end">
                            <StatusBadge status={expired ? 'cancelled' : 'paid'}>
                                {expired ? 'Kedaluwarsa' : 'Tayang'}
                            </StatusBadge>
                            <button
                                type="button"
                                className="owner-danger-button"
                                onClick={() => router.delete(`/pemilik/pengumuman/${item.id}`, {preserveScroll: true})}
                            >
                                Hapus
                            </button>
                        </div>
                    </div>;
                })}
            </section>
        </div>
    </OwnerLayout>;
}
