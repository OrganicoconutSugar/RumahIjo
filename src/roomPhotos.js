import roomEntrance from './assets/rooms/kamar-01.jpg';
import roomCorner from './assets/rooms/kamar-02.jpg';
import roomCounter from './assets/rooms/kamar-03.jpg';
import roomBathroom from './assets/rooms/kamar-04.jpg';

export const roomPhotos = [
  { id: 'entrance', src: roomEntrance, alt: 'Pintu masuk dan bagian dalam kamar RumahIjo', position: '50% 58%' },
  { id: 'corner', src: roomCorner, alt: 'Sudut kamar kosong dan lantai keramik RumahIjo', position: '50% 65%' },
  { id: 'counter', src: roomCounter, alt: 'Area meja keramik dan ventilasi di dalam kamar RumahIjo', position: '50% 60%' },
  { id: 'bathroom', src: roomBathroom, alt: 'Kamar mandi RumahIjo dengan kloset jongkok', position: '50% 70%' },
];

export const roomUpdateChannel = 'rumahijo-room-updates';
