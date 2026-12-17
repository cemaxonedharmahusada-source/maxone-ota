const menuGrid=document.getElementById('restaurantMenuGrid');
const menuCards=[...document.querySelectorAll('[data-menu-card]')];
const menuSubgroupButtons=[...document.querySelectorAll('.restaurant-menu-subgroups [data-menu-subgroup]')];
const menuSearch=document.getElementById('menuSearch');
const menuSearchSubmit=document.getElementById('menuSearchSubmit');
const menuResultCount=document.getElementById('menuResultCount');
const menuEmpty=document.getElementById('restaurantMenuEmpty');
const menuNoResults=document.getElementById('restaurantMenuNoResults');
const quantityInputs=[...document.querySelectorAll('[data-food-item-id]')];
const orderSummary=document.getElementById('restaurantOrderSummary');
const clearCartButton=document.getElementById('restaurantClearCart');
const cartBar=document.getElementById('restaurantCartBar');
const cartBarCount=document.getElementById('restaurantCartBarCount');
const cartBarTotal=document.getElementById('restaurantCartBarTotal');
const orderDialog=document.getElementById('restaurantOrderDialog');
const headerCartCount=document.getElementById('restaurantHeaderCartCount');
const orderSubtotal=document.getElementById('foodOrderSubtotal');
const orderServiceAmount=document.getElementById('foodOrderServiceAmount');
const orderTaxAmount=document.getElementById('foodOrderTaxAmount');
const orderDiscountLabel=document.getElementById('foodOrderDiscountLabel');
const orderDiscount=document.getElementById('foodOrderDiscount');
const orderOriginalLabel=document.getElementById('foodOrderOriginalLabel');
const orderOriginalTotal=document.getElementById('foodOrderOriginalTotal');
const orderTotal=document.getElementById('foodOrderTotal');
const promoInput=document.getElementById('restaurantPromoCode');
const promoApplyButton=document.getElementById('restaurantPromoApply');
const promoRemoveButton=document.getElementById('restaurantPromoRemove');
const promoStatus=document.getElementById('restaurantPromoStatus');
const claimedVouchers=document.getElementById('restaurantClaimedVouchers');
const checkoutStatus=document.getElementById('foodCheckoutStatus');
const foodForm=document.getElementById('foodForm');
const checkoutButton=foodForm?.querySelector('[type="submit"]');
const csrfToken=document.querySelector('meta[name="csrf-token"]')?.content||'';
const paymentReady=document.body.dataset.paymentReady==='true';
const serviceChargePercent=Number(document.body.dataset.servicePercent);
const taxPercent=Number(document.body.dataset.taxPercent);
const themeToggle=document.querySelector('[data-theme-toggle]');
const themeToggleLabel=themeToggle?.querySelector('[data-theme-toggle-label]');
const restaurantThemeStorageKey='maxone.restaurant.theme';
document.querySelectorAll('[data-open-restaurant-order]').forEach(button=>{
  button.addEventListener('click',()=>{
    if(orderDialog instanceof HTMLDialogElement&&!orderDialog.open)orderDialog.showModal();
  });
});
document.querySelector('[data-close-restaurant-order]')?.addEventListener('click',()=>{
  if(orderDialog instanceof HTMLDialogElement&&orderDialog.open)orderDialog.close();
});
orderDialog?.addEventListener('click',event=>{
  if(event.target===orderDialog&&orderDialog instanceof HTMLDialogElement)orderDialog.close();
});
const setRestaurantTheme=theme=>{
  const isDark=theme==='dark';
  document.body.dataset.theme=isDark?'dark':'light';
  themeToggle?.setAttribute('aria-pressed',String(isDark));
  themeToggle?.setAttribute('aria-label',`Aktifkan tema ${isDark?'terang':'gelap'}`);
  if(themeToggle)themeToggle.title=`Aktifkan tema ${isDark?'terang':'gelap'}`;
  if(themeToggleLabel)themeToggleLabel.textContent=isDark?'TERANG':'GELAP';
};
try{
  setRestaurantTheme(localStorage.getItem(restaurantThemeStorageKey)==='dark'?'dark':'light');
}catch(error){
  console.warn('Restaurant theme preference could not be read from this browser.',error);
  setRestaurantTheme('light');
}
themeToggle?.addEventListener('click',()=>{
  const nextTheme=document.body.dataset.theme==='dark'?'light':'dark';
  setRestaurantTheme(nextTheme);
  try{
    localStorage.setItem(restaurantThemeStorageKey,nextTheme);
  }catch(error){
    console.warn('Restaurant theme preference could not be saved in this browser.',error);
  }
});
let activePromo=null;
let activeCategory='all';
let activeSubgroup='all';
let checkoutInProgress=false;
let promoRequestInProgress=false;
let checkoutPayloadSignature=null;
let checkoutIdempotencyKey=null;
const restaurantIdempotencyStorageKey='maxone.restaurant.checkout.idempotency';
const formatRupiah=value=>`Rp ${Math.max(0,Math.round(value)).toLocaleString('id-ID')}`;
const calculateRestaurantTotals=(subtotal,discount=0)=>{
  const taxableAmount=Math.max(0,subtotal-discount);
  const serviceChargeAmount=Math.round(taxableAmount*serviceChargePercent/100);
  const taxAmount=Math.round((taxableAmount+serviceChargeAmount)*taxPercent/100);
  return {
    service_charge_amount:serviceChargeAmount,
    tax_amount:taxAmount,
    total_amount:taxableAmount+serviceChargeAmount+taxAmount
  };
};
const createIdempotencyKey=()=>{
  if(window.crypto?.randomUUID)return window.crypto.randomUUID();
  const bytes=new Uint8Array(16);
  window.crypto.getRandomValues(bytes);
  bytes[6]=(bytes[6]&0x0f)|0x40;
  bytes[8]=(bytes[8]&0x3f)|0x80;
  const hex=[...bytes].map(value=>value.toString(16).padStart(2,'0')).join('');
  return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
};
const getCheckoutIdempotencyKey=payload=>{
  const signature=JSON.stringify(payload);
  if(signature===checkoutPayloadSignature&&checkoutIdempotencyKey)return checkoutIdempotencyKey;
  let storedKey=null;
  if(checkoutPayloadSignature===null){
    try{
      storedKey=sessionStorage.getItem(restaurantIdempotencyStorageKey);
    }catch(error){console.warn('Restaurant checkout retry key could not be read from this tab.',error);}
  }
  checkoutPayloadSignature=signature;
  checkoutIdempotencyKey=storedKey&&/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(storedKey)
    ?storedKey
    :createIdempotencyKey();
  try{sessionStorage.setItem(restaurantIdempotencyStorageKey,checkoutIdempotencyKey);}catch(error){console.warn('Restaurant checkout retry key could not be saved in this tab.',error);}
  return checkoutIdempotencyKey;
};
const clearCheckoutIdempotencyKey=()=>{
  checkoutPayloadSignature=null;
  checkoutIdempotencyKey=null;
  try{sessionStorage.removeItem(restaurantIdempotencyStorageKey);}catch(error){console.warn('Restaurant checkout retry key could not be cleared from this tab.',error);}
};

