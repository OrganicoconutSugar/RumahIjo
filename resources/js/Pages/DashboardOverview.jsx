import React from 'react';
import {Link} from '@inertiajs/react';
import house from '../../../src/assets/house-soft-3d.png';
import './dashboard.css';

export function DashboardHeading({title}) {
    const today = new Date().toLocaleDateString('id-ID', {
        weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Jakarta',
    });

    return <div className="home-heading">
        <h1>{title}</h1>
        <p>{today}</p>
    </div>;
}

export function RoomOverview({title, description, href, action, children}) {
    return <section className="home-rooms">
        <div className="home-property">
            <img src={house} alt="" width="512" height="341"/>
            <div>
                <h2>{title}</h2>
                {description}
                <Link className="home-link" href={href}>{action}</Link>
            </div>
        </div>
        {children}
    </section>;
}
