import React, {useState} from 'react';
import {Head,Link,router,useForm,usePage} from '@inertiajs/react';
import {Moon,Sun} from 'lucide-react';
import AvatarEditor from './AvatarEditor.jsx';
import TenantSettings from './TenantSettings.jsx';
import TenantPayments from './TenantPayments.jsx';
import NotificationMenu from './NotificationMenu.jsx';
import Calendar from './Calendar.jsx';
import {getLandingRooms} from '../../../src/landingData.js';
import {DashboardHeading, RoomOverview} from './DashboardOverview.jsx';
import FlashToast from './FlashToast.jsx';
import TenantRoomGallery from './TenantRoomGallery.jsx';
import TicketAttachmentPicker from './TicketAttachmentPicker.jsx';
import {dateLabel, daysUntilDue, dueCountdown, periodLabel} from './payment-ui.jsx';
import {utilityBreakdown, utilityUsageLabel} from './UtilityUsageChart.jsx';
import {dashboardBilling} from './dashboard-billing.js';
import './portal.css';
import './portal-theme.css';
import {PanelTitle} from './PortalUI.jsx';
import './portal-pages.css';
const money=n=>'Rp'+Number(n||0).toLocaleString('id-ID');
const date=s=>s?new Date(s+'T00:00:00').toLocaleDateString('id-ID',{day:'numeric',month:'long',year:'numeric'}):'—';
const labels={unpaid:'Belum dibayar',pending:'Menunggu verifikasi',paid:'Lunas',overdue:'Terlambat',cancelled:'Dibatalkan',open:'Terbuka',in_progress:'Sedang dikerjakan',approved:'Disetujui',rejected:'Ditolak',resolved:'Selesai',closed:'Ditutup'};
const links=[['UTAMA','dashboard','dashboard','Dashboard'],['','kalender','kalender','Kalender'],['PENGHUNI','kamar','kamar','Kamar Saya'],['','biodata','biodata','Biodata Penyewa'],['KEUANGAN','pembayaran','pembayaran','Pembayaran'],['LAINNYA','tiket','tiket','Ticketing'],['','pengaturan','pengaturan','Preferensi']];
function Icon3D({name,className=''}) { return <span aria-hidden="true" className={'icon-3d icon-'+name+' '+className}/> }
export function Layout({user,page,title,children}) {
 const [menu,setMenu]=useState(false);
 const {portal,flash}=usePage().props; user=portal?.user||user;
 const systemDark=typeof window!=='undefined' && window.matchMedia('(prefers-color-scheme: dark)').matches;
 const [chosenTheme,setChosenTheme]=useState(null);
 const savedTheme=user.theme==='system'?(systemDark?'dark':'light'):user.theme;
 const theme=chosenTheme||savedTheme;const isDark=theme==='dark';
 function toggleTheme(){const next=isDark?'light':'dark';setChosenTheme(next);router.patch('/penyewa/pengaturan/tema',{theme:next},{preserveScroll:true,preserveState:true,onError:()=>setChosenTheme(null)});}
 return <main className={page==='dashboard'?'portal portal-dashboard':'portal portal-dashboard portal-pages'} data-theme={theme}>
  <button className="menu-toggle" onClick={()=>setMenu(!menu)} aria-expanded={menu} aria-label={menu?'Tutup menu':'Buka menu'}><span aria-hidden="true">☰</span> Menu</button>
  {menu&&<button className="menu-backdrop" aria-label="Tutup menu" onClick={()=>setMenu(false)}/>}
  <aside className={menu?'opened':''}>
   <a className="portal-brand" href="/"><span className="brand-mark"><img src="/icons/3d/rumahijo-portal-logo.png" width="60" height="60" alt=""/></span><span>Rumah<span className="brand-accent">Ijo.</span><small>PORTAL PENYEWA</small></span></a>
   <nav aria-label="Navigasi penyewa">{links.map(([group,path,icon,label])=><React.Fragment key={path}>{group&&<small className="nav-group">{group}</small>}<Link className={'nav-item '+(page===path?'active':'')} href={'/penyewa/'+path} onClick={()=>setMenu(false)} aria-current={page===path?'page':undefined}><Icon3D name={icon}/><span>{label}</span></Link></React.Fragment>)}</nav>
   <div className="sidebar-footer"><div className="sidebar-user"><span className="avatar">{user.avatar_url?<img src={user.avatar_url} alt=""/>:user.name.charAt(0)}</span><span><strong>{user.name}</strong><small>Penyewa</small></span></div><Link className="logout" href="/logout" method="post" as="button">Keluar</Link></div>
  </aside>
  <section className="portal-content">
   <header className="portal-header">
    {page==='dashboard'?<DashboardHeading title={`Halo, ${user.name.trim().split(/\s+/)[0]}`}/>:<div className="home-heading">
     <h1>{title || links.find(x=>x[1]===page)?.[3]}</h1>
    </div>}
    <div className="header-tools"><button type="button" className="theme-toggle" onClick={toggleTheme} aria-pressed={isDark} aria-label={isDark?'Aktifkan mode terang':'Aktifkan mode gelap'}>{isDark?<Sun size={15} aria-hidden="true"/>:<Moon size={15} aria-hidden="true"/>}<span>{isDark?'Terang':'Gelap'}</span></button><NotificationMenu portal={portal}/><div className="account"><span className="avatar">{user.avatar_url?<img src={user.avatar_url} alt=""/>:user.name.charAt(0)}</span><span>{user.name}<br/><small>PENYEWA</small></span></div></div>
   </header>
   {children}
  </section>
  <FlashToast flash={flash}/>
 </main>
}
function Badge({status}){return <span className={'badge '+status}>{labels[status]||status}</span>}
function Field({label,name,form,type='text',...props}){return <label className="field">{label}<input type={type} value={form.data[name]||''} onChange={e=>form.setData(name,e.target.value)} {...props}/>{form.errors[name]&&<span className="error">{form.errors[name]}</span>}</label>}
function TenantRoom({tenancy}) {
    const remaining = daysUntilDue(tenancy?.end_date);
    const begins = daysUntilDue(tenancy?.start_date);
    const hasDates = begins !== null && remaining !== null;
    const duration = hasDates ? remaining - begins : 0;
    const progress = duration > 0 ? Math.max(0, Math.min(100, -begins / duration * 100)) : 0;
    let period = 'Belum ada kontrak aktif';
    if (hasDates) {
        if (begins > 0) period = `Mulai ${begins} hari lagi`;
        else if (remaining < 0) period = 'Masa sewa berakhir';
        else if (remaining === 0) period = 'Berakhir hari ini';
        else period = `Tersisa ${remaining} hari`;
    }

    return <RoomOverview
        title={tenancy ? `Kamar ${tenancy.number}` : 'Kamar saya'}
        description={<p>{tenancy ? `Lantai ${tenancy.floor} · ${tenancy.room_type} · ${tenancy.status === 'active' ? 'Aktif' : 'Menunggu'}` : 'Hubungi pemilik untuk informasi kamar.'}</p>}
        href="/penyewa/kamar"
        action="Detail kamar"
    >
        <div className="home-lease">
            <div className="home-line">
                <h3>{period}</h3>
                <Link className="home-link" href="/penyewa/kalender">Kalender</Link>
            </div>
            {hasDates && <>
                <div className="lease-track" aria-hidden="true"><span style={{width: `${progress}%`}}/></div>
                <div className="home-line">
                    <time dateTime={tenancy.start_date}><span className="home-sr">Mulai sewa </span>{dateLabel(tenancy.start_date)}</time>
                    <time dateTime={tenancy.end_date}><span className="home-sr">Akhir sewa </span>{dateLabel(tenancy.end_date)}</time>
                </div>
            </>}
        </div>
    </RoomOverview>;
}

