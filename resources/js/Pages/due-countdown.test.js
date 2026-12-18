import assert from 'node:assert/strict';
import test from 'node:test';
import {buildOwnerWhatsAppReminderUrl, dueCountdown, normalizeIndonesiaPhone} from './due-countdown.js';

test('dueCountdown formats remaining days, due-today, and overdue states in Asia/Jakarta time', () => {
    const morningJakarta = new Date('2026-12-17T02:00:00Z'); // 09:00 WIB on 2026-12-17

    assert.deepEqual(dueCountdown('2026-12-24', 'unpaid', morningJakarta), {
        days: 7,
        text: 'Sisa 7 hari lagi',
        tone: 'calm',
        urgent: false,
    });

    assert.deepEqual(dueCountdown('2026-12-20', 'unpaid', morningJakarta), {
        days: 3,
        text: 'Sisa 3 hari lagi',
        tone: 'soon',
        urgent: true,
    });

    assert.deepEqual(dueCountdown('2026-12-18', 'unpaid', morningJakarta), {
        days: 1,
        text: 'Besok jatuh tempo',
        tone: 'soon',
        urgent: true,
    });

    assert.deepEqual(dueCountdown('2026-12-17', 'unpaid', morningJakarta), {
        days: 0,
        text: 'Jatuh tempo hari ini',
        tone: 'urgent',
        urgent: true,
    });

    assert.deepEqual(dueCountdown('2026-12-15', 'overdue', morningJakarta), {
        days: -2,
        text: 'Terlambat 2 hari',
        tone: 'overdue',
        urgent: true,
    });

    assert.equal(dueCountdown('2026-12-17', 'paid', morningJakarta), null);
    assert.equal(dueCountdown('2026-12-17', 'pending', morningJakarta), null);
    assert.equal(dueCountdown('2026-12-17', 'cancelled', morningJakarta), null);
});

test('dueCountdown follows Jakarta date right after midnight WIB rather than UTC', () => {
    const justAfterMidnightWib = new Date('2026-12-16T17:15:00Z'); // 00:15 WIB on 2026-12-17
    const result = dueCountdown('2026-12-17', 'unpaid', justAfterMidnightWib);
    assert.equal(result?.days, 0);
    assert.equal(result?.text, 'Jatuh tempo hari ini');
});

test('buildOwnerWhatsAppReminderUrl normalizes Indonesian phone and includes invoice timing', () => {
    assert.equal(normalizeIndonesiaPhone('0851-1747-3635'), '6285117473635');
    assert.equal(normalizeIndonesiaPhone('+62 812 3456 7890'), '6281234567890');
    assert.equal(normalizeIndonesiaPhone('123'), null);

    const url = buildOwnerWhatsAppReminderUrl({
        tenant_name: 'Wilda',
        tenant_phone: '0812-3456-7890',
        room_number: '101',
        number: 'RIJ-101-SEWA-2026-12',
        amount: 650000,
        due_date: '2026-12-18',
        status: 'unpaid',
    }, new Date('2026-12-17T02:00:00Z'));

    assert.ok(url?.startsWith('https://wa.me/6281234567890?text='));
    const decoded = decodeURIComponent(url.split('?text=')[1]);
    assert.match(decoded, /Wilda/);
    assert.match(decoded, /Kamar 101/);
    assert.match(decoded, /Rp650\.000/);
    assert.match(decoded, /jatuh tempo besok/);
});
