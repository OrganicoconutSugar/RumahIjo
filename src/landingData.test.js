import assert from 'node:assert/strict';
import test from 'node:test';
import { buildRoomInquiry, describeAvailableRooms, getLandingRooms, getLandingAvailability } from './landingData.js';

test('landing categories show the owner’s furniture choices and the monthly prices stored in the database', () => {
  const rooms = getLandingRooms([
    { name: 'Kosongan', price_monthly: 650000, facilities: '["Air PDAM", "Kasur"]' },
    { name: 'Isian', price_monthly: 700000, facilities: '["Air PDAM"]' },
    { name: 'Full', price_monthly: 750000, facilities: '["AC"]' },
  ]);

  assert.deepEqual(rooms.map(room => room.type), ['Kosongan', 'Isian', 'Full']);
  assert.deepEqual(rooms[0].features, []);
  assert.match(rooms[0].description, /tata/);
  assert.match(rooms[1].description, /permintaan/);
  assert.deepEqual(rooms[1].features, []);
  assert.deepEqual(rooms[2].features, ['Kasur', 'Kipas', 'Gantungan', 'Lemari']);
  assert.deepEqual(rooms.map(room => room.price), [
    'Rp650.000 / bulan',
    'Rp700.000 / bulan',
    'Rp750.000 / bulan',
  ]);
  assert.deepEqual(getLandingRooms([{ name: 'Premium', price_monthly: 750000 }])[0].features, rooms[2].features);
});

test('custom room inquiries preserve selected furniture up to max 2 items and notes without promising prices', () => {
  const room = { name: 'KamarIjoku', type: 'Isian' };
  const inquiry = buildRoomInquiry(room, ['Lemari', 'Kasur', 'unknown'], ' Meja belajar ');
  assert.equal(inquiry, 'Halo RumahIjo, saya ingin bertanya tentang KamarIjoku Isian.\nPermintaan barang: Kasur, Lemari.\nPermintaan lainnya: Meja belajar');
  assert.equal(buildRoomInquiry(room, ['Kasur']), 'Halo RumahIjo, saya ingin bertanya tentang KamarIjoku Isian.\nPermintaan barang: Kasur.');
  assert.equal(buildRoomInquiry(room, ['Kasur', 'Kipas', 'Gantungan', 'Lemari']), 'Halo RumahIjo, saya ingin bertanya tentang KamarIjoku Isian.\nPermintaan barang: Kasur, Kipas.');
  assert.equal(buildRoomInquiry(room), 'Halo RumahIjo, saya ingin bertanya tentang KamarIjoku Isian.');
  assert.equal(buildRoomInquiry({ ...room, type: 'Full' }, ['Kasur'], 'Meja'), 'Halo RumahIjo, saya ingin bertanya tentang KamarIjoku Full.');
  assert.equal(buildRoomInquiry(room, ['Kasur'], 'Meja belajar', '109'), 'Halo RumahIjo, saya ingin bertanya tentang KamarIjoku Isian (Kamar 109).\nPermintaan barang: Kasur.\nPermintaan lainnya: Meja belajar');
  assert.equal(buildRoomInquiry({ ...room, type: 'Kosongan' }, [], '', '108'), 'Halo RumahIjo, saya ingin bertanya tentang KamarIjoku Kosongan (Kamar 108).');
  assert.equal(buildRoomInquiry({ ...room, type: 'Full' }, [], '', '   '), 'Halo RumahIjo, saya ingin bertanya tentang KamarIjoku Full.');
});

test('the gallery keeps four ordered photo slots, including unavailable photos', () => {
  const [room] = getLandingRooms([{ name: 'Deluxe', price_monthly: 700000, photos: ['/one.jpg', null, { src: '/three.jpg', alt: 'Sudut asli kamar' }, '/four.jpg', '/five.jpg'] }]);
  assert.equal(room.photos.length, 4);
  assert.deepEqual(room.photos[0], { src: '/one.jpg', alt: '' });
  assert.equal(room.photos[1], null);
  assert.equal(room.photos[2].alt, 'Sudut asli kamar');
  assert.deepEqual(getLandingRooms([{ name: 'Standar', price_monthly: 650000 }])[0].photos, []);
});

test('room availability follows the status stored in the database', () => {
  const inventory = getLandingAvailability([
    { number: '104', status: 'occupied' },
    { number: 105, status: 'available' },
    { number: '108', status: 'maintenance' },
    { number: '109', status: 'available' },
  ]);

  assert.deepEqual(inventory, [
    { id: '104', status: 'Terisi' },
    { id: '105', status: 'Kosong' },
    { id: '108', status: 'Terisi' },
    { id: '109', status: 'Kosong' },
  ]);
  assert.deepEqual(getLandingAvailability([]), []);
  assert.equal(describeAvailableRooms(inventory), 'Saat ini kamar 105 dan 109 tersedia. Kamar lainnya sudah terisi.');
  assert.equal(describeAvailableRooms(inventory.slice(0, 2)), 'Saat ini kamar 105 tersedia. Kamar lainnya sudah terisi.');
  assert.equal(describeAvailableRooms([{ id: '101', status: 'Terisi' }]), 'Saat ini semua kamar sudah terisi.');
});

test('all room categories use the supplied shared photos while dedicated galleries take priority', () => {
  const sharedPhotos = ['/entrance.jpg', '/corner.jpg', '/counter.jpg', '/bathroom.jpg'];
  const rooms = getLandingRooms([
    { name: 'Standar', price_monthly: 650000 },
    { name: 'Deluxe', price_monthly: 700000, photos: [] },
    { name: 'Premium', price_monthly: 800000 },
    { name: 'Full', price_monthly: 800000, photos: [{ src: '/dedicated.jpg', alt: 'Kamar khusus' }] },
  ], sharedPhotos);

  for (const room of rooms.slice(0, 3)) {
    assert.deepEqual(room.photos.map(photo => photo.src), sharedPhotos);
  }
  assert.deepEqual(rooms[3].photos, [{ src: '/dedicated.jpg', alt: 'Kamar khusus' }]);
  assert.equal(sharedPhotos[0], '/entrance.jpg');
});

test('a numbered room can mix its uploads with the originals or have no preview', () => {
  const defaults = [{ id: 'entrance', src: '/entry.jpg' }, { id: 'corner', src: '/corner.jpg' }];
  const upload = { id: 'new.jpg', src: '/kamar/1/foto/new.jpg' };
  const inventory = getLandingAvailability([
    { number: '101', status: 'occupied', photos: [upload, { id: 'corner' }] },
    { number: '102', status: 'available', photos: [] },
    { number: '103', status: 'available' },
  ], defaults);

  assert.deepEqual(inventory[0].photos, [upload, defaults[1]]);
  assert.deepEqual(inventory[1].photos, []);
  assert.equal(inventory[2].photos, undefined);
  assert.equal(defaults.length, 2);
});