function MonthlyCosts({current, period, status, hasUtilities}) {
    if (!current.length) return null;

    const costs = current.map(utilityBreakdown);
    const total = key => costs.reduce((sum, item) => sum + item[key], 0);
    const usage = (key, unit) => utilityUsageLabel(costs.some(item => item[key] !== null) ? Number(total(key).toFixed(2)) : null, unit);

    return <div className="home-month">
        <div className="home-line">
            <h3>Rincian {periodLabel(period)}</h3>
            {status && <Badge status={status}/>}
        </div>
        <dl>
            <div>
                <dt><Icon3D name="kamar"/>Sewa kamar</dt>
                <dd>{money(total('rentAmount'))}</dd>
            </div>
            <div>
                <dt><img src="/icons/3d/utility-water-3d.png" alt=""/>Air <span>{usage('waterUsage', 'm³')}</span></dt>
                <dd>{money(total('waterAmount'))}</dd>
            </div>
            <div>
                <dt><img src="/icons/3d/utility-electricity-3d.png" alt=""/>Listrik <span>{usage('electricityUsage', 'kWh')}</span></dt>
                <dd>{money(total('electricityAmount'))}</dd>
            </div>
            {total('lateFeeAmount') > 0 && <div><dt><Icon3D name="tagihan"/>Denda keterlambatan</dt><dd>{money(total('lateFeeAmount'))}</dd></div>}
            <div className="home-subtotal"><dt>Total periode ini</dt><dd>{money(total('total'))}</dd></div>
        </dl>
        {hasUtilities && <Link className="home-link" href="/penyewa/pembayaran#utility-title">Bandingkan biaya air dan listrik</Link>}
    </div>;
}

