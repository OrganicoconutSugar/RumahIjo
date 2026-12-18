import React, {useMemo, useState} from 'react';
import {Head, router, useForm} from '@inertiajs/react';
import {buildOwnerWhatsAppReminderUrl, DueCountdownBadge, invoiceTitle, periodLabel} from '../payment-ui.jsx';
import OwnerLayout, {formatDate, formatDateTime, money, OwnerIcon, StatusBadge} from './OwnerLayout.jsx';

function PendingVerificationCard({payment}) {
    const [rejectOpen, setRejectOpen] = useState(false);
    const approveForm = useForm({decision: 'approve', note: ''});
    const rejectForm = useForm({decision: 'reject', note: ''});

    return <article className="owner-verify-card">
        <div>
            <div className="owner-verify-head">
                <div>
                    <span className="eyebrow-label">
                        {payment.is_batch ? `PEMBAYARAN GABUNGAN · ${payment.covered_invoices.length} TAGIHAN` : 'PEMBAYARAN SATUAN'}
                    </span>
                    <strong style={{display: 'block', fontSize: 15, marginTop: 4}}>
                        {payment.tenant_name}{payment.room_number ? ` · Kamar ${payment.room_number}` : ''}
                    </strong>
                    <div className="owner-inline-note">
                        ID #{payment.id} · {payment.order_id} · {formatDateTime(payment.submitted_at)}
                    </div>
                </div>
                <div className="owner-verify-amount">{money(payment.gross_amount)}</div>
            </div>

            <ul className="owner-covered-list">
                {payment.covered_invoices.map(inv => <li key={inv.id}>
                    <div>
                        <strong>{invoiceTitle(inv)} · {periodLabel(inv.period_start)}</strong>
                        <small>
                            {inv.number}
                            {inv.late_fee_amount > 0 ? ` · termasuk denda ${money(inv.late_fee_amount)}` : ''}
                        </small>
                    </div>
                    <strong>{money(inv.amount)}</strong>
                </li>)}
            </ul>

            <div className="owner-actions-row">
                <button
                    type="button"
                    className="primary-action"
                    style={{marginTop: 0}}
                    disabled={approveForm.processing || rejectForm.processing}
                    onClick={() => approveForm.post(`/pemilik/pembayaran/${payment.id}/verifikasi`, {preserveScroll: true})}
                >
                    {approveForm.processing ? 'Memproses…' : `Setujui (${money(payment.gross_amount)})`}
                </button>
                <button
                    type="button"
                    className="owner-danger-button"
                    onClick={() => setRejectOpen(!rejectOpen)}
                >
                    {rejectOpen ? 'Batal tolak' : 'Tolak bukti'}
                </button>
            </div>

            {rejectOpen && <form style={{marginTop: 12}} onSubmit={e => {
                e.preventDefault();
                rejectForm.post(`/pemilik/pembayaran/${payment.id}/verifikasi`, {preserveScroll: true});
            }}>
                <label className="field" style={{marginTop: 0}}>
                    Alasan penolakan (wajib diisi)
                    <input
                        required
                        value={rejectForm.data.note}
                        onChange={e => rejectForm.setData('note', e.target.value)}
                        placeholder="Contoh: Nominal bukti tidak sesuai atau gambar buram"
                    />
                    {rejectForm.errors.note && <span className="error">{rejectForm.errors.note}</span>}
                </label>
                <button className="owner-danger-button" style={{marginTop: 10}} disabled={rejectForm.processing}>
                    {rejectForm.processing ? 'Mengirim…' : 'Konfirmasi penolakan'}
                </button>
            </form>}
        </div>

        <div className="owner-proof-box">
            <span className="eyebrow-label">BUKTI TRANSFER</span>
            {payment.proof_url ? <>
                {payment.proof_is_image
                    ? <img className="owner-proof-image" src={payment.proof_url} alt={`Bukti pembayaran #${payment.id}`} loading="lazy" decoding="async"/>
                    : <p className="owner-inline-note">Berkas bukti berupa dokumen PDF.</p>}
                <a className="text-link" href={payment.proof_url} target="_blank" rel="noopener noreferrer">
                    {payment.proof_is_image ? 'Buka gambar penuh' : 'Buka PDF bukti'}
                </a>
            </> : <p className="owner-inline-note">Tanpa berkas bukti (simulasi lokal).</p>}
        </div>
    </article>;
}