const collectItems=()=>{
  const items=[];
  quantityInputs.forEach(input=>{
    const quantity=Number.parseInt(input.value,10);
    if(Number.isInteger(quantity)&&quantity>0){
      items.push({
        id:Number(input.dataset.foodItemId),
        variant:input.dataset.foodItemVariant||'primary',
        quantity:Math.min(quantity,99)
      });
    }
  });
  return items.sort((left,right)=>left.id-right.id||left.variant.localeCompare(right.variant));
};
const cartSignature=()=>JSON.stringify(collectItems());
const currentSubtotal=()=>quantityInputs.reduce((sum,input)=>{
  const quantity=Math.min(99,Math.max(0,Number.parseInt(input.value,10)||0));
  return sum+quantity*(Number(input.dataset.foodItemPrice)||0);
},0);
const clearAppliedPromo=message=>{
  if(!activePromo)return;
  activePromo=null;
  promoInput.disabled=false;
  promoApplyButton.disabled=false;
  promoRemoveButton.hidden=true;
  if(message)promoStatus.textContent=message;
};
const renderOrderSummary=()=>{
  const entries=quantityInputs.filter(input=>(Number.parseInt(input.value,10)||0)>0);
  const heading=orderSummary.querySelector('.restaurant-order-summary-heading');
  const list=document.createElement('ul');
  entries.forEach(input=>{
    const quantity=Math.min(99,Number.parseInt(input.value,10)||0);
    const itemNameWithVariant=`${input.dataset.foodItemName} (${input.dataset.foodItemPriceLabel})`;
    const row=document.createElement('li');
    const itemName=document.createElement('div');
    itemName.className='restaurant-order-item-name';
    const itemLabel=document.createElement('span');
    itemLabel.textContent=`${itemNameWithVariant} × ${quantity}`;
    const removeButton=document.createElement('button');
    removeButton.type='button';
    removeButton.className='restaurant-order-item-remove';
    removeButton.dataset.removeFoodItem=input.dataset.foodItemId;
    removeButton.dataset.removeFoodVariant=input.dataset.foodItemVariant||'primary';
    removeButton.setAttribute('aria-label',`Hapus ${itemNameWithVariant} dari keranjang`);
    removeButton.title=`Hapus ${itemNameWithVariant} dari keranjang`;
    const removeIcon=document.createElementNS('http://www.w3.org/2000/svg','svg');
    removeIcon.setAttribute('viewBox','0 0 24 24');
    removeIcon.setAttribute('aria-hidden','true');
    removeIcon.setAttribute('focusable','false');
    const removePath=document.createElementNS('http://www.w3.org/2000/svg','path');
    removePath.setAttribute('d','M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m5 5v5m4-5v5');
    removeIcon.appendChild(removePath);
    removeButton.appendChild(removeIcon);
    itemName.append(itemLabel,removeButton);
    const itemTotal=document.createElement('strong');
    itemTotal.textContent=formatRupiah(quantity*(Number(input.dataset.foodItemPrice)||0));
    row.append(itemName,itemTotal);
    list.appendChild(row);
  });
  clearCartButton.hidden=entries.length===0;
  if(entries.length){
    orderSummary.replaceChildren(heading,list);
  }else{
    const empty=document.createElement('p');
    empty.textContent='Belum ada menu yang dipilih.';
    orderSummary.replaceChildren(heading,empty);
  }
};
const setCheckoutStatus=(message,state='')=>{
  checkoutStatus.textContent=message;
  checkoutStatus.dataset.state=state;
};
const updateOrderTotals=()=>{
  const subtotal=currentSubtotal();
  if(activePromo&&activePromo.subtotal!==subtotal)clearAppliedPromo('Jumlah menu berubah. Terapkan kembali voucher.');
  orderSubtotal.textContent=formatRupiah(subtotal);
  const discount=activePromo?activePromo.discount_amount:0;
  const totals=activePromo
    ?activePromo
    :calculateRestaurantTotals(subtotal,discount);
  const originalTotals=calculateRestaurantTotals(subtotal);
  if(orderServiceAmount)orderServiceAmount.textContent=formatRupiah(totals.service_charge_amount);
  if(orderTaxAmount)orderTaxAmount.textContent=formatRupiah(totals.tax_amount);
  orderDiscountLabel.hidden=discount<1;
  orderDiscount.hidden=discount<1;
  if(orderOriginalLabel)orderOriginalLabel.hidden=discount<1;
  orderOriginalTotal.hidden=discount<1;
  orderDiscount.textContent=discount>0?`−${formatRupiah(discount)}`:'';
  orderOriginalTotal.textContent=discount>0?formatRupiah(originalTotals.total_amount):'';
  orderTotal.textContent=formatRupiah(totals.total_amount);
  const itemCount=collectItems().reduce((sum,item)=>sum+item.quantity,0);
  if(headerCartCount)headerCartCount.textContent=String(itemCount);
  if(cartBarCount)cartBarCount.textContent=`${itemCount} item dipilih`;
  if(cartBarTotal)cartBarTotal.textContent=formatRupiah(totals.total_amount);
  if(cartBar)cartBar.hidden=itemCount===0;
  if(checkoutButton){
    checkoutButton.disabled=checkoutInProgress||promoRequestInProgress||itemCount===0||!paymentReady;
    if(!checkoutInProgress&&checkoutStatus.dataset.state!=='error'){
      if(!paymentReady)setCheckoutStatus('Pembayaran online belum tersedia. Silakan hubungi hotel.','hint');
      else if(itemCount===0)setCheckoutStatus('Tambahkan minimal satu menu untuk melanjutkan.','hint');
      else if(checkoutStatus.dataset.state==='hint')setCheckoutStatus('');
    }
  }
  renderOrderSummary();
};

