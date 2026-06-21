(function (global) {
    'use strict';

    var cfg = {};
    var filaDispActiva = null;

    function $(id) {
        return document.getElementById(id);
    }

    function tbodyDisp() {
        return $('fvdMovListDisp');
    }

    function tbodyQueue() {
        return $('fvdMovListQueue');
    }

    function esTraspaso() {
        return cfg.modo === 'traspaso';
    }

    function nombreClubDestino(id) {
        var destId = parseInt(String(id || '0'), 10);
        if (destId < 1) {
            return '';
        }
        var clubs = cfg.otrosClubes || [];
        for (var i = 0; i < clubs.length; i++) {
            if (parseInt(String(clubs[i].id || '0'), 10) === destId) {
                return clubs[i].nombre || '';
            }
        }
        return '';
    }

    function updateCounts() {
        var disp = tbodyDisp();
        var queue = tbodyQueue();
        var cDisp = $('fvdMovCountDisp');
        var cQueue = $('fvdMovCountQueue');
        var nDisp = disp ? disp.querySelectorAll('.fvd-mov-row--disp').length : 0;
        var nQueue = queue ? queue.querySelectorAll('.fvd-mov-row--queue').length : 0;
        if (cDisp) {
            cDisp.textContent = String(nDisp);
        }
        if (cQueue) {
            cQueue.textContent = String(nQueue);
        }
        toggleEmptyRow(disp, nDisp, cfg.colSpanDisp || 3);
        toggleEmptyRow(queue, nQueue, cfg.colSpanQueue || 4);
    }

    function toggleEmptyRow(tbody, count, colSpan) {
        if (!tbody) {
            return;
        }
        var empty = tbody.querySelector('.fvd-mov-empty');
        if (count === 0) {
            if (!empty) {
                var tr = document.createElement('tr');
                tr.className = 'fvd-mov-empty';
                var td = document.createElement('td');
                td.colSpan = colSpan;
                td.className = 'text-muted';
                td.textContent = tbody.id === 'fvdMovListDisp'
                    ? 'Sin atletas disponibles.'
                    : 'Sin atletas en movimiento.';
                tr.appendChild(td);
                tbody.appendChild(tr);
            }
        } else if (empty) {
            empty.remove();
        }
    }

    function shouldIgnoreClick(ev) {
        return !!ev.target.closest('[data-no-toggle], select, button, a, input, label, option');
    }

    function ocultarSelectorFila(row) {
        if (!row) {
            return;
        }
        row.classList.remove('is-active');
        var ph = row.querySelector('.fvd-mov-dest-placeholder');
        var wrap = row.querySelector('.fvd-mov-dest-wrap');
        if (ph) {
            ph.hidden = false;
        }
        if (wrap) {
            wrap.hidden = true;
            var sel = wrap.querySelector('.fvd-mov-dest');
            if (sel) {
                sel.value = '';
            }
        }
    }

    function desactivarFilasDisp() {
        document.querySelectorAll('.fvd-mov-row--disp.is-active').forEach(ocultarSelectorFila);
        filaDispActiva = null;
    }

    function activarFilaDisp(row) {
        if (!row || !esTraspaso()) {
            return;
        }
        if (filaDispActiva === row) {
            return;
        }
        desactivarFilasDisp();
        filaDispActiva = row;
        row.classList.add('is-active');
        var ph = row.querySelector('.fvd-mov-dest-placeholder');
        var wrap = row.querySelector('.fvd-mov-dest-wrap');
        if (ph) {
            ph.hidden = true;
        }
        if (wrap) {
            wrap.hidden = false;
            var sel = wrap.querySelector('.fvd-mov-dest');
            if (sel) {
                bindSelectDestino(sel);
                sel.focus();
            }
        }
    }

    function crearCeldaDestSlot(uid, destId) {
        var td = document.createElement('td');
        td.className = 'fvd-mov-row__dest-slot';
        td.setAttribute('data-no-toggle', '1');

        var ph = document.createElement('span');
        ph.className = 'fvd-mov-dest-placeholder text-muted small';
        ph.textContent = 'Clic en fila';
        td.appendChild(ph);

        var wrap = document.createElement('div');
        wrap.className = 'fvd-mov-dest-wrap';
        wrap.hidden = true;

        var sel = document.createElement('select');
        sel.className = 'form-select form-select-sm fvd-mov-dest';
        sel.setAttribute('data-user-id', String(uid));
        sel.setAttribute('aria-label', 'Asociación destino');
        sel.setAttribute('data-no-toggle', '1');
        var opt0 = document.createElement('option');
        opt0.value = '';
        opt0.textContent = '— Elija asociación —';
        sel.appendChild(opt0);
        (cfg.otrosClubes || []).forEach(function (oc) {
            var opt = document.createElement('option');
            opt.value = String(oc.id || '');
            opt.textContent = oc.nombre || '';
            if (String(destId || '') === opt.value) {
                opt.selected = true;
            }
            sel.appendChild(opt);
        });
        wrap.appendChild(sel);
        td.appendChild(wrap);
        return td;
    }

    function leerDestinoDesdeFilaDisp(row) {
        var sel = row.querySelector('.fvd-mov-dest');
        return sel ? parseInt(sel.value || '0', 10) : 0;
    }

    function sortIdxDeFila(row) {
        return parseInt(row.getAttribute('data-sort-idx') || '9999', 10);
    }

    function insertarFilaOrdenada(tbody, nueva, sortIdx, selectorClase) {
        var rows = tbody.querySelectorAll(selectorClase);
        var inserted = false;
        for (var i = 0; i < rows.length; i++) {
            var idx = sortIdxDeFila(rows[i]);
            if (sortIdx < idx) {
                tbody.insertBefore(nueva, rows[i]);
                inserted = true;
                break;
            }
        }
        if (!inserted) {
            tbody.appendChild(nueva);
        }
    }

    function flashRestaurada(row) {
        row.classList.add('fvd-mov-row--restaurado');
        if (typeof row.scrollIntoView === 'function') {
            row.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        window.setTimeout(function () {
            row.classList.remove('fvd-mov-row--restaurado');
        }, 1800);
    }

    function revertirEnServidor(userId) {
        if (!cfg.apiRevertir || !cfg.csrf) {
            return;
        }
        fetch(cfg.apiRevertir, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': cfg.csrf
            },
            body: JSON.stringify({
                user_id: parseInt(String(userId || '0'), 10),
                torneo_id: cfg.torneoId,
                club_context_id: cfg.clubContextId,
                modo: cfg.modo
            })
        }).catch(function () {
            /* UI ya restaurada; fallo silencioso en segundo plano */
        });
    }

    function solicitarEnServidor(userId, destId) {
        if (!cfg.apiSolicitar || !cfg.csrf) {
            return Promise.reject(new Error('No se configuró la API de solicitud.'));
        }
        var payload = {
            user_id: parseInt(String(userId || '0'), 10),
            torneo_id: cfg.torneoId,
            club_context_id: cfg.clubContextId
        };
        if (esTraspaso()) {
            payload.club_destino_id = parseInt(String(destId || '0'), 10);
        }
        return fetch(cfg.apiSolicitar, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': cfg.csrf
            },
            body: JSON.stringify(payload)
        }).then(function (res) {
            return res.json().then(function (data) {
                if (!res.ok || !data || !data.ok) {
                    throw new Error((data && data.message) ? data.message : 'No se pudo registrar la solicitud.');
                }
                return data;
            });
        });
    }

    function marcarFilaPersistida(row, movimientoId) {
        if (!row) {
            return;
        }
        row.setAttribute('data-persistido', '1');
        if (movimientoId) {
            row.setAttribute('data-movimiento-id', String(movimientoId));
        }
    }

    function buildQueueRowFromDisp(row, destId) {
        var uid = row.getAttribute('data-user-id') || '0';
        var sortIdx = sortIdxDeFila(row);
        var cells = row.querySelectorAll('td');
        if (esTraspaso() && destId < 1) {
            destId = leerDestinoDesdeFilaDisp(row);
        }
        if (esTraspaso() && destId < 1) {
            return null;
        }

        var tr = document.createElement('tr');
        tr.className = 'fvd-mov-row fvd-mov-row--queue';
        tr.setAttribute('data-user-id', uid);
        tr.setAttribute('data-sort-idx', String(sortIdx));
        tr.setAttribute('data-persistido', '0');
        tr.setAttribute('tabindex', '0');
        tr.title = 'Use Quitar para devolver a disponibles';
        if (destId > 0) {
            tr.setAttribute('data-club-destino', String(destId));
        }

        tr.appendChild(cells[0].cloneNode(true));
        tr.appendChild(cells[1].cloneNode(true));
        tr.appendChild(cells[2].cloneNode(true));

        if (esTraspaso()) {
            var tdDest = document.createElement('td');
            tdDest.className = 'fvd-mov-row__dest-label';
            var nom = nombreClubDestino(destId);
            tdDest.textContent = nom || '—';
            tr.appendChild(tdDest);
        }

        var tdAct = document.createElement('td');
        tdAct.className = 'fvd-mov-row__actions';
        tdAct.setAttribute('data-no-toggle', '1');
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm fvd-mov-quitar';
        btn.setAttribute('data-user-id', uid);
        btn.textContent = 'Quitar';
        tdAct.appendChild(btn);
        tr.appendChild(tdAct);
        return tr;
    }

    function buildDispRowFromQueue(row) {
        var uid = row.getAttribute('data-user-id') || '0';
        var sortIdx = sortIdxDeFila(row);
        var cells = row.querySelectorAll('td');
        var destId = parseInt(row.getAttribute('data-club-destino') || '0', 10);

        var tr = document.createElement('tr');
        tr.className = 'fvd-mov-row fvd-mov-row--disp';
        tr.setAttribute('data-user-id', uid);
        tr.setAttribute('data-sort-idx', String(sortIdx));
        tr.setAttribute('data-persistido', '0');
        tr.setAttribute('tabindex', '0');
        tr.setAttribute('role', 'button');
        tr.title = esTraspaso()
            ? 'Clic para elegir asociación destino'
            : 'Clic para pasar a carnets';

        tr.appendChild(cells[0].cloneNode(true));
        tr.appendChild(cells[1].cloneNode(true));
        tr.appendChild(cells[2].cloneNode(true));

        if (esTraspaso()) {
            tr.appendChild(crearCeldaDestSlot(uid, destId > 0 ? destId : ''));
        }
        return tr;
    }

    function moverADisponibles(row) {
        var disp = tbodyDisp();
        if (!disp || !row) {
            return;
        }
        var sortIdx = sortIdxDeFila(row);
        var persistido = row.getAttribute('data-persistido') === '1';
        var uid = row.getAttribute('data-user-id') || '0';

        var nueva = buildDispRowFromQueue(row);
        row.remove();
        insertarFilaOrdenada(disp, nueva, sortIdx, '.fvd-mov-row--disp');
        bindRow(nueva);
        updateCounts();
        flashRestaurada(nueva);

        if (persistido) {
            revertirEnServidor(uid);
        }
    }

    function moverAMovimiento(row, destId) {
        var queue = tbodyQueue();
        if (!queue || !row) {
            return;
        }
        var uid = row.getAttribute('data-user-id') || '0';
        solicitarEnServidor(uid, destId || 0).then(function (data) {
            var nueva = buildQueueRowFromDisp(row, destId || 0);
            if (!nueva) {
                return;
            }
            marcarFilaPersistida(nueva, data.movimiento_id || '');
            if (filaDispActiva === row) {
                filaDispActiva = null;
            }
            row.remove();
            queue.appendChild(nueva);
            updateCounts();
        }).catch(function (err) {
            window.alert(err && err.message ? err.message : 'No se pudo registrar el movimiento.');
        });
    }

    function bindSelectDestino(sel) {
        if (!sel || sel.dataset.bound === '1') {
            return;
        }
        sel.dataset.bound = '1';
        sel.addEventListener('click', function (ev) {
            ev.stopPropagation();
        });
        sel.addEventListener('change', function (ev) {
            ev.stopPropagation();
            var dest = parseInt(sel.value || '0', 10);
            if (dest < 1) {
                return;
            }
            var row = sel.closest('tr.fvd-mov-row--disp');
            if (row) {
                moverAMovimiento(row, dest);
            }
        });
    }

    function bindRow(row) {
        if (!row || row.dataset.bound === '1') {
            return;
        }
        row.dataset.bound = '1';

        if (row.classList.contains('fvd-mov-row--disp')) {
            row.addEventListener('click', function (ev) {
                if (shouldIgnoreClick(ev)) {
                    return;
                }
                if (esTraspaso()) {
                    activarFilaDisp(row);
                } else {
                    moverAMovimiento(row, 0);
                }
            });
        }

        row.addEventListener('keydown', function (ev) {
            if (!row.classList.contains('fvd-mov-row--disp')) {
                return;
            }
            if (ev.key === 'Enter' || ev.key === ' ') {
                if (shouldIgnoreClick(ev)) {
                    return;
                }
                ev.preventDefault();
                row.click();
            }
        });

        if (row.classList.contains('fvd-mov-row--disp') && esTraspaso()) {
            var sel = row.querySelector('.fvd-mov-dest');
            if (sel) {
                bindSelectDestino(sel);
            }
        }
    }

    function bindQueueDelegation() {
        var queue = tbodyQueue();
        if (!queue || queue.dataset.quitarBound === '1') {
            return;
        }
        queue.dataset.quitarBound = '1';
        queue.addEventListener('click', function (ev) {
            var btn = ev.target.closest('.fvd-mov-quitar');
            if (!btn) {
                return;
            }
            ev.preventDefault();
            ev.stopPropagation();
            var row = btn.closest('tr.fvd-mov-row--queue');
            if (row) {
                moverADisponibles(row);
            }
        });
    }

    function bindAll() {
        document.querySelectorAll('.fvd-mov-row--disp').forEach(bindRow);
        bindQueueDelegation();
        updateCounts();
    }

    global.FvdMovimientoColumnas = {
        init: function (config) {
            cfg = config || {};
            bindAll();
        }
    };
})(window);
