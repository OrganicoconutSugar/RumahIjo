import React, {useEffect, useRef, useState} from 'react';
import {Head, Link, useForm} from '@inertiajs/react';
import {StatusFilters, PanelTitle, PortalDialog} from '../PortalUI.jsx';
import {resolveRoomPhotos} from '../../../../src/landingData.js';
import {roomPhotos, roomUpdateChannel} from '../../../../src/roomPhotos.js';
import RoomPhotoEditor from './RoomPhotoEditor.jsx';
import OwnerLayout, {formatDate, money} from './OwnerLayout.jsx';

const roomStatusMeta = {
    available: {label: 'Tersedia', tone: 'is-available'},
    occupied: {label: 'Terisi', tone: 'is-occupied'},
    maintenance: {label: 'Perawatan', tone: 'is-maintenance'},
};

function RoomTypeEditor({type, onClose}) {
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
        form.patch(`/pemilik/tipe-kamar/${type.id}`, {preserveScroll: true, onSuccess: onClose});
    }

    return <form onSubmit={submit}>
        <p>Harga dan fasilitas ini tampil di halaman depan.</p>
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
        </div>
    </form>;
}

function RoomEditModal({room, roomTypes, photoLimit, onClose}) {
    const [photos, setPhotos] = useState(() => resolveRoomPhotos(room.photos, roomPhotos));
    const photoVersion = useRef(room.photo_version);
    const [preparing, setPreparing] = useState(false);
    const [photosChanged, setPhotosChanged] = useState(false);
    const form = useForm({
        room_type_id: room.room_type_id,
        status: room.status,
        notes: room.notes || '',
    });

    function submit(event) {
        event.preventDefault();
        if (preparing || form.processing) return;
        form.transform(data => ({
            ...data,
            _method: 'patch',
            ...(photosChanged && {
                photo_version: photoVersion.current,
                photo_count: photos.length,
                photos: photos.map(({id, file}) => file ? {id: 'upload', file} : {id}),
            }),
        }));
        form.post(`/pemilik/kamar/${room.id}`, {
            queryStringArrayFormat: 'indices',
            preserveScroll: true,
            onSuccess: () => {
                onClose();
                if (window.BroadcastChannel) {
                    const channel = new BroadcastChannel(roomUpdateChannel);
                    channel.postMessage('updated');
                    channel.close();
                }
            },
        });
    }

    const photoError = Object.entries(form.errors).find(([key]) => key.startsWith('photo'))?.[1];

    function changePhotos(next) {
        setPhotos(next);
        setPhotosChanged(true);
        const photoErrors = Object.keys(form.errors).filter(key => key.startsWith('photo'));
        if (photoErrors.length) form.clearErrors(...photoErrors);
    }

    const statusOptions = [
        {value: 'available', label: 'Tersedia', hint: 'Tampil kosong di beranda'},
        {value: 'occupied', label: 'Terisi', hint: 'Sedang ditempati'},
        {value: 'maintenance', label: 'Perawatan', hint: 'Tidak ditawarkan'},
    ];

    return <PortalDialog title={`Kamar ${room.number} · Lantai ${room.floor}`} wide
        onClose={event => {
            if (form.processing || preparing) event?.preventDefault();
            else onClose();
        }}>
        <form onSubmit={submit}>
            <div className="room-edit-columns">
                <RoomPhotoEditor photos={photos} limit={photoLimit} onChange={changePhotos} error={photoError}
                    preparing={preparing} setPreparing={setPreparing} saving={form.processing}/>
                <div className="room-edit-info">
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
                            {form.errors.room_type_id && <span className="error">{form.errors.room_type_id}</span>}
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
                                placeholder="Misalnya, AC baru diservis"
                            />
                            {form.errors.notes && <span className="error">{form.errors.notes}</span>}
                        </label>
                    </div>
                </div>
            </div>

            <div className="room-edit-dialog-foot">
                <button type="button" className="secondary-action" onClick={onClose} disabled={form.processing || preparing}>Batal</button>
                <button type="submit" className="primary-action" disabled={form.processing || preparing}>
                    {form.processing ? 'Menyimpan…' : 'Simpan perubahan'}
                </button>
            </div>
        </form>
    </PortalDialog>;
}

