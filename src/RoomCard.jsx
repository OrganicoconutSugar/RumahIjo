import React, { useEffect, useRef, useState } from 'react';
import { ArrowUpRight } from './Icons3D';
import RoomArtwork from './RoomArtwork';

export default function RoomCard({ room, suspended, onOpen, onContact }) {
  const cardRef = useRef(null);
  const swipeRef = useRef(null);
  const swipedAtRef = useRef(0);
  const [photoIndex, setPhotoIndex] = useState(0);
  const [failedPhotos, setFailedPhotos] = useState([]);
  const [inView, setInView] = useState(false);
  const [pageHidden, setPageHidden] = useState(false);
  const [reducedMotion, setReducedMotion] = useState(true);
  const [hovered, setHovered] = useState(false);
  const [focused, setFocused] = useState(false);
  const [paused, setPaused] = useState(false);
  const photos = room.photos.filter(photo => photo?.src && !failedPhotos.includes(photo.src));
  const activeIndex = photoIndex % (photos.length || 1);

  function handleSwipeStart(event) {
    if (photos.length < 2 || event.pointerType === 'mouse' || event.isPrimary === false) return;
    swipeRef.current = { id: event.pointerId, x: event.clientX, y: event.clientY };
  }

  function handleSwipeEnd(event) {
    const start = swipeRef.current;
    if (!start || start.id !== event.pointerId) return;
    swipeRef.current = null;
    const dx = event.clientX - start.x;
    const dy = event.clientY - start.y;
    if (Math.abs(dx) >= 36 && Math.abs(dx) > Math.abs(dy) * 1.25) {
      swipedAtRef.current = Date.now();
      setPhotoIndex(index => (index + (dx < 0 ? 1 : -1) + photos.length) % photos.length);
    }
  }

  function handleSwipeCancel() {
    swipeRef.current = null;
  }

  useEffect(() => {
    const observer = new IntersectionObserver(([entry]) => setInView(entry.isIntersecting), { threshold: 0.2 });
    const media = window.matchMedia('(prefers-reduced-motion: reduce)');
    const updateMotion = () => setReducedMotion(media.matches);
    const updateVisibility = () => setPageHidden(document.hidden);
    observer.observe(cardRef.current);
    updateMotion();
    updateVisibility();
    media.addEventListener('change', updateMotion);
    document.addEventListener('visibilitychange', updateVisibility);
    return () => {
      observer.disconnect();
      media.removeEventListener('change', updateMotion);
      document.removeEventListener('visibilitychange', updateVisibility);
    };
  }, []);

  useEffect(() => {
    if (photos.length < 2 || !inView || pageHidden || reducedMotion || suspended || paused || hovered || focused) return;
    const timer = window.setInterval(() => setPhotoIndex(index => (index + 1) % photos.length), 5000);
    return () => window.clearInterval(timer);
  }, [photos.length, inView, pageHidden, reducedMotion, suspended, paused, hovered, focused]);

  return (
    <article ref={cardRef} className="property-card room-property-card" onMouseEnter={() => setHovered(true)} onMouseLeave={() => setHovered(false)} onFocusCapture={() => setFocused(true)} onBlurCapture={event => {
      if (!event.currentTarget.contains(event.relatedTarget)) setFocused(false);
    }}>
      <button type="button" className="property-open" aria-label={`Lihat detail KamarIjoku ${room.type}`} aria-haspopup="dialog" onClick={() => {
        if (Date.now() - swipedAtRef.current < 350) return;
        onOpen(room);
      }} onPointerDown={handleSwipeStart} onPointerUp={handleSwipeEnd} onPointerCancel={handleSwipeCancel}/>
      <div className={`property-image image-${room.id} room-card-gallery`} role="region" aria-label={`Foto kamar ${room.type}`} aria-roledescription="carousel">
        {photos.length ? photos.map((photo, index) => (
          <div key={photo.src} className={`room-card-slide ${activeIndex === index ? 'is-active' : ''}`} role="group" aria-roledescription="slide" aria-label={`Foto ${index + 1} dari ${photos.length}`} aria-hidden={activeIndex !== index}>
            <img src={photo.src} alt={photo.alt || `Sudut kamar RumahIjo ${index + 1}`} style={{ objectPosition: photo.position }} loading="lazy" decoding="async" width="900" height="1200" onError={() => setFailedPhotos(failed => [...failed, photo.src])}/>
          </div>
        )) : <RoomArtwork type={room.type}/>}
        <span className="card-type">{room.type}</span>
        {photos.length > 1 && <div className="room-card-gallery-controls">
          <div className="room-card-dots" aria-label="Pilih foto">
            {photos.map((photo, index) => <button type="button" key={photo.src} aria-label={`Tampilkan foto ${index + 1} kamar ${room.type}`} aria-pressed={activeIndex === index} onClick={() => setPhotoIndex(index)}><span/></button>)}
          </div>
          <span className="room-card-photo-count" aria-live="off">{String(activeIndex + 1).padStart(2, '0')} / {String(photos.length).padStart(2, '0')}</span>
          {!reducedMotion && <button type="button" className="room-card-pause" aria-label={`${paused ? 'Putar' : 'Jeda'} slideshow kamar ${room.type}`} aria-pressed={paused} onClick={() => setPaused(value => !value)}>{paused ? 'Putar' : 'Jeda'}</button>}
        </div>}
      </div>
      <div className="property-info">
        <div className="property-title"><div><span>GAMBAR KAMAR</span><h3>{room.name}</h3></div><button type="button" onClick={() => onContact(room.type)} aria-label={`Tanyakan ${room.name} ${room.type}`}><ArrowUpRight size={20}/></button></div>
        <div className="room-details">{room.description && <p className="room-description">{room.description}</p>}{room.features.length > 0 && <div className="feature-list">{room.features.map(feature => <span key={feature}>{feature}</span>)}</div>}</div>
        <div className="price"><span>Harga sewa</span><strong>{room.price}</strong></div>
      </div>
    </article>
  );
}
