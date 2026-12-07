const navToggle=document.getElementById('navToggle');
const nav=document.getElementById('mainNav');
navToggle?.addEventListener('click',()=>nav.classList.toggle('open'));
nav?.querySelectorAll('a').forEach(a=>a.addEventListener('click',()=>nav.classList.remove('open')));
const wa=window.HOTEL_WA||'';
function sendWA(message){if(!wa){alert('Nomor WhatsApp hotel belum diatur. Silakan hubungi administrator website.');return;}window.open(`https://wa.me/${wa}?text=${encodeURIComponent(message)}`,'_blank','noopener');}
const booking=document.getElementById('bookingForm');
booking?.addEventListener('submit',e=>{e.preventDefault();const d=Object.fromEntries(new FormData(booking));if(d.checkout<=d.checkin){alert('Tanggal check-out harus setelah check-in.');return;}sendWA(`Halo MAXONE Hotel Dharmahusada, saya ingin cek ketersediaan kamar.\nCheck-in: ${d.checkin}\nCheck-out: ${d.checkout}\nTamu: ${d.guests}\nKamar: ${d.rooms}`);});
document.querySelectorAll('[data-open]').forEach(b=>b.addEventListener('click',()=>{const m=document.getElementById(b.dataset.open);m.classList.add('open');m.setAttribute('aria-hidden','false');}));
document.querySelectorAll('.modal').forEach(m=>{m.querySelector('.modal-close').addEventListener('click',()=>{m.classList.remove('open');m.setAttribute('aria-hidden','true');});m.addEventListener('click',e=>{if(e.target===m){m.classList.remove('open');m.setAttribute('aria-hidden','true');}});});
document.addEventListener('keydown',e=>{if(e.key==='Escape')document.querySelectorAll('.modal.open').forEach(m=>m.classList.remove('open'));});
document.getElementById('transportForm')?.addEventListener('submit',e=>{e.preventDefault();const d=Object.fromEntries(new FormData(e.currentTarget));sendWA(`TRANSPORT REQUEST\nNama: ${d.name}\nTanggal: ${d.datetime}\nRute: ${d.route}\nPenumpang: ${d.pax}\nCatatan: ${d.notes||'-'}`);});
document.getElementById('foodForm')?.addEventListener('submit',e=>{e.preventDefault();const d=Object.fromEntries(new FormData(e.currentTarget));sendWA(`RESTAURANT ORDER\nNama / Kamar: ${d.guest}\nPesanan: ${d.order}\nWaktu: ${d.delivery}\nCatatan: ${d.notes||'-'}`);});
// Set minimum dates on the booking form.
const checkin=document.querySelector('[name="checkin"]'),checkout=document.querySelector('[name="checkout"]');
if(checkin&&checkout){const today=new Date().toISOString().slice(0,10);checkin.min=today;checkout.min=today;checkin.addEventListener('change',()=>{checkout.min=checkin.value;if(checkout.value<=checkin.value)checkout.value='';});}