function InvoiceEditForm({invoice, onDone}) {
    const form = useForm({
        action: 'update',
        due_date: invoice.due_date || '',
        rent_amount: invoice.rent_amount || 0,
        water_amount: invoice.water_amount || 0,
        water_usage_m3: invoice.water_usage_m3 ?? '',
        electricity_amount: invoice.electricity_amount || 0,
        electricity_usage_kwh: invoice.electricity_usage_kwh ?? '',
        late_fee_amount: invoice.late_fee_amount || 0,
        deposit_total: invoice.type === 'deposit' ? invoice.amount : 0,
    });

    const previewTotal = invoice.type === 'deposit'
        ? Number(form.data.deposit_total || 0)
        : (invoice.type === 'rent' ? Number(form.data.rent_amount || 0) : 0)
            + (['rent', 'water'].includes(invoice.type) ? Number(form.data.water_amount || 0) : 0)
            + (invoice.type === 'rent' ? Number(form.data.electricity_amount || 0) : 0)
            + (['rent', 'water'].includes(invoice.type) ? Number(form.data.late_fee_amount || 0) : 0);

    return <form className="owner-occupant-box" style={{marginTop: 8}} onSubmit={e => {
        e.preventDefault();
        form.patch(`/pemilik/tagihan/${invoice.id}`, {preserveScroll: true, onSuccess: onDone});
    }}>
        <div className="panel-heading">
            <strong>Koreksi {invoice.number}</strong>
            <strong>Total baru: {money(previewTotal)}</strong>
        </div>
        <div className="form-grid">
            <label className="field">Jatuh tempo<input type="date" required value={form.data.due_date} onChange={e => form.setData('due_date', e.target.value)}/></label>
            {invoice.type === 'deposit' && <label className="field">Nominal deposit (Rp)<input type="number" min="1000" required value={form.data.deposit_total} onChange={e => form.setData('deposit_total', e.target.value)}/></label>}
            {invoice.type === 'rent' && <label className="field">Sewa kost (Rp)<input type="number" min="0" value={form.data.rent_amount} onChange={e => form.setData('rent_amount', e.target.value)}/></label>}
            {['rent', 'water'].includes(invoice.type) && <>
                <label className="field">Air (Rp)<input type="number" min="0" value={form.data.water_amount} onChange={e => form.setData('water_amount', e.target.value)}/></label>
                <label className="field">Pemakaian air (m³)<input type="number" step="0.01" min="0" value={form.data.water_usage_m3} onChange={e => form.setData('water_usage_m3', e.target.value)}/></label>
            </>}
            {invoice.type === 'rent' && <>
                <label className="field">Listrik (Rp)<input type="number" min="0" value={form.data.electricity_amount} onChange={e => form.setData('electricity_amount', e.target.value)}/></label>
                <label className="field">Pemakaian listrik (kWh)<input type="number" step="0.01" min="0" value={form.data.electricity_usage_kwh} onChange={e => form.setData('electricity_usage_kwh', e.target.value)}/></label>
            </>}
            {['rent', 'water'].includes(invoice.type) && <label className="field">Denda keterlambatan (Rp)<input type="number" min="0" value={form.data.late_fee_amount} onChange={e => form.setData('late_fee_amount', e.target.value)}/></label>}
        </div>
        {Object.values(form.errors).map((err, i) => <p className="error" key={i}>{err}</p>)}
        <div className="owner-actions-row">
            <button className="primary-action" style={{marginTop: 0}} disabled={form.processing}>Simpan koreksi</button>
            <button type="button" className="secondary-action" onClick={onDone}>Tutup</button>
        </div>
    </form>;
}

function monthBounds(yearMonth, dueDay = 5) {
    const [year, month] = yearMonth.split('-').map(Number);
    const pad = n => String(n).padStart(2, '0');
    const lastDay = new Date(year, month, 0).getDate();
    const clampedDue = Math.min(Math.max(1, Number(dueDay) || 5), lastDay);

    return {
        period_start: `${year}-${pad(month)}-01`,
        period_end: `${year}-${pad(month)}-${pad(lastDay)}`,
        due_date: `${year}-${pad(month)}-${pad(clampedDue)}`,
    };
}

function addMonths(yearMonth, delta) {
    const [year, month] = yearMonth.split('-').map(Number);
    const date = new Date(year, month - 1 + delta, 1);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

function shortMonthLabel(yearMonth) {
    const [year, month] = yearMonth.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, 15)).toLocaleDateString('id-ID', {
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });
}