const filterMenu=()=>{
  const query=(menuSearch?.value||'').trim().toLocaleLowerCase();
  let visible=0;
  menuCards.forEach(card=>{
    const categoryMatches=activeCategory==='all'||card.dataset.category===activeCategory;
    const subgroupMatches=activeSubgroup==='all'||card.dataset.menuSubgroup===activeSubgroup;
    const searchMatches=query===''||(card.dataset.menuName||'').toLocaleLowerCase().includes(query);
    card.hidden=!(categoryMatches&&subgroupMatches&&searchMatches);
    if(!card.hidden)visible+=1;
  });
  if(menuResultCount)menuResultCount.textContent=`${visible} menu`;
  if(menuNoResults)menuNoResults.hidden=menuCards.length===0||visible>0;
  if(menuEmpty)menuEmpty.hidden=menuCards.length>0;
};
document.querySelectorAll('[data-menu-category]').forEach(button=>{
  button.addEventListener('click',()=>{
    activeCategory=button.dataset.menuCategory;
    activeSubgroup='all';
    document.querySelectorAll('[data-menu-category]').forEach(option=>{
      option.setAttribute('aria-pressed',String(option===button));
    });
    menuSubgroupButtons.forEach(option=>{
      option.setAttribute('aria-pressed',String(option.dataset.menuSubgroup==='all'));
    });
    filterMenu();
  });
});
menuSubgroupButtons.forEach(button=>{
  button.addEventListener('click',()=>{
    activeSubgroup=button.dataset.menuSubgroup||'all';
    activeCategory=button.dataset.menuSubgroupCategory||'all';
    document.querySelectorAll('[data-menu-category]').forEach(option=>{
      option.setAttribute('aria-pressed',String(option.dataset.menuCategory===activeCategory));
    });
    menuSubgroupButtons.forEach(option=>{
      option.setAttribute('aria-pressed',String(option===button));
    });
    filterMenu();
  });
});
document.querySelectorAll('[data-menu-view]').forEach(button=>{
  button.addEventListener('click',()=>{
    const listMode=button.dataset.menuView==='list';
    menuGrid?.classList.toggle('is-list',listMode);
    document.querySelectorAll('[data-menu-view]').forEach(option=>{
      option.setAttribute('aria-pressed',String(option===button));
    });
  });
});
menuSearch?.addEventListener('input',filterMenu);
menuSearchSubmit?.addEventListener('click',filterMenu);
document.querySelectorAll('[data-special-add]').forEach(button=>{
  button.addEventListener('click',()=>{
    const selectedVariant=button.closest('.restaurant-feature-details')?.querySelector('[data-special-variant]')?.value||'primary';
    const input=quantityInputs.find(item=>
      item.dataset.foodItemId===button.dataset.specialAdd
      &&(item.dataset.foodItemVariant||'primary')===selectedVariant
    );
    if(!input)return;
    const quantity=Math.min(99,Math.max(0,Number.parseInt(input.value,10)||0)+1);
    input.value=String(quantity);
    input.dispatchEvent(new Event('input',{bubbles:true}));
    button.textContent='Tambah lagi';
  });
});
document.querySelectorAll('.restaurant-feature-card img').forEach(image=>image.addEventListener('error',()=>{
  image.hidden=true;
  const fallback=image.parentElement?.querySelector('.restaurant-feature-image-placeholder');
  if(fallback)fallback.hidden=false;
},{once:true}));
menuGrid?.addEventListener('click',event=>{
  const button=event.target.closest('[data-quantity-step]');
  if(!button)return;
  const input=button.closest('.restaurant-quantity-control')?.querySelector('input');
  if(!input)return;
  input.value=String(Math.min(99,Math.max(0,(Number.parseInt(input.value,10)||0)+Number(button.dataset.quantityStep))));
  input.dispatchEvent(new Event('input',{bubbles:true}));
});
menuGrid?.querySelectorAll('.restaurant-menu-photo img').forEach(image=>image.addEventListener('error',()=>{
  image.hidden=true;
  const fallback=image.parentElement?.querySelector('.restaurant-menu-photo-fallback');
  if(fallback)fallback.hidden=false;
},{once:true}));
quantityInputs.forEach(input=>input.addEventListener('input',()=>{
  const value=Number.parseInt(input.value,10);
  if(!Number.isInteger(value)||value<0)input.value='0';
  if(value>99)input.value='99';
  const promoWasApplied=activePromo!==null;
  clearAppliedPromo();
  if(promoWasApplied)promoStatus.textContent='Jumlah menu berubah. Terapkan kembali voucher.';
  if(checkoutStatus.dataset.state==='error')setCheckoutStatus('');
  updateOrderTotals();
}));
clearCartButton?.addEventListener('click',()=>{
  quantityInputs.forEach(input=>{input.value='0';});
  clearAppliedPromo();
  promoInput.value='';
  promoStatus.textContent='Keranjang dikosongkan.';
  setCheckoutStatus('Tambahkan minimal satu menu untuk melanjutkan.','hint');
  updateOrderTotals();
  quantityInputs[0]?.focus();
});
orderSummary.addEventListener('click',event=>{
  const removeButton=event.target instanceof Element
    ?event.target.closest('button[data-remove-food-item]')
    :null;
  if(!removeButton)return;
  const input=quantityInputs.find(item=>
    item.dataset.foodItemId===removeButton.dataset.removeFoodItem
    &&(item.dataset.foodItemVariant||'primary')===removeButton.dataset.removeFoodVariant
  );
  if(!input)return;
  input.value='0';
  input.dispatchEvent(new Event('input',{bubbles:true}));
  orderSummary.querySelector('.restaurant-order-summary-heading strong')?.focus();
});

