import React, {useState} from 'react';
import {router, useForm} from '@inertiajs/react';
import {PortalDialog} from './PortalUI.jsx';
import {monthGrid, jakartaToday} from './calendar-grid.js';

const categories = {meeting: 'Pertemuan', personal: 'Pribadi', other: 'Lainnya'};
const dayDate = key => new Date(key + 'T12:00:00Z');
const format = (key, options) => dayDate(key).toLocaleDateString('id-ID', {...options, timeZone: 'UTC'});
const inDay = (event, key) => event.starts_at.slice(0, 10) <= key && event.ends_at.slice(0, 10) >= key;

function shift(key, amount) {
    const date = dayDate(key);
    date.setUTCDate(date.getUTCDate() + amount);
    return date.toISOString().slice(0, 10);
}

function EventForm({event, date, onClose}) {
    const form = useForm({
        title: event?.title || '',
        category: event?.category || 'meeting',
        starts_at: event?.starts_at?.slice(0, 16).replace(' ', 'T') || date + 'T09:00',
        ends_at: event?.ends_at?.slice(0, 16).replace(' ', 'T') || date + 'T10:00',
        location: event?.location || '',
        notes: event?.notes || '',
        status: event?.status || 'planned',
    });

    function submit(e) {
        e.preventDefault();
        const options = {preserveScroll: true, onSuccess: onClose};
        if (event) form.put('/penyewa/agenda/' + event.id, options);
        else form.post('/penyewa/agenda', options);
    }

    return <PortalDialog title={event ? 'Ubah agenda' : 'Tambah agenda'} onClose={onClose}>
        <form onSubmit={submit}>
            <label className="field">Judul agenda
                <input value={form.data.title} onChange={e => form.setData('title', e.target.value)} maxLength="150" required autoFocus/>
            </label>
            <div className="form-grid">
                <label className="field">Kategori
                    <select value={form.data.category} onChange={e => form.setData('category', e.target.value)}>
                        {Object.entries(categories).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                    </select>
                </label>
                <label className="field">Status
                    <select value={form.data.status} onChange={e => form.setData('status', e.target.value)}>
                        <option value="planned">Terjadwal</option>
                        <option value="completed">Selesai</option>
                    </select>
                </label>
                <label className="field">Mulai (WIB)
                    <input type="datetime-local" value={form.data.starts_at} onChange={e => form.setData('starts_at', e.target.value)} required/>
                </label>
                <label className="field">Selesai (WIB)
                    <input type="datetime-local" value={form.data.ends_at} onChange={e => form.setData('ends_at', e.target.value)} required/>
                </label>
            </div>
            <label className="field">Lokasi atau tautan pertemuan
                <input value={form.data.location} onChange={e => form.setData('location', e.target.value)} maxLength="255"/>
            </label>
            <label className="field">Catatan
                <textarea value={form.data.notes} onChange={e => form.setData('notes', e.target.value)} maxLength="2000" rows="3"/>
            </label>
            {Object.values(form.errors).map((error, i) => <p key={i} className="error" role="alert">{error}</p>)}
            <button className="primary-action" disabled={form.processing}>{form.processing ? 'Menyimpan…' : 'Simpan agenda'}</button>
        </form>
    </PortalDialog>;
}

function MonthPicker({month, setMonth, selected, today, choose}) {
    const cells = monthGrid(month.getUTCFullYear(), month.getUTCMonth());
    const weeks = Array.from({length: cells.length / 7}, (_, i) => cells.slice(i * 7, i * 7 + 7));
    function changeMonth(amount) {
        setMonth(new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + amount, 1, 12)));
    }

    return <>
        <div className="mini-month-heading">
            <button aria-label="Bulan sebelumnya" onClick={() => changeMonth(-1)}>‹</button>
            <strong>{month.toLocaleDateString('id-ID', {month: 'long', year: 'numeric', timeZone: 'UTC'})}</strong>
            <button aria-label="Bulan berikutnya" onClick={() => changeMonth(1)}>›</button>
        </div>
        <table className="mini-month">
            <thead><tr>{['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'].map(day => <th key={day}>{day}</th>)}</tr></thead>
            <tbody>
                {weeks.map(week => <tr key={week[0].key}>
                    {week.map(cell => <td key={cell.key}>
                        <button className={(cell.inMonth ? '' : 'outside ') + (cell.key === selected ? 'selected ' : '') + (cell.key === today ? 'today' : '')}
                            aria-label={format(cell.key, {day: 'numeric', month: 'long', year: 'numeric'})}
                            aria-pressed={cell.key === selected} onClick={() => choose(cell.key)}>
                            {cell.day}
                        </button>
                    </td>)}
                </tr>)}
            </tbody>
        </table>
    </>;
}

