(function () {
    'use strict';

    var sidebar = document.getElementById('hm-sidebar');
    var openButton = document.querySelector('[data-nav-open]');
    var closeButton = document.querySelector('[data-nav-close]');
    var backdrop = document.querySelector('[data-nav-backdrop]');
    if (!sidebar || !openButton || !closeButton || !backdrop) return;

    var mq = window.matchMedia('(max-width: 1024px)');
    var opened = false;

    function setOpen(value, restoreFocus) {
        opened = mq.matches && value;
        document.body.classList.toggle('hm-nav-open', opened);
        sidebar.inert = mq.matches && !opened;
        backdrop.hidden = !opened;
        openButton.setAttribute('aria-expanded', opened ? 'true' : 'false');
        if (opened) {
            closeButton.focus();
        } else if (restoreFocus) {
            openButton.focus();
        }
    }

    openButton.addEventListener('click', function () { setOpen(true, false); });
    closeButton.addEventListener('click', function () { setOpen(false, true); });
    backdrop.addEventListener('click', function () { setOpen(false, true); });

    sidebar.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', function () {
            if (mq.matches) setOpen(false, false);
        });
    });

    document.addEventListener('keydown', function (event) {
        if (!opened) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            setOpen(false, true);
        }
        if (event.key === 'Tab') {
            var focusable = Array.from(sidebar.querySelectorAll('a, button')).filter(function (el) {
                return !el.disabled && el.getClientRects().length > 0;
            });
            if (!focusable.length) return;
            var first = focusable[0];
            var last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault(); last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault(); first.focus();
            }
        }
    });

    if (mq.addEventListener) {
        mq.addEventListener('change', function () { setOpen(false, false); });
    } else {
        mq.addListener(function () { setOpen(false, false); });
    }
    setOpen(false, false);
}());
