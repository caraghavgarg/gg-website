/* GG registration forms: steps, people cards, checks, photo shrinking, review. Nothing is stored in the browser. */
(function () {
  'use strict';
  document.querySelectorAll('form.rg-form').forEach(function (form) {
    var tabs = Array.prototype.slice.call(form.querySelectorAll('.rg-steps [data-step]'));
    var panes = Array.prototype.slice.call(form.querySelectorAll('.rg-pane'));
    var maxFile = +form.dataset.maxfile || 5242880, maxTotal = +form.dataset.maxtotal || 60000000;
    var cur = 0;

    function show(n) {
      cur = n;
      panes.forEach(function (p, i) { p.hidden = i !== n; });
      tabs.forEach(function (t, i) { t.setAttribute('aria-selected', i === n ? 'true' : 'false'); t.classList.toggle('done', i < n); });
      if (n === panes.length - 1) review();
      var top = form.getBoundingClientRect().top + window.scrollY - 90;
      window.scrollTo({ top: top, behavior: 'smooth' });
    }

    /* ---- conditional fields ---- */
    function applyShow(scope) {
      (scope || form).querySelectorAll('[data-show]').forEach(function (box) {
        var rule = JSON.parse(box.dataset.show), ok = true, host = box.closest('.rg-person') || box.closest('.rg-pane');
        Object.keys(rule).forEach(function (k) {
          var src = host.querySelector('[data-k="' + k + '"]');
          if (!src || rule[k].indexOf(src.value) < 0) ok = false;
        });
        box.hidden = !ok;
      });
    }
    form.addEventListener('change', function (e) { if (e.target.matches('select')) applyShow(); });

    /* ---- validation of one step ---- */
    function fieldOk(el) {
      if (el.closest('[hidden]')) return true;
      if (el.type === 'file') return !el.required || el.files.length > 0;
      if (el.required && !el.value.trim()) return false;
      if (el.value && el.type === 'email') return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(el.value.trim());
      if (el.value && el.type === 'tel') return el.value.replace(/\D/g, '').length >= 10;
      if (el.value && el.pattern) return new RegExp('^(?:' + el.pattern + ')$').test(el.value.trim());
      return true;
    }
    function check(pane) {
      var bad = [];
      pane.querySelectorAll('.rg-field').forEach(function (f) { f.classList.remove('rg-bad'); var m = f.querySelector('.rg-err'); if (m) m.remove(); });
      pane.querySelectorAll('input:not([type=checkbox]):not([type=hidden]), select, textarea').forEach(function (el) {
        if (el.closest('.gg-hp') || el.name === 'human') return;
        if (!fieldOk(el)) bad.push(el);
      });
      pane.querySelectorAll('fieldset[data-req]').forEach(function (fs) {
        if (!fs.closest('[hidden]') && !fs.querySelector('input:checked')) bad.push(fs);
      });
      bad.forEach(function (el) {
        var f = el.closest('.rg-field');
        f.classList.add('rg-bad');
        var msg = document.createElement('small');
        msg.className = 'rg-err';
        msg.textContent = el.type === 'file' ? 'Please upload this document.' : el.type === 'email' && el.value ? 'Please check this email address.' : el.type === 'tel' && el.value ? 'Please enter a 10-digit mobile number.' : el.tagName === 'FIELDSET' ? 'Please tick at least one.' : 'Please fill this in.';
        f.appendChild(msg);
      });
      var shares = pane.querySelectorAll('[data-k="share"]');
      if (!bad.length && shares.length > 1) {
        var sum = 0;
        shares.forEach(function (s) { sum += parseFloat(s.value) || 0; });
        if (Math.abs(sum - 100) > 0.01) {
          alert('The share percentages add up to ' + Math.round(sum * 100) / 100 + '%. They should add up to 100%.');
          return false;
        }
      }
      if (bad.length) {
        var first = bad[0].closest('.rg-field');
        first.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var p = first.closest('.rg-person');
        if (p) p.classList.add('rg-open');
        return false;
      }
      return true;
    }

    form.addEventListener('click', function (e) {
      var t = e.target;
      if (t.closest('.rg-next')) { if (check(panes[cur])) show(cur + 1); }
      else if (t.closest('.rg-prev')) { show(cur - 1); }
      else if (t.closest('.rg-steps [data-step]')) {
        var n = +t.closest('[data-step]').dataset.step;
        if (n <= cur) { show(n); return; }
        for (var i = cur; i < n; i++) { if (!check(panes[i])) { show(i); check(panes[i]); return; } }
        show(n);
      }
      else if (t.closest('.rg-add')) { addPerson(t.closest('.rg-pane')); }
      else if (t.closest('.rg-del')) {
        var box = t.closest('.rg-people'), card = t.closest('.rg-person');
        if (box.querySelectorAll('.rg-person').length <= +box.dataset.min) { alert('At least ' + box.dataset.min + ' ' + box.dataset.one.toLowerCase() + (box.dataset.min > 1 ? 's are' : ' is') + ' needed.'); return; }
        if (confirm('Remove this ' + box.dataset.one.toLowerCase() + '?')) { card.remove(); renumber(box); }
      }
      else if (t.closest('.rg-ph b')) { t.closest('.rg-person').classList.toggle('rg-open'); }
    });

    /* ---- people ---- */
    var seq = 100;
    function addPerson(pane) {
      var box = pane.querySelector('.rg-people'), tpl = pane.querySelector('template.rg-tpl');
      if (box.querySelectorAll('.rg-person').length >= +box.dataset.max) { alert('You can add up to ' + box.dataset.max + '.'); return; }
      box.querySelectorAll('.rg-person').forEach(function (p) { p.classList.remove('rg-open'); });
      var html = tpl.innerHTML.replace(/__I__/g, String(seq++));
      box.insertAdjacentHTML('beforeend', html);
      var card = box.lastElementChild;
      card.classList.add('rg-open');
      renumber(box); applyShow(card); bindFiles(card);
      card.querySelector('input,select').focus();
    }
    function renumber(box) {
      box.querySelectorAll('.rg-person').forEach(function (p, i) {
        p.querySelector('.rg-n').textContent = i + 1;
        var nm = p.querySelector('[data-k="name"]');
        p.querySelector('.rg-who') && p.querySelector('.rg-who').remove();
        if (nm && nm.value) { var s = document.createElement('span'); s.className = 'rg-who'; s.textContent = ' – ' + nm.value; p.querySelector('.rg-ph b').appendChild(s); }
      });
    }
    form.addEventListener('change', function (e) { if (e.target.matches('[data-k="name"]')) renumber(e.target.closest('.rg-people')); });
    form.querySelectorAll('.rg-person').forEach(function (p, i) { if (i === 0) p.classList.add('rg-open'); });

    /* ---- files: shrink photos, check size ---- */
    function shrink(input) {
      var f = input.files[0], hint = input.parentNode.querySelector('.rg-fhint');
      if (!f) { hint.textContent = ''; return; }
      if (!/\.(pdf|jpe?g|png)$/i.test(f.name)) { input.value = ''; hint.textContent = 'Only PDF, JPG or PNG files can be uploaded.'; hint.className = 'rg-fhint rg-warn'; return; }
      hint.className = 'rg-fhint';
      if (!/^image\/(jpeg|png)$/.test(f.type) || f.size < 400000 || !window.DataTransfer) { tell(); return; }
      var img = new Image(), url = URL.createObjectURL(f);
      img.onload = function () {
        var max = input.dataset.img ? 900 : 1800, w = img.width, h = img.height, r = Math.min(1, max / Math.max(w, h));
        var c = document.createElement('canvas'); c.width = Math.round(w * r); c.height = Math.round(h * r);
        var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url);
        c.toBlob(function (b) {
          if (b && b.size < f.size) {
            var dt = new DataTransfer();
            dt.items.add(new File([b], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
            input.files = dt.files;
          }
          tell();
        }, 'image/jpeg', 0.82);
      };
      img.onerror = tell;
      img.src = url;
      function tell() {
        var s = input.files[0];
        if (s && s.size > maxFile) { input.value = ''; hint.textContent = 'This file is too large (over ' + Math.round(maxFile / 1048576) + ' MB). Please use a smaller scan.'; hint.className = 'rg-fhint rg-warn'; return; }
        hint.textContent = s ? '✓ ' + s.name + ' (' + Math.max(1, Math.round(s.size / 1024)) + ' KB)' : '';
      }
    }
    function bindFiles(scope) { scope.querySelectorAll('input[type=file]').forEach(function (i) { i.addEventListener('change', function () { shrink(i); }); }); }
    bindFiles(form);

    /* ---- review ---- */
    function review() {
      var out = '';
      panes.slice(0, -1).forEach(function (p) {
        out += '<h3>' + esc(p.querySelector('h2').textContent) + '</h3>';
        var people = p.querySelectorAll('.rg-person');
        var groups = people.length ? people : [p];
        Array.prototype.forEach.call(groups, function (g, gi) {
          if (people.length) out += '<h4>' + esc(g.querySelector('.rg-ph b').textContent) + '</h4>';
          out += '<dl>';
          g.querySelectorAll('.rg-field').forEach(function (f) {
            if (f.closest('[hidden]')) return;
            var lab = (f.querySelector('label,legend') || {}).textContent || '', val = '';
            var inp = f.querySelector('input:not([type=checkbox]),select,textarea');
            if (f.querySelector('fieldset')) val = Array.prototype.map.call(f.querySelectorAll('input:checked'), function (c) { return c.value; }).join(', ');
            else if (inp && inp.type === 'file') val = inp.files.length ? '📎 ' + inp.files[0].name : '';
            else if (inp) val = inp.value;
            if (val) out += '<dt>' + esc(lab.replace('*', '').trim()) + '</dt><dd>' + esc(val) + '</dd>';
          });
          out += '</dl>';
        });
      });
      form.querySelector('.rg-review').innerHTML = out;
    }
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

    /* ---- submit ---- */
    form.addEventListener('submit', function (e) {
      var total = 0;
      form.querySelectorAll('input[type=file]').forEach(function (i) { if (i.files[0]) total += i.files[0].size; });
      var human = form.querySelector('[name=human]'), consent = form.querySelector('[name=consent]');
      if (!human.value.trim()) { e.preventDefault(); alert('Please answer the check question.'); human.focus(); return; }
      if (!consent.checked) { e.preventDefault(); alert('Please tick the confirmation box.'); return; }
      if (total > maxTotal) { e.preventDefault(); alert('All files together are ' + Math.round(total / 1048576) + ' MB, more than the ' + Math.round(maxTotal / 1048576) + ' MB that can be sent at once. Please use smaller scans (or send some documents to us by email).'); return; }
      form.querySelector('.rg-submit').disabled = true;
      form.querySelector('.rg-progress').hidden = false;
    });

    /* Start clean every time the page is shown (no data kept in the browser). */
    window.addEventListener('pageshow', function (e) { if (e.persisted) form.reset(); });
    applyShow();
  });
})();