function RoomUnitRow({room, onEdit}) {
    const status = roomStatusMeta[room.status] || {label: room.status};
    const tenant = room.occupant;
    return <article className="unit-row">
        <div className="unit-label">
            <strong className={'unit-number ' + status.tone} aria-label={'Kamar ' + room.number}>{room.number}</strong>
            <div><strong>{room.landing_label}</strong><small>Lantai {room.floor}</small></div>
        </div>
        <strong className="unit-price">{money(room.price_monthly)}<small> / bulan</small></strong>
        <div className="unit-tenant">
            {tenant ? <>
                <Link className="row-link" href={`/pemilik/penyewa/${tenant.user_id}?from=kamar#biodata-penyewa`}>{tenant.name}</Link>
                <small>Sampai {formatDate(tenant.end_date)}</small>
            </> : room.status === 'available'
                ? <Link className="row-link" href="/pemilik/penyewa">Isi kamar</Link>
                : <small>Tanpa penghuni</small>}
            {room.notes && <small>{room.notes}</small>}
        </div>
        <span className={'room-status-pill ' + status.tone}>
            <span className="room-status-dot" aria-hidden="true"/>{status.label}
        </span>
        <button type="button" className="row-action" aria-label={'Atur kamar ' + room.number} onClick={() => onEdit(room)}>Atur</button>
    </article>;
}

export default function Rooms({roomTypes, rooms, photoLimit}) {
    const [statusFilter, setStatusFilter] = useState('all');
    const [floorFilter, setFloorFilter] = useState('all');
    const [editingRoomId, setEditingRoomId] = useState(null);
    const [editingType, setEditingType] = useState(null);

    const floors = [...new Set(rooms.map(room => room.floor))].sort((a, b) => a - b);

    const filteredRooms = rooms.filter(room => {
        const matchesStatus = statusFilter === 'all' || room.status === statusFilter;
        const matchesFloor = floorFilter === 'all' || room.floor === floorFilter;
        return matchesStatus && matchesFloor;
    });

    const editingRoom = editingRoomId !== null ? rooms.find(room => room.id === editingRoomId) || null : null;

    return <OwnerLayout page="kamar">
        <Head title="Kamar & Harga | RumahIjo"/>
        <div className="page-stack">
            <section className="room-rates" aria-label="Harga sewa per bulan">
                <PanelTitle icon="tagihan">Sewa bulanan</PanelTitle>
                {roomTypes.map(type => <button type="button" key={type.id} onClick={() => setEditingType(type)}>
                    <span>{type.landing_label}</span>
                    <strong>{money(type.price_monthly)}</strong>
                    <span className="row-link">Ubah</span>
                </button>)}
            </section>
            <section className="panel">
                <PanelTitle icon="kamar">Daftar kamar</PanelTitle>
                <div className="room-inventory-toolbar">
                    <StatusFilters label="Filter status kamar" items={rooms} value={statusFilter} onChange={setStatusFilter}
                        options={[['all', 'Semua'], ['available', 'Tersedia'], ['occupied', 'Terisi'], ['maintenance', 'Perawatan']]}/>

                    {floors.length > 1 && <div className="room-floor-filter" role="group" aria-label="Filter lantai">
                        <button
                            type="button"
                            aria-pressed={floorFilter === 'all'}
                            className={floorFilter === 'all' ? 'is-active' : ''}
                            onClick={() => setFloorFilter('all')}
                        >
                            Semua lantai
                        </button>
                        {floors.map(floor => (
                            <button
                                key={floor}
                                type="button"
                                aria-pressed={floorFilter === floor}
                                className={floorFilter === floor ? 'is-active' : ''}
                                onClick={() => setFloorFilter(floor)}
                            >
                                Lantai {floor}
                            </button>
                        ))}
                    </div>}
                </div>

                {filteredRooms.length > 0 ? (
                    <div className="unit-list">
                        {filteredRooms.map(room => (
                            <RoomUnitRow key={room.id} room={room} onEdit={selected => setEditingRoomId(selected.id)}/>
                        ))}
                    </div>
                ) : (
                    <div className="room-inventory-empty">
                        <strong>Tidak ada kamar yang cocok dengan filter ini.</strong>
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

        {editingType && <PortalDialog title={'Harga dan fasilitas · ' + editingType.landing_label} onClose={() => setEditingType(null)}>
            <RoomTypeEditor type={editingType} onClose={() => setEditingType(null)}/>
        </PortalDialog>}
        {editingRoom && <RoomEditModal
            key={editingRoom.id}
            room={editingRoom}
            photoLimit={photoLimit}
            roomTypes={roomTypes}
            onClose={() => setEditingRoomId(null)}
        />}
    </OwnerLayout>;
}