const promoErrorMessage=code=>{
  const messages={
    invalid_promo_code:'Kode promo tidak valid atau tidak berlaku untuk restoran.',
    promo_not_started:'Masa berlaku promo belum dimulai.',
    promo_expired:'Masa berlaku promo telah berakhir.',
    promo_minimum_not_met:'Subtotal belum memenuhi minimum transaksi promo.',
    promo_total_quota_exceeded:'Kuota promo telah habis.',
    promo_account_limit_reached:'Batas penggunaan promo akun ini telah tercapai.',
    voucher_not_claimed:'Klaim voucher ini terlebih dahulu dari Profil Tamu.',
    voucher_already_redeemed:'Voucher ini sudah digunakan atau sedang dipesan.',
    new_user_only:'Voucher ini hanya tersedia untuk akun baru.',
    account_required:'Masuk ke akun tamu untuk menggunakan voucher ini.',
    voucher_already_claimed:'Voucher ini sudah diklaim.'
  };
  return messages[code]||'Kode promo tidak dapat diterapkan. Silakan coba lagi.';
};
const applyPromo=async code=>{
  if(promoRequestInProgress||checkoutInProgress)return;
  const normalizedCode=(code||promoInput.value).trim().toUpperCase();
  if(!normalizedCode){
    promoStatus.textContent='Masukkan kode promo terlebih dahulu.';
    return;
  }
  const items=collectItems();
  if(items.length===0){
    promoStatus.textContent='Pilih menu sebelum menerapkan voucher.';
    return;
  }
  const signature=JSON.stringify(items);
  promoRequestInProgress=true;
  promoApplyButton.disabled=true;
  promoInput.disabled=true;
  promoStatus.textContent='Memeriksa kode promo...';
  try{
    const response=await fetch('api/restaurant-promo.php',{
      method:'POST',
      credentials:'same-origin',
      headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-Token':csrfToken},
      body:JSON.stringify({items,promo_code:normalizedCode})
    });
    const result=await response.json();
    if(signature!==cartSignature()){
      promoStatus.textContent='Jumlah menu berubah. Terapkan kembali voucher.';
      return;
    }
    if(!response.ok||result.ok!==true){
      promoStatus.textContent=promoErrorMessage(result.code);
      if(result.code==='account_required'){
        const link=document.createElement('a');
        link.href='guest-profile.php';
        link.textContent=' Masuk ke Profil Tamu';
        promoStatus.append(link);
      }
      return;
    }
    activePromo={
      code:result.promo.code,
      subtotal:Number(result.promo.subtotal),
      discount_amount:Number(result.promo.discount_amount),
      service_charge_amount:Number(result.promo.service_charge_amount),
      tax_amount:Number(result.promo.tax_amount),
      total_amount:Number(result.promo.total_amount)
    };
    if(!Number.isSafeInteger(activePromo.service_charge_amount)
      ||!Number.isSafeInteger(activePromo.tax_amount)
      ||!Number.isSafeInteger(activePromo.total_amount)){
      activePromo=null;
      throw new Error('Restaurant promo totals are invalid.');
    }
    promoInput.value=activePromo.code;
    promoRemoveButton.hidden=false;
    promoStatus.textContent=`Voucher ${activePromo.code} diterapkan. Hemat ${formatRupiah(activePromo.discount_amount)}.`;
    updateOrderTotals();
  }catch(error){
    console.error('Unable to apply restaurant promo.',error);
    promoStatus.textContent='Promo tidak dapat diperiksa. Periksa koneksi lalu coba lagi.';
  }finally{
    promoRequestInProgress=false;
    if(!activePromo){
      promoInput.disabled=false;
      promoApplyButton.disabled=false;
    }
    updateOrderTotals();
  }
};
promoApplyButton?.addEventListener('click',()=>void applyPromo());
promoInput?.addEventListener('keydown',event=>{
  if(event.key==='Enter'){
    event.preventDefault();
    void applyPromo();
  }
});
promoRemoveButton?.addEventListener('click',()=>{
  activePromo=null;
  promoInput.value='';
  promoInput.disabled=false;
  promoApplyButton.disabled=false;
  promoRemoveButton.hidden=true;
  promoStatus.textContent='Voucher dihapus.';
  updateOrderTotals();
});
claimedVouchers?.addEventListener('click',event=>{
  const button=event.target.closest('[data-use-voucher]');
  if(!button)return;
  promoInput.value=button.dataset.useVoucher;
  void applyPromo(button.dataset.useVoucher);
});
const loadClaimedVouchers=async()=>{
  if(!claimedVouchers)return;
  try{
    const response=await fetch('api/booking-vouchers.php?scope=restaurant',{credentials:'same-origin',headers:{'Accept':'application/json'}});
    if(response.status===401){
      claimedVouchers.replaceChildren();
      claimedVouchers.hidden=true;
      return;
    }
    const result=await response.json();
    if(!response.ok||result.ok!==true||!Array.isArray(result.vouchers)){
      throw new Error(`Voucher request failed with status ${response.status}.`);
    }
    claimedVouchers.replaceChildren();
    result.vouchers.filter(voucher=>voucher.status==='active').forEach(voucher=>{
      const chip=document.createElement('span');
      chip.className='restaurant-claimed-voucher';
      chip.append(document.createTextNode(voucher.code));
      const useButton=document.createElement('button');
      useButton.type='button';
      useButton.dataset.useVoucher=voucher.code;
      useButton.textContent='Pakai';
      chip.appendChild(useButton);
      claimedVouchers.appendChild(chip);
    });
    claimedVouchers.hidden=claimedVouchers.childElementCount===0;
  }catch(error){
    console.error('Unable to load restaurant vouchers.',error);
    const message=document.createElement('p');
    message.className='restaurant-voucher-load-error';
    message.textContent='Voucher akun belum dapat dimuat. Coba muat ulang halaman.';
    claimedVouchers.replaceChildren(message);
    claimedVouchers.hidden=false;
  }
};
document.querySelectorAll('[data-claim-voucher]').forEach(button=>{
  button.addEventListener('click',async()=>{
    button.disabled=true;
    const code=button.dataset.claimVoucher;
    const status=document.getElementById('restaurantVoucherStatus');
    if(status)status.textContent='Menyimpan voucher...';
    try{
      const response=await fetch('api/claim-voucher.php',{
        method:'POST',
        credentials:'same-origin',
        headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-Token':csrfToken},
        body:JSON.stringify({promo_code:code})
      });
      const result=await response.json();
      if(response.status===401){
        if(status){
          status.textContent='Masuk ke akun tamu untuk mengklaim voucher.';
          const link=document.createElement('a');
          link.href='guest-profile.php';
          link.textContent=' Masuk';
          status.append(link);
        }
        button.disabled=false;
        return;
      }
      if(!response.ok||result.ok!==true)throw new Error(result.code||'claim_failed');
      button.textContent='Sudah diklaim';
      button.disabled=true;
      if(status)status.textContent=`Voucher ${code} tersimpan di Profil Tamu.`;
      void loadClaimedVouchers();
    }catch(error){
      console.error('Unable to claim restaurant voucher.',error);
      if(status)status.textContent='Voucher belum dapat diklaim. Silakan coba lagi.';
      button.disabled=false;
    }
  });
});

