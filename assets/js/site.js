/* ITABLOG — interações do site público */
(() => {
  'use strict';

  const { $, $$, toast, request, escapeHtml, base } = window.ITB;
  const doc = document;

  /* ----- Menu móvel ----- */
  const nav = $('#nav');
  const navBtn = $('[data-nav-toggle]');
  if (nav && navBtn) {
    const setNav = (open) => {
      nav.classList.toggle('is-open', open);
      navBtn.setAttribute('aria-expanded', String(open));
      navBtn.setAttribute('aria-label', open ? 'Fechar menu' : 'Abrir menu');
    };
    navBtn.addEventListener('click', () => setNav(!nav.classList.contains('is-open')));
    doc.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') setNav(false); });
    doc.addEventListener('click', (ev) => { if (!ev.target.closest('.site-header')) setNav(false); });
  }

  /* ----- Busca em sobreposição ----- */
  const overlay = $('#search');
  if (overlay) {
    const input = $('#search-input', overlay);
    const results = $('#search-results', overlay);
    let lastFocus = null;
    let timer = 0;
    let seq = 0;

    const open = () => {
      lastFocus = doc.activeElement;
      overlay.hidden = false;
      doc.body.style.overflow = 'hidden';
      input.focus();
    };
    const close = () => {
      overlay.hidden = true;
      doc.body.style.overflow = '';
      if (lastFocus && lastFocus.focus) lastFocus.focus();
    };
    const search = () => {
      const term = input.value.trim();
      if (term.length < 2) { results.innerHTML = ''; return; }
      const mine = ++seq;
      fetch(`${base}/index.php?p=busca&json=1&q=${encodeURIComponent(term)}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then((r) => r.json())
        .then((data) => {
          if (mine !== seq) return;
          const list = data.results || [];
          results.innerHTML = list.length
            ? list.map((r) => `<a class="search-result" href="${escapeHtml(r.url)}"><strong>${escapeHtml(r.title)}</strong><span>${escapeHtml([r.category, r.date].filter(Boolean).join(' · '))}</span></a>`).join('')
            : '<p class="search-empty">Nenhum artigo encontrado para esse termo.</p>';
        })
        .catch(() => { /* a busca completa continua disponível com Enter */ });
    };

    $$('[data-search-open]').forEach((b) => b.addEventListener('click', open));
    $$('[data-search-close]', overlay).forEach((b) => b.addEventListener('click', close));
    overlay.addEventListener('click', (ev) => { if (ev.target === overlay) close(); });
    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 250); });
    doc.addEventListener('keydown', (ev) => {
      if (ev.key === 'Escape' && !overlay.hidden) close();
      const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(doc.activeElement.tagName) || doc.activeElement.isContentEditable;
      if (ev.key === '/' && overlay.hidden && !typing) { ev.preventDefault(); open(); }
      if (ev.key === 'Tab' && !overlay.hidden) {
        const items = $$('input[type="search"], button, a', overlay);
        const first = items[0];
        const last = items[items.length - 1];
        if (ev.shiftKey && doc.activeElement === first) { ev.preventDefault(); last.focus(); }
        else if (!ev.shiftKey && doc.activeElement === last) { ev.preventDefault(); first.focus(); }
      }
    });
  }

  /* ----- Progresso de leitura e voltar ao topo ----- */
  const bar = $('#read-progress');
  const toTop = $('[data-to-top]');
  const article = $('.article__main');
  let ticking = false;
  const onScroll = () => {
    ticking = false;
    const y = window.scrollY;
    if (toTop) toTop.hidden = y < 600;
    if (bar && article) {
      const start = article.offsetTop - 120;
      const span = Math.max(1, article.offsetHeight - window.innerHeight * 0.6);
      bar.style.transform = `scaleX(${Math.min(1, Math.max(0, (y - start) / span))})`;
    }
  };
  window.addEventListener('scroll', () => {
    if (!ticking) { ticking = true; requestAnimationFrame(onScroll); }
  }, { passive: true });
  onScroll();
  if (toTop) {
    toTop.addEventListener('click', () => {
      const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
      window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
    });
  }

  /* ----- Índice do artigo ----- */
  const toc = $('.toc');
  if (toc) {
    if (window.innerWidth < 1080) toc.removeAttribute('open');
    const links = $$('a[href^="#"]', toc);
    const byId = {};
    links.forEach((a) => { byId[decodeURIComponent(a.getAttribute('href').slice(1))] = a; });
    const heads = Object.keys(byId).map((id) => doc.getElementById(id)).filter(Boolean);
    if ('IntersectionObserver' in window && heads.length) {
      const io = new IntersectionObserver((entries) => {
        entries.forEach((en) => {
          if (!en.isIntersecting) return;
          links.forEach((a) => a.classList.remove('is-active'));
          byId[en.target.id].classList.add('is-active');
        });
      }, { rootMargin: '-15% 0px -70% 0px' });
      heads.forEach((h) => io.observe(h));
    }
  }

  /* ----- Copiar link ----- */
  $$('[data-copy]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const text = btn.dataset.copy;
      const fallback = () => {
        const ta = doc.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        doc.body.appendChild(ta);
        ta.select();
        let ok = false;
        try { ok = doc.execCommand('copy'); } catch (e) { ok = false; }
        ta.remove();
        toast(ok ? 'Link copiado!' : 'Não foi possível copiar o link.', ok ? 'success' : 'danger');
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(() => toast('Link copiado!'), fallback);
      } else {
        fallback();
      }
    });
  });

  /* ----- Favoritar sem recarregar ----- */
  $$('form[data-fav]').forEach((form) => {
    form.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const btn = $('button', form);
      btn.disabled = true;
      request(form.action, new FormData(form)).then(({ status, json }) => {
        btn.disabled = false;
        if (status === 401 && json.login) { window.location.href = json.login; return; }
        if (!json.ok) { toast(json.error || 'Não foi possível salvar o favorito.', 'danger'); return; }
        btn.classList.toggle('is-active', json.favorited);
        btn.setAttribute('aria-pressed', String(json.favorited));
        $('span', btn).textContent = json.favorited ? 'Favoritado' : 'Favoritar';
        toast(json.message);
      }).catch(() => { btn.disabled = false; form.submit(); });
    });
  });

  /* ----- Responder comentário ----- */
  const cForm = $('#comment-form');
  if (cForm) {
    const parent = $('#comment-parent', cForm);
    const replying = $('#comment-replying', cForm);
    const home = doc.createComment('comment-form');
    cForm.parentNode.insertBefore(home, cForm);
    const reset = () => {
      parent.value = '';
      replying.hidden = true;
      home.parentNode.insertBefore(cForm, home.nextSibling);
    };
    $$('[data-reply]').forEach((btn) => {
      btn.addEventListener('click', () => {
        parent.value = btn.dataset.reply;
        $('strong', replying).textContent = btn.dataset.replyName;
        replying.hidden = false;
        btn.closest('.comment-thread').appendChild(cForm);
        $('textarea', cForm).focus();
      });
    });
    $('[data-reply-cancel]', cForm).addEventListener('click', reset);
  }
})();
