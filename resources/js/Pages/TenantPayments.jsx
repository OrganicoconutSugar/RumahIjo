import React, {useMemo, useState} from 'react';
import {Link} from '@inertiajs/react';
import UtilityUsageChart, {utilityBreakdown} from './UtilityUsageChart.jsx';
import {dateLabel, DueCountdownBadge, invoiceTitle, money, PaymentIcon, PaymentStatus, periodLabel} from './payment-ui.jsx';
import {StatusFilters, PanelTitle, PortalSummary} from './PortalUI.jsx';
import './payments.css';

const filters = [
    ['all', 'Semua'],
    ['overdue', 'Terlambat'],
    ['unpaid', 'Belum dibayar'],
    ['pending', 'Verifikasi'],
    ['paid', 'Lunas'],
];

function InvoiceRow({invoice, selectable, checked, onToggle}) {
    const breakdown = utilityBreakdown(invoice);
    const details = [];
    if (invoice.type === 'rent' && (breakdown.waterAmount > 0 || breakdown.electricityAmount > 0 || breakdown.lateFeeAmount > 0)) {
        if (breakdown.rentAmount > 0 && breakdown.lateFeeAmount > 0 && breakdown.waterAmount === 0 && breakdown.electricityAmount === 0) {
            details.push(`Pokok ${money(breakdown.rentAmount)}`);
        }
        if (breakdown.waterAmount > 0) details.push(`Air ${money(breakdown.waterAmount)}`);
        if (breakdown.electricityAmount > 0) details.push(`Listrik ${money(breakdown.electricityAmount)}`);
    }
    if (invoice.type === 'water' && breakdown.lateFeeAmount > 0) {
        details.push(`Air ${money(breakdown.waterAmount)}`);
    }
    if (invoice.type === 'electricity' && breakdown.lateFeeAmount > 0) {
        details.push(`Listrik ${money(breakdown.electricityAmount)}`);
    }
    if (breakdown.lateFeeAmount > 0) {
        details.push(`Denda ${money(breakdown.lateFeeAmount)}`);
    }

    const isPayable = ['unpaid', 'overdue'].includes(invoice.status);
    const linkContent = <>
        <div className="invoice-row-title">
            <div>
                <strong>{invoiceTitle(invoice)}</strong>
                <span>{periodLabel(invoice.period_start)} <em>{invoice.number}</em></span>
                {details.length > 0 && <small>{details.join(' · ')}</small>}
            </div>
        </div>
        <span className="invoice-row-date">
            {dateLabel(invoice.due_date)}
            <DueCountdownBadge dueDate={invoice.due_date} status={invoice.status} className="is-compact"/>
        </span>
        <strong className="invoice-row-amount">{money(invoice.amount)}</strong>
        <PaymentStatus status={invoice.status}/>
    </>;

    if (!selectable) {
        return <Link className="invoice-table-row" href={`/penyewa/pembayaran/${invoice.id}`}>{linkContent}</Link>;
    }

    return <div className={`invoice-row-wrap ${checked ? 'is-selected' : ''}`}>
        <label className={`invoice-check ${isPayable ? '' : 'is-disabled'}`}>
            <input
                type="checkbox"
                checked={checked}
                disabled={!isPayable}
                onChange={() => onToggle(invoice.id)}
                aria-label={`Pilih ${invoiceTitle(invoice)} ${periodLabel(invoice.period_start)}`}
            />
        </label>
        <Link className="invoice-table-row" href={`/penyewa/pembayaran/${invoice.id}`}>{linkContent}</Link>
    </div>;
}

