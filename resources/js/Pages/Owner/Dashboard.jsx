import React from 'react';
import {Head, Link} from '@inertiajs/react';
import OwnerLayout, {formatDateTime, money, OwnerIcon, StatusBadge} from './OwnerLayout.jsx';

export default function Dashboard({metrics, pendingPayments, recentTickets, recentAudits}) {
    return <OwnerLayout page="dashboard">
        <Head title="Dashboard Pemilik | RumahIjo"/>

        <div className="section-intro">
            <div>
                <span className="eyebrow-label">RINGKASAN OPERASIONAL</span>
                <h2>Kondisi kost hari ini.</h2>
                <p>Pantau kamar aktif, bukti QRIS yang menunggu pemeriksaan, tagihan penyewa, dan laporan masuk.</p>
            </div>
            <span className="section-date">{new Date().toLocaleDateString('id-ID', {day: 'numeric', month: 'long', year: 'numeric'})}</span>
        </div>

        <div className="overview-grid">
            <Link className="overview-bill overview-card-link" href="/pemilik/pembayaran">
                <div className="overview-top">
                    <div>
                        <span className="eyebrow-label">VERIFIKASI QRIS</span>
                        <h3>{metrics.pending_payments_count}<span className="overview-unit"> bukti</span></h3>
                        <p>{metrics.pending_payments_count > 0 ? `Senilai ${money(metrics.pending_payments_total)} menunggu dicek` : 'Tidak ada bukti transfer yang mengantre.'}</p>
                    </div>
                    <OwnerIcon name="pembayaran" className="overview-icon"/>
                </div>
                <div className="overview-bottom">
                    <StatusBadge status={metrics.pending_payments_count > 0 ? 'pending' : 'paid'}>
                        {metrics.pending_payments_count > 0 ? 'Perlu dicek' : 'Terkendali'}
                    </StatusBadge>
                    <span className="overview-action-label">Periksa bukti</span>
                </div>
            </Link>

            <Link className="overview-room overview-card-link" href="/pemilik/kamar">
                <div className="overview-top">
                    <div>
                        <span className="eyebrow-label">OKUPANSI KAMAR</span>
                        <h3>{metrics.rooms_occupied}<span className="overview-unit"> / {metrics.rooms_total} terisi</span></h3>
                        <p>{metrics.rooms_available} kamar kosong{metrics.rooms_maintenance > 0 ? ` · ${metrics.rooms_maintenance} perawatan` : ''}</p>
                    </div>
                    <OwnerIcon name="kamar" className="overview-icon"/>
                </div>
                <div className="overview-bottom">
                    <span className="muted-note">Sinkron ke landing page</span>
                    <span className="overview-action-label">Kelola kamar</span>
                </div>
            </Link>

            <Link className="overview-duration overview-card-link" href="/pemilik/pembayaran">
                <div className="overview-top">
                    <div>
                        <span className="eyebrow-label">TAGIHAN BELUM LUNAS</span>
                        <h3>{money(metrics.outstanding_total)}</h3>
                        <p>{metrics.outstanding_count} tagihan aktif{metrics.overdue_count > 0 ? ` · ${metrics.overdue_count} terlambat` : ''}</p>
                    </div>
                    <OwnerIcon name="tagihan" className="overview-icon"/>
                </div>
                <div className="overview-bottom">
                    <span className="overview-action-label">Kelola tagihan</span>
                </div>
            </Link>

            <Link className="overview-tickets overview-card-link" href="/pemilik/tiket">
                <div className="overview-top">
                    <div>
                        <span className="eyebrow-label">TIKET PENYEWA</span>
                        <h3>{metrics.active_tickets_count}<span className="overview-unit"> aktif</span></h3>
                        <p>{metrics.active_tickets_count > 0 ? 'Ada tiket terbuka / sedang dikerjakan' : 'Semua tiket sudah tertangani'}</p>
                    </div>
                    <OwnerIcon name="tiket" className="overview-icon"/>
                </div>
                <div className="overview-bottom">
                    <span className="overview-action-label">Lihat tiket</span>
                </div>
            </Link>
        </div>

        <div className="owner-grid-equal" style={{marginTop: 18}}>
            <section className="panel">
                <div className="panel-heading">
                    <div className="panel-title-group">
                        <OwnerIcon name="pembayaran" className="panel-title-icon"/>
                        <div>
                            <span className="eyebrow-label">ANTREAN PEMBAYARAN</span>
                            <h2>Menunggu verifikasi</h2>
                        </div>
                    </div>
                    <Link href="/pemilik/pembayaran">Semua pembayaran</Link>
                </div>
                {pendingPayments.length === 0 ? <p className="owner-empty">Belum ada bukti pembayaran yang menunggu verifikasi.</p> : pendingPayments.map(item => (
                    <Link className="list-row list-row-link" href="/pemilik/pembayaran" key={item.id}>
                        <div>
                            <strong>{item.tenant_name}{item.room_number ? ` · Kamar ${item.room_number}` : ''}</strong>
                            <p>{item.invoice_count > 1 ? `Gabungan ${item.invoice_count} tagihan` : item.numbers} · {formatDateTime(item.submitted_at)}</p>
                        </div>
                        <div className="row-end">
                            <strong>{money(item.gross_amount)}</strong>
                            <span className="text-link" style={{marginTop: 0}}>Periksa</span>
                        </div>
                    </Link>
                ))}
            </section>

            <section className="panel">
                <div className="panel-heading">
                    <div className="panel-title-group">
                        <OwnerIcon name="tiket" className="panel-title-icon"/>
                        <div>
                            <span className="eyebrow-label">KOMUNIKASI PENYEWA</span>
                            <h2>Tiket perlu ditangani</h2>
                        </div>
                    </div>
                    <Link href="/pemilik/tiket">Semua tiket</Link>
                </div>
                {recentTickets.length === 0 ? <p className="owner-empty">Tidak ada tiket aktif saat ini.</p> : recentTickets.map(ticket => (
                    <Link className="list-row list-row-link" href={`/pemilik/tiket/${ticket.id}`} key={ticket.id}>
                        <div>
                            <strong>{ticket.subject}</strong>
                            <p>{ticket.tenant_name} · {ticket.category} · {ticket.priority === 'tinggi' ? 'Prioritas tinggi' : 'Normal'}</p>
                        </div>
                        <StatusBadge status={ticket.status}/>
                    </Link>
                ))}
            </section>
        </div>

        <section className="panel" style={{marginTop: 16}}>
            <div className="panel-heading">
                <div className="panel-title-group">
                    <OwnerIcon name="tagihan" className="panel-title-icon"/>
                    <div>
                        <span className="eyebrow-label">JEJAK AKTIVITAS</span>
                        <h2>Audit terbaru</h2>
                    </div>
                </div>
                <Link href="/pemilik/audit">Buka log lengkap</Link>
            </div>
            {recentAudits.length === 0 ? <p className="owner-empty">Belum ada aktivitas yang tercatat.</p> : recentAudits.map(log => (
                <div className="list-row" key={log.id}>
                    <div>
                        <strong>{log.action}</strong>
                        <p>Oleh {log.actor_name} · {log.subject_type} #{log.subject_id}</p>
                    </div>
                    <span className="muted-note">{formatDateTime(log.created_at)}</span>
                </div>
            ))}
        </section>
    </OwnerLayout>;
}
