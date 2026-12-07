import React from 'react';
import {Head, Link, router, useForm} from '@inertiajs/react';
import OwnerLayout, {formatDate, money, OwnerIcon, StatusBadge} from './OwnerLayout.jsx';

function TenancyEditorRow({tenancy}) {
    const form = useForm({
        start_date: tenancy.start_date?.slice(0, 10) || '',
        end_date: tenancy.end_date?.slice(0, 10) || '',
        due_day: tenancy.due_day,
        monthly_price: tenancy.monthly_price,
        deposit_amount: tenancy.deposit_amount || 0,
        status: tenancy.status,
    });

    function submit(event) {
        event.preventDefault();
        form.patch(`/pemilik/kontrak/${tenancy.id}`, {preserveScroll: true});
    }

    return <form className="owner-occupant-box" style={{marginBottom: 10}} onSubmit={submit}>
        <div className="panel-heading">
            <strong>Kamar {tenancy.room_number} · {tenancy.room_type}</strong>
            <StatusBadge status={tenancy.status}/>
        </div>
        <div className="form-grid">
            <label className="field">Mulai<input type="date" required value={form.data.start_date} onChange={e => form.setData('start_date', e.target.value)}/></label>
            <label className="field">Berakhir<input type="date" required value={form.data.end_date} onChange={e => form.setData('end_date', e.target.value)}/></label>
            <label className="field">Harga / bln (Rp)<input type="number" min="1000" required value={form.data.monthly_price} onChange={e => form.setData('monthly_price', e.target.value)}/></label>
            <label className="field">Jatuh tempo (tgl)<input type="number" min="1" max="31" required value={form.data.due_day} onChange={e => form.setData('due_day', e.target.value)}/></label>
            <label className="field">Deposit (Rp)<input type="number" min="0" value={form.data.deposit_amount} onChange={e => form.setData('deposit_amount', e.target.value)}/></label>
            <label className="field">
                Status kontrak
                <select value={form.data.status} onChange={e => form.setData('status', e.target.value)}>
                    <option value="active">Aktif</option>
                    <option value="pending">Menunggu</option>
                    <option value="ended">Berakhir (Kosongkan kamar)</option>
                </select>
            </label>
        </div>
        {Object.values(form.errors).map((err, i) => <p className="error" key={i}>{err}</p>)}
        <button className="secondary-action" style={{marginTop: 12}} disabled={form.processing}>
            {form.processing ? 'Menyimpan…' : 'Simpan perubahan kontrak'}
        </button>
    </form>;
}

