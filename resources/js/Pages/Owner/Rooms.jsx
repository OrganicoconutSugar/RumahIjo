import React, {useEffect, useRef, useState} from 'react';
import {Head, Link, useForm} from '@inertiajs/react';
import {Check, SlidersHorizontal, UserPlus, X} from 'lucide-react';
import OwnerLayout, {formatDate, money, OwnerIcon} from './OwnerLayout.jsx';

const roomStatusMeta = {
    available: {label: 'Tersedia', short: 'Kosong', tone: 'is-available'},
    occupied: {label: 'Terisi', short: 'Terisi', tone: 'is-occupied'},
    maintenance: {label: 'Perawatan', short: 'Perawatan', tone: 'is-maintenance'},
};

function RoomTypeEditor({type}) {
    const form = useForm({
        price_monthly: String(type.price_monthly),
        description: type.description || '',
        facilities_text: (type.facilities || []).join(', '),
    });

    useEffect(() => {
        form.setData({
            price_monthly: String(type.price_monthly),
            description: type.description || '',
            facilities_text: (type.facilities || []).join(', '),
        });
    }, [type.price_monthly, type.description, JSON.stringify(type.facilities || [])]);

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
        }));
        form.patch(`/pemilik/tipe-kamar/${type.id}`, {preserveScroll: true});
    }

    return <form className="panel room-type-card" onSubmit={submit}>
        <div className="panel-heading room-type-card-head">
            <div>
                <span className="eyebrow-label">TIPE KAMAR</span>
                <h2>{type.landing_label}</h2>
            </div>
            <span className="room-type-price-pill">{money(type.price_monthly)}<small>/bln</small></span>
        </div>

        <label className="field">
            Harga sewa per bulan (Rp)
            <input
                type="number"
                min="50000"
                max="50000000"
                step="1000"
                value={form.data.price_monthly}
                onChange={e => form.setData('price_monthly', e.target.value)}
                required
            />
            {form.errors.price_monthly && <span className="error">{form.errors.price_monthly}</span>}
        </label>

        <label className="field">
            Fasilitas (pisahkan dengan koma)
            <input
                type="text"
                value={form.data.facilities_text}
                onChange={e => form.setData('facilities_text', e.target.value)}
                placeholder="WiFi, Kamar mandi dalam"
            />
            {form.errors.facilities && <span className="error">{form.errors.facilities}</span>}
        </label>

        <label className="field">
            Catatan tipe kamar
            <input
                type="text"
                value={form.data.description}
                onChange={e => form.setData('description', e.target.value)}
                placeholder="Deskripsi singkat"
            />
        </label>

        <div className="room-type-card-foot">
            <button type="submit" className="primary-action" disabled={form.processing}>
                {form.processing ? 'Menyimpan…' : 'Simpan harga'}
            </button>
            {form.recentlySuccessful && <span className="room-type-saved" role="status"><Check size={14} aria-hidden="true"/> Tersinkron</span>}
        </div>
    </form>;
}

