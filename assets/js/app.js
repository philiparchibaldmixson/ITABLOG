/* ITABLOG — utilitários compartilhados entre site e painel */
(() => {
  'use strict';

  const doc = document;
  const root = doc.documentElement;
  const $ = (sel, ctx = doc) => ctx.querySelector(sel);
  const $$ = (sel, ctx = doc) => Array.from(ctx.querySelectorAll(sel));

  const ICONS = {
    success: '<path d="m5 12 5 5 9-10"/>',
    danger: '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17.5v.01"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5v.01"/>',
    close: '<path d="M18 6 6 18M6 6l12 12"/>'
  };
  const svg = (name, size = 18) =>
    `<svg class="icon" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name] || ICONS.info}</svg>`;

  const escapeHtml = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  /* ----- Avisos ----- */
  const dismiss = (toast) => {
    toast.classList.add('is-leaving');
    setTimeout(() => toast.remove(), 220);
  };
  const armToast = (toast, ms = 6000) => {
    const btn = $('.toast__close', toast);
    if (btn) btn.addEventListener('click', () => dismiss(toast));
    setTimeout(() => dismiss(toast), ms);
  };
  const toast = (message, type = 'success') => {
    let box = $('#toasts');
    if (!box) {
      box = doc.createElement('div');
      box.id = 'toasts';
      box.className = 'toasts';
      box.setAttribute('role', 'status');
      box.setAttribute('aria-live', 'polite');
      doc.body.appendChild(box);
    }
    const el = doc.createElement('div');
    el.className = `toast toast--${type}`;
    el.innerHTML = `${svg(type)}<span>${escapeHtml(message)}</span><button type="button" class="toast__close" aria-label="Fechar aviso">${svg('close', 16)}</button>`;
    box.appendChild(el);
    armToast(el);
  };
  $$('.toast').forEach((t) => armToast(t, 7000));

  /* ----- Tema claro/escuro ----- */
  $$('[data-theme-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('itb-theme', next); } catch (e) { /* armazenamento indisponível */ }
    });
  });

  /* ----- Menus suspensos ----- */
  const closeDropdowns = (except) => {
    $$('[data-dropdown]').forEach((dd) => {
      if (dd === except) return;
      const menu = $('.dropdown__menu', dd);
      const btn = $('[data-dropdown-toggle]', dd);
      if (menu && !menu.hidden) {
        menu.hidden = true;
        if (btn) btn.setAttribute('aria-expanded', 'false');
      }
    });
  };
  $$('[data-dropdown]').forEach((dd) => {
    const btn = $('[data-dropdown-toggle]', dd);
    const menu = $('.dropdown__menu', dd);
    if (!btn || !menu) return;
    btn.addEventListener('click', (ev) => {
      ev.stopPropagation();
      closeDropdowns(dd);
      menu.hidden = !menu.hidden;
      btn.setAttribute('aria-expanded', String(!menu.hidden));
    });
  });
  doc.addEventListener('click', (ev) => {
    if (!ev.target.closest('[data-dropdown]')) closeDropdowns();
  });

  /* ----- Janela de confirmação ----- */
  const confirmDialog = ({ title = 'Confirmar', text = '', ok = 'Confirmar', danger = false } = {}) =>
    new Promise((resolve) => {
      const last = doc.activeElement;
      const modal = doc.createElement('div');
      modal.className = 'modal';
      modal.innerHTML = `<div class="modal__dialog" role="alertdialog" aria-modal="true" aria-labelledby="cf-title" aria-describedby="cf-text">
        <h2 class="modal__title" id="cf-title">${escapeHtml(title)}</h2>
        <p class="modal__text" id="cf-text">${escapeHtml(text)}</p>
        <div class="modal__actions"><button type="button" class="btn btn--ghost" data-no>Cancelar</button>
        <button type="button" class="btn ${danger ? 'btn--danger' : 'btn--primary'}" data-yes>${escapeHtml(ok)}</button></div></div>`;
      const done = (value) => {
        doc.removeEventListener('keydown', onKey, true);
        modal.remove();
        if (last && last.focus) last.focus();
        resolve(value);
      };
      const onKey = (ev) => {
        if (ev.key === 'Escape') { ev.stopPropagation(); done(false); }
        if (ev.key === 'Tab') {
          const items = $$('button', modal);
          const i = items.indexOf(doc.activeElement);
          ev.preventDefault();
          items[(i + (ev.shiftKey ? items.length - 1 : 1)) % items.length].focus();
        }
      };
      modal.addEventListener('click', (ev) => { if (ev.target === modal) done(false); });
      $('[data-no]', modal).addEventListener('click', () => done(false));
      $('[data-yes]', modal).addEventListener('click', () => done(true));
      doc.addEventListener('keydown', onKey, true);
      doc.body.appendChild(modal);
      $('[data-no]', modal).focus();
    });

  // Formulários e botões com data-confirm pedem confirmação antes de enviar.
  doc.addEventListener('submit', (ev) => {
    const form = ev.target;
    const trigger = ev.submitter && ev.submitter.dataset.confirm ? ev.submitter : form;
    if (!trigger.dataset || !trigger.dataset.confirm || form.dataset.confirmed === '1') return;
    ev.preventDefault();
    confirmDialog({
      title: trigger.dataset.confirmTitle || 'Tem certeza?',
      text: trigger.dataset.confirm,
      ok: trigger.dataset.confirmOk || 'Confirmar',
      danger: trigger.dataset.confirmDanger !== '0'
    }).then((yes) => {
      if (!yes) return;
      form.dataset.confirmed = '1';
      if (ev.submitter && ev.submitter.name) {
        const hidden = doc.createElement('input');
        hidden.type = 'hidden';
        hidden.name = ev.submitter.name;
        hidden.value = ev.submitter.value;
        form.appendChild(hidden);
      }
      form.submit();
    });
  });

  /* ----- Requisições ----- */
  const body = doc.body;
  const request = (url, data) => {
    const fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData) && data) Object.keys(data).forEach((k) => fd.append(k, data[k]));
    if (!fd.has('_csrf')) fd.append('_csrf', body.dataset.csrf || '');
    return fetch(url, {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
    }).then((res) => res.json().catch(() => ({ ok: false, error: 'Resposta inválida do servidor.' })).then((json) => ({ status: res.status, json })));
  };

  window.ITB = { $, $$, toast, confirm: confirmDialog, request, escapeHtml, base: body.dataset.base || '' };
})();
