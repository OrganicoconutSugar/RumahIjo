import React, {useEffect, useRef, useState} from 'react';
import {ImagePlus, RefreshCw, Trash2} from 'lucide-react';
import {roomPhotos} from '../../../../src/roomPhotos.js';

// Leave room for the other form fields within PHP's 2 MB request limit.
async function preparePhoto(file, maxBytes) {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        throw new Error('Pilih foto JPG, PNG, atau WebP.');
    }

    const image = new Image();
    image.src = URL.createObjectURL(file);
    try {
        await image.decode();
        const canvas = document.createElement('canvas');
        const context = canvas.getContext('2d');
        for (const [edge, quality] of [[1600, 0.87], [1280, 0.81], [1024, 0.76], [768, 0.7]]) {
            const scale = Math.min(1, edge / Math.max(image.naturalWidth, image.naturalHeight));
            canvas.width = Math.round(image.naturalWidth * scale);
            canvas.height = Math.round(image.naturalHeight * scale);
            context.fillStyle = '#fff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.drawImage(image, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', quality));
            if (blob && blob.size <= maxBytes) {
                return new File([blob], 'kamar.jpg', {type: 'image/jpeg'});
            }
        }
    } catch {
        throw new Error('Foto tidak bisa dibuka. Coba pilih file lain.');
    } finally {
        URL.revokeObjectURL(image.src);
    }
    throw new Error('Foto terlalu besar. Coba pilih foto yang lebih kecil.');
}

export default function RoomPhotoEditor({photos, limit, onChange, error, preparing, setPreparing, saving}) {
    const [index, setIndex] = useState(0);
    const [warning, setWarning] = useState('');
    const addInput = useRef(null);
    const replaceInput = useRef(null);
    const previews = useRef(new Set());
    const selected = photos[index];
    const initial = photos.length === roomPhotos.length && photos.every((photo, i) => photo.id === roomPhotos[i].id);
    const busy = preparing || saving;

    useEffect(() => {
        const urls = previews.current;
        return () => urls.forEach(url => URL.revokeObjectURL(url));
    }, []);

    function update(next, selection) {
        for (const url of previews.current) {
            if (!next.some(photo => photo.src === url)) {
                URL.revokeObjectURL(url);
                previews.current.delete(url);
            }
        }
        setWarning('');
        setIndex(selection);
        onChange(next);
    }

    async function pick(event, replace = false) {
        const files = Array.from(event.target.files);
        event.target.value = '';
        if (!files.length) return;
        if (!replace && photos.length + files.length > limit) {
            setWarning(`Maksimal ${limit} foto. Kamu masih bisa menambah ${limit - photos.length} foto.`);
            return;
        }

        setWarning('');
        setPreparing(true);
        try {
            const prepared = [];
            const kept = photos.filter((_, i) => !replace || i !== index);
            const used = kept.reduce((total, photo) => total + (photo.file?.size || 0), 0);
            const budget = Math.floor((1900000 - used) / files.length);
            if (budget < 60000) {
                throw new Error('Simpan perubahan dulu sebelum menambah foto berikutnya.');
            }
            for (const file of files) {
                prepared.push(await preparePhoto(file, budget));
            }
            const added = prepared.map(file => {
                const src = URL.createObjectURL(file);
                previews.current.add(src);
                return {id: src, src, file};
            });
            if (replace) {
                update(photos.map((photo, i) => i === index ? added[0] : photo), index);
            } else {
                update([...added, ...photos], 0);
            }
        } catch (exception) {
            setWarning(exception.message);
        } finally {
            setPreparing(false);
        }
    }

    function remove() {
        const next = photos.filter(photo => photo !== selected);
        update(next, Math.max(0, Math.min(index, next.length - 1)));
    }

    return <section className="room-photo-editor" aria-label="Foto kamar">
        <div className="room-photo-heading">
            <strong>Foto kamar <span>{photos.length}/{limit}</span></strong>
            <input type="file" hidden ref={addInput} multiple accept="image/jpeg,image/png,image/webp"
                aria-label="Pilih foto baru" onChange={event => pick(event)}/>
            <input type="file" hidden ref={replaceInput} accept="image/jpeg,image/png,image/webp"
                aria-label="Pilih foto pengganti" onChange={event => pick(event, true)}/>
            <button type="button" disabled={busy || photos.length >= limit} onClick={() => addInput.current.click()}>
                <ImagePlus size={16} aria-hidden="true"/>{preparing ? 'Menyiapkan…' : 'Tambah foto'}
            </button>
        </div>
        {selected ? <>
            <div className="room-photo-stage">
                <img src={selected.src} alt={selected.alt || `Foto kamar ${index + 1}`} style={{objectPosition: selected.position}}/>
                {index === 0 && <span>Sampul</span>}
            </div>
            <div className="room-photo-strip" role="group" aria-label="Pilih foto">
                {photos.map((photo, i) => <button type="button" key={photo.id}
                    aria-label={`Foto ${i + 1}${i === 0 ? ', sampul' : ''}`} aria-pressed={index === i}
                    disabled={busy} onClick={() => setIndex(i)}>
                    <img src={photo.src} alt="" style={{objectPosition: photo.position}}/>
                </button>)}
            </div>
            <div className="room-photo-actions">
                {index === 0 ? <small>Tampil pertama di “Cari ruangmu”</small> :
                    <button type="button" disabled={busy}
                        onClick={() => update([selected, ...photos.filter(photo => photo !== selected)], 0)}>
                        Jadikan sampul
                    </button>}
                <button type="button" disabled={busy} onClick={() => replaceInput.current.click()}>
                    <RefreshCw size={14} aria-hidden="true"/>Ganti
                </button>
                <button type="button" disabled={busy} className="remove-photo" onClick={remove}>
                    <Trash2 size={15} aria-hidden="true"/>Hapus
                </button>
            </div>
        </> : <div className="room-photo-empty">
            <strong>Belum ada foto</strong>
            <small>Pratinjau kamar di “Cari ruangmu” akan disembunyikan.</small>
        </div>}
        {(warning || error) && <p className="error" role="alert">{warning || error}</p>}
        {!initial && <button type="button" className="room-photo-reset" disabled={busy}
            onClick={() => update(roomPhotos, 0)}>Pulihkan foto awal</button>}
    </section>;
}
