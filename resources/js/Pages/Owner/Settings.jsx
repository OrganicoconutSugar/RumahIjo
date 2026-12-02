import React from 'react';
import {Head, useForm} from '@inertiajs/react';
import OwnerLayout, {OwnerIcon} from './OwnerLayout.jsx';

export default function Settings({user}) {
    const themeForm = useForm({theme: user.theme || 'system'});
    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    return <OwnerLayout page="pengaturan" title="Pengaturan Pemilik" subtitle="Atur tampilan portal dan keamanan password akun pemilik kost.">
        <Head title="Pengaturan Pemilik | RumahIjo"/>

        {user.must_change_password && <div className="notice owner-warning" role="alert" style={{marginTop: 0, marginBottom: 16}}>
            <strong>Wajib ganti password awal:</strong> Silakan perbarui password akun pemilik terlebih dahulu sebelum membuka menu operasional lainnya.
        </div>}

        <div className="owner-grid-equal">
            <form className="panel" onSubmit={e => {
                e.preventDefault();
                themeForm.patch('/pemilik/pengaturan/tema', {preserveScroll: true});
            }}>
                <div className="panel-heading">
                    <div className="panel-title-group">
                        <OwnerIcon name="pengaturan" className="panel-title-icon"/>
                        <div>
                            <span className="eyebrow-label">TAMPILAN PORTAL</span>
                            <h2>Tema warna</h2>
                        </div>
                    </div>
                </div>

                <label className="field">
                    Mode tampilan
                    <select value={themeForm.data.theme} onChange={e => themeForm.setData('theme', e.target.value)}>
                        <option value="light">Terang</option>
                        <option value="dark">Gelap</option>
                        <option value="system">Ikuti perangkat</option>
                    </select>
                </label>

                <button className="primary-action" disabled={themeForm.processing}>
                    {themeForm.processing ? 'Menyimpan…' : 'Simpan tema'}
                </button>
            </form>

            <form className="panel" onSubmit={e => {
                e.preventDefault();
                passwordForm.put('/pemilik/pengaturan/password', {
                    preserveScroll: true,
                    onSuccess: () => passwordForm.reset(),
                });
            }}>
                <span className="eyebrow-label">KEAMANAN AKUN PEMILIK</span>
                <h2>Ganti password</h2>
                <p>Minimal 8 karakter dengan kombinasi huruf dan angka, berbeda dari password saat ini.</p>

                <label className="field">
                    Password saat ini
                    <input type="password" required value={passwordForm.data.current_password} onChange={e => passwordForm.setData('current_password', e.target.value)}/>
                    {passwordForm.errors.current_password && <span className="error">{passwordForm.errors.current_password}</span>}
                </label>

                <label className="field">
                    Password baru
                    <input type="password" required value={passwordForm.data.password} onChange={e => passwordForm.setData('password', e.target.value)}/>
                    {passwordForm.errors.password && <span className="error">{passwordForm.errors.password}</span>}
                </label>

                <label className="field">
                    Konfirmasi password baru
                    <input type="password" required value={passwordForm.data.password_confirmation} onChange={e => passwordForm.setData('password_confirmation', e.target.value)}/>
                </label>

                <button className="primary-action" disabled={passwordForm.processing}>
                    {passwordForm.processing ? 'Memperbarui…' : 'Perbarui password'}
                </button>
            </form>
        </div>
    </OwnerLayout>;
}
