import React from 'react';
import {Head, router, useForm} from '@inertiajs/react';
import OwnerLayout, {formatDate, formatDateTime, OwnerIcon, StatusBadge} from './OwnerLayout.jsx';

export default function Announcements({announcements}) {
    const form = useForm({title: '', body: '', expires_at: ''});

    function submit(event) {
        event.preventDefault();
        form.post('/pemilik/pengumuman', {preserveScroll: true, onSuccess: () => form.reset()});
    }

    return <OwnerLayout page="pengumuman" title="Pengumuman" subtitle="Publikasikan kabar penting yang tampil di dashboard seluruh penyewa aktif.">
        <Head title="Pengumuman | Portal Pemilik"/>

        <div className="owner-grid-2">
            <section className="panel">
                <div className="panel-heading">
                    <div className="panel-title-group">
                        <OwnerIcon name="pengumuman" className="panel-title-icon"/>
                        <div>
                            <span className="eyebrow-label">DAFTAR PENGUMUMAN</span>
                            <h2>{announcements.length} pengumuman</h2>
                        </div>
                    </div>
                </div>

                {announcements.length === 0 && <div className="owner-empty">Belum ada pengumuman yang dibuat.</div>}

                {announcements.map(item => {
                    const expired = item.expires_at && new Date(item.expires_at) <= new Date();
                    return <div className="list-row" key={item.id} style={{alignItems: 'flex-start'}}>
                        <div>
                            <strong>{item.title}</strong>
                            <p style={{whiteSpace: 'pre-wrap', marginTop: 6}}>{item.body}</p>
                            <div className="owner-inline-note" style={{marginTop: 6}}>
                                Dipublikasikan {formatDateTime(item.published_at)} oleh {item.author_name}
                                {item.expires_at ? ` · Berlaku s.d. ${formatDate(item.expires_at)}` : ' · Tanpa batas kedaluwarsa'}
                            </div>
                        </div>
                        <div className="row-end">
                            <StatusBadge status={expired ? 'cancelled' : 'paid'}>
                                {expired ? 'Kedaluwarsa' : 'Tayang'}
                            </StatusBadge>
                            <button
                                type="button"
                                className="owner-danger-button"
                                style={{padding: '6px 10px', fontSize: 11}}
                                onClick={() => router.delete(`/pemilik/pengumuman/${item.id}`, {preserveScroll: true})}
                            >
                                Hapus
                            </button>
                        </div>
                    </div>;
                })}
            </section>

            <form className="panel" onSubmit={submit}>
                <span className="eyebrow-label">PUBLIKASI BARU</span>
                <h2>Buat pengumuman</h2>
                <p>Pengumuman terbaru (maksimal 3 yang masih berlaku) langsung tampil di halaman depan portal penyewa.</p>

                <label className="field">
                    Judul pengumuman
                    <input required maxLength="150" value={form.data.title} onChange={e => form.setData('title', e.target.value)} placeholder="Contoh: Jadwal pembersihan tandon air"/>
                    {form.errors.title && <span className="error">{form.errors.title}</span>}
                </label>

                <label className="field">
                    Isi pengumuman
                    <textarea rows="5" required value={form.data.body} onChange={e => form.setData('body', e.target.value)} placeholder="Tulis informasi singkat dan jelas untuk penghuni…"/>
                    {form.errors.body && <span className="error">{form.errors.body}</span>}
                </label>

                <label className="field">
                    Tanggal berakhir tayang (opsional)
                    <input type="date" value={form.data.expires_at} onChange={e => form.setData('expires_at', e.target.value)}/>
                    {form.errors.expires_at && <span className="error">{form.errors.expires_at}</span>}
                </label>

                <button className="primary-action" disabled={form.processing}>
                    {form.processing ? 'Mempublikasikan…' : 'Publikasikan pengumuman'}
                </button>
            </form>
        </div>
    </OwnerLayout>;
}
