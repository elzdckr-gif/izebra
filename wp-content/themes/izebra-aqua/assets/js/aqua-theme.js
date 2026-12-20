(function($) {
  'use strict';

  var cfg = window.IZ_AQUA || {};

  /* =========================================================================
     1. Live AJAX Header Product Search
     ========================================================================= */
  function initLiveSearch() {
    var box = document.getElementById('iz-live-search');
    var input = document.getElementById('iz-search-input');
    var results = document.getElementById('iz-search-results');
    if (!box || !input || !results || !cfg.ajaxUrl) return;

    var timer = null;
    var activeReq = 0;

    function hideResults() {
      results.hidden = true;
      results.innerHTML = '';
    }

    function renderItems(items, query) {
      if (!items || !items.length) {
        results.innerHTML = '<div class="iz-search-empty">Brak produktów dla „' + escapeHtml(query) + '”</div>';
        results.hidden = false;
        return;
      }
      var html = '';
      items.forEach(function(item) {
        html += '<a class="iz-search-item" href="' + escapeAttr(item.url) + '">';
        html += '<img class="iz-search-item__img" src="' + escapeAttr(item.thumb) + '" alt="" width="40" height="40">';
        html += '<span class="iz-search-item__info">';
        html += '<span class="iz-search-item__title">' + escapeHtml(item.title) + '</span>';
        html += '<span class="iz-search-item__price">' + escapeHtml(item.price_text) + '</span>';
        html += '</span>';
        if (item.is_express) {
          html += '<span class="iz-search-item__exp">EXPRESS</span>';
        }
        html += '</a>';
      });
      results.innerHTML = html;
      results.hidden = false;
    }

    input.addEventListener('input', function() {
      var q = input.value.trim();
      clearTimeout(timer);
      if (q.length < 2) {
        hideResults();
        return;
      }
      timer = setTimeout(function() {
        var reqId = ++activeReq;
        fetch(cfg.ajaxUrl + '?action=iz_live_search&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
          .then(function(r) { return r.json(); })
          .then(function(data) {
            if (reqId !== activeReq) return;
            if (data && data.success && data.data) {
              renderItems(data.data.items || [], q);
            }
          })
          .catch(function() { hideResults(); });
      }, 220);
    });

    input.addEventListener('focus', function() {
      if (input.value.trim().length >= 2 && results.innerHTML.trim() !== '') {
        results.hidden = false;
      }
    });

    document.addEventListener('click', function(e) {
      if (!box.contains(e.target)) {
        hideResults();
      }
    });

    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') {
        hideResults();
      }
    });
  }

  /* =========================================================================
     2. Mobile Navigation Drawer
     ========================================================================= */
  function initMobileDrawer() {
    var toggle = document.getElementById('iz-mobile-toggle');
    var drawer = document.getElementById('iz-mobile-drawer');
    if (!toggle || !drawer) return;

    toggle.addEventListener('click', function() {
      var isOpen = !drawer.hidden;
      drawer.hidden = isOpen;
      toggle.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
      toggle.classList.toggle('is-open', !isOpen);
    });
  }

  /* =========================================================================
     3. Interactive 3-Column Viperprint Variation Price Matrix
     ========================================================================= */
  function cleanAttrKey(name) {
    return String(name || '').replace(/^attribute_/, '').replace(/^pa_/, '').toLowerCase();
  }

  function cleanZadrukLabel(text) {
    var s = String(text || '');
    if (!/4\s*\+\s*[04]/i.test(s)) return s;
    return s.replace(/\s*(?:\(\s*)?4\s*\+\s*[04](?:\s*\))?/gi, '').replace(/\s{2,}/g, ' ').replace(/^[\s\-–—]+|[\s\-–—]+$/g, '');
  }

  function normAttrVal(key, val) {
    var k = cleanAttrKey(key);
    var v = String(val || '').trim().toLowerCase().replace(/[×✕✖]/g, 'x').replace(/\s+/g, ' ');
    if (k === 'zadruk') {
      if (v.indexOf('jednostronn') !== -1) return 'jednostronny';
      if (v.indexOf('dwustronn') !== -1) return 'dwustronny';
    }
    return v;
  }

  function parseQtyCount(qtyStr) {
    var s = String(qtyStr || '').trim().toLowerCase();
    var mult = s.match(/^(\d+)\s*x\s*(\d+)$/);
    if (mult) {
      return parseInt(mult[1], 10) * parseInt(mult[2], 10);
    }
    var num = s.match(/^(\d+)/);
    return num ? parseInt(num[1], 10) : 0;
  }

  function formatMoney(num) {
    if (typeof num !== 'number' || isNaN(num)) return '—';
    return num.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' zł';
  }

  function formatUnit(price, qtyLabel, qtyKeyClean) {
    var cnt = parseQtyCount(qtyLabel);
    if (!cnt || cnt <= 0 || isNaN(price)) return '';
    var per = price / cnt;
    var unitLabel = qtyKeyClean === 'metrow-kwadratowych' ? 'zł / m²' : 'zł / szt.';
    return per.toFixed(2).replace('.', ',') + ' ' + unitLabel;
  }

  function izParseDataPriceAttr(el) {
    if (!el) return 0;
    var dp = el.getAttribute('data-price');
    if (dp !== null && dp !== '') {
      var n = parseFloat(String(dp).replace(',', '.').replace(/[^\d.-]/g, ''));
      if (!isNaN(n)) return n;
    }
    var dr = el.getAttribute('data-rules') || el.getAttribute('data-original-rules');
    if (dr) {
      try {
        var parsed = JSON.parse(dr);
        if (Array.isArray(parsed) && parsed.length) {
          var val = parseFloat(String(parsed[0]).replace(',', '.'));
          if (!isNaN(val)) return val;
        }
      } catch (err) {}
    }
    return 0;
  }

  function izPickCheapestIndex(items) {
    var bestIdx = -1;
    var bestPrice = Infinity;
    for (var i = 0; i < items.length; i++) {
      var p = izParseDataPriceAttr(items[i]);
      if (p < bestPrice) {
        bestPrice = p;
        bestIdx = i;
      }
    }
    return bestIdx >= 0 ? bestIdx : (items.length ? 0 : -1);
  }

  function initProductMatrix() {
    var pCfg = cfg.product;
    var matrixBody = document.getElementById('iz-vp-matrix-body');
    var form = document.querySelector('form.variations_form');
    if (!pCfg || !matrixBody || !form || pCfg.type !== 'variable') return;

    var banner = document.getElementById('iz-vp-selected-banner');
    var qtyClean = pCfg.qty_clean || '';
    var selects = Array.prototype.slice.call(form.querySelectorAll('table.variations select[name^="attribute_"]'));
    var qtySelect = null;
    var leftSelects = [];
    var lastChangedSelect = null;

    selects.forEach(function(sel) {
      var ck = cleanAttrKey(sel.name);
      if (ck === 'zadruk') {
        Array.prototype.slice.call(sel.options).forEach(function(opt) {
          if (opt.value !== '') {
            opt.textContent = cleanZadrukLabel(opt.textContent);
          }
        });
      }
      if (ck === qtyClean) {
        qtySelect = sel;
        var qtyRow = sel.closest('tr');
        if (qtyRow) {
          qtyRow.classList.add('iz-vp-attr-row--hidden');
        }
      } else {
        leftSelects.push(sel);
      }
    });

    // Save original product form attributes for reverting Standard<->Express mode cleanly
    var origFormState = {
      action: form.getAttribute('action'),
      productId: pCfg.product_id
    };

    var isWizytowki = (pCfg.slug === 'wizytowka' || pCfg.slug === 'wizytowki-expres');
    var setsCount = 2;
    var setsMinWarn = false;

    function setFormQuantity(q) {
      var qInp = form.querySelector('input[name="quantity"]');
      if (!qInp) {
        qInp = document.createElement('input');
        qInp.type = 'hidden';
        qInp.name = 'quantity';
        form.appendChild(qInp);
      }
      qInp.value = String(q);
    }

    var selectedChoice = {
      mode: pCfg.role || 'standard', // 'standard' | 'express'
      qtyVal: qtySelect ? qtySelect.value : '',
      qtyMult: 1,
      isCurrent: true,
      varObj: null,
      targetProductId: pCfg.product_id,
      targetPermalink: pCfg.permalink
    };

    // Ensure valid initial defaults on page load so matrix immediately shows live prices
    function ensureInitialDefaults() {
      if (!pCfg.current_vars || !pCfg.current_vars.length) return;
      var changed = false;

      // Pick first in-stock variation that has a price
      var seedVar = pCfg.current_vars[0];
      for (var i = 0; i < pCfg.current_vars.length; i++) {
        if (pCfg.current_vars[i].price > 0) {
          seedVar = pCfg.current_vars[i];
          break;
        }
      }

      leftSelects.forEach(function(sel) {
        if (sel.value && sel.value !== '') return;
        var k = cleanAttrKey(sel.name);
        var targetVal = (seedVar.attrs && seedVar.attrs[k]) ? seedVar.attrs[k].raw_val : '';
        var picked = '';
        if (targetVal) {
          for (var oi = 0; oi < sel.options.length; oi++) {
            if (sel.options[oi].value === targetVal || normAttrVal(k, sel.options[oi].value) === normAttrVal(k, targetVal)) {
              picked = sel.options[oi].value;
              break;
            }
          }
        }
        if (!picked) {
          for (var oi2 = 0; oi2 < sel.options.length; oi2++) {
            if (sel.options[oi2].value !== '') {
              picked = sel.options[oi2].value;
              break;
            }
          }
        }
        if (picked) {
          sel.value = picked;
          changed = true;
        }
      });

      if (qtySelect && (!qtySelect.value || qtySelect.value === '')) {
        var qKey = cleanAttrKey(qtySelect.name);
        var qSeed = (seedVar.attrs && seedVar.attrs[qKey]) ? seedVar.attrs[qKey].raw_val : '';
        var qPicked = qSeed;
        if (!qPicked) {
          for (var qi = 0; qi < qtySelect.options.length; qi++) {
            if (qtySelect.options[qi].value !== '') {
              qPicked = qtySelect.options[qi].value;
              break;
            }
          }
        }
        if (qPicked) {
          qtySelect.value = qPicked;
          selectedChoice.qtyVal = qPicked;
          changed = true;
        }
      }

      if (changed && typeof jQuery !== 'undefined') {
        setTimeout(function() {
          jQuery(form).find('table.variations select').first().trigger('change');
        }, 60);
      }
    }

    function getActiveLeftFilters() {
      var map = {};
      leftSelects.forEach(function(sel) {
        var k = cleanAttrKey(sel.name);
        var v = sel.value || '';
        if (v !== '') {
          map[k] = { raw: v, norm: normAttrVal(k, v) };
        }
      });
      return map;
    }

    function matchVariation(varsList, qtyVal, leftMap) {
      if (!varsList || !varsList.length) return null;
      var qNorm = normAttrVal(qtyClean, qtyVal);
      var keys = Object.keys(leftMap);
      var bestVar = null;
      var bestScore = -1;

      for (var i = 0; i < varsList.length; i++) {
        var v = varsList[i];
        var vAttrs = v.attrs || {};
        var score = 0;

        var vQtyObj = vAttrs[qtyClean];
        if (vQtyObj && vQtyObj.raw_val !== '') {
          if (vQtyObj.raw_val !== qtyVal && vQtyObj.norm !== qNorm) continue;
          score += 5;
        } else {
          // Wildcard qty ("Any ...") matches any qty option
          score += 1;
        }

        var ok = true;
        for (var j = 0; j < keys.length; j++) {
          var fk = keys[j];
          var expected = leftMap[fk];
          var actualObj = vAttrs[fk];
          // WooCommerce wildcard attribute ("" = Any) matches any selected value
          if (!actualObj || actualObj.raw_val === '') {
            score += 1;
            continue;
          }
          if (actualObj.raw_val === expected.raw || actualObj.norm === expected.norm) {
            score += 3;
          } else {
            ok = false;
            break;
          }
        }
        if (ok && score > bestScore) {
          bestScore = score;
          bestVar = v;
        }
      }
      return bestVar;
    }

    function buildQtyUnion() {
      var list = [];
      var seen = {};
      function addArr(arr) {
        (arr || []).forEach(function(q) {
          var key = String(q);
          if (!seen[key]) {
            seen[key] = true;
            list.push(key);
          }
        });
      }
      addArr(pCfg.qty_options);
      if (pCfg.paired && pCfg.paired.qty_options) {
        addArr(pCfg.paired.qty_options);
      }
      // Sort numerically where possible while preserving "2x100" near 200
      list.sort(function(a, b) {
        var na = parseQtyCount(a);
        var nb = parseQtyCount(b);
        if (na && nb && na !== nb) return na - nb;
        if (na === nb) return a.localeCompare(b);
        return 0;
      });
      return list;
    }

    function sanitizeAndDedupeSelects() {
      selects.forEach(function(sel) {
        var ck = cleanAttrKey(sel.name);
        var currentVal = sel.value || '';
        var currentNorm = currentVal ? normAttrVal(ck, currentVal) : '';
        var seenNorm = {};
        var firstOptByNorm = {};
        var opts = Array.prototype.slice.call(sel.options);

        opts.forEach(function(opt) {
          if (opt.getAttribute('data-iz-temp') === '1') {
            if (opt.parentNode) opt.parentNode.removeChild(opt);
            return;
          }
          if (!opt.value) return;
          if (ck === 'zadruk') {
            opt.textContent = cleanZadrukLabel(opt.textContent);
          }
          var normKey = normAttrVal(ck, opt.value) || opt.textContent.trim().toLowerCase();
          if (seenNorm[normKey]) {
            var wasSelected = opt.selected;
            if (opt.parentNode) opt.parentNode.removeChild(opt);
            if (wasSelected && firstOptByNorm[normKey]) {
              sel.value = firstOptByNorm[normKey].value;
            }
          } else {
            seenNorm[normKey] = true;
            firstOptByNorm[normKey] = opt;
          }
        });

        // If removing a duplicate or temp option cleared selection, restore matching existing option
        if ((!sel.value || sel.value === '') && currentNorm && firstOptByNorm[currentNorm]) {
          sel.value = firstOptByNorm[currentNorm].value;
        }
      });
    }

    function setFormTarget(targetPid, targetPermalink, varObj, keepCurrentLeft) {
      form.setAttribute('action', targetPermalink || origFormState.action);
      var mapHidden = {
        'add-to-cart': targetPid,
        'product_id': targetPid,
        'tcaddtocart': targetPid
      };
      Object.keys(mapHidden).forEach(function(nm) {
        var inp = form.querySelector('input[name="' + nm + '"]');
        if (inp) inp.value = String(mapHidden[nm]);
      });

      if (varObj && varObj.variation_id) {
        var vidInp = form.querySelector('input[name="variation_id"]');
        if (vidInp) vidInp.value = String(varObj.variation_id);

        if (!keepCurrentLeft && varObj.attrs) {
          // Map target attribute onto an ALREADY EXISTING native <option> by normalized value — never inject duplicate <option>s
          Object.keys(varObj.attrs).forEach(function(ak) {
            var targetAttr = varObj.attrs[ak];
            if (!targetAttr || targetAttr.raw_val === '') return;
            var sel = form.querySelector('select[name="' + targetAttr.raw_key + '"]');
            if (!sel) {
              for (var si = 0; si < selects.length; si++) {
                if (cleanAttrKey(selects[si].name) === ak) {
                  sel = selects[si];
                  break;
                }
              }
            }
            if (!sel) return;
            var matchedVal = '';
            for (var oi = 0; oi < sel.options.length; oi++) {
              var ov = sel.options[oi].value;
              if (!ov) continue;
              if (ov === targetAttr.raw_val) {
                matchedVal = ov;
                break;
              }
              if (!matchedVal && targetAttr.norm && normAttrVal(ak, ov) === targetAttr.norm) {
                matchedVal = ov;
              }
            }
            if (matchedVal && sel.value !== matchedVal) {
              sel.value = matchedVal;
            }
          });
        }
      }
      sanitizeAndDedupeSelects();
    }

    function revertToCurrentProduct(qtyVal, varObj, skipChange) {
      // Snapshot current left-column selections before cleanup so Zadruk etc. never reset to "Wybierz opcję"
      var leftSnap = leftSelects.map(function(sel) {
        var k = cleanAttrKey(sel.name);
        return { sel: sel, key: k, raw: sel.value || '', norm: normAttrVal(k, sel.value || '') };
      });

      sanitizeAndDedupeSelects();

      // Restore native matching option if needed
      leftSnap.forEach(function(item) {
        var sel = item.sel;
        var k = item.key;
        if (sel.value && sel.value !== '') return;
        var wantedRaw = (varObj && varObj.attrs && varObj.attrs[k] && varObj.attrs[k].raw_val) ? varObj.attrs[k].raw_val : item.raw;
        var wantedNorm = (varObj && varObj.attrs && varObj.attrs[k] && varObj.attrs[k].norm) ? varObj.attrs[k].norm : item.norm;
        if (!wantedRaw && !wantedNorm) return;
        for (var oi = 0; oi < sel.options.length; oi++) {
          var ov = sel.options[oi].value;
          if (!ov) continue;
          if (ov === wantedRaw || (wantedNorm && normAttrVal(k, ov) === wantedNorm)) {
            sel.value = ov;
            break;
          }
        }
      });

      form.setAttribute('action', origFormState.action);
      ['add-to-cart', 'product_id', 'tcaddtocart'].forEach(function(nm) {
        var inp = form.querySelector('input[name="' + nm + '"]');
        if (inp) inp.value = String(origFormState.productId);
      });
      if (qtySelect && qtyVal) {
        qtySelect.value = qtyVal;
        if (!skipChange && typeof jQuery !== 'undefined') {
          jQuery(qtySelect).trigger('change');
        }
      }
      // Always stamp variation_id synchronously AFTER trigger('change')
      if (varObj && varObj.variation_id) {
        var vidInp = form.querySelector('input[name="variation_id"]');
        if (vidInp) vidInp.value = String(varObj.variation_id);
      }
    }

    function pickCheapestRadioIndex(radios) {
      return izPickCheapestIndex(radios);
    }

    function syncEpoBeforeSubmit() {
      var epoWraps = Array.prototype.slice.call(form.querySelectorAll('.tm-extra-product-options'));
      if (!epoWraps.length) return;

      // 1. Re-enable any EPO containers/inputs transiently disabled by WooCommerce hide_variation AJAX cycle across ALL EPO containers
      epoWraps.forEach(function(epoWrap) {
        Array.prototype.slice.call(epoWrap.querySelectorAll('.tc-container-disabled, .section-disabled')).forEach(function(node) {
          if (node.classList.contains('tc-hidden') || node.classList.contains('tc-force-disabled')) return;
          node.classList.remove('tc-container-disabled', 'section-disabled');
        });
        Array.prototype.slice.call(epoWrap.querySelectorAll('input.tmcp-radio, input.tmcp-checkbox, textarea.tmcp-textarea, input[type="file"], input.tmcp-upload-hidden, select.tmcp-select')).forEach(function(inp) {
          if (inp.closest('.tc-hidden, .tc-force-disabled')) return;
          if (inp.disabled) inp.disabled = false;
        });
      });

      // 2. Sync every proxied select.iz-epo-select back onto its real TM EPO radio input
      Array.prototype.slice.call(form.querySelectorAll('select.iz-epo-select')).forEach(function(sel) {
        var tr = sel.closest('tr');
        if (tr && tr.style.display === 'none') return;
        var el = sel._izEpoEl;
        if (!el) return;
        var radios = Array.prototype.slice.call(el.querySelectorAll('li.tmcp-field-wrap input.tmcp-radio'));
        if (!radios.length) return;
        var idx = sel.value !== '' ? parseInt(sel.value, 10) : -1;
        if (isNaN(idx) || idx < 0 || idx >= radios.length) {
          idx = pickCheapestRadioIndex(radios);
          if (idx >= 0) sel.value = String(idx);
        }
        var target = radios[idx];
        if (target) {
          target.disabled = false;
          if (!target.checked) {
            target.checked = true;
            try {
              target.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (e) {}
            if (typeof jQuery !== 'undefined') {
              jQuery(target).trigger('change.tmepo');
            }
          }
        }
      });

      // 3. Fallback safety net: ensure every active TM EPO radio group across ALL EPO containers has at least one checked option
      epoWraps.forEach(function(epoWrap) {
        Array.prototype.slice.call(epoWrap.querySelectorAll('.cpf-element.cpf-type-radio')).forEach(function(el) {
          if (el.closest('.tc-hidden, .tc-force-disabled')) return;
          var radios = Array.prototype.slice.call(el.querySelectorAll('li.tmcp-field-wrap input.tmcp-radio'));
          if (!radios.length) return;
          var anyChecked = radios.some(function(r) { return r.checked && !r.disabled; });
          if (!anyChecked) {
            var fallbackIdx = pickCheapestRadioIndex(radios);
            if (fallbackIdx >= 0) {
              radios[fallbackIdx].disabled = false;
              radios[fallbackIdx].checked = true;
            }
          }
        });
      });
    }

    function parseDataPriceAttr(el) {
      return izParseDataPriceAttr(el);
    }

    function computeEpoExtraPrice() {
      var epoWraps = Array.prototype.slice.call(form.querySelectorAll('.tm-extra-product-options'));
      if (!epoWraps.length) return 0;
      var extra = 0;
      var seenInputs = [];
      epoWraps.forEach(function(epoWrap) {
        var checked = epoWrap.querySelectorAll('input[type="checkbox"]:checked, input[type="radio"]:checked');
        Array.prototype.slice.call(checked).forEach(function(inp) {
          if (seenInputs.indexOf(inp) !== -1) return;
          seenInputs.push(inp);
          if (inp.disabled || inp.closest('.tc-hidden, .tc-container-disabled, .section-disabled')) return;
          var p = parseDataPriceAttr(inp);
          if (!p) {
            var li = inp.closest('li.tmcp-field-wrap');
            var pw = li ? li.querySelector('.tc-price-wrap') : null;
            if (pw) {
              var parsed = parseFloat(pw.textContent.replace(/\s+/g, '').replace(/[^0-9,.\-]/g, '').replace(',', '.'));
              if (!isNaN(parsed)) p = parsed;
            }
          }
          extra += p;
        });
        var selectsEpo = epoWrap.querySelectorAll('select');
        Array.prototype.slice.call(selectsEpo).forEach(function(sel) {
          if (seenInputs.indexOf(sel) !== -1) return;
          seenInputs.push(sel);
          if (sel.disabled || sel.closest('.tc-hidden, .tc-container-disabled, .section-disabled')) return;
          var opt = sel.options && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
          if (opt && opt.value !== '') {
            extra += parseDataPriceAttr(opt);
          }
        });
      });
      return extra;
    }

    function updateBannerAndCta() {
      var ctaBtn = form.querySelector('.single_add_to_cart_button');
      if (!selectedChoice.varObj) {
        if (banner) banner.hidden = true;
        return;
      }
      var vidInp = form.querySelector('input[name="variation_id"]');
      if (vidInp && selectedChoice.varObj.variation_id) {
        vidInp.value = String(selectedChoice.varObj.variation_id);
      }
      var basePrice = parseFloat(selectedChoice.varObj.price) || 0;
      var mult = selectedChoice.qtyMult || 1;
      form._izVariationPrice = basePrice;
      var epoExtra = computeEpoExtraPrice();
      var totalPrice = (basePrice * mult) + epoExtra;
      var totalHtml = formatMoney(totalPrice);

      var orderTotalEl = document.getElementById('iz-order-total-amount');
      if (orderTotalEl) {
        orderTotalEl.textContent = totalHtml;
      }
      var customTotalEl = form.querySelector('.iz-custom-total-amount');
      if (customTotalEl) {
        customTotalEl.textContent = totalHtml;
      }
      var finalTotalsEl = form.querySelector('.tm-final-totals .amount, .tm-final-totals bdi');
      if (finalTotalsEl) {
        finalTotalsEl.textContent = totalHtml;
      }

      var modeLabel = selectedChoice.mode === 'express' ? 'EXPRESS 24h' : 'Standard';
      var qtyLabel = mult > 1
        ? (mult + ' × 100 szt. (' + mult + ' kompl.)')
        : (qtyClean === 'metrow-kwadratowych' ? (selectedChoice.qtyVal + ' m²') : (selectedChoice.qtyVal + ' szt.'));
      if (banner) {
        banner.innerHTML =
          '<span class="iz-vp-selected-banner__tag iz-vp-selected-banner__tag--' + escapeAttr(selectedChoice.mode) + '">' + escapeHtml(modeLabel) + '</span>' +
          '<span class="iz-vp-selected-banner__text">Wybrano: <strong>' + escapeHtml(qtyLabel) + '</strong> • <strong>' + escapeHtml(totalHtml) + '</strong></span>';
        banner.hidden = false;
      }
      if (ctaBtn) {
        ctaBtn.textContent = 'Dodaj do koszyka (' + totalHtml + ')';
        ctaBtn.classList.remove('disabled', 'wc-variation-selection-needed');
        ctaBtn.disabled = false;
      }
      if (typeof window.izSyncMobileStickyPrice === 'function') {
        window.izSyncMobileStickyPrice(selectedChoice.mode, totalHtml);
      }
    }

    function autoRecoverLeftForChangedSelect() {
      if (!lastChangedSelect || !pCfg.current_vars || !pCfg.current_vars.length) return false;
      var ck = cleanAttrKey(lastChangedSelect.name);
      var cv = lastChangedSelect.value || '';
      if (!cv) return false;
      var cvNorm = normAttrVal(ck, cv);
      var candidate = null;
      var wildcardCandidate = null;
      for (var i = 0; i < pCfg.current_vars.length; i++) {
        var v = pCfg.current_vars[i];
        var a = v.attrs && v.attrs[ck];
        if (a && a.raw_val !== '' && (a.raw_val === cv || a.norm === cvNorm)) {
          candidate = v;
          break;
        }
        if ((!a || a.raw_val === '') && !wildcardCandidate) {
          wildcardCandidate = v;
        }
      }
      if (!candidate) candidate = wildcardCandidate;
      if (!candidate || !candidate.attrs) return false;
      var changedAny = false;
      leftSelects.forEach(function(sel) {
        if (sel === lastChangedSelect) return;
        var ok = cleanAttrKey(sel.name);
        if (!candidate.attrs[ok] || candidate.attrs[ok].raw_val === '') return; // Keep existing choice for wildcard attributes
        var wanted = candidate.attrs[ok].raw_val;
        for (var oi = 0; oi < sel.options.length; oi++) {
          if (sel.options[oi].value === wanted || normAttrVal(ok, sel.options[oi].value) === candidate.attrs[ok].norm) {
            if (sel.value !== sel.options[oi].value) {
              sel.value = sel.options[oi].value;
              changedAny = true;
            }
            break;
          }
        }
      });
      if (qtySelect && candidate.attrs[qtyClean] && candidate.attrs[qtyClean].raw_val !== '') {
        qtySelect.value = candidate.attrs[qtyClean].raw_val;
        selectedChoice.qtyVal = candidate.attrs[qtyClean].raw_val;
      }
      if (changedAny && typeof jQuery !== 'undefined') {
        jQuery(form).trigger('check_variations');
      }
      return true;
    }

    // Long variant tables: show first 7 rows, rest behind a gradient + toggle button.
    var COLLAPSE_AFTER = 7;
    var rowsExpanded = false;
    var userCollapsedRows = false;

    function applyRowCollapse() {
      var rowsWrap = matrixBody.querySelector('.iz-vp-rows');
      if (!rowsWrap) return;
      var rowEls = Array.prototype.slice.call(rowsWrap.querySelectorAll('.iz-vp-row'));
      var oldBtn = matrixBody.querySelector('.iz-vp-more');
      if (oldBtn && oldBtn.parentNode) oldBtn.parentNode.removeChild(oldBtn);
      rowsWrap.classList.remove('is-collapsed');
      rowEls.forEach(function(r) { r.classList.remove('is-extra'); });
      if (rowEls.length <= COLLAPSE_AFTER + 1) return;

      var extra = rowEls.length - COLLAPSE_AFTER;
      // Keep the selected row visible on initial load / filter change, unless the user explicitly collapsed the list.
      var activeIdx = -1;
      rowEls.forEach(function(r, i) { if (r.classList.contains('is-row-active') && activeIdx === -1) activeIdx = i; });
      if (activeIdx >= COLLAPSE_AFTER && !userCollapsedRows) rowsExpanded = true;

      var wrap = document.createElement('div');
      wrap.className = 'iz-vp-more' + (rowsExpanded ? ' is-open' : '');
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'iz-vp-more__btn';
      btn.setAttribute('aria-expanded', rowsExpanded ? 'true' : 'false');
      btn.textContent = rowsExpanded ? 'Zwi\u0144 list\u0119 wariant\u00f3w \u2191' : 'Poka\u017c wi\u0119cej wariant\u00f3w (+' + extra + ') \u2193';
      wrap.appendChild(btn);

      if (!rowsExpanded) {
        rowsWrap.classList.add('is-collapsed');
        rowEls.forEach(function(r, i) { if (i >= COLLAPSE_AFTER) r.classList.add('is-extra'); });
      }

      btn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        rowsExpanded = !rowsExpanded;
        userCollapsedRows = !rowsExpanded;
        applyRowCollapse();
        if (!rowsExpanded) {
          var top = matrixBody.getBoundingClientRect().top + window.pageYOffset - 90;
          if (top < window.pageYOffset) window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
        }
      });
      rowsWrap.parentNode.insertBefore(wrap, rowsWrap.nextSibling);
    }
    function renderMatrix() {
      var leftMap = getActiveLeftFilters();
      var qtys = buildQtyUnion();
      var curIsStandard = (pCfg.role !== 'express');
      var stdVars = curIsStandard ? pCfg.current_vars : (pCfg.paired ? pCfg.paired.vars : []);
      var expVars = !curIsStandard ? pCfg.current_vars : (pCfg.paired ? pCfg.paired.vars : []);
      var stdMeta = curIsStandard ? pCfg : pCfg.paired;
      var expMeta = !curIsStandard ? pCfg : pCfg.paired;
      var hasExpress = !!pCfg.has_express;

      var qtyColLabel = qtyClean === 'metrow-kwadratowych' ? 'Powierzchnia' : 'Nakład';
      var rowsHtml = '';
      var matchedCount = 0;

      var rows = [];
      qtys.forEach(function(qVal) {
        var stdVar = matchVariation(stdVars, qVal, leftMap);
        var expVar = (hasExpress && parseQtyCount(qVal) <= 1000) ? matchVariation(expVars, qVal, leftMap) : null;
        if (!stdVar && !expVar) return;
        rows.push({ qVal: qVal, stdVar: stdVar, expVar: expVar });
      });

      if (!rows.length && autoRecoverLeftForChangedSelect()) {
        leftMap = getActiveLeftFilters();
        qtys.forEach(function(qVal) {
          var stdVar = matchVariation(stdVars, qVal, leftMap);
          var expVar = (hasExpress && parseQtyCount(qVal) <= 1000) ? matchVariation(expVars, qVal, leftMap) : null;
          if (!stdVar && !expVar) return;
          rows.push({ qVal: qVal, stdVar: stdVar, expVar: expVar });
        });
      }

      matchedCount = rows.length;
      if (!matchedCount) {
        if (banner) banner.hidden = true;
        matrixBody.innerHTML = '<div class="iz-vp-matrix-empty">Dla aktualnie wybranej kombinacji parametrów nie znaleziono wariantu. Zmień opcję po lewej stronie (np. uszlachetnienie lub format).</div>';
        return;
      }

      // Ensure selectedChoice points to a valid visible row after attribute changes (e.g., Kalendarze Typ change)
      var foundExisting = rows.some(function(r) {
        if (r.qVal !== selectedChoice.qtyVal) return false;
        return selectedChoice.mode === 'express' ? !!r.expVar : !!r.stdVar;
      });
      if (!foundExisting) {
        var firstRow = rows[0];
        selectedChoice.qtyVal = firstRow.qVal;
        if (pCfg.role === 'express' && firstRow.expVar) {
          selectedChoice.mode = 'express';
          selectedChoice.varObj = firstRow.expVar;
          selectedChoice.isCurrent = true;
        } else if (firstRow.stdVar) {
          selectedChoice.mode = 'standard';
          selectedChoice.varObj = firstRow.stdVar;
          selectedChoice.isCurrent = curIsStandard;
        } else {
          selectedChoice.mode = 'express';
          selectedChoice.varObj = firstRow.expVar;
          selectedChoice.isCurrent = !curIsStandard;
        }
        if (selectedChoice.isCurrent) {
          revertToCurrentProduct(selectedChoice.qtyVal, selectedChoice.varObj);
        }
      }

      var std100Var = isWizytowki ? matchVariation(stdVars, '100', leftMap) : null;
      var exp100Var = (isWizytowki && hasExpress) ? matchVariation(expVars, '100', leftMap) : null;
      var setsRowInserted = false;

      if (isWizytowki && selectedChoice.qtyVal === '100' && selectedChoice.qtyMult < 2) {
        selectedChoice.qtyVal = '200';
        selectedChoice.qtyMult = 1;
        setFormQuantity(1);
      }

      function renderSetsRowHtml() {
        if (!std100Var && !exp100Var) return '';
        var unitSrc = std100Var || exp100Var;
        var isSetsActive = (selectedChoice.qtyVal === '100' && selectedChoice.qtyMult >= 2);
        var expForSets = (setsCount * 100 <= 1000) ? exp100Var : null;
        var html = '<div class="iz-vp-row iz-vp-row--sets' + (isSetsActive ? ' is-row-active' : '') + '">';
        html += '<div class="iz-vp-row__qty iz-vp-sets-wrap">';
        html += '<span class="iz-vp-sets-top">100 szt.</span>';
        html += '<div class="iz-vp-sets-ctrl">';
        html += '<button type="button" class="iz-vp-sets-btn iz-vp-sets-btn--minus" aria-label="Zmniejsz liczbę kompletów">−</button>';
        html += '<span class="iz-vp-sets-val">' + setsCount + '</span>';
        html += '<button type="button" class="iz-vp-sets-btn iz-vp-sets-btn--plus" aria-label="Zwiększ liczbę kompletów">+</button>';
        html += '<span class="iz-vp-sets-unit">kompl.</span>';
        html += '</div>';
        html += '<span class="iz-vp-row__qty-unit">' + escapeHtml(formatMoney(unitSrc.price)) + ' / kompl. (min. 2)</span>';
        html += '</div>';
        html += buildPriceCellHtml('standard', '100', std100Var, stdMeta, curIsStandard, isSetsActive && selectedChoice.mode === 'standard', setsCount);
        if (hasExpress) {
          html += buildPriceCellHtml('express', '100', expForSets, expMeta, !curIsStandard, isSetsActive && selectedChoice.mode === 'express', setsCount);
        }
        if (setsMinWarn) {
          html += '<div class="iz-vp-sets-min-notice" role="status"><span class="iz-config-notice__icon" aria-hidden="true">i</span><span>Minimalna ilość zamówienia to 200 szt. (2 komplety po 100 szt.).</span></div>';
        }
        html += '</div>';
        return html;
      }

      rows.forEach(function(r) {
        var qVal = r.qVal;
        if (isWizytowki) {
          if (qVal === '100' || qVal === '3x100') {
            return;
          }
          if (qVal === '2x100') {
            if (!setsRowInserted) {
              rowsHtml += renderSetsRowHtml();
              setsRowInserted = true;
            }
            return;
          }
          if (!setsRowInserted && parseQtyCount(qVal) >= 200 && (std100Var || exp100Var)) {
            rowsHtml += renderSetsRowHtml();
            setsRowInserted = true;
          }
        }

        var stdVar = r.stdVar;
        var expVar = r.expVar;
        var unitSrc = stdVar || expVar;
        var unitTxt = unitSrc ? formatUnit(unitSrc.price, qVal, qtyClean) : '';
        var displayQty = (qtyClean === 'metrow-kwadratowych') ? (qVal + ' m²') : (qVal + ' szt.');
        var rowActive = (selectedChoice.qtyVal === qVal && !(isWizytowki && qVal === '100'));

        rowsHtml += '<div class="iz-vp-row' + (rowActive ? ' is-row-active' : '') + '">';
        rowsHtml += '<div class="iz-vp-row__qty">';
        rowsHtml += '<span class="iz-vp-row__qty-num">' + escapeHtml(displayQty) + '</span>';
        if (unitTxt) {
          rowsHtml += '<span class="iz-vp-row__qty-unit">' + escapeHtml(unitTxt) + '</span>';
        }
        rowsHtml += '</div>';

        rowsHtml += buildPriceCellHtml('standard', qVal, stdVar, stdMeta, curIsStandard, rowActive && selectedChoice.mode === 'standard', 1);

        if (hasExpress) {
          rowsHtml += buildPriceCellHtml('express', qVal, expVar, expMeta, !curIsStandard, rowActive && selectedChoice.mode === 'express', 1);
        }
        rowsHtml += '</div>';
      });

      if (isWizytowki && !setsRowInserted && (std100Var || exp100Var)) {
        rowsHtml += renderSetsRowHtml();
      }

      var headHtml = '<div class="iz-vp-matrix-cols' + (hasExpress ? ' has-express' : ' single-col') + '">';
      headHtml += '<div class="iz-vp-colhead">' + escapeHtml(qtyColLabel) + '</div>';
      headHtml += '<div class="iz-vp-colhead iz-vp-colhead--std"><span>Standard</span><small>2–4 dni rob.</small></div>';
      if (hasExpress) {
        headHtml += '<div class="iz-vp-colhead iz-vp-colhead--exp"><span>Express 24h</span><small>wysyłka dziś do 12:00</small></div>';
      }
      headHtml += '</div>';

      matrixBody.innerHTML = headHtml + '<div class="iz-vp-rows' + (hasExpress ? ' has-express' : ' single-col') + '">' + rowsHtml + '</div>';
      applyRowCollapse();

      // Sync active variation summary if current qty matches
      if (selectedChoice.qtyVal) {
        var activeV = selectedChoice.mode === 'express'
          ? matchVariation(expVars, selectedChoice.qtyVal, leftMap)
          : matchVariation(stdVars, selectedChoice.qtyVal, leftMap);
        if (activeV) {
          selectedChoice.varObj = activeV;
          updateBannerAndCta();
        }
      }
    }

    function buildPriceCellHtml(mode, qtyVal, vObj, metaObj, isCurrentProd, isSelected, qtyMult) {
      var mult = qtyMult || 1;
      var cls = 'iz-vp-cell iz-vp-cell--' + mode + (isSelected ? ' is-selected' : '');
      if (!vObj) {
        return '<div class="' + cls + ' is-unavailable"><span class="iz-vp-na" title="Niedostępne dla tego wariantu">—</span></div>';
      }
      var targetPid = metaObj ? metaObj.product_id : pCfg.product_id;
      var targetUrl = metaObj ? metaObj.permalink : pCfg.permalink;
      var shownPrice = (parseFloat(vObj.price) || 0) * mult;

      return '<div class="' + cls + '" data-mode="' + escapeAttr(mode) + '" data-qty="' + escapeAttr(qtyVal) + '" data-qty-mult="' + escapeAttr(mult) + '" data-var-id="' + escapeAttr(vObj.variation_id) + '" data-pid="' + escapeAttr(targetPid) + '" data-url="' + escapeAttr(targetUrl) + '" data-current="' + (isCurrentProd ? '1' : '0') + '">' +
        '<button type="button" class="iz-vp-price-btn" title="Wybierz nakład">' +
          '<span class="iz-vp-price-main">' + escapeHtml(formatMoney(shownPrice)) + '</span>' +
        '</button>' +
      '</div>';
    }

    function applyCellSelection(cellEl, submitNow) {
      var mode = cellEl.getAttribute('data-mode');
      var qtyVal = cellEl.getAttribute('data-qty');
      var qtyMult = parseInt(cellEl.getAttribute('data-qty-mult') || '1', 10) || 1;
      var isCur = cellEl.getAttribute('data-current') === '1';
      var pid = parseInt(cellEl.getAttribute('data-pid'), 10);
      var url = cellEl.getAttribute('data-url');

      var curIsStandard = (pCfg.role !== 'express');
      var varsPool = (mode === 'express')
        ? (!curIsStandard ? pCfg.current_vars : (pCfg.paired ? pCfg.paired.vars : []))
        : (curIsStandard ? pCfg.current_vars : (pCfg.paired ? pCfg.paired.vars : []));
      var vObj = matchVariation(varsPool, qtyVal, getActiveLeftFilters());

      selectedChoice.mode = mode;
      selectedChoice.qtyVal = qtyVal;
      selectedChoice.qtyMult = qtyMult;
      selectedChoice.isCurrent = isCur;
      selectedChoice.varObj = vObj;
      selectedChoice.targetProductId = pid;
      selectedChoice.targetPermalink = url;

      setFormQuantity(qtyMult);

      if (isCur) {
        revertToCurrentProduct(qtyVal, vObj, !!submitNow);
      } else {
        setFormTarget(pid, url, vObj, false);
      }

      Array.prototype.slice.call(matrixBody.querySelectorAll('.iz-vp-cell.is-selected')).forEach(function(el) {
        el.classList.remove('is-selected');
      });
      Array.prototype.slice.call(matrixBody.querySelectorAll('.iz-vp-row.is-row-active')).forEach(function(el) {
        el.classList.remove('is-row-active');
      });
      cellEl.classList.add('is-selected');
      if (cellEl.parentNode) cellEl.parentNode.classList.add('is-row-active');
      updateBannerAndCta();

      if (submitNow) {
        // Re-assert variation_id + product targets and sync all TM EPO fields synchronously before AJAX add-to-cart
        if (isCur && vObj && vObj.variation_id) {
          var vidInp = form.querySelector('input[name="variation_id"]');
          if (vidInp) vidInp.value = String(vObj.variation_id);
        } else if (!isCur && vObj) {
          setFormTarget(pid, url, vObj, false);
        }
        syncEpoBeforeSubmit();
        var quickBtnEl = cellEl.querySelector('.iz-vp-quick-cart');
        submitCartAjax(quickBtnEl);
      }
    }

    var isAjaxSubmitting = false;
    var feedbackTimer = null;

    function showCartFeedback(type, msg) {
      var fb = document.getElementById('iz-vp-cart-feedback');
      var viewBtn = document.getElementById('iz-vp-view-cart-btn');
      clearTimeout(feedbackTimer);
      if (fb) {
        if (!msg) {
          fb.hidden = true;
          fb.textContent = '';
          fb.classList.remove('is-success', 'is-error');
        } else {
          fb.classList.remove('is-success', 'is-error');
          fb.classList.add(type === 'error' ? 'is-error' : 'is-success');
          fb.textContent = msg;
          fb.hidden = false;
        }
      }
      if (typeof window.izShowMobileStickyToast === 'function') {
        window.izShowMobileStickyToast(type, msg);
      }
      if (viewBtn && type === 'success' && msg) {
        viewBtn.classList.add('is-highlighted');
        feedbackTimer = setTimeout(function() {
          viewBtn.classList.remove('is-highlighted');
        }, 4500);
      }
    }

    function submitCartAjax(triggerBtn) {
      if (isAjaxSubmitting) return;
      if (typeof window.fetch !== 'function' || typeof window.FormData !== 'function') {
        prepareFormForSubmit();
        form.submit();
        return;
      }

      prepareFormForSubmit();
      isAjaxSubmitting = true;
      showCartFeedback('', '');

      var ctaBtn = form.querySelector('.single_add_to_cart_button');
      var prevCtaText = ctaBtn ? ctaBtn.textContent : '';
      if (ctaBtn) {
        ctaBtn.classList.add('is-loading');
        ctaBtn.disabled = true;
        ctaBtn.textContent = 'Dodawanie do koszyka…';
      }
      if (typeof window.izSetMobileStickyLoading === 'function') {
        window.izSetMobileStickyLoading(true);
      }
      if (triggerBtn && triggerBtn !== ctaBtn) {
        triggerBtn.classList.add('is-loading');
        triggerBtn.disabled = true;
      }

      var targetUrl = form.getAttribute('action') || window.location.href;
      var fd = new FormData(form);
      var targetPid = selectedChoice.isCurrent ? origFormState.productId : (selectedChoice.targetProductId || origFormState.productId);
      if (!fd.get('add-to-cart') && targetPid) {
        fd.set('add-to-cart', String(targetPid));
      }
      // When submitting a cross-mode (Standard <-> Express 24h) variation, stamp target product's exact attribute slugs in FormData only (never mutating DOM <select> options)
      if (!selectedChoice.isCurrent && selectedChoice.varObj && selectedChoice.varObj.attrs) {
        Object.keys(selectedChoice.varObj.attrs).forEach(function(ak) {
          var targetAttr = selectedChoice.varObj.attrs[ak];
          if (targetAttr && targetAttr.raw_key && targetAttr.raw_val !== '') {
            fd.set(targetAttr.raw_key, targetAttr.raw_val);
          }
        });
      }

      window.fetch(targetUrl, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
      }).then(function(resp) {
        return resp.text();
      }).then(function(html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var errItems = Array.prototype.slice.call(doc.querySelectorAll('.woocommerce-error li, ul.woocommerce-error li'));
        if (errItems.length) {
          var errMsgs = errItems.map(function(li) {
            var t = (li.textContent || '').replace(/\s+/g, ' ').trim();
            var m = t.match(/^"([^"]+)"\s+is a required field\.?$/i);
            return m ? ('Pole „' + m[1] + '” jest wymagane.') : t;
          }).filter(Boolean);
          showCartFeedback('error', errMsgs.join(' '));
          return;
        }

        // Update header cart counter & total immediately from response HTML
        var newCartLink = doc.querySelector('a.iz-header-cart-link');
        var curCartLink = document.querySelector('a.iz-header-cart-link');
        if (newCartLink && curCartLink && curCartLink.parentNode) {
          curCartLink.outerHTML = newCartLink.outerHTML;
        }
        if (typeof jQuery !== 'undefined') {
          jQuery(document.body).trigger('wc_fragment_refresh');
        }
        showCartFeedback('success', '✓ Dodano do koszyka');
        izResetOrderAttachments(form, {
          markTokenConsumed: true,
          resetNotes: IZ_POST_ADD_RESET_CONFIG.resetNotes
        });
        try {
          window.sessionStorage.setItem('iz_cart_added_path_' + window.location.pathname, '1');
        } catch (e) {}
      }).catch(function() {
        showCartFeedback('error', 'Nie udało się dodać produktu do koszyka. Spróbuj ponownie.');
      }).finally(function() {
        isAjaxSubmitting = false;
        if (typeof window.izSetMobileStickyLoading === 'function') {
          window.izSetMobileStickyLoading(false);
        }
        if (ctaBtn) {
          ctaBtn.classList.remove('is-loading');
          ctaBtn.disabled = false;
          if (selectedChoice.varObj) {
            updateBannerAndCta();
          } else if (prevCtaText) {
            ctaBtn.textContent = prevCtaText;
          }
        }
        if (triggerBtn && triggerBtn !== ctaBtn) {
          triggerBtn.classList.remove('is-loading');
          triggerBtn.disabled = false;
        }
      });
    }

    matrixBody.addEventListener('click', function(e) {
      var minusBtn = e.target.closest('.iz-vp-sets-btn--minus');
      var plusBtn = e.target.closest('.iz-vp-sets-btn--plus');
      if (minusBtn || plusBtn) {
        e.preventDefault();
        if (minusBtn) {
          if (setsCount <= 2) {
            setsCount = 2;
            setsMinWarn = true;
          } else {
            setsCount--;
            setsMinWarn = false;
          }
        }
        if (plusBtn && setsCount < 50) {
          setsCount++;
          setsMinWarn = false;
        }
        if (selectedChoice.qtyVal === '100') {
          selectedChoice.qtyMult = setsCount;
          if (selectedChoice.mode === 'express' && setsCount * 100 > 1000) {
            selectedChoice.mode = 'standard';
          }
          setFormQuantity(setsCount);
        }
        renderMatrix();
        return;
      }

      var cellEl = e.target.closest('.iz-vp-cell');
      if (!cellEl || cellEl.classList.contains('is-unavailable')) return;
      e.preventDefault();
      applyCellSelection(cellEl, false);
    });

    // Guard in capture phase BEFORE TM EPO / WC submit validators so variation_id, target product and EPO inputs are always ready
    function prepareFormForSubmit() {
      if (selectedChoice.isCurrent && selectedChoice.varObj && selectedChoice.varObj.variation_id) {
        var vidInp = form.querySelector('input[name="variation_id"]');
        if (vidInp) vidInp.value = String(selectedChoice.varObj.variation_id);
      } else if (!selectedChoice.isCurrent && selectedChoice.varObj) {
        setFormTarget(selectedChoice.targetProductId, selectedChoice.targetPermalink, selectedChoice.varObj, false);
      }
      syncEpoBeforeSubmit();
    }

    form.addEventListener('submit', function(e) {
      e.preventDefault();
      e.stopImmediatePropagation();
      submitCartAjax(form.querySelector('.single_add_to_cart_button'));
    }, true);
    form.addEventListener('click', function(e) {
      if (e.target && e.target.closest('.single_add_to_cart_button')) {
        prepareFormForSubmit();
      }
    }, true);

    var renderTimer = null;
    function scheduleRender() {
      clearTimeout(renderTimer);
      renderTimer = setTimeout(renderMatrix, 35);
    }

    var papierSel = null;
    var finishSel = null;
    leftSelects.forEach(function(s) {
      var ck = cleanAttrKey(s.name);
      if (ck === 'papier') papierSel = s;
      if (ck === 'uszlachetnienie') finishSel = s;
    });

    function isSpecialPaperVal(val) {
      var v = String(val || '').toLowerCase();
      return v.indexOf('kraft') !== -1 || v.indexOf('perł') !== -1 || v.indexOf('perlow') !== -1;
    }

    function isLaminateVal(val) {
      var v = String(val || '').toLowerCase();
      return v.indexOf('laminat') !== -1 || v.indexOf('folia') !== -1 || v.indexOf('soft') !== -1;
    }

    function syncPaperFinishLock(changedSel) {
      if (!papierSel || !finishSel) return;
      var tableEl = finishSel.closest('table.iz-vp-variations');
      var noticeEl = document.querySelector('.iz-config-notice');
      if (tableEl && !noticeEl) {
        noticeEl = document.createElement('div');
        noticeEl.className = 'iz-config-notice';
        noticeEl.hidden = true;
        tableEl.parentNode.insertBefore(noticeEl, tableEl.nextSibling);
      }

      function showNotice(msg) {
        if (!noticeEl) return;
        if (!msg) {
          noticeEl.hidden = true;
          noticeEl.innerHTML = '';
          return;
        }
        noticeEl.innerHTML = '<span class="iz-config-notice__icon" aria-hidden="true">i</span><span>' + escapeHtml(msg) + '</span>';
        noticeEl.hidden = false;
      }

      var specialPaper = isSpecialPaperVal(papierSel.value);
      var lamSelected = isLaminateVal(finishSel.value);
      var brakSelected = finishSel.value.toLowerCase().indexOf('brak') !== -1;

      if (changedSel === papierSel && specialPaper && !brakSelected) {
        var brakOpt = null;
        Array.prototype.slice.call(finishSel.options).forEach(function(opt) {
          if (opt.value && opt.value.toLowerCase().indexOf('brak') !== -1 && !brakOpt) brakOpt = opt;
        });
        if (brakOpt) {
          finishSel.value = brakOpt.value;
          showNotice('Informacja: Papier Ekologiczny kraft / Perłowy nie jest laminowany — automatycznie ustawiono wariant bez uszlachetnienia.');
        }
      } else if (changedSel === finishSel && lamSelected && specialPaper) {
        var kredaOpt = null;
        Array.prototype.slice.call(papierSel.options).forEach(function(opt) {
          if (opt.value && !isSpecialPaperVal(opt.value) && !kredaOpt) kredaOpt = opt;
        });
        if (kredaOpt) {
          papierSel.value = kredaOpt.value;
          showNotice('Informacja: Wybrany laminat wymaga papieru Kreda mat 350g — automatycznie zmieniono rodzaj papieru.');
        }
      } else if (changedSel === papierSel && !specialPaper && brakSelected) {
        var stdOpt = null;
        Array.prototype.slice.call(finishSel.options).forEach(function(opt) {
          if (opt.value && opt.value.toLowerCase().indexOf('brak') === -1 && !stdOpt) stdOpt = opt;
        });
        if (stdOpt) finishSel.value = stdOpt.value;
        showNotice('');
      } else if (changedSel === finishSel && brakSelected && !specialPaper) {
        var spOpt = null;
        Array.prototype.slice.call(papierSel.options).forEach(function(opt) {
          if (opt.value && isSpecialPaperVal(opt.value) && !spOpt) spOpt = opt;
        });
        if (spOpt) {
          papierSel.value = spOpt.value;
          showNotice('Informacja: Opcja bez uszlachetnienia dotyczy papierów ozdobnych — automatycznie wybrano papier ' + spOpt.text + '.');
        }
      } else if (!changedSel && specialPaper && !brakSelected) {
        var initBrak = null;
        Array.prototype.slice.call(finishSel.options).forEach(function(opt) {
          if (opt.value && opt.value.toLowerCase().indexOf('brak') !== -1 && !initBrak) initBrak = opt;
        });
        if (initBrak) finishSel.value = initBrak.value;
      }

      // Never disable <option>s so grayed options remain clickable and trigger auto-switch!
      var nowSpecial = isSpecialPaperVal(papierSel.value);
      var nowLam = isLaminateVal(finishSel.value);
      Array.prototype.slice.call(finishSel.options).forEach(function(opt) {
        opt.disabled = false;
        if (!opt.value) return;
        var isBrak = opt.value.toLowerCase().indexOf('brak') !== -1;
        opt.classList.toggle('iz-opt-muted', nowSpecial ? !isBrak : isBrak);
      });
      Array.prototype.slice.call(papierSel.options).forEach(function(opt) {
        opt.disabled = false;
        if (!opt.value) return;
        opt.classList.toggle('iz-opt-muted', nowLam && isSpecialPaperVal(opt.value));
      });
    }

    var isPoster = (pCfg.slug && pCfg.slug.indexOf('plakat') !== -1);
    function updatePosterShippingNotice() {
      if (!isPoster) return;
      var fmtSel = null;
      leftSelects.forEach(function(s) {
        var ck = cleanAttrKey(s.name);
        if (ck === 'format' || ck === 'rozmiar') fmtSel = s;
      });
      if (!fmtSel) return;
      var tableEl = fmtSel.closest('table.iz-vp-variations');
      if (!tableEl) return;
      var noteEl = document.querySelector('.iz-poster-ship-notice');
      if (!noteEl) {
        noteEl = document.createElement('div');
        noteEl.className = 'iz-config-notice iz-poster-ship-notice';
        tableEl.parentNode.insertBefore(noteEl, tableEl.nextSibling);
      }
      var v = String(fmtSel.value || '').trim().toLowerCase();
      var isLarge = /\b(a2|a1|a0|b2|b1|b0)\b|50\s*[x×]\s*70|70\s*[x×]\s*100|100\s*[x×]\s*70/i.test(v) && !/\b(a4|a3)\b/i.test(v);
      if (isLarge) {
        noteEl.classList.add('is-courier-only');
        noteEl.innerHTML = '<span class="iz-config-notice__icon" aria-hidden="true">i</span><span>Dla formatów większych niż A3 wysyłka realizowana jest wyłącznie kurierem (ze względu na gabaryt tuby).</span>';
      } else {
        noteEl.classList.remove('is-courier-only');
        noteEl.innerHTML = '<span class="iz-config-notice__icon" aria-hidden="true">i</span><span>Wysyłka dla formatu do A3: dostępny <strong>Paczkomat InPost</strong> oraz <strong>Kurier DPD (1–2 dni)</strong>.</span>';
      }
    }

    leftSelects.forEach(function(sel) {
      sel.addEventListener('change', function() {
        lastChangedSelect = sel;
        syncPaperFinishLock(sel);
        updatePosterShippingNotice();
        if (!selectedChoice.isCurrent) {
          selectedChoice.mode = pCfg.role || 'standard';
          selectedChoice.isCurrent = true;
          revertToCurrentProduct(qtySelect ? qtySelect.value : '', null);
        }
        scheduleRender();
      });
    });

    if (typeof jQuery !== 'undefined') {
      jQuery(form).on('woocommerce_update_variation_values', function() {
        sanitizeAndDedupeSelects();
      });
      jQuery(form).on('woocommerce_variation_has_changed found_variation reset_data', function() {
        sanitizeAndDedupeSelects();
        if (qtySelect && qtySelect.value && selectedChoice.isCurrent) {
          selectedChoice.qtyVal = qtySelect.value;
        }
        scheduleRender();
      });
      jQuery(form).on('change input', '.tm-extra-product-options input, .tm-extra-product-options select, select.iz-epo-select', function() {
        setTimeout(updateBannerAndCta, 35);
      });
      jQuery(form).on('tm-epo-update', function() {
        setTimeout(updateBannerAndCta, 45);
      });
      jQuery(document).on('tm-epo-after-update tc-epo-after-update', function() {
        setTimeout(updateBannerAndCta, 35);
      });
    }

    ensureInitialDefaults();
    sanitizeAndDedupeSelects();
    syncPaperFinishLock(null);
    updatePosterShippingNotice();
    renderMatrix();
  }

  /* =========================================================================
     4. Accessible, Viewport-Clamped (i) Tooltips in Left Configurator
     ========================================================================= */
  function initInfoTips() {
    var box = null;
    var activeTrigger = null;
    var pinnedByClick = false;

    function ensureBox() {
      if (!box) {
        box = document.createElement('div');
        box.id = 'iz-floating-tooltip';
        box.className = 'iz-floating-tooltip';
        box.setAttribute('role', 'tooltip');
        box.hidden = true;
        document.body.appendChild(box);
      }
      return box;
    }

    function getTipText(el) {
      if (!el) return '';
      return el.getAttribute('data-tip') || el.getAttribute('data-tm-tooltip-html') || el.getAttribute('aria-label') || '';
    }

    function positionBox(el) {
      if (!box || !el || box.hidden) return;
      var rect = el.getBoundingClientRect();
      var vw = window.innerWidth || document.documentElement.clientWidth;
      var vh = window.innerHeight || document.documentElement.clientHeight;
      var pad = 16;

      box.style.left = '0px';
      box.style.top = '0px';
      var tipW = box.offsetWidth;
      var tipH = box.offsetHeight;

      var left = rect.left + (rect.width / 2) - (tipW / 2);
      if (left < pad) left = pad;
      if (left + tipW > vw - pad) left = Math.max(pad, vw - tipW - pad);

      var top = rect.top - tipH - 10;
      if (top < pad) {
        top = rect.bottom + 10;
      }
      if (top + tipH > vh - pad) {
        top = Math.max(pad, vh - tipH - pad);
      }

      box.style.left = Math.round(left) + 'px';
      box.style.top = Math.round(top) + 'px';
    }

    function showTip(el, pinned) {
      var txt = getTipText(el);
      if (!txt) return;
      ensureBox();
      if (activeTrigger && activeTrigger !== el) {
        activeTrigger.classList.remove('is-open');
      }
      activeTrigger = el;
      pinnedByClick = !!pinned;
      el.classList.add('is-open');
      box.textContent = txt;
      box.hidden = false;
      positionBox(el);
    }

    function hideTip() {
      if (activeTrigger) {
        activeTrigger.classList.remove('is-open');
        activeTrigger = null;
      }
      pinnedByClick = false;
      if (box) box.hidden = true;
    }

    document.addEventListener('click', function(e) {
      var tip = e.target.closest('.iz-info-tip');
      if (tip) {
        e.preventDefault();
        e.stopPropagation();
        if (activeTrigger === tip && pinnedByClick && box && !box.hidden) {
          hideTip();
        } else {
          showTip(tip, true);
        }
        return;
      }
      if (box && !box.contains(e.target)) {
        hideTip();
      }
    });

    document.addEventListener('mouseover', function(e) {
      var tip = e.target.closest('.iz-info-tip');
      if (tip && !pinnedByClick) {
        showTip(tip, false);
      }
    });

    document.addEventListener('mouseout', function(e) {
      var tip = e.target.closest('.iz-info-tip');
      if (tip && !pinnedByClick) {
        var rel = e.relatedTarget;
        if (!rel || (!tip.contains(rel) && (!box || !box.contains(rel)))) {
          hideTip();
        }
      }
    });

    document.addEventListener('focusin', function(e) {
      var tip = e.target.closest('.iz-info-tip');
      if (tip) showTip(tip, false);
    });

    document.addEventListener('focusout', function(e) {
      var tip = e.target.closest('.iz-info-tip');
      if (tip && !pinnedByClick) hideTip();
    });

    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') hideTip();
    });

    window.addEventListener('scroll', function() {
      if (activeTrigger && box && !box.hidden) positionBox(activeTrigger);
    }, { passive: true });

    window.addEventListener('resize', function() {
      if (activeTrigger && box && !box.hidden) positionBox(activeTrigger);
    });
  }

  /* =========================================================================
     5. Unified File Upload Zone & Progress Status (Extra Product Options)
     ========================================================================= */
  // Czysta opcja konfiguracji resetu formularza po dodaniu produktu do koszyka.
  // Zmień resetNotes na false, jeśli pole uwag/opisu projektu (<textarea>) ma pozostać po dodaniu do koszyka.
  var IZ_POST_ADD_RESET_CONFIG = {
    resetNotes: true,
    resetTextFields: true,
    resetProjectChoices: true
  };

  function izMarkDesignTokenConsumed(token) {
    if (!token) return;
    try {
      var key = 'iz_consumed_design_tokens';
      var list = JSON.parse(window.sessionStorage.getItem(key) || '[]');
      if (!Array.isArray(list)) list = [];
      if (list.indexOf(token) === -1) {
        list.push(token);
        if (list.length > 20) list = list.slice(-20);
        window.sessionStorage.setItem(key, JSON.stringify(list));
      }
    } catch (e) {}
  }

  function izIsDesignTokenConsumed(token) {
    if (!token) return false;
    try {
      var list = JSON.parse(window.sessionStorage.getItem('iz_consumed_design_tokens') || '[]');
      return Array.isArray(list) && list.indexOf(token) !== -1;
    } catch (e) {
      return false;
    }
  }

  function izClearSingleUploadSlot(box, emptyMsg, skipHook) {
    if (!box) return;
    if (!skipHook && typeof box._izResetUploadSlot === 'function') {
      box._izResetUploadSlot();
      return;
    }
    var msg = emptyMsg || 'Kliknij, aby wybrać plik';
    box.classList.remove('izebra-has-file', 'iz-upload-active', 'iz-upload-from-generator', 'tm-error', 'has-error', 'iz-upload-slot--hidden-4-0');
    box.querySelectorAll('.iz-epo-generator-badge, label.tm-error, .tm-error-message, input.tmcp-upload-hidden').forEach(function(el) {
      el.remove();
    });
    box.querySelectorAll('.tm-filename').forEach(function(fn) {
      fn.textContent = '';
    });
    box.querySelectorAll('.tc-upload-preview').forEach(function(prev) {
      prev.innerHTML = '';
      prev.classList.add('tc-hidden');
      prev.classList.remove('multiple');
    });
    var inp = box.querySelector('input[type="file"]');
    if (inp) {
      inp.removeAttribute('data-file');
      if (inp.dataset && 'file' in inp.dataset) {
        delete inp.dataset.file;
      }
      inp.classList.remove('tm-error', 'error');
      try {
        inp.value = '';
      } catch (e) {}
      if (inp.files && inp.files.length > 0 && typeof DataTransfer === 'function') {
        try {
          inp.files = new DataTransfer().files;
        } catch (e2) {}
      }
      if (typeof jQuery !== 'undefined') {
        var $inp = jQuery(inp);
        var $epoHolder = $inp.closest('.tm-extra-product-options');
        var uniqid = $inp.closest('.cpf-element').attr('data-uniqid');
        if ($epoHolder.length && uniqid) {
          var numUploads = $epoHolder.data('num_uploads');
          if (numUploads && numUploads[uniqid]) {
            delete numUploads[uniqid];
            $epoHolder.data('num_uploads', numUploads);
          }
        }
        $inp.trigger('change.cpfv').trigger('change.cpf');
      } else {
        inp.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }
    var fb = box.querySelector('.iz-upload-feedback');
    if (fb) {
      fb.textContent = msg;
    }
  }

  function izResetOrderAttachments(rootScope, options) {
    var opts = options || {};
    var resetNotes = typeof opts.resetNotes === 'boolean'
      ? opts.resetNotes
      : !!IZ_POST_ADD_RESET_CONFIG.resetNotes;
    var clearGeneratorBox = opts.clearGeneratorBox !== false;
    var scope = (rootScope && typeof rootScope.querySelectorAll === 'function') ? rootScope : document;

    // 1. Wyczyść referencję formularza do projektu z kreatora wizytówek (bez usuwania plików na serwerze)
    if (clearGeneratorBox) {
      var tokenInput = scope.querySelector('#iz-design-token-input') || document.getElementById('iz-design-token-input');
      if (tokenInput) {
        if (opts.markTokenConsumed && tokenInput.value) {
          izMarkDesignTokenConsumed(tokenInput.value);
        }
        tokenInput.value = '';
        tokenInput.remove();
      }
      var attachedBox = scope.querySelector('#iz-attached-design-box') || document.getElementById('iz-attached-design-box');
      if (attachedBox) {
        attachedBox.remove();
      }
      document.querySelectorAll('.iz-epo-generator-badge').forEach(function(badge) {
        badge.remove();
      });
    }

    // 2. Zresetuj wszystkie pola uploadu TM EPO w formularzu produktu (globalnie dla wszystkich produktów)
    var uploadBoxes = Array.prototype.slice.call(scope.querySelectorAll('.tm-extra-product-options .cpf-type-upload, .cpf-type-upload'));
    if (!uploadBoxes.length && scope !== document) {
      uploadBoxes = Array.prototype.slice.call(document.querySelectorAll('.tm-extra-product-options .cpf-type-upload'));
    }
    uploadBoxes.forEach(function(box) {
      izClearSingleUploadSlot(box);
    });

    document.querySelectorAll('.iz-upload-unified-box__slots').forEach(function(slotsWrap) {
      var visibleSlots = slotsWrap.querySelectorAll('.cpf-type-upload:not(.iz-upload-slot--hidden-4-0)');
      slotsWrap.classList.toggle('is-single', visibleSlots.length <= 1);
    });

    if (typeof jQuery !== 'undefined') {
      var $epoForm = jQuery(scope).is('form.cart') ? jQuery(scope) : jQuery(scope).find('form.cart').first();
      if (!$epoForm.length) {
        $epoForm = jQuery('form.cart').first();
      }
      if ($epoForm.length) {
        $epoForm.trigger({ type: 'tm-epo-update', norules: 2 });
      }
    }

    // 3. Reset pola uwag (<textarea>), innych pól tekstowych oraz wyborów projektu w sekcji opcji produktu (TM EPO)
    if (resetNotes) {
      var textareas = Array.prototype.slice.call(scope.querySelectorAll('.tm-extra-product-options textarea.tmcp-textarea, .tm-extra-product-options textarea, textarea.iz-project-notes-textarea'));
      if (!textareas.length && scope !== document) {
        textareas = Array.prototype.slice.call(document.querySelectorAll('.tm-extra-product-options textarea.tmcp-textarea, textarea.iz-project-notes-textarea'));
      }
      textareas.forEach(function(ta) {
        ta.value = '';
        ta.style.removeProperty('height');
        ta.classList.remove('tm-error', 'error');
        ta.dispatchEvent(new Event('input', { bubbles: true }));
        ta.dispatchEvent(new Event('change', { bubbles: true }));
      });
    }

    var resetTextFields = typeof opts.resetTextFields === 'boolean'
      ? opts.resetTextFields
      : !!IZ_POST_ADD_RESET_CONFIG.resetTextFields;
    if (resetTextFields) {
      var textInputs = Array.prototype.slice.call(scope.querySelectorAll('.tm-extra-product-options input.tmcp-textfield, .tm-extra-product-options .cpf-type-textfield input, .tm-extra-product-options input[type="text"].tm-epo-field, .tm-extra-product-options input[type="number"].tm-epo-field, .tm-extra-product-options input[type="email"].tm-epo-field, .tm-extra-product-options input[type="url"].tm-epo-field'));
      if (!textInputs.length && scope !== document) {
        textInputs = Array.prototype.slice.call(document.querySelectorAll('.tm-extra-product-options input.tmcp-textfield, .tm-extra-product-options .cpf-type-textfield input, .tm-extra-product-options input[type="text"].tm-epo-field, .tm-extra-product-options input[type="number"].tm-epo-field, .tm-extra-product-options input[type="email"].tm-epo-field, .tm-extra-product-options input[type="url"].tm-epo-field'));
      }
      textInputs.forEach(function(txtInp) {
        txtInp.value = txtInp.defaultValue || '';
        txtInp.classList.remove('tm-error', 'error');
        txtInp.dispatchEvent(new Event('input', { bubbles: true }));
        txtInp.dispatchEvent(new Event('change', { bubbles: true }));
      });
    }

    var resetProjectChoices = typeof opts.resetProjectChoices === 'boolean'
      ? opts.resetProjectChoices
      : !!IZ_POST_ADD_RESET_CONFIG.resetProjectChoices;
    if (resetProjectChoices) {
      var epoContainers = Array.prototype.slice.call(scope.querySelectorAll('.tm-extra-product-options'));
      if (!epoContainers.length && scope !== document) {
        epoContainers = Array.prototype.slice.call(document.querySelectorAll('.tm-extra-product-options'));
      }
      epoContainers.forEach(function(epo) {
        // Przywróć checkboxy opcjonalne (np. opcje projektu / sprawdzenia plików) do stanu początkowego
        epo.querySelectorAll('input.tmcp-checkbox').forEach(function(cb) {
          var defChecked = !!cb.defaultChecked;
          if (cb.checked !== defChecked) {
            cb.checked = defChecked;
            cb.dispatchEvent(new Event('change', { bubbles: true }));
            if (typeof jQuery !== 'undefined') {
              jQuery(cb).trigger('change.tmepo').trigger('change.cpf');
            }
          }
        });

        // Przywróć grupy wyborów związanych z projektem/plikami (np. "Projekt graficzny") do wartości domyślnej
        epo.querySelectorAll('.cpf-element.cpf-type-radio, .cpf-element.cpf-type-select').forEach(function(el) {
          var lbl = el.querySelector('.tm-epo-element-label, .tc-epo-element-label-text');
          var lblTxt = lbl ? (lbl.textContent || '') : '';
          if (!/projekt|plik|grafik|sprawdzen|kreator|wizualiz/i.test(lblTxt)) return;

          if (el.classList.contains('cpf-type-radio')) {
            var radios = Array.prototype.slice.call(el.querySelectorAll('input.tmcp-radio'));
            if (!radios.length) return;
            var cheapestIdx = izPickCheapestIndex(radios);
            var defRadio = radios[cheapestIdx >= 0 ? cheapestIdx : 0];
            if (defRadio && !defRadio.checked) {
              defRadio.checked = true;
              defRadio.dispatchEvent(new Event('change', { bubbles: true }));
              if (typeof jQuery !== 'undefined') {
                jQuery(defRadio).trigger('change.tmepo').trigger('change.cpf');
              }
            }
            // Zsynchronizuj ewentualny zmapowany select.iz-epo-select z tabelki parametrów
            document.querySelectorAll('select.iz-epo-select').forEach(function(proxySel) {
              if (proxySel._izEpoEl === el) {
                var targetIdx = radios.indexOf(defRadio);
                if (targetIdx >= 0 && proxySel.value !== String(targetIdx)) {
                  proxySel.value = String(targetIdx);
                  proxySel.dispatchEvent(new Event('change', { bubbles: true }));
                }
              }
            });
          } else {
            var sel = el.querySelector('select.tmcp-select');
            if (sel && sel.options && sel.options.length) {
              var optArr = Array.prototype.slice.call(sel.options);
              var defIdx = izPickCheapestIndex(optArr);
              if (defIdx >= 0 && sel.selectedIndex !== defIdx) {
                sel.selectedIndex = defIdx;
                sel.dispatchEvent(new Event('change', { bubbles: true }));
                if (typeof jQuery !== 'undefined') {
                  jQuery(sel).trigger('change.tmepo').trigger('change.cpf');
                }
              }
            }
          }
        });
      });
    }
  }
  window.izResetOrderAttachments = izResetOrderAttachments;

  function initUploadZones() {
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.tm-extra-product-options .cpf-type-upload'));
    if (!boxes.length) return;

    var firstBox = boxes[0];
    if (firstBox.parentNode && !document.querySelector('.iz-upload-unified-box')) {
      var unified = document.createElement('div');
      unified.className = 'iz-upload-unified-box';
      var heading = document.createElement('div');
      heading.className = 'iz-upload-unified-box__head';
      heading.innerHTML = '<strong>Załączniki do zamówienia</strong><span>Dodaj przód i tył projektu lub materiały (PDF, CDR, TIFF, JPG)</span>';
      unified.appendChild(heading);

      var slotsGrid = document.createElement('div');
      slotsGrid.className = 'iz-upload-unified-box__slots' + (boxes.length === 1 ? ' is-single' : '');
      unified.appendChild(slotsGrid);

      var oldParents = boxes.map(function(b) { return b.parentNode; });
      firstBox.parentNode.insertBefore(unified, firstBox);
      boxes.forEach(function(b) {
        b.classList.add('iz-upload-slot');
        b.style.removeProperty('margin-bottom');
        slotsGrid.appendChild(b);
      });
      // Collapse emptied wrappers left behind (removes the big blank gap between Plik nr 1 and Plik nr 2)
      var epoRoot = firstBox.closest('.tm-extra-product-options') || document.querySelector('.tm-extra-product-options');
      oldParents.forEach(function(p) {
        var node = p;
        while (node && node !== epoRoot && node !== document.body && !unified.contains(node)) {
          var hasContent = node.querySelector('input, select, textarea, button, img, h1, h2, h3, h4') ||
            (node.textContent || '').replace(/\s+/g, '') !== '';
          if (hasContent) break;
          node.style.display = 'none';
          node = node.parentNode;
        }
      });
    }

    function clearUploadInlineSpacing() {
      boxes.forEach(function(b) {
        if (b.style.marginBottom) {
          b.style.removeProperty('margin-bottom');
        }
      });
    }
    clearUploadInlineSpacing();
    window.addEventListener('load', clearUploadInlineSpacing);
    window.addEventListener('resize', clearUploadInlineSpacing);
    setTimeout(clearUploadInlineSpacing, 350);
    setTimeout(clearUploadInlineSpacing, 900);
    if (typeof MutationObserver !== 'undefined') {
      var slotsWrap = document.querySelector('.iz-upload-unified-box__slots');
      if (slotsWrap && !slotsWrap.dataset.izObs) {
        slotsWrap.dataset.izObs = '1';
        new MutationObserver(function() {
          clearUploadInlineSpacing();
        }).observe(slotsWrap, { subtree: true, attributes: true, attributeFilter: ['style'] });
      }
    }

    boxes.forEach(function(box, idx) {
      var input = box.querySelector('input[type="file"]');
      if (!input || box.dataset.izUploadBound) return;
      box.dataset.izUploadBound = '1';

      var statusEl = box.querySelector('.iz-upload-feedback');
      var emptyMsg = 'Kliknij, aby wybra\u0107 plik';
      if (!statusEl) {
        statusEl = document.createElement('div');
        statusEl.className = 'iz-upload-feedback';
        statusEl.textContent = emptyMsg;
        box.appendChild(statusEl);
      }

      var runId = 0;

      function fmtSize(n) {
        return n >= 1048576 ? (n / 1048576).toFixed(2).replace('.', ',') + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';
      }

      function renderProgress(f, pct) {
        statusEl.innerHTML =
          '<div class="iz-upload-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + pct + '">' +
            '<span class="iz-upload-progress__bar" style="width:' + pct + '%"></span>' +
          '</div>' +
          '<div class="iz-upload-status-line iz-upload-status-line--busy"><span class="iz-upload-pct">' + pct + '%</span> Wczytywanie: <strong>' + escapeHtml(f.name) + '</strong></div>';
      }

      function renderDone(f) {
        statusEl.innerHTML =
          '<div class="iz-upload-progress is-done"><span class="iz-upload-progress__bar" style="width:100%"></span></div>' +
          '<div class="iz-upload-status-line"><span class="iz-upload-check" aria-hidden="true">\u2713</span> Gotowe: <strong>' + escapeHtml(f.name) + '</strong> (' + escapeHtml(fmtSize(f.size)) + ')</div>';
      }

      // Real progress: file is read in 1 MB chunks (FileReader progress), display eases towards the real value.
      function trackFile(f) {
        var myRun = ++runId;
        var CHUNK = 1048576;
        var offset = 0;
        var target = 0;
        var shown = 0;
        var finished = false;
        var started = Date.now();
        var MIN_MS = 700; // keeps the bar readable for tiny files

        function tick() {
          if (myRun !== runId) return;
          var timeFloor = Math.min(100, ((Date.now() - started) / MIN_MS) * 100);
          var cap = finished ? Math.min(100, timeFloor) : Math.min(target, 99);
          if (shown < cap) shown = Math.min(cap, shown + Math.max(1, (cap - shown) * 0.18));
          var pct = Math.min(100, Math.round(shown));
          renderProgress(f, pct);
          if (finished && pct >= 100) {
            renderDone(f);
            return;
          }
          window.requestAnimationFrame(tick);
        }

        function readNext() {
          if (myRun !== runId) return;
          if (offset >= f.size) {
            target = 100;
            finished = true;
            return;
          }
          var reader = new FileReader();
          reader.onprogress = function(ev) {
            if (ev.lengthComputable && f.size) {
              target = Math.round(((offset + ev.loaded) / f.size) * 100);
            }
          };
          reader.onload = function() {
            offset += CHUNK;
            target = Math.min(100, Math.round((Math.min(offset, f.size) / f.size) * 100));
            readNext();
          };
          reader.onerror = function() {
            finished = true;
            target = 100;
          };
          reader.readAsArrayBuffer(f.slice(offset, offset + CHUNK));
        }

        tick();
        if (f.size > 0 && typeof FileReader !== 'undefined') {
          readNext();
        } else {
          target = 100;
          finished = true;
        }
      }

      box._izResetUploadSlot = function() {
        runId++;
        izClearSingleUploadSlot(box, emptyMsg, true);
      };

      input.addEventListener('change', function() {
        var files = input.files;
        if (files && files.length > 0) {
          box.classList.add('izebra-has-file', 'iz-upload-active');
          trackFile(files[0]);
        } else {
          runId++;
          box.classList.remove('izebra-has-file', 'iz-upload-active');
          statusEl.textContent = emptyMsg;
        }
      });
    });

    // Globalne podpięcie czyszczenia dla standardowych formularzy produktowych (AJAX, fallback POST, bfcache/pageshow)
    if (!document.documentElement.dataset.izUploadResetBound) {
      document.documentElement.dataset.izUploadResetBound = '1';

      if (typeof jQuery !== 'undefined') {
        jQuery(document.body).on('added_to_cart', function(ev, fragments, cartHash, $button) {
          var targetForm = ($button && $button.length) ? $button.closest('form.cart')[0] : null;
          izResetOrderAttachments(targetForm || document, {
            markTokenConsumed: true,
            resetNotes: IZ_POST_ADD_RESET_CONFIG.resetNotes
          });
          try {
            window.sessionStorage.setItem('iz_cart_added_path_' + window.location.pathname, '1');
          } catch (e) {}
        });
      }

      document.addEventListener('submit', function(e) {
        var submittedForm = e.target && e.target.closest ? e.target.closest('form.cart') : null;
        if (!submittedForm || e.defaultPrevented) return;
        var tokInp = submittedForm.querySelector('#iz-design-token-input') || document.getElementById('iz-design-token-input');
        if (tokInp && tokInp.value) {
          izMarkDesignTokenConsumed(tokInp.value);
        }
        try {
          window.sessionStorage.setItem('iz_cart_pending_submit_' + window.location.pathname, '1');
        } catch (err) {}
      });

      window.addEventListener('pageshow', function(ev) {
        var pathKey = 'iz_cart_added_path_' + window.location.pathname;
        var pendingKey = 'iz_cart_pending_submit_' + window.location.pathname;
        var addedInSession = false;
        var pendingSubmit = false;
        try {
          addedInSession = window.sessionStorage.getItem(pathKey) === '1';
          pendingSubmit = window.sessionStorage.getItem(pendingKey) === '1';
          if (pendingSubmit) {
            window.sessionStorage.removeItem(pendingKey);
          }
          if (addedInSession) {
            window.sessionStorage.removeItem(pathKey);
          }
        } catch (e) {}

        var navEntries = (window.performance && typeof window.performance.getEntriesByType === 'function')
          ? window.performance.getEntriesByType('navigation')
          : [];
        var isBackForward = !!(ev.persisted || (navEntries && navEntries[0] && navEntries[0].type === 'back_forward'));
        var hasCartError = !!document.querySelector('.woocommerce-error, ul.woocommerce-error');

        var curTokenInp = document.getElementById('iz-design-token-input');
        var tokenAlreadyConsumed = !!(curTokenInp && curTokenInp.value && izIsDesignTokenConsumed(curTokenInp.value));

        var shouldResetUploads = isBackForward || addedInSession || (pendingSubmit && !hasCartError) || tokenAlreadyConsumed;
        if (!shouldResetUploads) return;

        var resetFull = addedInSession || (pendingSubmit && !hasCartError) || tokenAlreadyConsumed;
        izResetOrderAttachments(document, {
          clearGeneratorBox: resetFull,
          resetNotes: resetFull ? IZ_POST_ADD_RESET_CONFIG.resetNotes : false,
          resetTextFields: resetFull ? IZ_POST_ADD_RESET_CONFIG.resetTextFields : false,
          resetProjectChoices: resetFull ? IZ_POST_ADD_RESET_CONFIG.resetProjectChoices : false
        });
      });
    }
  }

  /* =========================================================================
     5b. Move Order Summary (Total + Add-to-Cart CTA) to Right Column Card
     ========================================================================= */
  function initOrderSidebarCard() {
    var form = document.querySelector('form.variations_form');
    var orderCard = document.getElementById('iz-vp-order-card');
    var ctaSlot = document.getElementById('iz-vp-order-cta-slot');
    if (!form || !orderCard || !ctaSlot) return;

    function placeOrderElements() {
      var ctaBtn = form.querySelector('.single_add_to_cart_button');
      if (ctaBtn) {
        if (form.id) {
          ctaBtn.setAttribute('form', form.id);
        }
        if (ctaBtn.parentNode !== ctaSlot) {
          ctaSlot.appendChild(ctaBtn);
        }
      }

      // Sync total fallback if matrix hasn't populated #iz-order-total-amount yet
      var orderTotalEl = document.getElementById('iz-order-total-amount');
      if (orderTotalEl && (orderTotalEl.textContent.trim() === '' || orderTotalEl.textContent.trim() === '—')) {
        var customAmt = form.querySelector('.iz-custom-total-amount');
        if (customAmt && customAmt.textContent.trim() !== '' && customAmt.textContent.trim() !== '0.00 zł') {
          orderTotalEl.textContent = customAmt.textContent.trim().replace(/(\d)\.(\d{2})/, '$1,$2');
        }
      }
    }

    placeOrderElements();
    window.addEventListener('load', placeOrderElements);
    setTimeout(placeOrderElements, 300);
  }

  /* =========================================================================
     6. Mobile Sticky Price & Add-to-Cart Bar (< 768px)
     ========================================================================= */
  function initMobileStickyBar() {
    var bar = document.getElementById('iz-mobile-sticky-bar');
    var modeEl = document.getElementById('iz-sticky-mode');
    var priceEl = document.getElementById('iz-sticky-price');
    var btnEl = document.getElementById('iz-mobile-sticky-add');
    var cartBtnEl = document.getElementById('iz-mobile-sticky-cart');
    var toastEl = document.getElementById('iz-mobile-sticky-toast');
    var toastMsgEl = document.getElementById('iz-mobile-sticky-toast-msg');
    var toastLinkEl = document.getElementById('iz-mobile-sticky-toast-link');
    var form = document.querySelector('form.variations_form, form.cart');
    if (!bar || !priceEl || !btnEl || !form) return;

    var toastTimer = null;
    var defaultBtnText = btnEl.textContent || 'Dodaj do koszyka';

    window.izSetMobileStickyLoading = function(isLoading) {
      btnEl.disabled = !!isLoading;
      btnEl.classList.toggle('is-loading', !!isLoading);
      btnEl.textContent = isLoading ? 'Dodawanie…' : defaultBtnText;
    };

    window.izShowMobileStickyToast = function(type, msg) {
      if (!toastEl || !toastMsgEl) return;
      clearTimeout(toastTimer);
      if (!msg) {
        toastEl.hidden = true;
        toastEl.classList.remove('is-success', 'is-error', 'is-visible');
        return;
      }
      var isErr = (type === 'error');
      toastEl.classList.remove('is-success', 'is-error');
      toastEl.classList.add(isErr ? 'is-error' : 'is-success', 'is-visible');
      toastMsgEl.textContent = msg;
      if (toastLinkEl) {
        toastLinkEl.hidden = isErr;
      }
      toastEl.hidden = false;
      if (cartBtnEl && !isErr) {
        cartBtnEl.classList.add('is-highlighted');
      }
      toastTimer = setTimeout(function() {
        toastEl.hidden = true;
        toastEl.classList.remove('is-visible');
        if (cartBtnEl) cartBtnEl.classList.remove('is-highlighted');
      }, isErr ? 6000 : 5000);
    };

    function readEpoOrFormTotal(fallbackText) {
      var orderAmt = document.getElementById('iz-order-total-amount');
      if (orderAmt && orderAmt.textContent.trim() !== '' && orderAmt.textContent.trim() !== '—') {
        return orderAmt.textContent.trim();
      }
      var customAmt = form.querySelector('.iz-custom-total-amount');
      if (customAmt && customAmt.textContent.trim() !== '') {
        return customAmt.textContent.trim();
      }
      var finalAmt = form.querySelector('.tm-final-totals .amount, .tm-final-totals bdi');
      if (finalAmt && finalAmt.textContent.trim() !== '') {
        return finalAmt.textContent.trim();
      }
      var cpwInp = form.querySelector('input[name="cpw"]');
      if (cpwInp) {
        var raw = cpwInp.value.trim().replace(',', '.');
        var num = parseFloat(raw);
        if (!isNaN(num) && num > 0) {
          return num.toFixed(2).replace('.', ',') + ' zł';
        }
        return 'Wpisz kwotę';
      }
      return fallbackText || '';
    }

    window.izSyncMobileStickyPrice = function(mode, basePriceHtml) {
      if (modeEl) {
        modeEl.textContent = (mode === 'express') ? 'EXPRESS 24h • Razem' : 'Standard • Razem';
      }
      var synced = readEpoOrFormTotal(basePriceHtml);
      if (synced) priceEl.textContent = synced;
    };

    // Observe TM EPO totals changes & CPW input typing
    var cpw = form.querySelector('input[name="cpw"]');
    if (cpw) {
      ['input', 'change'].forEach(function(ev) {
        cpw.addEventListener(ev, function() {
          priceEl.textContent = readEpoOrFormTotal('Wpisz kwotę');
        });
      });
    }

    document.addEventListener('change', function(e) {
      if (e.target && form.contains(e.target)) {
        setTimeout(function() {
          var live = readEpoOrFormTotal('');
          if (live) priceEl.textContent = live;
        }, 120);
      }
    });

    btnEl.addEventListener('click', function() {
      var cta = form.querySelector('.single_add_to_cart_button');
      if (typeof form.requestSubmit === 'function') {
        if (cta && !cta.disabled && !form.classList.contains('variations_form')) {
          form.requestSubmit(cta);
        } else {
          form.requestSubmit();
        }
      } else if (cta) {
        cta.click();
      } else {
        form.submit();
      }
    });

    // For non-AJAX simple products, if WooCommerce reloaded with "dodany do koszyka" notice, mirror it in the mobile toast
    var wcMsg = document.querySelector('.woocommerce-message');
    if (wcMsg && /koszyk/i.test(wcMsg.textContent || '') && !form.classList.contains('variations_form')) {
      window.izShowMobileStickyToast('success', '✓ Dodano do koszyka');
    }
  }

  /* =========================================================================
     7. Unified page hero for VC-built static pages & Kontakt trust card
     ========================================================================= */
  function initUnifiedHero() {
    var b = document.body;
    if (!b.classList.contains('page') || b.classList.contains('home') || b.classList.contains('front-page') ||
        b.classList.contains('woocommerce-cart') || b.classList.contains('woocommerce-checkout') || b.classList.contains('woocommerce-account')) return;
    if (document.querySelector('.iz-page-hero')) return;
    var scope = document.querySelector('#main, main, #primary, .entry-content');
    if (!scope) return;
    var h1 = scope.querySelector('h1');
    if (!h1 || h1.closest('.iz-page-hero')) return;

    var inCard = !!h1.closest('.iz-help-hero-grid');
    var sub = null;
    var next = h1.nextElementSibling;
    if (!inCard && next && next.tagName === 'P') {
      sub = next;
    }

    var hero = document.createElement('div');
    hero.className = 'iz-page-hero iz-page-hero--compact';
    var wrap = document.createElement('div');
    wrap.className = 'iz-container';
    var newH1 = document.createElement('h1');
    newH1.className = 'iz-page-hero__title';
    newH1.innerHTML = h1.innerHTML;
    wrap.appendChild(newH1);
    if (sub) {
      var sp = document.createElement('p');
      sp.className = 'iz-page-hero__sub';
      sp.innerHTML = sub.innerHTML;
      wrap.appendChild(sp);
      sub.parentNode.removeChild(sub);
    }
    hero.appendChild(wrap);
    h1.parentNode.removeChild(h1);

    var anchor = document.getElementById('main') || document.querySelector('main') || scope;
    if (anchor.parentNode) anchor.parentNode.insertBefore(hero, anchor);
  }

  function initTrustCard() {
    var emblem = cfg.emblemUrl || '';
    var cands = Array.prototype.slice.call(document.querySelectorAll('.iz-page-orly-note, .entry-content div, #main div'));
    var seen = [];
    cands.reverse().forEach(function(el) {
      if (!el.isConnected || el.dataset.izTrust || seen.indexOf(el) !== -1) return;
      var txt = (el.textContent || '').replace(/\s+/g, ' ').trim();
      if ((txt.indexOf('Ponad 15 lat do\u015bwiadczenia') !== 0 && txt.indexOf('Ponad 17 lat do\u015bwiadczenia') !== 0) || txt.indexOf('Laureat') === -1 || txt.length > 300) return;
      // Skip wrappers that contain another matching block (use the innermost).
      if (el.querySelector('.iz-trust-card')) return;
      var link = el.querySelector('a[href]');
      var href = link ? link.getAttribute('href') : '/zebra/';
      seen.push(el);
      el.dataset.izTrust = '1';
      el.className = (el.className ? el.className + ' ' : '') + 'iz-trust-card';
      el.removeAttribute('style');
      el.innerHTML =
        (emblem ? '<img class="iz-trust-card__emblem" src="' + escapeAttr(emblem) + '" alt="Laureat plebiscytu Or\u0142y Poligrafii" width="64" height="64" loading="lazy">' : '') +
        '<div class="iz-trust-card__body">' +
          '<h3 class="iz-trust-card__title">Ponad 17 lat do\u015bwiadczenia i zaufanie klient\u00f3w</h3>' +
          '<p class="iz-trust-card__text">Drukarnia iZebra.pl jest wielokrotnym Laureatem plebiscytu Or\u0142y Poligrafii (2018, 2019, 2021, 2022, 2023).</p>' +
        '</div>' +
        '<a class="iz-trust-card__btn" href="' + escapeAttr(href) + '">Zobacz profil laureata \u2192</a>';
    });
  }
  /* =========================================================================
     8. Product thumbnail: trim white margins & fill ~85% of the frame (equal size for every product)
     ========================================================================= */
  function initThumbNormalize() {
    var card = document.querySelector('.iz-vp-thumb-card');
    var img = card ? card.querySelector('img.iz-vp-thumb-img') : null;
    if (!card || !img) return;

    var frac = null;

    function place() {
      var fw = card.clientWidth;
      var fh = card.clientHeight;
      var nw = img.naturalWidth;
      var nh = img.naturalHeight;
      if (!fw || !fh || !nw || !nh) return;
      var b = frac || { x0: 0, y0: 0, x1: 1, y1: 1 };
      var bw = (b.x1 - b.x0) * nw;
      var bh = (b.y1 - b.y0) * nh;
      if (bw < 20 || bh < 20) { b = { x0: 0, y0: 0, x1: 1, y1: 1 }; bw = nw; bh = nh; }
      var s = Math.min(0.85 * fw / bw, 0.85 * fh / bh);
      var dw = nw * s;
      var dh = nh * s;
      img.style.width = dw + 'px';
      img.style.height = dh + 'px';
      img.style.left = (fw / 2 - ((b.x0 + b.x1) / 2) * dw) + 'px';
      img.style.top = (fh / 2 - ((b.y0 + b.y1) / 2) * dh) + 'px';
      card.classList.add('is-normalized');
    }

    function measure() {
      try {
        var c = document.createElement('canvas');
        var maxSide = 320;
        var k = Math.min(1, maxSide / Math.max(img.naturalWidth, img.naturalHeight));
        c.width = Math.max(1, Math.round(img.naturalWidth * k));
        c.height = Math.max(1, Math.round(img.naturalHeight * k));
        var ctx = c.getContext('2d');
        ctx.drawImage(img, 0, 0, c.width, c.height);
        var data = ctx.getImageData(0, 0, c.width, c.height).data;
        var x0 = c.width, y0 = c.height, x1 = 0, y1 = 0;
        for (var y = 0; y < c.height; y++) {
          for (var x = 0; x < c.width; x++) {
            var i = (y * c.width + x) * 4;
            var a = data[i + 3];
            var white = data[i] > 242 && data[i + 1] > 242 && data[i + 2] > 242;
            if (a > 20 && !white) {
              if (x < x0) x0 = x;
              if (x > x1) x1 = x;
              if (y < y0) y0 = y;
              if (y > y1) y1 = y;
            }
          }
        }
        if (x1 > x0 && y1 > y0) {
          frac = { x0: x0 / c.width, y0: y0 / c.height, x1: (x1 + 1) / c.width, y1: (y1 + 1) / c.height };
        }
      } catch (e) {
        frac = null; // tainted canvas etc.: fall back to plain fit
      }
      place();
    }

    function ready() { measure(); }
    if (img.complete && img.naturalWidth) ready();
    else img.addEventListener('load', ready);
    window.addEventListener('resize', place);
  }

  /* =========================================================================
     9. Shared lightbox + product realisation carousel
     ========================================================================= */
  function izLightbox(items, startIdx, onClose) {
    var lb = document.querySelector('.izp-lb.iz-lb-shared');
    if (!lb) {
      lb = document.createElement('div');
      lb.className = 'izp-lb iz-lb-shared';
      lb.setAttribute('role', 'dialog');
      lb.setAttribute('aria-modal', 'true');
      lb.hidden = true;
      lb.innerHTML =
        '<button type="button" class="izp-lb__close" aria-label="Zamknij">&times;</button>' +
        '<button type="button" class="izp-lb__nav izp-lb__nav--prev" aria-label="Poprzednie">&larr;</button>' +
        '<figure class="izp-lb__stage"><img class="izp-lb__img" alt=""><figcaption class="izp-lb__cap"></figcaption></figure>' +
        '<button type="button" class="izp-lb__nav izp-lb__nav--next" aria-label="Nast\u0119pne">&rarr;</button>';
      document.body.appendChild(lb);
    }
    var img = lb.querySelector('.izp-lb__img');
    var cap = lb.querySelector('.izp-lb__cap');
    var cur = 0;

    function show(i) {
      cur = (i + items.length) % items.length;
      img.src = items[cur].full;
      img.alt = items[cur].alt || '';
      cap.textContent = (cur + 1) + ' / ' + items.length;
    }
    function close() {
      lb.hidden = true;
      img.removeAttribute('src');
      document.documentElement.classList.remove('izp-lb-open');
      document.removeEventListener('keydown', onKey);
      if (typeof onClose === 'function') onClose();
    }
    function onKey(e) {
      if (e.key === 'Escape') close();
      else if (e.key === 'ArrowRight') show(cur + 1);
      else if (e.key === 'ArrowLeft') show(cur - 1);
    }

    // Fresh listeners each open (replace nodes to drop old handlers)
    ['.izp-lb__close', '.izp-lb__nav--prev', '.izp-lb__nav--next'].forEach(function(sel) {
      var old = lb.querySelector(sel);
      var neu = old.cloneNode(true);
      old.parentNode.replaceChild(neu, old);
    });
    lb.querySelector('.izp-lb__close').addEventListener('click', close);
    lb.querySelector('.izp-lb__nav--prev').addEventListener('click', function(e) { e.stopPropagation(); show(cur - 1); });
    lb.querySelector('.izp-lb__nav--next').addEventListener('click', function(e) { e.stopPropagation(); show(cur + 1); });
    lb.onclick = function(e) { if (e.target === lb || e.target.classList.contains('izp-lb__stage')) close(); };

    lb.hidden = false;
    document.documentElement.classList.add('izp-lb-open');
    document.addEventListener('keydown', onKey);
    show(startIdx || 0);
  }

  function initProductCarousel() {
    var cars = Array.prototype.slice.call(document.querySelectorAll('.iz-pcar'));
    if (!cars.length) return;

    function normImgKey(url) {
      var clean = String(url || '').split('?')[0].split('#')[0];
      var base = clean.substring(clean.lastIndexOf('/') + 1).toLowerCase();
      base = base.replace(/\.[a-z0-9]+$/, '');
      base = base.replace(/-\d+x\d+$/, '').replace(/-scaled$/, '');
      return base;
    }

    cars.forEach(function(car) {
      var track = car.querySelector('.iz-pcar__track');
      var prev = car.querySelector('.iz-pcar__btn--prev');
      var next = car.querySelector('.iz-pcar__btn--next');
      if (!track || !prev || !next) return;

      // On /projekty/, ensure exact placement BELOW intro text & ABOVE pricing, absorb collapsible-panel images, and run continuous infinite marquee
      if (car.classList.contains('iz-pcar--projects')) {
        var contentScope = document.querySelector('.iz-projects-page .entry-content');
        if (contentScope && !contentScope.contains(car)) {
          var placed = false;
          var nodes = Array.prototype.slice.call(contentScope.querySelectorAll('p, div, h2, h3'));
          for (var ni = 0; ni < nodes.length; ni++) {
            var nt = (nodes[ni].textContent || '').replace(/\s+/g, ' ').trim();
            if (nodes[ni].tagName === 'P' && nt.indexOf('Zobacz wybrane realizacje') !== -1) {
              nodes[ni].parentNode.insertBefore(car, nodes[ni].nextSibling);
              placed = true;
              break;
            }
          }
          if (!placed) {
            for (var hi = 0; hi < nodes.length; hi++) {
              var ht = (nodes[hi].textContent || '').replace(/\s+/g, ' ').trim();
              if (/^H[1-6]$/.test(nodes[hi].tagName) && ht.indexOf('Zam\u00f3w indywidualny projekt') !== -1) {
                nodes[hi].parentNode.insertBefore(car, nodes[hi]);
                break;
              }
            }
          }
        }

        var seenKeys = {};
        Array.prototype.slice.call(track.querySelectorAll('.iz-pcar__item')).forEach(function(a) {
          var k = a.getAttribute('data-file-key') || normImgKey(a.getAttribute('data-full') || a.getAttribute('href'));
          if (k) seenKeys[k] = true;
        });
        if (contentScope) {
          var blockRe = /logo|ikon|icon|favicon|banner|baner|makiet|placeholder|avatar|orly|hero|aqua|sprite|flag|partner|google|inpost|dpd|przelewy|blik|payment|badge|screenshot|zrzut|prod-aqua/i;
          var imgs = Array.prototype.slice.call(contentScope.querySelectorAll('img'));
          imgs.forEach(function(im) {
            if (im.closest('.iz-pcar, .metaslider, [id^="metaslider"], .ml-slider, .iz-trust-card')) return;
            var src = im.getAttribute('data-lazy-src') || im.getAttribute('data-src') || im.getAttribute('src') || '';
            if (!src || src.indexOf('data:') === 0) return;
            var link = im.closest('a[href]');
            var full = (link && /\.(jpe?g|png|webp)(\?.*)?$/i.test(link.getAttribute('href') || '')) ? link.getAttribute('href') : src;
            var key = normImgKey(full) || normImgKey(src);
            if (!key || seenKeys[key] || blockRe.test(key)) return;
            var wAttr = parseInt(im.getAttribute('width'), 10) || im.naturalWidth || 0;
            var hAttr = parseInt(im.getAttribute('height'), 10) || im.naturalHeight || 0;
            if ((wAttr > 0 && wAttr < 160) || (hAttr > 0 && hAttr < 120)) return;
            seenKeys[key] = true;
            var aEl = document.createElement('a');
            aEl.className = 'iz-pcar__item';
            aEl.href = full;
            aEl.setAttribute('data-full', full);
            aEl.setAttribute('data-alt', im.getAttribute('alt') || 'Realizacja druku w drukarni iZebra.pl');
            aEl.setAttribute('data-file-key', key);
            var imgEl = document.createElement('img');
            imgEl.src = src;
            imgEl.alt = im.getAttribute('alt') || 'Realizacja druku w drukarni iZebra.pl';
            imgEl.loading = 'lazy';
            imgEl.decoding = 'async';
            aEl.appendChild(imgEl);
            track.appendChild(aEl);
          });
        }

        var origLinks = Array.prototype.slice.call(track.querySelectorAll('.iz-pcar__item'));
        if (!origLinks.length) return;
        var origItems = origLinks.map(function(a) {
          return { full: a.getAttribute('data-full') || a.href, alt: a.getAttribute('data-alt') || '' };
        });

        // Build continuous 2x cloned rail for seamless infinite marquee
        var rail = document.createElement('div');
        rail.className = 'iz-pcar__rail';
        origLinks.forEach(function(a, idx) {
          a.setAttribute('data-idx', String(idx));
          rail.appendChild(a);
        });
        origLinks.forEach(function(a, idx) {
          var clone = a.cloneNode(true);
          clone.setAttribute('data-idx', String(idx));
          clone.setAttribute('aria-hidden', 'true');
          clone.setAttribute('tabindex', '-1');
          rail.appendChild(clone);
        });
        track.innerHTML = '';
        track.appendChild(rail);

        var SPEED = 54; // px per second
        var offset = 0;
        var nudgeRem = 0;
        var halfWidth = 0;
        var lastTs = 0;
        var hovered = false;
        var dragging = false;
        var touchPaused = false;
        var lbOpen = false;
        var touchResumeTimer = null;
        var dragStartX = 0;
        var dragStartOffset = 0;
        var didDrag = false;

        function measureHalf() {
          halfWidth = rail.scrollWidth / 2;
        }
        function wrapOffset() {
          if (halfWidth <= 0) return;
          while (offset >= halfWidth) offset -= halfWidth;
          while (offset < 0) offset += halfWidth;
        }
        function render() {
          rail.style.transform = 'translate3d(' + (-offset).toFixed(2) + 'px, 0, 0)';
        }
        function tick(ts) {
          if (!lastTs) lastTs = ts;
          var dt = Math.min(0.05, Math.max(0, (ts - lastTs) / 1000));
          lastTs = ts;
          if (halfWidth <= 0) measureHalf();
          if (halfWidth > 0 && !document.hidden) {
            if (Math.abs(nudgeRem) > 0.5) {
              var delta = nudgeRem * Math.min(1, dt * 9);
              offset += delta;
              nudgeRem -= delta;
            } else {
              nudgeRem = 0;
              if (!hovered && !dragging && !touchPaused && !lbOpen) {
                offset += SPEED * dt;
              }
            }
            wrapOffset();
            render();
          }
          window.requestAnimationFrame(tick);
        }

        prev.disabled = false;
        next.disabled = false;
        prev.addEventListener('click', function() {
          nudgeRem -= Math.max(260, Math.round(track.clientWidth * 0.45));
        });
        next.addEventListener('click', function() {
          nudgeRem += Math.max(260, Math.round(track.clientWidth * 0.45));
        });

        car.addEventListener('mouseenter', function() { hovered = true; });
        car.addEventListener('mouseleave', function() { hovered = false; dragging = false; track.classList.remove('is-dragging'); });

        // Touch swipe support on mobile
        track.addEventListener('touchstart', function(e) {
          if (!e.touches || e.touches.length !== 1) return;
          dragging = true;
          touchPaused = true;
          didDrag = false;
          nudgeRem = 0;
          clearTimeout(touchResumeTimer);
          dragStartX = e.touches[0].clientX;
          dragStartOffset = offset;
        }, { passive: true });

        track.addEventListener('touchmove', function(e) {
          if (!dragging || !e.touches || e.touches.length !== 1) return;
          var dx = e.touches[0].clientX - dragStartX;
          if (Math.abs(dx) > 6) didDrag = true;
          offset = dragStartOffset - dx;
          wrapOffset();
          render();
        }, { passive: true });

        track.addEventListener('touchend', function() {
          dragging = false;
          clearTimeout(touchResumeTimer);
          touchResumeTimer = setTimeout(function() { touchPaused = false; }, 1600);
        }, { passive: true });

        // Mouse drag support on desktop
        track.addEventListener('mousedown', function(e) {
          if (e.button !== 0) return;
          dragging = true;
          didDrag = false;
          nudgeRem = 0;
          dragStartX = e.clientX;
          dragStartOffset = offset;
          track.classList.add('is-dragging');
        });
        window.addEventListener('mousemove', function(e) {
          if (!dragging) return;
          var dx = e.clientX - dragStartX;
          if (Math.abs(dx) > 6) didDrag = true;
          offset = dragStartOffset - dx;
          wrapOffset();
          render();
        });
        window.addEventListener('mouseup', function() {
          if (!dragging) return;
          dragging = false;
          track.classList.remove('is-dragging');
        });

        rail.addEventListener('click', function(e) {
          var a = e.target.closest('.iz-pcar__item');
          if (!a) return;
          e.preventDefault();
          if (didDrag) {
            didDrag = false;
            return;
          }
          var idx = parseInt(a.getAttribute('data-idx'), 10) || 0;
          lbOpen = true;
          izLightbox(origItems, idx, function() {
            lbOpen = false;
          });
        });

        window.addEventListener('resize', measureHalf);
        window.addEventListener('load', measureHalf);
        measureHalf();
        window.requestAnimationFrame(tick);
        return;
      }

      var links = Array.prototype.slice.call(track.querySelectorAll('.iz-pcar__item'));
      if (!links.length) return;

      var AUTOPLAY_MS = 3500;
      var autoTimer = null;
      var resumeTimer = null;
      var isInView = false;
      var isHovered = false;
      var isLightboxOpen = false;
      var isTouchPaused = false;

      function step() { return Math.max(200, Math.round(track.clientWidth * 0.8)); }
      function tileStep() {
        if (links.length >= 2) {
          var dx = Math.round(links[1].getBoundingClientRect().left - links[0].getBoundingClientRect().left);
          if (dx > 0) return dx;
        }
        return Math.max(200, (links[0].offsetWidth || 220) + 14);
      }
      function refresh() {
        var max = track.scrollWidth - track.clientWidth - 2;
        prev.disabled = track.scrollLeft <= 2;
        next.disabled = track.scrollLeft >= max;
        car.classList.toggle('is-static', max <= 0);
      }
      function stopAuto() {
        if (autoTimer) {
          clearInterval(autoTimer);
          autoTimer = null;
        }
      }
      function startAuto() {
        stopAuto();
        if (!isInView || isHovered || isLightboxOpen || isTouchPaused || document.hidden) return;
        if (track.scrollWidth - track.clientWidth <= 2) return;
        autoTimer = setInterval(function() {
          if (!isInView || isHovered || isLightboxOpen || isTouchPaused || document.hidden) {
            stopAuto();
            return;
          }
          var max = track.scrollWidth - track.clientWidth - 2;
          if (max <= 0) return;
          if (track.scrollLeft >= max - 2) {
            track.scrollTo({ left: 0, behavior: 'smooth' });
          } else {
            track.scrollBy({ left: tileStep(), behavior: 'smooth' });
          }
        }, AUTOPLAY_MS);
      }

      prev.addEventListener('click', function() {
        stopAuto();
        track.scrollBy({ left: -step(), behavior: 'smooth' });
        if (!isHovered) startAuto();
      });
      next.addEventListener('click', function() {
        stopAuto();
        track.scrollBy({ left: step(), behavior: 'smooth' });
        if (!isHovered) startAuto();
      });
      car.addEventListener('mouseenter', function() {
        isHovered = true;
        stopAuto();
      });
      car.addEventListener('mouseleave', function() {
        isHovered = false;
        startAuto();
      });
      car.addEventListener('touchstart', function() {
        isTouchPaused = true;
        clearTimeout(resumeTimer);
        stopAuto();
      }, { passive: true });
      car.addEventListener('touchend', function() {
        clearTimeout(resumeTimer);
        resumeTimer = setTimeout(function() {
          isTouchPaused = false;
          startAuto();
        }, 5000);
      }, { passive: true });

      document.addEventListener('visibilitychange', function() {
        if (document.hidden) stopAuto();
        else startAuto();
      });

      track.addEventListener('scroll', function() { window.requestAnimationFrame(refresh); }, { passive: true });
      window.addEventListener('resize', function() {
        refresh();
        if (isInView) startAuto();
      });
      refresh();

      var items = links.map(function(a) { return { full: a.getAttribute('data-full'), alt: a.getAttribute('data-alt') }; });
      links.forEach(function(a, i) {
        a.addEventListener('click', function(e) {
          e.preventDefault();
          isLightboxOpen = true;
          stopAuto();
          izLightbox(items, i, function() {
            isLightboxOpen = false;
            startAuto();
          });
        });
      });

      if (typeof window.IntersectionObserver === 'function') {
        var io = new IntersectionObserver(function(entries) {
          entries.forEach(function(entry) {
            isInView = !!entry.isIntersecting;
            if (isInView) startAuto();
            else stopAuto();
          });
        }, { threshold: 0.15 });
        io.observe(car);
      } else {
        isInView = true;
        startAuto();
      }
    });
  }

  /* =========================================================================
     10. Front-end i18n Safety Net + Cart Quantity Stepper (- / +)
     ========================================================================= */
  function initFrontendTranslations() {
    document.querySelectorAll('.tm-cart-edit-options').forEach(function(link) {
      var txt = (link.textContent || '').trim();
      if (/^edit\s+(options|product)$/i.test(txt)) {
        link.textContent = 'Edytuj opcje';
      }
    });
    document.querySelectorAll('.woocommerce-error li, ul.woocommerce-error li').forEach(function(li) {
      var txt = (li.textContent || '').trim();
      var m = txt.match(/^"([^"]+)"\s+is a required field\.?$/i);
      if (m) {
        li.textContent = 'Pole „' + m[1] + '” jest wymagane.';
      }
    });
  }

  /* =========================================================================
     11. Built-in Break / Announcement Modal Pop-up (sessionStorage)
     ========================================================================= */
  function initBreakPopup() {
    var modal = document.getElementById('iz-break-popup');
    if (!modal) return;

    var storageKey = modal.getAttribute('data-storage-key') || 'iz_break_popup_dismissed';
    try {
      if (window.sessionStorage && window.sessionStorage.getItem(storageKey) === '1') {
        return;
      }
    } catch (e) {}

    function closePopup() {
      modal.classList.remove('is-open');
      modal.hidden = true;
      document.documentElement.classList.remove('iz-popup-open');
      document.removeEventListener('keydown', onKeyDown);
      try {
        if (window.sessionStorage) {
          window.sessionStorage.setItem(storageKey, '1');
        }
      } catch (e) {}
    }

    function onKeyDown(e) {
      if (e.key === 'Escape') {
        closePopup();
      }
    }

    var closeEls = modal.querySelectorAll('[data-iz-popup-close]');
    Array.prototype.slice.call(closeEls).forEach(function(el) {
      el.addEventListener('click', function(e) {
        e.preventDefault();
        closePopup();
      });
    });

    modal.addEventListener('click', function(e) {
      if (e.target === modal) {
        closePopup();
      }
    });

    modal.hidden = false;
    window.requestAnimationFrame(function() {
      modal.classList.add('is-open');
    });
    document.documentElement.classList.add('iz-popup-open');
    document.addEventListener('keydown', onKeyDown);
  }

  function escapeHtml(s) {
    return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  function escapeAttr(s) {
    return escapeHtml(s);
  }

  function initProductsMegaMenu() {
    var items = document.querySelectorAll('.iz-nav-item--products');
    if (!items.length) return;

    Array.prototype.slice.call(items).forEach(function(item) {
      var dd = item.querySelector('.iz-products-dd');
      if (!dd) return;
      var closeTimer = null;

      function openMenu() {
        clearTimeout(closeTimer);
        item.classList.add('is-mega-open');
      }

      function scheduleClose() {
        clearTimeout(closeTimer);
        closeTimer = setTimeout(function() {
          item.classList.remove('is-mega-open');
        }, 180);
      }

      function closeNow() {
        clearTimeout(closeTimer);
        item.classList.remove('is-mega-open');
      }

      item.addEventListener('mouseenter', openMenu);
      item.addEventListener('mouseleave', scheduleClose);
      dd.addEventListener('mouseenter', openMenu);
      dd.addEventListener('mouseleave', scheduleClose);

      item.addEventListener('focusin', openMenu);
      item.addEventListener('focusout', function(e) {
        if (!item.contains(e.relatedTarget)) {
          scheduleClose();
        }
      });

      document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeNow();
      });
      document.addEventListener('click', function(e) {
        if (!item.contains(e.target)) closeNow();
      });
    });
  }

  function initCategoryFilter() {
    var bars = document.querySelectorAll('.iz-cat-filter');
    if (!bars.length) return;

    bars.forEach(function(bar) {
      var scope = bar.parentElement || document;
      var grid = scope.querySelector('ul.products');
      if (!grid) return;

      var pills = bar.querySelectorAll('.iz-cat-filter__pill');
      var items = grid.querySelectorAll('li.product');

      pills.forEach(function(pill) {
        pill.addEventListener('click', function() {
          var filter = pill.getAttribute('data-filter') || 'all';

          pills.forEach(function(p) {
            var active = p === pill;
            p.classList.toggle('is-active', active);
            p.setAttribute('aria-selected', active ? 'true' : 'false');
          });

          items.forEach(function(item) {
            var cat = item.getAttribute('data-category') || '';
            var match = filter === 'all' || cat.split(/\s+/).indexOf(filter) !== -1;
            item.classList.toggle('is-filtered-out', !match);
          });
        });
      });
    });
  }

  function initLazyHoverImages() {
    function loadHover(tile) {
      if (!tile) return;
      var img = tile.querySelector('img.iz-pw-tile__img--hover[data-iz-hover-src]');
      if (!img) return;
      var src = img.getAttribute('data-iz-hover-src');
      var srcset = img.getAttribute('data-iz-hover-srcset');
      var sizes = img.getAttribute('data-iz-hover-sizes');
      if (sizes) img.setAttribute('sizes', sizes);
      if (srcset) img.setAttribute('srcset', srcset);
      if (src) img.setAttribute('src', src);
      img.removeAttribute('data-iz-hover-src');
      img.removeAttribute('data-iz-hover-srcset');
      img.removeAttribute('data-iz-hover-sizes');
    }
    document.addEventListener('pointerenter', function(e) {
      if (e.pointerType && e.pointerType === 'touch') return;
      var tile = e.target && e.target.closest ? e.target.closest('a.iz-pw-tile') : null;
      if (tile) loadHover(tile);
    }, true);
    document.addEventListener('focusin', function(e) {
      var tile = e.target && e.target.closest ? e.target.closest('a.iz-pw-tile') : null;
      if (tile) loadHover(tile);
    });
  }

  document.addEventListener('DOMContentLoaded', function() {
    initLiveSearch();
    initMobileDrawer();
    initProductsMegaMenu();
    initInfoTips();
    initProductMatrix();
    initUploadZones();
    initOrderSidebarCard();
    initMobileStickyBar();
    initUnifiedHero();
    initTrustCard();
    initProductCarousel();
    initCategoryFilter();
    initLazyHoverImages();
    initFrontendTranslations();
    initBreakPopup();
  });

  if (typeof jQuery !== 'undefined') {
    jQuery(document.body).on('updated_wc_div updated_cart_totals updated_checkout wc_fragments_refreshed', function() {
      initFrontendTranslations();
    });
  }
})(window.jQuery);
