/* Widget Oklyn : températures, pH / redox / sel avec l'état Oklyn, filtration, auxiliaires */
if (typeof window.oklynWidget !== 'object') {
  window.oklynWidget = (function () {
    var WATER = '#1E88E5'
    var IDLE = '#7F8C8D'
    var RED = '#E74C3C'
    var COLORS = { 'Normal': '#27AE60', 'Attention': '#E67E22', 'Danger': '#E74C3C' }
    var MODES = { auto: 'Automatique', on: 'Marche forcée', off: 'Arrêt forcé' }
    var AUX_ICONS = { lumiere: 'fa-lightbulb', chauffage: 'fa-thermometer-full', autre: 'fa-power-off' }
    var AUX_LABELS = { lumiere: 'Lumière', chauffage: 'Chauffage', autre: 'Auxiliaire' }
    var STYLE = [
      // Version mobile : le thème jQuery Mobile ne doit pas restyler les boutons
      '.okw button{text-transform:none;text-shadow:none;box-shadow:none;margin:0;min-height:0;font-family:inherit;letter-spacing:normal;box-sizing:border-box}',
      '.okw{width:100%;padding:4px 8px 8px;box-sizing:border-box;text-align:left}',
      '.okw-top{display:flex;align-items:center;gap:10px}',
      '.okw-icon{flex:none;width:46px;height:46px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.3em}',
      '.okw-info{flex:1;min-width:0}',
      '.okw-state{font-size:.95em}',
      '.okw-badge{display:inline-block;font-size:.72em;padding:1px 7px;border-radius:10px;margin-top:2px;background:rgba(128,128,128,.22)}',
      '.okw-temps{display:flex;align-items:baseline;justify-content:space-between;margin-top:10px}',
      '.okw-water{font-size:2.1em;font-weight:300;line-height:1}',
      '.okw-water small,.okw-air small{font-size:.5em;margin-left:2px}',
      '.okw-air{font-size:1em;text-align:right}',
      '.okw-caption{font-size:.7em;opacity:.75}',
      '.okw-measures{display:flex;gap:6px;margin-top:10px}',
      '.okw-measure{flex:1;min-width:0;text-align:center;padding:6px 2px;border-radius:8px;background:rgba(128,128,128,.13);border-bottom:3px solid rgba(128,128,128,.35)}',
      '.okw-value{font-size:1.2em}',
      '.okw-level{font-size:.7em;font-weight:600}',
      '.okw-label{font-size:.75em;opacity:.85;margin-top:10px;margin-bottom:3px}',
      '.okw button{border:0;border-radius:8px;cursor:pointer;color:inherit;background:rgba(128,128,128,.18);font-size:.85em}',
      '.okw button:hover{background:rgba(128,128,128,.32)}',
      '.okw button[disabled]{opacity:.45;cursor:default}',
      '.okw-modes{display:flex;gap:4px}',
      '.okw-modes button{flex:1;padding:6px 0}',
      '.okw .okw-on,.okw button.okw-on[disabled]{background:' + WATER + ';color:#fff;opacity:1}',
      '.okw-aux{display:flex;align-items:center;gap:8px;margin-top:8px}',
      '.okw-aux-icon{flex:none;width:30px;text-align:center;font-size:1.2em;opacity:.6}',
      '.okw-aux-name{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:.88em}',
      '.okw-aux button{flex:none;padding:5px 10px}',
      '.okw-msg{margin-top:6px;min-height:1.1em;font-size:.78em;overflow-wrap:anywhere}',
      '.okw-msg.okw-err{color:' + RED + '}',
      '.okw-alert{display:inline-block;margin-bottom:6px;font-size:.78em;padding:1px 7px;border-radius:10px;background:' + RED + ';color:#fff}',
      '.okw-off{opacity:.5}',
      '.okw-date{margin-top:2px;font-size:.7em;opacity:.6;text-align:right}'
    ].join('')
    var widgets = {}
    var index = {}

    function css() {
      if (document.getElementById('oklynWidgetStyle')) return
      var style = document.createElement('style')
      style.id = 'oklynWidgetStyle'
      style.textContent = STYLE
      document.head.appendChild(style)
    }

    function esc(value) {
      var node = document.createElement('span')
      node.textContent = value === null || value === undefined ? '' : String(value)
      return node.innerHTML
    }

    function num(w, key) {
      var cmd = w.data.info[key]
      var n = cmd ? parseFloat(cmd.value) : NaN
      return isNaN(n) ? null : n
    }

    function text(w, key) {
      var cmd = w.data.info[key]
      return cmd && cmd.value !== null && cmd.value !== undefined ? String(cmd.value) : ''
    }

    function fmt(value, decimals) {
      return value === null ? '--' : value.toFixed(decimals).replace('.', ',')
    }

    /* Valeur historisée cliquable ; une seule bulle (pas de bulle imbriquée) */
    function hist(w, key, html, label) {
      var cmd = w.data.info[key]
      if (!cmd || !cmd.history) return html
      return '<span class="history cursor' + (w.data.mobile ? ' cmd' : '') + '" data-type="info" data-cmd_id="' + cmd.id + '" title="' + esc(label ? label + ' · historique' : 'Historique') + '">' + html + '</span>'
    }

    function can(w, action) {
      return !!(w.data.actions && w.data.actions[action])
    }

    function measure(w, key, label, decimals, unit) {
      var state = text(w, key + 'state')
      var color = COLORS[state] || ''
      return '<div class="okw-measure"' + (color ? ' style="border-bottom-color:' + color + '"' : '') + '>'
        + '<div class="okw-caption">' + label + '</div>'
        + '<div class="okw-value">' + hist(w, key, fmt(num(w, key), decimals) + (unit ? ' <small>' + unit + '</small>' : ''), label) + '</div>'
        + '<div class="okw-level"' + (color ? ' style="color:' + color + '"' : '') + '>' + (state ? hist(w, key + 'state', esc(state), 'État ' + label) : '&nbsp;') + '</div></div>'
    }

    function render(w) {
      var offline = num(w, 'online') === 0
      var busy = !!w.pending || offline
      var running = text(w, 'pompestatus') === 'on'
      var mode = text(w, 'pompe')
      var html = ''
      if (offline) html += '<span class="okw-alert"><i class="fas fa-unlink"></i> API Oklyn injoignable, dernières valeurs connues</span>'
      html += '<div' + (offline ? ' class="okw-off"' : '') + '>'
      html += '<div class="okw-top"><div class="okw-icon" style="background:' + (running ? WATER : IDLE) + '"><i class="fas fa-swimming-pool"></i></div><div class="okw-info">'
        + '<div class="okw-state">' + hist(w, 'pompestatus', running ? 'Filtration en marche' : 'Filtration à l\'arrêt', 'Filtration') + '</div>'
      if (MODES[mode]) html += '<span class="okw-badge"' + (mode != 'auto' ? ' style="background:#E67E22;color:#fff"' : '') + '>' + MODES[mode] + '</span>'
      html += '</div></div>'
      // Températures
      html += '<div class="okw-temps"><div><div class="okw-caption">Eau</div><div class="okw-water">' + hist(w, 'water', fmt(num(w, 'water'), 1) + '<small>°C</small>', 'Eau') + '</div></div>'
        + '<div class="okw-air"><div class="okw-caption">Air</div>' + hist(w, 'air', fmt(num(w, 'air'), 1) + '<small>°C</small>', 'Air') + '</div></div>'
      // Mesures du pack, colorées selon l'état donné par Oklyn
      var m = w.data.measures || {}
      if (m.ph || m.orp || m.salt) {
        html += '<div class="okw-measures">'
        if (m.ph) html += measure(w, 'ph', 'pH', 2, '')
        if (m.orp) html += measure(w, 'orp', 'Redox', 0, 'mV')
        if (m.salt) html += measure(w, 'salt', 'Sel', 1, 'g/L')
        html += '</div>'
      }
      // Filtration
      if (can(w, 'pompeauto') || can(w, 'pompeon') || can(w, 'pompeoff')) {
        html += '<div class="okw-label">Filtration</div><div class="okw-modes">'
        ;[['pompeauto', 'auto', 'Auto'], ['pompeon', 'on', 'Marche'], ['pompeoff', 'off', 'Arrêt']].forEach(function (b) {
          if (!can(w, b[0])) return
          html += '<button data-role="none" type="button" data-okw="pump" data-action="' + b[0] + '"' + (mode === b[1] ? ' class="okw-on"' : '') + (busy || mode === b[1] ? ' disabled' : '') + '>' + b[2] + '</button>'
        })
        html += '</div>'
      }
      // Auxiliaires
      ;[['aux', 'aux', 'auxon', 'auxoff'], ['aux2', 'auxsecond', 'auxsecondon', 'auxsecondoff']].forEach(function (a) {
        var conf = w.data.aux && w.data.aux[a[0]]
        if (!conf) return
        var on = text(w, a[1]) === 'on'
        var name = conf.name || AUX_LABELS[conf.type] || 'Auxiliaire'
        html += '<div class="okw-aux"><span class="okw-aux-icon"' + (on ? ' style="opacity:1;color:' + (conf.type == 'chauffage' ? RED : '#F1C40F') + '"' : '') + '><i class="fas ' + (AUX_ICONS[conf.type] || 'fa-power-off') + '"></i></span>'
          + '<span class="okw-aux-name" title="' + esc(name) + '">' + esc(name) + ' : ' + (on ? 'allumé' : 'éteint') + '</span>'
        if (can(w, on ? a[3] : a[2])) html += '<button data-role="none" type="button" data-okw="aux" data-action="' + (on ? a[3] : a[2]) + '" data-name="' + esc(name) + '"' + (on ? ' class="okw-on"' : '') + (busy ? ' disabled' : '') + '>' + (on ? 'Éteindre' : 'Allumer') + '</button>'
        html += '</div>'
      })
      html += '<div class="okw-msg' + (w.error ? ' okw-err' : '') + '">' + esc(w.message) + '</div>'
      if (text(w, 'dateair') !== '') html += '<div class="okw-date">Mesure du ' + esc(text(w, 'dateair')) + '</div>'
      html += '</div>'
      w.root.innerHTML = html
    }

    function send(w, action, label) {
      w.pending = action
      w.message = 'Envoi…'
      w.error = false
      render(w)
      jeedom.cmd.execute({
        id: w.data.actions[action],
        notify: false,
        error: function (error) {
          w.pending = null
          w.message = error && error.message ? String(error.message) : 'Ordre en échec'
          w.error = true
          render(w)
        },
        success: function () {
          w.pending = null
          w.message = label + ' : fait'
          render(w)
        }
      })
    }

    function onClick(w, el) {
      if (w.pending) return
      var what = el.getAttribute('data-okw')
      var action = el.getAttribute('data-action')
      if (what == 'pump') {
        var labels = { pompeauto: 'Filtration automatique', pompeon: 'Filtration en marche forcée', pompeoff: 'Filtration à l\'arrêt' }
        return send(w, action, labels[action])
      }
      if (what == 'aux') return send(w, action, el.getAttribute('data-name') + (/on$/.test(action) ? ' allumé' : ' éteint'))
    }

    function onUpdate(_options) {
      (index[_options.cmd_id] || []).forEach(function (ref) {
        var w = widgets[ref[0]]
        if (!w || !document.body.contains(w.root)) {
          delete widgets[ref[0]]
          return
        }
        w.data.info[ref[1]].value = _options.value
        clearTimeout(w.timer)
        w.timer = setTimeout(function () { render(w) }, 50)
      })
    }

    function init(_id, _data) {
      css()
      var root = document.getElementById(_id)
      if (!root) return
      var w = { id: _id, root: root, data: _data, timer: null, pending: null, message: '', error: false }
      widgets[_id] = w
      root.addEventListener('click', function (event) {
        var el = event.target.closest('button[data-okw]')
        if (!el || el.disabled) return
        event.stopPropagation()
        onClick(w, el)
      })
      Object.keys(_data.info).forEach(function (key) {
        var cmdId = _data.info[key].id
        index[cmdId] = (index[cmdId] || []).filter(function (ref) { return widgets[ref[0]] })
        index[cmdId].push([_id, key])
        if (window.jeedom && jeedom.cmd && jeedom.cmd.addUpdateFunction) jeedom.cmd.addUpdateFunction(cmdId, onUpdate)
      })
      render(w)
    }

    return { init: init }
  })()
}
