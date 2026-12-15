<?php
$restaurantPendingPanelClass = !empty($restaurantPendingPanelOnIndex)
    ? ' restaurant-pending-payment--index'
    : '';
?>
<aside class="restaurant-pending-payment<?=$restaurantPendingPanelClass?>"
       data-restaurant-pending-payment
       data-csrf="<?=h(csrf())?>"
       aria-label="Pesanan restoran belum dibayar"
       hidden>
  <div class="restaurant-pending-payment-head">
    <p>Pesanan restoran belum dibayar</p>
    <strong data-restaurant-pending-countdown></strong>
  </div>
  <div class="restaurant-pending-payment-summary">
    <strong data-restaurant-pending-total></strong>
    <span>Invoice <b data-restaurant-pending-invoice></b></span>
  </div>
  <ul class="restaurant-pending-payment-items" data-restaurant-pending-items></ul>
  <p class="restaurant-pending-payment-message" data-restaurant-pending-message role="status" aria-live="polite"></p>
  <label class="restaurant-pending-payment-agreement">
    <input type="checkbox" data-restaurant-pending-agreement>
    <span>Saya memahami pembayaran dilanjutkan melalui halaman DOKU.</span>
  </label>
  <div class="restaurant-pending-payment-actions">
    <button class="restaurant-pending-payment-resume" type="button" data-restaurant-pending-resume hidden disabled>
      Periksa dan lanjutkan pembayaran
    </button>
    <a class="restaurant-pending-payment-status" data-restaurant-pending-status hidden>Lihat status pesanan</a>
    <button type="button" class="restaurant-pending-payment-cancel" data-restaurant-pending-cancel hidden>
      Batalkan pesanan
    </button>
  </div>
</aside>
