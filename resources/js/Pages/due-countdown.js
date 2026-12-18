import {jakartaToday} from './calendar-grid.js';

function toUtcDayMs(ymd) {
    const clean = String(ymd || '').slice(0, 10);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(clean)) {
        return null;
    }
    const [year, month, day] = clean.split('-').map(Number);

    return Date.UTC(year, month - 1, day);
}

export function daysUntilDue(dueDate, now = new Date()) {
    const dueMs = toUtcDayMs(dueDate);
    const todayMs = toUtcDayMs(jakartaToday(now));
    if (dueMs === null || todayMs === null) {
        return null;
    }

    return Math.round((dueMs - todayMs) / 86400000);
}

export function dueCountdown(dueDate, status, now = new Date()) {
    if (!dueDate || ['paid', 'pending', 'cancelled'].includes(status)) {
        return null;
    }

    const days = daysUntilDue(dueDate, now);
    if (days === null) {
        return null;
    }

    if (days > 1) {
        return {
            days,
            text: `Sisa ${days} hari lagi`,
            tone: days <= 3 ? 'soon' : 'calm',
            urgent: days <= 3,
        };
    }

    if (days === 1) {
        return {
            days,
            text: 'Besok jatuh tempo',
            tone: 'soon',
            urgent: true,
        };
    }

    if (days === 0) {
        return {
            days,
            text: 'Jatuh tempo hari ini',
            tone: 'urgent',
            urgent: true,
        };
    }

    const overdueDays = Math.abs(days);

    return {
        days,
        text: `Terlambat ${overdueDays} hari`,
        tone: 'overdue',
        urgent: true,
    };
}

export function normalizeIndonesiaPhone(phone) {
    const digits = String(phone || '').replace(/\D/g, '');
    if (digits.length < 9) {
        return null;
    }
    if (digits.startsWith('0')) {
        return '62' + digits.slice(1);
    }
    if (digits.startsWith('62')) {
        return digits;
    }
    if (digits.startsWith('8')) {
        return '62' + digits;
    }

    return digits;
}

export function buildOwnerWhatsAppReminderUrl(invoice, now = new Date()) {
    const phone = normalizeIndonesiaPhone(invoice?.tenant_phone);
    if (!phone) {
        return null;
    }

    const countdown = dueCountdown(invoice?.due_date, invoice?.status, now);
    const amount = 'Rp' + Number(invoice?.amount || 0).toLocaleString('id-ID');
    const due = invoice?.due_date
        ? new Date(String(invoice.due_date).slice(0, 10) + 'T12:00:00Z').toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
            timeZone: 'UTC',
        })
        : '';
    const roomPart = invoice?.room_number ? ` (Kamar ${invoice.room_number})` : '';

    let timingCopy = `jatuh tempo pada ${due}`;
    if (countdown) {
        if (countdown.days > 1) {
            timingCopy = `jatuh tempo ${countdown.days} hari lagi (${due})`;
        } else if (countdown.days === 1) {
            timingCopy = `jatuh tempo besok (${due})`;
        } else if (countdown.days === 0) {
            timingCopy = `jatuh tempo hari ini (${due})`;
        } else {
            timingCopy = `sudah melewati jatuh tempo ${Math.abs(countdown.days)} hari (${due})`;
        }
    }

    const text = `Halo ${invoice?.tenant_name || 'Kak'}, mengingatkan tagihan RumahIjo ${invoice?.number || ''}${roomPart} sebesar ${amount} ${timingCopy}. Pembayaran dapat dilakukan langsung melalui portal penyewa RumahIjo. Terima kasih.`;

    return `https://wa.me/${phone}?text=${encodeURIComponent(text)}`;
}