export default function TenantDetail({tenant, profile, completion, tenancies, invoices, availableRooms}) {
    const bioForm = useForm({
        full_name: profile?.full_name || tenant.name || '',
        gender: profile?.gender || 'male',
        birth_place: profile?.birth_place || '',
        birth_date: profile?.birth_date?.slice(0, 10) || '',
        nik: '',
        phone: tenant.phone || '',
        occupation: profile?.occupation || '',
        institution: profile?.institution || '',
        origin_address: profile?.origin_address || '',
        emergency_name: profile?.emergency_name || '',
        emergency_relation: profile?.emergency_relation || '',
        emergency_phone: profile?.emergency_phone || '',
    });

    const ktpForm = useForm({ktp: null});

    const today = new Date().toISOString().slice(0, 10);
    const nextMonth = new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10);
    const contractForm = useForm({
        room_id: availableRooms[0]?.id || '',
        start_date: today,
        end_date: nextMonth,
        due_day: 5,
        monthly_price: availableRooms[0]?.price_monthly || 650000,
        deposit_amount: 0,
        status: 'active',
    });

    const hasActiveContract = tenancies.some(t => t.status === 'active');
    const fromRooms = typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('from') === 'kamar';

    return <OwnerLayout page={fromRooms ? 'kamar' : 'penyewa'} title={tenant.name} subtitle={`Kelengkapan biodata ${completion}% · ${tenant.email}`}>
        <Head title={`${tenant.name} | Portal Pemilik`}/>

        <Link className="text-link" href={fromRooms ? '/pemilik/kamar' : '/pemilik/penyewa'}>
            {fromRooms ? 'Kembali ke Kamar & Harga' : 'Kembali ke daftar penyewa'}
        </Link>

        <div className="owner-grid-2" style={{marginTop: 14}}>
            <form id="biodata-penyewa" className="panel" onSubmit={e => {
                e.preventDefault();
                bioForm.put(`/pemilik/penyewa/${tenant.id}/biodata`, {preserveScroll: true, onSuccess: () => bioForm.setData('nik', '')});
            }}>
                <div className="panel-heading">
                    <div className="panel-title-group">
                        <OwnerIcon name="biodata" className="panel-title-icon"/>
                        <div>
                            <span className="eyebrow-label">PENCATATAN PEMILIK KOST</span>
                            <h2>Biodata penyewa ({completion}%)</h2>
                        </div>
                    </div>
                    <StatusBadge status={completion === 100 ? 'paid' : 'pending'}>
                        {completion === 100 ? 'Lengkap' : 'Belum lengkap'}
                    </StatusBadge>
                </div>

                <div className="form-grid">
                    <label className="field">Nama lengkap<input required value={bioForm.data.full_name} onChange={e => bioForm.setData('full_name', e.target.value)}/>{bioForm.errors.full_name && <span className="error">{bioForm.errors.full_name}</span>}</label>
                    <label className="field">
                        Jenis kelamin
                        <select value={bioForm.data.gender} onChange={e => bioForm.setData('gender', e.target.value)}>
                            <option value="male">Laki-laki</option>
                            <option value="female">Perempuan</option>
                        </select>
                    </label>
                    <label className="field">Tempat lahir<input required value={bioForm.data.birth_place} onChange={e => bioForm.setData('birth_place', e.target.value)}/>{bioForm.errors.birth_place && <span className="error">{bioForm.errors.birth_place}</span>}</label>
                    <label className="field">Tanggal lahir<input type="date" required value={bioForm.data.birth_date} onChange={e => bioForm.setData('birth_date', e.target.value)}/>{bioForm.errors.birth_date && <span className="error">{bioForm.errors.birth_date}</span>}</label>
                    <label className="field">
                        NIK 16 digit {profile?.nik_masked ? `(tersimpan: ${profile.nik_masked})` : ''}
                        <input value={bioForm.data.nik} onChange={e => bioForm.setData('nik', e.target.value)} placeholder={profile?.has_nik ? 'Kosongkan jika tidak diubah' : '16 digit NIK sesuai KTP'} required={!profile?.has_nik}/>
                        {bioForm.errors.nik && <span className="error">{bioForm.errors.nik}</span>}
                    </label>
                    <label className="field">Nomor HP / WhatsApp<input required value={bioForm.data.phone} onChange={e => bioForm.setData('phone', e.target.value)}/>{bioForm.errors.phone && <span className="error">{bioForm.errors.phone}</span>}</label>
                    <label className="field">Pekerjaan<input required value={bioForm.data.occupation} onChange={e => bioForm.setData('occupation', e.target.value)}/>{bioForm.errors.occupation && <span className="error">{bioForm.errors.occupation}</span>}</label>
                    <label className="field">Instansi / kampus (opsional)<input value={bioForm.data.institution} onChange={e => bioForm.setData('institution', e.target.value)}/></label>
                </div>

                <label className="field">
                    Alamat asal sesuai KTP
                    <textarea rows="3" required value={bioForm.data.origin_address} onChange={e => bioForm.setData('origin_address', e.target.value)}/>
                    {bioForm.errors.origin_address && <span className="error">{bioForm.errors.origin_address}</span>}
                </label>

                <div className="form-grid">
                    <label className="field">Nama kontak darurat<input required value={bioForm.data.emergency_name} onChange={e => bioForm.setData('emergency_name', e.target.value)}/>{bioForm.errors.emergency_name && <span className="error">{bioForm.errors.emergency_name}</span>}</label>
                    <label className="field">Hubungan<input required value={bioForm.data.emergency_relation} onChange={e => bioForm.setData('emergency_relation', e.target.value)} placeholder="Orang tua / Wali / Saudara"/>{bioForm.errors.emergency_relation && <span className="error">{bioForm.errors.emergency_relation}</span>}</label>
                </div>

                <label className="field">
                    Nomor HP kontak darurat
                    <input required value={bioForm.data.emergency_phone} onChange={e => bioForm.setData('emergency_phone', e.target.value)}/>
                    {bioForm.errors.emergency_phone && <span className="error">{bioForm.errors.emergency_phone}</span>}
                </label>

                <button className="primary-action" disabled={bioForm.processing}>
                    {bioForm.processing ? 'Menyimpan…' : 'Simpan biodata penyewa'}
                </button>
            </form>

            <div className="owner-stack">
                <section className="panel">
                    <span className="eyebrow-label">DOKUMEN IDENTITAS PRIVAT</span>
                    <h2>Salinan KTP penyewa</h2>
                    {profile?.ktp_url ? <>
                        <p>Dokumen disimpan secara privat dan diakses lewat tautan bertanda tangan 10 menit.</p>
                        {profile.ktp_is_image && <img className="biodata-ktp-image" src={profile.ktp_url} alt="Pratinjau KTP penyewa" loading="lazy" decoding="async"/>}
                        <a className="text-link" href={profile.ktp_url} target="_blank" rel="noopener noreferrer">
                            {profile.ktp_is_image ? 'Buka gambar KTP ukuran penuh' : 'Lihat PDF KTP'}
                        </a>
                    </> : <p>Belum ada dokumen KTP yang diunggah.</p>}

                    <form onSubmit={e => {
                        e.preventDefault();
                        ktpForm.post(`/pemilik/penyewa/${tenant.id}/ktp`, {forceFormData: true, preserveScroll: true, onSuccess: () => ktpForm.reset()});
                    }}>
                        <label className="field">
                            {profile?.ktp_url ? 'Ganti berkas KTP (JPG, PNG, PDF · maks 3 MB)' : 'Unggah berkas KTP (JPG, PNG, PDF · maks 3 MB)'}
                            <input type="file" accept=".jpg,.jpeg,.png,.pdf" required onChange={e => ktpForm.setData('ktp', e.target.files[0] || null)}/>
                            {ktpForm.errors.ktp && <span className="error">{ktpForm.errors.ktp}</span>}
                        </label>
                        <button className="secondary-action" style={{marginTop: 12}} disabled={ktpForm.processing}>
                            {ktpForm.processing ? 'Mengunggah…' : 'Simpan KTP'}
                        </button>
                    </form>
                </section>

                <section className="panel">
                    <span className="eyebrow-label">KONTRAK SEWA KAMAR</span>
                    <h2>Riwayat & status kontrak</h2>
                    {tenancies.map(tenancy => <TenancyEditorRow key={tenancy.id} tenancy={tenancy}/>)}
                    {tenancies.length === 0 && <p>Penyewa ini belum memiliki kontrak kamar.</p>}

                    {!hasActiveContract && availableRooms.length > 0 && <form style={{marginTop: 14, paddingTop: 14, borderTop: '1px solid var(--border)'}} onSubmit={e => {
                        e.preventDefault();
                        contractForm.post(`/pemilik/penyewa/${tenant.id}/kontrak`, {preserveScroll: true});
                    }}>
                        <h3>Buat kontrak baru</h3>
                        <label className="field">
                            Kamar tersedia
                            <select value={contractForm.data.room_id} onChange={e => {
                                const val = e.target.value;
                                const found = availableRooms.find(r => String(r.id) === String(val));
                                contractForm.setData(c => ({...c, room_id: val, monthly_price: found ? found.price_monthly : c.monthly_price}));
                            }}>
                                {availableRooms.map(room => <option key={room.id} value={room.id}>Kamar {room.number} · {money(room.price_monthly)}</option>)}
                            </select>
                        </label>
                        <div className="form-grid">
                            <label className="field">Mulai<input type="date" required value={contractForm.data.start_date} onChange={e => contractForm.setData('start_date', e.target.value)}/></label>
                            <label className="field">Berakhir<input type="date" required value={contractForm.data.end_date} onChange={e => contractForm.setData('end_date', e.target.value)}/></label>
                            <label className="field">Harga / bln<input type="number" min="1000" required value={contractForm.data.monthly_price} onChange={e => contractForm.setData('monthly_price', e.target.value)}/></label>
                            <label className="field">Jatuh tempo<input type="number" min="1" max="31" required value={contractForm.data.due_day} onChange={e => contractForm.setData('due_day', e.target.value)}/></label>
                        </div>
                        {Object.values(contractForm.errors).map((err, i) => <p className="error" key={i}>{err}</p>)}
                        <button className="primary-action" disabled={contractForm.processing}>Buat kontrak sewa</button>
                    </form>}
                </section>

                <section className="panel">
                    <span className="eyebrow-label">KEAMANAN & AKSES AKUN</span>
                    <h2>Kelola akses penyewa</h2>
                    <p>Reset password akan menghasilkan password sementara baru dan mewajibkan penyewa mengganti password saat login berikutnya.</p>
                    <div className="owner-actions-row">
                        <button
                            type="button"
                            className="secondary-action"
                            onClick={() => router.post(`/pemilik/penyewa/${tenant.id}/reset-password`, {}, {preserveScroll: true})}
                        >
                            Reset password sementara
                        </button>
                        <button
                            type="button"
                            className={tenant.is_active ? 'owner-danger-button' : 'secondary-action'}
                            onClick={() => router.patch(`/pemilik/penyewa/${tenant.id}/status`, {is_active: !tenant.is_active}, {preserveScroll: true})}
                        >
                            {tenant.is_active ? 'Nonaktifkan akun' : 'Aktifkan kembali akun'}
                        </button>
                    </div>
                </section>

                {invoices.length > 0 && <section className="panel">
                    <div className="panel-heading">
                        <div>
                            <span className="eyebrow-label">TAGIHAN PENYEWA INI</span>
                            <h2>Riwayat tagihan</h2>
                        </div>
                        <Link href="/pemilik/pembayaran">Kelola di Pembayaran</Link>
                    </div>
                    {invoices.slice(0, 6).map(inv => <div className="list-row" key={inv.id}>
                        <div>
                            <strong>{inv.number}</strong>
                            <p>Jatuh tempo {formatDate(inv.due_date)}</p>
                        </div>
                        <div className="row-end">
                            <strong>{money(inv.amount)}</strong>
                            <StatusBadge status={inv.status}/>
                        </div>
                    </div>)}
                </section>}
            </div>
        </div>
    </OwnerLayout>;
}