export default function TenantPayments({invoices}) {
    const [filter, setFilter] = useState('all');
    const [query, setQuery] = useState('');
    const pending = useMemo(() => invoices.filter(invoice => invoice.status === 'pending').sort((a, b) => a.due_date.localeCompare(b.due_date)), [invoices]);
    const payable = useMemo(() => invoices.filter(invoice => ['unpaid', 'overdue'].includes(invoice.status)).sort((a, b) => a.due_date.localeCompare(b.due_date)), [invoices]);
    const overdue = useMemo(() => payable.filter(invoice => invoice.status === 'overdue'), [payable]);
    const currentUnpaid = useMemo(() => payable.filter(invoice => invoice.status === 'unpaid'), [payable]);
    const overdueTotal = useMemo(() => overdue.reduce((sum, invoice) => sum + Number(invoice.amount || 0), 0), [overdue]);
    const overdueLateFee = useMemo(() => overdue.reduce((sum, invoice) => sum + Number(invoice.late_fee_amount || 0), 0), [overdue]);
    const currentUnpaidTotal = useMemo(() => currentUnpaid.reduce((sum, invoice) => sum + Number(invoice.amount || 0), 0), [currentUnpaid]);
    const canBatch = payable.length > 1;
    const [selectedIds, setSelectedIds] = useState(() => payable.map(invoice => invoice.id));
    const payableIdSet = useMemo(() => new Set(payable.map(invoice => invoice.id)), [payable]);
    const activeSelectedIds = useMemo(() => selectedIds.filter(id => payableIdSet.has(id)), [selectedIds, payableIdSet]);
    const selectedInvoices = useMemo(() => payable.filter(invoice => activeSelectedIds.includes(invoice.id)), [payable, activeSelectedIds]);
    const selectedTotal = useMemo(() => selectedInvoices.reduce((sum, invoice) => sum + Number(invoice.amount || 0), 0), [selectedInvoices]);
    const payableTotal = useMemo(() => payable.reduce((sum, invoice) => sum + Number(invoice.amount || 0), 0), [payable]);
    const next = payable[0] || pending[0];
    const list = useMemo(() => invoices.filter(invoice => (
        filter === 'all' || invoice.status === filter
    ) && `${invoice.number} ${periodLabel(invoice.period_start)} ${invoiceTitle(invoice)} ${Number(invoice.late_fee_amount || 0) > 0 ? 'denda tunggakan' : ''} ${invoice.type === 'rent' ? 'sewa kamar bulanan air listrik utilitas' : invoice.type === 'water' ? 'tagihan air tunggakan' : invoice.type === 'electricity' ? 'tagihan listrik tunggakan' : 'deposit'}`.toLowerCase().includes(query.toLowerCase().trim())), [invoices, filter, query]);

    function toggleInvoice(id) {
        setSelectedIds(current => {
            const valid = current.filter(item => payableIdSet.has(item));
            return valid.includes(id) ? valid.filter(item => item !== id) : [...valid, id];
        });
    }

    const allPayableHref = `/penyewa/pembayaran/gabungan?ids=${payable.map(invoice => invoice.id).join(',')}`;
    const overdueHref = overdue.length === 1
        ? `/penyewa/pembayaran/${overdue[0].id}`
        : `/penyewa/pembayaran/gabungan?ids=${overdue.map(invoice => invoice.id).join(',')}`;
    const selectedCheckoutHref = selectedInvoices.length === 1
        ? `/penyewa/pembayaran/${selectedInvoices[0].id}`
        : `/penyewa/pembayaran/gabungan?ids=${selectedInvoices.map(invoice => invoice.id).join(',')}`;

    const focusCells = useMemo(() => {
        if (canBatch) {
            if (overdue.length > 0 && currentUnpaid.length > 0) {
                return [
                    {
                        tone: 'overdue',
                        label: `Tunggakan (${overdue.length} tagihan)`,
                        amount: overdueTotal,
                        meta: overdueLateFee > 0 ? `Termasuk denda ${money(overdueLateFee)}` : `Jatuh tempo ${dateLabel(overdue[0].due_date)}`,
                    },
                    {
                        tone: 'unpaid',
                        label: `Tagihan baru (${currentUnpaid.length} tagihan)`,
                        amount: currentUnpaidTotal,
                        meta: `Jatuh tempo ${dateLabel(currentUnpaid[0].due_date)}`,
                    },
                ];
            }

            const totals = payable.reduce((acc, inv) => {
                const b = utilityBreakdown(inv);
                return {
                    rent: acc.rent + b.rentAmount,
                    utility: acc.utility + b.waterAmount + b.electricityAmount,
                    lateFee: acc.lateFee + b.lateFeeAmount,
                };
            }, {rent: 0, utility: 0, lateFee: 0});

            return [
                totals.rent > 0 ? {tone: 'neutral', label: 'Sewa kost', amount: totals.rent, meta: `${payable.filter(i => i.type === 'rent').length} tagihan`} : null,
                totals.utility > 0 ? {tone: 'neutral', label: 'Air & utilitas', amount: totals.utility, meta: 'Pemakaian tercatat'} : null,
                totals.lateFee > 0 ? {tone: 'overdue', label: 'Denda keterlambatan', amount: totals.lateFee, meta: 'Akumulasi denda'} : null,
            ].filter(Boolean);
        }

        if (next && ['rent', 'water', 'electricity'].includes(next.type)) {
            const b = utilityBreakdown(next);
            return [
                b.rentAmount > 0 ? {tone: 'neutral', label: 'Sewa kost', amount: b.rentAmount, meta: periodLabel(next.period_start)} : null,
                b.waterAmount > 0 ? {tone: 'neutral', label: 'Air', amount: b.waterAmount, meta: b.waterUsage !== null ? `${b.waterUsage.toLocaleString('id-ID')} m³` : 'Tagihan air'} : null,
                b.electricityAmount > 0 ? {tone: 'neutral', label: 'Listrik', amount: b.electricityAmount, meta: b.electricityUsage !== null ? `${b.electricityUsage.toLocaleString('id-ID')} kWh` : 'Tagihan listrik'} : null,
                b.lateFeeAmount > 0 ? {tone: 'overdue', label: 'Denda', amount: b.lateFeeAmount, meta: 'Keterlambatan'} : null,
            ].filter(Boolean);
        }

        return [];
    }, [canBatch, overdue, overdueTotal, overdueLateFee, currentUnpaid, currentUnpaidTotal, payable, next]);

    const action = canBatch
        ? <Link href={allPayableHref} className="primary-action">Bayar semua</Link>
        : next && <Link href={`/penyewa/pembayaran/${next.id}`} className="primary-action">
            {next.status === 'pending' ? 'Lihat status' : 'Bayar tagihan'}
        </Link>;

    return <div className="payments-page page-stack">
        <div className="payment-summary">
            <PortalSummary icon="pembayaran" action={action} title={next ? <>
                {money(canBatch ? payableTotal : next.amount)}
                <PaymentStatus status={canBatch ? (overdue.length ? 'overdue' : 'unpaid') : next.status}/>
            </> : 'Tidak ada tagihan aktif'}>
                {next && <p>{canBatch
                    ? `${payable.length} tagihan · jatuh tempo terdekat ${dateLabel(next.due_date)}`
                    : `${invoiceTitle(next)} · ${periodLabel(next.period_start)} · jatuh tempo ${dateLabel(next.due_date)}`}</p>}
                {pending.length > 0 && (payable.length > 0 || pending.length > 1) && <p>{pending.length} tagihan menunggu verifikasi · {money(pending.reduce((sum, inv) => sum + Number(inv.amount), 0))}</p>}
                {overdue.length > 0 && currentUnpaid.length > 0 &&
                    <Link href={overdueHref} className="row-link">Bayar tunggakan saja ({money(overdueTotal)})</Link>}
            </PortalSummary>
            {focusCells.length > 0 && <dl className="cost-lines" aria-label="Rincian biaya">
                {focusCells.map(cell => <div key={cell.label}>
                    <dt>{cell.label} <span>{cell.meta}</span></dt>
                    <dd>{money(cell.amount)}</dd>
                </div>)}
            </dl>}
        </div>

        <section className="panel finance-history">
            <div className="panel-heading">
                <PanelTitle icon="tagihan">Tagihan & riwayat</PanelTitle>
                <input className="owner-search" aria-label="Cari tagihan" type="search" placeholder="Cari nomor atau periode…"
                    value={query} onChange={event => setQuery(event.target.value)}/>
            </div>
            <StatusFilters label="Filter status tagihan" items={invoices} options={filters} value={filter} onChange={setFilter}/>

            {canBatch && <div className="batch-toolbar" role="region" aria-label="Pilihan pembayaran sekaligus">
                <div className="batch-presets">
                    <button
                        type="button"
                        className={selectedInvoices.length === payable.length ? 'is-active' : ''}
                        onClick={() => setSelectedIds(payable.map(invoice => invoice.id))}
                    >
                        Pilih semua ({payable.length})
                    </button>
                    {overdue.length > 0 && overdue.length < payable.length && <button
                        type="button"
                        className={selectedInvoices.length === overdue.length && selectedInvoices.every(invoice => invoice.status === 'overdue') ? 'is-active' : ''}
                        onClick={() => setSelectedIds(overdue.map(invoice => invoice.id))}
                    >
                        Tunggakan saja ({overdue.length})
                    </button>}
                    {selectedInvoices.length > 0 && <button type="button" onClick={() => setSelectedIds([])}>Batal pilih</button>}
                </div>
                <div className="batch-actions">
                    <span className="batch-summary">
                        {selectedInvoices.length > 0
                            ? <><strong>{selectedInvoices.length} tagihan</strong> · {money(selectedTotal)}</>
                            : 'Centang tagihan untuk bayar sekaligus'}
                    </span>
                    {selectedInvoices.length > 0
                        ? <Link href={selectedCheckoutHref} className="pay-button batch-pay-button">
                            {selectedInvoices.length === 1 ? 'Bayar 1 tagihan' : `Bayar ${selectedInvoices.length} tagihan`}
                        </Link>
                        : <button type="button" className="pay-button batch-pay-button" disabled>Bayar pilihan</button>}
                </div>
            </div>}

            <div className={`invoice-table-head ${canBatch ? 'has-select' : ''}`}>
                {canBatch && <span className="invoice-head-check" aria-hidden="true"/>}
                <span>Tagihan</span><span>Jatuh tempo</span><span>Total</span><span>Status</span>
            </div>
            {list.map(invoice => <InvoiceRow
                invoice={invoice}
                key={invoice.id}
                selectable={canBatch}
                checked={activeSelectedIds.includes(invoice.id)}
                onToggle={toggleInvoice}
            />)}
            {!list.length && <div className="payment-empty"><PaymentIcon/><h3>{query ? 'Tidak ada tagihan yang cocok' : 'Belum ada tagihan di sini'}</h3><p>{query ? 'Coba nomor atau periode lain.' : 'Pilih status lain untuk melihat riwayatmu.'}</p><button type="button" className="pay-text-button" onClick={() => { setQuery(''); setFilter('all'); }}>Tampilkan semua tagihan</button></div>}
        </section>
        <UtilityUsageChart invoices={invoices}/>
    </div>;
}
