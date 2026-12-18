import React from 'react';
import {Link, router} from '@inertiajs/react';

export default function NotificationMenu({portal, readEndpointPrefix = '/penyewa/notifikasi'}) {
    return <details className="notification-menu">
        <summary aria-label={`Notifikasi, ${portal?.unread_notifications || 0} belum dibaca`}>
            Notifikasi <span className="notification-count">{portal?.unread_notifications || 0}</span>
        </summary>
        <div className="notification-list">
            <strong>Notifikasi</strong>
            {!portal?.notifications?.length && <p>Belum ada notifikasi baru.</p>}
            {portal?.notifications?.map(n => (
                <article key={n.id} className={n.read_at ? '' : 'unread'}>
                    <Link href={n.data.url}>
                        <strong>{n.data.title}</strong>
                        <p>{n.data.body}</p>
                    </Link>
                    {!n.read_at && (
                        <button
                            type="button"
                            onClick={() => router.patch(`${readEndpointPrefix}/${n.id}`, {}, {preserveScroll: true})}
                        >
                            Tandai dibaca
                        </button>
                    )}
                </article>
            ))}
        </div>
    </details>;
}
