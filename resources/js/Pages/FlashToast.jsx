import React, {useEffect, useRef, useState} from 'react';
import {router, usePage} from '@inertiajs/react';
import {X} from 'lucide-react';

const DISPLAY_MS = 5000;
const EXIT_MS = 280;

export default function FlashToast({flash}) {
    const page = usePage();
    const [toasts, setToasts] = useState([]);
    const nextIdRef = useRef(1);
    const timersRef = useRef(new Map());
    const lastPageRef = useRef(null);

    function clearToastTimers(id) {
        const entry = timersRef.current.get(id);
        if (!entry) {
            return;
        }
        clearTimeout(entry.hideTimer);
        clearTimeout(entry.removeTimer);
        timersRef.current.delete(id);
    }

    function dismissToast(id) {
        const entry = timersRef.current.get(id);
        if (entry?.removeTimer) {
            return;
        }
        if (entry?.hideTimer) {
            clearTimeout(entry.hideTimer);
        }

        setToasts(current => current.map(item => (item.id === id ? {...item, closing: true} : item)));

        const removeTimer = setTimeout(() => {
            setToasts(current => current.filter(item => item.id !== id));
            timersRef.current.delete(id);
        }, EXIT_MS);

        timersRef.current.set(id, {hideTimer: null, removeTimer});
    }

    function enqueueFlash(nextFlash, sourcePage) {
        if (sourcePage && lastPageRef.current === sourcePage) {
            return;
        }
        if (sourcePage) {
            lastPageRef.current = sourcePage;
        }

        const incoming = [];
        if (nextFlash?.success) {
            incoming.push({kind: 'success', title: 'Berhasil', message: nextFlash.success});
        }
        if (nextFlash?.warning) {
            incoming.push({kind: 'warning', title: 'Perhatian', message: nextFlash.warning});
        }
        if (!incoming.length) {
            return;
        }

        const created = incoming.map(item => ({
            ...item,
            id: nextIdRef.current++,
            closing: false,
        }));

        setToasts(current => {
            const dropped = current.slice(0, Math.max(0, current.length - 2));
            dropped.forEach(item => clearToastTimers(item.id));
            return [...current.slice(-2), ...created];
        });

        created.forEach(item => {
            const hideTimer = setTimeout(() => {
                dismissToast(item.id);
            }, DISPLAY_MS);
            timersRef.current.set(item.id, {hideTimer, removeTimer: null});
        });
    }

    useEffect(() => {
        enqueueFlash(flash, page);
    }, []);

    useEffect(() => {
        const removeListener = router.on('success', event => {
            const nextPage = event?.detail?.page;
            enqueueFlash(nextPage?.props?.flash, nextPage);
        });

        return () => {
            removeListener();
            timersRef.current.forEach((_, id) => clearToastTimers(id));
        };
    }, []);

    if (!toasts.length) {
        return null;
    }

    return <div className="flash-toast-stack" aria-label="Notifikasi sistem">
        {toasts.map(toast => {
            const isWarning = toast.kind === 'warning';
            return <div
                key={toast.id}
                className={`flash-toast-card is-${toast.kind} ${toast.closing ? 'is-closing' : ''}`}
                role={isWarning ? 'alert' : 'status'}
                aria-live={isWarning ? 'assertive' : 'polite'}
            >
                <span className="flash-toast-icon" aria-hidden="true">
                    <img
                        className="flash-toast-logo"
                        src="/icons/3d/rumahijo-portal-logo.png"
                        alt=""
                        width="34"
                        height="34"
                        decoding="async"
                    />
                </span>
                <div className="flash-toast-body">
                    <strong>{toast.title}</strong>
                    <p>{toast.message}</p>
                </div>
                <button
                    type="button"
                    className="flash-toast-close"
                    onClick={() => dismissToast(toast.id)}
                    aria-label="Tutup notifikasi"
                >
                    <X size={15} aria-hidden="true"/>
                </button>
            </div>;
        })}
    </div>;
}
