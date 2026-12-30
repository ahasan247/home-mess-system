(function () {
 'use strict';
 var script = document.querySelector('script[data-home-mess-pwa]');
 if (!script) return;

 var swUrl = script.getAttribute('data-sw-url');
 var scopeUrl = script.getAttribute('data-scope-url');
 if (!swUrl || !scopeUrl) return;
 var localhost = /^(localhost|127\.0\.0\.1)$/.test(location.hostname);
 if (!window.isSecureContext && !localhost) return;

 if ('serviceWorker' in navigator) {
  window.addEventListener('load', function () {
   navigator.serviceWorker.register(swUrl, {
    scope: new URL(scopeUrl, location.href).pathname,
    updateViaCache: 'none'
   }).catch(function () { /* App remains usable without service worker. */ });
  });
 }

 var target = document.querySelector('[data-install-target]');
 if (!target) return;
 var dismissed = false;
 try { dismissed = localStorage.getItem('home-mess-install-dismissed') === '1'; } catch (e) { /* Storage may be unavailable. */ }
 if (dismissed) return;
 if (window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) return;
 var deferred = null;
 var banner = null;

 function hide() { if (banner) banner.remove(); banner = null; }
 function dismiss() { try { localStorage.setItem('home-mess-install-dismissed','1'); } catch (e) {} hide(); }
 function show(ios) {
  if (banner) return;
  banner = document.createElement('aside');
  banner.className = 'hm-install-banner';
  banner.setAttribute('aria-label', 'Install Home Mess');

  var image = document.createElement('img');
  image.src = new URL('assets/icons/icon-192.png', scopeUrl).href;
  image.alt = ''; image.width = 40; image.height = 40;
  var label = document.createElement('span');
  label.textContent = ios
   ? 'On iPhone: tap Share, then Add to Home Screen.'
   : 'Install Home Mess on your home screen.';
  var install = document.createElement('button');
  install.type = 'button';
  install.textContent = ios ? 'Got it' : 'Install';
  install.addEventListener('click', function () {
   if (ios) { dismiss(); return; }
   if (!deferred) return;
   var event = deferred; deferred = null; hide(); event.prompt();
  });
  var close = document.createElement('button');
  close.type='button';close.className='hm-install-close';
  close.textContent='×';close.setAttribute('aria-label','Dismiss install suggestion');
  close.addEventListener('click', dismiss);
  banner.append(image,label,install,close);
  target.appendChild(banner);
 }

 window.addEventListener('beforeinstallprompt', function (event) {
  event.preventDefault(); deferred=event;show(false);
 });
 window.addEventListener('appinstalled', hide);

 var ios=/iPad|iPhone|iPod/.test(navigator.userAgent)
   || (navigator.platform==='MacIntel' && navigator.maxTouchPoints>1);
 if (ios) show(true);
}());
