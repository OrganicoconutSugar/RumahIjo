import React, {useState} from 'react';
import {Link, router, usePage} from '@inertiajs/react';
import {Moon, Sun} from 'lucide-react';
import TypingGreeting from '../TypingGreeting.jsx';
import FlashToast from '../FlashToast.jsx';
import NotificationMenu from '../NotificationMenu.jsx';
import '../portal.css';
import '../portal-theme.css';
import './owner.css';

export const money = value => 'Rp' + Number(value || 0).toLocaleString('id-ID');

export const formatDate = value => value
    ? new Date(String(value).slice(0, 10) + 'T12:00:00Z').toLocaleDateString('id-ID', {day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC'})
    : '—';

export const formatDateTime = value => value
    ? new Date(value).toLocaleString('id-ID', {day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit'})
    : '—';

export const statusLabels = {
    available: 'Kosong',
    occupied: 'Terisi',
    maintenance: 'Perawatan',
    active: 'Aktif',
    pending: 'Menunggu',
    ended: 'Berakhir',
    unpaid: 'Belum dibayar',
    paid: 'Lunas',
    overdue: 'Terlambat',
    cancelled: 'Dibatalkan',
    failed: 'Ditolak',
    open: 'Terbuka',
    in_progress: 'Sedang dikerjakan',
    approved: 'Disetujui',
    rejected: 'Ditolak',
    resolved: 'Selesai',
    closed: 'Ditutup',
};

const navLinks = [
    ['UTAMA', 'dashboard', 'dashboard', 'Dashboard', null],
    ['OPERASIONAL', 'kamar', 'kamar', 'Kamar & Harga', null],
    ['', 'penyewa', 'biodata', 'Penyewa', null],
    ['', 'pembayaran', 'pembayaran', 'Pembayaran', 'pending_payments'],
    ['KOMUNIKASI', 'tiket', 'tiket', 'Ticketing', 'active_tickets'],
    ['', 'pengumuman', 'pengumuman', 'Pengumuman', null],
    ['SISTEM', 'audit', 'tagihan', 'Log Audit', null],
    ['', 'pengaturan', 'pengaturan', 'Pengaturan', null],
];

export function OwnerIcon({name, className = ''}) {
    return <span aria-hidden="true" className={`icon-3d icon-${name} ${className}`}/>;
}

export function StatusBadge({status, children}) {
    const toneMap = {
        available: 'paid',
        active: 'paid',
        occupied: 'neutral',
        maintenance: 'pending',
        ended: 'cancelled',
    };
    const tone = toneMap[status] || status;

    return <span className={`badge ${tone}`}>{children || statusLabels[status] || status}</span>;
}

function TemporaryPasswordBanner({credential}) {
    const [copied, setCopied] = useState(false);
    if (!credential?.password) {
        return null;
    }

    function copyPassword() {
        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(credential.password).then(() => {
                setCopied(true);
                setTimeout(() => setCopied(false), 2000);
            }).catch(() => {});
        }
    }

    return <div className="owner-credential-banner" role="status">
        <OwnerIcon name="biodata" className="owner-credential-icon"/>
        <div className="owner-credential-body">
            <span className="eyebrow-label">PASSWORD SEMENTARA SEKALI TAMPIL</span>
            <strong>{credential.name} ({credential.email})</strong>
            <p>Salin password sementara ini untuk diserahkan kepada penyewa. Penyewa akan dipaksa mengganti password saat login pertama.</p>
        </div>
        <div className="owner-credential-code">
            <code>{credential.password}</code>
            <button type="button" className="secondary-action" onClick={copyPassword}>
                {copied ? 'Tersalin' : 'Salin password'}
            </button>
        </div>
    </div>;
}

export default function OwnerLayout({page, title, subtitle, children}) {
    const [menu, setMenu] = useState(false);
    const {owner, flash} = usePage().props;
    const user = owner?.user || {name: 'Pemilik', email: '', theme: 'system'};
    const badges = owner?.badges || {};
    const systemDark = typeof window !== 'undefined' && window.matchMedia('(prefers-color-scheme: dark)').matches;
    const [chosenTheme, setChosenTheme] = useState(null);
    const savedTheme = user.theme === 'system' ? (systemDark ? 'dark' : 'light') : user.theme;
    const theme = chosenTheme || savedTheme || 'light';
    const isDark = theme === 'dark';

    function toggleTheme() {
        const next = isDark ? 'light' : 'dark';
        setChosenTheme(next);
        router.patch('/pemilik/pengaturan/tema', {theme: next}, {
            preserveScroll: true,
            preserveState: true,
            onError: () => setChosenTheme(null),
        });
    }

    const currentLabel = title || navLinks.find(item => item[1] === page)?.[3] || 'Portal Pemilik';

    return <main className="portal owner-portal" data-theme={theme}>
        <button className="menu-toggle" onClick={() => setMenu(!menu)} aria-expanded={menu} aria-label={menu ? 'Tutup menu' : 'Buka menu'}>
            <span aria-hidden="true">☰</span> Menu
        </button>
        {menu && <button className="menu-backdrop" aria-label="Tutup menu" onClick={() => setMenu(false)}/>}

        <aside className={menu ? 'opened' : ''}>
            <a className="portal-brand" href="/">
                <span className="brand-mark"><img src="/icons/3d/rumahijo-portal-logo.png" width="60" height="60" alt=""/></span>
                <span>Rumah<span className="brand-accent">Ijo.</span><small>PORTAL PEMILIK</small></span>
            </a>

            <nav aria-label="Navigasi pemilik">
                {navLinks.map(([group, path, icon, label, badgeKey]) => {
                    const count = badgeKey ? Number(badges[badgeKey] || 0) : 0;

                    return <React.Fragment key={path}>
                        {group && <small className="nav-group">{group}</small>}
                        <Link
                            className={`nav-item ${page === path ? 'active' : ''}`}
                            href={`/pemilik/${path}`}
                            onClick={() => setMenu(false)}
                            aria-current={page === path ? 'page' : undefined}
                        >
                            <OwnerIcon name={icon}/>
                            <span>{label}</span>
                            {count > 0 && <b className="owner-nav-badge">{count}</b>}
                        </Link>
                    </React.Fragment>;
                })}
            </nav>

            <div className="sidebar-footer">
                <div className="sidebar-user">
                    <span className="avatar">{user.name?.charAt(0) || 'P'}</span>
                    <span><strong>{user.name}</strong><small>Pemilik Kost</small></span>
                </div>
                <Link className="logout" href="/logout" method="post" as="button">
                    Keluar
                </Link>
            </div>
        </aside>

        <section className="portal-content">
            <header className="portal-header">
                <div>
                    <span className="header-crumb">RumahIjo <span>/</span> Pemilik <span>/</span> {currentLabel}</span>
                    <h1>{page === 'dashboard' ? <TypingGreeting name={user.name.split(' ')[0]}/> : currentLabel}</h1>
                    <p>{subtitle || (page === 'dashboard' ? 'Pantau kamar, penyewa, pembayaran, dan tiket dalam satu tempat.' : 'Kelola operasional kost RumahIjo dengan rapi dan transparan.')}</p>
                </div>
                <div className="header-tools">
                    <button type="button" className="theme-toggle" onClick={toggleTheme} aria-pressed={isDark} aria-label={isDark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap'}>
                        {isDark ? <Sun size={15} aria-hidden="true"/> : <Moon size={15} aria-hidden="true"/>}
                        <span>{isDark ? 'Terang' : 'Gelap'}</span>
                    </button>
                    <NotificationMenu portal={owner} readEndpointPrefix="/pemilik/notifikasi"/>
                    <div className="account">
                        <span className="avatar">{user.name?.charAt(0) || 'P'}</span>
                        <span>{user.name}<br/><small>PEMILIK</small></span>
                    </div>
                </div>
            </header>

            <TemporaryPasswordBanner credential={flash?.temporary_password}/>

            <div className="owner-main">{children}</div>
        </section>
        <FlashToast flash={flash}/>
    </main>;
}
