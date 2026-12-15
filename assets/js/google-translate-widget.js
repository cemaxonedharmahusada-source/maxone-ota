(() => {
  const supportedLanguages = new Set(['id', 'en', 'zh', 'th', 'ja']);
  const googleLanguage = language => language === 'th' || language === 'ja' ? language : 'id';
  const setLanguage = language => {
    if (!supportedLanguages.has(language)) return false;
    const targetLanguage = googleLanguage(language);
    document.cookie = `googtrans=/id/${targetLanguage};path=/;max-age=31536000;SameSite=Lax`;
    document.cookie = `maxone-language=${language};path=/;max-age=31536000;SameSite=Lax`;
    document.documentElement.lang = targetLanguage;
    document.querySelectorAll('[data-google-language]').forEach(button => {
      button.setAttribute('aria-pressed', String(button.dataset.googleLanguage === language));
    });
    const selector = document.querySelector('.goog-te-combo');
    if (!selector || !['id', 'th', 'ja'].includes(targetLanguage)) return false;
    selector.value = targetLanguage;
    selector.dispatchEvent(new Event('change'));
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
      if (!setLanguage(button.dataset.googleLanguage)) window.location.reload();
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
  };

  const script = document.createElement('script');
  script.src = 'https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit';
  script.async = true;
  script.onerror = () => console.error('Google Translate could not be loaded.');
  document.head.appendChild(script);
})();
