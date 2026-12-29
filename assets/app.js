(function () {
  'use strict';
  var fmt = function (cent) {
    return (cent / 100).toFixed(2).replace('.', ',') + ' €';
  };

  // ---------- Warenkorb auf der Buchen-Seite ----------
  var korb = document.getElementById('korb');
  if (korb) {
    var items = {};
    var buttons = document.querySelectorAll('.artikel');

    var render = function () {
      var stueck = 0, summe = 0;
      buttons.forEach(function (b) {
        var n = items[b.dataset.id] || 0;
        var badge = b.querySelector('.anzahl');
        var minus = b.querySelector('.minus');
        badge.textContent = n;
        badge.hidden = n === 0;
        minus.hidden = n === 0;
        b.classList.toggle('gewaehlt', n > 0);
      });
      // Summen aus dem Korb (ein Artikel kann zweimal auf der Seite stehen: „Häufig gebucht“ + Kategorie)
      Object.keys(items).forEach(function (id) {
        var b = document.querySelector('.artikel[data-id="' + id + '"]');
        stueck += items[id];
        summe += items[id] * parseInt(b.dataset.preis, 10);
      });
      document.getElementById('items').value = JSON.stringify(items);
      document.getElementById('korb-stueck').textContent = stueck;
      document.getElementById('korb-summe').textContent = fmt(summe);
      korb.hidden = stueck === 0;
      document.body.classList.toggle('korb-offen', stueck > 0);
    };

    buttons.forEach(function (b) {
      b.addEventListener('click', function (e) {
        var id = b.dataset.id;
        if (e.target.classList.contains('minus')) {
          items[id] = Math.max(0, (items[id] || 0) - 1);
          if (!items[id]) delete items[id];
        } else {
          items[id] = Math.min(50, (items[id] || 0) + 1);
        }
        if (navigator.vibrate) navigator.vibrate(15);
        render();
      });
    });

    document.getElementById('korb-leeren').addEventListener('click', function () {
      items = {};
      render();
    });

    korb.addEventListener('submit', function () {
      var btn = document.getElementById('korb-buchen');
      btn.disabled = true;
      btn.textContent = 'Wird gebucht …';
    });
    render();
  }

  // Mit „Zurück“ wiederhergestellte Seite ist veraltet (alter Korb, alte Vorgangsnummer) -> frisch laden
  window.addEventListener('pageshow', function (e) {
    if (e.persisted && document.querySelector('input[name=vorgang]')) location.reload();
  });

  // ---------- Such-Filter für Selects und Tabellen ----------
  document.querySelectorAll('input.filter').forEach(function (inp) {
    var target = document.getElementById(inp.dataset.target);
    if (!target) return;
    inp.addEventListener('input', function () {
      var q = inp.value.trim().toLowerCase();
      if (target.tagName === 'SELECT') {
        var first = null;
        Array.prototype.forEach.call(target.options, function (o) {
          if (!o.value) return;
          var show = !q || o.text.toLowerCase().indexOf(q) !== -1;
          o.hidden = !show;
          if (show && !first) first = o;
        });
        if (q && first) target.value = first.value;
      } else {
        target.querySelectorAll('tbody tr').forEach(function (tr) {
          tr.hidden = q && tr.textContent.toLowerCase().indexOf(q) === -1;
        });
      }
    });
  });

  // ---------- Kopieren-Knöpfe ----------
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var inp = document.getElementById(btn.dataset.copy);
      inp.select();
      try { document.execCommand('copy'); } catch (e) {}
      if (navigator.clipboard) navigator.clipboard.writeText(inp.value).catch(function () {});
      btn.textContent = 'Kopiert ✓';
    });
  });

  // ---------- Farbauswahl (Einstellungen) ----------
  var ff = document.getElementById('farben');
  if (ff) {
    var probe = document.getElementById('farbprobe'), warnung = document.getElementById('farbwarnung');
    var kontrast = function (a, b) {
      var hell = function (f) {
        return [1, 3, 5].reduce(function (s, p, i) {
          var w = parseInt(f.substr(p, 2), 16) / 255;
          return s + [0.2126, 0.7152, 0.0722][i] * (w <= 0.04045 ? w / 12.92 : Math.pow((w + 0.055) / 1.055, 2.4));
        }, 0) + 0.05;
      };
      var x = hell(a), y = hell(b);
      return Math.max(x, y) / Math.min(x, y);
    };
    var zeigen = function () {
      var f = {}, ok = true;
      ['haupt', 'zweit', 'grund'].forEach(function (k) {
        f[k] = ff.elements[k].value.trim().toLowerCase();
        if (/^#[0-9a-f]{6}$/.test(f[k])) ff.querySelector('[data-farbe=' + k + ']').value = f[k]; else ok = false;
      });
      if (!ok) return;
      var kopf = probe.querySelector('b'), knopf = probe.querySelector('em');
      kopf.style.background = knopf.style.background = f.haupt;
      kopf.style.color = knopf.style.color = f.zweit;
      probe.style.background = f.grund;
      var w = kontrast(f.haupt, f.zweit) < 4.5 ? 'Haupt- und Zweitfarbe sind sich zu ähnlich – so ist die Schrift schlecht lesbar.'
            : kontrast(f.grund, '#6e6580') < 4.5 ? 'Der Hintergrund ist zu dunkel. Bitte einen sehr hellen Ton wählen.' : '';
      warnung.textContent = w; warnung.hidden = !w;
      ff.querySelectorAll('.vorlage').forEach(function (b) {
        var v = JSON.parse(b.dataset.farben);
        b.classList.toggle('on', v.haupt === f.haupt && v.zweit === f.zweit && v.grund === f.grund);
      });
    };
    ff.querySelectorAll('.vorlage').forEach(function (b) {
      b.addEventListener('click', function () {
        var v = JSON.parse(b.dataset.farben);
        Object.keys(v).forEach(function (k) { ff.elements[k].value = v[k]; });
        zeigen();
      });
    });
    ff.querySelectorAll('[data-farbe]').forEach(function (p) {
      p.addEventListener('input', function () { ff.elements[p.dataset.farbe].value = p.value; zeigen(); });
    });
    ff.addEventListener('input', function (e) { if (e.target.name) zeigen(); });
    zeigen();
  }

  // Erfolgsmeldung nach ein paar Sekunden ausblenden (Fehler bleiben stehen)
  var flash = document.querySelector('.flash.ok');
  if (flash) setTimeout(function () { flash.classList.add('weg'); }, 9000);
})();
