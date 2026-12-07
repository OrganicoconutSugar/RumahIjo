import React, {useState} from 'react';
import {Head, Link, useForm} from '@inertiajs/react';
import OwnerLayout, {formatDate, money, OwnerIcon, StatusBadge} from './OwnerLayout.jsx';

function RoomTypeEditor({type}) {
    const form = useForm({
        price_monthly: type.price_monthly,
        description: type.description || '',
        facilities_text: (type.facilities || []).join(', '),
    });

    function submit(event) {
        event.preventDefault();
        const facilities = form.data.facilities_text
            .split(',')
            .map(item => item.trim())
            .filter(Boolean);
        form.transform(data => ({
            price_monthly: Number(data.price_monthly),
            description: data.description,
            facilities,
        })).patch(`/pemilik/tipe-kamar/${type.id}`, {preserveScroll: true});
    }

    return <form className="panel" style={{marginBottom: 0}} onSubmit={submit}>
        <div className="panel-heading">
            <div>
                <span className="eyebrow-label">TIPE KAMAR</span>
                <h2>{type.landing_label}</h2>
            </div>
            <span className="badge neutral">{money(type.price_monthly)}/bln</span>
        </div>

        <label className="field">
            Harga sewa per bulan (Rp)
            <input type="number" min="50000" step="1000" value={form.data.price_monthly} onChange={e => form.setData('price_monthly', e.target.value)} required/>
            {form.errors.price_monthly && <span className="error">{form.errors.price_monthly}</span>}
        </label>

        <label className="field">
            Fasilitas (pisahkan dengan koma)
            <input type="text" value={form.data.facilities_text} onChange={e => form.setData('facilities_text', e.target.value)} placeholder="WiFi, Kamar mandi dalam"/>
            {form.errors.facilities && <span className="error">{form.errors.facilities}</span>}
        </label>

        <label className="field">
            Catatan tipe kamar
            <input type="text" value={form.data.description} onChange={e => form.setData('description', e.target.value)} placeholder="Deskripsi singkat"/>
        </label>

        <button className="primary-action" disabled={form.processing}>
            {form.processing ? 'Menyimpan…' : 'Simpan harga'}
        </button>
    </form>;
}

function RoomCardEditor({room, roomTypes}) {
    const [editing, setEditing] = useState(false);
    const form = useForm({
        room_type_id: room.room_type_id,
        status: room.status,
        notes: room.notes || '',
    });

    function submit(event) {
        event.preventDefault();
        form.patch(`/pemilik/kamar/${room.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    }

    function cancelEdit() {
        form.setData({
            room_type_id: room.room_type_id,
            status: room.status,
            notes: room.notes || '',
        });
        form.clearErrors();
        setEditing(false);
    }

    return <article className={`owner-room-card ${room.status === 'available' ? 'is-available' : ''} ${editing ? 'is-editing' : ''}`}>
        <div className="owner-room-top">
            <div>
                <div className="owner-room-number">Kamar {room.number}</div>
                <div className="owner-room-meta">Lt. {room.floor} · {room.landing_label} · {money(room.price_monthly)}</div>
            </div>
            <StatusBadge status={room.status}/>
        </div>

        <div className="room-card-occupant">
            {room.occupant ? <>
                <strong>{room.occupant.name}</strong>
                <span>Kontrak s.d. {formatDate(room.occupant.end_date)}</span>
            </> : <>
                <strong className="is-vacant">Belum ada penghuni</strong>
                <span>Tampil tersedia di halaman depan</span>
            </>}
            {room.notes && <p className="room-card-note">{room.notes}</p>}
        </div>

        <div className="room-card-actions">
            {room.occupant
                ? <Link className="owner-detail-btn" href={`/pemilik/penyewa/${room.occupant.user_id}?from=kamar#biodata-penyewa`}>Detail</Link>
                : <Link className="room-card-ghost-link" href="/pemilik/penyewa">Isi kamar</Link>}
            <button
                type="button"
                className={`room-card-edit-toggle ${editing ? 'is-open' : ''}`}
                aria-expanded={editing}
                onClick={() => editing ? cancelEdit() : setEditing(true)}
            >
                {editing ? 'Tutup' : 'Atur'}
            </button>
        </div>

        {editing && <form className="room-card-editor" onSubmit={submit}>
            <label className="field">
                Tipe kamar
                <select value={form.data.room_type_id} onChange={e => form.setData('room_type_id', Number(e.target.value))}>
                    {roomTypes.map(type => <option key={type.id} value={type.id}>{type.landing_label} ({money(type.price_monthly)})</option>)}
                </select>
            </label>

            <label className="field">
                Status ketersediaan
                <select value={form.data.status} onChange={e => form.setData('status', e.target.value)}>
                    <option value="available">Kosong (Tampil tersedia)</option>
                    <option value="occupied">Terisi</option>
                    <option value="maintenance">Perawatan</option>
                </select>
                {form.errors.status && <span className="error">{form.errors.status}</span>}
            </label>

            <label className="field">
                Catatan internal
                <input type="text" value={form.data.notes} onChange={e => form.setData('notes', e.target.value)} placeholder="Opsional (internal pemilik)"/>
            </label>

            <div className="room-card-editor-foot">
                <button type="submit" className="room-card-save-btn" disabled={form.processing}>
                    {form.processing ? 'Menyimpan…' : 'Simpan'}
                </button>
                <button type="button" className="room-card-cancel-btn" onClick={cancelEdit}>Batal</button>
            </div>
        </form>}
    </article>;
}

export default function Rooms({roomTypes, rooms}) {
    const [filter, setFilter] = useState('all');
    const filteredRooms = rooms.filter(room => filter === 'all' || room.status === filter);

    return <OwnerLayout page="kamar" title="Kamar & Harga" subtitle="Perubahan harga dan status ketersediaan langsung tercermin di halaman depan RumahIjo.">
        <Head title="Kamar & Harga | RumahIjo"/>

        <div className="owner-stack">
            <div className="owner-grid-3">
                {roomTypes.map(type => <RoomTypeEditor key={type.id} type={type}/>)}
            </div>

            <section className="panel">
                <div className="panel-heading room-inventory-heading">
                    <div className="panel-title-group">
                        <OwnerIcon name="kamar" className="panel-title-icon"/>
                        <div>
                            <span className="eyebrow-label">INVENTARIS 10 KAMAR AKTIF</span>
                            <h2>Status & penempatan kamar</h2>
                        </div>
                    </div>

                    <div className="owner-chips" role="tablist" aria-label="Filter status kamar">
                        {[
                            ['all', `Semua (${rooms.length})`],
                            ['available', `Kosong (${rooms.filter(r => r.status === 'available').length})`],
                            ['occupied', `Terisi (${rooms.filter(r => r.status === 'occupied').length})`],
                            ['maintenance', `Perawatan (${rooms.filter(r => r.status === 'maintenance').length})`],
                        ].map(([val, label]) => (
                            <button type="button" key={val} className={filter === val ? 'is-active' : ''} onClick={() => setFilter(val)}>
                                {label}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="owner-rooms-grid">
                    {filteredRooms.map(room => <RoomCardEditor key={room.id} room={room} roomTypes={roomTypes}/>)}
                </div>
            </section>
        </div>
    </OwnerLayout>;
}
