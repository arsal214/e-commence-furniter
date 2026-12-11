/* Styled dropdown over a <select>: the native select stays in the form, so submit and validation are unchanged.
   Long lists (> 8 options) get a search box inside the panel. An option's data-search adds words it also matches.
   Changing the select's options later: fire 'pg:options' on it to rebuild the list. */
window.pgDropdown = function (sel, opts) {
  if (sel.dataset.dd || sel.multiple) return; // once per select; multi-selects stay native
  sel.dataset.dd = '1'; opts = opts || {};
  var wrap = document.createElement('div'), btn = document.createElement('button'), panel = document.createElement('div'),
      list = document.createElement('ul'), search = null, act = -1;
  wrap.className = 'pg-dd'; btn.type = 'button'; btn.className = 'pg-dd__btn'; panel.className = 'pg-dd__panel'; list.setAttribute('role', 'listbox');
  btn.setAttribute('aria-haspopup', 'listbox'); btn.setAttribute('aria-expanded', 'false');
  if (opts.search || sel.options.length > 8) {
    search = document.createElement('input'); search.type = 'search'; search.className = 'pg-dd__search'; search.placeholder = opts.placeholder || 'Search…'; search.autocomplete = 'off';
    panel.appendChild(search);
  }
  panel.appendChild(list);
  var empty = document.createElement('li'), items = [];
  function build() {
    list.innerHTML = ''; empty.className = 'none'; empty.textContent = 'No match'; empty.hidden = true; list.appendChild(empty);
    items = Array.from(sel.options).map(function (o, i) {
      var li = document.createElement('li'); li.textContent = o.text; li.setAttribute('role', 'option');
      li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(i); });
      list.appendChild(li); return li;
    });
    btn.disabled = sel.disabled; act = -1; paint();
  }
  function visible() { return items.map(function (li, i) { return i; }).filter(function (i) { return !items[i].hidden; }); }
  function paint() {
    btn.textContent = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].text : '';
    items.forEach(function (li, i) { li.classList.toggle('sel', i === sel.selectedIndex); li.classList.toggle('act', i === act); });
  }
  function show() { if (items[act]) items[act].scrollIntoView({ block: 'nearest' }); }
  function filter() {
    var q = search ? search.value.trim().toLowerCase() : '';
    items.forEach(function (li, i) { var o = sel.options[i]; li.hidden = q !== '' && (o.text + ' ' + (o.dataset.search || '')).toLowerCase().indexOf(q) === -1; });
    var v = visible(); act = v.length ? v[0] : -1; empty.hidden = v.length > 0; paint(); show();
  }
  function open(v) {
    wrap.classList.toggle('open', v); btn.setAttribute('aria-expanded', v);
    if (v) { if (search) { search.value = ''; } items.forEach(function (li) { li.hidden = false; }); empty.hidden = true; act = sel.selectedIndex; paint(); show(); if (search) { search.focus(); } }
    else { act = -1; paint(); }
  }
  function pick(i) { sel.selectedIndex = i; sel.dispatchEvent(new Event('change', { bubbles: true })); open(false); btn.focus(); }
  function move(d) { var v = visible(), k = v.indexOf(act); if (!v.length) return; act = v[Math.max(0, Math.min(v.length - 1, k + d))]; paint(); show(); }
  function keys(e) {
    var isOpen = wrap.classList.contains('open');
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (!isOpen) { open(true); } else { move(e.key === 'ArrowDown' ? 1 : -1); } }
    else if ((e.key === 'Enter' || (e.key === ' ' && e.target === btn)) && isOpen) { e.preventDefault(); if (act > -1) pick(act); }
    else if (e.key === 'Escape' && isOpen) { e.preventDefault(); open(false); btn.focus(); }
  }
  btn.addEventListener('click', function () { open(!wrap.classList.contains('open')); });
  btn.addEventListener('keydown', function (e) {
    keys(e);
    if (!search && e.key.length === 1 && e.key !== ' ') { // short lists: type-ahead on the first letter
      var n = sel.options.length, from = sel.selectedIndex + 1;
      for (var k = 0; k < n; k++) { var j = (from + k) % n; if (sel.options[j].text.toLowerCase().indexOf(e.key.toLowerCase()) === 0) { sel.selectedIndex = j; act = j; paint(); show(); break; } }
    }
  });
  if (search) { search.addEventListener('input', filter); search.addEventListener('keydown', keys); }
  wrap.addEventListener('focusout', function (e) { if (!wrap.contains(e.relatedTarget)) open(false); });
  sel.addEventListener('change', paint);
  sel.addEventListener('pg:options', build);
  sel.classList.add('pg-dd__native'); sel.tabIndex = -1; sel.setAttribute('aria-hidden', 'true');
  ['width', 'minWidth', 'maxWidth', 'flex'].forEach(function (k) { if (sel.style[k]) wrap.style[k] = sel.style[k]; }); // keep the layout the select had
  sel.parentNode.insertBefore(wrap, sel.nextSibling); wrap.appendChild(btn); wrap.appendChild(panel); build();
};


/* Every select in a page that loads this file, unless it opts out with data-native. */
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('select:not([data-native])').forEach(function (sel) { pgDropdown(sel); });
});

/* File inputs: the upload zone shows the chosen file's name and size, and picked images get small previews.
   Delegated, so rows added later (colour/size photos) work too. */
document.addEventListener('change', function (e) {
  var inp = e.target;
  if (!inp.matches || !inp.matches('input[type=file]')) return;
  var files = Array.from(inp.files || []), f = files[0];
  var size = function (b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; };
  var zone = inp.closest('.pg-upload__zone');
  if (zone) {
    zone.classList.toggle('has', !!f);
    zone.querySelector('[data-file]').textContent = !f ? 'Choose a file' : files.length > 1 ? files.length + ' photos chosen' : f.name;
    zone.querySelector('[data-hint]').textContent = f ? size(files.reduce(function (t, x) { return t + x.size; }, 0)) + ' · click to change' : 'or drag it here';
  }
  var after = zone || inp, box = after.nextElementSibling;
  if (!box || !box.classList.contains('pg-thumbs')) { box = document.createElement('div'); box.className = 'pg-thumbs'; after.parentNode.insertBefore(box, after.nextSibling); }
  box.querySelectorAll('img').forEach(function (i) { URL.revokeObjectURL(i.src); });
  box.innerHTML = '';
  files.filter(function (x) { return /^image\//.test(x.type); }).forEach(function (x) {
    var fig = document.createElement('figure'), img = document.createElement('img'), cap = document.createElement('figcaption');
    img.src = URL.createObjectURL(x); img.alt = ''; cap.textContent = x.name;
    fig.appendChild(img); fig.appendChild(cap); box.appendChild(fig);
  });
  box.hidden = !box.children.length;
});
