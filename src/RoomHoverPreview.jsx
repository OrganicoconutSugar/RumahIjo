import React, { useEffect, useLayoutEffect, useState } from 'react';

export default function RoomHoverPreview({ room, photos, previewRef, positionRef }) {
  const [photoIndex, setPhotoIndex] = useState(0);

  useLayoutEffect(() => {
    if (!room || !previewRef.current || !positionRef.current) return;
    const { x, y } = positionRef.current;
    previewRef.current.style.transform = `translate3d(${x}px, ${y}px, 0)`;
  }, [room?.id, previewRef, positionRef]);

  useEffect(() => {
    if (!room) return;
    setPhotoIndex(0);
    if (photos.length < 2) return;
    const timer = window.setInterval(() => {
      setPhotoIndex(index => (index + 1) % photos.length);
    }, 1800);
    return () => window.clearInterval(timer);
  }, [room?.id, photos.length]);

  if (!room || !photos.length) return null;

  const activeIndex = photoIndex % photos.length;
  const isAvailable = room.status === 'Kosong';

  return (
    <div ref={previewRef} className="room-hover-preview" aria-hidden="true">
      <div className="room-hover-stage">
        {photos.map((photo, index) => (
          <img
            key={photo.src}
            className={`room-hover-slide ${index === activeIndex ? 'is-active' : ''}`}
            src={photo.src}
            alt=""
            style={{ objectPosition: photo.position }}
            decoding="async"
          />
        ))}
        <div className="room-hover-overlay">
          <div className="room-hover-dots">
            {photos.map((photo, index) => (
              <span key={photo.src} className={index === activeIndex ? 'is-active' : ''} />
            ))}
          </div>
          <span className="room-hover-count">
            {String(activeIndex + 1).padStart(2, '0')} / {String(photos.length).padStart(2, '0')}
          </span>
        </div>
      </div>
      <div className="room-hover-meta">
        <div>
          <strong>Kamar {room.id}</strong>
          <small>{isAvailable ? 'Klik untuk tanyakan kamar' : 'Saat ini sudah ditempati'}</small>
        </div>
        <span className={`room-hover-badge ${isAvailable ? 'is-empty' : 'is-taken'}`}>
          <i className={`status-dot ${isAvailable ? 'empty' : 'occupied'}`} />
          {room.status}
        </span>
      </div>
    </div>
  );
}
