import React from 'react';
import {Head, router} from '@inertiajs/react';
import OwnerLayout, {formatDateTime} from './OwnerLayout.jsx';
import {PanelTitle} from '../PortalUI.jsx';
import {activityNames} from './activityNames.js';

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

    return <OwnerLayout page="audit">
        <Head title="Log Audit | Portal Pemilik"/>

        <section className="panel">
            <div className="panel-heading">
                <PanelTitle icon="tagihan">Riwayat aktivitas</PanelTitle>
                <select aria-label="Kategori aktivitas" className="compact-select" value={activeFilter || 'all'} onChange={e => selectFilter(e.target.value)}>
                    {auditFilters.map(([value, label]) => <option key={value} value={value}>{value === 'all' ? 'Semua kategori' : label}</option>)}
                </select>
            </div>
            <div className="activity-log">
                {logs.map(log => <details key={log.id}>
                    <summary>
                        <time dateTime={log.created_at}>{formatDateTime(log.created_at)}</time>
                        <strong>{activityNames[log.action] || log.action}</strong>
                        <span>{log.actor_name}{log.actor_role && (log.actor_role === 'owner' ? ' · Pemilik' : ' · Penyewa')}</span>
                    </summary>
                    <div className="log-detail">
                        <span>{log.subject_type} #{log.subject_id} · {log.action}</span>
                        {log.changed_fields.length > 0 && <p>Data yang diubah — {log.changed_fields.join(', ')}</p>}
                    </div>
                </details>)}
                {logs.length === 0 && <p className="owner-empty">Belum ada aktivitas di kategori ini.</p>}
            </div>
        </section>
    </OwnerLayout>;
}