function TenantBilling({invoices}) {
    const {next, payableCount, payableTotal, pendingCount, pendingTotal, hasPaid, breakdown} = dashboardBilling(invoices);
    const countdown = next && dueCountdown(next.due_date, next.status);

    return <section className="home-panel home-finance">
        <div className="home-line">
            <h2><Icon3D name="pembayaran"/>{next ? 'Tagihan saya' : 'Pembayaran'}</h2>
            <Link className="home-link" href="/penyewa/pembayaran">Riwayat</Link>
        </div>
        {next ? <div className="home-balance">
            <div>
                <strong className="home-amount">{money(payableTotal)}</strong>
                <p className={countdown?.urgent ? 'home-warning' : ''} role="status">
                    {payableCount > 1 ? `${payableCount} tagihan · Jatuh tempo pertama ` : 'Jatuh tempo '}{dateLabel(next.due_date)}
                    {countdown && <strong> · {countdown.days > 1 ? `${countdown.days} hari lagi` : countdown.text}</strong>}
                </p>
            </div>
            <Link className="home-button" href={payableCount === 1 ? `/penyewa/pembayaran/${next.id}` : '/penyewa/pembayaran'}>
                {payableCount === 1 ? 'Bayar tagihan' : 'Pilih tagihan'}
            </Link>
        </div> : !pendingCount && <h3 className="home-settled">{hasPaid ? 'Semua tagihan sudah lunas' : 'Belum ada tagihan'}</h3>}
        {pendingCount > 0 && <Link className="home-line home-pending" href="/penyewa/pembayaran">
            <span>{pendingCount} tagihan menunggu verifikasi</span><strong>{money(pendingTotal)}</strong>
        </Link>}
        <MonthlyCosts {...breakdown}/>
    </section>;
}

function TenantUpdates({tickets, announcements, completion}) {
    const reports = tickets.filter(ticket => ticket.category === 'Fasilitas');
    const active = reports.filter(ticket => ['open', 'in_progress'].includes(ticket.status));
    const latest = active[0] || reports[0];

    return <div className="home-panel home-updates">
        <section>
            <div className="home-line">
                <h2><Icon3D name="tiket"/>Laporan fasilitas</h2>
                {active.length > 0 && <span>{active.length} aktif</span>}
            </div>
            {latest ? <Link className="home-entry" href={`/penyewa/tiket/${latest.id}`}>
                <span><strong>{latest.subject}</strong>
                    <span className="home-meta">{dateLabel(latest.last_message_at)}{latest.unread_count > 0 && ` · ${latest.unread_count} pesan baru`}</span>
                </span>
                <Badge status={latest.status}/>
            </Link> : <p>Ada yang rusak di kamar? Kirim foto dan ceritakan masalahnya ke pemilik.</p>}
            <Link className="home-link" href="/penyewa/tiket?category=Fasilitas">Lapor kerusakan</Link>
        </section>
        <section>
            <h2><Icon3D name="pengumuman"/>Pengumuman</h2>
            {announcements.length === 0 && <p>Belum ada pengumuman dari pemilik.</p>}
            {announcements.map(item => <article key={item.id}>
                <time className="home-meta">{dateLabel(item.published_at)}</time>
                <h3>{item.title}</h3>
                <p>{item.body}</p>
            </article>)}
        </section>
        {completion < 100 && <section>
            <h2><Icon3D name="biodata"/>Biodata penyewa</h2>
            <p>Data kamu belum lengkap. Hubungi pemilik jika ada yang perlu ditambahkan.</p>
            <Link className="home-link" href="/penyewa/biodata">Cek biodata</Link>
        </section>}
    </div>;
}

