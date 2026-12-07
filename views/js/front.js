/**
 * m4p_searchsuggest
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */
(function () {
  'use strict';

  var RECENT_KEY = 'm4p_searchsuggest_recent';
  var DEBOUNCE_MS = 150;
  var PHONE = window.matchMedia('(max-width: 719px)');

  // Polish letters fold one character at a time, so positions in the folded text match the original.
  function foldChar(c) {
    if (c === 'ł') { return 'l'; }
    if (c === 'Ł') { return 'l'; }
    return c.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().charAt(0) || c;
  }

  function fold(text) {
    return Array.from(String(text)).map(foldChar).join('');
  }

  function esc(text) {
    return String(text).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function highlight(text, folded) {
    var chars = Array.from(String(text));
    var at = folded ? chars.map(foldChar).join('').indexOf(folded) : -1;
    if (at < 0) { return esc(text); }
    var end = at + Array.from(folded).length;
    return esc(chars.slice(0, at).join('')) + '<mark>' + esc(chars.slice(at, end).join('')) + '</mark>' + esc(chars.slice(end).join(''));
  }

  function readRecent() {
    try {
      var list = JSON.parse(window.localStorage.getItem(RECENT_KEY) || '[]');
      return Array.isArray(list) ? list.filter(function (x) { return typeof x === 'string'; }) : [];
    } catch (e) {
      return [];
    }
  }

  function writeRecent(list) {
    try {
      if (list.length) {
        window.localStorage.setItem(RECENT_KEY, JSON.stringify(list));
      } else {
        window.localStorage.removeItem(RECENT_KEY);
      }
    } catch (e) {
      // Storage blocked (private mode): recent searches are simply not kept.
    }
  }

  function withParam(url, name, value) {
    var u = new URL(url, window.location.href);
    u.searchParams.set(name, value);
    return u.toString();
  }

  function Suggest(root) {
    this.root = root;
    this.d = root.dataset;
    this.form = root.querySelector('.m4p-ss__form');
    this.input = root.querySelector('.m4p-ss__input');
    this.clear = root.querySelector('.m4p-ss__clear');
    this.list = root.querySelector('.m4p-ss__list');
    this.logged = this.d.logged === '1';
    this.prices = this.d.prices === '1';
    this.min = parseInt(this.d.min, 10) || 2;
    this.recentRows = parseInt(this.d.recentRows, 10) || 0;
    this.orderedRows = parseInt(this.d.orderedRows, 10) || 0;
    try { this.popular = JSON.parse(this.d.popular || '[]'); } catch (e) { this.popular = []; }
    this.icons = {};
    var tpl = root.querySelector('template[data-m4p-ss-icons]');
    if (tpl) {
      tpl.content.querySelectorAll('[data-icon]').forEach(function (el) { this.icons[el.dataset.icon] = el.innerHTML; }, this);
    }
    this.cache = new Map();
    this.ordered = null;
    this.timer = 0;
    this.controller = null;
    this.seq = 0;
    this.active = -1;
    this.open = false;
    this.bind();
  }

  Suggest.prototype.icon = function (name) {
    return this.icons[name] || '';
  };

  Suggest.prototype.label = function (key, params) {
    var text = this.d['l' + key] || '';
    Object.keys(params || {}).forEach(function (p) { text = text.split('%' + p + '%').join(params[p]); });
    return text;
  };

  Suggest.prototype.bind = function () {
    var self = this;
    this.input.addEventListener('focus', function () { self.update(); });
    this.input.addEventListener('click', function () { if (!self.open) { self.update(); } });
    this.input.addEventListener('input', function () { self.update(); });
    this.input.addEventListener('keydown', function (ev) { self.onKey(ev); });
    this.clear.addEventListener('click', function () {
      self.input.value = '';
      self.input.focus();
      self.update();
    });
    this.form.addEventListener('submit', function (ev) {
      var value = self.input.value.trim();
      if (!value) { ev.preventDefault(); self.input.focus(); return; }
      self.remember(value);
    });
    this.list.addEventListener('mousedown', function (ev) {
      // Keeps the focus in the field while a row is clicked, so the list does not close under the pointer.
      if (!ev.target.closest('input')) { ev.preventDefault(); }
    });
    this.list.addEventListener('click', function (ev) { self.onClick(ev); });
    this.list.addEventListener('change', function (ev) {
      var input = ev.target.closest('.m4p-ss__qty input');
      if (input) { input.value = String(Math.max(parseInt(input.min, 10) || 1, parseInt(input.value, 10) || 0)); }
    });
    document.addEventListener('pointerdown', function (ev) {
      if (self.open && !self.root.contains(ev.target)) { self.close(); }
    });
    this.root.addEventListener('focusout', function (ev) {
      if (self.open && ev.relatedTarget && !self.root.contains(ev.relatedTarget)) { self.close(); }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && self.open && self.root.contains(document.activeElement)) {
        self.close();
        self.input.focus();
      }
    });
    window.addEventListener('resize', function () { if (self.open) { self.place(); } });
    // The on-screen keyboard shrinks only the visual viewport; the panel ends above it.
    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', function () { if (self.open) { self.place(); } });
      window.visualViewport.addEventListener('scroll', function () { if (self.open) { self.place(); } });
    }
    document.addEventListener('m4p:header-mode', function () { if (self.open) { self.place(); } });
    document.addEventListener('m4p:menu-open', function (ev) {
      if (self.open && !(ev.detail && ev.detail.source === 'search')) { self.close(); }
    });
  };

  Suggest.prototype.value = function () {
    return this.input.value.trim();
  };

  Suggest.prototype.update = function () {
    var value = this.value();
    this.clear.hidden = !this.input.value;
    window.clearTimeout(this.timer);
    if (fold(value).length < this.min) {
      this.abort();
      this.renderEmpty();
      return;
    }
    if (this.cache.has(value)) {
      this.renderResults(this.cache.get(value));
      return;
    }
    var self = this;
    this.timer = window.setTimeout(function () { self.fetch(value); }, DEBOUNCE_MS);
  };

  Suggest.prototype.abort = function () {
    if (this.controller) { this.controller.abort(); }
    this.controller = null;
  };

  Suggest.prototype.request = function (query) {
    this.abort();
    var controller = 'AbortController' in window ? new AbortController() : null;
    this.controller = controller;
    return fetch(withParam(this.d.endpoint, 'q', query), {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      signal: controller ? controller.signal : undefined
    }).then(function (response) {
      if (!response.ok) { throw new Error('HTTP ' + response.status); }
      return response.json();
    });
  };

  Suggest.prototype.fetch = function (query) {
    var self = this;
    var seq = ++this.seq;
    this.request(query).then(function (data) {
      self.cache.set(query, data);
      if (seq === self.seq && self.value() === query) { self.renderResults(data); }
    }).catch(function (error) {
      if (error && error.name === 'AbortError') { return; }
      if (window.console) { window.console.error('m4p_searchsuggest:', error); }
    });
  };

  Suggest.prototype.loadOrdered = function () {
    if (this.ordered !== null || !this.logged || this.orderedRows <= 0) { return; }
    var self = this;
    this.ordered = [];
    fetch(withParam(this.d.endpoint, 'q', ''), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (response) { return response.ok ? response.json() : Promise.reject(new Error('HTTP ' + response.status)); })
      .then(function (data) {
        self.ordered = data.ordered || [];
        if (self.open && fold(self.value()).length < self.min) { self.renderEmpty(); }
      })
      .catch(function (error) {
        self.ordered = null;
        if (window.console) { window.console.error('m4p_searchsuggest:', error); }
      });
  };

  // ---- rendering --------------------------------------------------------------------------

  Suggest.prototype.group = function (title, body, extra) {
    return '<div class="m4p-ss__g" role="group" aria-label="' + esc(title) + '"><p class="m4p-ss__h" aria-hidden="true"><span>'
      + esc(title) + '</span>' + (extra || '') + '</p>' + body + '</div>';
  };

  Suggest.prototype.phraseRows = function (phrases) {
    var self = this;
    var search = this.form.action;
    return phrases.map(function (phrase) {
      return '<a class="m4p-ss__q" role="option" href="' + esc(withParam(search, 's', phrase)) + '" data-q="' + esc(phrase) + '">'
        + self.icon('search') + '<span>' + esc(phrase) + '</span></a>';
    }).join('');
  };

  Suggest.prototype.popularGroup = function () {
    return this.popular.length ? this.group(this.label('Popular'), this.phraseRows(this.popular)) : '';
  };

  Suggest.prototype.productRow = function (p, folded) {
    var image = p.image
      ? '<img src="' + esc(p.image) + '" alt="" width="48" height="48" loading="lazy">'
      : '<span aria-hidden="true">' + esc(Array.from(p.name)[0] || '') + '</span>';
    var meta = [];
    if (p.reference) { meta.push('<span class="m4p-ss__ref">' + highlight(p.reference, folded) + '</span>'); }
    if (p.pack) { meta.push(esc(p.pack)); }
    var html = '<li class="m4p-ss__p" role="option" data-href="' + esc(p.url) + '">'
      + '<span class="m4p-ss__i">' + image + '</span>'
      + '<a class="m4p-ss__a" href="' + esc(p.url) + '" tabindex="-1"><span class="m4p-ss__n">' + highlight(p.name, folded) + '</span>'
      + (meta.length ? '<span class="m4p-ss__m">' + meta.join(' | ') + '</span>' : '') + '</a>';
    if (!this.prices) {
      html += '<span class="m4p-ss__pr"><a class="m4p-ss__login" href="' + esc(withParam(this.d.login, 'back', p.url)) + '" tabindex="-1">'
        + esc(this.label('Login')) + '</a></span>';
    } else if (p.price) {
      html += '<span class="m4p-ss__pr"><b>' + esc(p.price) + '</b>' + (p.unit ? ' <small>/ ' + esc(p.unit) + '</small>' : '') + '</span>';
      if (p.can_buy) {
        var min = p.min_qty || 1;
        html += '<div class="m4p-ss__qa"><span class="m4p-ss__qty">'
          + '<button type="button" data-step="-1" aria-label="' + esc(this.label('Less')) + '">' + this.icon('minus') + '</button>'
          + '<input type="text" inputmode="numeric" pattern="[0-9]*" value="' + min + '" min="' + min + '" aria-label="' + esc(this.label('Qty', { name: p.name })) + '">'
          + '<button type="button" data-step="1" aria-label="' + esc(this.label('More')) + '">' + this.icon('plus') + '</button></span>'
          + '<button class="m4p-ss__add" type="button" data-add="' + p.id + '" data-attribute="' + (p.id_attribute || 0) + '" aria-label="'
          + esc(this.label('AddLabel', { name: p.name })) + '">' + esc(this.label('Add')) + '</button></div>';
      }
    }
    return html + '</li>';
  };

  Suggest.prototype.renderEmpty = function () {
    var left = '';
    var right = '';
    if (this.logged) {
      var recent = readRecent().slice(0, this.recentRows);
      if (recent.length) {
        var self = this;
        var chips = recent.map(function (phrase) {
          return '<a role="option" href="' + esc(withParam(self.form.action, 's', phrase)) + '" data-q="' + esc(phrase) + '">' + self.icon('clock') + '<span>' + esc(phrase) + '</span></a>';
        }).join('');
        left = this.group(this.label('Recent'), '<div class="m4p-ss__chips">' + chips + '</div>',
          '<button type="button" tabindex="-1" data-clear-recent aria-label="' + esc(this.label('ClearRecentLabel')) + '">' + esc(this.label('ClearRecent')) + '</button>');
      }
      this.loadOrdered();
      if (this.ordered && this.ordered.length) {
        right = this.group(this.label('Ordered'), '<ul>' + this.ordered.map(function (p) { return this.productRow(p, ''); }, this).join('') + '</ul>');
      }
      if (!left && !right) { left = this.popularGroup(); }
    } else {
      left = this.popularGroup();
    }
    if (!left && !right) {
      this.close();
      return;
    }
    this.show('<div class="m4p-ss__col">' + left + '</div><div class="m4p-ss__col">' + right + '</div>');
  };

  Suggest.prototype.renderResults = function (data) {
    var value = this.value();
    if (!data.total) {
      var hint = this.d.hint ? '<small>' + esc(this.d.hint) + '</small>' : '';
      var popular = this.popularGroup();
      this.show('<p class="m4p-ss__none">' + esc(this.label('None', { query: value })) + hint + '</p>'
        + popular);
      return;
    }
    var self = this;
    var folded = fold(value);
    var left = (data.categories || []).length ? this.group(this.label('Categories'), data.categories.map(function (c) {
      return '<a class="m4p-ss__q" role="option" href="' + esc(c.url) + '" data-remember>' + self.icon('search')
        + '<span><b>' + esc(value) + '</b> ' + esc(self.label('In')) + ' ' + esc(c.name) + '</span><small>(' + c.count + ')</small></a>';
    }).join('')) : '';
    var right = this.group(this.label('Products'), '<ul>' + data.products.map(function (p) { return self.productRow(p, folded); }).join('') + '</ul>');
    var all = '<a class="m4p-ss__all" role="option" href="' + esc(data.all_url) + '" data-remember>' + esc(this.label('All', { count: data.total })) + this.icon('chevron-right') + '</a>';
    this.show('<div class="m4p-ss__col">' + left + '</div><div class="m4p-ss__col">' + right + '</div>', all);
  };

  /* The rows scroll in .m4p-ss__body; the footer (the link to all results) stays under them. */
  Suggest.prototype.show = function (html, foot) {
    var uid = this.root.id;
    this.list.innerHTML = '<div class="m4p-ss__body">' + html + '</div>'
      + (foot ? '<div class="m4p-ss__foot">' + foot + '</div>' : '');
    this.body = this.list.firstElementChild;
    this.watchScroll();
    this.options().forEach(function (el, i) {
      el.id = uid + '-o' + i;
      el.setAttribute('aria-selected', 'false');
    });
    this.setActive(-1);
    if (!this.open) {
      this.open = true;
      this.list.hidden = false;
      this.input.setAttribute('aria-expanded', 'true');
      document.dispatchEvent(new CustomEvent('m4p:menu-open', { detail: { source: 'search' } }));
    }
    this.place();
    this.edges();
  };

  Suggest.prototype.watchScroll = function () {
    var self = this;
    this.body.addEventListener('scroll', function () { self.edges(); }, { passive: true });
    if (!window.ResizeObserver) { return; }
    if (!this.resizeObserver) {
      this.resizeObserver = new ResizeObserver(function () { self.edges(); });
    }
    this.resizeObserver.disconnect();
    this.resizeObserver.observe(this.body);
  };

  /* On a phone the rows scroll inside the panel: a shadow shows at each edge with more rows behind it. */
  Suggest.prototype.edges = function () {
    var body = this.body;
    var phone = PHONE.matches && this.open && body;
    var hidden = phone ? Math.max(0, body.scrollHeight - body.clientHeight - body.scrollTop) : 0;
    this.list.classList.toggle('is-shadow-top', !!phone && body.scrollTop > 0);
    this.list.classList.toggle('is-shadow-bottom', !!phone && hidden > 1);
  };

  /* On a phone the list hangs under the form; wider, it keeps its width and moves left as far as it needs to
     stay inside the content box of the header, with the same margin on both sides. */
  Suggest.prototype.place = function () {
    if (PHONE.matches) {
      var top = Math.round(this.form.getBoundingClientRect().bottom + 4);
      var viewport = window.visualViewport;
      var bottom = viewport ? viewport.offsetTop + viewport.height : window.innerHeight;
      this.list.style.setProperty('--m4p-ss-top', top + 'px');
      this.list.style.setProperty('--m4p-ss-height', Math.max(0, Math.floor(bottom - top)) + 'px');
      this.list.style.removeProperty('--m4p-ss-shift');
      this.list.style.removeProperty('--m4p-ss-room');
      return;
    }
    this.list.style.removeProperty('--m4p-ss-top');
    this.list.style.removeProperty('--m4p-ss-height');
    var bounds = this.bounds();
    this.list.style.setProperty('--m4p-ss-room', Math.floor(bounds.right - bounds.left) + 'px');
    var anchor = this.list.offsetParent || this.root;
    var left = anchor.getBoundingClientRect().left;
    var shift = Math.min(0, bounds.right - (left + this.list.offsetWidth));
    this.list.style.setProperty('--m4p-ss-shift', Math.round(Math.max(shift, bounds.left - left)) + 'px');
  };

  /* The content box of the nearest padded container around the field (the header row), else the window
     less 16 px on each side. */
  Suggest.prototype.bounds = function () {
    for (var el = this.root.parentElement; el && el !== document.body; el = el.parentElement) {
      var style = window.getComputedStyle(el);
      var padLeft = parseFloat(style.paddingLeft) || 0;
      var padRight = parseFloat(style.paddingRight) || 0;
      if (padLeft || padRight) {
        var rect = el.getBoundingClientRect();
        return { left: rect.left + padLeft, right: rect.right - padRight };
      }
    }
    var edge = 16;

    return { left: edge, right: document.documentElement.clientWidth - edge };
  };

  Suggest.prototype.close = function () {
    window.clearTimeout(this.timer);
    this.abort();
    if (!this.open) { return; }
    this.open = false;
    this.list.hidden = true;
    this.input.setAttribute('aria-expanded', 'false');
    this.setActive(-1);
  };

  // ---- keyboard and clicks ----------------------------------------------------------------

  Suggest.prototype.options = function () {
    return Array.prototype.slice.call(this.list.querySelectorAll('[role="option"]'));
  };

  Suggest.prototype.setActive = function (index) {
    var options = this.options();
    if (this.active >= 0 && options[this.active]) {
      options[this.active].classList.remove('is-active');
      options[this.active].setAttribute('aria-selected', 'false');
    }
    this.active = index;
    var option = options[index];
    if (!option) {
      this.active = -1;
      this.input.removeAttribute('aria-activedescendant');
      return;
    }
    option.classList.add('is-active');
    option.setAttribute('aria-selected', 'true');
    this.input.setAttribute('aria-activedescendant', option.id);
    option.scrollIntoView({ block: 'nearest' });
  };

  Suggest.prototype.onKey = function (ev) {
    if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
      ev.preventDefault();
      if (!this.open) { this.update(); return; }
      var count = this.options().length;
      if (!count) { return; }
      var next = this.active + (ev.key === 'ArrowDown' ? 1 : -1);
      this.setActive(next < -1 ? count - 1 : (next >= count ? -1 : next));
      return;
    }
    if (ev.key === 'Enter' && this.open && this.active >= 0) {
      ev.preventDefault();
      this.activate(this.options()[this.active]);
      return;
    }
    if (ev.key === 'Escape' && this.open) {
      ev.preventDefault();
      ev.stopPropagation();
      this.close();
    }
  };

  Suggest.prototype.activate = function (option) {
    if (!option) { return; }
    if (option.dataset.q !== undefined) {
      this.input.value = option.dataset.q;
      this.input.focus();
      this.update();
      return;
    }
    var href = option.dataset.href || option.getAttribute('href');
    if (href) {
      this.remember(this.value());
      window.location.href = href;
    }
  };

  Suggest.prototype.remember = function (phrase) {
    if (!this.logged || this.recentRows <= 0 || fold(phrase).length < this.min) { return; }
    var key = fold(phrase);
    var list = readRecent().filter(function (x) { return fold(x) !== key; });
    list.unshift(phrase);
    writeRecent(list.slice(0, Math.max(this.recentRows, 10)));
  };

  Suggest.prototype.onClick = function (ev) {
    var clearRecent = ev.target.closest('[data-clear-recent]');
    if (clearRecent) {
      writeRecent([]);
      this.renderEmpty();
      this.input.focus();
      return;
    }
    var step = ev.target.closest('[data-step]');
    if (step) {
      var input = step.parentNode.querySelector('input');
      var min = parseInt(input.min, 10) || 1;
      input.value = String(Math.max(min, (parseInt(input.value, 10) || min) + parseInt(step.dataset.step, 10)));
      return;
    }
    var add = ev.target.closest('[data-add]');
    if (add) {
      this.addToCart(add);
      return;
    }
    if (ev.target.closest('.m4p-ss__qa, .m4p-ss__qty input, .m4p-ss__login')) {
      if (ev.target.closest('.m4p-ss__login')) { this.remember(this.value()); }
      return;
    }
    var chip = ev.target.closest('[data-q]');
    if (chip) {
      ev.preventDefault();
      this.activate(chip);
      return;
    }
    if (ev.target.closest('a[href]')) {
      this.remember(this.value());
      return;
    }
    var row = ev.target.closest('.m4p-ss__p');
    if (row && !ev.target.closest('.m4p-ss__pr')) { this.activate(row); }
  };

  Suggest.prototype.addToCart = function (button) {
    var row = button.closest('.m4p-ss__p');
    var qty = row.querySelector('.m4p-ss__qty input');
    var body = new URLSearchParams();
    body.set('ajax', '1');
    body.set('action', 'update');
    body.set('add', '1');
    body.set('id_product', button.dataset.add);
    body.set('id_product_attribute', button.dataset.attribute || '0');
    body.set('qty', qty ? String(Math.max(parseInt(qty.min, 10) || 1, parseInt(qty.value, 10) || 1)) : '1');
    body.set('token', this.d.token);
    var self = this;
    var old = row.querySelector('.m4p-ss__err');
    if (old) { old.remove(); }
    button.disabled = true;
    fetch(this.d.cart, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
      body: body.toString()
    }).then(function (response) {
      if (!response.ok) { throw new Error('HTTP ' + response.status); }
      return response.json();
    }).then(function (resp) {
      if (resp.hasError) {
        self.addError(row, (resp.errors || []).join(' ') || self.label('Error'));
        return;
      }
      row.classList.add('is-added');
      button.textContent = self.label('Added');
      if (window.prestashop && typeof window.prestashop.emit === 'function') {
        // Not "add-to-cart": ps_shoppingcart would open its modal over the list; the cart block still refreshes.
        window.prestashop.emit('updateCart', {
          reason: { idProduct: resp.id_product, idProductAttribute: resp.id_product_attribute, idCustomization: resp.id_customization, linkAction: 'm4p-searchsuggest', cart: resp.cart },
          resp: resp
        });
      }
    }).catch(function (error) {
      self.addError(row, self.label('Error'));
      if (window.console) { window.console.error('m4p_searchsuggest:', error); }
    }).then(function () {
      button.disabled = false;
    });
  };

  // Classes m4p-msg / m4p-msg--danger come from the theme's message component when it has one.
  Suggest.prototype.addError = function (row, message) {
    var note = document.createElement('div');
    note.className = 'm4p-msg m4p-msg--danger m4p-ss__err';
    note.setAttribute('role', 'alert');
    note.innerHTML = '<svg class="m4p-msg__icon m4p-ss__err-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg><p class="m4p-msg__body"></p>';
    note.querySelector('.m4p-msg__body').textContent = message;
    row.appendChild(note);
  };

  function init() {
    document.querySelectorAll('[data-m4p-ss]').forEach(function (root) {
      if (!root.m4pSearchSuggest) { root.m4pSearchSuggest = new Suggest(root); }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
