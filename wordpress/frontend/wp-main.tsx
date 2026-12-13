/**
 * Fyntix WordPress front-end entry.
 * Mirrors src/main.tsx (App) but attaches to server-rendered markup produced by the
 * fyntix/app block instead of fetching page JSON. All behaviour comes from the original
 * modules (motion.ts, content.tsx, chrome.tsx, privacy.tsx, particles.ts) unchanged.
 */
import { useCallback, useEffect, useState } from 'react';
import { createRoot, hydrateRoot } from 'react-dom/client';
import gsap from 'gsap';
import { Navigation, VideoDialog, type Video } from '../../src/chrome';
import { CookieConsent } from '../../src/privacy';
import { connectContent } from '../../src/content';
import { backgroundFor, connectMotion, type ShowVideo } from '../../src/motion';
import './styles';

const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
const pathFor = (path: string) => path.replace(/\/+$/, '') || '/';

function viewport() {
  let width = 0;
  const update = () => {
    const root = document.documentElement;
    if (innerWidth !== width || !matchMedia('(pointer: coarse)').matches) { width = innerWidth; root.style.setProperty('--vv-stable-height', `${innerHeight}px`); }
    root.style.setProperty('--vv-offset-top', `${visualViewport?.offsetTop ?? 0}px`);
  };
  update(); window.addEventListener('resize', update); visualViewport?.addEventListener('resize', update); visualViewport?.addEventListener('scroll', update);
}
function jump(hash: string, smooth: boolean) {
  let id: string;
  try { id = decodeURIComponent(hash.slice(1)); } catch { return; }
  const node = document.getElementById(id); if (!node) return;
  const offset = location.pathname.replace(/\/+$/, '') === '/agent-run-websites' ? 72 : (innerWidth < 768 ? 5.5 : 7) * parseFloat(getComputedStyle(document.documentElement).fontSize);
  window.scrollTo({ top: scrollY + node.getBoundingClientRect().top - offset, behavior: smooth && !reduced() ? 'smooth' : 'instant' });
}
// Full page loads in WordPress; same-page hashes scroll like the original router.
function navigate(target: string) {
  const url = new URL(target, location.href);
  if (url.origin === location.origin && pathFor(url.pathname) === pathFor(location.pathname) && url.hash) { history.pushState({}, '', url.hash); jump(url.hash, true); return; }
  location.assign(url.href);
}

