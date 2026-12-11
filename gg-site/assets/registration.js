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
      if (panes[n].dataset.pending) pending();
      if (n === panes.length - 1) review();
      var top = form.getBoundingClientRect().top + window.scrollY - 90;
      window.scrollTo({ top: top, behavior: 'smooth' });
    }

    /* A field is skipped only when a show-rule hides it (other steps are hidden but still count). */
    function off(el) { var b = el.closest('[data-show]'); return !!(b && b.hidden); }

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
    /* Indian mobile: 10 digits starting 6-9. Outside India: + country code, then the number. */
    function phoneOk(v) {
      v = String(v).replace(/[\s\-().]/g, '');
      if (v.charAt(0) === '+') { var d = v.slice(1); if (!/^\d+$/.test(d)) return false; if (d.indexOf('91') === 0) return /^[6-9]\d{9}$/.test(d.slice(2)); return /^[1-9]\d{7,14}$/.test(d); }
      if (!/^\d+$/.test(v)) return false;
      return /^[6-9]\d{9}$/.test(v) || /^91[6-9]\d{9}$/.test(v) || /^0[6-9]\d{9}$/.test(v);
    }
    var PHONE_MSG = 'Indian mobile: 10 digits. Outside India: + country code, then the number (e.g. +1 2025550123).';
    var PAN_MSG = 'PAN must be 5 letters, 4 digits and 1 letter, e.g. ABCDE1234F.';
    form.addEventListener('input', function (e) { if (e.target.dataset && e.target.dataset.k === 'pan_no') { var a = e.target.selectionStart; e.target.value = e.target.value.toUpperCase(); try { e.target.setSelectionRange(a, a); } catch (x) { } } });
    function isHard(el) { return el.type !== 'file' && el.tagName !== 'FIELDSET' && el.value && el.value.trim() !== ''; }
    function fieldOk(el) {
      if (off(el)) return true;
      if (el.type === 'file') return !el.required || el.files.length > 0;
      if (el.required && !el.value.trim()) return false;
      if (el.value && el.type === 'email') return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(el.value.trim());
      if (el.value && el.type === 'tel') return phoneOk(el.value);
      if (el.value && el.dataset.k === 'pan_no') return /^[A-Z]{5}[0-9]{4}[A-Z]$/.test(el.value.trim().toUpperCase());
      if (el.value && el.pattern) return new RegExp('^(?:' + el.pattern + ')$').test(el.value.trim());
      return true;
    }
    function markTab(pane, n) {
      var t = tabs[panes.indexOf(pane)], b = t.querySelector('.rg-left');
      if (b) b.remove();
      if (n) { b = document.createElement('i'); b.className = 'rg-left'; b.textContent = n; t.appendChild(b); }
    }
    function check(pane) {
      var bad = [];
      pane.querySelectorAll('.rg-field').forEach(function (f) { f.classList.remove('rg-bad', 'rg-blank'); var m = f.querySelector('.rg-err'); if (m) m.remove(); });
      pane.querySelectorAll('input:not([type=checkbox]):not([type=hidden]), select, textarea').forEach(function (el) {
        if (el.closest('.gg-hp') || el.name === 'human') return;
        if (!fieldOk(el)) bad.push(el);
      });
      pane.querySelectorAll('fieldset[data-req]').forEach(function (fs) {
        if (!off(fs) && !fs.querySelector('input:checked')) bad.push(fs);
      });
      bad.forEach(function (el) {
        var f = el.closest('.rg-field');
        var hard = isHard(el); f.classList.add(pane.dataset.must || hard ? 'rg-bad' : 'rg-blank');
        var msg = document.createElement('small');
        msg.className = pane.dataset.must || hard ? 'rg-err' : 'rg-err rg-soft';
        msg.textContent = hard && el.type === 'tel' ? PHONE_MSG : hard && el.dataset.k === 'pan_no' ? PAN_MSG : hard && el.type === 'email' ? 'Please check this email address.' : hard && el.pattern ? 'Please check the format of this entry.' : !pane.dataset.must ? 'Not filled yet – it will go in your pending list.' : el.type === 'file' ? 'Please upload this document.' : el.type === 'email' && el.value ? 'Please check this email address.' : el.type === 'tel' && el.value ? 'Please enter a 10-digit mobile number.' : el.tagName === 'FIELDSET' ? 'Please tick at least one.' : 'Please fill this in.';
        f.appendChild(msg);
      });
      pane.querySelectorAll('.rg-sharesum').forEach(function (n) { n.remove(); });
      var shareBad = false;
      pane.querySelectorAll('.rg-people').forEach(function (box) {
        var sh = box.querySelectorAll('[data-k="share"]'), sum = 0, blank = 0;
        sh.forEach(function (x) { if (x.value === '') blank++; else sum += parseFloat(x.value) || 0; });
        var sumBad = sh.length && ((blank === 0 && sh.length > 1 && Math.abs(sum - 100) > 0.001) || sum > 100.001);
        if (sumBad) {
          shareBad = true;
          var m = document.createElement('p'); m.className = 'rg-err rg-sharesum';
          m.textContent = 'The shares add up to ' + Math.round(sum * 100) / 100 + '%. They must add up to exactly 100%.';
          box.after(m); m.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      });
      var hardBad = bad.filter(isHard);
      var old = pane.querySelector('.rg-skipnote'); if (old) old.remove();
      if (!pane.dataset.must) {
        if (hardBad.length || shareBad) {
          if (hardBad.length) { var f1 = hardBad[0].closest('.rg-field'); f1.scrollIntoView({ behavior: 'smooth', block: 'center' }); var p1 = f1.closest('.rg-person'); if (p1) p1.classList.add('rg-open'); }
          return false;
        }
        if (bad.length) {
          var note = document.createElement('p');
          note.className = 'rg-skipnote';
          note.textContent = bad.length + ' item' + (bad.length > 1 ? 's were' : ' was') + ' left blank on this step. You can continue; ' + (bad.length > 1 ? 'they are' : 'it is') + ' added to your pending list.';
          pane.querySelector('.rg-nav').before(note);
        }
        markTab(pane, bad.length);
        return true;
      }
      if (bad.length || shareBad) {
        var first = bad.length ? bad[0].closest('.rg-field') : null;
        if (!first) return false;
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

    /* ---- pending list (what is still missing) ---- */
    function missingIn(scope) {
      var out = [];
      scope.querySelectorAll('.rg-field').forEach(function (f) {
        if (off(f)) return;
        var el = f.querySelector('input:not([type=checkbox]), select, textarea'), fs = f.querySelector('fieldset[data-req]');
        var lab = ((f.querySelector('label,legend') || {}).textContent || '').replace('*', '').trim();
        if (fs) { if (!fs.querySelector('input:checked')) out.push(lab); return; }
        if (!el || !el.required) return;
        if (el.type === 'file' ? !el.files.length : !el.value.trim()) out.push((el.type === 'file' ? 'Document: ' : '') + lab);
      });
      return out;
    }
    function pending() {
      var html = '', count = 0;
      panes.forEach(function (p) {
        if (p.dataset.pending || p.dataset.must || !p.querySelector('.rg-field')) return;
        var title = p.querySelector('h2').textContent;
        var people = p.querySelectorAll('.rg-person');
        if (people.length) {
          var box = p.querySelector('.rg-people');
          people.forEach(function (c) {
            var m = missingIn(c);
            if (m.length) { count += m.length; html += '<h3>' + esc(c.querySelector('.rg-ph b').textContent) + '</h3><ul><li>' + m.map(esc).join('</li><li>') + '</li></ul>'; }
          });
          var shortBy = +box.dataset.min - people.length;
          if (shortBy > 0) { count++; html += '<h3>' + esc(title) + '</h3><ul><li>Details of ' + shortBy + ' more ' + esc(box.dataset.one.toLowerCase()) + '</li></ul>'; }
          var shares = p.querySelectorAll('[data-k="share"]'), sum = 0, any = false;
          shares.forEach(function (s) { if (s.value !== '') { any = true; sum += parseFloat(s.value) || 0; } });
          if (any && shares.length > 1 && Math.abs(sum - 100) > 0.01) { count++; html += '<h3>' + esc(title) + '</h3><ul><li>Share percentages add up to ' + Math.round(sum * 100) / 100 + '%; they should add up to 100%. Please correct or tell us.</li></ul>'; }
        } else {
          var m = missingIn(p);
          if (m.length) { count += m.length; html += '<h3>' + esc(title) + '</h3><ul><li>' + m.map(esc).join('</li><li>') + '</li></ul>'; }
        }
      });
      var box2 = form.querySelector('.rg-pending');
      box2.innerHTML = count
        ? '<div class="rg-pending-box"><p><b>' + count + ' item' + (count > 1 ? 's are' : ' is') + ' pending.</b> Go back to fill any of them now, or submit and send them later.</p>' + html + '</div>'
        : '<div class="rg-pending-ok"><b>Nothing pending.</b> All required details and documents are filled in.</div>';
    }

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
            if (off(f)) return;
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
      var mustPane = form.querySelector('.rg-pane[data-must]');
      if (mustPane && !check(mustPane)) { e.preventDefault(); show(panes.indexOf(mustPane)); setTimeout(function () { check(mustPane); }, 50); alert('Please fill in your name, mobile and email so that we can reach you.'); return; }
      var badPane = null;
      panes.forEach(function (pn) { if (!badPane && !pn.dataset.pending && !pn.dataset.must && !check(pn)) badPane = pn; });
      if (badPane) { e.preventDefault(); show(panes.indexOf(badPane)); setTimeout(function () { check(badPane); }, 60); alert('Some entries are not in the right format (PAN, mobile number or profit / share percentages). Please correct the marked fields.'); return; }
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
  /* A number box must never change by mouse wheel or arrow keys (e.g. 50 becoming 49.98). */
  document.addEventListener('wheel', function (e) { var t = e.target; if (t && t.type === 'number' && t.closest && t.closest('.rg-form')) { t.blur(); } }, { passive: true });
  document.addEventListener('keydown', function (e) { var t = e.target; if (t && t.type === 'number' && t.closest && t.closest('.rg-form') && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) { e.preventDefault(); } });
})();
