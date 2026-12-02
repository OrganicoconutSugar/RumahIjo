import React from 'react';
import {Head, router} from '@inertiajs/react';
import OwnerLayout, {formatDateTime, OwnerIcon} from './OwnerLayout.jsx';

const auditFilters = [
    ['all', 'Semua'],
    ['payment', 'Pembayaran'],
    ['invoice', 'Tagihan'],
    ['tenant', 'Akun Penyewa'],
    ['profile', 'Biodata & KTP'],
    ['tenancy', 'Kontrak'],
    ['room', 'Kamar'],
    ['ticket', 'Tiket'],
    ['announcement', 'Pengumuman'],
    ['account', 'Keamanan Akun'],
];

export default function Audit({logs, activeFilter}) {
    function selectFilter(value) {
        router.get('/pemilik/audit', value === 'all' ? {} : {filter: value}, {preserveState: true, preserveScroll: true});
    }

    return <OwnerLayout page="audit" title="Log Audit Aktivitas" subtitle="Jejak perubahan sistem untuk transparansi operasional (tanpa menyimpan isi password atau NIK).">
        <Head title="Log Audit | Portal Pemilik"/>

        <section className="panel">
            <div className="panel-heading">
                <div className="panel-title-group">
                    <OwnerIcon name="tagihan" className="panel-title-icon"/>
                    <div>
                        <span className="eyebrow-label">CATATAN KEAMANAN & OPERASIONAL</span>
                        <h2>{logs.length} aktivitas terbaru</h2>
                    </div>
                </div>
            </div>

            <div className="owner-filter-bar">
                <div className="owner-chips">
                    {auditFilters.map(([val, label]) => (
                        <button type="button" key={val} className={activeFilter === val ? 'is-active' : ''} onClick={() => selectFilter(val)}>
                            {label}
                        </button>
                    ))}
                </div>
            </div>

            <div className="owner-table-wrap">
                <table className="owner-table">
                    <thead>
                        <tr>
                            <th>WAKTU</th>
                            <th>AKTOR</th>
                            <th>AKSI</th>
                            <th>TARGET</th>
                            <th>FIELD YANG DIUBAH</th>
                        </tr>
                    </thead>
                    <tbody>
                        {logs.map(log => <tr key={log.id}>
                            <td style={{whiteSpace: 'nowrap'}}>{formatDateTime(log.created_at)}</td>
                            <td>
                                <strong>{log.actor_name}</strong>
                                {log.actor_role && <div className="owner-inline-note">{log.actor_role === 'owner' ? 'Pemilik' : 'Penyewa'}</div>}
                            </td>
                            <td><strong>{log.action}</strong></td>
                            <td>{log.subject_type} #{log.subject_id}</td>
                            <td>
                                {log.changed_fields.length > 0 ? <div className="owner-audit-fields">
                                    {log.changed_fields.map(field => <code key={field}>{field}</code>)}
                                </div> : <span className="muted-note">—</span>}
                            </td>
                        </tr>)}
                        {logs.length === 0 && <tr><td colSpan="5" className="owner-empty">Belum ada catatan audit pada kategori ini.</td></tr>}
                    </tbody>
                </table>
            </div>
        </section>
    </OwnerLayout>;
}
