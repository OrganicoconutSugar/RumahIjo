import React, { useEffect, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight, Maximize2, X } from 'lucide-react';
import { roomPhotos } from '../../../src/roomPhotos.js';

const angleLabels = ['Pintu & dalam', 'Sudut kamar', 'Meja & ventilasi', 'Kamar mandi'];

export default function TenantRoomGallery({ roomNumber, category, floor, photos = roomPhotos }) {
  const [activeIndex, setActiveIndex] = useState(0);
  const [failedSrcs, setFailedSrcs] = useState([]);
  const [lightboxOpen, setLightboxOpen] = useState(false);
  const dialogRef = useRef(null);
  const swipeRef = useRef(null);
  const swipedAtRef = useRef(0);

  const visiblePhotos = photos
    .map((photo, index) => ({
      ...photo,
      label: photo.label || angleLabels[index] || `Sudut ${index + 1}`,
      caption: photo.alt || `Tampilan Kamar ${roomNumber} sudut ${index + 1}`,
    }))
    .filter(photo => photo?.src && !failedSrcs.includes(photo.src));

  const safeIndex = visiblePhotos.length ? activeIndex % visiblePhotos.length : 0;
  const activePhoto = visiblePhotos[safeIndex] || null;

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!dialog) return;
    if (lightboxOpen && !dialog.open) {
      dialog.showModal();
    } else if (!lightboxOpen && dialog.open) {
      dialog.close();
    }
  }, [lightboxOpen]);

  if (!activePhoto) return null;

  function stepPhoto(delta) {
    setActiveIndex(current => (current + delta + visiblePhotos.length) % visiblePhotos.length);
  }

  function handleKeyDown(event) {
    if (event.key === 'ArrowLeft') {
      event.preventDefault();
      stepPhoto(-1);
    } else if (event.key === 'ArrowRight') {
      event.preventDefault();
      stepPhoto(1);
    }
  }

  function handleDialogBackdrop(event) {
    if (event.target === event.currentTarget) {
      setLightboxOpen(false);
    }
  }

  function handleSwipeStart(event) {
    if (visiblePhotos.length < 2 || event.pointerType === 'mouse' || event.isPrimary === false) return;
    swipeRef.current = { id: event.pointerId, x: event.clientX, y: event.clientY };
  }

  function handleSwipeEnd(event) {
    const start = swipeRef.current;
    if (!start || start.id !== event.pointerId) return;
    swipeRef.current = null;
    const dx = event.clientX - start.x;
    const dy = event.clientY - start.y;
    if (Math.abs(dx) >= 40 && Math.abs(dx) > Math.abs(dy) * 1.25) {
      swipedAtRef.current = Date.now();
      stepPhoto(dx < 0 ? 1 : -1);
    }
  }

  function handleSwipeCancel() {
    swipeRef.current = null;
  }

  return (
    <section
      className="panel tenant-room-gallery"
      aria-label={`Galeri foto Kamar ${roomNumber}`}
      onKeyDown={handleKeyDown}
    >
      <div className="panel-heading tenant-room-gallery-head">
        <div>
          <small>FOTO KAMAR {roomNumber}</small>
          <h2>Tampilan Kamar {roomNumber}</h2>
        </div>
        <div className="tenant-room-gallery-badges">
          <span className="tenant-room-gallery-meta">{category} · Lantai {floor}</span>
          <span className="tenant-room-gallery-count" aria-live="polite" aria-atomic="true">
            {String(safeIndex + 1).padStart(2, '0')} / {String(visiblePhotos.length).padStart(2, '0')}
          </span>
        </div>
      </div>

      <div className="tenant-room-gallery-layout">
        <div className="tenant-room-stage-wrap">
          <div className="tenant-room-stage" onPointerDown={handleSwipeStart} onPointerUp={handleSwipeEnd} onPointerCancel={handleSwipeCancel}>
            <button
              type="button"
              className="tenant-room-stage-trigger"
              onClick={() => {
                if (Date.now() - swipedAtRef.current < 350) return;
                setLightboxOpen(true);
              }}
              aria-label={`Perbesar foto Kamar ${roomNumber}: ${activePhoto.caption}`}
            >
              <img
                src={activePhoto.src}
                alt={`Kamar ${roomNumber} — ${activePhoto.caption}`}
                style={{ objectPosition: activePhoto.position || '50% 50%' }}
                width="900"
                height="1200"
                decoding="async"
                onError={() => setFailedSrcs(list => [...list, activePhoto.src])}
              />
            </button>
            <span className="tenant-room-stage-pill">Kamar {roomNumber}</span>
            <button
              type="button"
              className="tenant-room-zoom-btn"
              onClick={() => setLightboxOpen(true)}
              aria-label={`Lihat ukuran penuh foto Kamar ${roomNumber}`}
            >
              <Maximize2 size={15} aria-hidden="true" />
            </button>
          </div>

          <div className="tenant-room-stage-bar">
            <p className="tenant-room-caption">
              <strong>Kamar {roomNumber} · {activePhoto.label}</strong>
              <span>{activePhoto.caption}</span>
            </p>
            {visiblePhotos.length > 1 && (
              <div className="tenant-room-nav" role="group" aria-label="Navigasi foto kamar">
                <button
                  type="button"
                  onClick={() => stepPhoto(-1)}
                  aria-label="Foto kamar sebelumnya"
                >
                  <ChevronLeft size={16} aria-hidden="true" />
                </button>
                <button
                  type="button"
                  onClick={() => stepPhoto(1)}
                  aria-label="Foto kamar berikutnya"
                >
                  <ChevronRight size={16} aria-hidden="true" />
                </button>
              </div>
            )}
          </div>
        </div>

        <div className="tenant-room-thumbs" role="group" aria-label={`Pilih sudut foto Kamar ${roomNumber}`}>
          {visiblePhotos.map((photo, index) => {
            const isActive = index === safeIndex;
            return (
              <button
                key={photo.src}
                type="button"
                className={`tenant-room-thumb${isActive ? ' is-active' : ''}`}
                onClick={() => setActiveIndex(index)}
                aria-pressed={isActive}
                aria-label={`Tampilkan foto ${index + 1} Kamar ${roomNumber}: ${photo.label}`}
              >
                <span className="tenant-room-thumb-frame">
                  <img
                    src={photo.src}
                    alt=""
                    style={{ objectPosition: photo.position || '50% 50%' }}
                    width="900"
                    height="1200"
                    loading="lazy"
                    decoding="async"
                    onError={() => setFailedSrcs(list => [...list, photo.src])}
                  />
                </span>
                <span className="tenant-room-thumb-label">
                  <small>{String(index + 1).padStart(2, '0')}</small>
                  <strong>{photo.label}</strong>
                </span>
              </button>
            );
          })}
        </div>
      </div>

      <dialog
        ref={dialogRef}
        className="tenant-room-lightbox"
        aria-label={`Pratinjau penuh Kamar ${roomNumber}`}
        onCancel={event => {
          event.preventDefault();
          setLightboxOpen(false);
        }}
        onClick={handleDialogBackdrop}
      >
        <div className="tenant-room-lightbox-card">
          <div className="tenant-room-lightbox-head">
            <div>
              <small>KAMAR {roomNumber} · {String(safeIndex + 1).padStart(2, '0')} / {String(visiblePhotos.length).padStart(2, '0')}</small>
              <strong>{activePhoto.label}</strong>
            </div>
            <button
              type="button"
              className="tenant-room-lightbox-close"
              onClick={() => setLightboxOpen(false)}
              aria-label="Tutup pratinjau foto"
            >
              <X size={18} aria-hidden="true" />
            </button>
          </div>
          <div className="tenant-room-lightbox-body">
            <img
              src={activePhoto.src}
              alt={`Kamar ${roomNumber} — ${activePhoto.caption}`}
              width="900"
              height="1200"
              decoding="async"
            />
          </div>
          <div className="tenant-room-lightbox-foot">
            <span>{activePhoto.caption}</span>
            {visiblePhotos.length > 1 && (
              <div className="tenant-room-nav">
                <button type="button" onClick={() => stepPhoto(-1)} aria-label="Foto sebelumnya">
                  <ChevronLeft size={16} aria-hidden="true" />
                </button>
                <button type="button" onClick={() => stepPhoto(1)} aria-label="Foto berikutnya">
                  <ChevronRight size={16} aria-hidden="true" />
                </button>
              </div>
            )}
          </div>
        </div>
      </dialog>
    </section>
  );
}
