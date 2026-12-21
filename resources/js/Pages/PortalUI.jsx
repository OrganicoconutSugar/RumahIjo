import React, {useEffect, useId, useRef} from 'react';
import {X} from 'lucide-react';

export function PanelTitle({icon, children}) {
    return <h2 className="panel-title">
        {icon && <span aria-hidden="true" className={'icon-3d icon-' + icon}/>}
        {children}
    </h2>;
}

export function PortalSummary({icon, title, children, action}) {
    return <section className="portal-summary">
        <span aria-hidden="true" className={'icon-3d icon-' + icon}/>
        <div>
            <h2>{title}</h2>
            {children}
        </div>
        {action}
    </section>;
}

export function StatusFilters({label, items, options, value, onChange}) {
    const counts = new Map();
    for (const item of items) {
        counts.set(item.status, (counts.get(item.status) || 0) + 1);
    }

    return <div className="owner-chips" role="group" aria-label={label}>
        {options.map(([key, title]) =>
            <button type="button" key={key} aria-pressed={key === value} onClick={() => onChange(key)}>
                {title}
                <span className="chip-count">{key === 'all' ? items.length : counts.get(key) || 0}</span>
            </button>
        )}
    </div>;
}

export function PortalDialog({title, children, onClose, wide = false}) {
    const ref = useRef(null);
    const id = useId();
    useEffect(() => {
        const dialog = ref.current;
        dialog.showModal();
        return () => dialog.close();
    }, []);

    return <dialog ref={ref} className={'portal-dialog' + (wide ? ' is-wide' : '')} aria-labelledby={id}
        onCancel={onClose} onClick={event => { if (event.target === event.currentTarget) onClose(); }}>
        <div className="dialog-body">
            <header>
                <h2 id={id}>{title}</h2>
                <button type="button" aria-label="Tutup" onClick={onClose}><X size={19}/></button>
            </header>
            {children}
        </div>
    </dialog>;
}

export function ThemeChoices({form}) {
    const name = useId();
    return <div className="theme-choices" role="group" aria-label="Tema tampilan">
        {[['system', 'Otomatis'], ['light', 'Terang'], ['dark', 'Gelap']].map(([value, label]) =>
            <label key={value}>
                <input type="radio" name={name} value={value} checked={form.data.theme === value}
                    onChange={() => form.setData('theme', value)}/>
                {label}
            </label>
        )}
    </div>;
}
