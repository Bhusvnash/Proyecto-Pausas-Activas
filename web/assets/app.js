(() => {
    const horasInput = document.getElementById('horas-json-input');
    const grid = document.getElementById('schedule-grid');
    const resultado = document.getElementById('resultado-vivo');
    const avisoPendiente = document.getElementById('aviso-pendiente');
    const nuevaHoraInput = document.getElementById('nueva-hora-input');
    const btnAgregarHora = document.getElementById('btn-agregar-hora');
    const btnLimpiarHoras = document.getElementById('btn-limpiar-horas');
    const btnDescartar = document.getElementById('btn-descartar');
    const duracionHidden = document.getElementById('duracionSegundos');
    const duracionMinutos = document.getElementById('duracion-minutos');
    const otraDuracion = document.getElementById('otra-duracion');
    const posponerInput = document.getElementById('posponerMinutos');
    const maxPosponerInput = document.getElementById('maxPosposiciones');
    const dialogo = document.getElementById('dialogo-quitar');
    const dialogoTexto = document.getElementById('dialogo-quitar-texto');
    const dialogoCancelar = document.getElementById('dialogo-cancelar');
    const dialogoConfirmar = document.getElementById('dialogo-confirmar');
    const plantillasLista = document.getElementById('plantillas-lista');
    const btnAgregarBloque = document.getElementById('btn-agregar-bloque');
    const dialogoBloque = document.getElementById('dialogo-bloque');
    const formBloque = document.getElementById('form-bloque');
    const bloqueTitulo = document.getElementById('dialogo-bloque-titulo');
    const bloqueError = document.getElementById('bloque-error');
    const bloqueNombre = document.getElementById('bloque-nombre');
    const bloqueHoras = document.getElementById('bloque-horas');
    const bloqueDuracion = document.getElementById('bloque-duracion');
    const bloquePosponer = document.getElementById('bloque-posponer');
    const bloqueMaxPosponer = document.getElementById('bloque-max-posponer');
    const bloqueEliminar = document.getElementById('bloque-eliminar');
    const bloqueCancelar = document.getElementById('bloque-cancelar');

    const STORAGE_BLOQUES_KEY = 'pausas_activas_bloques_v1';
    const DIAS_POR_DEFECTO = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
    const BLOQUES_POR_DEFECTO = [
        {
            id: 'oficina-2h',
            nombre: 'Oficina 8 a 16, cada 2 horas',
            horas: ['08:00', '10:00', '12:00', '14:00', '16:00'],
            dias: DIAS_POR_DEFECTO.slice(),
            duracion: 300,
            posponer: 10,
            maxPosponer: 2,
        },
        {
            id: 'oficina-1h',
            nombre: 'Cada hora, de 8 a 16',
            horas: ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00'],
            dias: DIAS_POR_DEFECTO.slice(),
            duracion: 300,
            posponer: 10,
            maxPosponer: 2,
        },
        {
            id: 'tres-momentos',
            nombre: 'Mañana, mediodía y tarde',
            horas: ['09:00', '12:00', '15:00'],
            dias: DIAS_POR_DEFECTO.slice(),
            duracion: 300,
            posponer: 10,
            maxPosponer: 2,
        },
    ];

    const HORA_INICIO = 7 * 60;
    const MEDIODIA = 12 * 60;
    const HORA_FIN = 18 * 60;
    const PASO = 30;
    const DIAS = {
        Monday: 'lunes',
        Tuesday: 'martes',
        Wednesday: 'miércoles',
        Thursday: 'jueves',
        Friday: 'viernes',
        Saturday: 'sábado',
        Sunday: 'domingo',
    };
    const PRESETS_DURACION = new Set(['15', '180', '300', '600']);

    const inicial = window.__PAUSAS_INICIAL__ || {
        horas: [],
        duracion: 300,
        posponer: 10,
        maxPosponer: 2,
        dias: [],
    };

    let horas = [];
    try {
        const parsed = JSON.parse(horasInput.value || '[]');
        if (Array.isArray(parsed)) {
            horas = parsed;
        }
    } catch {
        horas = [];
    }

    let formularioQuitar = null;
    let bloqueEditandoId = null;
    let bloques = cargarBloques();

    function cargarBloques() {
        try {
            const raw = window.localStorage.getItem(STORAGE_BLOQUES_KEY);
            if (!raw) {
                return BLOQUES_POR_DEFECTO.map((b) => ({ ...b, horas: b.horas.slice(), dias: b.dias.slice() }));
            }
            const parsed = JSON.parse(raw);
            if (!Array.isArray(parsed)) {
                return BLOQUES_POR_DEFECTO.map((b) => ({ ...b, horas: b.horas.slice(), dias: b.dias.slice() }));
            }
            return parsed.filter((b) => b && typeof b.nombre === 'string' && Array.isArray(b.horas));
        } catch {
            return BLOQUES_POR_DEFECTO.map((b) => ({ ...b, horas: b.horas.slice(), dias: b.dias.slice() }));
        }
    }

    function guardarBloquesEnMemoria() {
        try {
            window.localStorage.setItem(STORAGE_BLOQUES_KEY, JSON.stringify(bloques));
        } catch {
            // Si el navegador bloquea localStorage, los cambios siguen vivos en la sesión actual de la página.
        }
    }

    function parsearListaHoras(texto) {
        const partes = String(texto || '').split(/[\s,;]+/).map((s) => s.trim()).filter(Boolean);
        const limpias = [];
        for (const parte of partes) {
            const m = parte.match(/^([01]?\d|2[0-3]):([0-5]\d)$/);
            if (!m) {
                return { ok: false, error: `La hora "${parte}" no es válida. Usa formato HH:MM (ej. 08:30).` };
            }
            const norm = `${String(Number(m[1])).padStart(2, '0')}:${m[2]}`;
            if (!limpias.includes(norm)) {
                limpias.push(norm);
            }
        }
        limpias.sort();
        if (limpias.length === 0) {
            return { ok: false, error: 'Ingresa al menos una hora válida.' };
        }
        return { ok: true, horas: limpias };
    }

    function aplicarBloque(bloque) {
        horas = Array.isArray(bloque.horas) ? bloque.horas.slice() : [];
        const diasBloque = Array.isArray(bloque.dias) && bloque.dias.length > 0 ? bloque.dias : DIAS_POR_DEFECTO;
        document.querySelectorAll('.day-checkbox').forEach((cb) => {
            cb.checked = diasBloque.includes(cb.value);
        });
        aplicarDuracion(Number(bloque.duracion || 300));
        posponerInput.value = String(Number(bloque.posponer || 10));
        maxPosponerInput.value = String(Number(bloque.maxPosponer ?? 2));
        renderHorario();
    }

    function abrirDialogoBloque(bloque) {
        bloqueError.hidden = true;
        bloqueError.textContent = '';

        if (bloque) {
            bloqueEditandoId = bloque.id;
            bloqueTitulo.textContent = 'Editar bloque de horario';
            bloqueNombre.value = bloque.nombre;
            bloqueHoras.value = (bloque.horas || []).join(', ');
            bloqueDuracion.value = String(Number(bloque.duracion || 300));
            bloquePosponer.value = String(Number(bloque.posponer || 10));
            bloqueMaxPosponer.value = String(Number(bloque.maxPosponer ?? 2));
            const diasSet = new Set(Array.isArray(bloque.dias) ? bloque.dias : DIAS_POR_DEFECTO);
            document.querySelectorAll('.bloque-dia').forEach((cb) => {
                cb.checked = diasSet.has(cb.value);
            });
            bloqueEliminar.hidden = false;
        } else {
            bloqueEditandoId = null;
            bloqueTitulo.textContent = 'Nuevo bloque de horario';
            bloqueNombre.value = '';
            bloqueHoras.value = horas.join(', ');
            bloqueDuracion.value = String(duracionActual() || 300);
            bloquePosponer.value = String(Number(posponerInput.value || 10));
            bloqueMaxPosponer.value = String(Number(maxPosponerInput.value ?? 2));
            const diasActuales = new Set(
                Array.from(document.querySelectorAll('.day-checkbox:checked')).map((el) => el.value)
            );
            document.querySelectorAll('.bloque-dia').forEach((cb) => {
                cb.checked = diasActuales.size > 0 ? diasActuales.has(cb.value) : DIAS_POR_DEFECTO.includes(cb.value);
            });
            bloqueEliminar.hidden = true;
        }

        if (typeof dialogoBloque.showModal === 'function') {
            dialogoBloque.showModal();
        }
    }

    function renderBloques() {
        plantillasLista.innerHTML = '';
        if (bloques.length === 0) {
            const vacio = document.createElement('p');
            vacio.className = 'plantillas-vacio';
            vacio.textContent = 'No hay bloques guardados. Agrega uno para reutilizar las reglas de tu empresa.';
            plantillasLista.appendChild(vacio);
            return;
        }

        bloques.forEach((bloque) => {
            const item = document.createElement('div');
            item.className = 'bloque-chip';

            const btnAplicar = document.createElement('button');
            btnAplicar.type = 'button';
            btnAplicar.className = 'chip chip-aplicar';
            btnAplicar.textContent = bloque.nombre;
            btnAplicar.title = `Aplicar regla: ${(bloque.horas || []).join(', ')}`;
            btnAplicar.addEventListener('click', () => aplicarBloque(bloque));

            const btnEditar = document.createElement('button');
            btnEditar.type = 'button';
            btnEditar.className = 'chip-editar';
            btnEditar.textContent = 'Editar';
            btnEditar.setAttribute('aria-label', `Editar bloque ${bloque.nombre}`);
            btnEditar.addEventListener('click', () => abrirDialogoBloque(bloque));

            item.appendChild(btnAplicar);
            item.appendChild(btnEditar);
            plantillasLista.appendChild(item);
        });
    }

    function aMinutos(hhmm) {
        const [h, m] = hhmm.split(':').map(Number);
        return h * 60 + m;
    }

    function aHHMM(totalMinutos) {
        const h = Math.floor(totalMinutos / 60);
        const m = totalMinutos % 60;
        return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
    }

    function listaEnEspanol(items) {
        if (items.length === 0) {
            return '';
        }
        if (items.length === 1) {
            return items[0];
        }
        if (items.length === 2) {
            return `${items[0]} y ${items[1]}`;
        }
        return `${items.slice(0, -1).join(', ')} y ${items[items.length - 1]}`;
    }

    function textoDias(claves) {
        const orden = Object.keys(DIAS);
        const set = new Set(claves);
        const nombres = orden.filter((d) => set.has(d)).map((d) => DIAS[d]);
        const clave = orden.filter((d) => set.has(d)).join(',');
        if (clave === 'Monday,Tuesday,Wednesday,Thursday,Friday') {
            return 'de lunes a viernes';
        }
        if (nombres.length === 7) {
            return 'todos los días';
        }
        return listaEnEspanol(nombres);
    }

    function normalizarHoras() {
        const unicas = Array.from(new Set(horas.filter((h) => /^\d{2}:\d{2}$/.test(h))));
        unicas.sort();
        horas = unicas;
        horasInput.value = JSON.stringify(horas);
    }

    function duracionActual() {
        return Number(duracionHidden.value || 0);
    }

    function textoDuracion(seg) {
        if (seg < 60) {
            return `${seg} segundos`;
        }
        const min = Math.floor(seg / 60);
        const rest = seg % 60;
        if (rest === 0) {
            return min === 1 ? '1 minuto' : `${min} minutos`;
        }
        return `${min} min ${rest} s`;
    }

    function hayCambios() {
        const diasAhora = Array.from(document.querySelectorAll('.day-checkbox:checked')).map((el) => el.value);
        const diasIni = inicial.dias.slice().sort().join(',');
        const diasNow = diasAhora.slice().sort().join(',');
        return JSON.stringify(horas) !== JSON.stringify(inicial.horas)
            || duracionActual() !== Number(inicial.duracion)
            || Number(posponerInput.value) !== Number(inicial.posponer)
            || Number(maxPosponerInput.value) !== Number(inicial.maxPosponer)
            || diasIni !== diasNow;
    }

    function actualizarDuracionDesdeUi() {
        const elegido = document.querySelector('input[name="duracion_ui"]:checked');
        const valor = elegido ? elegido.value : '300';
        if (valor === 'otro') {
            otraDuracion.hidden = false;
            const min = Number(duracionMinutos.value || 5);
            duracionHidden.value = String(Math.max(5, Math.min(3600, min * 60)));
        } else {
            otraDuracion.hidden = true;
            duracionHidden.value = valor;
        }
    }

    function aplicarDuracion(segundos) {
        const texto = String(segundos);
        const radios = document.querySelectorAll('input[name="duracion_ui"]');
        if (PRESETS_DURACION.has(texto)) {
            radios.forEach((r) => {
                r.checked = r.value === texto;
            });
            otraDuracion.hidden = true;
            duracionHidden.value = texto;
        } else {
            radios.forEach((r) => {
                r.checked = r.value === 'otro';
            });
            otraDuracion.hidden = false;
            duracionMinutos.value = String(Math.max(1, Math.round(segundos / 60)));
            duracionHidden.value = String(segundos);
        }
    }

    function actualizarResultado() {
        const diasClaves = Array.from(document.querySelectorAll('.day-checkbox:checked')).map((el) => el.value);
        const dias = textoDias(diasClaves);
        const seg = duracionActual();
        const espera = Number(posponerInput.value || 0);
        const maxP = Number(maxPosponerInput.value || 0);

        let frase;
        if (horas.length === 0) {
            frase = 'Elige al menos una hora. Mientras no lo hagas, nadie verá pausas.';
        } else if (dias.length === 0) {
            frase = 'Marca al menos un día. Sin días, las pausas no salen en ninguna computadora.';
        } else {
            const cuando = listaEnEspanol(horas);
            frase = `Las personas verán una pausa de ${textoDuracion(seg)} a las ${cuando}, ${dias}.`;
            if (maxP === 0) {
                frase += ' No podrán posponerla.';
            } else {
                const veces = maxP === 1 ? '1 vez' : `${maxP} veces`;
                frase += ` Si posponen, esperan ${espera} minuto${espera === 1 ? '' : 's'}, hasta ${veces}.`;
            }
        }

        resultado.textContent = frase;

        const sucio = hayCambios();
        btnDescartar.disabled = !sucio;
        avisoPendiente.hidden = !sucio;
    }

    function crearSlot(hora, extra) {
        const on = horas.includes(hora);
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'slot' + (on ? ' is-on' : '') + (extra ? ' is-extra' : '');
        btn.textContent = extra ? `${hora} ×` : hora;
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        btn.setAttribute('aria-label', on ? `Quitar pausa a las ${hora}` : `Programar pausa a las ${hora}`);
        btn.addEventListener('click', () => {
            if (horas.includes(hora)) {
                horas = horas.filter((item) => item !== hora);
            } else {
                horas.push(hora);
            }
            renderHorario();
        });
        return btn;
    }

    function banda(titulo, desde, hasta) {
        const wrap = document.createElement('div');
        wrap.className = 'jornada';
        const label = document.createElement('p');
        label.className = 'jornada-label';
        label.textContent = titulo;
        const celdas = document.createElement('div');
        celdas.className = 'celdas';
        celdas.setAttribute('role', 'group');
        celdas.setAttribute('aria-label', titulo);
        for (let t = desde; t <= hasta; t += PASO) {
            celdas.appendChild(crearSlot(aHHMM(t), false));
        }
        wrap.appendChild(label);
        wrap.appendChild(celdas);
        return wrap;
    }

    function renderHorario() {
        normalizarHoras();
        grid.innerHTML = '';
        grid.appendChild(banda('Mañana', HORA_INICIO, MEDIODIA));
        grid.appendChild(banda('Tarde', MEDIODIA + PASO, HORA_FIN));

        const fuera = horas.filter((h) => {
            const min = aMinutos(h);
            return min < HORA_INICIO || min > HORA_FIN || min % PASO !== 0;
        });
        if (fuera.length > 0) {
            const wrap = document.createElement('div');
            wrap.className = 'jornada';
            const label = document.createElement('p');
            label.className = 'jornada-label';
            label.textContent = 'Horas añadidas a mano';
            const celdas = document.createElement('div');
            celdas.className = 'celdas';
            fuera.forEach((hora) => celdas.appendChild(crearSlot(hora, true)));
            wrap.appendChild(label);
            wrap.appendChild(celdas);
            grid.appendChild(wrap);
        }

        actualizarResultado();
    }

    function restaurar() {
        horas = inicial.horas.slice();
        posponerInput.value = String(inicial.posponer);
        maxPosponerInput.value = String(inicial.maxPosponer);
        aplicarDuracion(Number(inicial.duracion));
        document.querySelectorAll('.day-checkbox').forEach((cb) => {
            cb.checked = inicial.dias.includes(cb.value);
        });
        renderHorario();
    }

    btnAgregarHora.addEventListener('click', () => {
        const valor = (nuevaHoraInput.value || '').trim();
        if (/^\d{2}:\d{2}$/.test(valor)) {
            horas.push(valor);
            renderHorario();
        }
    });

    btnLimpiarHoras.addEventListener('click', () => {
        horas = [];
        renderHorario();
    });

    btnDescartar.addEventListener('click', restaurar);

    btnAgregarBloque.addEventListener('click', () => abrirDialogoBloque(null));

    bloqueCancelar.addEventListener('click', () => {
        dialogoBloque.close();
    });

    bloqueEliminar.addEventListener('click', () => {
        if (!bloqueEditandoId) {
            return;
        }
        bloques = bloques.filter((b) => b.id !== bloqueEditandoId);
        guardarBloquesEnMemoria();
        renderBloques();
        dialogoBloque.close();
    });

    formBloque.addEventListener('submit', (ev) => {
        ev.preventDefault();
        const nombre = (bloqueNombre.value || '').trim();
        if (!nombre) {
            bloqueError.textContent = 'Escribe un nombre para el bloque.';
            bloqueError.hidden = false;
            return;
        }

        const resHoras = parsearListaHoras(bloqueHoras.value);
        if (!resHoras.ok) {
            bloqueError.textContent = resHoras.error;
            bloqueError.hidden = false;
            return;
        }

        const diasSeleccionados = Array.from(document.querySelectorAll('.bloque-dia:checked')).map((cb) => cb.value);
        if (diasSeleccionados.length === 0) {
            bloqueError.textContent = 'Marca al menos un día laborable.';
            bloqueError.hidden = false;
            return;
        }

        const dur = Number(bloqueDuracion.value);
        const posp = Number(bloquePosponer.value);
        const maxP = Number(bloqueMaxPosponer.value);
        if (!Number.isInteger(dur) || dur < 5 || dur > 3600) {
            bloqueError.textContent = 'La duración debe estar entre 5 y 3600 segundos.';
            bloqueError.hidden = false;
            return;
        }
        if (!Number.isInteger(posp) || posp < 1 || posp > 60) {
            bloqueError.textContent = 'El aplazamiento debe estar entre 1 y 60 minutos.';
            bloqueError.hidden = false;
            return;
        }
        if (!Number.isInteger(maxP) || maxP < 0 || maxP > 10) {
            bloqueError.textContent = 'Las veces para posponer deben estar entre 0 y 10.';
            bloqueError.hidden = false;
            return;
        }

        const nuevoBloque = {
            id: bloqueEditandoId || `bloque-${Date.now()}`,
            nombre,
            horas: resHoras.horas,
            dias: diasSeleccionados,
            duracion: dur,
            posponer: posp,
            maxPosponer: maxP,
        };

        if (bloqueEditandoId) {
            bloques = bloques.map((b) => (b.id === bloqueEditandoId ? nuevoBloque : b));
        } else {
            bloques.push(nuevoBloque);
        }

        guardarBloquesEnMemoria();
        renderBloques();
        dialogoBloque.close();
    });

    document.querySelectorAll('input[name="duracion_ui"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            actualizarDuracionDesdeUi();
            actualizarResultado();
        });
    });

    duracionMinutos.addEventListener('input', () => {
        actualizarDuracionDesdeUi();
        actualizarResultado();
    });

    document.querySelectorAll('.day-checkbox').forEach((cb) => cb.addEventListener('change', actualizarResultado));
    [posponerInput, maxPosponerInput].forEach((el) => el.addEventListener('input', actualizarResultado));

    document.querySelectorAll('.form-quitar').forEach((form) => {
        form.addEventListener('submit', (ev) => {
            ev.preventDefault();
            formularioQuitar = form;
            const nombre = form.getAttribute('data-nombre') || 'esta computadora';
            dialogoTexto.textContent = `¿Quitar «${nombre}» de la lista? El programa puede volver a aparecer cuando alguien lo abra en ese equipo.`;
            if (typeof dialogo.showModal === 'function') {
                dialogo.showModal();
            } else {
                form.submit();
            }
        });
    });

    dialogoCancelar.addEventListener('click', () => {
        dialogo.close();
        formularioQuitar = null;
    });

    dialogoConfirmar.addEventListener('click', () => {
        if (formularioQuitar) {
            formularioQuitar.submit();
        }
    });

    renderBloques();
    renderHorario();
})();