export default function Calendar({events = []}) {
    const today = jakartaToday();
    const [selected, setSelected] = useState(today);
    const [month, setMonth] = useState(() => dayDate(today));
    const [view, setView] = useState('week');
    const [period, setPeriod] = useState('all');
    const [filters, setFilters] = useState(Object.keys(categories));
    const [editing, setEditing] = useState(null);
    const [detail, setDetail] = useState(null);
    const monday = shift(selected, -((dayDate(selected).getUTCDay() + 6) % 7));
    const days = view === 'week' ? Array.from({length: 7}, (_, i) => shift(monday, i)) : [selected];
    const visible = events.filter(event => {
        const hour = Number(event.starts_at.slice(11, 13));
        return filters.includes(event.category) && (period === 'all' || (period === 'morning' ? hour < 12 : hour >= 12));
    });

    function choose(key) {
        setSelected(key);
        setMonth(dayDate(key));
        setDetail(null);
    }

    function move(amount) {
        choose(shift(selected, amount * days.length));
    }

    function toggleCategory(key) {
        setFilters(current => current.includes(key) ? current.filter(value => value !== key) : [...current, key]);
    }

    function removeEvent() {
        if (window.confirm('Hapus agenda ini?')) {
            router.delete('/penyewa/agenda/' + detail.id, {preserveScroll: true, onSuccess: () => setDetail(null)});
        }
    }

    return <div className="calendar-layout">
        <div className="panel month-picker" role="complementary" aria-label="Navigasi kalender">
            <MonthPicker month={month} setMonth={setMonth} selected={selected} today={today} choose={choose}/>
            <div className="agenda-filters">
                <h3>Kategori agenda</h3>
                {Object.entries(categories).map(([key, label]) => <label key={key}>
                    <input type="checkbox" checked={filters.includes(key)} onChange={() => toggleCategory(key)}/>
                    <span className={'category-dot ' + key}/>{label}
                    <span>{events.filter(event => event.category === key && days.some(day => inDay(event, day))).length}</span>
                </label>)}
            </div>
            <button className="primary-action" onClick={() => setEditing({event: null, date: selected})}>Tambah agenda</button>
            <p>Agenda pribadi · Waktu WIB</p>
        </div>
        <section className="panel week-plan">
            <div className="week-heading">
                <h2>{view === 'week'
                    ? format(days[0], {day: 'numeric', month: 'short'}) + ' – ' + format(days[6], {day: 'numeric', month: 'short', year: 'numeric'})
                    : format(selected, {day: 'numeric', month: 'long', year: 'numeric'})}</h2>
                <div className="week-controls">
                    <button aria-label="Periode sebelumnya" onClick={() => move(-1)}>‹</button>
                    <button aria-label="Periode berikutnya" onClick={() => move(1)}>›</button>
                    <button onClick={() => choose(today)}>Hari ini</button>
                </div>
            </div>
            <div className="schedule-view-controls">
                <select aria-label="Filter waktu" value={period} onChange={e => setPeriod(e.target.value)}>
                    <option value="all">Semua waktu</option>
                    <option value="morning">Pagi</option>
                    <option value="afternoon">Siang & malam</option>
                </select>
                <div className="view-switch">
                    {[['day', 'Hari'], ['week', 'Minggu']].map(([key, label]) =>
                        <button key={key} aria-pressed={view === key} className={view === key ? 'active' : ''} onClick={() => setView(key)}>{label}</button>
                    )}
                </div>
            </div>

            {days.map(key => {
                const items = visible.filter(e => inDay(e, key));
                return <section className={'day-line' + (key === today ? ' today' : '')} key={key}>
                    <div><strong>{dayDate(key).getUTCDate()}</strong><span>{format(key, {weekday: 'long'})}</span></div>
                    <div className="agenda-items">
                        {items.map(e => <button className={'event-card ' + e.category} key={e.id} onClick={() => setDetail(e)}>
                            <strong>{e.title}</strong>
                            <span>{e.starts_at.slice(11,16)} – {e.ends_at.slice(11,16)} · {e.status === 'completed' ? 'Selesai' : categories[e.category]}</span>
                        </button>)}
                        {!items.length && <span>{view === 'day' ? 'Belum ada agenda' : '—'}</span>}
                    </div>
                    <button type="button" className="add-event" aria-label={'Tambah agenda ' + key} onClick={() => setEditing({event: null, date: key})}>+</button>
                </section>;
            })}
            {detail && !editing && <PortalDialog title={detail.title} onClose={() => setDetail(null)}>
                <div className="agenda-preview">
                    <span className="badge">{detail.status === 'completed' ? 'Selesai' : 'Terjadwal'}</span>
                    <p>{format(detail.starts_at.slice(0, 10), {weekday: 'long', day: 'numeric', month: 'long'})} · {detail.starts_at.slice(11, 16)} – {detail.ends_at.slice(11, 16)} WIB</p>
                    {detail.location && <p>{detail.location}</p>}
                    {detail.notes && <p className="agenda-notes">{detail.notes}</p>}
                    <div className="detail-actions">
                        <button className="secondary-action" onClick={() => setEditing({event: detail, date: selected})}>Ubah agenda</button>
                        <button className="delete-event" onClick={removeEvent}>Hapus</button>
                    </div>
                </div>
            </PortalDialog>}
        </section>
        {editing && <EventForm event={editing.event} date={editing.date} onClose={() => { setEditing(null); setDetail(null); }}/>}
    </div>;
}
