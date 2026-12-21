import React, { useEffect, useRef, useState } from 'react';
import { ImagePlus, X } from 'lucide-react';

const MAX_FILES = 3;
const MAX_DIMENSION = 1600;
const COMPRESS_THRESHOLD_BYTES = 1.4 * 1024 * 1024;
const MAX_ACCEPTED_BYTES = 5 * 1024 * 1024;

function formatFileSize(bytes) {
    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

async function prepareImageFile(file) {
    const isCompressible = /^image\/(jpeg|jpg|png|webp|heic|heif)$/i.test(file.type) || file.type.startsWith('image/');
    if (!isCompressible) {
        return file;
    }

    const needsResizeOrConvert = file.size > COMPRESS_THRESHOLD_BYTES || !/^image\/(jpeg|png|webp)$/i.test(file.type);
    if (!needsResizeOrConvert || typeof createImageBitmap !== 'function') {
        return file;
    }

    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, MAX_DIMENSION / Math.max(bitmap.width, bitmap.height));
        const width = Math.max(1, Math.round(bitmap.width * scale));
        const height = Math.max(1, Math.round(bitmap.height * scale));
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
            bitmap.close();
            return file;
        }
        ctx.drawImage(bitmap, 0, 0, width, height);
        bitmap.close();

        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.84));
        if (!blob || (blob.size >= file.size && /^image\/(jpeg|png|webp)$/i.test(file.type))) {
            return file;
        }

        const baseName = file.name.replace(/\.[^.]+$/, '') || 'lampiran';
        return new File([blob], `${baseName}.jpg`, { type: 'image/jpeg', lastModified: Date.now() });
    } catch {
        return file;
    }
}

export default function TicketAttachmentPicker({
    files = [],
    onChange,
    label = 'Lampiran foto bukti (opsional · maks. 3 foto)',
    disabled = false,
}) {
    const inputRef = useRef(null);
    const [preparing, setPreparing] = useState(false);
    const [localError, setLocalError] = useState('');
    const [previews, setPreviews] = useState([]);

    useEffect(() => {
        const urls = files.map(file => ({
            name: file.name,
            size: file.size,
            url: URL.createObjectURL(file),
        }));
        setPreviews(urls);
        if (files.length === 0 && inputRef.current) {
            inputRef.current.value = '';
        }
        return () => urls.forEach(item => URL.revokeObjectURL(item.url));
    }, [files]);

    async function handleFileSelect(event) {
        const picked = Array.from(event.target.files || []);
        if (inputRef.current) {
            inputRef.current.value = '';
        }
        if (!picked.length) {
            return;
        }

        setLocalError('');
        const remainingSlots = MAX_FILES - files.length;
        if (remainingSlots <= 0) {
            setLocalError(`Maksimal ${MAX_FILES} foto per pesan.`);
            return;
        }

        const slice = picked.slice(0, remainingSlots);
        if (picked.length > remainingSlots) {
            setLocalError(`Hanya ${MAX_FILES} foto pertama yang dilampirkan.`);
        }

        setPreparing(true);
        try {
            const prepared = await Promise.all(slice.map(prepareImageFile));
            const valid = [];
            for (const item of prepared) {
                if (!item.type.startsWith('image/')) {
                    setLocalError('Hanya berkas gambar (JPG, PNG, atau WEBP) yang dapat diunggah.');
                    continue;
                }
                if (item.size > MAX_ACCEPTED_BYTES) {
                    setLocalError(`Ukuran "${item.name}" masih di atas 5 MB. Pilih foto lain yang lebih kecil.`);
                    continue;
                }
                valid.push(item);
            }
            if (valid.length) {
                onChange([...files, ...valid].slice(0, MAX_FILES));
            }
        } finally {
            setPreparing(false);
        }
    }

    function removeFile(index) {
        setLocalError('');
        onChange(files.filter((_, i) => i !== index));
    }

    return (
        <div className="ticket-upload-field">
            <div className="ticket-upload-head">
                <span className="ticket-upload-label">{label}</span>
                <span className="ticket-upload-count">{files.length} / {MAX_FILES}</span>
            </div>

            <div className="ticket-upload-controls">
                <input
                    ref={inputRef}
                    type="file"
                    accept="image/jpeg,image/png,image/webp,image/*"
                    multiple
                    disabled={disabled || preparing || files.length >= MAX_FILES}
                    className="ticket-upload-input"
                    onChange={handleFileSelect}
                />
                <button
                    type="button"
                    className="secondary-action ticket-upload-btn"
                    disabled={disabled || preparing || files.length >= MAX_FILES}
                    onClick={() => inputRef.current?.click()}
                >
                    <ImagePlus size={16} aria-hidden="true"/>
                    <span>
                        {preparing
                            ? 'Menyiapkan foto…'
                            : files.length >= MAX_FILES
                                ? 'Batas 3 foto tercapai'
                                : files.length > 0
                                    ? 'Tambah foto lagi'
                                    : 'Pilih foto bukti'}
                    </span>
                </button>
                <span className="ticket-upload-hint">JPG, PNG, WEBP · maks. 5 MB/foto (foto besar dikompres otomatis)</span>
            </div>

            {previews.length > 0 && (
                <div className="ticket-upload-previews" role="list" aria-label="Pratinjau foto yang akan diunggah">
                    {previews.map((item, index) => (
                        <div className="ticket-upload-thumb" role="listitem" key={`${item.name}-${index}`}>
                            <img src={item.url} alt={`Pratinjau ${item.name}`}/>
                            <div className="ticket-upload-thumb-meta">
                                <strong>{item.name}</strong>
                                <small>{formatFileSize(item.size)}</small>
                            </div>
                            <button
                                type="button"
                                className="ticket-upload-remove"
                                aria-label={`Hapus ${item.name}`}
                                onClick={() => removeFile(index)}
                            >
                                <X size={14} aria-hidden="true"/>
                            </button>
                        </div>
                    ))}
                </div>
            )}

            {localError && <p className="error" role="alert">{localError}</p>}
        </div>
    );
}
