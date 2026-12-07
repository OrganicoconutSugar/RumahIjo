import React, { useId } from 'react';

const furnitureItems = [
  { id: 'fan', name: 'Kipas', photo: null, description: 'Membantu sirkulasi udara agar kamar terasa lebih nyaman. Kipas sudah termasuk dalam pilihan kamar Full.' },
  { id: 'water', name: 'Air PDAM', photo: '/icons/3d/utility-water-3d.png', description: 'Air PDAM tersedia untuk kebutuhan harian penghuni dan dicatat terpisah sesuai pemakaian.' },
  { id: 'token', name: 'Sekring Token', photo: null, description: 'Listrik menggunakan token pribadi. Pengisian token dibayar sendiri, terpisah dari biaya sewa kamar.' },
];

function FurnitureIllustration({ type }) {
  const id = useId();
  return <svg className="furniture-illustration" viewBox="0 0 180 160" aria-hidden="true">
    <defs>
      <linearGradient id={`${id}-sage`} x1="0" y1="0" x2="1" y2="1"><stop stopColor="#b9caaa"/><stop offset=".5" stopColor="#849d77"/><stop offset="1" stopColor="#4c6b49"/></linearGradient>
      <linearGradient id={`${id}-cream`} x1="0" y1="0" x2="1" y2="1"><stop stopColor="#fffcec"/><stop offset=".55" stopColor="#e9e5cf"/><stop offset="1" stopColor="#c4c9af"/></linearGradient>
    </defs>
    {type === 'fan' ? <g transform="rotate(-8 90 80)">
      <ellipse cx="92" cy="143" rx="40" ry="9" fill="#536d4d"/><ellipse cx="89" cy="138" rx="40" ry="10" fill={`url(#${id}-sage)`}/>
      <rect x="84" y="82" width="15" height="58" rx="7" fill="#56724f"/><rect x="81" y="80" width="12" height="55" rx="6" fill={`url(#${id}-sage)`}/>
      <circle cx="94" cy="60" r="48" fill="#55724f"/><circle cx="89" cy="55" r="48" fill={`url(#${id}-cream)`}/><circle cx="89" cy="55" r="40" fill="#cfdbc7"/>
      {[0,120,240].map(angle => <path key={angle} transform={`rotate(${angle} 89 55)`} d="M89 54C66 51 53 35 62 23C74 12 91 27 94 44Z" fill={`url(#${id}-sage)`}/>)}
      <circle cx="89" cy="55" r="11" fill={`url(#${id}-cream)`}/><circle cx="89" cy="55" r="5" fill="#74936a"/>
    </g> : <g transform="rotate(-7 90 80)">
      <rect x="47" y="20" width="94" height="128" rx="19" fill="#809274"/><rect x="39" y="13" width="94" height="128" rx="19" fill={`url(#${id}-cream)`}/>
      <rect x="53" y="31" width="67" height="38" rx="7" fill="#4d6548"/><rect x="57" y="35" width="59" height="29" rx="5" fill={`url(#${id}-sage)`}/>
      <text x="87" y="55" textAnchor="middle" fill="#eff5e6" fontSize="14" fontFamily="sans-serif">kWh</text>
      {[0,1,2].map(row => [0,1,2].map(column => <rect key={`${row}-${column}`} x={54+column*13} y={82+row*13} width="9" height="8" rx="3" fill="#a6b29a"/>))}
      <rect x="100" y="88" width="18" height="30" rx="5" fill="#536d4c"/><rect x="102" y="89" width="14" height="15" rx="4" fill="#d6ab70"/>
    </g>}
  </svg>;
}

export default function FurnitureCards() {
  return <div className="furniture-section" aria-labelledby="furniture-title">
    <div className="section-top furniture-heading"><div><span className="section-label">FASILITAS DAN UTILITAS</span><h2 id="furniture-title">Yang kamu dapatkan.</h2></div><p>Informasi penting tentang perlengkapan, air, dan listrik sebelum mulai tinggal.</p></div>
    <div className="property-grid furniture-grid">
      {furnitureItems.map(item => <article className="property-card furniture-card" key={item.id}>
        <div className={`property-image furniture-image furniture-image-${item.id}`}>
          {item.photo ? <img className="furniture-photo" src={item.photo} alt={`Ikon 3D ${item.name}`} width="256" height="256" loading="lazy" decoding="async"/> : <FurnitureIllustration type={item.id}/>}
        </div>
        <div className="property-info"><div className="property-title"><div><span>FURNITURE</span><h3>{item.name}</h3></div></div><p className="furniture-description">{item.description}</p></div>
      </article>)}
    </div>
  </div>;
}
