(function () {
  const menuBtn = document.getElementById('adminMenuBtn');
  const sidebar = document.getElementById('adminSidebar');
  const backdrop = document.getElementById('adminSidebarBackdrop');

  if (menuBtn && sidebar && backdrop) {
    function closeSidebar() {
      sidebar.classList.remove('is-open');
      backdrop.classList.remove('is-visible');
    }

    function openSidebar() {
      sidebar.classList.add('is-open');
      backdrop.classList.add('is-visible');
    }

    menuBtn.addEventListener('click', () => {
      sidebar.classList.contains('is-open') ? closeSidebar() : openSidebar();
    });

    backdrop.addEventListener('click', closeSidebar);

    window.addEventListener('resize', () => {
      if (window.innerWidth > 960) closeSidebar();
    });
  }

  const themeToggle = document.getElementById('adminThemeToggle');
  if (themeToggle) {
    const order = ['light', 'dark', 'colored'];
    themeToggle.addEventListener('click', () => {
      const root = document.documentElement;
      const current = root.getAttribute('data-theme') || 'light';
      const next = order[(order.indexOf(current) + 1) % order.length];
      if (next === 'light') {
        root.removeAttribute('data-theme');
      } else {
        root.setAttribute('data-theme', next);
      }
      try { localStorage.setItem('admin-theme', next); } catch (e) {}
    });
  }

  // Install-as-app button: Chrome/Edge/Android fire beforeinstallprompt, so
  // we hold onto that event and trigger it on click. iOS Safari never fires
  // it — there's no native prompt — so we show it anyway and, if tapped
  // without a captured event, explain the manual "Add to Home Screen" steps.
  const installBtn = document.getElementById('adminInstallBtn');
  if (installBtn) {
    const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);
    let deferredPrompt = null;

    if (!isStandalone) {
      if (isIos) {
        installBtn.style.display = 'inline-block';
      }

      window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt = e;
        installBtn.style.display = 'inline-block';
      });
    }

    installBtn.addEventListener('click', async () => {
      if (deferredPrompt) {
        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        installBtn.style.display = 'none';
        return;
      }

      if (isIos) {
        alert('To install: tap the Share icon in Safari, then "Add to Home Screen".');
        return;
      }

      alert('Open this page in Chrome or Edge to install it as an app.');
    });

    window.addEventListener('appinstalled', () => {
      installBtn.style.display = 'none';
      deferredPrompt = null;
    });
  }
})();
