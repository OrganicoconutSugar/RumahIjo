import React, {useState} from 'react';
import {Head, router, useForm, usePage} from '@inertiajs/react';
import {Play, Search} from 'lucide-react';
import {PanelTitle, ThemeChoices} from '../PortalUI.jsx';
import OwnerLayout, {formatDateTime, money} from './OwnerLayout.jsx';

const BEFORE_DAY_OPTIONS = [
    {value: 7, label: 'H-7'},
    {value: 5, label: 'H-5'},
    {value: 3, label: 'H-3'},
    {value: 2, label: 'H-2'},
    {value: 1, label: 'H-1'},
    {value: 0, label: 'Hari H'},
];

const OVERDUE_DAY_OPTIONS = [
    {value: 1, label: 'H+1'},
    {value: 3, label: 'H+3'},
    {value: 5, label: 'H+5'},
    {value: 7, label: 'H+7'},
    {value: 14, label: 'H+14'},
];

function formatBeforeList(days) {
    if (!days.length) {
        return 'tidak ada';
    }

    return [...days]
        .sort((a, b) => b - a)
        .map(d => (d === 0 ? 'Hari H' : `H-${d}`))
        .join(', ');
}

function formatOverdueList(days) {
    if (!days.length) {
        return 'tidak ada';
    }

    return [...days]
        .sort((a, b) => a - b)
        .map(d => `H+${d}`)
        .join(', ');
}

