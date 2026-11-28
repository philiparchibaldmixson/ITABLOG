/* ITABLOG — interações do painel */
(() => {
  'use strict';

  const { $, $$, toast, request, escapeHtml, base } = window.ITB;
  const doc = document;
  const root = doc.documentElement;
  const mediaEndpoint = `${base}/admin/media.php`;

  const slugify = (text) => text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 90).replace(/-+$/, '');

  /* ----- Menu lateral ----- */
  const sidebar = $('#sidebar');
  const backdrop = $('.sidebar-backdrop');
  const isMobile = () => window.innerWidth < 960;
  const setDrawer = (open) => {
    if (!sidebar) return;
    sidebar.classList.toggle('is-open', open);
    if (backdrop) backdrop.hidden = !open;
  };
  $$('[data-sidebar-toggle]').forEach((btn) => btn.addEventListener('click', () => {
    if (isMobile()) { setDrawer(!sidebar.classList.contains('is-open')); return; }
    const collapsed = root.classList.toggle('sidebar-collapsed');
    try { localStorage.setItem('itb-sidebar', collapsed ? '1' : '0'); } catch (e) { /* sem armazenamento */ }
  }));
  $$('[data-sidebar-close]').forEach((el) => el.addEventListener('click', () => setDrawer(false)));
  doc.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') setDrawer(false); });

  /* ----- Copiar endereço, cor padrão ----- */
  $$('[data-copy-url]').forEach((btn) => btn.addEventListener('click', () => {
    const text = btn.dataset.copyUrl;
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(() => toast('Endereço copiado.'), () => window.prompt('Copie o endereço:', text));
    } else {
      window.prompt('Copie o endereço:', text);
    }
  }));
  // Trocar o tipo de segurança do SMTP ajusta a porta padrão correspondente.
  $$('[data-smtp-secure]').forEach((select) => select.addEventListener('change', () => {
    const port = $('#smtp_port');
    if (port && (port.value === '' || port.value === '465' || port.value === '587')) port.value = select.value === 'tls' ? '587' : '465';
  }));
  $$('[data-set-color]').forEach((btn) => btn.addEventListener('click', () => {
    const input = $('#brand_color');
    if (input) input.value = btn.dataset.setColor;
  }));

  /* ----- Janela genérica ----- */
  const openModal = (html, wide) => {
    const last = doc.activeElement;
    const modal = doc.createElement('div');
    modal.className = 'modal';
    modal.innerHTML = `<div class="modal__dialog${wide ? ' modal__dialog--wide' : ''}" role="dialog" aria-modal="true">${html}</div>`;
    const close = () => {
      doc.removeEventListener('keydown', onKey, true);
      modal.remove();
      if (last && last.focus) last.focus();
    };
    const onKey = (ev) => {
      if (ev.key === 'Escape') { ev.stopPropagation(); modal.dispatchEvent(new CustomEvent('cancel')); }
      if (ev.key === 'Tab') {
        const items = $$('button, input, a[href], select, textarea', modal).filter((el) => !el.disabled && el.offsetParent !== null);
        if (!items.length) return;
        const first = items[0];
        const lastEl = items[items.length - 1];
        if (ev.shiftKey && doc.activeElement === first) { ev.preventDefault(); lastEl.focus(); }
        else if (!ev.shiftKey && doc.activeElement === lastEl) { ev.preventDefault(); first.focus(); }
      }
    };
    modal.addEventListener('mousedown', (ev) => { if (ev.target === modal) modal.dispatchEvent(new CustomEvent('cancel')); });
    doc.addEventListener('keydown', onKey, true);
    doc.body.appendChild(modal);
    return { modal, close };
  };

  /* ----- Seletor de mídia ----- */
  const pickMedia = () => new Promise((resolve) => {
    const { modal, close } = openModal(`
      <div class="picker__head"><h2 class="modal__title">Escolher imagem</h2>
        <input class="input" type="search" placeholder="Buscar…" aria-label="Buscar imagens" style="max-width:14rem" data-q>
        <label class="btn btn--primary btn--sm" data-upload hidden>Enviar nova<input class="sr-only" type="file" accept="image/jpeg,image/png,image/webp,image/gif"></label></div>
      <div class="picker__grid" data-grid aria-live="polite"></div>
      <div class="picker__foot"><span data-info></span><span><button class="btn btn--sm" type="button" data-prev>Anterior</button>
        <button class="btn btn--sm" type="button" data-next>Próxima</button> <button class="btn btn--sm btn--ghost" type="button" data-cancel>Cancelar</button></span></div>`, true);
    const grid = $('[data-grid]', modal);
    const info = $('[data-info]', modal);
    const q = $('[data-q]', modal);
    const upload = $('[data-upload]', modal);
    let page = 1;
    let pages = 1;
    let timer = 0;
    const finish = (item) => { close(); resolve(item); };

    const load = () => {
      grid.innerHTML = '<p class="muted">Carregando…</p>';
      fetch(`${mediaEndpoint}?json=1&pg=${page}&q=${encodeURIComponent(q.value.trim())}`, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then((r) => r.json())
        .then((data) => {
          pages = data.pages || 1;
          upload.hidden = !data.canUpload;
          info.textContent = `Página ${data.page} de ${pages}`;
          $('[data-prev]', modal).disabled = page <= 1;
          $('[data-next]', modal).disabled = page >= pages;
          grid.innerHTML = '';
          if (!data.items.length) { grid.innerHTML = '<p class="muted">Nenhuma imagem encontrada.</p>'; return; }
          data.items.forEach((item) => {
            const b = doc.createElement('button');
            b.type = 'button';
            b.className = 'picker__item';
            b.title = item.title;
            b.innerHTML = `<img src="${escapeHtml(item.thumb)}" alt="${escapeHtml(item.alt || item.title)}" loading="lazy">`;
            b.addEventListener('click', () => finish(item));
            grid.appendChild(b);
          });
        })
        .catch(() => { grid.innerHTML = '<p class="muted">Não foi possível carregar a biblioteca.</p>'; });
    };

    $('[data-prev]', modal).addEventListener('click', () => { page -= 1; load(); });
    $('[data-next]', modal).addEventListener('click', () => { page += 1; load(); });
    $('[data-cancel]', modal).addEventListener('click', () => finish(null));
    modal.addEventListener('cancel', () => finish(null));
    q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => { page = 1; load(); }, 300); });
    $('input[type="file"]', upload).addEventListener('change', (ev) => {
      const file = ev.target.files[0];
      if (!file) return;
      const fd = new FormData();
      fd.append('do', 'upload');
      fd.append('file', file);
      info.textContent = 'Enviando…';
      request(mediaEndpoint, fd).then(({ json }) => {
        if (json.ok) { finish(json.item); } else { info.textContent = ''; toast(json.error || 'Falha no envio.', 'danger'); }
      }).catch(() => toast('Falha no envio.', 'danger'));
    });
    load();
    q.focus();
  });

  /* ----- Editor de texto ----- */
  const ALLOWED = {
    P: [], BR: [], HR: [], H2: [], H3: [], H4: [], STRONG: [], EM: [], U: [], S: [], MARK: [], SMALL: [], SUB: [], SUP: [],
    BLOCKQUOTE: [], CITE: [], UL: [], OL: ['start'], LI: [], PRE: [], CODE: [], KBD: [], A: ['href', 'title', 'target'],
    IMG: ['src', 'alt', 'title', 'width', 'height'], FIGURE: [], FIGCAPTION: [], TABLE: [], THEAD: [], TBODY: [], TR: [],
    TH: ['colspan', 'rowspan'], TD: ['colspan', 'rowspan']
  };
  const RENAME = { B: 'STRONG', I: 'EM', STRIKE: 'S', DEL: 'S', H1: 'H2', H5: 'H4', H6: 'H4', DIV: 'P' };
  const DROP = ['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'NOSCRIPT', 'TEMPLATE', 'SVG', 'MATH', 'FORM', 'TEXTAREA', 'SELECT', 'BUTTON', 'HEAD', 'TITLE', 'META', 'LINK'];
  const safeUrl = (url, isLink) => {
    const probe = String(url).replace(/[\u0000-\u0020\u007f]+/g, '');
    const m = /^([a-z][a-z0-9+.-]*):/i.exec(probe);
    if (!m) return probe;
    const ok = isLink ? ['http', 'https', 'mailto', 'tel'] : ['http', 'https'];
    return ok.indexOf(m[1].toLowerCase()) >= 0 ? probe : '';
  };

  // Limpeza no navegador (colagem e modo HTML). A sanitização definitiva é feita no servidor.
  const cleanHtml = (html) => {
    // Remove atributos on* antes de interpretar: evita ruído da CSP no console (a filtragem real é a lista de permissões abaixo).
    const raw = String(html).replace(/\son[a-z]+\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, '');
    const src = new DOMParser().parseFromString(`<body>${raw}</body>`, 'text/html');
    const out = doc.createElement('div');
    const walk = (node, target) => {
      node.childNodes.forEach((child) => {
        if (child.nodeType === 3) { target.appendChild(doc.createTextNode(child.nodeValue)); return; }
        if (child.nodeType !== 1) return;
        let tag = child.tagName.toUpperCase();
        if (DROP.indexOf(tag) >= 0) return;
        tag = RENAME[tag] || tag;
        if (!ALLOWED[tag]) { walk(child, target); return; }
        const el = doc.createElement(tag);
        ALLOWED[tag].forEach((attr) => {
          if (!child.hasAttribute(attr)) return;
          let value = child.getAttribute(attr);
          if (attr === 'href' || attr === 'src') value = safeUrl(value, attr === 'href');
          else if (attr === 'target') value = value === '_blank' ? '_blank' : '';
          else if (attr !== 'alt' && attr !== 'title') value = /^\d{1,4}$/.test(value) ? value : '';
          if (value) el.setAttribute(attr, value);
        });
        if (tag === 'IMG' && !el.getAttribute('src')) return;
        if (tag === 'IMG' && !el.hasAttribute('alt')) el.setAttribute('alt', '');
        if (tag === 'A' && !el.getAttribute('href')) { walk(child, target); return; }
        walk(child, el);
        target.appendChild(el);
      });
    };
    walk(src.body, out);
    return out.innerHTML;
  };

  const ic = (d) => `<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
  const BUTTONS = [
    ['bold', '<b>B</b>', 'Negrito (Ctrl+B)'],
    ['italic', '<i>I</i>', 'Itálico (Ctrl+I)'],
    ['strikeThrough', '<s>S</s>', 'Tachado'],
    null,
    ['formatBlock', 'H2', 'Título de seção', 'h2'],
    ['formatBlock', 'H3', 'Subtítulo', 'h3'],
    ['formatBlock', '¶', 'Parágrafo', 'p'],
    ['formatBlock', '”', 'Citação', 'blockquote'],
    null,
    ['insertUnorderedList', ic('<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>'), 'Lista'],
    ['insertOrderedList', ic('<path d="M10 6h11M10 12h11M10 18h11M4 4v4M3 8h2M3 14h2.5L3 18h3"/>'), 'Lista numerada'],
    null,
    ['link', ic('<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>'), 'Inserir link (Ctrl+K)'],
    ['unlink', ic('<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/><path d="M3 3l18 18"/>'), 'Remover link'],
    ['image', ic('<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-4.5-4.5L5 21"/>'), 'Inserir imagem'],
    ['formatBlock', '&lt;/&gt;', 'Bloco de código', 'pre'],
    ['insertHorizontalRule', '—', 'Linha divisória'],
    null,
    ['removeFormat', 'T<sub>x</sub>', 'Limpar formatação'],
    ['undo', ic('<path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/>'), 'Desfazer (Ctrl+Z)'],
    ['redo', ic('<path d="m15 14 5-5-5-5"/><path d="M20 9H10a6 6 0 0 0 0 12h3"/>'), 'Refazer (Ctrl+Y)'],
    null,
    ['source', 'HTML', 'Ver ou editar o código HTML']
  ];

  const askLink = (current) => new Promise((resolve) => {
    const { modal, close } = openModal(`
      <h2 class="modal__title">Inserir link</h2>
      <div class="field"><label class="label" for="lk-url">Endereço</label><input class="input" id="lk-url" type="url" placeholder="https://" value="${escapeHtml(current || '')}"></div>
      <label class="check"><input type="checkbox" id="lk-blank"><span>Abrir em nova aba</span></label>
      <div class="modal__actions"><button class="btn btn--ghost" type="button" data-cancel>Cancelar</button><button class="btn btn--primary" type="button" data-ok>Aplicar</button></div>`);
    const input = $('#lk-url', modal);
    const done = (value) => { close(); resolve(value); };
    const submit = () => {
      let url = input.value.trim();
      if (url && !/^(https?:\/\/|mailto:|tel:|\/|#)/i.test(url)) url = `https://${url}`;
      done(safeUrl(url, true) ? { url, blank: $('#lk-blank', modal).checked } : null);
    };
    $('[data-ok]', modal).addEventListener('click', submit);
    $('[data-cancel]', modal).addEventListener('click', () => done(null));
    modal.addEventListener('cancel', () => done(null));
    input.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') { ev.preventDefault(); submit(); } });
    input.focus();
  });

  const editors = [];
  const initEditor = (wrap) => {
    const source = $('textarea', wrap);
    const toolbar = doc.createElement('div');
    toolbar.className = 'editor__toolbar';
    toolbar.setAttribute('role', 'toolbar');
    toolbar.setAttribute('aria-label', 'Formatação do texto');
    const area = doc.createElement('div');
    area.className = 'editor__area prose';
    area.contentEditable = 'true';
    area.setAttribute('role', 'textbox');
    area.setAttribute('aria-multiline', 'true');
    area.setAttribute('aria-label', 'Conteúdo');
    area.dataset.placeholder = 'Escreva aqui…';
    area.innerHTML = cleanHtml(source.value);
    // O texto sempre começa dentro de um parágrafo, nunca como texto solto.
    const isBlank = () => area.textContent.trim() === '' && !area.querySelector('img, hr, li, table');
    const ensureParagraph = (placeCaret) => {
      const html = area.innerHTML.trim();
      if (html !== '' && html !== '<br>') return;
      area.innerHTML = '<p><br></p>';
      if (!placeCaret) return;
      const range = doc.createRange();
      range.setStart(area.firstChild, 0);
      range.collapse(true);
      const sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(range);
    };
    ensureParagraph(false);
    area.classList.toggle('is-empty', isBlank());
    const foot = doc.createElement('div');
    foot.className = 'editor__foot';
    foot.innerHTML = '<span data-words></span><span>Enter cria parágrafo · Shift+Enter quebra a linha</span>';
    source.hidden = true;
    wrap.insertBefore(toolbar, wrap.firstChild);
    wrap.insertBefore(area, source);
    wrap.appendChild(foot);
    try {
      doc.execCommand('defaultParagraphSeparator', false, 'p');
      doc.execCommand('styleWithCSS', false, false);
    } catch (e) { /* navegador antigo */ }

    let sourceMode = false;
    let saved = null;
    const keep = () => {
      const sel = window.getSelection();
      if (sel.rangeCount && area.contains(sel.anchorNode)) saved = sel.getRangeAt(0).cloneRange();
    };
    const restore = () => {
      area.focus();
      if (!saved) return;
      const sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(saved);
    };
    const changed = () => {
      // O navegador às vezes acrescenta estilos embutidos ao inserir HTML; o conteúdo usa só tags semânticas.
      $$('[style]', area).forEach((el) => el.removeAttribute('style'));
      const words = (area.textContent.trim().match(/\S+/g) || []).length;
      $('[data-words]', foot).textContent = `${words} ${words === 1 ? 'palavra' : 'palavras'} · ${Math.max(1, Math.ceil(words / 200))} min de leitura`;
      area.dispatchEvent(new Event('input', { bubbles: true }));
    };
    const exec = (cmd, arg) => { area.focus(); doc.execCommand(cmd, false, arg || null); changed(); };
    const anchorAtCaret = () => {
      const sel = window.getSelection();
      let node = sel.anchorNode;
      while (node && node !== area) {
        if (node.nodeType === 1 && node.tagName === 'A') return node;
        node = node.parentNode;
      }
      return null;
    };

    const actions = {
      link: () => {
        keep();
        const existing = anchorAtCaret();
        askLink(existing ? existing.getAttribute('href') : '').then((res) => {
          restore();
          if (!res) return;
          if (existing) {
            existing.setAttribute('href', res.url);
          } else if (window.getSelection().isCollapsed) {
            doc.execCommand('insertHTML', false, `<a href="${escapeHtml(res.url)}">${escapeHtml(res.url)}</a>`);
          } else {
            doc.execCommand('createLink', false, res.url);
          }
          const a = existing || anchorAtCaret();
          if (a) { if (res.blank) a.setAttribute('target', '_blank'); else a.removeAttribute('target'); }
          changed();
        });
      },
      image: () => {
        keep();
        pickMedia().then((item) => {
          restore();
          if (!item) return;
          doc.execCommand('insertHTML', false, `<img src="${escapeHtml(item.src)}" alt="${escapeHtml(item.alt || '')}">`);
          if (!item.alt) toast('Imagem inserida sem texto alternativo. Descreva-a na biblioteca de mídia.', 'info');
          changed();
        });
      },
      source: (btn) => {
        sourceMode = !sourceMode;
        if (sourceMode) {
          source.value = area.innerHTML.replace(/></g, '>\n<');
        } else {
          area.innerHTML = cleanHtml(source.value);
        }
        area.hidden = sourceMode;
        source.hidden = !sourceMode;
        btn.classList.toggle('is-active', sourceMode);
        btn.setAttribute('aria-pressed', String(sourceMode));
        $$('.editor__btn', toolbar).forEach((b) => { if (b !== btn) b.disabled = sourceMode; });
        (sourceMode ? source : area).focus();
        changed();
      }
    };

    BUTTONS.forEach((def) => {
      if (!def) {
        const sep = doc.createElement('span');
        sep.className = 'editor__sep';
        sep.setAttribute('aria-hidden', 'true');
        toolbar.appendChild(sep);
        return;
      }
      const [cmd, label, title, arg] = def;
      const btn = doc.createElement('button');
      btn.type = 'button';
      btn.className = 'editor__btn';
      btn.innerHTML = label;
      btn.title = title;
      btn.setAttribute('aria-label', title);
      btn.dataset.cmd = cmd;
      if (arg) btn.dataset.arg = arg;
      btn.addEventListener('mousedown', (ev) => ev.preventDefault());
      btn.addEventListener('click', () => {
        if (actions[cmd]) { actions[cmd](btn); return; }
        if (cmd === 'formatBlock') {
          const now = String(doc.queryCommandValue('formatBlock')).toLowerCase();
          exec('formatBlock', now === arg && arg !== 'p' ? 'p' : arg);
        } else {
          exec(cmd);
        }
        refresh();
      });
      toolbar.appendChild(btn);
    });

    const refresh = () => {
      if (sourceMode || !area.contains(window.getSelection().anchorNode)) return;
      const block = String(doc.queryCommandValue('formatBlock')).toLowerCase();
      $$('.editor__btn', toolbar).forEach((b) => {
        const cmd = b.dataset.cmd;
        let on = false;
        if (cmd === 'formatBlock') on = b.dataset.arg === block && block !== 'p';
        else if (['bold', 'italic', 'strikeThrough', 'insertUnorderedList', 'insertOrderedList'].indexOf(cmd) >= 0) {
          try { on = doc.queryCommandState(cmd); } catch (e) { on = false; }
        } else if (cmd === 'link') on = !!anchorAtCaret();
        b.classList.toggle('is-active', on);
      });
    };
    doc.addEventListener('selectionchange', refresh);

    area.addEventListener('paste', (ev) => {
      const cd = ev.clipboardData;
      if (!cd) return;
      ev.preventDefault();
      const html = cd.getData('text/html');
      if (html) doc.execCommand('insertHTML', false, cleanHtml(html));
      else doc.execCommand('insertText', false, cd.getData('text/plain'));
      changed();
    });
    area.addEventListener('keydown', (ev) => {
      if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') { ev.preventDefault(); actions.link(); }
    });
    area.addEventListener('focus', () => ensureParagraph(true));
    area.addEventListener('input', () => {
      ensureParagraph(true);
      area.classList.toggle('is-empty', isBlank());
      const words = (area.textContent.trim().match(/\S+/g) || []).length;
      $('[data-words]', foot).textContent = `${words} ${words === 1 ? 'palavra' : 'palavras'} · ${Math.max(1, Math.ceil(words / 200))} min de leitura`;
    });
    area.dispatchEvent(new Event('input'));

    const sync = () => { if (!sourceMode) source.value = area.innerHTML; };
    editors.push({ sync, text: () => area.textContent });
  };
  $$('[data-editor]').forEach(initEditor);
  const syncEditors = () => editors.forEach((ed) => ed.sync());

  /* ----- Formulário de post/página ----- */
  const form = $('#post-form');
  if (form) {
    const title = $('#title', form);
    const slug = $('#slug', form);
    const idField = $('#post-id', form);
    const status = $('#autosave-status');
    let dirty = false;
    let version = 0;

    form.addEventListener('input', () => { dirty = true; version += 1; });
    form.addEventListener('change', () => { dirty = true; version += 1; });
    form.addEventListener('submit', () => { syncEditors(); dirty = false; });
    window.addEventListener('beforeunload', (ev) => {
      if (!dirty) return;
      ev.preventDefault();
      ev.returnValue = '';
    });
    $$('button[type="submit"]', form).forEach((btn) => btn.addEventListener('click', () => {
      const after = $('#post-after', form);
      if (after) after.value = btn.dataset.after || '';
    }));

    if (title && slug) {
      title.addEventListener('input', () => { if (slug.dataset.auto === '1') slug.value = slugify(title.value); });
      slug.addEventListener('input', () => { slug.dataset.auto = '0'; });
      slug.addEventListener('blur', () => { slug.value = slugify(slug.value); });
    }

    // Contadores de SEO e prévia do resultado de busca.
    const serpTitle = $('#serp-title');
    const serpDesc = $('#serp-desc');
    const val = (id) => { const el = $(`#${id}`, form); return el ? el.value.trim() : ''; };
    const updateSeo = () => {
      $$('[data-counter]', form).forEach((small) => {
        const len = val(small.dataset.counter).length;
        const max = Number(small.dataset.max);
        small.textContent = `${len}/${max}`;
        small.classList.toggle('is-over', len > max);
      });
      if (serpTitle) serpTitle.textContent = val('meta_title') || val('title') || 'Título do post';
      if (serpDesc) {
        const body = editors.length ? editors[0].text().trim().replace(/\s+/g, ' ') : '';
        serpDesc.textContent = (val('meta_description') || val('excerpt') || body).slice(0, 160) || 'A descrição aparece aqui.';
      }
    };
    form.addEventListener('input', updateSeo);
    updateSeo();

    // Salvamento automático: só rascunhos e textos em revisão (o servidor confere de novo).
    if (form.dataset.autosave === '1' && status && idField) {
      setInterval(() => {
        if (!dirty || !val('title')) return;
        const mine = version;
        syncEditors();
        const fd = new FormData();
        fd.append('do', 'autosave');
        fd.append('id', idField.value);
        fd.append('title', val('title'));
        fd.append('excerpt', val('excerpt'));
        fd.append('content', $('#content', form).value);
        status.textContent = 'Salvando…';
        request(window.location.href, fd).then(({ json }) => {
          if (!json.ok) { status.textContent = json.skip ? 'Salvamento automático só em rascunhos.' : 'Não foi possível salvar automaticamente.'; return; }
          if (idField.value === '0' || idField.value === '') {
            idField.value = json.id;
            window.history.replaceState(null, '', `${base}/admin/post-edit.php?id=${json.id}`);
          }
          status.textContent = `Rascunho salvo automaticamente às ${json.time}.`;
          if (mine === version) dirty = false;
        }).catch(() => { status.textContent = 'Sem conexão: o salvamento automático tentará de novo.'; });
      }, 30000);
    }
  }

  /* ----- Tags como etiquetas ----- */
  $$('input[data-tags]').forEach((input) => {
    const box = doc.createElement('div');
    box.className = 'tags-input';
    const entry = doc.createElement('input');
    entry.type = 'text';
    entry.placeholder = 'Adicionar tag…';
    entry.setAttribute('aria-label', 'Adicionar tag');
    entry.setAttribute('list', input.getAttribute('list') || '');
    entry.maxLength = 60;
    let tags = input.value.split(',').map((t) => t.trim()).filter(Boolean);
    const render = (silent) => {
      $$('.tag-chip', box).forEach((c) => c.remove());
      tags.forEach((tag, i) => {
        const chip = doc.createElement('span');
        chip.className = 'tag-chip';
        chip.innerHTML = `${escapeHtml(tag)}<button type="button" aria-label="Remover a tag ${escapeHtml(tag)}">×</button>`;
        $('button', chip).addEventListener('click', () => { tags.splice(i, 1); render(); });
        box.insertBefore(chip, entry);
      });
      input.value = tags.join(', ');
      if (silent !== true) input.dispatchEvent(new Event('input', { bubbles: true }));
    };
    const add = () => {
      const before = tags.length;
      entry.value.split(',').map((t) => t.trim()).filter(Boolean).forEach((t) => {
        if (tags.length < 12 && !tags.some((x) => x.toLowerCase() === t.toLowerCase())) tags.push(t);
      });
      entry.value = '';
      render(tags.length === before);
    };
    entry.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter' || ev.key === ',') { ev.preventDefault(); add(); }
      if (ev.key === 'Backspace' && entry.value === '' && tags.length) { tags.pop(); render(); }
    });
    entry.addEventListener('blur', add);
    entry.addEventListener('change', add);
    box.addEventListener('click', (ev) => { if (ev.target === box) entry.focus(); });
    box.appendChild(entry);
    input.type = 'hidden';
    input.removeAttribute('list');
    input.parentNode.insertBefore(box, input);
    const label = doc.querySelector(`label[for="${input.id}"]`);
    if (label) { entry.id = `${input.id}-entry`; label.setAttribute('for', entry.id); }
    render(true);
  });

  /* ----- Capa do post ----- */
  $$('[data-cover]').forEach((box) => {
    const field = $('input[type="hidden"]', box);
    const preview = $('.cover-field__preview', box);
    const empty = $('.cover-field__empty', box);
    const clear = $('[data-cover-clear]', box);
    const set = (item) => {
      field.value = item ? item.id : '';
      preview.hidden = !item;
      empty.hidden = !!item;
      clear.hidden = !item;
      if (item) { const img = $('img', preview); img.src = item.thumb; img.alt = item.alt || ''; }
      field.dispatchEvent(new Event('change', { bubbles: true }));
    };
    $('[data-cover-pick]', box).addEventListener('click', () => pickMedia().then((item) => { if (item) set(item); }));
    clear.addEventListener('click', () => set(null));
  });

  /* ----- Envio de imagens por arrastar e soltar ----- */
  $$('[data-dropzone]').forEach((zone) => {
    const input = $('input[type="file"]', zone);
    const list = $('.dropzone__list', zone);
    const upload = (files) => {
      const queue = Array.from(files).slice(0, 20);
      if (!queue.length) return;
      let ok = 0;
      const next = () => {
        const file = queue.shift();
        if (!file) {
          if (ok) { toast(`${ok} ${ok === 1 ? 'imagem enviada' : 'imagens enviadas'}.`); setTimeout(() => window.location.reload(), 900); }
          return;
        }
        const li = doc.createElement('li');
        li.innerHTML = `<span>${escapeHtml(file.name)}</span><span>Enviando…</span>`;
        list.appendChild(li);
        const fd = new FormData();
        fd.append('do', 'upload');
        fd.append('file', file);
        request(mediaEndpoint, fd).then(({ json }) => {
          li.lastChild.textContent = json.ok ? 'Enviada' : (json.error || 'Falhou');
          li.lastChild.className = json.ok ? 'is-ok' : 'is-error';
          if (json.ok) ok += 1;
          next();
        }).catch(() => {
          li.lastChild.textContent = 'Falha de conexão';
          li.lastChild.className = 'is-error';
          next();
        });
      };
      next();
    };
    ['dragenter', 'dragover'].forEach((type) => zone.addEventListener(type, (ev) => { ev.preventDefault(); zone.classList.add('is-over'); }));
    ['dragleave', 'drop'].forEach((type) => zone.addEventListener(type, (ev) => { ev.preventDefault(); zone.classList.remove('is-over'); }));
    zone.addEventListener('drop', (ev) => upload(ev.dataTransfer.files));
    input.addEventListener('change', () => { upload(input.files); input.value = ''; });
    zone.addEventListener('submit', (ev) => ev.preventDefault());
  });

  /* ----- Itens de menu ----- */
  $$('[data-menu]').forEach((menu) => {
    const rows = $('.menu-rows', menu);
    const tpl = $('template', menu);
    $('[data-row-add]', menu).addEventListener('click', () => {
      rows.appendChild(tpl.content.cloneNode(true));
      const inputs = $$('.menu-row:last-child input', rows);
      if (inputs[0]) inputs[0].focus();
    });
    rows.addEventListener('click', (ev) => {
      const row = ev.target.closest('.menu-row');
      if (!row) return;
      if (ev.target.closest('[data-row-remove]')) row.remove();
      if (ev.target.closest('[data-row-up]') && row.previousElementSibling) rows.insertBefore(row, row.previousElementSibling);
    });
  });
})();