function DashboardHome({tenancy, invoices, tickets, announcements, completion}) {
    return <div className="home-layout">
        <TenantRoom tenancy={tenancy}/>
        <TenantBilling invoices={invoices}/>
        <TenantUpdates tickets={tickets} announcements={announcements} completion={completion}/>
    </div>;
}

function Room({tenancy}) {
    if (!tenancy) return <div className="panel"><h2>Belum ada kamar yang disewa</h2><p>Hubungi pemilik untuk informasi lebih lanjut.</p></div>;
    const category = getLandingRooms([{name: tenancy.room_type, price_monthly: tenancy.monthly_price}])[0].type;
    const facilities = typeof tenancy.facilities === 'string' ? JSON.parse(tenancy.facilities) : tenancy.facilities || [];

    return <div className="page-split room-info">
        <TenantRoomGallery roomNumber={tenancy.number} category={category} floor={tenancy.floor}/>
        <section className="panel lease-panel">
            <div className="panel-heading">
                <PanelTitle icon="kamar">Kontrak sewa</PanelTitle>
                <span className={tenancy.status === 'active' ? 'badge paid' : 'badge pending'}>{tenancy.status === 'active' ? 'Aktif' : 'Menunggu'}</span>
            </div>
            <div className="lease-price"><strong>{money(tenancy.monthly_price)}</strong> / bulan</div>
            <dl className="lease-lines">
                <div><dt>Mulai sewa</dt><dd>{date(tenancy.start_date)}</dd></div>
                <div><dt>Berakhir</dt><dd>{date(tenancy.end_date)}</dd></div>
                <div><dt>Jatuh tempo</dt><dd>Setiap tanggal {tenancy.due_day}</dd></div>
                <div><dt>Deposit</dt><dd>{money(tenancy.deposit_amount)}</dd></div>
            </dl>
            <Link className="primary-action" href="/penyewa/pembayaran">Lihat tagihan</Link>
            <h3 className="section-divider">Fasilitas kamar</h3>
            <p>{facilities.join(' · ') || 'Belum ada fasilitas yang tercatat.'}</p>
            <Link className="row-link" href="/penyewa/tiket?category=Fasilitas">Laporkan masalah</Link>
        </section>
    </div>;
}

