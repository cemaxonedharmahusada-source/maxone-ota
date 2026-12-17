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
    <span class="room-pending-payment-icon" aria-hidden="true">
      <svg viewBox="0 0 32 32" fill="none">
        <path d="M5 24V14.5h22V24M8 14.5V10a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3v4.5M5 19h22M8 24v2m16-2v2M10.5 11h3m5 0h3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
      </svg>
      <span>!</span>
    </span>
    <div class="room-pending-payment-content">
      <div class="room-pending-payment-title-row">
        <div>
          <p class="room-pending-payment-kicker" id="roomPendingPaymentTitle"><?=h(guest_auth_translate('room_payment_resume_title'))?></p>
          <span class="room-pending-payment-status"><?=h(guest_auth_translate('room_payment_resume_status'))?></span>
        </div>
        <button class="room-pending-payment-close" type="button" data-room-pending-close aria-label="<?=h(guest_auth_translate('room_payment_resume_close'))?>">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        </button>
      </div>
      <p class="room-pending-payment-description"><?=h(guest_auth_translate('room_payment_resume_description'))?></p>
    </div>
  </div>
  <p class="room-pending-payment-countdown" data-room-pending-countdown aria-live="polite"></p>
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
    <a class="room-pending-payment-details" data-room-pending-details href="#"><?=h(guest_auth_translate('room_payment_resume_details'))?></a>
    <button class="room-pending-payment-cancel" type="button" data-room-pending-cancel><?=h(guest_auth_translate('room_payment_resume_cancel'))?></button>
  </div>
</aside>
