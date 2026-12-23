import React from 'react';
import {buildOwnerWhatsAppReminderUrl, daysUntilDue, dueCountdown} from './due-countdown.js';
export {buildOwnerWhatsAppReminderUrl, daysUntilDue, dueCountdown};
export const money = value => 'Rp'+Number(value||0).toLocaleString('id-ID');
export const dateLabel = value => value ? new Date(value.slice(0,10)+'T12:00:00Z').toLocaleDateString('id-ID',{day:'numeric',month:'short',year:'numeric',timeZone:'UTC'}) : '—';
export const periodLabel = value => value ? new Date(value.slice(0,10)+'T12:00:00Z').toLocaleDateString('id-ID',{month:'long',year:'numeric',timeZone:'UTC'}) : '—';
export const statusLabels={unpaid:'Belum dibayar',pending:'Menunggu verifikasi',paid:'Lunas',overdue:'Terlambat',cancelled:'Dibatalkan',failed:'Gagal / ditolak',expired:'Kedaluwarsa'};
export function invoiceTitle(invoice) {
    if (invoice?.type === 'water') {
        return Number(invoice?.late_fee_amount || 0) > 0 ? 'Tunggakan air' : 'Tagihan air';
    }
    if (invoice?.type === 'electricity') {
        return Number(invoice?.late_fee_amount || 0) > 0 ? 'Tunggakan listrik' : 'Tagihan listrik';
    }
    if (invoice?.type === 'rent') {
        const hasUtilities = Number(invoice?.water_amount || 0) > 0 || Number(invoice?.electricity_amount || 0) > 0;
        return hasUtilities ? 'Sewa kamar + utilitas' : 'Sewa bulanan kost';
    }
    return 'Deposit';
}
export function PaymentIcon({kind='tagihan',className=''}) {return <span className={`icon-3d icon-${kind} ${className}`} aria-hidden="true"/>;}
export function PaymentStatus({status}) {
    const tone = status === 'failed' ? 'rejected' : status;
    return <span className={'badge ' + tone}>{statusLabels[status] || status}</span>;
}
export function DueCountdownBadge({dueDate, status, className = ''}) {
    const info = dueCountdown(dueDate, status);
    if (!info) {
        return null;
    }

    return <span className={`due-countdown-pill is-${info.tone} ${className}`.trim()}>{info.text}</span>;
}