export default function Settings({
    user,
    reminderSettings = {
        reminder_enabled: true,
        owner_digest_enabled: true,
        reminder_time: '08:00',
        reminder_days_before: [5, 3, 1, 0],
        overdue_reminder_days: [1, 3, 7],
    },
    schedulerStatus = {
        active: false,
        last_seen_at: null,
        runs: {},
        schedule_times: {mark_overdue: '00:10', generate: '06:00', remind: '08:00', owner_digest: '08:05'},
    },
    mailDriver = 'log',
    ownerEmailNotifications = true,
}) {
    const {flash} = usePage().props;
    const simulation = flash?.simulation_result || null;
    const [runningMode, setRunningMode] = useState(null);

    const notifForm = useForm({
        reminder_enabled: Boolean(reminderSettings.reminder_enabled),
        owner_digest_enabled: Boolean(reminderSettings.owner_digest_enabled),
        email_invoice_notifications: Boolean(ownerEmailNotifications),
        reminder_time: reminderSettings.reminder_time || '08:00',
        reminder_days_before: reminderSettings.reminder_days_before || [5, 3, 1, 0],
        overdue_reminder_days: reminderSettings.overdue_reminder_days || [1, 3, 7],
    });

    const themeForm = useForm({theme: user.theme || 'system'});
    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    function toggleDay(field, day) {
        const current = notifForm.data[field] || [];
        const next = current.includes(day)
            ? current.filter(item => item !== day)
            : [...current, day];
        notifForm.setData(field, next);
    }

    function submitNotifications(event) {
        event.preventDefault();
        notifForm.patch('/pemilik/pengaturan/notifikasi', {preserveScroll: true});
    }

    function triggerManualRun(mode) {
        setRunningMode(mode);
        router.post('/pemilik/pengaturan/notifikasi/jalankan', {mode}, {
            preserveScroll: true,
            onFinish: () => setRunningMode(null),
        });
    }

    const scheduleTasks = [
        {
            key: 'mark_overdue',
            name: 'Tandai tagihan terlambat',
            time: schedulerStatus.schedule_times?.mark_overdue || '00:10',
            enabled: true,
        },
        {
            key: 'generate',
            name: 'Terbitkan tagihan sewa (H-7)',
            time: schedulerStatus.schedule_times?.generate || '06:00',
            enabled: true,
        },
        {
            key: 'remind',
            name: 'Pengingat jatuh tempo penyewa',
            time: schedulerStatus.schedule_times?.remind || notifForm.data.reminder_time,
            enabled: Boolean(reminderSettings.reminder_enabled),
        },
        {
            key: 'owner_digest',
            name: 'Ringkasan harian pemilik',
            time: schedulerStatus.schedule_times?.owner_digest || '08:05',
            enabled: Boolean(reminderSettings.owner_digest_enabled),
        },
    ];

    return <OwnerLayout page="pengaturan">
        <Head title="Pengaturan Pemilik | RumahIjo"/>

        <div className="settings-shell">
            {user.must_change_password && <div className="notice owner-warning" role="alert" style={{marginTop: 0}}>
                <strong>Wajib ganti password awal:</strong> Ubah password akun pemilik terlebih dahulu sebelum membuka menu lainnya.
            </div>}

            <div className="settings-workspace">
                <div className="settings-main-col">
                    <form className="panel settings-card" onSubmit={submitNotifications}>
                        <PanelTitle icon="pembayaran">Pengingat pembayaran</PanelTitle>

                        <div className="settings-rows">
                            <label className="settings-toggle-row">
                                <span className="settings-row-copy">
                                    <strong>Pengingat untuk penyewa</strong>
                                    <small>Lewat portal dan email.</small>
                                </span>
                                <span className="settings-switch">
                                    <input
                                        type="checkbox"
                                        checked={notifForm.data.reminder_enabled}
                                        onChange={e => notifForm.setData('reminder_enabled', e.target.checked)}
                                    />
                                    <span className="settings-switch-track" aria-hidden="true"/>
                                </span>
                            </label>

                            <label className="settings-toggle-row">
                                <span className="settings-row-copy">
                                    <strong>Ringkasan harian ke pemilik</strong>
                                    <small>Jika ada tagihan jatuh tempo atau terlambat.</small>
                                </span>
                                <span className="settings-switch">
                                    <input
                                        type="checkbox"
                                        checked={notifForm.data.owner_digest_enabled}
                                        onChange={e => notifForm.setData('owner_digest_enabled', e.target.checked)}
                                    />
                                    <span className="settings-switch-track" aria-hidden="true"/>
                                </span>
                            </label>

                            <label className="settings-toggle-row">
                                <span className="settings-row-copy">
                                    <strong>Salinan email pemilik</strong>
                                    <small>Kirim salinan ke {user.email}.</small>
                                </span>
                                <span className="settings-switch">
                                    <input
                                        type="checkbox"
                                        checked={notifForm.data.email_invoice_notifications}
                                        onChange={e => notifForm.setData('email_invoice_notifications', e.target.checked)}
                                    />
                                    <span className="settings-switch-track" aria-hidden="true"/>
                                </span>
                            </label>
                        </div>

                        <div className="settings-divider"/>

                        <div className="settings-schedule-grid">
                            <div className="settings-control-row">
                                <div className="settings-row-copy">
                                    <strong>Sebelum jatuh tempo</strong>
                                </div>
                                <div className="notif-day-chips" role="group" aria-label="Pilih hari pengingat sebelum jatuh tempo">
                                    {BEFORE_DAY_OPTIONS.map(opt => {
                                        const selected = notifForm.data.reminder_days_before.includes(opt.value);
                                        return <button
                                            key={opt.value}
                                            type="button"
                                            className={`notif-day-chip ${selected ? 'is-selected' : ''}`}
                                            aria-pressed={selected}
                                            onClick={() => toggleDay('reminder_days_before', opt.value)}
                                        >
                                            {opt.label}
                                        </button>;
                                    })}
                                </div>
                            </div>

                            <div className="settings-control-row">
                                <div className="settings-row-copy">
                                    <strong>Setelah jatuh tempo</strong>
                                </div>
                                <div className="notif-day-chips" role="group" aria-label="Pilih hari pengingat terlambat">
                                    {OVERDUE_DAY_OPTIONS.map(opt => {
                                        const selected = notifForm.data.overdue_reminder_days.includes(opt.value);
                                        return <button
                                            key={opt.value}
                                            type="button"
                                            className={`notif-day-chip is-overdue ${selected ? 'is-selected' : ''}`}
                                            aria-pressed={selected}
                                            onClick={() => toggleDay('overdue_reminder_days', opt.value)}
                                        >
                                            {opt.label}
                                        </button>;
                                    })}
                                </div>
                            </div>

                            <div className="settings-control-row">
                                <label htmlFor="reminder-time-input" className="settings-row-copy">
                                    <strong>Jam kirim harian (WIB)</strong>
                                    <small>Ringkasan pemilik berjalan 5 menit setelahnya.</small>
                                </label>
                                <div className="settings-time-wrap">
                                    <input
                                        id="reminder-time-input"
                                        type="time"
                                        required
                                        className="settings-time-input"
                                        value={notifForm.data.reminder_time}
                                        onChange={e => notifForm.setData('reminder_time', e.target.value)}
                                    />
                                    {notifForm.errors.reminder_time && <span className="error">{notifForm.errors.reminder_time}</span>}
                                </div>
                            </div>
                        </div>

                        <div className="settings-card-foot">
                            <p className="settings-foot-summary">
                                {notifForm.data.reminder_enabled
                                    ? <>Aktif pukul <strong>{notifForm.data.reminder_time} WIB</strong> · {formatBeforeList(notifForm.data.reminder_days_before)} · terlambat {formatOverdueList(notifForm.data.overdue_reminder_days)}</>
                                    : 'Pengingat otomatis sedang nonaktif.'}
                            </p>
                            <button type="submit" className="primary-action" disabled={notifForm.processing}>
                                {notifForm.processing ? 'Menyimpan…' : 'Simpan pengaturan'}
                            </button>
                        </div>
                    </form>

                    <section className="panel settings-card">
                        <div className="settings-section-head">
                            <div>
                                <PanelTitle icon="kalender">Jadwal otomatis</PanelTitle>
                                <p>
                                    {schedulerStatus.last_seen_at
                                        ? `Terakhir aktif ${formatDateTime(schedulerStatus.last_seen_at)}`
                                        : 'Menunggu aktivasi di server'}
                                    {' · '}
                                    {mailDriver === 'log' ? 'Email mode log lokal' : `Email ${mailDriver.toUpperCase()} aktif`}
                                </p>
                            </div>
                            <span className={`cron-status-pill ${schedulerStatus.active ? 'is-active' : 'is-idle'}`}>
                                <span className="room-status-dot" aria-hidden="true"/>
                                {schedulerStatus.active ? 'Aktif' : 'Belum berjalan'}
                            </span>
                        </div>
                        <details className="disclosure">
                            <summary>Jadwal, simulasi, dan pengiriman manual</summary>
                            <div className="cron-flat-list" role="list">
                                {scheduleTasks.map(task => {
                                    const lastRun = schedulerStatus.runs?.[task.key];
                                    return <div key={task.key} className="cron-flat-row" role="listitem">
                                        <div className="settings-row-copy">
                                            <strong>{task.name}</strong>
                                            <small>
                                                {lastRun
                                                    ? `${formatDateTime(lastRun.ran_at)} · ${lastRun.summary}`
                                                    : 'Belum pernah dijalankan'}
                                            </small>
                                        </div>
                                        <span className={`cron-time-text ${task.enabled ? '' : 'is-off'}`}>
                                            {task.enabled ? `${task.time} WIB` : 'Nonaktif'}
                                        </span>
                                    </div>;
                                })}
                            </div>

                            <div className="settings-card-foot">
                                <div className="cron-action-row">
                                    <button
                                        type="button"
                                        className="secondary-action cron-btn"
                                        disabled={runningMode !== null}
                                        onClick={() => triggerManualRun('dry_run')}
                                    >
                                        <Search size={14} aria-hidden="true"/>
                                        <span>{runningMode === 'dry_run' ? 'Memeriksa…' : 'Cek simulasi'}</span>
                                    </button>
                                    <button
                                        type="button"
                                        className="secondary-action cron-btn is-accent"
                                        disabled={runningMode !== null}
                                        onClick={() => triggerManualRun('send')}
                                    >
                                        <Play size={14} aria-hidden="true"/>
                                        <span>{runningMode === 'send' ? 'Menjalankan…' : 'Jalankan sekarang'}</span>
                                    </button>
                                </div>
                            </div>

                            {simulation && <div className="cron-sim-inline" role="region" aria-label="Hasil simulasi pengingat">
                                <div className="cron-sim-head">
                                    <strong>Hasil simulasi (tanpa mengirim notifikasi)</strong>
                                    <small>{formatDateTime(simulation.checked_at)}</small>
                                </div>
                                <p className="cron-sim-summary">
                                    Siap ditandai terlambat: <strong>{simulation.overdue_to_mark}</strong> · Pengingat penyewa hari ini: <strong>{simulation.reminders?.length || 0}</strong>
                                </p>
                                {simulation.reminders?.length > 0 && <ul className="cron-sim-flat">
                                    {simulation.reminders.map(item => (
                                        <li key={`${item.invoice_id}-${item.stage_label}`}>
                                            <span>
                                                <strong>{item.tenant_name}{item.room_number ? ` · Kamar ${item.room_number}` : ''}</strong>
                                                <small>{item.number} · {money(item.amount)} · {item.title}</small>
                                            </span>
                                            <em className={item.already_sent ? 'is-sent' : 'is-ready'}>
                                                {item.already_sent ? 'Sudah terkirim' : `${item.stage_label} · Siap kirim`}
                                            </em>
                                        </li>
                                    ))}
                                </ul>}
                                {simulation.owner_digest && <p className="cron-sim-digest-line">
                                    <strong>Ringkasan pemilik:</strong> {simulation.owner_digest.body}
                                    {simulation.owner_digest.already_sent && ' (sudah terkirim hari ini)'}
                                </p>}
                            </div>}

                            <details className="cron-guide-clean">
                                <summary>Panduan aktivasi cron di lokal & server produksi</summary>
                                <div className="cron-guide-body">
                                    <p><strong>Laptop lokal:</strong> jalankan di terminal terpisah:</p>
                                    <code>php artisan schedule:work</code>
                                    <p><strong>Server VPS / cPanel:</strong> tambahkan 1 baris di crontab:</p>
                                    <code>* * * * * cd /path-ke-rumahijo &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code>
                                </div>
                            </details>
                        </details>
                    </section>
                </div>

                <div className="settings-side-col" aria-label="Tampilan dan keamanan akun">
                    <form className="panel settings-card settings-side-card" onSubmit={e => {
                        e.preventDefault();
                        themeForm.patch('/pemilik/pengaturan/tema', {preserveScroll: true});
                    }}>
                        <PanelTitle icon="pengaturan">Tampilan</PanelTitle>
                        <ThemeChoices form={themeForm}/>

                        <div className="settings-side-foot">
                            <button type="submit" className="secondary-action settings-side-submit" disabled={themeForm.processing}>
                                {themeForm.processing ? 'Menyimpan…' : 'Simpan tema'}
                            </button>
                        </div>
                    </form>

                    <form className="panel settings-card settings-side-card" onSubmit={e => {
                        e.preventDefault();
                        passwordForm.put('/pemilik/pengaturan/password', {
                            preserveScroll: true,
                            onSuccess: () => passwordForm.reset(),
                        });
                    }}>
                        <h2>Ganti password</h2>
                        <input type="text" autoComplete="username" value={user.email} readOnly hidden/>
                        <p>Minimal 8 karakter.</p>

                        <div className="settings-password-fields">
                            <label className="field">
                                Password saat ini
                                <input type="password" required autoComplete="current-password" value={passwordForm.data.current_password} onChange={e => passwordForm.setData('current_password', e.target.value)}/>
                                {passwordForm.errors.current_password && <span className="error">{passwordForm.errors.current_password}</span>}
                            </label>

                            <label className="field">
                                Password baru
                                <input type="password" required autoComplete="new-password" value={passwordForm.data.password} onChange={e => passwordForm.setData('password', e.target.value)}/>
                                {passwordForm.errors.password && <span className="error">{passwordForm.errors.password}</span>}
                            </label>

                            <label className="field">
                                Konfirmasi password baru
                                <input type="password" required autoComplete="new-password" value={passwordForm.data.password_confirmation} onChange={e => passwordForm.setData('password_confirmation', e.target.value)}/>
                            </label>
                        </div>

                        <div className="settings-side-foot">
                            <button type="submit" className="primary-action" disabled={passwordForm.processing}>
                                {passwordForm.processing ? 'Memperbarui…' : 'Ubah password'}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </OwnerLayout>;
}
