(function (global) {
    'use strict';

    var cfg = {};

    function $(id) {
        return document.getElementById(id);
    }

    function sexoLabel(v) {
        var s = String(v || '').trim().toUpperCase();
        if (s === '2' || s === 'F' || s === 'FEMENINO') {
            return 'Femenino';
        }
        return 'Masculino';
    }

    function urlConsultaCedula(valor) {
        var url = cfg.apiCedula + '?cedula=' + encodeURIComponent(valor);
        if (cfg.clubContextId > 0) {
            url += '&club_context_id=' + encodeURIComponent(String(cfg.clubContextId));
        }
        return url;
    }

    function mostrarAviso(mensaje, esWarning) {
        var box = $('fvdConsultaAviso');
        var txt = $('fvdConsultaAvisoText');
        var msg = String(mensaje || '').trim();
        if (box) {
            box.hidden = msg === '';
            box.classList.toggle('afiliacion-aviso-asoc--warning', !!esWarning);
            box.classList.toggle('afiliacion-aviso-asoc--info', !esWarning);
        }
        if (txt) {
            txt.textContent = msg;
        }
    }

    function mostrarMsg(texto, ok) {
        var msg = $('fvdConsultaMsg');
        if (!msg) {
            return;
        }
        msg.classList.remove('d-none', 'alert-danger', 'alert-success', 'alert-info');
        msg.classList.add(ok ? 'alert-success' : 'alert-danger');
        msg.textContent = texto || '';
    }

    function limpiarDatos() {
        var datos = $('fvdConsultaDatos');
        var acc = $('fvdConsultaAcciones');
        if (datos) {
            datos.hidden = true;
        }
        if (acc) {
            acc.hidden = true;
        }
        var uid = $('fvdConsultaUserId');
        if (uid) {
            uid.value = '0';
        }
        ['fvdConsultaNombre', 'fvdConsultaNumfvd', 'fvdConsultaSexo', 'fvdConsultaEmail'].forEach(function (id) {
            var el = $(id);
            if (el) {
                el.textContent = '—';
            }
        });
        toggleAcciones(false, false);
        mostrarAviso('', false);
    }

    function toggleAcciones(visible, adminMode) {
        var acc = $('fvdConsultaAcciones');
        var btn = $('fvdConsultaBtnAccion');
        var btnAdmin = $('fvdConsultaBtnAdminAccion');
        var adminRow = $('fvdConsultaAdminTransfer');
        var destRow = document.querySelector('.fvd-consulta-cedula__field--dest');
        if (acc) {
            acc.hidden = !visible;
        }
        if (btn) {
            btn.hidden = !visible;
        }
        if (btnAdmin) {
            btnAdmin.hidden = !visible || !adminMode;
        }
        if (adminRow) {
            adminRow.hidden = !visible || !adminMode;
        }
        if (destRow) {
            destRow.hidden = !visible || !!adminMode;
        }
        var dest = $('fvdConsultaDestino');
        if (dest) {
            dest.disabled = !visible || !!adminMode;
        }
    }

    function aplicarUsuario(d) {
        if (!d || !d.ok || !d.exists || !d.user) {
            limpiarDatos();
            return;
        }

        var u = d.user;
        var datos = $('fvdConsultaDatos');
        if (datos) {
            datos.hidden = false;
        }
        var uid = $('fvdConsultaUserId');
        if (uid) {
            uid.value = String(u.id || 0);
        }
        var nom = $('fvdConsultaNombre');
        if (nom) {
            nom.textContent = u.nombre || '—';
        }
        var nf = $('fvdConsultaNumfvd');
        if (nf) {
            nf.textContent = u.numfvd && parseInt(u.numfvd, 10) > 0 ? String(u.numfvd) : 'Pendiente';
        }
        var sx = $('fvdConsultaSexo');
        if (sx) {
            sx.textContent = sexoLabel(u.sexo);
        }
        var em = $('fvdConsultaEmail');
        if (em) {
            em.textContent = u.email || '—';
        }

        if (d.message) {
            mostrarAviso(d.message, !!d.otra_asociacion && !cfg.esAdminGeneral);
        }

        if (d.otra_asociacion && !cfg.esAdminGeneral) {
            toggleAcciones(false, false);
            return;
        }

        if (d.otra_asociacion && cfg.esAdminGeneral) {
            toggleAcciones(true, true);
            var clubDest = $('fvdConsultaClubDestino');
            if (clubDest && cfg.clubDestinoDefault > 0 && cfg.modo === 'traspaso') {
                clubDest.value = String(cfg.clubDestinoDefault);
            }
            if (cfg.modo === 'traspaso') {
                var destSel = $('fvdConsultaDestino');
                if (destSel && cfg.clubDestinoDefault > 0) {
                    destSel.value = String(cfg.clubDestinoDefault);
                }
            }
            return;
        }

        toggleAcciones(true, false);
    }

    function consultarCedula(valor) {
        var v = String(valor || '').trim();
        if (v.length < 4) {
            limpiarDatos();
            return;
        }
        fetch(urlConsultaCedula(v), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || !d.ok) {
                    limpiarDatos();
                    if (d && d.message) {
                        mostrarAviso(d.message, true);
                    }
                    return;
                }
                aplicarUsuario(d);
            })
            .catch(function () {
                mostrarMsg('No se pudo consultar la cédula.', false);
            });
    }

    function enviarAccion(transferir) {
        var uid = parseInt(($('fvdConsultaUserId') || {}).value || '0', 10);
        if (uid < 1 || cfg.torneoId < 1) {
            mostrarMsg('Seleccione un atleta válido y verifique el torneo activo.', false);
            return;
        }

        var payload = {
            user_id: uid,
            torneo_id: cfg.torneoId,
            transferir_asociacion: !!transferir
        };
        if (cfg.clubContextId > 0) {
            payload.club_context_id = cfg.clubContextId;
        }

        if (cfg.modo === 'traspaso') {
            var destEl = $('fvdConsultaDestino');
            var adminVisible = $('fvdConsultaAdminTransfer') && !$('fvdConsultaAdminTransfer').hidden;
            if (transferir || adminVisible) {
                destEl = $('fvdConsultaClubDestino');
            }
            var dest = parseInt((destEl && destEl.value) || '0', 10);
            if (dest < 1) {
                mostrarMsg('Seleccione la asociación destino del traspaso.', false);
                return;
            }
            payload.club_destino_id = dest;
        } else if (transferir) {
            var clubDest = $('fvdConsultaClubDestino');
            var clubId = parseInt((clubDest && clubDest.value) || String(cfg.clubDestinoDefault || 0), 10);
            if (clubId < 1) {
                mostrarMsg('Seleccione la asociación destino.', false);
                return;
            }
            payload.club_destino_id = clubId;
        }

        var btn = transferir ? $('fvdConsultaBtnAdminAccion') : $('fvdConsultaBtnAccion');
        if (btn) {
            btn.disabled = true;
        }

        fetch(cfg.apiAccion, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': cfg.csrf
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        }).then(function (r) { return r.json(); }).then(function (d) {
            mostrarMsg(d.message || (d.ok ? 'Operación registrada.' : 'Error'), !!d.ok);
            if (d.ok) {
                setTimeout(function () { location.reload(); }, 1200);
            } else if (btn) {
                btn.disabled = false;
            }
        }).catch(function () {
            mostrarMsg('Error de conexión.', false);
            if (btn) {
                btn.disabled = false;
            }
        });
    }

    function bindCedulaInput() {
        var inp = $('fvdConsultaCedula');
        if (!inp) {
            return;
        }
        var timer;
        function programar() {
            clearTimeout(timer);
            var v = inp.value.trim();
            if (v.length < 4) {
                limpiarDatos();
                return;
            }
            timer = setTimeout(function () {
                consultarCedula(v);
            }, 350);
        }
        inp.addEventListener('blur', programar);
        inp.addEventListener('input', programar);
        inp.addEventListener('change', programar);
    }

    function bindAcciones() {
        var btn = $('fvdConsultaBtnAccion');
        var btnAdmin = $('fvdConsultaBtnAdminAccion');
        if (btn) {
            btn.addEventListener('click', function () {
                if (cfg.modo === 'traspaso' && !confirm('¿Registrar solicitud de traspaso a la asociación seleccionada?')) {
                    return;
                }
                enviarAccion(false);
            });
        }
        if (btnAdmin) {
            btnAdmin.addEventListener('click', function () {
                var msg = cfg.modo === 'traspaso'
                    ? '¿Transferir el atleta a la asociación seleccionada y registrar el traspaso?'
                    : '¿Transferir el atleta a la asociación seleccionada y solicitar carnet?';
                if (!confirm(msg)) {
                    return;
                }
                enviarAccion(true);
            });
        }
    }

    global.FvdConsultaCedulaMovimiento = {
        init: function (config) {
            cfg = config || {};
            bindCedulaInput();
            bindAcciones();
        }
    };
})(window);
