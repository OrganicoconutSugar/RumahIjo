import React from 'react';
import {Head,Link,router,useForm,usePoll} from '@inertiajs/react';
import {Layout} from './Dashboard.jsx';
import TicketAttachmentPicker from './TicketAttachmentPicker.jsx';

const statuses={open:'Terbuka',in_progress:'Sedang dikerjakan',approved:'Disetujui',rejected:'Ditolak',resolved:'Selesai',closed:'Ditutup'};

export default function Ticket({ticket,messages,user,canReopen}) {
 const form=useForm({body:'',attachments:[]});
 usePoll(5000,{only:['messages','ticket','portal']});

 return <Layout user={user} page="tiket" title={ticket.subject}>
  <Head title={ticket.subject+' | RumahIjo'}/>
  <Link className="return-link" href="/penyewa/tiket">Semua tiket</Link>
  <section className="panel chat-panel">
   <div className="panel-heading">
    <div className="status-edit"><strong>{ticket.category}</strong><span className={'badge ' + ticket.status}>{statuses[ticket.status]}</span></div>
    {(ticket.status!=='closed'||canReopen)&&<button className="secondary-action" onClick={()=>router.patch(`/penyewa/tiket/${ticket.id}/status`,{status:ticket.status==='closed'?'open':'closed'})}>{ticket.status==='closed'?'Buka kembali':'Tutup tiket'}</button>}
   </div>
   <div className="chat-list">
    {messages.map(m=><div className={'bubble '+(m.sender_id===user.id?'mine':'')} key={m.id}>
     <strong>{m.sender_id===user.id?'Kamu':m.name}</strong>
     {m.body&&<p>{m.body}</p>}
     {m.attachments?.map((url,i)=><a key={i} href={url} target="_blank" rel="noopener noreferrer"><img className="chat-attachment" src={url} alt={`Lampiran ${i+1}`} loading="lazy" decoding="async"/></a>)}
     <small>{m.created_at?.slice(0,16)}{m.sender_id===user.id&&(m.read_at?' · Dibaca':' · Terkirim')}</small>
    </div>)}
   </div>
   {ticket.status!=='closed'&&<form onSubmit={e=>{
    e.preventDefault();
    form.post(`/penyewa/tiket/${ticket.id}/pesan`,{forceFormData:true,preserveScroll:true,onSuccess:()=>form.reset()});
   }}>
    <div className="chat-form">
     <textarea placeholder="Tulis pesan..." value={form.data.body} onChange={e=>form.setData('body',e.target.value)} aria-label="Pesan"/>
     <button className="primary-action" disabled={form.processing}>{form.processing?'Mengirim…':'Kirim'}</button>
    </div>
    <TicketAttachmentPicker files={form.data.attachments} onChange={files=>form.setData('attachments',files)} disabled={form.processing}/>
    {Object.values(form.errors).map((v,i)=><p className="error" role="alert" key={i}>{v}</p>)}
   </form>}
   {ticket.status==='closed'&&!canReopen&&<p>Tiket ini melewati batas tujuh hari untuk dibuka kembali. Silakan buat tiket baru.</p>}
  </section>
 </Layout>;
}