const app = document.getElementById('root');
if (app) {
  const navPath = app.dataset.navPath || '/';
  const scenePath = app.dataset.scenePath || '/';
  const main = document.getElementById('main-content') as HTMLElement;
  const background = document.getElementById('canvas-wrapper') as HTMLDivElement;
  const blur = app.querySelector<HTMLElement>('.scroll-top-blur-bar');
  const intro = scenePath === '/' && app.dataset.intro === '1' && !reduced();
  // same DOM as the original after boot: the route attributes are read once, then removed
  app.removeAttribute('data-nav-path'); app.removeAttribute('data-scene-path'); app.removeAttribute('data-intro');
  viewport();
  document.documentElement.classList.add('glass-liquid-enabled');
  background.removeAttribute('style'); // re-added by the style property below, as on the original
  background.style.backgroundColor = backgroundFor(scenePath);

  let showVideo: ShowVideo = () => {};
  let requestCookie = () => {};
  let setDarkNav: (v: boolean) => void = () => {};

  // Navigation is server-rendered by PHP from the same component and hydrated here.
  function Nav() {
    const [isIntro, setIntro] = useState(intro);
    const [dark, setDark] = useState(['/feed', '/feed/press', '/brand', '/agent-run-websites'].includes(scenePath));
    useEffect(() => { setDarkNav = setDark; }, []);
    useEffect(() => { if (isIntro) { const t = setTimeout(() => setIntro(false), 1960); return () => clearTimeout(t); } }, [isIntro]);
    return <Navigation path={navPath} dark={dark} intro={isIntro} navigate={navigate} />;
  }
  function Overlays() {
    const [cookie, setCookie] = useState(0);
    const [video, setVideo] = useState<Video>();
    const open = useCallback<ShowVideo>((item) => setVideo(item), []);
    useEffect(() => { showVideo = open; requestCookie = () => setCookie((n) => n + 1); }, [open]);
    return <>
      <CookieConsent request={cookie} />
      {video && <VideoDialog {...video} close={() => { video.onClose?.(); setVideo(undefined); }} />}
    </>;
  }
  const navRoot = document.getElementById('fyntix-nav-root');
  if (navRoot) {
    if (navRoot.firstElementChild) hydrateRoot(navRoot, <Nav />, { onRecoverableError: () => {} });
    else createRoot(navRoot).render(<Nav />);
  }
  const overlayRoot = document.getElementById('fyntix-overlay-root');
  if (overlayRoot) createRoot(overlayRoot).render(<Overlays />);

  connectContent(main, () => requestCookie(), (v) => showVideo(v));
  connectMotion(main, background, scenePath, intro, (v) => setDarkNav(v), (v) => showVideo(v));

  const updateBlur = () => { if (blur) blur.style.opacity = String(Math.min(1, scrollY / (2 * parseFloat(getComputedStyle(document.documentElement).fontSize)))); };
  updateBlur(); window.addEventListener('scroll', updateBlur, { passive: true });
  if (location.hash) { jump(location.hash, false); void document.fonts.ready.then(() => jump(location.hash, false)); }
  // Same-page anchor links behave like the original client router.
  document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey || !(event.target instanceof Element)) return;
    const link = event.target.closest<HTMLAnchorElement>('a[href^="#"]');
    if (!link) return;
    event.preventDefault(); navigate(link.href);
  });
  // Forms: the original preview only shows "cannot send"; in WordPress they post to
  // the fyntix/v1/enquiry REST endpoint (capture phase, before content.tsx's handler).
  type Field = HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;
  const status = (host: HTMLElement, text: string, error = false) => {
    let message = host.querySelector<HTMLElement>(':scope > [data-replica-status]');
    if (!text) { message?.remove(); return; }
    if (!message) { message = document.createElement('p'); message.dataset.replicaStatus = ''; message.setAttribute('role', 'status'); host.append(message); }
    message.className = 'text-sm ' + (error ? 'text-ember' : 'text-haze-800'); message.textContent = text;
  };
  // Required fields must hold more than whitespace (native "required" accepts "   ").
  const isTextual = (el: Element): el is Field => (el instanceof HTMLInputElement && !['file', 'hidden', 'checkbox', 'radio', 'submit', 'button'].includes(el.type)) || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement;
  const checkWhitespace = (el: Field) => {
    if (el.required && el.value !== '' && el.value.trim() === '') el.setCustomValidity('Please fill out this field.');
  };
  const clearCustom = (event: Event) => { if (event.target instanceof Element && isTextual(event.target)) event.target.setCustomValidity(''); };
  document.addEventListener('input', clearCustom, true);
  document.addEventListener('change', clearCustom, true);

  // Success toast: dark Fyntix surface, bottom-right, auto-dismisses after 5s.
  let toast: HTMLElement | null = null;
  let toastTimer = 0;
  const hideToast = () => {
    window.clearTimeout(toastTimer);
    const el = toast; toast = null;
    if (!el) return;
    el.classList.remove('is-visible');
    window.setTimeout(() => el.remove(), reduced() ? 0 : 320);
  };
  const showToast = (text: string) => {
    hideToast();
    document.querySelectorAll('.fyntix-form-toast').forEach((el) => el.remove());
    const el = document.createElement('div');
    el.className = 'fyntix-form-toast'; el.setAttribute('role', 'status'); el.setAttribute('aria-live', 'polite');
    const icon = document.createElement('span'); icon.className = 'fyntix-form-toast__icon'; icon.setAttribute('aria-hidden', 'true');
    icon.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
    const msg = document.createElement('p'); msg.className = 'fyntix-form-toast__text'; msg.textContent = text;
    const close = document.createElement('button'); close.type = 'button'; close.className = 'fyntix-form-toast__close'; close.setAttribute('aria-label', 'Dismiss'); close.innerHTML = '&times;';
    close.addEventListener('click', hideToast);
    el.append(icon, msg, close); document.body.append(el); toast = el;
    requestAnimationFrame(() => requestAnimationFrame(() => { if (toast === el) el.classList.add('is-visible'); }));
    toastTimer = window.setTimeout(hideToast, 5000);
  };

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !main.contains(form)) return;
    event.preventDefault(); event.stopImmediatePropagation();
    const fields = Array.from(form.querySelectorAll<HTMLElement>('input, textarea, select')).filter(isTextual);
    fields.forEach((el) => { el.setCustomValidity(''); checkWhitespace(el); });
    if (!form.reportValidity()) return;
    const button = form.querySelector<HTMLButtonElement>('[type=submit]');
    const host = button?.parentElement ?? form;
    const first = form.querySelector<HTMLInputElement>('input[name=firstname][id]');
    const data = new FormData(form);
    for (const el of fields) if (el.name) data.set(el.name, el.value.trim());
    data.set('form', first ? first.id.replace(/-first-name$/, '') : '');
    data.set('page', location.href);
    const file = form.querySelector<HTMLInputElement>('input[type=file]')?.files?.[0];
    if (file) data.set('attachment', file);
    const endpoint = (window as unknown as { __FYNTIX_ENQUIRY__?: string }).__FYNTIX_ENQUIRY__ || '/wp-json/fyntix/v1/enquiry';
    if (button) button.disabled = true;
    status(host, 'Sending…');
    fetch(endpoint, { method: 'POST', body: data, credentials: 'same-origin' })
      .then(async (response) => { const body = await response.json().catch(() => ({})) as { ok?: boolean; message?: string }; return { ok: response.ok && body.ok === true, message: body.message }; })
      .then(({ ok, message }) => {
        if (!ok) { status(host, message || 'Something went wrong. Please try again.', true); return; }
        // Clear the form completely: values, selects back to their placeholder,
        // attachments (and their filename / Remove label), inline status and custom validity.
        form.reset();
        form.querySelectorAll<HTMLSelectElement>('select').forEach((select) => {
          if (select.hasAttribute('data-empty')) select.setAttribute('data-empty', String(select.value === ''));
        });
        form.querySelectorAll<HTMLInputElement>('input[type=file]').forEach((input) => { input.value = ''; input.dispatchEvent(new Event('change', { bubbles: true })); });
        fields.forEach((el) => el.setCustomValidity(''));
        status(host, '');
        showToast(message || "Thanks, your message has been sent. We'll be in touch shortly.");
      })
      .catch(() => status(host, 'Something went wrong. Please check your connection and try again.', true))
      .finally(() => { if (button) button.disabled = false; });
  }, true);
  void gsap; // keep gsap in the shared bundle for view code
}