function SimpleInvoiceCreator({activeTenancies, invoices, onJumpToEdit}) {
    const now = new Date();
    const thisMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
    const nextMonth = addMonths(thisMonth, 1);

    const hasInvoiceFor = (tenancyId, type, yearMonth) => invoices.some(
        inv => String(inv.tenancy_id) === String(tenancyId)
            && inv.type === type
            && String(inv.period_start || '').slice(0, 7) === yearMonth
    );

    const firstTenancy = activeTenancies[0];
    const initialMonth = firstTenancy && hasInvoiceFor(firstTenancy.id, 'rent', thisMonth) ? nextMonth : thisMonth;
    const initialBounds = monthBounds(initialMonth, firstTenancy?.due_day || 5);

    const [selectedMonth, setSelectedMonth] = useState(initialMonth);
    const [showWater, setShowWater] = useState(false);
    const [showElectricity, setShowElectricity] = useState(false);
    const [showLateFee, setShowLateFee] = useState(false);
    const [customDue, setCustomDue] = useState(false);

    const form = useForm({
        tenancy_id: firstTenancy?.id || '',
        type: 'rent',
        period_start: initialBounds.period_start,
        period_end: initialBounds.period_end,
        due_date: initialBounds.due_date,
        rent_amount: firstTenancy?.monthly_price || 0,
        water_amount: 0,
        water_usage_m3: '',
        electricity_amount: 0,
        electricity_usage_kwh: '',
        late_fee_amount: 0,
        deposit_total: 0,
    });

    const selectedTenancy = activeTenancies.find(t => String(t.id) === String(form.data.tenancy_id)) || firstTenancy;

    const existingDuplicate = useMemo(() => invoices.find(
        inv => String(inv.tenancy_id) === String(form.data.tenancy_id)
            && inv.type === form.data.type
            && String(inv.period_start || '').slice(0, 7) === selectedMonth
    ), [invoices, form.data.tenancy_id, form.data.type, selectedMonth]);

    function pickMonth(yearMonth, tenancy = selectedTenancy) {
        if (!/^\d{4}-\d{2}$/.test(yearMonth)) {
            return;
        }
        setSelectedMonth(yearMonth);
        const bounds = monthBounds(yearMonth, tenancy?.due_day || 5);
        form.setData(current => ({
            ...current,
            period_start: bounds.period_start,
            period_end: bounds.period_end,
            due_date: bounds.due_date,
        }));
    }

    function selectTenancy(tenancy) {
        const nextSuggestedMonth = hasInvoiceFor(tenancy.id, form.data.type, thisMonth) ? nextMonth : thisMonth;
        setSelectedMonth(nextSuggestedMonth);
        const bounds = monthBounds(nextSuggestedMonth, tenancy.due_day);
        setCustomDue(false);
        form.setData(current => ({
            ...current,
            tenancy_id: tenancy.id,
            period_start: bounds.period_start,
            period_end: bounds.period_end,
            due_date: bounds.due_date,
            rent_amount: current.type === 'rent' ? tenancy.monthly_price : 0,
        }));
    }

    function selectType(nextType) {
        const nextSuggestedMonth = selectedTenancy && hasInvoiceFor(selectedTenancy.id, nextType, selectedMonth) && !hasInvoiceFor(selectedTenancy.id, nextType, nextMonth)
            ? nextMonth
            : selectedMonth;
        setSelectedMonth(nextSuggestedMonth);
        const bounds = monthBounds(nextSuggestedMonth, selectedTenancy?.due_day || 5);
        setShowWater(false);
        setShowElectricity(false);
        setShowLateFee(false);
        form.setData(current => ({
            ...current,
            type: nextType,
            period_start: bounds.period_start,
            period_end: bounds.period_end,
            due_date: bounds.due_date,
            rent_amount: nextType === 'rent' ? (selectedTenancy?.monthly_price || 0) : 0,
            water_amount: nextType === 'water' ? 30000 : 0,
            water_usage_m3: '',
            electricity_amount: 0,
            electricity_usage_kwh: '',
            late_fee_amount: 0,
            deposit_total: nextType === 'deposit' ? (selectedTenancy?.monthly_price || 0) : 0,
        }));
    }

    const rentVal = form.data.type === 'rent' ? Number(form.data.rent_amount || 0) : 0;
    const waterVal = form.data.type === 'water' || (form.data.type === 'rent' && showWater) ? Number(form.data.water_amount || 0) : 0;
    const electricityVal = form.data.type === 'rent' && showElectricity ? Number(form.data.electricity_amount || 0) : 0;
    const lateFeeVal = ['rent', 'water'].includes(form.data.type) && showLateFee ? Number(form.data.late_fee_amount || 0) : 0;
    const depositVal = form.data.type === 'deposit' ? Number(form.data.deposit_total || 0) : 0;
    const total = form.data.type === 'deposit' ? depositVal : (rentVal + waterVal + electricityVal + lateFeeVal);

    function submit(event) {
        event.preventDefault();
        form.transform(data => ({
            ...data,
            rent_amount: rentVal,
            water_amount: waterVal,
            water_usage_m3: form.data.type === 'water' || showWater ? data.water_usage_m3 : '',
            electricity_amount: electricityVal,
            electricity_usage_kwh: showElectricity ? data.electricity_usage_kwh : '',
            late_fee_amount: lateFeeVal,
            deposit_total: depositVal,
        }));
        form.post('/pemilik/tagihan', {
            preserveScroll: true,
            onSuccess: () => {
                setShowWater(false);
                setShowElectricity(false);
                setShowLateFee(false);
            },
        });
    }

    const typeLabels = {
        rent: 'Sewa bulanan',
        water: 'Tagihan air',
        deposit: 'Deposit kamar',
    };

    return <form className="panel owner-bill-builder" onSubmit={submit}>
        <div className="panel-heading">
            <div className="panel-title-group">
                <OwnerIcon name="tagihan" className="panel-title-icon"/>
                <div>
                    <span className="eyebrow-label">TERBITKAN TAGIHAN MANUAL</span>
                    <h2>Buat tagihan baru</h2>
                </div>
            </div>
        </div>

        <div className="bill-builder-grid">
            <div className="bill-builder-steps">
                <div className="bill-step">
                    <span className="bill-step-title"><b>1</b> Pilih kamar & penyewa</span>
                    <div className="bill-tenant-picker" role="radiogroup" aria-label="Pilih kamar penyewa">
                        {activeTenancies.map(t => {
                            const active = String(t.id) === String(form.data.tenancy_id);
                            return <button
                                type="button"
                                key={t.id}
                                role="radio"
                                aria-checked={active}
                                className={`bill-tenant-option ${active ? 'is-selected' : ''}`}
                                onClick={() => selectTenancy(t)}
                            >
                                <strong>Kamar {t.room_number}</strong>
                                <span>{t.tenant_name}</span>
                                <small>{money(t.monthly_price)} / bulan</small>
                            </button>;
                        })}
                    </div>
                </div>

                <div className="bill-step">
                    <span className="bill-step-title"><b>2</b> Jenis & bulan tagihan</span>
                    <div className="bill-type-picker">
                        {[
                            ['rent', 'Sewa bulanan', 'Sewa kamar rutin'],
                            ['water', 'Tagihan air', 'Air PDAM terpisah'],
                            ['deposit', 'Deposit', 'Uang jaminan'],
                        ].map(([value, label, desc]) => (
                            <button
                                type="button"
                                key={value}
                                className={`bill-type-option ${form.data.type === value ? 'is-selected' : ''}`}
                                onClick={() => selectType(value)}
                            >
                                <strong>{label}</strong>
                                <small>{desc}</small>
                            </button>
                        ))}
                    </div>

                    <div className="bill-month-row">
                        <button
                            type="button"
                            className={`bill-month-chip ${selectedMonth === thisMonth ? 'is-selected' : ''}`}
                            onClick={() => pickMonth(thisMonth)}
                        >
                            Bulan ini ({shortMonthLabel(thisMonth)})
                        </button>
                        <button
                            type="button"
                            className={`bill-month-chip ${selectedMonth === nextMonth ? 'is-selected' : ''}`}
                            onClick={() => pickMonth(nextMonth)}
                        >
                            Bulan depan ({shortMonthLabel(nextMonth)})
                        </button>
                        <input
                            className="bill-month-input"
                            type="month"
                            aria-label="Pilih bulan lain"
                            value={selectedMonth}
                            onChange={e => pickMonth(e.target.value)}
                        />
                    </div>

                    {existingDuplicate && <div className="bill-duplicate-alert" role="status">
                        <div>
                            <strong>{typeLabels[form.data.type]} {shortMonthLabel(selectedMonth)} sudah ada</strong>
                            <p>Kamar {selectedTenancy?.room_number} sudah punya tagihan {existingDuplicate.number} ({money(existingDuplicate.amount)}).</p>
                        </div>
                        <div className="bill-duplicate-actions">
                            <button type="button" className="secondary-action" onClick={() => pickMonth(addMonths(selectedMonth, 1))}>
                                Pakai {shortMonthLabel(addMonths(selectedMonth, 1))}
                            </button>
                            {existingDuplicate.can_edit && <button type="button" className="text-link" style={{border: 0, background: 'transparent', padding: 0, marginTop: 0, cursor: 'pointer'}} onClick={() => onJumpToEdit(existingDuplicate.id)}>
                                Koreksi tagihan lama
                            </button>}
                        </div>
                    </div>}
                </div>

                <div className="bill-step">
                    <span className="bill-step-title"><b>3</b> Nominal tagihan</span>

                    {form.data.type === 'rent' && <label className="field" style={{marginTop: 0}}>
                        Nominal sewa kamar (Rp)
                        <input type="number" min="0" step="1000" value={form.data.rent_amount} onChange={e => form.setData('rent_amount', e.target.value)} required/>
                    </label>}

                    {form.data.type === 'water' && <div className="form-grid">
                        <label className="field" style={{marginTop: 0}}>
                            Biaya air PDAM (Rp)
                            <input type="number" min="1000" step="1000" value={form.data.water_amount} onChange={e => form.setData('water_amount', e.target.value)} required/>
                        </label>
                        <label className="field" style={{marginTop: 0}}>
                            Pemakaian air (m³ · opsional)
                            <input type="number" step="0.1" min="0" placeholder="Contoh: 4,5" value={form.data.water_usage_m3} onChange={e => form.setData('water_usage_m3', e.target.value)}/>
                        </label>
                    </div>}

                    {form.data.type === 'deposit' && <label className="field" style={{marginTop: 0}}>
                        Nominal deposit (Rp)
                        <input type="number" min="1000" step="1000" value={form.data.deposit_total} onChange={e => form.setData('deposit_total', e.target.value)} required/>
                    </label>}

                    {['rent', 'water'].includes(form.data.type) && <div className="bill-extras-toggles">
                        {form.data.type === 'rent' && <button
                            type="button"
                            className={showWater ? 'is-on' : ''}
                            onClick={() => {
                                const next = !showWater;
                                setShowWater(next);
                                if (!next) form.setData(c => ({...c, water_amount: 0, water_usage_m3: ''}));
                            }}
                        >
                            {showWater ? '× Hapus air' : '+ Tambah air PDAM'}
                        </button>}
                        {form.data.type === 'rent' && <button
                            type="button"
                            className={showElectricity ? 'is-on' : ''}
                            onClick={() => {
                                const next = !showElectricity;
                                setShowElectricity(next);
                                if (!next) form.setData(c => ({...c, electricity_amount: 0, electricity_usage_kwh: ''}));
                            }}
                        >
                            {showElectricity ? '× Hapus listrik' : '+ Tambah listrik'}
                        </button>}
                        <button
                            type="button"
                            className={showLateFee ? 'is-on' : ''}
                            onClick={() => {
                                const next = !showLateFee;
                                setShowLateFee(next);
                                form.setData('late_fee_amount', next ? 5000 : 0);
                            }}
                        >
                            {showLateFee ? '× Hapus denda' : '+ Tambah denda'}
                        </button>
                    </div>}

                    {form.data.type === 'rent' && showWater && <div className="form-grid bill-extra-box">
                        <label className="field" style={{marginTop: 0}}>Biaya air PDAM (Rp)<input type="number" min="0" step="1000" value={form.data.water_amount} onChange={e => form.setData('water_amount', e.target.value)}/></label>
                        <label className="field" style={{marginTop: 0}}>Pemakaian air (m³ · opsional)<input type="number" step="0.1" min="0" value={form.data.water_usage_m3} onChange={e => form.setData('water_usage_m3', e.target.value)}/></label>
                    </div>}

                    {form.data.type === 'rent' && showElectricity && <div className="form-grid bill-extra-box">
                        <label className="field" style={{marginTop: 0}}>Biaya listrik (Rp)<input type="number" min="0" step="1000" value={form.data.electricity_amount} onChange={e => form.setData('electricity_amount', e.target.value)}/></label>
                        <label className="field" style={{marginTop: 0}}>Pemakaian listrik (kWh · opsional)<input type="number" step="0.1" min="0" value={form.data.electricity_usage_kwh} onChange={e => form.setData('electricity_usage_kwh', e.target.value)}/></label>
                    </div>}

                    {showLateFee && ['rent', 'water'].includes(form.data.type) && <div className="bill-extra-box">
                        <label className="field" style={{marginTop: 0}}>Denda keterlambatan (Rp)<input type="number" min="0" step="1000" value={form.data.late_fee_amount} onChange={e => form.setData('late_fee_amount', e.target.value)}/></label>
                    </div>}
                </div>
            </div>

            <section className="bill-builder-summary" aria-label="Pratinjau tagihan">
                <span className="eyebrow-label">PRATINJAU TAGIHAN</span>
                <h3>Kamar {selectedTenancy?.room_number} · {selectedTenancy?.tenant_name}</h3>
                <p>{typeLabels[form.data.type]} · {shortMonthLabel(selectedMonth)}</p>

                <dl className="bill-summary-lines">
                    {rentVal > 0 && <div><dt>Sewa kamar</dt><dd>{money(rentVal)}</dd></div>}
                    {waterVal > 0 && <div><dt>Air PDAM</dt><dd>{money(waterVal)}</dd></div>}
                    {electricityVal > 0 && <div><dt>Listrik</dt><dd>{money(electricityVal)}</dd></div>}
                    {lateFeeVal > 0 && <div><dt>Denda keterlambatan</dt><dd>{money(lateFeeVal)}</dd></div>}
                    {depositVal > 0 && <div><dt>Deposit kamar</dt><dd>{money(depositVal)}</dd></div>}
                    <div className="bill-summary-total"><dt>Total tagihan</dt><dd>{money(total)}</dd></div>
                </dl>

                <div className="bill-due-line">
                    <span>Jatuh tempo: <strong>{formatDate(form.data.due_date)}</strong></span>
                    <button type="button" className="bill-due-toggle" onClick={() => setCustomDue(!customDue)}>
                        {customDue ? 'Selesai' : 'Ubah tanggal'}
                    </button>
                </div>

                {customDue && <label className="field" style={{marginTop: 8}}>
                    Tanggal jatuh tempo
                    <input type="date" required value={form.data.due_date} onChange={e => form.setData('due_date', e.target.value)}/>
                </label>}

                {Object.values(form.errors).map((err, i) => <p className="error" key={i}>{err}</p>)}

                <button
                    className="primary-action bill-submit-btn"
                    disabled={form.processing || Boolean(existingDuplicate) || total < 1000}
                >
                    {form.processing ? 'Menerbitkan…' : `Terbitkan tagihan (${money(total)})`}
                </button>
            </section>
        </div>
    </form>;
}

