import React, {useMemo, useState} from 'react';
import {Link} from '@inertiajs/react';
import UtilityUsageChart, {utilityBreakdown} from './UtilityUsageChart.jsx';
import {dateLabel, DueCountdownBadge, invoiceTitle, money, PaymentIcon, PaymentStatus, periodLabel} from './payment-ui.jsx';
import './payments.css';

const filters = [
    ['all', 'Semua'],
    ['unpaid', 'Belum dibayar'],
    ['pending', 'Verifikasi'],
    ['paid', 'Lunas'],
    ['overdue', 'Terlambat'],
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
    if (breakdown.lateFeeAmount > 0) {
        details.push(`Denda ${money(breakdown.lateFeeAmount)}`);
    }

    const isPayable = ['unpaid', 'overdue'].includes(invoice.status);
    const linkContent = <>
        <div className="invoice-row-title">
            <span className="invoice-row-icon"><PaymentIcon/></span>
            <div>
                <strong>{invoiceTitle(invoice)}</strong>
                <span>{periodLabel(invoice.period_start)} <em>· {invoice.number}</em></span>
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
    const outstanding = useMemo(() => invoices.filter(invoice => ['unpaid', 'pending', 'overdue'].includes(invoice.status)), [invoices]);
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
    const next = [...outstanding].sort((a, b) => a.due_date.localeCompare(b.due_date))[0];
    const paid = invoices.filter(invoice => invoice.status === 'paid');
    const list = useMemo(() => invoices.filter(invoice => (
        filter === 'all' || invoice.status === filter
    ) && `${invoice.number} ${periodLabel(invoice.period_start)} ${invoiceTitle(invoice)} ${Number(invoice.late_fee_amount || 0) > 0 ? 'denda tunggakan' : ''} ${invoice.type === 'rent' ? 'sewa kamar bulanan air listrik utilitas' : invoice.type === 'water' ? 'tagihan air tunggakan' : 'deposit'}`.toLowerCase().includes(query.toLowerCase().trim())), [invoices, filter, query]);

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

        if (next && ['rent', 'water'].includes(next.type)) {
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

    return <div className="payments-page">
        <div className="finance-overview">
            <section className="finance-focus">
                <div className="finance-focus-top">
                    <div>
                        <span className="pay-eyebrow">{next ? 'TAGIHAN YANG PERLU DIPERHATIKAN' : 'PEMBAYARAN SEWAMU'}</span>
                        <div className="finance-focus-headline">
                            <h2>{canBatch ? money(payableTotal) : (next ? money(next.amount) : 'Semua sudah beres.')}</h2>
                            {canBatch
                                ? <PaymentStatus status={overdue.length ? 'overdue' : 'unpaid'}/>
                                : next
                                    ? <PaymentStatus status={next.status}/>
                                    : <PaymentStatus status="paid"/>}
                            {canBatch
                                ? <DueCountdownBadge dueDate={payable[0].due_date} status={payable[0].status}/>
                                : next && <DueCountdownBadge dueDate={next.due_date} status={next.status}/>}
                        </div>
                        <p className="finance-focus-sub">
                            {canBatch
                                ? `${payable.length} tagihan belum lunas · paling awal jatuh tempo ${dateLabel(payable[0].due_date)}`
                                : next
                                    ? `${invoiceTitle(next)} · ${periodLabel(next.period_start)} · jatuh tempo ${dateLabel(next.due_date)}`
                                    : 'Tidak ada tagihan yang belum lunas saat ini.'}
                        </p>
                    </div>
                    <PaymentIcon kind="pembayaran"/>
                </div>

                {focusCells.length > 0 && <div className="finance-focus-strip" role="list" aria-label="Ringkasan komponen tagihan">
                    {focusCells.map(cell => <div key={cell.label} className={`finance-focus-cell is-${cell.tone}`} role="listitem">
                        <span>{cell.label}</span>
                        <strong>{money(cell.amount)}</strong>
                        <small>{cell.meta}</small>
                    </div>)}
                </div>}

                <div className="finance-focus-bottom">
                    {canBatch ? <>
                        {overdue.length > 0 && currentUnpaid.length > 0
                            ? <Link href={overdueHref} className="finance-secondary-link">Bayar tunggakan saja ({money(overdueTotal)})</Link>
                            : <span className="pay-muted">1 kali scan QRIS untuk semua tagihan</span>}
                        <Link href={allPayableHref} className="pay-button">Bayar semua sekaligus</Link>
                    </> : next ? <>
                        <span className="pay-muted">Jatuh tempo {dateLabel(next.due_date)}</span>
                        <Link href={`/penyewa/pembayaran/${next.id}`} className="pay-button">{next.status === 'pending' ? 'Lihat status' : 'Lihat & bayar'}</Link>
                    </> : <span className="pay-muted">Semua tagihan sudah terbayar.</span>}
                </div>
            </section>
            <section className="finance-guide">
                <span className="pay-eyebrow">BAYAR DENGAN QRIS</span>
                <h2>Tiga langkah, lebih tenang.</h2>
                <ol>
                    <li><span>1</span><div><strong>Pilih tagihan & cek rincian</strong><p>Bisa bayar satuan atau centang beberapa tagihan untuk dibayar sekaligus.</p></div></li>
                    <li><span>2</span><div><strong>Bayar & kirim 1 bukti</strong><p>Pindai QRIS dengan nominal otomatis, lalu unggah bukti pembayaran.</p></div></li>
                    <li><span>3</span><div><strong>Tunggu verifikasi</strong><p>Semua tagihan terpilih otomatis lunas setelah disetujui pemilik.</p></div></li>
                </ol>
            </section>
        </div>

        <UtilityUsageChart invoices={invoices}/>

        <div className="finance-totals" aria-label="Ringkasan status tagihan">
            <article className="finance-total-card outstanding">
                <PaymentIcon kind="tagihan" className="finance-total-icon"/>
                <div>
                    <span>Belum lunas</span>
                    <strong>{money(outstanding.reduce((sum, invoice) => sum + Number(invoice.amount), 0))}</strong>
                    <small>{outstanding.length} tagihan perlu diperhatikan</small>
                </div>
            </article>
            <article className="finance-total-card pending">
                <PaymentIcon kind="kalender" className="finance-total-icon"/>
                <div>
                    <span>Menunggu verifikasi</span>
                    <strong>{invoices.filter(invoice => invoice.status === 'pending').length}<em> tagihan</em></strong>
                    <small>Bukti sedang diperiksa</small>
                </div>
            </article>
            <article className="finance-total-card paid">
                <PaymentIcon kind="dashboard" className="finance-total-icon"/>
                <div>
                    <span>Tagihan lunas</span>
                    <strong>{paid.length}<em> tagihan</em></strong>
                    <small>Dari seluruh riwayat</small>
                </div>
            </article>
        </div>

        <section className="finance-history">
            <div className="finance-history-heading">
                <div><span className="pay-eyebrow">CATATAN SEWAMU</span><h2>Tagihan & riwayat</h2></div>
                <label className="pay-search"><span className="sr-only">Cari nomor atau periode tagihan</span><input type="search" placeholder="Cari nomor / periode…" value={query} onChange={event => setQuery(event.target.value)}/></label>
            </div>
            <div className="pay-filters" aria-label="Filter status tagihan">{filters.map(([value, label]) => <button type="button" key={value} aria-pressed={filter === value} className={filter === value ? 'selected' : ''} onClick={() => setFilter(value)}>{label}<span>{invoices.filter(invoice => value === 'all' || invoice.status === value).length}</span></button>)}</div>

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
                <span>TAGIHAN</span><span>JATUH TEMPO</span><span>NOMINAL</span><span>STATUS</span>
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
    </div>;
}
