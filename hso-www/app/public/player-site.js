(() => {
  'use strict';

  const root = document.body;
  if (!root.classList.contains('public-site')) return;

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)');
  const motionKey = 'hso.player.motion';
  const motionButtons = document.querySelectorAll('[data-public-motion]');
  const scenes = new Set(document.querySelectorAll('[data-motion-scene]'));
  const onScreen = new Set();
  const visual = document.querySelector('[data-tilt-art]');
  const artwork = visual?.querySelector('.hero-art');

  let savedMotion = null;
  try {
    const setting = localStorage.getItem(motionKey);
    if (setting === 'full' || setting === 'off') savedMotion = setting;
  } catch (_) {}

  let motion = savedMotion ?? (reducedMotion.matches ? 'off' : 'full');
  let artworkBounds = null;
  let tiltFrame = null;
  let pointerX = 0;
  let pointerY = 0;

  function resetArtwork() {
    if (tiltFrame !== null) cancelAnimationFrame(tiltFrame);
    tiltFrame = null;
    if (!artworkBounds) return;

    artworkBounds = null;
    visual.classList.remove('is-tracking');
    artwork.style.removeProperty('--art-rotate-x');
    artwork.style.removeProperty('--art-rotate-y');
  }

  function syncScenes() {
    for (const scene of scenes) {
      const running = motion === 'full' && !document.hidden && onScreen.has(scene);
      scene.classList.toggle('is-running', running);
    }
    if (visual && !visual.classList.contains('is-running')) resetArtwork();
  }

  function applyMotion() {
    const enabled = motion === 'full';
    root.dataset.motion = motion;
    document.documentElement.classList.toggle('player-no-motion', !enabled);

    for (const button of motionButtons) {
      button.hidden = false;
      button.setAttribute('aria-pressed', String(enabled));
      button.setAttribute('aria-label', 'Hiệu ứng chuyển động');
      button.querySelector('span').textContent = enabled ? 'Hiệu ứng: Bật' : 'Hiệu ứng: Tắt';
    }

    if (!enabled) {
      root.querySelectorAll('.press-wave').forEach(wave => wave.remove());
      root.querySelectorAll('[data-reveal].is-revealed').forEach(group => group.classList.remove('is-revealed'));
    }
    syncScenes();
  }

  document.documentElement.classList.add('player-document');
  applyMotion();

  for (const button of motionButtons) {
    button.addEventListener('click', () => {
      motion = motion === 'full' ? 'off' : 'full';
      savedMotion = motion;
      try {
        localStorage.setItem(motionKey, motion);
      } catch (_) {}
      applyMotion();
    });
  }

  reducedMotion.addEventListener?.('change', () => {
    if (savedMotion !== null) return;
    motion = reducedMotion.matches ? 'off' : 'full';
    applyMotion();
  });

  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(entries => {
      for (const { target, isIntersecting } of entries) {
        if (scenes.has(target)) {
          if (isIntersecting) onScreen.add(target);
          else onScreen.delete(target);
        }
        if (isIntersecting && target.hasAttribute('data-reveal')) {
          if (motion === 'full' && !document.hidden) target.classList.add('is-revealed');
          observer.unobserve(target);
        }
      }
      syncScenes();
    }, { threshold: .07 });

    scenes.forEach(scene => observer.observe(scene));
    document.querySelectorAll('[data-reveal]').forEach(group => observer.observe(group));
  }

  document.addEventListener('visibilitychange', syncScenes);
  window.addEventListener('pageshow', syncScenes);

  if (artwork) {
    visual.addEventListener('pointermove', event => {
      if (event.pointerType !== 'mouse' || !finePointer.matches || !visual.classList.contains('is-running')) return;
      if (!artworkBounds) {
        artworkBounds = visual.getBoundingClientRect();
        visual.classList.add('is-tracking');
      }
      pointerX = event.clientX;
      pointerY = event.clientY;
      if (tiltFrame !== null) return;

      tiltFrame = requestAnimationFrame(() => {
        tiltFrame = null;
        const { left, top, width, height } = artworkBounds;
        if (!width || !height) return;
        const x = Math.max(0, Math.min(1, (pointerX - left) / width));
        const y = Math.max(0, Math.min(1, (pointerY - top) / height));
        artwork.style.setProperty('--art-rotate-x', ((.5 - y) * 9).toFixed(2) + 'deg');
        artwork.style.setProperty('--art-rotate-y', ((x - .5) * 12).toFixed(2) + 'deg');
      });
    }, { passive: true });

    visual.addEventListener('pointerleave', resetArtwork);
    visual.addEventListener('pointercancel', resetArtwork);
    window.addEventListener('resize', resetArtwork);
    finePointer.addEventListener?.('change', resetArtwork);
  }

  const pressable = 'button, .btn, .game-nav a, .service-rail > a';

  function showPress(control, point) {
    if (motion !== 'full' || control.disabled || control.getAttribute('aria-disabled') === 'true') return;
    const { left, top, width, height } = control.getBoundingClientRect();
    if (!width || !height) return;

    const x = point ? Math.max(0, Math.min(width, point.clientX - left)) : width / 2;
    const y = point ? Math.max(0, Math.min(height, point.clientY - top)) : height / 2;
    const diameter = 2 * Math.hypot(Math.max(x, width - x), Math.max(y, height - y)) + 8;
    control.querySelector(':scope > .press-wave')?.remove();

    const wave = document.createElement('span');
    wave.className = 'press-wave';
    wave.setAttribute('aria-hidden', 'true');
    wave.style.left = (x / width * 100) + '%';
    wave.style.top = (y / height * 100) + '%';
    wave.style.width = wave.style.height = diameter + 'px';
    const removeWave = () => wave.remove();
    wave.addEventListener('animationend', removeWave, { once: true });
    wave.addEventListener('animationcancel', removeWave, { once: true });
    control.append(wave);
  }

  root.addEventListener('pointerdown', event => {
    if (event.button !== 0 || !event.isPrimary) return;
    const control = event.target.closest(pressable);
    if (control) showPress(control, event);
  }, { passive: true });

  root.addEventListener('keydown', event => {
    if (event.repeat || (event.key !== 'Enter' && event.key !== ' ')) return;
    const control = event.target.closest(pressable);
    if (!control || (event.key === ' ' && control.tagName !== 'BUTTON')) return;
    showPress(control);
  });

  document.querySelectorAll('[data-toggle-password]').forEach(button => {
    const input = document.getElementById(button.dataset.togglePassword);
    if (!input) return;

    button.hidden = false;
    button.addEventListener('click', () => {
      const visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      button.classList.toggle('is-visible', visible);
      button.setAttribute('aria-pressed', String(visible));
      button.setAttribute('aria-label', visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
    });
  });

  document.querySelectorAll('form[data-account-form]').forEach(form => {
    const submit = form.querySelector('button[type="submit"]');
    const label = submit?.querySelector('[data-submit-label]');
    const original = label?.textContent;
    const password = form.querySelector('[name="password"]');
    const confirm = form.querySelector('[name="confirm"]');

    if (password && confirm) {
      const match = () => {
        const matches = confirm.value === '' || confirm.value === password.value;
        confirm.setCustomValidity(matches ? '' : 'Hai mật khẩu chưa khớp.');
      };
      password.addEventListener('input', match);
      confirm.addEventListener('input', match);
    }

    form.addEventListener('submit', event => {
      if (event.defaultPrevented) return;
      if (form.dataset.pending === '1') {
        event.preventDefault();
        return;
      }

      form.dataset.pending = '1';
      submit?.setAttribute('aria-busy', 'true');
      submit?.setAttribute('aria-disabled', 'true');
      if (label) label.textContent = form.dataset.loadingText || 'Đang xử lý…';
    });

    window.addEventListener('pageshow', () => {
      delete form.dataset.pending;
      submit?.removeAttribute('aria-busy');
      submit?.removeAttribute('aria-disabled');
      if (label) label.textContent = original;
    });
  });

  const toast = document.querySelector('[data-site-toast]');
  let toastTimer;
  function announce(message) {
    if (!toast) return;
    clearTimeout(toastTimer);
    toast.textContent = message;
    toast.classList.add('is-visible');
    toastTimer = setTimeout(() => toast.classList.remove('is-visible'), 2600);
  }

  document.querySelectorAll('[data-copy-code]').forEach(button => {
    button.addEventListener('click', async () => {
      const code = button.dataset.copyCode;
      try {
        if (navigator.clipboard && window.isSecureContext) {
          await navigator.clipboard.writeText(code);
        } else {
          const field = document.createElement('textarea');
          field.value = code;
          field.className = 'clipboard-fallback';
          field.setAttribute('readonly', '');
          field.setAttribute('aria-hidden', 'true');
          root.append(field);
          field.select();
          try {
            if (!document.execCommand('copy')) throw new Error('Clipboard unavailable');
          } finally {
            field.remove();
            button.focus({ preventScroll: true });
          }
        }
        announce('Đã sao chép giftcode ' + code);
      } catch (_) {
        announce('Chọn mã để sao chép thủ công.');
      }
    });
  });

  const device = navigator.userAgent || '';
  let platform = '';
  if (/android/i.test(device)) platform = 'android';
  else if (/iPhone|iPad|iPod/i.test(device) || (/Macintosh/i.test(device) && navigator.maxTouchPoints > 1)) platform = 'ios';
  else if (/Windows/i.test(device)) platform = 'pc';

  if (platform) {
    const preferred = document.querySelector('[data-platform="' + platform + '"]');
    if (preferred) {
      preferred.classList.add('is-recommended');
      const marker = preferred.querySelector('.platform-match');
      if (marker) marker.hidden = false;
      const hint = document.querySelector('[data-platform-hint]');
      if (hint) {
        hint.querySelector('span').textContent = 'Gợi ý cho thiết bị: ' + preferred.querySelector('h3').textContent;
        hint.hidden = false;
      }
    }
  }
})();