function RoomEditModal({room, roomTypes, onClose}) {
    const dialogRef = useRef(null);
    const form = useForm({
        room_type_id: room.room_type_id,
        status: room.status,
        notes: room.notes || '',
    });

    useEffect(() => {
        const dialog = dialogRef.current;
        if (!dialog) {
            return undefined;
        }
        if (!dialog.open) {
            dialog.showModal();
        }
        return () => {
            if (dialog.open) {
                dialog.close();
            }
        };
    }, []);

    function handleBackdrop(event) {
        if (event.target === event.currentTarget) {
            onClose();
        }
    }

    function submit(event) {
        event.preventDefault();
        form.patch(`/pemilik/kamar/${room.id}`, {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    }

    const statusOptions = [
        {value: 'available', label: 'Tersedia', hint: 'Tampil kosong di beranda'},
        {value: 'occupied', label: 'Terisi', hint: 'Sedang ditempati'},
        {value: 'maintenance', label: 'Perawatan', hint: 'Tidak ditawarkan'},
    ];

    return <dialog
        ref={dialogRef}
        className="room-edit-dialog"
        aria-labelledby="room-edit-dialog-title"
        onCancel={event => {
            event.preventDefault();
            onClose();
        }}
        onClick={handleBackdrop}
    >
        <form className="room-edit-dialog-card" onSubmit={submit}>
            <div className="room-edit-dialog-head">
                <div>
                    <span className="eyebrow-label">ATUR UNIT · LANTAI {room.floor}</span>
                    <h3 id="room-edit-dialog-title">Kamar {room.number}</h3>
                </div>
                <button type="button" className="room-edit-dialog-close" onClick={onClose} aria-label={`Tutup pengaturan Kamar ${room.number}`}>
                    <X size={18} aria-hidden="true"/>
                </button>
            </div>

            {room.occupant && <div className="room-edit-occupant-notice">
                <span className="room-occupant-avatar" aria-hidden="true">{room.occupant.name.charAt(0).toUpperCase()}</span>
                <div>
                    <strong>Ditempati {room.occupant.name}</strong>
                    <span>Kontrak aktif s.d. {formatDate(room.occupant.end_date)}</span>
                </div>
                <Link className="room-edit-occupant-link" href={`/pemilik/penyewa/${room.occupant.user_id}?from=kamar#biodata-penyewa`}>
                    Biodata
                </Link>
            </div>}

            <div className="room-edit-dialog-body">
                <label className="field">
                    Tipe kamar
                    <select value={form.data.room_type_id} onChange={e => form.setData('room_type_id', Number(e.target.value))}>
                        {roomTypes.map(type => (
                            <option key={type.id} value={type.id}>
                                {type.landing_label} — {money(type.price_monthly)}/bln
                            </option>
                        ))}
                    </select>
                </label>

                <fieldset className="room-status-picker">
                    <legend>Status ketersediaan</legend>
                    <div className="room-status-picker-grid">
                        {statusOptions.map(option => {
                            const selected = form.data.status === option.value;
                            return <button
                                key={option.value}
                                type="button"
                                className={`room-status-option ${roomStatusMeta[option.value].tone} ${selected ? 'is-selected' : ''}`}
                                aria-pressed={selected}
                                onClick={() => form.setData('status', option.value)}
                            >
                                <span className="room-status-dot" aria-hidden="true"/>
                                <strong>{option.label}</strong>
                                <small>{option.hint}</small>
                            </button>;
                        })}
                    </div>
                    {form.errors.status && <span className="error" role="alert">{form.errors.status}</span>}
                </fieldset>

                <label className="field">
                    Catatan internal pemilik
                    <input
                        type="text"
                        value={form.data.notes}
                        onChange={e => form.setData('notes', e.target.value)}
                        placeholder="Contoh: AC baru diservis, cat ulang minggu depan"
                    />
                    {form.errors.notes && <span className="error">{form.errors.notes}</span>}
                </label>
            </div>

            <div className="room-edit-dialog-foot">
                <button type="button" className="secondary-action" onClick={onClose}>Batal</button>
                <button type="submit" className="primary-action" disabled={form.processing}>
                    {form.processing ? 'Menyimpan…' : 'Simpan perubahan'}
                </button>
            </div>
        </form>
    </dialog>;
}

function RoomUnitCard({room, onEdit}) {
    const statusInfo = roomStatusMeta[room.status] || {label: room.status, tone: 'is-occupied'};
    const isVacant = !room.occupant;

    return <article className={`owner-room-card ${statusInfo.tone}`}>
        <div className="owner-room-card-head">
            <div className="owner-room-id-group">
                <span className="owner-room-badge-num" aria-hidden="true">{room.number}</span>
                <div className="owner-room-title-wrap">
                    <div className="owner-room-number">Kamar {room.number}</div>
                    <div className="owner-room-specs">
                        <span>Lt. {room.floor}</span>
                        <span className="owner-room-dot" aria-hidden="true">·</span>
                        <span>{room.landing_label}</span>
                        <span className="owner-room-dot" aria-hidden="true">·</span>
                        <strong>{money(room.price_monthly)}/bln</strong>
                    </div>
                </div>
            </div>

            <span className={`room-status-pill ${statusInfo.tone}`}>
                <span className="room-status-dot" aria-hidden="true"/>
                {statusInfo.label}
            </span>
        </div>

        <div className={`room-occupant-box ${isVacant ? 'is-vacant' : ''}`}>
            {room.occupant ? <>
                <span className="room-occupant-avatar" aria-hidden="true">
                    {room.occupant.name.charAt(0).toUpperCase()}
                </span>
                <div className="room-occupant-info">
                    <strong>{room.occupant.name}</strong>
                    <span>Kontrak aktif s.d. {formatDate(room.occupant.end_date)}</span>
                </div>
            </> : <>
                <span className="room-occupant-avatar is-vacant" aria-hidden="true">—</span>
                <div className="room-occupant-info">
                    <strong className="is-vacant">Belum ada penghuni</strong>
                    <span>{room.status === 'maintenance' ? 'Sedang dalam perawatan' : 'Tampil tersedia di halaman depan'}</span>
                </div>
            </>}
        </div>

        {room.notes && <p className="room-card-note" title={room.notes}>Catatan: {room.notes}</p>}

        <div className="room-card-actions">
            {room.occupant ? (
                <Link className="room-action-primary is-secondary" href={`/pemilik/penyewa/${room.occupant.user_id}?from=kamar#biodata-penyewa`}>
                    <span>Detail penyewa</span>
                </Link>
            ) : (
                <Link className="room-action-primary" href="/pemilik/penyewa">
                    <UserPlus size={14} aria-hidden="true"/>
                    <span>Isi kamar</span>
                </Link>
            )}
            <button type="button" className="room-action-settings" onClick={() => onEdit(room)}>
                <SlidersHorizontal size={14} aria-hidden="true"/>
                <span>Atur</span>
            </button>
        </div>
    </article>;
}

export default function Rooms({roomTypes, rooms}) {
    const [statusFilter, setStatusFilter] = useState('all');
    const [floorFilter, setFloorFilter] = useState('all');
    const [editingRoomId, setEditingRoomId] = useState(null);

    const floors = [...new Set(rooms.map(room => room.floor))].sort((a, b) => a - b);
    const counts = {
        all: rooms.length,
        available: rooms.filter(r => r.status === 'available').length,
        occupied: rooms.filter(r => r.status === 'occupied').length,
        maintenance: rooms.filter(r => r.status === 'maintenance').length,
    };

    const filteredRooms = rooms.filter(room => {
        const matchesStatus = statusFilter === 'all' || room.status === statusFilter;
        const matchesFloor = floorFilter === 'all' || room.floor === floorFilter;
        return matchesStatus && matchesFloor;
    });

    const editingRoom = editingRoomId !== null ? rooms.find(room => room.id === editingRoomId) || null : null;

    return <OwnerLayout page="kamar" title="Kamar & Harga" subtitle="Perubahan harga dan status ketersediaan langsung tercermin di halaman depan RumahIjo.">
        <Head title="Kamar & Harga | RumahIjo"/>

        <div className="owner-stack">
            <div className="owner-grid-3">
                {roomTypes.map(type => <RoomTypeEditor key={type.id} type={type}/>)}
            </div>

            <section className="panel room-inventory-panel">
                <div className="panel-heading room-inventory-heading">
                    <div className="panel-title-group">
                        <OwnerIcon name="kamar" className="panel-title-icon"/>
                        <div>
                            <span className="eyebrow-label">INVENTARIS {rooms.length} KAMAR AKTIF</span>
                            <h2>Status & penempatan kamar</h2>
                        </div>
                    </div>

                    <div className="room-inventory-summary" aria-label="Ringkasan ketersediaan">
                        <span className="room-summary-stat is-available">
                            <span className="room-status-dot" aria-hidden="true"/>
                            <strong>{counts.available}</strong> tersedia
                        </span>
                        <span className="room-summary-stat is-occupied">
                            <span className="room-status-dot" aria-hidden="true"/>
                            <strong>{counts.occupied}</strong> terisi
                        </span>
                        {counts.maintenance > 0 && <span className="room-summary-stat is-maintenance">
                            <span className="room-status-dot" aria-hidden="true"/>
                            <strong>{counts.maintenance}</strong> perawatan
                        </span>}
                    </div>
                </div>

                <div className="room-inventory-toolbar">
                    <div className="owner-chips" role="tablist" aria-label="Filter status kamar">
                        {[
                            ['all', 'Semua', counts.all],
                            ['available', 'Tersedia', counts.available],
                            ['occupied', 'Terisi', counts.occupied],
                            ['maintenance', 'Perawatan', counts.maintenance],
                        ].map(([val, label, count]) => (
                            <button
                                type="button"
                                key={val}
                                role="tab"
                                aria-selected={statusFilter === val}
                                className={statusFilter === val ? 'is-active' : ''}
                                onClick={() => setStatusFilter(val)}
                            >
                                <span>{label}</span>
                                <em className="chip-count">{count}</em>
                            </button>
                        ))}
                    </div>

                    {floors.length > 1 && <div className="room-floor-filter" role="group" aria-label="Filter lantai">
                        <button
                            type="button"
                            className={floorFilter === 'all' ? 'is-active' : ''}
                            onClick={() => setFloorFilter('all')}
                        >
                            Semua lantai
                        </button>
                        {floors.map(floor => (
                            <button
                                key={floor}
                                type="button"
                                className={floorFilter === floor ? 'is-active' : ''}
                                onClick={() => setFloorFilter(floor)}
                            >
                                Lantai {floor}
                            </button>
                        ))}
                    </div>}
                </div>

                {filteredRooms.length > 0 ? (
                    <div className="owner-rooms-grid">
                        {filteredRooms.map(room => (
                            <RoomUnitCard key={room.id} room={room} onEdit={selected => setEditingRoomId(selected.id)}/>
                        ))}
                    </div>
                ) : (
                    <div className="room-inventory-empty">
                        <strong>Tidak ada kamar yang cocok dengan filter ini.</strong>
                        <p>Coba ubah filter status atau lantai untuk melihat seluruh unit kamar.</p>
                        <button
                            type="button"
                            className="secondary-action"
                            onClick={() => {
                                setStatusFilter('all');
                                setFloorFilter('all');
                            }}
                        >
                            Tampilkan semua kamar
                        </button>
                    </div>
                )}
            </section>
        </div>

        {editingRoom && <RoomEditModal
            key={editingRoom.id}
            room={editingRoom}
            roomTypes={roomTypes}
            onClose={() => setEditingRoomId(null)}
        />}
    </OwnerLayout>;
}
