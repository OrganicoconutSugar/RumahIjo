import React from 'react';
import {createRoot} from 'react-dom/client';
import {createInertiaApp} from '@inertiajs/react';
import './typography.css';

const pages = {
    Landing: () => import('../../src/main.jsx'),
    Login: () => import('./Pages/Login.jsx'),
    Dashboard: () => import('./Pages/Dashboard.jsx'),
    Ticket: () => import('./Pages/Ticket.jsx'),
    PaymentDetail: () => import('./Pages/PaymentDetail.jsx'),
    BatchPayment: () => import('./Pages/BatchPayment.jsx'),
    Receipt: () => import('./Pages/Receipt.jsx'),
    'Owner/Dashboard': () => import('./Pages/Owner/Dashboard.jsx'),
    'Owner/Rooms': () => import('./Pages/Owner/Rooms.jsx'),
    'Owner/Tenants': () => import('./Pages/Owner/Tenants.jsx'),
    'Owner/TenantDetail': () => import('./Pages/Owner/TenantDetail.jsx'),
    'Owner/Billing': () => import('./Pages/Owner/Billing.jsx'),
    'Owner/Tickets': () => import('./Pages/Owner/Tickets.jsx'),
    'Owner/TicketDetail': () => import('./Pages/Owner/TicketDetail.jsx'),
    'Owner/Announcements': () => import('./Pages/Owner/Announcements.jsx'),
    'Owner/Audit': () => import('./Pages/Owner/Audit.jsx'),
    'Owner/Settings': () => import('./Pages/Owner/Settings.jsx'),
};

createInertiaApp({
    resolve: name => pages[name](),
    setup({el, App, props}) {
        createRoot(el).render(<App {...props}/>);
    },
});
