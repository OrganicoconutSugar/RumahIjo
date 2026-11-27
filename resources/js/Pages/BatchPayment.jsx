import React, {useRef} from 'react';
import {Head, Link, router, useForm, usePage} from '@inertiajs/react';
import {QRCodeCanvas} from 'qrcode.react';
import {Layout} from './Dashboard.jsx';
import {utilityBreakdown, utilityUsageLabel} from './UtilityUsageChart.jsx';
import {invoiceTitle, money, PaymentIcon, PaymentStatus, periodLabel} from './payment-ui.jsx';
import './payments.css';

function itemSummary(invoice) {
    const b = utilityBreakdown(invoice);
    const parts = [periodLabel(invoice.period_start)];
    if (invoice.type === 'water' && b.waterUsage !== null) {
        parts.push(utilityUsageLabel(b.waterUsage, 'm³'));
    }
    if (b.lateFeeAmount > 0) {
        parts.push(`termasuk denda ${money(b.lateFeeAmount)}`);
    }

    return parts.join(' · ');
}

export default function BatchPayment({invoices, totalAmount, qris, simulation}) {
    const {portal} = usePage().props;
    const qrCanvas = useRef(null);
    const invoiceIds = invoices.map(invoice => invoice.id);
    const form = useForm({invoice_ids: invoiceIds, proof: null});
    const hasOverdue = invoices.some(invoice => invoice.status === 'overdue');

    function downloadQr() {
        const canvas = qrCanvas.current;
        if (!canvas) {
            return;
        }
        const link = document.createElement('a');
        link.href = canvas.toDataURL('image/png');
        link.download = `qris-gabungan-${invoices.length}-tagihan.png`;
        link.click();
    }

    return <Layout user={portal.user} page="pembayaran">
        <Head title="Pembayaran Gabungan | RumahIjo"/>
        <div className="payments-page">
            <Link className="payment-back" href="/penyewa/pembayaran">← Ubah pilihan tagihan</Link>
            <div className="payment-detail-grid">
                <section className="invoice-sheet">
                    <div className="invoice-sheet-heading">
                        <div>
                            <span className="pay-eyebrow">RUMAHIJO / PEMBAYARAN GABUNGAN</span>
                            <h2>{invoices.length} tagihan sekaligus</h2>
                            <p>1 kali pindai QRIS dan 1 kali unggah bukti.</p>
                        </div>
                        <PaymentIcon className="sheet-icon"/>
                    </div>

                    <div className="invoice-sheet-amount">
                        <span>Total pembayaran gabungan</span>
                        <strong>{money(totalAmount)}</strong>
                        <PaymentStatus status={hasOverdue ? 'overdue' : 'unpaid'}/>
                    </div>

                    <dl className="invoice-breakdown">
                        {invoices.map(invoice => <div key={invoice.id}>
                            <dt>
                                {invoiceTitle(invoice)}
                                <small>{itemSummary(invoice)}</small>
                            </dt>
                            <dd>{money(invoice.amount)}</dd>
                        </div>)}
                        <div className="invoice-breakdown-total">
                            <dt>Total pembayaran</dt>
                            <dd>{money(totalAmount)}</dd>
                        </div>
                    </dl>

                    <dl className="invoice-facts">
                        <div><dt>Jumlah tagihan</dt><dd>{invoices.length} tagihan</dd></div>
                        <div><dt>Atas nama</dt><dd>{portal.user.name}</dd></div>
                        <div><dt>Nomor tagihan</dt><dd>{invoices.map(invoice => invoice.number).join(', ')}</dd></div>
                    </dl>

                    <div className="invoice-sheet-footer">
                        <span>{invoices.length} tagihan dipilih</span>
                        <strong>{money(totalAmount)}</strong>
                    </div>
                </section>

                <div className="payment-action-area">
                    <ol className="payment-progress" aria-label="Tahap pembayaran">
                        <li className="active"><span>1</span>Bayar</li>
                        <li><span>2</span>Unggah bukti</li>
                        <li><span>3</span>Diverifikasi</li>
                    </ol>

                    <section className="qris-payment">
                        <div className="payment-section-heading">
                            <span className="pay-eyebrow">LANGKAH 1</span>
                            <h2>Pindai, lalu bayar sekaligus.</h2>
                            <p>{qris.payload ? 'Nominal gabungan sudah terisi otomatis saat QRIS dipindai.' : 'QRIS cadangan belum mengisi nominal otomatis. Bayar sesuai total gabungan di bawah.'}</p>
                        </div>
                        <div className="qris-payment-body">
                            <div className="qris-image-link">
                                {qris.payload
                                    ? <QRCodeCanvas ref={qrCanvas} value={qris.payload} size={440} level="M" marginSize={2} aria-label={`QRIS ${qris.merchant} senilai ${money(totalAmount)}`} role="img"/>
                                    : <img src={qris.image} alt={`QRIS ${qris.merchant}`}/>}
                            </div>
                            <div className="qris-instructions">
                                <span className="pay-muted">Total pembayaran</span>
                                <b>{money(totalAmount)}</b>
                                <span className="pay-muted">Nama penerima QRIS</span>
                                <strong>{qris.merchant}</strong>
                                {qris.payload
                                    ? <button type="button" className="pay-download" onClick={downloadQr}>Unduh QR code ↗</button>
                                    : <a className="pay-download" href={qris.image} download>Unduh QR code ↗</a>}
                            </div>
                        </div>
                    </section>

                    <form className="payment-proof-form" onSubmit={event => {
                        event.preventDefault();
                        form.post('/penyewa/pembayaran/gabungan/bukti', {forceFormData: true});
                    }}>
                        <div className="payment-section-heading">
                            <span className="pay-eyebrow">LANGKAH 2</span>
                            <h2>Unggah bukti pembayaran.</h2>
                            <p>Cukup unggah 1 bukti pembayaran untuk seluruh {invoices.length} tagihan yang dipilih. Pemilik akan memverifikasi dana sebelum semuanya ditandai lunas.</p>
                        </div>
                        <label className="proof-upload">
                            <PaymentIcon/>
                            <span>
                                <strong>{form.data.proof ? form.data.proof.name : 'Pilih bukti pembayaran'}</strong>
                                <small>JPG, PNG, atau PDF · maksimal 3 MB</small>
                            </span>
                            <input type="file" accept=".jpg,.jpeg,.png,.pdf" onChange={event => form.setData('proof', event.target.files[0] || null)} required/>
                        </label>
                        {Object.entries(form.errors).map(([key, value]) => <p key={key} className="error" role="alert">{value}</p>)}
                        <button className="pay-button proof-submit" disabled={form.processing}>
                            {form.processing ? 'Mengirim bukti…' : `Kirim bukti (${money(totalAmount)})`} <span>↗</span>
                        </button>
                    </form>
                </div>
            </div>

            {simulation && <details className="payment-simulation">
                <summary>Pengujian lokal · simulasi pembayaran gabungan</summary>
                <p>Tidak ada dana yang dipindahkan. Gunakan hanya untuk menguji alur pelunasan {invoices.length} tagihan sekaligus.</p>
                <div className="simulation-actions">
                    {[['paid', 'Berhasil'], ['failed', 'Gagal'], ['expired', 'Kedaluwarsa']].map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            className="secondary-action"
                            onClick={() => router.post('/penyewa/pembayaran/gabungan/simulasi', {invoice_ids: invoiceIds, result: value})}
                        >
                            Simulasi {label.toLowerCase()}
                        </button>
                    ))}
                </div>
            </details>}
        </div>
    </Layout>;
}
