(() => {
  const supportedLanguages = new Set(['id', 'en', 'zh', 'th', 'ja']);
  const googleLanguage = language => language === 'th' || language === 'ja' ? language : 'id';
  let pendingTargetLanguage = null;
  const applyWidgetLanguage = targetLanguage => {
    const selector = document.querySelector('.goog-te-combo');
    if (!selector) return false;
    pendingTargetLanguage = null;
    selector.value = targetLanguage;
    selector.dispatchEvent(new Event('change'));
    return true;
  };
  const setLanguage = language => {
    if (!supportedLanguages.has(language)) return false;
    const targetLanguage = googleLanguage(language);
    document.cookie = `googtrans=/id/${targetLanguage};path=/;max-age=31536000;SameSite=Lax`;
    document.cookie = `maxone-language=${language};path=/;max-age=31536000;SameSite=Lax`;
    document.documentElement.lang = targetLanguage;
    document.querySelectorAll('[data-google-language]').forEach(button => {
      button.setAttribute('aria-pressed', String(button.dataset.googleLanguage === language));
    });
    pendingTargetLanguage = targetLanguage;
    applyWidgetLanguage(targetLanguage);
    return true;
  };

  window.maxoneSetGoogleLanguage = setLanguage;
  const languageCookie = document.cookie.split(';').map(value => value.trim())
    .find(value => value.startsWith('maxone-language='));
  const currentLanguage = languageCookie?.split('=')[1];
  const currentWidgetLanguage = ['th', 'ja'].includes(currentLanguage) ? currentLanguage : 'id';
  document.querySelectorAll('[data-google-language]').forEach(button => {
    button.setAttribute('aria-pressed', String(button.dataset.googleLanguage === currentWidgetLanguage));
  });
  document.querySelectorAll('[data-google-language]').forEach(button => {
    button.addEventListener('click', () => {
      window.scrollTo(0, 0);
      setLanguage(button.dataset.googleLanguage);
    });
  });

  if (['th', 'ja'].includes(document.documentElement.lang)) {
    setLanguage(document.documentElement.lang);
  }

  window.googleTranslateElementInit = () => {
    const widget = document.getElementById('google_translate_element');
    if (!widget || !window.google?.translate?.TranslateElement) return;
    new window.google.translate.TranslateElement({
      pageLanguage: 'id',
      includedLanguages: 'id,th,ja',
      autoDisplay: false
    }, widget.id);
    const targetLanguage = pendingTargetLanguage
      || (['th', 'ja'].includes(document.documentElement.lang) ? document.documentElement.lang : null);
    if (!targetLanguage) return;
    let attempts = 0;
    const applyPendingLanguage = () => {
      if (applyWidgetLanguage(targetLanguage)) return;
      if (attempts++ < 20) {
        window.setTimeout(applyPendingLanguage, 100);
      } else {
        console.error('Google Translate could not initialize its language selector.');
      }
    };
    applyPendingLanguage();
  };

  const script = document.createElement('script');
  script.src = 'https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit';
  script.async = true;
  script.onerror = () => console.error('Google Translate could not be loaded.');
  document.head.appendChild(script);
})();