export default function Billing({pendingPayments, invoices, activeTenancies}) {
    const [statusFilter, setStatusFilter] = useState('all');
    const [query, setQuery] = useState('');
    const [editingId, setEditingId] = useState(null);

    const filteredInvoices = useMemo(() => invoices.filter(inv => (
        statusFilter === 'all' || inv.status === statusFilter
    ) && `${inv.number} ${inv.tenant_name} ${inv.room_number || ''} ${invoiceTitle(inv)} ${periodLabel(inv.period_start)}`.toLowerCase().includes(query.toLowerCase().trim())), [invoices, statusFilter, query]);

    function jumpToEdit(invoiceId) {
        setStatusFilter('all');
        setQuery('');
        setEditingId(invoiceId);
        document.getElementById('owner-invoice-book')?.scrollIntoView({behavior: 'smooth', block: 'start'});
    }

    return <OwnerLayout page="pembayaran" title="Pembayaran & Tagihan" subtitle="Verifikasi bukti QRIS (satuan maupun gabungan) dan kelola penerbitan tagihan penyewa.">
        <Head title="Pembayaran & Tagihan | RumahIjo"/>

        <div className="owner-stack">
            <section className="panel">
                <div className="panel-heading">
                    <div className="panel-title-group">
                        <OwnerIcon name="pembayaran" className="panel-title-icon"/>
                        <div>
                            <span className="eyebrow-label">VERIFIKASI BUKTI QRIS</span>
                            <h2>{pendingPayments.length} pembayaran menunggu pemeriksaan</h2>
                        </div>
                    </div>
                </div>
                <p>Pastikan nominal dan referensi dana masuk di aplikasi merchant sudah cocok sebelum menekan Setujui.</p>

                {pendingPayments.length === 0 ? <div className="owner-empty">Tidak ada bukti pembayaran yang menunggu verifikasi saat ini.</div> : <div className="owner-verify-list">
                    {pendingPayments.map(payment => <PendingVerificationCard key={payment.id} payment={payment}/>)}
                </div>}
            </section>

            {activeTenancies.length > 0 && <SimpleInvoiceCreator activeTenancies={activeTenancies} invoices={invoices} onJumpToEdit={jumpToEdit}/>}

            <section className="panel" id="owner-invoice-book">
                <div className="panel-heading">
                    <div>
                        <span className="eyebrow-label">BUKU TAGIHAN KOST</span>
                        <h2>Seluruh tagihan ({invoices.length})</h2>
                    </div>
                    <input
                        type="search"
                        className="owner-search"
                        placeholder="Cari nomor, penyewa, kamar…"
                        value={query}
                        onChange={e => setQuery(e.target.value)}
                    />
                </div>

                <div className="owner-filter-bar">
                    <div className="owner-chips">
                        {[
                            ['all', 'Semua'],
                            ['overdue', 'Terlambat'],
                            ['unpaid', 'Belum dibayar'],
                            ['pending', 'Menunggu verifikasi'],
                            ['paid', 'Lunas'],
                            ['cancelled', 'Dibatalkan'],
                        ].map(([val, label]) => (
                            <button type="button" key={val} className={statusFilter === val ? 'is-active' : ''} onClick={() => setStatusFilter(val)}>
                                {label}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="owner-table-wrap">
                    <table className="owner-table">
                        <thead>
                            <tr>
                                <th>TAGIHAN</th>
                                <th>PENYEWA</th>
                                <th>JATUH TEMPO</th>
                                <th>TOTAL</th>
                                <th>STATUS</th>
                                <th/>
                            </tr>
                        </thead>
                        <tbody>
                            {filteredInvoices.map(inv => <React.Fragment key={inv.id}>
                                <tr>
                                    <td>
                                        <strong>{invoiceTitle(inv)}</strong>
                                        <div className="owner-inline-note">
                                            {periodLabel(inv.period_start)} · {inv.number}
                                            {inv.late_fee_amount > 0 ? ` · Denda ${money(inv.late_fee_amount)}` : ''}
                                        </div>
                                    </td>
                                    <td>
                                        <strong>{inv.tenant_name}</strong>
                                        {inv.room_number && <div className="owner-inline-note">Kamar {inv.room_number}</div>}
                                    </td>
                                    <td>
                                        <div>{formatDate(inv.due_date)}</div>
                                        <DueCountdownBadge dueDate={inv.due_date} status={inv.status} className="is-compact"/>
                                    </td>
                                    <td><strong>{money(inv.amount)}</strong></td>
                                    <td><StatusBadge status={inv.status}/></td>
                                    <td>
                                        {inv.can_edit ? <div className="owner-actions-row" style={{marginTop: 0}}>
                                            {buildOwnerWhatsAppReminderUrl(inv) && <a
                                                href={buildOwnerWhatsAppReminderUrl(inv)}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="owner-wa-btn"
                                            >
                                                Ingatkan WA
                                            </a>}
                                            <button type="button" className="secondary-action" style={{padding: '6px 10px', fontSize: 11}} onClick={() => setEditingId(editingId === inv.id ? null : inv.id)}>
                                                {editingId === inv.id ? 'Tutup' : 'Koreksi'}
                                            </button>
                                            <button
                                                type="button"
                                                className="owner-danger-button"
                                                style={{padding: '6px 10px', fontSize: 11}}
                                                onClick={() => router.patch(`/pemilik/tagihan/${inv.id}`, {action: 'cancel'}, {preserveScroll: true})}
                                            >
                                                Batalkan
                                            </button>
                                        </div> : <span className="muted-note">Terkunci</span>}
                                    </td>
                                </tr>
                                {editingId === inv.id && <tr>
                                    <td colSpan="6">
                                        <InvoiceEditForm invoice={inv} onDone={() => setEditingId(null)}/>
                                    </td>
                                </tr>}
                            </React.Fragment>)}
                            {filteredInvoices.length === 0 && <tr><td colSpan="6" className="owner-empty">Tidak ada tagihan yang sesuai filter.</td></tr>}
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </OwnerLayout>;
}
