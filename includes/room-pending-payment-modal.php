<aside class="room-pending-payment-banner"
     data-room-pending-payment
     data-invoice="<?=h((string)($roomPendingInvoice ?? ''))?>"
     data-csrf="<?=h(csrf())?>"
     data-countdown-template="<?=h(guest_auth_translate('room_payment_resume_countdown'))?>"
     data-expired-message="<?=h(guest_auth_translate('room_payment_resume_expired'))?>"
     data-checking-message="<?=h(guest_auth_translate('room_payment_resume_checking'))?>"
     data-canceling-message="<?=h(guest_auth_translate('room_payment_resume_canceling'))?>"
     data-cancelled-message="<?=h(guest_auth_translate('room_payment_resume_cancelled'))?>"
     data-error-message="<?=h(guest_auth_translate('room_payment_resume_error'))?>"
     data-paid-message="<?=h(guest_auth_translate('room_payment_resume_paid'))?>"
     data-expired-notice="<?=h(guest_auth_translate('room_payment_resume_expired_notice'))?>"
     aria-labelledby="roomPendingPaymentTitle"
     hidden>
  <div class="room-pending-payment-head">
    <p class="room-pending-payment-kicker" id="roomPendingPaymentTitle"><?=h(guest_auth_translate('room_payment_resume_title'))?></p>
    <p class="room-pending-payment-countdown" data-room-pending-countdown aria-live="polite"></p>
  </div>
  <div class="room-pending-payment-summary">
    <div class="room-pending-payment-room">
      <span><?=h(guest_auth_translate('room_payment_resume_room'))?>:</span>
      <strong data-room-pending-room></strong>
    </div>
    <span class="room-pending-payment-invoice"><?=h(guest_auth_translate('room_payment_resume_invoice'))?>: <b data-room-pending-invoice></b></span>
  </div>
  <p class="room-pending-payment-message" data-room-pending-message role="status" aria-live="polite" hidden></p>
  <div class="room-pending-payment-agreement-wrap">
    <label class="room-pending-payment-agreement">
      <input type="checkbox" data-room-pending-agreement>
      <span><?=h(guest_auth_translate('room_payment_resume_agreement'))?></span>
    </label>
    <button class="booking-agreement-open" type="button" data-booking-agreement-open><?=h(guest_auth_translate('room_payment_resume_read_agreement'))?></button>
  </div>
  <div class="room-pending-payment-actions">
    <button class="button" type="button" data-room-pending-pay><?=h(guest_auth_translate('room_payment_resume_pay'))?></button>
    <button class="room-pending-payment-cancel" type="button" data-room-pending-cancel><?=h(guest_auth_translate('room_payment_resume_cancel'))?></button>
  </div>
</aside>
