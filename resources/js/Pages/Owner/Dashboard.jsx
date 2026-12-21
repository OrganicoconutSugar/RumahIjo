import React from 'react';
import {Head, Link} from '@inertiajs/react';
import OwnerLayout, {formatDate, formatDateTime, money, OwnerIcon, StatusBadge, statusLabels} from './OwnerLayout.jsx';
import {RoomOverview} from '../DashboardOverview.jsx';
import {activityNames} from './activityNames.js';

function Occupancy({rooms, metrics}) {
    const floors = new Map();
    for (const room of rooms) {
        if (!floors.has(room.floor)) floors.set(room.floor, []);
        floors.get(room.floor).push(room);
    }

    return <RoomOverview
        title={metrics.rooms_total ? <>{metrics.rooms_occupied} <span>dari {metrics.rooms_total} kamar terisi</span></> : 'Belum ada kamar aktif'}
        description={<div className="room-legend">
            <span className="occupied">Terisi</span>
            <span className="available">{metrics.rooms_available} kosong</span>
            {metrics.rooms_maintenance > 0 && <span className="maintenance">{metrics.rooms_maintenance} perawatan</span>}
        </div>}
        href="/pemilik/kamar"
        action="Kelola kamar"
    >
        {rooms.length > 0 && <div className="room-floors">
            {Array.from(floors, ([floor, units]) => <div className="home-floor" key={floor}>
                <h3>Lantai {floor}</h3>
                <ul>
                    {units.map(room => <li key={room.number} className={room.status} title={`Kamar ${room.number} · ${statusLabels[room.status]}`}>
                        {room.number}<span className="home-sr"> {statusLabels[room.status]}</span>
                    </li>)}
                </ul>
            </div>)}
        </div>}
    </RoomOverview>;
}

function OwnerBalance({metrics, overdueInvoices}) {
    const invoiceTypes = {rent: 'Sewa', water: 'Air', deposit: 'Deposit'};
    return <section className="home-finance">
        <h2><OwnerIcon name="pembayaran"/>Tagihan belum lunas</h2>
        <div className="home-balance">
            <div>
                <strong className="home-amount">{money(metrics.outstanding_total)}</strong>
                <p>{metrics.outstanding_count} tagihan{metrics.overdue_count > 0 && <strong className="home-warning"> · {metrics.overdue_count} lewat jatuh tempo</strong>}</p>
            </div>
            <Link className="home-button" href="/pemilik/pembayaran#owner-invoice-book">Buka tagihan</Link>
        </div>
        {overdueInvoices.length > 0 && <div className="home-overdue">
            <h3>{metrics.overdue_count > overdueInvoices.length ? 'Tiga tunggakan terlama' : 'Tunggakan'}</h3>
            {overdueInvoices.map(invoice => <div className="home-line" key={invoice.id}>
                <span>Kamar {invoice.room_number} · {invoiceTypes[invoice.type] || 'Tagihan'}</span>
                <time dateTime={invoice.due_date}>Jatuh tempo {formatDate(invoice.due_date)}</time>
                <strong>{money(invoice.amount)}</strong>
            </div>)}
        </div>}
    </section>;
}

function OwnerTasks({metrics, pendingPayments, recentTickets}) {
    return <>
        <section className="home-queue">
            <div className="home-line">
                <h2><OwnerIcon name="tagihan"/>Verifikasi pembayaran</h2>
                {pendingPayments.length > 0 && <Link className="home-link" href="/pemilik/pembayaran">Periksa</Link>}
            </div>
            {pendingPayments.length ? <>
                <p>{metrics.pending_payments_count} pembayaran senilai {money(metrics.pending_payments_total)} menunggu verifikasi.</p>
                {pendingPayments.map(item => <Link href="/pemilik/pembayaran" className="home-entry" key={item.id}>
                    <span>
                        <strong>{item.tenant_name}{item.room_number && ` · Kamar ${item.room_number}`}</strong>
                        <span className="home-meta">{item.invoice_count > 1 ? `Gabungan ${item.invoice_count} tagihan` : item.numbers} · {formatDateTime(item.submitted_at)}</span>
                    </span>
                    <strong>{money(item.gross_amount)}</strong>
                </Link>)}
            </> : <p>Tidak ada pembayaran yang perlu diperiksa.</p>}
        </section>
        <section className="home-queue">
            <div className="home-line">
                <h2><OwnerIcon name="tiket"/>Tiket penyewa{metrics.active_tickets_count > 0 && ` (${metrics.active_tickets_count})`}</h2>
                <Link className="home-link" href="/pemilik/tiket">Semua tiket</Link>
            </div>
            {recentTickets.length === 0 && <p>Tidak ada tiket aktif.</p>}
            {recentTickets.map(ticket => <Link href={`/pemilik/tiket/${ticket.id}`} className="home-entry" key={ticket.id}>
                <span>
                    <strong>{ticket.subject}</strong>
                    <span className="home-meta">{ticket.tenant_name} · {ticket.category}{ticket.priority === 'tinggi' && <strong className="home-warning"> · Prioritas tinggi</strong>}</span>
                </span>
                <StatusBadge status={ticket.status}/>
            </Link>)}
        </section>
    </>;
}

function Activity({logs}) {
    return <section className="home-panel home-activity">
        <div className="home-line">
            <h2>Aktivitas terbaru</h2>
            <Link className="home-link" href="/pemilik/audit">Log audit</Link>
        </div>
        {!logs.length && <p>Belum ada aktivitas tercatat.</p>}
        <ol>
            {logs.map(log => <li key={log.id}>
                <time>{formatDateTime(log.created_at)}</time>
                <h3>{activityNames[log.action] || 'Aktivitas tercatat di log audit'}</h3>
                <span>{log.actor_name ?? 'Sistem'}</span>
            </li>)}
        </ol>
    </section>;
}

export default function Dashboard({metrics, rooms, overdueInvoices, pendingPayments, recentTickets, recentAudits}) {
    return <OwnerLayout page="dashboard">
        <Head title="Dashboard Pemilik | RumahIjo"/>
        <div className="home-layout">
            <Occupancy rooms={rooms} metrics={metrics}/>
            <div className="home-panel home-operations">
                <OwnerBalance metrics={metrics} overdueInvoices={overdueInvoices}/>
                <OwnerTasks metrics={metrics} pendingPayments={pendingPayments} recentTickets={recentTickets}/>
            </div>
            <Activity logs={recentAudits}/>
        </div>
    </OwnerLayout>;
}
