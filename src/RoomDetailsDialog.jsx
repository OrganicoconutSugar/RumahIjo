import React, { useEffect, useRef, useState } from 'react';
import { Check, ChevronLeft, ChevronRight, Maximize2, X as CloseIcon } from 'lucide-react';
import { ArrowUpRight, Home } from './Icons3D';
import { buildRoomInquiry, maxRequestableFurniture, requestableFurniture } from './landingData';

const ROOM_DESCRIPTIONS = {
  Kosongan: 'Ruang tanpa furnitur bawaan, siap kamu tata dengan perlengkapan sendiri.',
  Isian: 'Pilih perlengkapan yang kamu butuhkan — ketersediaan dan biaya akan dikonfirmasi pengelola.',
  Full: 'Perlengkapan utama sudah tersedia sehingga kamu bisa langsung menempati kamar.',
};

export default function RoomDetailsDialog({ room, inventory = [], onClose, onContact }) {
  const dialogRef = useRef(null);
  const touchStartX = useRef(null);
  const [photoIndex, setPhotoIndex] = useState(0);
  const [lightboxOpen, setLightboxOpen] = useState(false);
  const [selectedRoomNumber, setSelectedRoomNumber] = useState('');
  const [requestedItems, setRequestedItems] = useState([]);
  const [requestNote, setRequestNote] = useState('');
  const [failedPhotos, setFailedPhotos] = useState([]);

  const selectedRoom = inventory.find(item => item.id === selectedRoomNumber);
  const photos = selectedRoom?.photos ?? room.photos;
  const activeIndex = photoIndex < photos.length ? photoIndex : 0;
  const activePhoto = failedPhotos.includes(photos[activeIndex]?.src) ? null : photos[activeIndex];
  const photoCount = String(photos.length).padStart(2, '0');
  const isCustomRoom = room.type === 'Isian';
  const isLimitReached = requestedItems.length >= maxRequestableFurniture;
  const availableRooms = inventory.filter(item => item.status === 'Kosong');
  const description = ROOM_DESCRIPTIONS[room.type] || room.description || '';

  useEffect(() => {
    const dialog = dialogRef.current;
    const opener = document.activeElement;
    const previousOverflow = document.body.style.overflow;
    const previousPadding = document.body.style.paddingRight;
    const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;

    document.body.style.overflow = 'hidden';
    if (scrollbarWidth > 0) document.body.style.paddingRight = `${scrollbarWidth}px`;
    dialog.showModal();

    return () => {
      dialog.close();
      document.body.style.overflow = previousOverflow;
      document.body.style.paddingRight = previousPadding;
      if (opener instanceof HTMLElement && opener.isConnected) opener.focus({ preventScroll: true });
    };
  }, []);

  useEffect(() => {
    if (!selectedRoomNumber) return;
    const stillAvailable = inventory.some(item => item.id === selectedRoomNumber && item.status === 'Kosong');
    if (!stillAvailable) setSelectedRoomNumber('');
  }, [inventory, selectedRoomNumber]);

  const galleryKey = photos.map(photo => photo?.src).join(',');
  useEffect(() => {
    setPhotoIndex(0);
    setLightboxOpen(false);
  }, [selectedRoomNumber, galleryKey]);

  function changePhoto(offset) {
    if (photos.length < 2) return;
    setPhotoIndex((activeIndex + offset + photos.length) % photos.length);
  }

  function handleTouchStart(event) {
    touchStartX.current = event.touches[0]?.clientX ?? null;
  }

  function handleTouchEnd(event) {
    if (touchStartX.current === null) return;
    const endX = event.changedTouches[0]?.clientX ?? touchStartX.current;
    const delta = endX - touchStartX.current;
    touchStartX.current = null;
    if (Math.abs(delta) > 42) changePhoto(delta < 0 ? 1 : -1);
  }

  function toggleItem(item) {
    setRequestedItems(items => {
      if (items.includes(item)) return items.filter(value => value !== item);
      if (items.length >= maxRequestableFurniture) return items;
      return [...items, item];
    });
  }

  function toggleRoomNumber(roomItem) {
    if (roomItem.status !== 'Kosong') return;
    setSelectedRoomNumber(current => (current === roomItem.id ? '' : roomItem.id));
  }

  function handleBackdrop(event) {
    if (event.target !== event.currentTarget) return;
    if (lightboxOpen) {
      setLightboxOpen(false);
      return;
    }
    const bounds = event.currentTarget.getBoundingClientRect();
    if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) onClose();
  }

  function handleCancel(event) {
    event.preventDefault();
    if (lightboxOpen) {
      setLightboxOpen(false);
      return;
    }
    onClose();
  }

  function trapFocus(event) {
    if (event.key === 'Escape' && lightboxOpen) {
      event.preventDefault();
      setLightboxOpen(false);
      return;
    }
    if (lightboxOpen && (event.key === 'ArrowLeft' || event.key === 'ArrowRight')) {
      event.preventDefault();
      changePhoto(event.key === 'ArrowLeft' ? -1 : 1);
      return;
    }
    if (event.key !== 'Tab') return;
    const controls = [...dialogRef.current.querySelectorAll('button, input, textarea, a[href], [tabindex="0"]')]
      .filter(control => !control.disabled && control.getClientRects().length > 0);
    const first = controls[0];
    const last = controls[controls.length - 1];
    if (event.shiftKey && (document.activeElement === first || !dialogRef.current.contains(document.activeElement))) {
      event.preventDefault();
      last?.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first?.focus();
    }
  }

  const ctaLabel = selectedRoomNumber
    ? `Tanyakan Kamar ${selectedRoomNumber} via WhatsApp`
    : 'Tanyakan via WhatsApp';

  return (
    <dialog
      ref={dialogRef}
      className="room-dialog"
      aria-labelledby="room-dialog-title"
      onCancel={handleCancel}
      onClick={handleBackdrop}
      onKeyDown={trapFocus}
    >
      <div className="room-dialog-header">
        <div className="room-dialog-heading">
          <h2 id="room-dialog-title">{room.name} <span>{room.type}</span></h2>
          <div className="dialog-header-meta">
            <strong className="dialog-header-price">{room.price}</strong>
            {inventory.length > 0 && (
              <span className={`dialog-avail-pill${availableRooms.length === 0 ? ' is-full' : ''}`}>
                <i aria-hidden="true"/>
                {availableRooms.length > 0 ? `${availableRooms.length} kamar kosong` : 'Semua terisi'}
              </span>
            )}
          </div>
        </div>
        <button type="button" className="dialog-close" aria-label="Tutup detail kamar" onClick={onClose} autoFocus>
          <CloseIcon size={20} strokeWidth={2.2} aria-hidden="true"/>
        </button>
      </div>

      <div className="room-dialog-layout">
        <div
          className="room-gallery"
          role="region"
          aria-label={selectedRoom ? `Galeri kamar ${selectedRoom.id}` : 'Galeri foto kamar'}
          aria-roledescription="carousel"
          onKeyDown={event => {
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
              event.preventDefault();
              changePhoto(event.key === 'ArrowLeft' ? -1 : 1);
            }
          }}
        >
          <div
            className="gallery-stage"
            role="group"
            aria-roledescription="slide"
            aria-label={photos.length ? `Foto ${activeIndex + 1} dari ${photos.length}` : 'Belum ada foto'}
            onTouchStart={handleTouchStart}
            onTouchEnd={handleTouchEnd}
          >
            {activePhoto ? (
              <button
                type="button"
                className="gallery-zoom-trigger"
                onClick={() => setLightboxOpen(true)}
                aria-label={`Perbesar foto ${activeIndex + 1} dari ${photos.length}`}
              >
                <img
                  src={activePhoto.src}
                  alt={activePhoto.alt || `Foto asli ${room.name} ${room.type}, ${activeIndex + 1}`}
                  className="gallery-photo"
                  width="900"
                  height="1200"
                  decoding="async"
                  onError={() => setFailedPhotos(failed => [...failed, activePhoto.src])}
                />
              </button>
            ) : (
              <div className="gallery-placeholder">
                <Home size={84}/>
                {photos.length > 0 && <strong>Foto {String(activeIndex + 1).padStart(2, '0')}</strong>}
                <span>Foto asli kamar belum ditambahkan.</span>
              </div>
            )}

            <div className="gallery-overlay-bar">
              {photos.length > 1 && <div className="gallery-overlay-arrows">
                <button type="button" className="gallery-pill-btn" onClick={() => changePhoto(-1)} aria-label="Foto sebelumnya">
                  <ChevronLeft size={19} strokeWidth={2.3} aria-hidden="true"/>
                </button>
                <span className="gallery-counter-pill" aria-live="polite" aria-atomic="true">
                  {String(activeIndex + 1).padStart(2, '0')} / {photoCount}
                </span>
                <button type="button" className="gallery-pill-btn" onClick={() => changePhoto(1)} aria-label="Foto berikutnya">
                  <ChevronRight size={19} strokeWidth={2.3} aria-hidden="true"/>
                </button>
              </div>}
              {activePhoto && (
                <button
                  type="button"
                  className="gallery-expand-btn"
                  onClick={() => setLightboxOpen(true)}
                  aria-label="Lihat foto ukuran penuh"
                >
                  <Maximize2 size={14} strokeWidth={2.2} aria-hidden="true"/>
                  <span>Perbesar</span>
                </button>
              )}
            </div>
          </div>

          <div className="gallery-thumbnails" aria-label="Pilih foto kamar">
            {photos.map((photo, index) => (
              <button
                type="button"
                key={index}
                onClick={() => setPhotoIndex(index)}
                aria-label={`Lihat foto ${index + 1}`}
                aria-pressed={activeIndex === index}
              >
                {photo && !failedPhotos.includes(photo.src) ? (
                  <img
                    className="gallery-thumb-photo"
                    src={photo.src}
                    alt=""
                    width="900"
                    height="1200"
                    loading="lazy"
                    decoding="async"
                    onError={() => setFailedPhotos(failed => [...failed, photo.src])}
                  />
                ) : (
                  <>
                    <Home size={24}/>
                    <span>{String(index + 1).padStart(2, '0')}</span>
                  </>
                )}
              </button>
            ))}
          </div>
        </div>

        <div className="room-dialog-info">
          {description && <p className="dialog-description">{description}</p>}

          {inventory.length > 0 && (
            <section className="dialog-section" aria-labelledby="dialog-room-picker-title">
              <div className="dialog-section-head">
                <h3 id="dialog-room-picker-title">Pilih nomor kamar</h3>
                <span className={`dialog-section-badge${selectedRoomNumber ? ' is-selected' : ''}`}>
                  {selectedRoomNumber
                    ? `Kamar ${selectedRoomNumber} dipilih`
                    : availableRooms.length > 0
                      ? `${availableRooms.length} kosong`
                      : 'Semua terisi'}
                </span>
              </div>
              <p className="dialog-section-hint">
                {availableRooms.length > 0
                  ? selectedRoomNumber
                    ? 'Nomor kamar sudah dipilih. Ketuk lagi jika ingin membatalkan.'
                    : 'Hanya kamar berstatus kosong yang bisa dipilih.'
                  : 'Semua kamar sedang terisi. Kamu tetap bisa bertanya untuk daftar tunggu.'}
              </p>
              <div className="dialog-room-grid" role="group" aria-label="Daftar nomor kamar RumahIjo">
                {inventory.map(item => {
                  const isAvailable = item.status === 'Kosong';
                  const isSelected = selectedRoomNumber === item.id;
                  return (
                    <button
                      key={item.id}
                      type="button"
                      disabled={!isAvailable}
                      aria-pressed={isSelected}
                      aria-label={isAvailable ? `Pilih Kamar ${item.id} (Kosong)` : `Kamar ${item.id} sudah terisi`}
                      className={`dialog-room-chip${isAvailable ? ' is-available' : ' is-occupied'}${isSelected ? ' is-selected' : ''}`}
                      onClick={() => toggleRoomNumber(item)}
                    >
                      <span className="dialog-room-num">
                        {item.id}
                        {isSelected && <Check size={13} strokeWidth={3} aria-hidden="true"/>}
                      </span>
                      <small>{isSelected ? 'Dipilih' : item.status}</small>
                    </button>
                  );
                })}
              </div>
            </section>
          )}

          {room.features.length > 0 && (
            <section className="dialog-section">
              <div className="dialog-section-head">
                <h3>Sudah termasuk di kamar</h3>
              </div>
              <div className="dialog-included-list">
                {room.features.map(item => (
                  <span key={item} className="dialog-included-chip">
                    <Check size={13} strokeWidth={2.6} aria-hidden="true"/>
                    {item}
                  </span>
                ))}
              </div>
            </section>
          )}

          {isCustomRoom && (
            <fieldset className="dialog-section furniture-requests" aria-describedby="furniture-limit-hint">
              <div className="dialog-section-head">
                <legend>Pilih isi kamar</legend>
                <span className={`furniture-limit-count${isLimitReached ? ' is-max' : ''}`} aria-live="polite">
                  {requestedItems.length} / {maxRequestableFurniture} dipilih{isLimitReached ? ' · Maksimal' : ''}
                </span>
              </div>
              <p id="furniture-limit-hint" className="dialog-section-hint">
                Maksimal {maxRequestableFurniture} pilihan (boleh pilih 1 saja atau kosong sesuai kebutuhan).
              </p>
              <div className="furniture-options">
                {requestableFurniture.map(item => {
                  const checked = requestedItems.includes(item);
                  const disabled = !checked && isLimitReached;
                  return (
                    <label
                      key={item}
                      className={`furniture-choice${checked ? ' is-checked' : ''}${disabled ? ' is-disabled' : ''}`}
                      aria-disabled={disabled || undefined}
                    >
                      <input
                        type="checkbox"
                        checked={checked}
                        disabled={disabled}
                        onChange={() => toggleItem(item)}
                      />
                      <span className="furniture-check-box" aria-hidden="true">
                        {checked && <Check size={12} strokeWidth={3}/>}
                      </span>
                      <span className="furniture-choice-label">{item}</span>
                    </label>
                  );
                })}
              </div>
              <label className="request-note">
                Catatan tambahan <span>(opsional)</span>
                <textarea
                  rows="2"
                  maxLength={500}
                  value={requestNote}
                  onChange={event => setRequestNote(event.target.value)}
                  placeholder="Contoh: butuh meja belajar kecil atau jadwal survei kamar"
                />
              </label>
            </fieldset>
          )}

          <div className="dialog-utilities-strip" aria-label="Ketentuan listrik dan air">
            <div>
              <strong>Listrik</strong>
              <span>Token pribadi, dibayar terpisah dari sewa.</span>
            </div>
            <div>
              <strong>Air PDAM</strong>
              <span>Konfirmasi biaya & ketentuan ke pengelola.</span>
            </div>
          </div>

          <div className="dialog-cta-block">
            <button
              type="button"
              className="primary dialog-contact"
              onClick={() => onContact(buildRoomInquiry(room, requestedItems, requestNote, selectedRoomNumber))}
            >
              <span>{ctaLabel}</span>
              <ArrowUpRight size={19}/>
            </button>
            <p className="dialog-contact-note">Pilihanmu otomatis masuk ke pesan pada formulir kontak.</p>
          </div>
        </div>
      </div>

      {lightboxOpen && activePhoto && (
        <div
          className="room-lightbox"
          role="dialog"
          aria-modal="true"
          aria-label={`Tampilan penuh foto ${activeIndex + 1} dari ${photos.length}`}
          onClick={event => {
            if (event.target === event.currentTarget) setLightboxOpen(false);
          }}
          onTouchStart={handleTouchStart}
          onTouchEnd={handleTouchEnd}
        >
          <div className="room-lightbox-top">
            <span className="room-lightbox-count">
              {room.name} {room.type} · Foto {String(activeIndex + 1).padStart(2, '0')} / {photoCount}
            </span>
            <button
              type="button"
              className="room-lightbox-close"
              onClick={() => setLightboxOpen(false)}
              aria-label="Tutup tampilan penuh foto"
            >
              <CloseIcon size={20} strokeWidth={2.2} aria-hidden="true"/>
              <span>Tutup</span>
            </button>
          </div>
          <div className="room-lightbox-stage">
            <button type="button" className="room-lightbox-nav" disabled={photos.length < 2} onClick={() => changePhoto(-1)} aria-label="Foto sebelumnya">
              <ChevronLeft size={24} strokeWidth={2.2} aria-hidden="true"/>
            </button>
            <img
              src={activePhoto.src}
              alt={activePhoto.alt || `Foto asli ${room.name} ${room.type}, ${activeIndex + 1}`}
              className="room-lightbox-img"
            />
            <button type="button" className="room-lightbox-nav" disabled={photos.length < 2} onClick={() => changePhoto(1)} aria-label="Foto berikutnya">
              <ChevronRight size={24} strokeWidth={2.2} aria-hidden="true"/>
            </button>
          </div>
        </div>
      )}
    </dialog>
  );
}
