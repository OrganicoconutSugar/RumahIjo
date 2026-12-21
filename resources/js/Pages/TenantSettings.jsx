import React from 'react';
import {useForm} from '@inertiajs/react';
import AvatarEditor from './AvatarEditor.jsx';
import {PanelTitle, ThemeChoices} from './PortalUI.jsx';

export default function TenantSettings({user}) {
    const form = useForm({
        theme: user.theme || 'system',
        email_invoice_notifications: user.email_invoice_notifications,
        email_ticket_notifications: user.email_ticket_notifications,
    });
    const password = useForm({current_password: '', password: '', password_confirmation: ''});

    return <div className="page-stack">
        {user.must_change_password && <div className="notice" role="alert">Ganti password awal untuk mengakses menu lainnya.</div>}
        <div className="page-split profile-info">
            <form className="panel" onSubmit={e => {
                e.preventDefault();
                form.put('/penyewa/pengaturan/profil');
            }}>
                <PanelTitle icon="pengaturan">Tampilan</PanelTitle>
                <ThemeChoices form={form}/>
                <h3 className="section-divider">Notifikasi email</h3>
                {[
                    ['email_invoice_notifications', 'Tagihan dan pembayaran'],
                    ['email_ticket_notifications', 'Balasan tiket'],
                ].map(([key, label]) => <label className="settings-toggle-row" key={key}>
                    <strong>{label}</strong>
                    <span className="settings-switch">
                        <input type="checkbox" checked={form.data[key]} onChange={e => form.setData(key, e.target.checked)}/>
                        <span className="settings-switch-track" aria-hidden="true"/>
                    </span>
                </label>)}
                <p>Notifikasi di portal tetap aktif. Dalam mode pengembangan, email dicatat di log.</p>
                {Object.values(form.errors).map((error, i) => <p className="error" key={i}>{error}</p>)}
                <button className="primary-action" disabled={form.processing || user.must_change_password}>Simpan perubahan</button>
                <h3 className="section-divider">Kontak akun</h3>
                <dl className="lease-lines">
                    <div><dt>Nama</dt><dd>{user.name}</dd></div>
                    <div><dt>Nomor HP</dt><dd>{user.phone || 'Belum dicatat'}</dd></div>
                    <div><dt>Email</dt><dd>{user.email}</dd></div>
                </dl>
                <p>Hubungi pemilik untuk mengubah data kontak.</p>
            </form>
            <div className="page-stack">
                <form className="panel" onSubmit={e => {
                    e.preventDefault();
                    password.put('/penyewa/pengaturan/password', {onSuccess: () => password.reset()});
                }}>
                    <h2>Ganti password</h2>
                    <input type="text" autoComplete="username" value={user.email} readOnly hidden/>
                    <p>Minimal 8 karakter dengan huruf dan angka.</p>
                    {[
                        ['current_password', 'Password saat ini'],
                        ['password', 'Password baru'],
                        ['password_confirmation', 'Konfirmasi password baru'],
                    ].map(([key, label]) => <label className="field" key={key}>{label}
                        <input type="password" autoComplete={key === 'current_password' ? 'current-password' : 'new-password'}
                            value={password.data[key]} onChange={e => password.setData(key, e.target.value)} required/>
                        {password.errors[key] && <span className="error">{password.errors[key]}</span>}
                    </label>)}
                    <button className="primary-action" disabled={password.processing}>Ubah password</button>
                    {password.recentlySuccessful && <p className="success">Password berhasil diubah.</p>}
                </form>
                {!user.must_change_password && <AvatarEditor user={user}/>}
            </div>
        </div>
    </div>;
}
