import React from 'react';
import {Head, Link, usePage} from '@inertiajs/react';
import {Layout} from './Dashboard.jsx';
import {dateLabel, money} from './payment-ui.jsx';

export default function Receipt({invoice, payment, payer}) {
    const {portal} = usePage().props;
    return <Layout user={portal.user} page="pembayaran" title="Kuitansi">
        <Head title={'Kuitansi ' + invoice.number}/>
        <section className="panel receipt">
            <div className="panel-heading">
                <h2>Bukti pembayaran</h2>
                <strong>RumahIjo.</strong>
            </div>
            {payment?.is_simulation && <div className="notice">SIMULASI — BUKAN PEMBAYARAN NYATA</div>}
            <div className="lease-price"><strong>{money(invoice.amount)}</strong></div>
            <dl className="lease-lines">
                <div><dt>Nomor tagihan</dt><dd>{invoice.number}</dd></div>
                <div><dt>Penyewa</dt><dd>{payer}</dd></div>
                <div><dt>Periode</dt><dd>{dateLabel(invoice.period_start)} – {dateLabel(invoice.period_end)}</dd></div>
                <div><dt>Metode</dt><dd>{payment?.payment_type || 'Riwayat contoh'}</dd></div>
                <div><dt>Transaksi</dt><dd>{payment?.order_id || 'Data contoh'}</dd></div>
                <div><dt>Tanggal lunas</dt><dd>{dateLabel(invoice.paid_at)}</dd></div>
            </dl>
            {!payment && <p>Riwayat contoh. Tidak ada transaksi gateway terkait.</p>}
            <div className="receipt-actions">
                <button className="primary-action" onClick={() => window.print()}>Cetak / Simpan PDF</button>
                <Link className="row-link" href={`/penyewa/pembayaran/${invoice.id}`}>Kembali ke tagihan</Link>
            </div>
        </section>
    </Layout>;
}
