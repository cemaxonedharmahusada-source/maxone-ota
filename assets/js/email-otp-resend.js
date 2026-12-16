(()=>{
  const initialize=root=>{
    root.querySelectorAll('[data-email-otp-resend]').forEach(button=>{
      if(button.dataset.emailOtpResendInitialized==='true')return;
      button.dataset.emailOtpResendInitialized='true';
      let seconds=Math.max(0,Number(button.dataset.waitSeconds)||0);
      const resendLabel=button.dataset.resendLabel||button.textContent;
      const waitTemplate=button.dataset.waitTemplate||'{time}';
      const formatTime=value=>{
        const hours=Math.floor(value/3600);
        const minutes=Math.floor((value%3600)/60);
        const remainingSeconds=value%60;
        const parts=[hours,minutes,remainingSeconds].map(part=>String(part).padStart(2,'0'));
        return hours>0?parts.join(':'):parts.slice(1).join(':');
      };
      const render=()=>{
        button.disabled=seconds>0;
        button.textContent=seconds>0
          ?waitTemplate.replace('{time}',formatTime(seconds))
          :resendLabel;
      };
      render();
      if(seconds>0){
        const timer=setInterval(()=>{
          seconds=Math.max(0,seconds-1);
          render();
          if(seconds===0)clearInterval(timer);
        },1000);
      }
    });
  };
  window.maxoneInitializeEmailOtpResend=initialize;
  if(document.readyState==='loading'){
    document.addEventListener('DOMContentLoaded',()=>initialize(document),{once:true});
  }else{
    initialize(document);
  }
})();
