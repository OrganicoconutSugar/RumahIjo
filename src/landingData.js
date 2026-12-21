const roomCategories = {
  Kosongan: { name: 'Kosongan', features: [], description: 'Ruang kosong yang siap kamu tata sesuai kebutuhan.' },
  Isian: { name: 'Isian', features: [], description: 'Isi kamar bisa disesuaikan dengan permintaanmu (maksimal 2 barang).' },
  Full: { name: 'Full', features: ['Kasur', 'Kipas', 'Gantungan', 'Lemari'], description: 'Perlengkapan utama sudah tersedia agar kamu bisa langsung menempati kamar.' },
  Standar: { name: 'Kosongan', features: [], description: 'Ruang kosong yang siap kamu tata sesuai kebutuhan.' },
  Deluxe: { name: 'Isian', features: [], description: 'Isi kamar bisa disesuaikan dengan permintaanmu (maksimal 2 barang).' },
  Premium: { name: 'Full', features: ['Kasur', 'Kipas', 'Gantungan', 'Lemari'], description: 'Perlengkapan utama sudah tersedia agar kamu bisa langsung menempati kamar.' },
};

export function formatMonthlyPrice(amount) {
  return `Rp${Number(amount).toLocaleString('id-ID')} / bulan`;
}

export function getLandingRooms(roomTypes, defaultPhotos = []) {
  return roomTypes.map((room, index) => {
    const category = roomCategories[room.name]
      ?? Object.values(roomCategories).find(item => item.name === room.name);

    return {
      id: String(index + 1).padStart(2, '0'),
      type: category?.name ?? room.name,
      name: 'KamarIjoku',
      price: formatMonthlyPrice(room.price_monthly),
      features: category?.features ?? [],
      description: category?.description ?? '',
      photos: (Array.isArray(room.photos) && room.photos.length ? room.photos : defaultPhotos).slice(0, 4).map(photo => {
        if (typeof photo === 'string') return { src: photo, alt: '' };
        return photo?.src ? photo : null;
      }),
    };
  });
}

export const requestableFurniture = ['Kasur', 'Kipas', 'Gantungan', 'Lemari'];
export const maxRequestableFurniture = 2;

export function buildRoomInquiry(room, requestedItems = [], note = '', selectedRoomNumber = '') {
  const roomNumber = String(selectedRoomNumber ?? '').trim();
  const roomSuffix = roomNumber ? ` (Kamar ${roomNumber})` : '';
  const intro = `Halo RumahIjo, saya ingin bertanya tentang ${room.name} ${room.type}${roomSuffix}.`;
  if (room.type !== 'Isian') return intro;
  const items = requestableFurniture
    .filter(item => requestedItems.includes(item))
    .slice(0, maxRequestableFurniture);
  const details = [items.length ? `Permintaan barang: ${items.join(', ')}.` : '', note.trim() ? `Permintaan lainnya: ${note.trim()}` : ''];
  return [intro, ...details].filter(Boolean).join('\n');
}

export function resolveRoomPhotos(photos, defaults) {
  if (photos == null) return defaults;
  return photos.map(photo => photo.src ? photo : defaults.find(item => item.id === photo.id)).filter(Boolean);
}

export function getLandingAvailability(availability = [], defaults = []) {
  return availability.map(room => ({
    id: String(room.number),
    ...(room.photos != null && { photos: resolveRoomPhotos(room.photos, defaults) }),
    status: room.status === 'available' ? 'Kosong' : 'Terisi',
  }));
}

export function describeAvailableRooms(inventory = []) {
  const numbers = inventory.filter(room => room.status === 'Kosong').map(room => room.id);
  if (!numbers.length) return 'Saat ini semua kamar sudah terisi.';
  const list = numbers.length === 1 ? numbers[0] : `${numbers.slice(0, -1).join(', ')} dan ${numbers.at(-1)}`;

  return `Saat ini kamar ${list} tersedia. Kamar lainnya sudah terisi.`;
}
