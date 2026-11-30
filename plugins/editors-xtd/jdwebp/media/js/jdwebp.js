/**
 * JD WebP editor button: a small dialog that builds {jdwebp image, alt} tags.
 *
 * Plain ES5 with no dependencies, so it runs in the Joomla 3 admin as well as
 * Joomla 4, 5 and 6.
 *
 * @copyright  Copyright (C) 2020 - 2026 Jawad Ul Hassan. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE
 */
(function (window, document) {
  'use strict';

  if (window.JdWebp) {
    return;
  }

  var PAGE = 60;
  var cache = {};
  var state = null;

  function el(tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) { node.className = cls; }
    if (text !== undefined && text !== null) { node.textContent = text; }
    return node;
  }

  function addStyles() {
    if (document.getElementById('jdwebp-styles')) { return; }
    var css = ''
      + '.jdwebp-overlay{position:fixed;inset:0;top:0;left:0;right:0;bottom:0;z-index:100000;background:rgba(0,0,0,.55);display:flex;align-items:center;justify-content:center;padding:16px;box-sizing:border-box}'
      + '.jdwebp-dialog{background:#fff;color:#1d2125;width:100%;max-width:860px;max-height:92vh;display:flex;flex-direction:column;border-radius:8px;box-shadow:0 12px 40px rgba(0,0,0,.35);font:14px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;box-sizing:border-box}'
      + '.jdwebp-dialog *{box-sizing:border-box}'
      + '.jdwebp-head{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid #e3e6ea}'
      + '.jdwebp-head h3{margin:0;font-size:17px;font-weight:600}'
      + '.jdwebp-x{background:none;border:0;font-size:24px;line-height:1;cursor:pointer;color:#555;padding:0 4px}'
      + '.jdwebp-body{padding:14px 18px;overflow:auto;flex:1}'
      + '.jdwebp-search{width:100%;padding:8px 10px;border:1px solid #c8cdd2;border-radius:5px;margin-bottom:10px;font:inherit}'
      + '.jdwebp-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:8px;max-height:300px;overflow:auto;padding:2px}'
      + '.jdwebp-item{border:2px solid transparent;border-radius:6px;background:#f3f5f7;cursor:pointer;padding:4px;text-align:center;overflow:hidden}'
      + '.jdwebp-item:hover,.jdwebp-item:focus{border-color:#8fb3e0;outline:0}'
      + '.jdwebp-item.is-selected{border-color:#2a69b8;background:#e8f0fb}'
      + '.jdwebp-item img{display:block;width:100%;height:80px;object-fit:cover;border-radius:4px;background:#e3e6ea}'
      + '.jdwebp-item span{display:block;font-size:11px;margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#444}'
      + '.jdwebp-msg{padding:20px;text-align:center;color:#666;grid-column:1/-1}'
      + '.jdwebp-more{grid-column:1/-1;padding:8px;border:1px dashed #c8cdd2;border-radius:5px;background:#fff;cursor:pointer;font:inherit}'
      + '.jdwebp-field{margin-top:14px}'
      + '.jdwebp-field label{display:block;font-weight:600;margin-bottom:4px}'
      + '.jdwebp-field input{width:100%;padding:8px 10px;border:1px solid #c8cdd2;border-radius:5px;font:inherit}'
      + '.jdwebp-field small{display:block;color:#666;margin-top:3px}'
      + '.jdwebp-field input.is-invalid{border-color:#c52827}'
      + '.jdwebp-code{display:block;margin-top:4px;padding:8px 10px;background:#f3f5f7;border-radius:5px;font:13px/1.4 SFMono-Regular,Consolas,monospace;word-break:break-all;color:#1d2125}'
      + '.jdwebp-foot{display:flex;justify-content:flex-end;gap:8px;padding:12px 18px;border-top:1px solid #e3e6ea}'
      + '.jdwebp-btn{padding:8px 16px;border-radius:5px;border:1px solid #c8cdd2;background:#fff;cursor:pointer;font:inherit}'
      + '.jdwebp-btn-primary{background:#2a69b8;border-color:#2a69b8;color:#fff}'
      + '.jdwebp-btn-primary:hover{background:#225592}';
    var style = el('style');
    style.id = 'jdwebp-styles';
    style.appendChild(document.createTextNode(css));
    (document.head || document.documentElement).appendChild(style);
  }

  /**
   * Build the tag. Commas and braces in the path are URL encoded (the content
   * plugin decodes them); braces in the alt text are removed.
   */
  function buildTag(path, alt) {
    path = String(path || '').trim().replace(/,/g, '%2C').replace(/\{/g, '%7B').replace(/\}/g, '%7D');
    alt = String(alt || '').replace(/[{}]/g, '').replace(/\s+/g, ' ').trim();
    if (!path) { return ''; }
    return '{jdwebp ' + path + (alt ? ', ' + alt : '') + '}';
  }

  function insertIntoEditor(editorId, text) {
    var J = window.Joomla;

    // Joomla 4, 5 and 6 (and Joomla 3.7+ editors that register themselves).
    if (J && J.editors && J.editors.instances && J.editors.instances[editorId]
      && typeof J.editors.instances[editorId].replaceSelection === 'function') {
      J.editors.instances[editorId].replaceSelection(text);
      return;
    }

    // Joomla 3.
    if (typeof window.jInsertEditorText === 'function') {
      window.jInsertEditorText(text, editorId);
      return;
    }

    // Last resort: a plain textarea.
    var area = document.getElementById(editorId);
    if (area && typeof area.value === 'string') {
      var start = area.selectionStart || area.value.length;
      var end = area.selectionEnd || start;
      area.value = area.value.slice(0, start) + text + area.value.slice(end);
    }
  }

  function loadImages(config, done) {
    if (cache[config.ajax]) {
      done(null, cache[config.ajax]);
      return;
    }
    var xhr = new XMLHttpRequest();
    xhr.open('GET', config.ajax, true);
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.onreadystatechange = function () {
      if (xhr.readyState !== 4) { return; }
      var data = null;
      try {
        var json = JSON.parse(xhr.responseText);
        if (json && json.success && json.data) {
          // com_ajax wraps plugin results in an array.
          data = Array.isArray(json.data) ? json.data[0] : json.data;
        }
      } catch (e) {
        data = null;
      }
      if (xhr.status !== 200 || !data || !Array.isArray(data.images)) {
        done(new Error('load'));
        return;
      }
      cache[config.ajax] = data;
      done(null, data);
    };
    xhr.send();
  }

  function close() {
    if (!state) { return; }
    document.removeEventListener('keydown', state.onKey, true);
    if (state.overlay.parentNode) { state.overlay.parentNode.removeChild(state.overlay); }
    if (state.lastFocus && state.lastFocus.focus) { state.lastFocus.focus(); }
    state = null;
  }

  function getConfig(editorId) {
    var base = (window.Joomla && typeof window.Joomla.getOptions === 'function')
      ? window.Joomla.getOptions('plg_editors-xtd_jdwebp') : null;
    var config = {};
    var key;
    base = base || {};
    for (key in base) {
      if (Object.prototype.hasOwnProperty.call(base, key)) { config[key] = base[key]; }
    }
    config.editor = editorId;
    config.root = config.root || '/';
    return config;
  }

  /**
   * Open the dialog. Takes the editor id (from the editor button), or a full
   * config object.
   */
  function open(config) {
    if (typeof config === 'string') {
      config = getConfig(config);
    }
    close();
    addStyles();

    var s = config.strings || {};
    var overlay = el('div', 'jdwebp-overlay');
    var dialog = el('div', 'jdwebp-dialog');
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-label', s.title || 'Insert WebP image');

    var head = el('div', 'jdwebp-head');
    head.appendChild(el('h3', null, s.title || 'Insert WebP image'));
    var x = el('button', 'jdwebp-x', '×');
    x.type = 'button';
    x.setAttribute('aria-label', s.cancel || 'Cancel');
    head.appendChild(x);

    var body = el('div', 'jdwebp-body');
    var search = el('input', 'jdwebp-search');
    search.type = 'search';
    search.placeholder = s.search || 'Search images';
    var grid = el('div', 'jdwebp-grid');
    grid.setAttribute('role', 'listbox');
    grid.appendChild(el('div', 'jdwebp-msg', s.loading || 'Loading images...'));

    var pathField = el('div', 'jdwebp-field');
    var pathLabel = el('label', null, s.image || 'Image');
    var pathInput = el('input');
    pathInput.type = 'text';
    pathInput.id = 'jdwebp-path';
    pathLabel.setAttribute('for', pathInput.id);
    pathField.appendChild(pathLabel);
    pathField.appendChild(pathInput);
    pathField.appendChild(el('small', null, s.imageTip || ''));

    var altField = el('div', 'jdwebp-field');
    var altLabel = el('label', null, s.alt || 'Alt text');
    var altInput = el('input');
    altInput.type = 'text';
    altInput.id = 'jdwebp-alt';
    altLabel.setAttribute('for', altInput.id);
    altField.appendChild(altLabel);
    altField.appendChild(altInput);
    altField.appendChild(el('small', null, s.altTip || ''));

    var previewField = el('div', 'jdwebp-field');
    previewField.appendChild(el('label', null, s.preview || 'Shortcode'));
    var code = el('code', 'jdwebp-code', '{jdwebp }');
    previewField.appendChild(code);

    body.appendChild(search);
    body.appendChild(grid);
    body.appendChild(pathField);
    body.appendChild(altField);
    body.appendChild(previewField);

    var foot = el('div', 'jdwebp-foot');
    var cancel = el('button', 'jdwebp-btn', s.cancel || 'Cancel');
    cancel.type = 'button';
    var insert = el('button', 'jdwebp-btn jdwebp-btn-primary', s.insert || 'Insert');
    insert.type = 'button';
    foot.appendChild(cancel);
    foot.appendChild(insert);

    dialog.appendChild(head);
    dialog.appendChild(body);
    dialog.appendChild(foot);
    overlay.appendChild(dialog);
    document.body.appendChild(overlay);

    state = {
      overlay: overlay,
      lastFocus: document.activeElement,
      images: [],
      shown: PAGE,
      onKey: function (e) {
        if (e.key === 'Escape' || e.keyCode === 27) {
          e.preventDefault();
          e.stopPropagation();
          close();
        }
      }
    };

    function updatePreview() {
      pathInput.classList.remove('is-invalid');
      code.textContent = buildTag(pathInput.value, altInput.value) || '{jdwebp }';
    }

    function select(path, item) {
      var current = grid.querySelectorAll('.is-selected');
      for (var i = 0; i < current.length; i++) {
        current[i].classList.remove('is-selected');
        current[i].setAttribute('aria-selected', 'false');
      }
      if (item) {
        item.classList.add('is-selected');
        item.setAttribute('aria-selected', 'true');
      }
      pathInput.value = path;
      updatePreview();
    }

    function render() {
      if (!state) { return; }
      var q = search.value.trim().toLowerCase();
      var list = q ? state.images.filter(function (p) { return p.toLowerCase().indexOf(q) !== -1; }) : state.images;
      grid.textContent = '';

      if (!list.length) {
        grid.appendChild(el('div', 'jdwebp-msg', s.none || 'No images found.'));
        return;
      }

      list.slice(0, state.shown).forEach(function (path) {
        var item = el('div', 'jdwebp-item');
        item.tabIndex = 0;
        item.setAttribute('role', 'option');
        item.setAttribute('aria-selected', path === pathInput.value ? 'true' : 'false');
        item.title = path;
        if (path === pathInput.value) { item.classList.add('is-selected'); }
        var img = el('img');
        img.loading = 'lazy';
        img.alt = '';
        img.src = config.root + path.split('/').map(encodeURIComponent).join('/');
        item.appendChild(img);
        item.appendChild(el('span', null, path.split('/').pop()));
        item.addEventListener('click', function () { select(path, item); });
        item.addEventListener('dblclick', function () { select(path, item); doInsert(); });
        item.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(path, item); }
        });
        grid.appendChild(item);
      });

      if (list.length > state.shown) {
        var more = el('button', 'jdwebp-more', (s.more || 'Show more') + ' (' + (list.length - state.shown) + ')');
        more.type = 'button';
        more.addEventListener('click', function () { state.shown += PAGE * 2; render(); });
        grid.appendChild(more);
      }
    }

    function doInsert() {
      var tag = buildTag(pathInput.value, altInput.value);
      if (!tag) {
        pathInput.classList.add('is-invalid');
        pathInput.setAttribute('aria-invalid', 'true');
        pathInput.placeholder = s.required || 'Choose an image first';
        pathInput.focus();
        return;
      }
      var editorId = config.editor;
      close();
      insertIntoEditor(editorId, tag);
    }

    x.addEventListener('click', close);
    cancel.addEventListener('click', close);
    insert.addEventListener('click', doInsert);
    overlay.addEventListener('mousedown', function (e) { if (e.target === overlay) { close(); } });
    search.addEventListener('input', function () { if (state) { state.shown = PAGE; render(); } });
    pathInput.addEventListener('input', updatePreview);
    altInput.addEventListener('input', updatePreview);
    altInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); doInsert(); } });
    document.addEventListener('keydown', state.onKey, true);

    search.focus();

    var mine = state;
    loadImages(config, function (err, data) {
      if (state !== mine) { return; }
      if (err) {
        grid.textContent = '';
        grid.appendChild(el('div', 'jdwebp-msg', s.error || 'Could not load the image list. You can still type an image path below.'));
        return;
      }
      state.images = data.images;
      render();
    });
  }

  window.JdWebp = { open: open, close: close, buildTag: buildTag };
}(window, document));