function Biodata({profile,user}) {
    const fields = [
        ['Nama lengkap',profile?.full_name],
        ['Jenis kelamin',profile?.gender==='male'?'Laki-laki':profile?.gender==='female'?'Perempuan':null],
        ['Tempat lahir',profile?.birth_place],
        ['Tanggal lahir',profile?.birth_date?date(profile.birth_date):null],
        ['NIK',profile?.nik_masked],
        ['Nomor HP / WhatsApp',user.phone],
        ['Pekerjaan',profile?.occupation],
        ['Instansi / kampus',profile?.institution],
        ['Alamat asal',profile?.origin_address],
        ['Kontak darurat',profile?.emergency_name],
        ['Hubungan',profile?.emergency_relation],
        ['Nomor kontak darurat',profile?.emergency_phone],
        ['Email akun',user.email],
    ];
    const demo = user.email?.endsWith('@rumahijo.test');
    return <div className="page-split profile-info">
        <section className="panel">
            <PanelTitle icon="biodata">Data pribadi</PanelTitle>
            <p>Hubungi pemilik untuk memperbarui data atau KTP.</p>
            {demo && <p className="biodata-demo">Data contoh untuk pengujian</p>}
            <dl className="profile-data">
                {fields.map(([label, value]) => <div key={label}>
                    <dt>{label}</dt><dd>{value || '—'}</dd>
                </div>)}
            </dl>
        </section>
        <div className="page-stack">
            <AvatarEditor user={user}/>
            <section className="panel">
                <h2>Dokumen KTP</h2>
                {profile?.ktp_url ? <details className="disclosure">
                    <summary>Lihat salinan KTP</summary>
                    {profile.ktp_is_image && <img className="biodata-ktp-image" src={profile.ktp_url} alt="Pratinjau KTP penyewa" loading="lazy" decoding="async"/>}
                    <a className="row-link" href={profile.ktp_url} target="_blank" rel="noopener noreferrer">
                        {profile.ktp_is_image ? 'Buka gambar KTP' : 'Buka PDF KTP'}
                    </a>
                </details> : <p>Pemilik belum mengunggah KTP.</p>}
            </section>
        </div>
    </div>;
}

function Tickets({tickets}) {
    const form = useForm({subject: '', category: 'Fasilitas', priority: 'normal', body: '', attachments: []});
    return <div className="page-split">
        <form className="panel" onSubmit={event => {
            event.preventDefault();
            form.post('/penyewa/tiket', {forceFormData: true});
        }}>
            <PanelTitle icon="tiket">Buat tiket</PanelTitle>
            <Field label="Subjek" name="subject" form={form} required/>
            <div className="form-grid">
                <label className="field">Kategori
                    <select value={form.data.category} onChange={e => form.setData('category', e.target.value)}>
                        {['Fasilitas', 'Pembayaran', 'Kebersihan', 'Perpanjangan', 'Lainnya'].map(category => <option key={category}>{category}</option>)}
                    </select>
                </label>
                <label className="field">Prioritas
                    <select value={form.data.priority} onChange={e => form.setData('priority', e.target.value)}>
                        <option value="normal">Normal</option><option value="tinggi">Tinggi</option>
                    </select>
                </label>
            </div>
            <label className="field">Pesan
                <textarea required value={form.data.body} onChange={e => form.setData('body', e.target.value)}
                    rows="4" placeholder="Ceritakan masalah yang perlu ditangani…"/>
            </label>
            <TicketAttachmentPicker files={form.data.attachments} onChange={files => form.setData('attachments', files)} disabled={form.processing}/>
            {Object.entries(form.errors).filter(([name]) => name !== 'subject').map(([name, error]) => <p className="error" role="alert" key={name}>{error}</p>)}
            <button className="primary-action" disabled={form.processing}>{form.processing ? 'Mengirim…' : 'Kirim tiket'}</button>
        </form>
        <section className="panel">
            <PanelTitle>Riwayat tiket</PanelTitle>
            {tickets.map(ticket => <Link href={'/penyewa/tiket/' + ticket.id} className="ticket-line compact" key={ticket.id}>
                <div>
                    <strong>{ticket.subject}</strong>
                    <p>{ticket.category} · {dateLabel(ticket.last_message_at?.slice(0, 10))}
                        {ticket.unread_count > 0 && <strong> · {ticket.unread_count} pesan baru</strong>}
                    </p>
                </div>
                <Badge status={ticket.status}/>
            </Link>)}
            {!tickets.length && <p className="page-empty">Belum ada tiket.</p>}
        </section>
    </div>;
}

export default function Dashboard(props){const {page='dashboard',user}=props;return <Layout user={user} page={page}><Head title={`${links.find(x=>x[1]===page)?.[3]} | RumahIjo`}/>{page==='dashboard'?<DashboardHome {...props}/>:page==='kalender'?<Calendar events={props.events||[]}/>:page==='kamar'?<Room {...props}/>:page==='biodata'?<Biodata {...props}/>:page==='pembayaran'?<TenantPayments {...props}/>:page==='tiket'?<Tickets {...props}/>:<TenantSettings {...props}/>}</Layout>}
