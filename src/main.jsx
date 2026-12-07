import React, { Suspense, lazy, useEffect, useRef, useState } from 'react';
import { usePoll } from '@inertiajs/react';
import { ArrowRight, ArrowUpRight, Home, Menu as MenuIcon, X, MoveHorizontal, MessageCircle, Leaf, Sparkle, Phone, MapPin, Mail } from './Icons3D';
import './style.css';
import './roomCards.css';
import './landing-redesign.css';
import brandLogo from './assets/rumahijo-brand-logo.png';
import { getLandingRooms, getLandingAvailability, describeAvailableRooms } from './landingData';
import RoomCard from './RoomCard';
import RoomHoverPreview from './RoomHoverPreview';
import FurnitureCards from './FurnitureCards';
import VisitorChat from './VisitorChat';
import { roomPhotos } from './roomPhotos';

const HouseViewer = lazy(() => import('./HouseViewer3D'));
const RoomDetailsDialog = lazy(() => import('./RoomDetailsDialog'));

function TypingHeading(){
 const full='Ruang yang pas untuk ceritamu.'; const split='Ruang yang pas'.length;
 const ref=useRef(null); const lastY=useRef(0); const [visible,setVisible]=useState(false); const [count,setCount]=useState(0); const [reduced,setReduced]=useState(false);
 useEffect(()=>{const media=window.matchMedia('(prefers-reduced-motion: reduce)');const update=()=>setReduced(media.matches);update();media.addEventListener('change',update);return()=>media.removeEventListener('change',update)},[]);
 useEffect(()=>{
  const el=ref.current;if(!el)return;
  lastY.current=window.scrollY;
  const showStatic=()=>{setVisible(false);setCount(full.length)};
  const observer=new IntersectionObserver(([entry])=>{
   const scrollingUp=window.scrollY<lastY.current;
   lastY.current=window.scrollY;
   if(entry.isIntersecting){if(scrollingUp)showStatic();else setVisible(true);}
   else showStatic();
  },{rootMargin:'0px 0px -8% 0px'});
  observer.observe(el);
  return()=>observer.disconnect();
 },[]);
 useEffect(()=>{if(!visible||reduced)return;let timer;let current=0;setCount(0);const tick=()=>{current++;setCount(current);timer=setTimeout(current>=full.length?()=>{current=0;setCount(0);timer=setTimeout(tick,400)}:tick,current>=full.length?1900:85)};timer=setTimeout(tick,250);return()=>clearTimeout(timer)},[visible,reduced]);
 const amount=reduced?full.length:count;
 return <h2 ref={ref} className="typing-heading" aria-label={full}><span className="typing-reserve" aria-hidden="true">Ruang yang pas<br/>untuk ceritamu.</span><span className="typing-text" aria-hidden="true">{full.slice(0,Math.min(amount,split))}<br/>{full.slice(split,Math.min(amount,split+7))}<span>{full.slice(split+7,amount)}</span><i className="typing-cursor"/></span></h2>
}
function ContactHeading(){
 return <h2 className="contact-heading" aria-label="Mulai cerita barumu di sini."><span aria-hidden="true" className="contact-words"><span>Mulai</span> <span>cerita</span><br/><span>barumu</span> <span>di sini.</span></span></h2>
}
function PlanCards({rooms,onChoose}){
 const priceOf=type=>rooms.find(room=>room.type===type)?.price??'Hubungi kami';
 const plans=[['01','Kosongan','Ruang siap tata untuk kamu yang membawa perlengkapan sendiri.'],['02','Isian','Isi kamar dapat disesuaikan dengan kebutuhanmu.'],['03','Full','Kasur, kipas, gantungan, dan lemari sudah tersedia.']].map(plan=>[...plan,priceOf(plan[1])]);
 return <div className="plans">{plans.map(([n,title,desc,price])=><article className="plan" key={n}><span className="plan-num">{n} / 03</span><h3>{title}</h3><p>{desc}</p><button className="plan-bottom" onClick={()=>onChoose(title)} aria-label={'Tanyakan kamar '+title}><span>{price}</span><ArrowUpRight size={20}/></button></article>)}</div>
}
export default function App({roomTypes=[], availability=[], loggedIn=false, dashboardUrl="/penyewa/dashboard"}){
 usePoll(30000,{only:['availability']},{background:'pause',mode:'rest'});
 const rooms=getLandingRooms(roomTypes,roomPhotos);
 const inventory=getLandingAvailability(availability);const roomFilters=['Semua','Kosong','Terisi',...new Set(inventory.map(room=>room.status).filter(status=>!['Kosong','Terisi'].includes(status)))];const [nav,setNav]=useState(false),[active,setActive]=useState('kostku'),[filter,setFilter]=useState('Semua'),[roomFilter,setRoomFilter]=useState('Semua'),[message,setMessage]=useState(''),[toast,setToast]=useState('');
 const [selectedRoom,setSelectedRoom]=useState(null);
 const [hoveredRoom,setHoveredRoom]=useState(null);
 const previewRef=useRef(null);const pointerPos=useRef({x:0,y:0});
 function computePreviewPos(clientX,clientY){
  const el=previewRef.current;
  const pad=16,offset=18,w=el?.offsetWidth||256,h=el?.offsetHeight||252;
  let x=clientX+offset,y=clientY+offset;
  if(x+w>window.innerWidth-pad)x=Math.max(pad,clientX-w-offset);
  if(y+h>window.innerHeight-pad)y=Math.max(pad,clientY-h-offset);
  return {x,y};
 }
 function positionPreview(clientX,clientY){
  const pos=computePreviewPos(clientX,clientY);
  pointerPos.current=pos;
  if(previewRef.current)previewRef.current.style.transform=`translate3d(${pos.x}px,${pos.y}px,0)`;
 }
 function enterRoom(room,e){if(e.pointerType==='touch')return;positionPreview(e.clientX,e.clientY);setHoveredRoom(room);}
 function moveRoom(e){if(e.pointerType==='touch')return;positionPreview(e.clientX,e.clientY);}
 function leaveRoom(){setHoveredRoom(null);}
 useEffect(()=>{if(!hoveredRoom)return;const hide=()=>setHoveredRoom(null);window.addEventListener('scroll',hide,{passive:true});window.addEventListener('blur',hide);return()=>{window.removeEventListener('scroll',hide);window.removeEventListener('blur',hide)}},[hoveredRoom]);
 useEffect(()=>{let observer=new IntersectionObserver(entries=>entries.forEach(e=>{if(e.isIntersecting)setActive(e.target.id)}),{rootMargin:'-25% 0px -60% 0px'});document.querySelectorAll('main section[id]').forEach(s=>observer.observe(s));return()=>observer.disconnect()},[]);
 useEffect(()=>{if(!toast)return;let t=setTimeout(()=>setToast(''),2500);return()=>clearTimeout(t)},[toast]);
 const links=[['kostku','Kostku'],['property','Property'],['menu','Menu'],['contact','Contact']];
 function contactFromDialog(inquiry){setMessage(inquiry);setSelectedRoom(null);requestAnimationFrame(()=>document.querySelector('#contact').scrollIntoView({behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'}));}
 function selectType(type){setMessage(`Halo RumahIjo, saya ingin bertanya tentang KamarIjoku ${type}.`);document.querySelector('#contact').scrollIntoView({behavior:'smooth'});}
 function selectPlan(plan){setMessage(`Halo RumahIjo, saya ingin bertanya tentang kamar ${plan}.`);document.querySelector('#contact').scrollIntoView({behavior:'smooth'});}
 function selectRoom(id){setMessage(`Halo RumahIjo, saya ingin bertanya tentang ketersediaan kamar ${id}.`);document.querySelector('#contact').scrollIntoView({behavior:'smooth'});}
 function submit(e){e.preventDefault();const data=new FormData(e.currentTarget);const text=`Halo RumahIjo, saya ${String(data.get('nama')).trim()}.\nNomor HP: ${String(data.get('telepon')).trim()}\n\n${String(data.get('pesan')).trim()}`;window.open(`https://wa.me/6285117473635?text=${encodeURIComponent(text)}`,'_blank','noopener,noreferrer')}
 return <><header className="nav-wrap"><nav className="nav"><a className="brand" href="#kostku"><span className="brand-icon"><img className="brand-logo" src={brandLogo} width="52" height="52" alt=""/></span>Rumah<span>Ijo.</span></a><div className={'nav-links '+(nav?'open':'')}>{links.map(([id,label])=><a key={id} className={active===id?'active':''} href={'#'+id} onClick={()=>setNav(false)}>{label}</a>)}<div className="mobile-auth"><a href={loggedIn?dashboardUrl:"/login"}>{loggedIn?"Dashboard":"Login"}</a></div></div><div className="auth"><a className="sign" href={loggedIn?dashboardUrl:"/login"}>{loggedIn?"Dashboard":"Login"} <ArrowUpRight size={15}/></a></div><button className="hamburger" aria-label={nav?'Tutup menu':'Buka menu'} aria-expanded={nav} onClick={()=>setNav(!nav)}>{nav?<X/>:<MenuIcon/>}</button></nav></header>
 <main><section id="kostku" className="hero-section"><div className="hero-grid"><div className="hero-copy"><div className="eyebrow"><span className="small-dot"/> TEMPAT PULANG YANG NYAMAN</div><h1>Kost nyaman,<br/><span>rasa rumah</span><br/>sendiri.</h1><p>Ruang untuk beristirahat, bertumbuh, dan menjalani hari dengan lebih tenang.</p><a className="primary" href="#property">Jelajahi kost <ArrowUpRight size={18}/></a><div className="hero-bottom"><div className="round-mark"><Leaf size={21}/></div><div><strong>Ruang yang terasa pas.</strong><small>Untuk cerita barumu.</small></div><span className="hero-index">01 <em>/ 04</em></span></div></div><div className="hero-visual"><div className="visual-top"><span>RUMAHIJO / KOSTKU</span><span>EST. FOR LIVING <ArrowUpRight size={14}/></span></div><div className="visual-heading"><div><span className="visual-label">A LITTLE PLACE TO CALL HOME</span><h2>Temukan tempat<br/>yang terasa <i>tepat.</i></h2></div><div className="tags"><span>Kost</span><span>Rent</span><span>Home</span></div></div><Suspense fallback={<div className="viewer house-fallback" aria-hidden="true"><Home size={88}/><span>RumahIjo</span></div>}><HouseViewer/></Suspense><div className="visual-bottom"><div className="drag-icon"><MoveHorizontal size={20}/></div><span>Geser untuk memutar rumah</span><span className="visual-number">01 <small>/ 01</small></span></div></div></div><div className="marquee" aria-label="For Rent"><div className="marquee-track" aria-hidden="true">{[0,1].map(i=><div className="marquee-group" key={i}>{Array.from({length:4},(_,j)=><React.Fragment key={j}><span>For Rent</span><Sparkle size={32}/></React.Fragment>)}</div>)}</div></div></section>
 <section id="property" className="property section"><div className="section-top"><div><span className="section-label">KENALAN DENGAN RUMAHIJO</span><TypingHeading/></div><p>Setiap orang punya cara sendiri untuk merasa di rumah. Temukan ruang yang sesuai dengan kebutuhanmu.</p></div><div className="section-row"><div><span className="mini-heading">PILIHAN KAMAR</span></div><div className="filters" aria-label="Filter properti">{['Semua',...rooms.map(r=>r.type)].map(f=><button className={filter===f?'selected':''} onClick={()=>setFilter(f)} key={f}>{f}</button>)}</div></div><div className="property-grid">{rooms.filter(r=>filter==='Semua'||r.type===filter).map(r=><RoomCard key={r.id} room={r} suspended={Boolean(selectedRoom)} onOpen={setSelectedRoom} onContact={selectType}/>)}</div><FurnitureCards/></section>
 <section id="menu" className="menu-section section"><div className="menu-intro"><div><span className="section-label">HARGA SEWA BULANAN</span><h2>Pilih ruang,<br/><span>sesuaikan kebutuhan.</span></h2></div><p>Tiga pilihan kamar dengan harga yang jelas, mulai dari ruang kosongan sampai kamar full.</p></div><PlanCards rooms={rooms} onChoose={selectPlan}/><div className="availability"><div className="availability-head"><div><span className="section-label">KETERSEDIAAN KAMAR</span><h2>Cari <span>ruangmu.</span></h2><p>{describeAvailableRooms(inventory)}</p></div><div className="room-stats"><div><strong>{inventory.filter(x=>x.status==='Kosong').length.toString().padStart(2,'0')}</strong><span><i className="status-dot empty"/> Kosong</span></div><div><strong>{inventory.filter(x=>x.status!=='Kosong').length.toString().padStart(2,'0')}</strong><span><i className="status-dot occupied"/> Terisi</span></div></div></div><div className="room-toolbar"><span>NOMOR KAMAR</span><div className="filters">{roomFilters.map(f=><button key={f} className={roomFilter===f?'selected':''} onClick={()=>setRoomFilter(f)}>{f}</button>)}</div></div><div className="rooms" onPointerLeave={leaveRoom}>{inventory.filter(r=>roomFilter==='Semua'||r.status===roomFilter).map(r=><div key={r.id} className={'room-slot '+(r.status!=='Kosong'?'is-taken':'')} onPointerEnter={e=>enterRoom(r,e)} onPointerMove={moveRoom} onPointerLeave={leaveRoom}><button className={'room '+(r.status!=='Kosong'?'taken':'')} disabled={r.status!=='Kosong'} onClick={()=>selectRoom(r.id)}><span className="room-top"><span>{r.id}</span><Home size={26}/></span><small><i className={'status-dot '+(r.status==='Kosong'?'empty':'occupied')}/>{r.status}</small></button></div>)}</div><p className="room-hint">Pilih kamar yang kosong untuk menanyakan detailnya. <ArrowRight size={15}/></p></div></section>
 <section id="contact" className="contact-section section"><div className="contact-copy"><span className="section-label">MARI BERKENALAN</span><ContactHeading/><p>Punya pertanyaan tentang RumahIjo? Tinggalkan pesan dan mari temukan ruang yang tepat untukmu.</p><div className="contact-details"><a className="contact-item" href="https://wa.me/6285117473635" target="_blank" rel="noopener noreferrer"><Phone size={38}/><span className="contact-item-body"><span className="contact-item-label">WHATSAPP</span><strong>0851-1747-3635</strong></span><ArrowUpRight size={17}/></a><a className="contact-item" href="https://www.google.com/maps/search/?api=1&amp;query=-2.95780556%2C104.73394444" target="_blank" rel="noopener noreferrer"><MapPin size={38}/><span className="contact-item-body"><span className="contact-item-label">LOKASI</span><strong>KM 4,5, Palembang</strong></span><ArrowUpRight size={17}/></a><a className="contact-item" href="mailto:fairuzharits@gmail.com"><Mail size={38}/><span className="contact-item-body"><span className="contact-item-label">EMAIL</span><strong>fairuzharits@gmail.com</strong></span><ArrowUpRight size={17}/></a></div></div><form className="contact-form" onSubmit={submit}><div className="form-title"><div><span className="section-label">KIRIM PESAN</span><h3>Ada yang ingin ditanyakan?</h3></div><div className="form-icon"><MessageCircle size={21}/></div></div><label>Nama<input required name="nama" placeholder="Nama lengkapmu"/></label><label>No. HP<input required name="telepon" type="tel" placeholder="Nomor yang bisa dihubungi"/></label><label>Pesan<textarea required name="pesan" rows="4" value={message} onChange={e=>setMessage(e.target.value)} placeholder="Ceritakan kebutuhanmu di sini"/></label><button className="primary form-button" type="submit">Chat via WhatsApp <ArrowUpRight size={18}/></button><small>Pesan akan terbuka di WhatsApp untuk diperiksa sebelum dikirim.</small></form></section></main>
 <footer><div className="footer-location"><div className="location-head"><div><span className="section-label">LOKASI RUMAHIJO</span><h2>Temukan kami di sini.</h2><p>KM 4,5, Palembang</p></div><a className="footer-map" href="https://www.google.com/maps/search/?api=1&amp;query=-2.95780556%2C104.73394444" target="_blank" rel="noopener noreferrer">Buka di Google Maps <ArrowUpRight size={16}/></a></div><iframe title="Peta lokasi RumahIjo di KM 4,5 Palembang" src="https://maps.google.com/maps?q=-2.95780556%2C104.73394444&amp;z=17&amp;output=embed" loading="lazy" referrerPolicy="no-referrer-when-downgrade" allowFullScreen></iframe></div><div className="footer-bottom"><span>© 2026 RumahIjo. Semua hak dilindungi.</span><span>MADE FOR FEELING AT HOME</span></div></footer><VisitorChat suspended={Boolean(selectedRoom)}/><RoomHoverPreview room={selectedRoom?null:hoveredRoom} photos={roomPhotos} previewRef={previewRef} positionRef={pointerPos}/>{selectedRoom&&<Suspense fallback={null}><RoomDetailsDialog key={selectedRoom.id} room={selectedRoom} onClose={()=>setSelectedRoom(null)} onContact={contactFromDialog}/></Suspense>}{toast&&<div role="status" className="toast">{toast}</div>}</>
}
