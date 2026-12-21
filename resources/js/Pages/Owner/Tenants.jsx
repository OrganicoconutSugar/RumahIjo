import React, {useState} from 'react';
import {Head, Link, useForm} from '@inertiajs/react';
import OwnerLayout, {formatDate, money, StatusBadge} from './OwnerLayout.jsx';
import {PanelTitle, PortalDialog, PortalSummary} from '../PortalUI.jsx';

export default function Tenants({tenants, availableRooms}) {
    const [query, setQuery] = useState('');
    const [creating, setCreating] = useState(false);
    const today = new Date().toISOString().slice(0, 10);
    const nextMonth = new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10);

    const form = useForm({
        name: '',
        email: '',
        phone: '',
        room_id: '',
        start_date: today,
        end_date: nextMonth,
        due_day: 5,
        monthly_price: availableRooms[0]?.price_monthly || 650000,
        deposit_amount: 0,
    });

    function handleRoomChange(value) {
        form.setData('room_id', value);
        const found = availableRooms.find(item => String(item.id) === String(value));
        if (found) {
            form.setData(current => ({...current, room_id: value, monthly_price: found.price_monthly}));
        }
    }

    function submit(event) {
        event.preventDefault();
        form.post('/pemilik/penyewa', {
            onSuccess: () => {
                form.reset();
                setCreating(false);
            },
        });
    }

    const filtered = tenants.filter(tenant => `${tenant.name} ${tenant.email} ${tenant.phone || ''} ${tenant.room_number || ''}`.toLowerCase().includes(query.toLowerCase().trim()));

    return <OwnerLayout page="penyewa">
        <Head title="Penyewa | RumahIjo"/>
        <div className="page-stack">
            <PortalSummary icon="biodata" title={`${tenants.length} akun penyewa`}
                action={<button type="button" className="primary-action" onClick={() => setCreating(true)}>Tambah penyewa</button>}>
                <p>{tenants.filter(tenant => tenant.room_number).length} menempati kamar · {availableRooms.length} kamar tersedia</p>
            </PortalSummary>
            <section className="panel">
                <div className="panel-heading">
                    <PanelTitle>Daftar penyewa</PanelTitle>
                    <input
                        type="search"
                        className="owner-search" aria-label="Cari penyewa"
                        placeholder="Cari nama, email, kamar…"
                        value={query}
                        onChange={e => setQuery(e.target.value)}
                    />
                </div>

                <div className="owner-table-wrap">
                    <table className="owner-table roster">
                        <thead>
                            <tr>
                                <th>Penyewa</th>
                                <th>Kamar</th>
                                <th>Biodata & KTP</th>
                                <th>Akun</th>
                                <th aria-label="Tindakan"/>
                            </tr>
                        </thead>
                        <tbody>
                            {filtered.map(tenant => <tr key={tenant.id}>
                                <td>
                                    <div className="owner-user-cell">
                                        <span className="avatar">
                                            {tenant.avatar_url ? <img src={tenant.avatar_url} alt="" loading="lazy" decoding="async"/> : tenant.name.charAt(0)}
                                        </span>
                                        <div>
                                            <strong>{tenant.name}</strong>
                                            <small>{tenant.email}</small>
                                            {tenant.phone && <small>{tenant.phone}</small>}
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    {tenant.room_number ? <>
                                        <strong>Kamar {tenant.room_number}</strong>
                                        <div className="owner-inline-note">s.d. {formatDate(tenant.tenancy_end)}</div>
                                    </> : <span className="muted-note">Belum ada kamar</span>}
                                </td>
                                <td>
                                    <div className="owner-progress">
                                        <span className="owner-progress-bar"><i style={{width: `${tenant.completion}%`}}/></span>
                                        <span>{tenant.completion}%</span>
                                    </div>
                                    <div className="owner-inline-note">{tenant.has_ktp ? 'KTP tersimpan' : 'KTP belum diunggah'}</div>
                                </td>
                                <td>
                                    <StatusBadge status={tenant.is_active ? 'active' : 'cancelled'}>
                                        {tenant.is_active ? 'Aktif' : 'Nonaktif'}
                                    </StatusBadge>
                                    {tenant.must_change_password && <div className="owner-inline-note">Wajib ganti password</div>}
                                </td>
                                <td>
                                    <Link className="row-action" aria-label={'Kelola ' + tenant.name} href={`/pemilik/penyewa/${tenant.id}`}>Kelola</Link>
                                </td>
                            </tr>)}
                            {filtered.length === 0 && <tr><td colSpan="5" className="owner-empty">Tidak ada penyewa yang cocok.</td></tr>}
                        </tbody>
                    </table>
                </div>
            </section>

            {creating && <PortalDialog title="Tambah penyewa" onClose={() => setCreating(false)}>
                <form onSubmit={submit}>
                    <p>Penyewa perlu mengganti password sementara saat pertama kali masuk.</p>
                    <label className="field">
                        Nama lengkap
                        <input required value={form.data.name} onChange={e => form.setData('name', e.target.value)} placeholder="Nama sesuai KTP"/>
                        {form.errors.name && <span className="error">{form.errors.name}</span>}
                    </label>

                    <label className="field">
                        Email login
                        <input type="email" required value={form.data.email} onChange={e => form.setData('email', e.target.value)} placeholder="nama@email.com"/>
                        {form.errors.email && <span className="error">{form.errors.email}</span>}
                    </label>

                    <label className="field">
                        Nomor HP / WhatsApp
                        <input value={form.data.phone} onChange={e => form.setData('phone', e.target.value)} placeholder="08xx-xxxx-xxxx"/>
                        {form.errors.phone && <span className="error">{form.errors.phone}</span>}
                    </label>

                    <label className="field">
                        Kamar (opsional)
                        <select value={form.data.room_id} onChange={e => handleRoomChange(e.target.value)}>
                            <option value="">— Pilih nanti setelah akun dibuat —</option>
                            {availableRooms.map(room => (
                                <option key={room.id} value={room.id}>
                                    Kamar {room.number} (Lantai {room.floor} · {money(room.price_monthly)})
                                </option>
                            ))}
                        </select>
                        {form.errors.room_id && <span className="error">{form.errors.room_id}</span>}
                    </label>

                    {form.data.room_id && <>
                        <div className="form-grid">
                            <label className="field">
                                Mulai sewa
                                <input type="date" required value={form.data.start_date} onChange={e => form.setData('start_date', e.target.value)}/>
                            </label>
                            <label className="field">
                                Berakhir
                                <input type="date" required value={form.data.end_date} onChange={e => form.setData('end_date', e.target.value)}/>
                            </label>
                        </div>
                        <div className="form-grid">
                            <label className="field">
                                Harga sewa / bulan (Rp)
                                <input type="number" min="1000" required value={form.data.monthly_price} onChange={e => form.setData('monthly_price', e.target.value)}/>
                            </label>
                            <label className="field">
                                Tanggal jatuh tempo (1–31)
                                <input type="number" min="1" max="31" required value={form.data.due_day} onChange={e => form.setData('due_day', e.target.value)}/>
                            </label>
                        </div>
                    </>}

                    <button className="primary-action" disabled={form.processing}>
                        {form.processing ? 'Membuat akun…' : 'Buat akun penyewa'}
                    </button>
                </form>
            </PortalDialog>}
        </div>
    </OwnerLayout>;
}
