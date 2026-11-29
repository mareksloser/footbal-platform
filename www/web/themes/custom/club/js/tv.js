/**
 * @file
 * Obrazovka do klubovny (/tv): střídání snímků, hodiny, obnovení dat,
 * zákaz uspání obrazovky. Bez závislostí, aby běžel i v prohlížeči televize.
 */
((Drupal, once) => {
  'use strict';

  const SLIDE_SECONDS = 15;
  const RELOAD_MINUTES = 5;

  Drupal.behaviors.clubTv = {
    attach(context) {
      once('club-tv', '[data-club-tv]', context).forEach((screen) => {
        const slides = [...screen.querySelectorAll('[data-tv-slide]')];
        const dotsBox = screen.querySelector('[data-tv-dots]');
        const startedAt = Date.now();
        let index = 0;

        // Ukazatel: jedna položka na skupinu po sobě jdoucích snímků se stejným popiskem
        // (např. 3× Aktuality = jedna položka).
        const groups = [];
        slides.forEach((slide, i) => {
          const label = slide.dataset.tvLabel || '';
          if (!groups.length || groups[groups.length - 1].label !== label) {
            groups.push({ label, from: i });
          }
          slide.dataset.tvGroup = String(groups.length - 1);
        });
        const dots = groups.map((g) => {
          const el = document.createElement('span');
          el.className = 'club-tv-dot';
          el.innerHTML = '<span class="club-tv-dot__bar"></span><span></span>';
          el.lastChild.textContent = g.label;
          dotsBox?.appendChild(el);
          return el;
        });

        // Obsah s [data-tv-fit] (tabulky) zmenší písmo, dokud se nevejde.
        const fit = (slide) => slide.querySelectorAll('[data-tv-fit]').forEach((box) => {
          box.style.fontSize = '';
          let size = parseFloat(getComputedStyle(box).fontSize);
          const min = size * 0.5;
          while (box.scrollHeight > box.clientHeight + 1 && size > min) {
            size *= 0.94;
            box.style.fontSize = `${size}px`;
          }
        });

        const show = (i) => {
          slides.forEach((s, n) => { s.hidden = n !== i; });
          if (slides[i]) fit(slides[i]);
          const group = Number(slides[i]?.dataset.tvGroup ?? 0);
          dots.forEach((d, n) => d.classList.toggle('is-active', n === group));
        };

        // Obnovení dat: na konci kola snímků, jen když je server dostupný –
        // při výpadku sítě zůstane poslední stav.
        const reloadIfDue = () => {
          if (Date.now() - startedAt < RELOAD_MINUTES * 60000 || !navigator.onLine) return false;
          fetch(window.location.href, { method: 'HEAD', cache: 'no-store' })
            .then((r) => { if (r.ok) window.location.reload(); })
            .catch(() => {});
          return true;
        };

        if (slides.length) {
          show(0);
          if (slides.length > 1) {
            setInterval(() => {
              index = (index + 1) % slides.length;
              if (index === 0 && reloadIfDue()) return;
              show(index);
            }, SLIDE_SECONDS * 1000);
          }
        }
        // Jen jeden snímek: obnovovat podle času.
        if (slides.length <= 1) setInterval(reloadIfDue, 60000);

        // Hodiny a datum (čas zařízení – fungují i bez sítě).
        const clock = screen.querySelector('[data-tv-clock]');
        const date = screen.querySelector('[data-tv-date]');
        const timeFmt = new Intl.DateTimeFormat('cs-CZ', { hour: '2-digit', minute: '2-digit' });
        const dateFmt = new Intl.DateTimeFormat('cs-CZ', { weekday: 'long', day: 'numeric', month: 'long' });
        const tick = () => {
          const now = new Date();
          if (clock) clock.textContent = timeFmt.format(now);
          if (date) date.textContent = dateFmt.format(now);
        };
        tick();
        setInterval(tick, 10000);

        // Nenechat televizi/počítač uspat obrazovku (kde to prohlížeč umí).
        const keepAwake = () => navigator.wakeLock?.request('screen').catch(() => {});
        keepAwake();
        document.addEventListener('visibilitychange', () => {
          if (document.visibilityState === 'visible') keepAwake();
        });

        // Klik / OK na ovladači = celá obrazovka (prohlížeče to vyžadují po akci uživatele).
        document.addEventListener('click', () => {
          if (!document.fullscreenElement) document.documentElement.requestFullscreen?.().catch(() => {});
        });
      });
    },
  };
})(Drupal, once);
