(function () {
  const menuBtn = document.getElementById('adminMenuBtn');
  const sidebar = document.getElementById('adminSidebar');
  const backdrop = document.getElementById('adminSidebarBackdrop');

  if (menuBtn && sidebar && backdrop) {
    function closeSidebar() {
      menuBtn.setAttribute('aria-expanded','false');
      sidebar.classList.remove('is-open');
      backdrop.classList.remove('is-visible');
    }

    function openSidebar() {
      menuBtn.setAttribute('aria-expanded','true');
      sidebar.classList.add('is-open');
      backdrop.classList.add('is-visible');
    }

    menuBtn.addEventListener('click', () => {
      sidebar.classList.contains('is-open') ? closeSidebar() : openSidebar();
    });

    backdrop.addEventListener('click', closeSidebar);
    document.addEventListener('keydown',event => {
      if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
        closeSidebar();
        menuBtn.focus();
      }
    });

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

(() => {
  const bell = document.getElementById('inboxBell');
  if (!bell) return;
  const badge = bell.querySelector('.badge');
  const stack = document.createElement('div');
  stack.className = 'inbox-toasts';
  stack.setAttribute('role','status');
  document.body.append(stack);
  let latest = Number(bell.dataset.latest);
  let loading = false;

  async function refresh() {
    if (loading || document.hidden) return;
    loading = true;
    try {
      const response = await fetch('/admin/notifications/poll?since=' + latest, {cache:'no-store'});
      if (!response.ok || response.redirected) return;
      const data = await response.json();
      if (String(data.account) !== bell.dataset.account) return;
      badge.hidden = !data.unread;
      badge.textContent = data.unread;
      bell.setAttribute('aria-label', 'Notifications, ' + data.unread + ' unread');
      latest = Math.max(latest,data.latest);
      for (const item of data.items) {
        const link = document.createElement('a');
        link.href = bell.href;
        const author = document.createElement('strong');
        author.textContent = item.sender_name;
        link.append(author,document.createTextNode(item.message));
        stack.prepend(link);
        setTimeout(() => link.remove(),8000);
      }
      const refreshLink = document.getElementById('inboxRefresh');
      if (refreshLink && data.items.length) refreshLink.hidden = false;
    } catch {
      // Retain the last count during a connection interruption.
    } finally {
      loading = false;
    }
  }
  setInterval(refresh,15000);
  document.addEventListener('visibilitychange',refresh);
  window.addEventListener('pageshow',event => { if (event.persisted) refresh(); });
})();

// Only index links rendered for this account. Search input never becomes a URL.
(() => {
  const dialog = document.getElementById('pageFinder');
  if (!dialog) return;
  const trigger = document.getElementById('pageSearch');
  const input = document.getElementById('findQuery');
  const results = document.getElementById('findResults');
  const aliases = {
    dashboard:'home overview main',
    bookings:'book ticket tickets sell seat seats reservation passenger walk in',
    'travel-list':'passengers manifest tickets boarding check out departures',
    'parcels/send':'send parcel courier waybill register package',
    'parcels/receive':'receive parcel arrival check in',
    'parcels/waiting':'release parcel collect pickup waiting',
    parcels:'parcel records tracking history',
    'passenger-sms':'bulk sms passengers travelling traveling active send message text customers alert broadcast',
    'staff/sms':'send staff text sms employees bulk message team',
    notifications:'alerts messages inbox notify staff announcement',
    profile:'change edit picture photo avatar account',
    'my-expenses':'record add expenses spending history',
    'extra-sales':'cargo upgrade luggage voucher income',
    finances:'money collections office payment expenses banking',
    'printer-setup':'print receipt setup',
    'conductor/trips':'bus manifest boarding',
    reports:'sales report payments',
    customers:'passenger directory contacts phone',
    website:'homepage edit hero logo image banner',
    fleet:'vehicle coach buses',
    staff:'employees personnel'
  };
  const normalize = text => text.toLowerCase().replace(/m-pesa/g,'mpesa').replace(/[^\p{L}\p{N}]+/gu,' ').trim();
  const pages = new Map();
  function add(url,label,group,keywords='') {
    const key = url.slice('/admin/'.length);
    if (pages.has(key)) return;
    const name = normalize(label);
    pages.set(key,{url,label,group,name,words:name.split(' '),aliases:normalize(keywords || aliases[key] || '').split(' ')});
  }
  let group = '';
  for (const el of document.querySelectorAll('#adminSidebar .admin-nav > *')) {
    if (el.classList.contains('admin-nav-group-title')) group = el.textContent.trim();
    if (el.matches('a[href^="/admin/"]')) add(el.getAttribute('href'),el.textContent.trim(),group);
  }
  const subpage = (parent,suffix,label,keywords) => {
    if (pages.has(parent)) add('/admin/'+parent+suffix,label,pages.get(parent).label,keywords);
  };
  subpage('website','?section=blog','Blog','article post news');
  subpage('website','?section=services','Services','prices offers');
  subpage('fleet','/create','Add bus','create vehicle');
  subpage('users','/create','Create account','add user login');
  subpage('staff','/create','Add staff','new employee');
  subpage('sms-templates','/test','Test SMS','test message');
  if (pages.has('reports') && pages.has('finances')) {
    subpage('reports','?tab=sales_collection','Sales collection','collect funds approve expenses handover');
    subpage('reports','?tab=expenses','Expense history','expense records costs');
    subpage('reports','?tab=finance','Finance report','excel payments');
    subpage('reports','?tab=daily','Daily user sales','daily sales report');
    subpage('reports','?tab=parcels_manifest','Parcel manifest','parcels report');
  }
  const stopWords = new Set('a an the i my to want would like can how do where is please go open find show me see view take for of on in it'.split(' '));
  function score(page,query,terms) {
    let points = page.name === query ? 100 : 0;
    for (const term of terms) {
      const matches = word => word.startsWith(term) || (term.endsWith('s') && term.slice(0,-1)===word);
      if (page.words.includes(term)) points += 12;
      else if (page.words.some(matches)) points += 8;
      else if (page.aliases.some(matches)) points += 5;
      else if (term.length>=3 && page.name.includes(term)) points += 2;
      else return -1;
    }
    return points;
  }
  let index = 0;
  function select(n) {
    const links = results.children;
    if (!links.length) return;
    index = (n+links.length)%links.length;
    for (const link of links) link.setAttribute('aria-selected',String(link===links[index]));
    input.setAttribute('aria-activedescendant',links[index].id);
    links[index].scrollIntoView({block:'nearest'});
  }
  function render() {
    const query = normalize(input.value);
    const terms = query.split(' ').filter(word=>word && !stopWords.has(word));
    const choices = [...pages.values()].map(page=>({page,rank:score(page,query,terms)}))
      .filter(item=>item.rank>=0).sort((a,b)=>b.rank-a.rank);
    results.replaceChildren();
    input.removeAttribute('aria-activedescendant');
    document.getElementById('findEmpty').hidden = choices.length>0;
    choices.forEach(({page},i)=>{
      const link = document.createElement('a');
      link.id='pageChoice'+i;
      link.href=page.url;
      link.setAttribute('role','option');
      link.tabIndex=-1;
      link.textContent=page.label;
      const context = document.createElement('span');
      context.textContent=page.group+'  →';
      link.append(context);
      results.append(link);
    });
    select(0);
  }
  function open() {
    if (dialog.open) return;
    input.value='';
    dialog.showModal();
    input.focus();
    render();
  }
  trigger.addEventListener('click',open);
  document.getElementById('findClose').addEventListener('click',()=>dialog.close());
  input.addEventListener('input',render);
  input.addEventListener('keydown',e=>{
    if (e.isComposing) return;
    if (e.key==='ArrowDown' || e.key==='ArrowUp') {
      e.preventDefault();
      select(index+(e.key==='ArrowDown'?1:-1));
    } else if (e.key==='Enter' && results.children[index]) {
      e.preventDefault();
      results.children[index].click();
    } else if (e.key==='Tab' && !e.shiftKey && input.value && results.children[index] && input.value!==results.children[index].firstChild.textContent) {
      e.preventDefault();
      input.value=results.children[index].firstChild.textContent;
      render();
    }
  });
  if (/Mac|iPhone|iPad/.test(navigator.platform)) trigger.querySelector('kbd').textContent='⌘ K';
  document.addEventListener('keydown',e=>{
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase()==='k') {
      e.preventDefault();
      open();
    }
  });
  window.addEventListener('pagehide',()=>dialog.close());
})();
