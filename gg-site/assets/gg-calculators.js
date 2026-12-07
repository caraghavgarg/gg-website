/* GG Associates – calculators. Each widget is a <div data-calc="name">; see gg-site plugin [gg_calculator]. */
(function () {
  var inr = function (n) {
    if (!isFinite(n)) return '—';
    return '₹ ' + Math.round(n).toLocaleString('en-IN');
  };
  var inr2 = function (n) {
    if (!isFinite(n)) return '—';
    return '₹ ' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };
  var num = function (el) { var v = parseFloat(String(el.value).replace(/,/g, '')); return isNaN(v) ? 0 : v; };
  var fmtDate = function (d) {
    return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
  };
  var addDays = function (d, n) { var x = new Date(d); x.setDate(x.getDate() + n); return x; };
  var parseDate = function (s) { if (!s) return null; var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); };
  var row = function (k, v, strong) {
    return '<div class="calc-row' + (strong ? ' calc-total' : '') + '"><span>' + k + '</span><b>' + v + '</b></div>';
  };

  var CALCS = {
    gst: {
      title: 'GST Calculator',
      sub: 'Add GST to a price, or extract GST from an inclusive amount.',
      form:
        '<label>Amount (₹)<input type="number" min="0" step="0.01" name="amt" value="10000"></label>' +
        '<label>GST rate<select name="rate">' +
        ['0.25', '1.5', '3', '5', '12', '18', '28', '40'].map(function (r) {
          return '<option value="' + r + '"' + (r === '18' ? ' selected' : '') + '>' + r + '%</option>';
        }).join('') + '</select></label>' +
        '<label>Calculation<select name="mode"><option value="add">Add GST (amount is taxable value)</option><option value="remove">Remove GST (amount is GST-inclusive)</option></select></label>' +
        '<label>Supply<select name="sup"><option value="intra">Within state (CGST + SGST)</option><option value="inter">Inter-state (IGST)</option></select></label>',
      run: function (f) {
        var a = num(f.amt), r = parseFloat(f.rate.value), base, tax;
        if (f.mode.value === 'add') { base = a; tax = a * r / 100; }
        else { base = a * 100 / (100 + r); tax = a - base; }
        var out = row('Taxable value', inr2(base));
        if (f.sup.value === 'intra') {
          out += row('CGST @ ' + r / 2 + '%', inr2(tax / 2)) + row('SGST @ ' + r / 2 + '%', inr2(tax / 2));
        } else out += row('IGST @ ' + r + '%', inr2(tax));
        return out + row('Invoice value', inr2(base + tax), true);
      }
    },

    gstinterest: {
      title: 'GST Interest on Late Payment',
      sub: 'Simple interest under section 50 of the CGST Act, on the tax paid late in cash.',
      form:
        '<label>Tax paid late (₹)<input type="number" min="0" name="tax" value="50000"></label>' +
        '<label>Interest rate (% p.a.)<input type="number" min="0" step="0.01" name="rate" value="18"></label>' +
        '<label>Due date<input type="date" name="due"></label>' +
        '<label>Date of payment<input type="date" name="paid"></label>',
      init: function (f) {
        var t = new Date(), d = new Date(t.getFullYear(), t.getMonth() - 1, 20);
        f.due.valueAsDate = new Date(Date.UTC(d.getFullYear(), d.getMonth(), 20));
        f.paid.valueAsDate = new Date(Date.UTC(t.getFullYear(), t.getMonth(), t.getDate()));
      },
      run: function (f) {
        var due = parseDate(f.due.value), paid = parseDate(f.paid.value);
        if (!due || !paid) return row('Enter both dates', '');
        var days = Math.max(0, Math.round((paid - due) / 864e5));
        var int = num(f.tax) * num(f.rate) / 100 * days / 365;
        return row('Days of delay', days) + row('Interest payable', inr(int), true);
      },
      note: 'Rate is editable. Interest runs from the day after the due date up to the date of payment.'
    },

    agm: {
      title: 'ROC Filing Due Dates (from AGM)',
      sub: 'AOC-4, MGT-7/7A and ADT-1 due dates counted from the date of the AGM.',
      form:
        '<label>Financial year ended<input type="date" name="fye"></label>' +
        '<label>Date of AGM<input type="date" name="agm"></label>' +
        '<label class="calc-check"><input type="checkbox" name="first"> This is the company\'s first AGM</label>',
      init: function (f) {
        var y = new Date().getFullYear(), m = new Date().getMonth();
        var fy = m >= 3 ? y : y - 1;
        f.fye.value = fy + '-03-31';
        f.agm.value = fy + '-09-30';
      },
      run: function (f) {
        var fye = parseDate(f.fye.value), agm = parseDate(f.agm.value);
        if (!fye || !agm) return row('Enter both dates', '');
        var last = new Date(fye.getFullYear(), fye.getMonth() + (f.first.checked ? 9 : 6) + 1, 0);
        var late = agm > last;
        return row('Last date to hold AGM (s.96)', fmtDate(last) + (late ? ' ⚠' : '')) +
          row('ADT-1 (15 days from AGM)', fmtDate(addDays(agm, 15))) +
          row('AOC-4 (30 days from AGM)', fmtDate(addDays(agm, 30)), true) +
          row('MGT-7 / MGT-7A (60 days from AGM)', fmtDate(addDays(agm, 60)), true);
      },
      note: 'One Person Companies file AOC-4 within 180 days of year-end. AGM time limit can be extended by the ROC.'
    },

    gratuity: {
      title: 'Gratuity Calculator',
      sub: '15 days\' wages for each completed year of service (wages ÷ 26 × 15).',
      form:
        '<label>Last drawn monthly wages – Basic + DA (₹)<input type="number" min="0" name="w" value="40000"></label>' +
        '<label>Years of service<input type="number" min="0" name="y" value="10"></label>' +
        '<label>Additional months<input type="number" min="0" max="11" name="m" value="7"></label>',
      run: function (f) {
        var yrs = Math.floor(num(f.y)) + (num(f.m) > 6 ? 1 : 0);
        var g = num(f.w) * 15 / 26 * yrs, cap = 2000000;
        return row('Service counted (part-year over 6 months = 1 year)', yrs + ' years') +
          row('Gratuity as per formula', inr(g)) +
          row('Gratuity payable (ceiling ₹20 lakh)', inr(Math.min(g, cap)), true);
      },
      note: 'Normally needs 5 years\' continuous service (not required on death or disablement). Fixed-term employees are eligible after 1 year under the Code on Social Security, 2020.'
    },

    pfesi: {
      title: 'PF & ESI Contribution Calculator',
      sub: 'Monthly employee and employer contributions.',
      form:
        '<label>PF wages per month – Basic + DA (₹)<input type="number" min="0" name="pf" value="18000"></label>' +
        '<label>Gross wages per month (for ESI) (₹)<input type="number" min="0" name="gross" value="20000"></label>' +
        '<label class="calc-check"><input type="checkbox" name="cap" checked> Restrict PF to ₹15,000 wage ceiling</label>',
      run: function (f) {
        var w = num(f.pf), pw = f.cap.checked ? Math.min(w, 15000) : w, ew = Math.min(w, 15000);
        var ee = pw * 0.12, eps = Math.min(ew * 0.0833, 1250), er = pw * 0.12 - eps;
        var edli = ew * 0.005, admin = pw * 0.005;
        var g = num(f.gross), esiOn = g <= 21000;
        var out = row('Employee PF (12%)', inr(ee)) +
          row('Employer – EPS (8.33%, max ₹1,250)', inr(eps)) +
          row('Employer – EPF (balance of 12%)', inr(er)) +
          row('Employer – EDLI (0.5%) + Admin (0.5%)', inr(edli + admin)) +
          row('Total PF deposit', inr(ee + eps + er + edli + admin), true);
        out += esiOn
          ? row('Employee ESI (0.75%)', inr(g * 0.0075)) + row('Employer ESI (3.25%)', inr(g * 0.0325)) +
            row('Total ESI deposit', inr(g * 0.04), true)
          : row('ESI', 'Not applicable (gross wages above ₹21,000)');
        return out;
      },
      note: 'Under the Labour Codes, allowances above 50% of total remuneration are added back to "wages". Minimum EPF admin charge rules not applied.'
    },

    deposit: {
      title: 'FD / PPF Maturity Calculator',
      sub: 'Maturity value of a fixed deposit, or of yearly PPF deposits.',
      form:
        '<label>Investment<select name="t"><option value="fd">Fixed deposit (one-time amount)</option><option value="ppf">PPF (same amount every year)</option></select></label>' +
        '<label>Amount (₹)<input type="number" min="0" name="p" value="150000"></label>' +
        '<label>Interest rate (% p.a.)<input type="number" min="0" step="0.01" name="r" value="7.1"></label>' +
        '<label>Period (years)<input type="number" min="1" name="n" value="15"></label>' +
        '<label>Compounding (FD)<select name="m"><option value="4">Quarterly</option><option value="2">Half-yearly</option><option value="12">Monthly</option><option value="1">Yearly</option></select></label>',
      run: function (f) {
        var P = num(f.p), r = num(f.r) / 100, n = Math.max(1, Math.round(num(f.n))), v, inv;
        if (f.t.value === 'fd') { var m = parseInt(f.m.value, 10); v = P * Math.pow(1 + r / m, m * n); inv = P; }
        else { v = r === 0 ? P * n : P * ((Math.pow(1 + r, n) - 1) / r) * (1 + r); inv = P * n; }
        return row('Total invested', inr(inv)) + row('Interest earned', inr(v - inv)) + row('Maturity value', inr(v), true);
      },
      note: 'PPF assumes each deposit is made at the start of the year and interest is compounded yearly. Rates are editable; check the current notified rate.'
    },

    emi: {
      title: 'Loan EMI Calculator',
      sub: 'Equated monthly instalment for term loans and project finance.',
      form:
        '<label>Loan amount (₹)<input type="number" min="0" name="p" value="2500000"></label>' +
        '<label>Interest rate (% p.a.)<input type="number" min="0" step="0.01" name="r" value="9.5"></label>' +
        '<label>Tenure (months)<input type="number" min="1" name="n" value="84"></label>',
      run: function (f) {
        var P = num(f.p), r = num(f.r) / 1200, n = Math.max(1, Math.round(num(f.n)));
        var e = r === 0 ? P / n : P * r * Math.pow(1 + r, n) / (Math.pow(1 + r, n) - 1);
        return row('Monthly EMI', inr(e), true) + row('Total interest', inr(e * n - P)) + row('Total amount payable', inr(e * n));
      }
    }
  };

  /* ------------------------------------------------------------------
   * More calculators and reference tables (Tax Year / FY 2026-27).
   * Figures checked Dec 2026 against CBDT / MCA notifications; every
   * rate is shown so it can be checked against the current notification.
   * ------------------------------------------------------------------ */
  var opt = function (list, sel) {
    return list.map(function (o) {
      var v = Array.isArray(o) ? o[0] : o, t = Array.isArray(o) ? o[1] : o;
      return '<option value="' + v + '"' + (String(v) === String(sel) ? ' selected' : '') + '>' + t + '</option>';
    }).join('');
  };
  var pct = function (n) { return (Math.round(n * 1000) / 1000) + '%'; };
  var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var table = function (head, rows, cls) {
    return '<div class="gg-table-wrap"><table class="gg-table calc-table' + (cls ? ' ' + cls : '') + '"><thead><tr>' +
      head.map(function (h) { return '<th scope="col">' + h + '</th>'; }).join('') + '</tr></thead><tbody>' +
      rows.map(function (r) { return '<tr>' + r.map(function (c) { return '<td>' + c + '</td>'; }).join('') + '</tr>'; }).join('') +
      '</tbody></table></div>';
  };
  var ymd = function (y, m, d) { return y + '-' + String(m).padStart(2, '0') + '-' + String(d).padStart(2, '0'); };
  var thisTaxYear = function () { var t = new Date(); return t.getMonth() >= 3 ? t.getFullYear() : t.getFullYear() - 1; };
  /** Months from `start` (inclusive) up to `end`, a part of a month counting as a full month. */
  var monthsPart = function (start, end) {
    if (!start || !end || end < start) return 0;
    var n = 0;
    while (true) {
      n++;
      var lim = new Date(start.getFullYear(), start.getMonth() + n, start.getDate());
      lim.setDate(lim.getDate() - 1);
      if (lim >= end || n > 600) return n;
    }
  };
  var days = function (a, b) { return Math.round((b - a) / 864e5); };

  /* Cost Inflation Index (base 2001-02 = 100). FY 2026-27 = 384, Notification 85/2026 dated 15-07-2026. */
  var CII = [['2001-02', 100], ['2002-03', 105], ['2003-04', 109], ['2004-05', 113], ['2005-06', 117], ['2006-07', 122], ['2007-08', 129],
    ['2008-09', 137], ['2009-10', 148], ['2010-11', 167], ['2011-12', 184], ['2012-13', 200], ['2013-14', 220], ['2014-15', 240],
    ['2015-16', 254], ['2016-17', 264], ['2017-18', 272], ['2018-19', 280], ['2019-20', 289], ['2020-21', 301], ['2021-22', 317],
    ['2022-23', 331], ['2023-24', 348], ['2024-25', 363], ['2025-26', 376], ['2026-27', 384]];
  var ciiOf = function (fy) { for (var i = 0; i < CII.length; i++) if (CII[i][0] === fy) return CII[i][1]; return 0; };
  var fyOf = function (d) { var y = d.getMonth() >= 3 ? d.getFullYear() : d.getFullYear() - 1; return y + '-' + String(y + 1).slice(2); };

  /* TDS on payments to residents and on specified payments: Income-tax Act, 2025, s.393(1) and 393(3).
     [key, nature, old section, payment code, rate %, rate % for company/other payee (or null), threshold text, threshold kind, limit, limit2] */
  var TDS = [
    ['c_ind', 'Payment to contractor / sub-contractor – individual or HUF', '194C', '1023', 1, null, '₹30,000 single bill or ₹1,00,000 in the year', 'single_agg', 30000, 100000],
    ['c_oth', 'Payment to contractor / sub-contractor – others (firm, company etc.)', '194C', '1024', 2, null, '₹30,000 single bill or ₹1,00,000 in the year', 'single_agg', 30000, 100000],
    ['prof', 'Fees for professional services, royalty (other), non-compete fee', '194J(b)', '1027', 10, null, '₹50,000 in the year', 'agg', 50000],
    ['tech', 'Fees for technical services, call-centre, film royalty', '194J(a)', '1026', 2, null, '₹50,000 in the year', 'agg', 50000],
    ['dir', 'Director\'s fees / commission (not salary)', '194J', '1028', 10, null, 'No threshold', 'none', 0],
    ['comm', 'Commission or brokerage (other than insurance)', '194H', '1006', 2, null, '₹20,000 in the year', 'agg', 20000],
    ['ins', 'Insurance commission', '194D', '1005', 2, 10, '₹20,000 in the year', 'agg', 20000],
    ['rent_lb', 'Rent – land, building, furniture or fittings', '194-I(b)', '1009', 10, null, '₹50,000 for a month or part of a month', 'month', 50000],
    ['rent_pm', 'Rent – plant, machinery or equipment', '194-I(a)', '1008', 2, null, '₹50,000 for a month or part of a month', 'month', 50000],
    ['rent_ib', 'Rent paid by individual / HUF not liable to tax audit', '194-IB', 'Form 141', 2, null, '₹50,000 for a month or part of a month', 'month', 50000],
    ['prop', 'Purchase of immovable property (other than agricultural land)', '194-IA', '1011', 1, null, 'Consideration ₹50 lakh or more', 'single', 4999999.99],
    ['int_bank', 'Interest on deposits – bank, co-operative bank, post office', '194A', '1021', 10, null, '₹50,000 in the year (₹1,00,000 for senior citizens)', 'agg', 50000],
    ['int_oth', 'Interest – other than on securities (loans, deposits with others)', '194A', '1022', 10, null, '₹10,000 in the year', 'agg', 10000],
    ['int_sec', 'Interest on securities', '193', '1019', 10, null, '₹10,000 in the year', 'agg', 10000],
    ['div', 'Dividend', '194', '1029', 10, null, '₹10,000 in the year', 'agg', 10000],
    ['mf', 'Income from units of mutual funds', '194K', '1013', 10, null, '₹10,000 in the year', 'agg', 10000],
    ['wcp', 'Work, commission or professional fees by individual / HUF not liable to audit', '194M', 'Form 141', 2, null, '₹50 lakh in the year', 'agg', 5000000],
    ['goods', 'Purchase of goods (buyer\'s turnover above ₹10 crore)', '194Q', '1031', 0.1, null, 'On the amount above ₹50 lakh from one seller in the year', 'excess', 5000000],
    ['ecom', 'E-commerce operator – payment to e-commerce participant', '194-O', '1035', 0.1, null, 'No threshold (₹5 lakh for individual / HUF participants with PAN)', 'none', 0],
    ['perq', 'Benefit or perquisite of business or profession', '194R', '1033', 10, null, '₹20,000 in the year', 'agg', 20000],
    ['vda', 'Transfer of virtual digital asset', '194S', '1037', 1, null, '₹50,000 (specified persons) / ₹10,000 (others) in the year', 'agg', 10000],
    ['lic', 'Life insurance payout – income part', '194DA', '1030', 2, null, '₹1,00,000', 'agg', 100000],
    ['partner', 'Salary, commission, bonus or interest to a partner of a firm', '194T', '1067', 10, null, '₹20,000 in the year', 'agg', 20000],
    ['cash', 'Cash withdrawal from bank (return filed)', '194N', '1065', 2, null, 'On the amount above ₹1 crore in the year (₹3 crore for co-operative societies)', 'excess', 10000000],
    ['lottery', 'Winnings from lottery, crossword, card game, betting', '194B', '1058', 30, null, 'Above ₹10,000 in a single transaction', 'single', 10000],
    ['horse', 'Winnings from horse races', '194BB', '1062', 30, null, 'Above ₹10,000 in a single transaction', 'single', 10000],
    ['lotcom', 'Commission on sale of lottery tickets', '194G', '1063', 2, null, '₹20,000 in the year', 'agg', 20000]
  ];
  var TDS393 = { partner: '393(3)', cash: '393(3)', lottery: '393(3)', horse: '393(3)', lotcom: '393(3)' };

  var MORE = {
    hra: {
      title: 'HRA Exemption Calculator',
      sub: 'Exempt part of House Rent Allowance – old tax regime only (Rule 279 of the Income-tax Rules, 2026).',
      form:
        '<label>Basic salary + DA for the year (₹)<input type="number" min="0" name="sal" value="600000"></label>' +
        '<label>HRA received in the year (₹)<input type="number" min="0" name="hra" value="240000"></label>' +
        '<label>Rent paid in the year (₹)<input type="number" min="0" name="rent" value="216000"></label>' +
        '<label>City where you live<select name="city">' + opt([['50', 'Mumbai, Delhi, Kolkata, Chennai, Bengaluru, Hyderabad, Pune or Ahmedabad (50%)'], ['40', 'Any other city or town, e.g. Kurukshetra, Chandigarh (40%)']], '40') + '</select></label>',
      run: function (f) {
        var s = num(f.sal), h = num(f.hra), r = num(f.rent), p = parseInt(f.city.value, 10);
        var a = h, b = Math.max(0, r - s * 0.1), c = s * p / 100, ex = Math.min(a, b, c);
        return row('1. HRA actually received', inr(a)) + row('2. Rent paid minus 10% of salary', inr(b)) + row('3. ' + p + '% of salary', inr(c)) +
          row('Exempt HRA (least of 1, 2, 3)', inr(ex), true) + row('Taxable HRA', inr(h - ex));
      },
      note: 'Salary = basic + DA (if part of retirement benefits) + commission at a fixed % of turnover. Not available under the new tax regime. Landlord\'s PAN is needed when rent exceeds ₹1 lakh a year. Tax Year 2026-27 onwards; earlier years: 50% only for Mumbai, Delhi, Kolkata and Chennai.'
    },

    capgain: {
      title: 'Capital Gains on Land or Building',
      sub: 'Short or long term gain, indexed cost, and tax at 12.5% (or 20% with indexation where allowed).',
      form:
        '<label>Date of purchase<input type="date" name="pd"></label>' +
        '<label>Date of sale<input type="date" name="sd"></label>' +
        '<label>Sale price (₹)<input type="number" min="0" name="sp" value="8000000"></label>' +
        '<label>Stamp duty value on sale (₹, if higher)<input type="number" min="0" name="sdv" value="0"></label>' +
        '<label>Brokerage and transfer expenses (₹)<input type="number" min="0" name="exp" value="80000"></label>' +
        '<label>Purchase cost incl. stamp duty (₹)<input type="number" min="0" name="cost" value="3000000"></label>' +
        '<label>Cost of improvement (₹)<input type="number" min="0" name="imp" value="0"></label>' +
        '<label>Year of improvement<select name="impfy">' + opt(CII.map(function (c) { return c[0]; }), '2015-16') + '</select></label>' +
        '<label>Seller<select name="who">' + opt([['ind', 'Resident individual or HUF'], ['oth', 'Others (firm, company, non-resident)']], 'ind') + '</select></label>',
      init: function (f) { f.pd.value = '2015-06-15'; f.sd.value = ymd(new Date().getFullYear(), new Date().getMonth() + 1, Math.min(28, new Date().getDate())); },
      run: function (f) {
        var pd = parseDate(f.pd.value), sd = parseDate(f.sd.value);
        if (!pd || !sd || sd <= pd) return row('Enter purchase and sale dates', '');
        var sp = num(f.sp), sdv = num(f.sdv);
        var full = sdv > sp * 1.1 ? sdv : sp;
        var net = full - num(f.exp), cost = num(f.cost), imp = num(f.imp);
        var lt = new Date(pd.getFullYear(), pd.getMonth() + 24, pd.getDate()) < sd;
        var out = (full !== sp ? row('Full value (stamp duty value is more than 110% of price)', inr(full)) : row('Full value of consideration', inr(full)));
        out += row('Holding period', (lt ? 'Over 24 months – long term' : '24 months or less – short term'));
        var plain = net - cost - imp;
        if (!lt) return out + row('Short-term capital gain', inr(plain), true) + row('Tax', 'At your slab rates');
        var pfy = fyOf(pd), sfy = fyOf(sd), cs = ciiOf(sfy), cp = ciiOf(pfy < '2001-02' ? '2001-02' : pfy), ci = ciiOf(f.impfy.value);
        out += row('Long-term gain without indexation', inr(plain)) + row('Tax @ 12.5%', inr(Math.max(0, plain) * 0.125), true);
        var oldAsset = pd < new Date(2024, 6, 23);
        if (oldAsset && f.who.value === 'ind' && cs && cp) {
          var icost = cost * cs / cp + (imp && ci ? imp * cs / ci : 0);
          var ig = net - icost, t2 = Math.max(0, ig) * 0.2;
          out += row('Indexed cost (CII ' + cp + ' → ' + cs + ')', inr(icost)) + row('Long-term gain with indexation', inr(ig)) + row('Tax @ 20% with indexation', inr(t2), true);
          out += row('Lower of the two', inr(Math.min(t2, Math.max(0, plain) * 0.125)), true);
        } else if (!cs) {
          out += row('Indexation', 'Index for ' + sfy + ' not yet notified');
        }
        return out;
      },
      note: 'Tax shown before surcharge and 4% cess, and before exemptions for buying a new house or bonds (old ss. 54, 54EC). Indexation option is for resident individuals / HUFs on land or building bought before 23 July 2024. For property bought before 1 April 2001, use the fair market value on that date as cost (it cannot exceed the stamp duty value).'
    },

    interest234: {
      title: 'Interest for Late Return and Advance Tax',
      sub: 'Interest under old sections 234A, 234B and 234C (same rules continue under the Income-tax Act, 2025) – individuals.',
      form:
        '<label>Tax on total income incl. surcharge & cess (₹)<input type="number" min="0" name="tax" value="300000"></label>' +
        '<label>TDS / TCS / relief (₹)<input type="number" min="0" name="tds" value="100000"></label>' +
        '<label>Advance tax paid by 15 June (₹)<input type="number" min="0" name="a1" value="0"></label>' +
        '<label>Advance tax paid 16 June – 15 Sept (₹)<input type="number" min="0" name="a2" value="50000"></label>' +
        '<label>Advance tax paid 16 Sept – 15 Dec (₹)<input type="number" min="0" name="a3" value="0"></label>' +
        '<label>Advance tax paid 16 Dec – 15 March (₹)<input type="number" min="0" name="a4" value="50000"></label>' +
        '<label>Tax year ended on<input type="date" name="ye"></label>' +
        '<label>Due date of return<input type="date" name="due"></label>' +
        '<label>Date of filing (balance tax paid on this date)<input type="date" name="fil"></label>',
      init: function (f) {
        var y = thisTaxYear();
        f.ye.value = ymd(y, 3, 31); f.due.value = ymd(y, 7, 31); f.fil.value = ymd(y, 9, 15);
        if (new Date() < new Date(y, 3, 1)) { f.ye.value = ymd(y - 1, 3, 31); }
      },
      run: function (f) {
        var ye = parseDate(f.ye.value), due = parseDate(f.due.value), fil = parseDate(f.fil.value);
        if (!ye || !due || !fil) return row('Enter the dates', '');
        var h = function (x) { return Math.floor(Math.max(0, x) / 100) * 100; };
        var net = num(f.tax) - num(f.tds), a = [num(f.a1), num(f.a2), num(f.a3), num(f.a4)];
        var adv = a[0] + a[1] + a[2] + a[3];
        var out = row('Tax payable after TDS / TCS', inr(net));
        // 234A: from the day after the due date to filing, on tax unpaid after advance tax.
        var startA = new Date(due); startA.setDate(startA.getDate() + 1);
        var mA = fil > due ? monthsPart(startA, fil) : 0, iA = h(net - adv) * 0.01 * mA;
        out += row('234A – late return: ' + mA + ' month(s) × 1% on ' + inr(h(net - adv)), inr(iA));
        var iB = 0, iC = 0;
        if (net >= 10000) {
          if (adv < net * 0.9) {
            var startB = new Date(ye); startB.setDate(startB.getDate() + 1);
            var mB = monthsPart(startB, fil);
            iB = h(net - adv) * 0.01 * mB;
            out += row('234B – advance tax below 90%: ' + mB + ' month(s) × 1% on ' + inr(h(net - adv)), inr(iB));
          } else out += row('234B – advance tax paid is 90% or more', inr(0));
          var cum = [a[0], a[0] + a[1], a[0] + a[1] + a[2], adv], req = [0.15, 0.45, 0.75, 1], m = [3, 3, 3, 1], skip = [0.12, 0.36, -1, -1];
          for (var i = 0; i < 4; i++) {
            if (cum[i] >= net * skip[i] && skip[i] > 0) continue;
            var sh = h(net * req[i] - cum[i]);
            if (sh > 0) iC += sh * 0.01 * m[i];
          }
          out += row('234C – deferment of advance tax instalments', inr(iC));
        } else out += row('234B / 234C', 'Not applicable (tax payable below ₹10,000)');
        return out + row('Total interest', inr(iA + iB + iC), true);
      },
      note: 'Assumes the balance tax is paid on the filing date and no presumptive (old s.44AD/44ADA) income; capital gains or dividend after an instalment date are not adjusted. Amounts are rounded down to the nearest ₹100 for interest. For a precise figure use the department\'s calculator.'
    },

    tdscalc: {
      title: 'TDS Calculator',
      sub: 'TDS on payments to residents under section 393 of the Income-tax Act, 2025 (Tax Year 2026-27).',
      form:
        '<label>Nature of payment<select name="k">' + opt(TDS.map(function (t) { return [t[0], t[1] + ' (old ' + t[2] + ')']; }), 'prof') + '</select></label>' +
        '<label>Amount of this payment (₹) – monthly rent for rent<input type="number" min="0" name="amt" value="60000"></label>' +
        '<label>Total paid to this person in the year, including this (₹)<input type="number" min="0" name="agg" value="60000"></label>' +
        '<label>Payee<select name="py">' + opt([['ind', 'Individual / HUF / firm'], ['co', 'Company']], 'ind') + '</select></label>' +
        '<label class="calc-check"><input type="checkbox" name="pan" checked> Payee has given a valid PAN</label>',
      run: function (f) {
        var t = null; TDS.forEach(function (x) { if (x[0] === f.k.value) t = x; });
        if (!t) return '';
        var amt = num(f.amt), agg = Math.max(num(f.agg), amt), rate = (t[5] !== null && f.py.value === 'co') ? t[5] : t[4];
        var base = amt, due = true;
        if (t[7] === 'agg') due = agg > t[8];
        else if (t[7] === 'single_agg') due = amt > t[8] || agg > t[9];
        else if (t[7] === 'month' || t[7] === 'single') due = amt > t[8];
        else if (t[7] === 'excess') { base = Math.max(0, Math.min(amt, agg - t[8])); due = base > 0; }
        var nopan = !f.pan.checked, r = nopan ? (t[0] === 'goods' || t[0] === 'ecom' ? 5 : Math.max(rate, 20)) : rate;
        var out = row('Section', (TDS393[t[0]] || '393(1)') + ' · old ' + t[2] + ' · code ' + t[3]) + row('Threshold', t[6]);
        if (!due) return out + row('TDS', 'Not deductible – below threshold', true);
        return out + row('Rate' + (nopan ? ' (no PAN)' : ''), pct(r)) + (base !== amt ? row('Amount liable', inr(base)) : '') + row('TDS to deduct', inr(base * r / 100), true) + row('Net payment', inr(amt - base * r / 100));
      },
      note: 'Once the yearly limit is crossed, TDS applies on the whole amount paid in the year (except 194Q and 194N, which apply only to the excess). No TDS on GST shown separately in the invoice. Lower-deduction certificates and Form 121 (old 15G/15H) declarations change the result.'
    },

    rocfee: {
      title: 'ROC Filing Fee and Late Fee',
      sub: 'Normal fee and additional fee for company e-forms (Companies (Registration Offices and Fees) Rules, 2014).',
      form:
        '<label>Authorised share capital (₹)<input type="number" min="0" name="cap" value="1000000"></label>' +
        '<label>Form<select name="form">' + opt([['annual', 'AOC-4 / MGT-7 / MGT-7A (annual filing)'], ['s139', 'ADT-1 or other form under ss. 139 / 157'], ['other', 'Any other e-form (DIR-12, INC-22, PAS-3, MGT-14 …)']], 'annual') + '</select></label>' +
        '<label>Due date<input type="date" name="due"></label>' +
        '<label>Date of filing<input type="date" name="fil"></label>' +
        '<label class="calc-check"><input type="checkbox" name="hi"> Higher additional fee applies (see rule)</label>',
      init: function (f) { var y = thisTaxYear(); f.due.value = ymd(y, 10, 30); f.fil.value = ymd(y, 12, 15); },
      run: function (f) {
        var c = num(f.cap), fee = c < 100000 ? 200 : c < 500000 ? 300 : c < 2500000 ? 400 : c < 10000000 ? 500 : 600;
        var due = parseDate(f.due.value), fil = parseDate(f.fil.value);
        var d = due && fil ? Math.max(0, days(due, fil)) : 0, add = 0, how = '';
        if (d > 0) {
          if (f.form.value === 'annual') { add = d * 100; how = d + ' days × ₹100'; }
          else {
            var hi = f.hi.checked, mult;
            if (d <= 15 && f.form.value === 's139') mult = 1;
            else if (d <= 30) mult = hi ? 3 : 2;
            else if (d <= 60) mult = hi ? 6 : 4;
            else if (d <= 90) mult = hi ? 9 : 6;
            else if (d <= 180) mult = hi ? 15 : 10;
            else mult = hi ? 18 : 12;
            add = fee * mult; how = mult + ' × normal fee';
          }
        }
        return row('Normal filing fee', inr(fee)) + row('Days of delay', d) + row('Additional fee' + (how ? ' (' + how + ')' : ''), inr(add)) + row('Total fee', inr(fee + add), true);
      },
      note: 'Companies without share capital pay ₹200. AOC-4 and MGT-7 attract ₹100 a day with no upper limit. Penalties under ss. 92 / 137 are separate. The MCA portal shows the final fee at the time of filing.'
    },

    llpfee: {
      title: 'LLP Filing Fee and Late Fee',
      sub: 'Form 8, Form 11 and other LLP forms (LLP Rules, 2009 as amended in 2022).',
      form:
        '<label>Total contribution (₹)<input type="number" min="0" name="con" value="500000"></label>' +
        '<label>Form<select name="form">' + opt([['f811', 'Form 8 or Form 11 (annual)'], ['f4', 'Form 4 (partner changes)'], ['other', 'Form 3, Form 5 or any other form']], 'f811') + '</select></label>' +
        '<label class="calc-check"><input type="checkbox" name="small" checked> Small LLP (as defined in s.2(1)(ta) of the LLP Act)</label>' +
        '<label>Due date<input type="date" name="due"></label>' +
        '<label>Date of filing<input type="date" name="fil"></label>',
      init: function (f) { var y = thisTaxYear(); f.due.value = ymd(y, 5, 30); f.fil.value = ymd(y, 8, 15); },
      run: function (f) {
        var c = num(f.con), small = f.small.checked;
        var fee = f.form.value === 'f4' ? (small ? 50 : 150) : (c <= 100000 ? 50 : c <= 500000 ? 100 : c <= 1000000 ? 150 : c <= 2500000 ? 200 : c <= 10000000 ? 400 : 600);
        var due = parseDate(f.due.value), fil = parseDate(f.fil.value), d = due && fil ? Math.max(0, days(due, fil)) : 0, add = 0, how = '';
        if (d > 0) {
          var m = small ? [1, 2, 4, 6, 10, 15] : [1, 4, 8, 12, 20, 30], lim = [15, 30, 60, 90, 180, 360], k = -1;
          for (var i = 0; i < lim.length; i++) if (d <= lim[i]) { k = i; break; }
          if (k >= 0) { add = fee * m[k]; how = m[k] + ' × normal fee'; }
          else if (f.form.value === 'f811') { var pd = small ? 10 : 20, mm = small ? 15 : 30; add = fee * mm + (d - 360) * pd; how = mm + ' × fee + ₹' + pd + ' × ' + (d - 360) + ' days'; }
          else { var m2 = small ? 25 : 50; add = fee * m2; how = m2 + ' × normal fee'; }
        }
        return row('Normal filing fee', inr(fee)) + row('Days of delay', d) + row('Additional fee' + (how ? ' (' + how + ')' : ''), inr(add)) + row('Total fee', inr(fee + add), true);
      },
      note: 'Form 11 is due by 30 May and Form 8 by 30 October. The MCA portal shows the final fee at the time of filing.'
    },

    nsc: {
      title: 'NSC Interest and Maturity',
      sub: 'National Savings Certificate (VIII Issue) – 5 years, interest compounded yearly, paid at maturity.',
      form:
        '<label>Amount invested (₹)<input type="number" min="1000" step="100" name="p" value="100000"></label>' +
        '<label>Interest rate (% p.a.)<input type="number" min="0" step="0.01" name="r" value="7.7"></label>',
      run: function (f) {
        var p = num(f.p), r = num(f.r) / 100, bal = p, out = '';
        for (var y = 1; y <= 5; y++) {
          var i = bal * r;
          out += row('Year ' + y + ' interest' + (y < 5 ? ' (deemed re-invested)' : ''), inr2(i));
          bal += i;
        }
        return out + row('Total interest', inr(bal - p)) + row('Maturity value', inr(bal), true);
      },
      note: '7.7% applies to certificates bought from 1 April 2023 (unchanged for Oct–Dec 2026). The rate fixed on the date of purchase applies for the full 5 years. Under the old regime, interest of years 1 to 4 qualifies for the investment deduction (old s.80C) and is also taxable.'
    },

    networth: {
      title: 'Net Worth of a Company',
      sub: 'Net worth as defined in section 2(57) of the Companies Act, 2013 (used for CSR, small company and other limits).',
      form:
        '<label>Paid-up share capital (₹)<input type="number" min="0" name="pc" value="1000000"></label>' +
        '<label>Securities premium (₹)<input type="number" min="0" name="sp" value="0"></label>' +
        '<label>General reserve and other free reserves (₹)<input type="number" min="0" name="gr" value="500000"></label>' +
        '<label>Profit & loss – credit balance (₹)<input type="number" min="0" name="pl" value="2500000"></label>' +
        '<label>Accumulated losses – debit balance (₹)<input type="number" min="0" name="al" value="0"></label>' +
        '<label>Deferred expenditure / misc. expenses not written off (₹)<input type="number" min="0" name="de" value="0"></label>',
      run: function (f) {
        var add = num(f.pc) + num(f.sp) + num(f.gr) + num(f.pl), less = num(f.al) + num(f.de), nw = add - less;
        return row('Capital + premium + reserves + profit', inr(add)) + row('Less: losses and deferred expenditure', inr(less)) + row('Net worth', inr(nw), true) +
          row('CSR (net worth ₹500 crore or more)', nw >= 5e9 ? 'Applies' : 'Not on this test');
      },
      note: 'Excludes revaluation reserves, reserves from write-back of depreciation and amalgamation reserves. CSR also applies on turnover ₹1,000 crore or more or net profit ₹5 crore or more.'
    },

    loantenure: {
      title: 'Loan Tenure from EMI',
      sub: 'Number of instalments needed to repay a loan at a given EMI.',
      form:
        '<label>Loan amount (₹)<input type="number" min="0" name="p" value="2500000"></label>' +
        '<label>Interest rate (% p.a.)<input type="number" min="0" step="0.01" name="r" value="9.5"></label>' +
        '<label>EMI you can pay (₹)<input type="number" min="0" name="e" value="40000"></label>',
      run: function (f) {
        var P = num(f.p), r = num(f.r) / 1200, E = num(f.e);
        if (E <= P * r) return row('EMI is too low', 'Must be more than ' + inr(P * r) + ' (the monthly interest)', true);
        var n = r === 0 ? P / E : -Math.log(1 - r * P / E) / Math.log(1 + r), N = Math.ceil(n - 1e-9);
        return row('Number of instalments', N + ' months (' + Math.floor(N / 12) + ' yr ' + (N % 12) + ' mo)', true) + row('Total interest (approx.)', inr(E * n - P)) + row('Total payable (approx.)', inr(E * n));
      }
    },

    /* ----------------------------- reference tables ----------------------------- */

    tdsrates: {
      title: 'TDS Rate Chart – Tax Year 2026-27',
      sub: 'Section 393 of the Income-tax Act, 2025 with old section and payment code. The Finance Act, 2026 made no change to these rates.',
      table: function () {
        return table(['Nature of payment', 'Old section', 'New section', 'Code', 'Threshold', 'Rate'], TDS.map(function (t) {
          return [esc(t[1]), t[2], TDS393[t[0]] || '393(1)', t[3], esc(t[6]), t[4] + '%' + (t[5] !== null ? ' (company ' + t[5] + '%)' : '')];
        })) + '<p class="calc-note">Salary: section 392 (quarterly return Form 138). Payments to non-residents: section 393(2) at the rates in force or treaty rate. Without PAN: 20% or the normal rate, whichever is higher (5% for purchase of goods and e-commerce). Interest from banks: ₹1,00,000 limit for senior citizens.</p>';
      }
    },

    slabs: {
      title: 'Income Tax Rates – Tax Year 2026-27',
      sub: 'Individuals and HUF. The Union Budget 2026 kept the slabs unchanged.',
      table: function () {
        return '<h4 class="calc-h4">New tax regime (default)</h4>' + table(['Total income', 'Rate'], [['Up to ₹4,00,000', 'Nil'], ['₹4,00,001 – ₹8,00,000', '5%'], ['₹8,00,001 – ₹12,00,000', '10%'], ['₹12,00,001 – ₹16,00,000', '15%'], ['₹16,00,001 – ₹20,00,000', '20%'], ['₹20,00,001 – ₹24,00,000', '25%'], ['Above ₹24,00,000', '30%']]) +
          '<p class="calc-note">Rebate up to ₹60,000 – no tax up to ₹12 lakh of income (residents, not on special-rate income such as capital gains). Standard deduction for salaried ₹75,000.</p>' +
          '<h4 class="calc-h4">Old tax regime</h4>' + table(['Total income', 'Below 60 years', '60 to 79 years', '80 years and above'], [['Up to ₹2,50,000', 'Nil', 'Nil', 'Nil'], ['₹2,50,001 – ₹3,00,000', '5%', 'Nil', 'Nil'], ['₹3,00,001 – ₹5,00,000', '5%', '5%', 'Nil'], ['₹5,00,001 – ₹10,00,000', '20%', '20%', '20%'], ['Above ₹10,00,000', '30%', '30%', '30%']]) +
          '<p class="calc-note">Rebate up to ₹12,500 – no tax up to ₹5 lakh. Standard deduction for salaried ₹50,000.</p>' +
          '<h4 class="calc-h4">Surcharge and cess</h4>' + table(['Income', 'New regime', 'Old regime'], [['Above ₹50 lakh', '10%', '10%'], ['Above ₹1 crore', '15%', '15%'], ['Above ₹2 crore', '25%', '25%'], ['Above ₹5 crore', '25%', '37%']]) +
          '<p class="calc-note">Health & education cess 4% on tax plus surcharge. Surcharge on capital gains taxed at special rates and on dividend is limited to 15%.</p>' +
          '<h4 class="calc-h4">Firms, LLPs and companies</h4>' + table(['Assessee', 'Rate', 'Surcharge'], [['Partnership firm / LLP', '30%', '12% if income above ₹1 crore'], ['Domestic company – turnover up to ₹400 crore (2 years earlier)', '25%', '7% above ₹1 crore; 12% above ₹10 crore'], ['Domestic company – others', '30%', '7% / 12%'], ['Domestic company – concessional regime (old s.115BAA)', '22%', '10% flat']]);
      }
    },

    ciitable: {
      title: 'Cost Inflation Index',
      sub: 'Base year 2001-02 = 100. FY 2026-27 = 384 (Notification 85/2026 dated 15 July 2026, s.72(8)(a) of the Income-tax Act, 2025).',
      table: function () {
        var rows = CII.slice().reverse().map(function (c) { return [c[0], String(c[1])]; });
        var half = Math.ceil(rows.length / 2), r2 = [];
        for (var i = 0; i < half; i++) r2.push([rows[i][0], rows[i][1], rows[i + half] ? rows[i + half][0] : '', rows[i + half] ? rows[i + half][1] : '']);
        return table(['Financial year', 'Index', 'Financial year', 'Index'], r2, 'calc-table--compact');
      }
    },

    rocfees: {
      title: 'ROC Filing Fees (Companies Act, 2013)',
      sub: 'Fee for filing e-forms, by authorised share capital, and additional fee for delay.',
      table: function () {
        return table(['Authorised share capital', 'Fee per form'], [['Less than ₹1,00,000', '₹200'], ['₹1,00,000 to less than ₹5,00,000', '₹300'], ['₹5,00,000 to less than ₹25,00,000', '₹400'], ['₹25,00,000 to less than ₹1 crore', '₹500'], ['₹1 crore or more', '₹600'], ['Company without share capital', '₹200']]) +
          '<h4 class="calc-h4">Additional fee for delay (other than increase in capital, AOC-4 and MGT-7)</h4>' +
          table(['Delay', 'Additional fee', 'Higher additional fee'], [['Up to 15 days (ss. 139 and 157)', '1 × normal fee', '—'], ['Up to 30 days', '2 ×', '3 ×'], ['31 – 60 days', '4 ×', '6 ×'], ['61 – 90 days', '6 ×', '9 ×'], ['91 – 180 days', '10 ×', '15 ×'], ['Beyond 180 days', '12 ×', '18 ×']]) +
          '<p class="calc-note">AOC-4, AOC-4 CFS, MGT-7 and MGT-7A: ₹100 for each day of delay. SH-7 (increase in authorised capital): 2.5% a month of normal fee up to 6 months, 3% a month beyond. Registration fee: nil for companies with authorised capital up to ₹15 lakh (SPICe+).</p>';
      }
    },

    llpfees: {
      title: 'LLP Filing Fees',
      sub: 'LLP Rules, 2009 – Annexure A as substituted from 1 April 2022.',
      table: function () {
        return table(['Total contribution', 'Incorporation (FiLLiP)', 'Form 3, 5, 8, 11 etc.'], [['Up to ₹1 lakh', '₹500', '₹50'], ['Above ₹1 lakh to ₹5 lakh', '₹2,000', '₹100'], ['Above ₹5 lakh to ₹10 lakh', '₹4,000', '₹150'], ['Above ₹10 lakh to ₹25 lakh', '₹5,000', '₹200'], ['Above ₹25 lakh to ₹1 crore', '₹10,000', '₹400'], ['Above ₹1 crore', '₹25,000', '₹600']]) +
          '<p class="calc-note">Form 4: ₹50 (small LLP) / ₹150 (others). RUN-LLP name reservation: ₹200.</p>' +
          '<h4 class="calc-h4">Additional fee for delay</h4>' +
          table(['Delay', 'Small LLP', 'Other LLP'], [['Up to 15 days', '1 × normal fee', '1 ×'], ['16 – 30 days', '2 ×', '4 ×'], ['31 – 60 days', '4 ×', '8 ×'], ['61 – 90 days', '6 ×', '12 ×'], ['91 – 180 days', '10 ×', '20 ×'], ['181 – 360 days', '15 ×', '30 ×'], ['Beyond 360 days – Form 8 and 11', '15 × + ₹10 a day', '30 × + ₹20 a day'], ['Beyond 360 days – other forms', '25 ×', '50 ×']]);
      }
    },

    deprates: {
      title: 'Depreciation Rates',
      sub: 'Main blocks – Income-tax (WDV rates) and Companies Act Schedule II (useful lives).',
      table: function () {
        return '<h4 class="calc-h4">Income-tax – written down value</h4>' +
          table(['Block of assets', 'Rate'], [['Buildings – residential', '5%'], ['Buildings – office, factory, other', '10%'], ['Temporary wooden structures', '40%'], ['Furniture and fittings (incl. electrical fittings)', '10%'], ['Plant and machinery – general', '15%'], ['Motor cars (not used for hire)', '15%'], ['Motor buses, lorries, taxis used in business of hire', '30%'], ['Computers and software', '40%'], ['Books – annual publications, professionals', '40%'], ['Energy-saving and pollution-control equipment', '40%'], ['Intangibles – know-how, patents, copyrights, trademarks, licences, franchises', '25%'], ['Goodwill', 'Not depreciable']]) +
          '<p class="calc-note">Half the rate if the asset is used for less than 180 days in the year of purchase. Additional depreciation of 20% on new plant and machinery for manufacturers (not under the new regime / concessional company rates).</p>' +
          '<h4 class="calc-h4">Companies Act – useful life (Schedule II)</h4>' +
          table(['Asset', 'Useful life'], [['Buildings (other than factory) – RCC frame', '60 years'], ['Buildings – non-RCC frame', '30 years'], ['Factory buildings', '30 years'], ['Fences, wells, tube wells', '5 years'], ['Plant and machinery – general', '15 years'], ['Furniture and fittings', '10 years'], ['Motor cars, other vehicles', '8 years'], ['Motor cycles, scooters', '10 years'], ['Buses, lorries, cars used in business of hire', '6 years'], ['Office equipment', '5 years'], ['Computers – end-user devices, laptops', '3 years'], ['Servers and networks', '6 years'], ['Electrical installations', '10 years']]) +
          '<p class="calc-note">Residual value normally up to 5% of cost. Rates under the Income-tax Rules, 2026 continue the earlier blocks; confirm for special assets.</p>';
      }
    },

    ifsc: {
      title: 'IFSC / MICR Finder',
      sub: 'Bank and branch details from an IFSC code.',
      form: '<label>IFSC code (11 characters)<input type="text" name="code" maxlength="11" placeholder="e.g. SBIN0000727" autocomplete="off" style="text-transform:uppercase"></label>',
      run: function (f, out) {
        var c = String(f.code.value || '').toUpperCase().trim();
        if (!/^[A-Z]{4}0[A-Z0-9]{6}$/.test(c)) return row('Enter a valid IFSC', 'Format: 4 letters, 0, 6 letters or digits');
        if (f._last === c) return f._html || row('Looking up…', '');
        f._last = c; f._html = '';
        fetch('https://ifsc.razorpay.com/' + c).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
          if (f._last !== c) return;
          f._html = d ? row('Bank', esc(d.BANK)) + row('Branch', esc(d.BRANCH)) + row('Address', esc(d.ADDRESS)) + row('City / district', esc(d.CITY + ' / ' + d.DISTRICT)) + row('State', esc(d.STATE)) + row('MICR', esc(d.MICR || '—')) + row('Payments', ['NEFT', 'RTGS', 'IMPS', 'UPI'].filter(function (k) { return d[k]; }).join(', '), true)
            : row('Not found', 'Check the code');
          out.innerHTML = f._html;
        }).catch(function () { out.innerHTML = row('Could not reach the IFSC directory', 'Try again'); });
        return row('Looking up…', '');
      },
      note: 'Data from the public Razorpay IFSC directory (based on RBI lists). Confirm with the bank before making a large payment.'
    }
  };
  for (var k in MORE) CALCS[k] = MORE[k];

  document.querySelectorAll('[data-calc]').forEach(function (box) {
    var c = CALCS[box.getAttribute('data-calc')];
    if (!c) return;
    box.classList.add('calc');
    if (c.table) {
      box.classList.add('calc--table');
      box.innerHTML = '<h3>' + c.title + '</h3><p class="calc-sub">' + c.sub + '</p>' + c.table();
      return;
    }
    box.innerHTML = '<h3>' + c.title + '</h3><p class="calc-sub">' + c.sub + '</p>' +
      '<form class="calc-form" onsubmit="return false">' + c.form + '</form>' +
      '<div class="calc-out" aria-live="polite"></div>' + (c.note ? '<p class="calc-note">' + c.note + '</p>' : '');
    var f = box.querySelector('form'), out = box.querySelector('.calc-out');
    if (c.init) c.init(f);
    var go = function () { out.innerHTML = c.run(f, out); };
    f.addEventListener('input', go); f.addEventListener('change', go); go();
  });
})();