foodForm?.addEventListener('submit',async event=>{
  event.preventDefault();
  if(promoRequestInProgress){
    setCheckoutStatus('Tunggu pemeriksaan voucher selesai sebelum melanjutkan.','hint');
    return;
  }
  if(!paymentReady){
    setCheckoutStatus('Pembayaran online belum tersedia. Silakan hubungi hotel.','error');
    return;
  }
  const items=collectItems();
  if(items.length===0){
    setCheckoutStatus('Pilih minimal satu menu untuk dipesan.','error');
    return;
  }
  const formData=new FormData(foodForm);
  const payload={
    guest:String(formData.get('guest')||'').trim(),
    delivery:String(formData.get('delivery')||''),
    notes:String(formData.get('notes')||'').trim(),
    items,
    promo_code:activePromo?activePromo.code:''
  };
  const idempotencyKey=getCheckoutIdempotencyKey(payload);
  const busyControls=[...new Set([
    ...foodForm.querySelectorAll('input,select,textarea,button'),
    ...quantityInputs,
    ...menuGrid?.querySelectorAll('[data-quantity-step]')||[],
    clearCartButton
  ].filter(Boolean))];
  const disabledBeforeCheckout=new Map(busyControls.map(control=>[control,control.disabled]));
  checkoutInProgress=true;
  foodForm.setAttribute('aria-busy','true');
  busyControls.forEach(control=>{control.disabled=true;});
  setCheckoutStatus('Menyiapkan pembayaran...','pending');
  try{
    const response=await fetch('api/restaurant-checkout.php',{
      method:'POST',
      credentials:'same-origin',
      headers:{
        'Content-Type':'application/json',
        'Accept':'application/json',
        'X-CSRF-Token':csrfToken,
        'Idempotency-Key':idempotencyKey
      },
      body:JSON.stringify(payload)
    });
    const result=await response.json();
    if(!response.ok||result.ok!==true){
      if(result.code==='order_cancelled'){
        clearCheckoutIdempotencyKey();
        setCheckoutStatus('Pesanan sebelumnya sudah dibatalkan. Periksa kembali keranjang sebelum membuat pesanan baru.','hint');
        return;
      }
      if(['payment_reconciliation_required','payment_status_unknown','idempotency_key_reused'].includes(result.code)
        &&typeof result.receipt_url==='string'){
        const receiptUrl=new URL(result.receipt_url,window.location.href);
        if(receiptUrl.origin===window.location.origin){
          setCheckoutStatus('Status pembayaran perlu diperiksa sebelum membuat pesanan baru.','pending');
          clearCheckoutIdempotencyKey();
          window.location.assign(receiptUrl.href);
          return;
        }
      }
      if(result.code==='payment_reconciliation_required'){
        setCheckoutStatus('Pesanan pembayaran sebelumnya perlu direkonsiliasi hotel sebelum membuat transaksi baru.','error');
        return;
      }
      const promoErrors=[
        'invalid_promo_code','promo_not_started','promo_expired','promo_minimum_not_met',
        'promo_total_quota_exceeded','promo_account_limit_reached','voucher_already_redeemed',
        'voucher_not_claimed','new_user_only','account_required'
      ];
      if(result.code==='payment_gateway_not_configured'){
        setCheckoutStatus('Pembayaran online belum tersedia. Silakan hubungi hotel.','error');
      }else if(result.code==='invalid_request_token'){
        setCheckoutStatus('Sesi halaman berakhir. Muat ulang halaman lalu coba kembali.','error');
      }else if(promoErrors.includes(result.code)){
        clearAppliedPromo();
        promoStatus.textContent=promoErrorMessage(result.code);
        updateOrderTotals();
        setCheckoutStatus('Status voucher berubah. Periksa voucher sebelum mencoba kembali.','error');
      }else if(result.code==='invalid_order'){
        setCheckoutStatus('Detail menu berubah. Muat ulang halaman, periksa keranjang, lalu coba kembali.','error');
      }else if(result.code==='payment_provider_error'){
        setCheckoutStatus('Pembayaran belum berhasil disiapkan. Periksa status pesanan sebelum mencoba kembali.','error');
      }else if(result.code==='invalid_idempotency_key'){
        clearCheckoutIdempotencyKey();
        setCheckoutStatus('Sesi checkout perlu diperbarui. Silakan coba kembali.','error');
      }else if(result.code==='idempotency_key_reused'){
        clearCheckoutIdempotencyKey();
        setCheckoutStatus('Detail pesanan berubah setelah checkout dimulai. Periksa status pesanan sebelumnya sebelum membuat transaksi baru.','error');
      }else{
        setCheckoutStatus('Pesanan belum dapat dilanjutkan. Silakan coba lagi atau hubungi hotel.','error');
      }
      return;
    }
    if(typeof result.receipt_url==='string'&&typeof result.payment_url!=='string'){
      const receiptUrl=new URL(result.receipt_url,window.location.href);
      if(receiptUrl.origin!==window.location.origin)throw new Error('Checkout returned an unexpected receipt destination.');
      setCheckoutStatus('Membuka status pesanan...','pending');
      clearCheckoutIdempotencyKey();
      window.location.assign(receiptUrl.href);
      return;
    }
    const paymentUrl=new URL(result.payment_url,window.location.href);
    if(paymentUrl.protocol!=='https:'||!/(^|\.)doku\.com$/i.test(paymentUrl.hostname)){
      throw new Error('Checkout returned an unexpected payment destination.');
    }
    setCheckoutStatus('Mengalihkan ke halaman pembayaran...','pending');
    clearCheckoutIdempotencyKey();
    window.location.assign(result.payment_url);
  }catch(error){
    console.error('Unable to complete restaurant checkout.',error);
    setCheckoutStatus('Pesanan belum dapat dilanjutkan. Periksa koneksi lalu coba lagi.','error');
  }finally{
    if(checkoutStatus.dataset.state!=='pending'||checkoutStatus.textContent!=='Mengalihkan ke halaman pembayaran...'){
      checkoutInProgress=false;
      foodForm.removeAttribute('aria-busy');
      busyControls.forEach(control=>{control.disabled=disabledBeforeCheckout.get(control);});
      promoInput.disabled=activePromo!==null;
      promoApplyButton.disabled=activePromo!==null;
      updateOrderTotals();
    }
  }
});

filterMenu();
updateOrderTotals();
void loadClaimedVouchers();
