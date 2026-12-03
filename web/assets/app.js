(() => {
    const horasInput = document.getElementById('horas-json-input');
    const chipsContainer = document.getElementById('horas-chips');
    const nuevaHoraInput = document.getElementById('nueva-hora-input');
    const btnAgregarHora = document.getElementById('btn-agregar-hora');
    const btnLimpiarHoras = document.getElementById('btn-limpiar-horas');
    const btnGenerar = document.getElementById('btn-generar');
    const genInicio = document.getElementById('gen-inicio');
    const genFin = document.getElementById('gen-fin');
    const genIntervalo = document.getElementById('gen-intervalo');
    const duracionInput = document.getElementById('duracionSegundos');
    const duracionHumano = document.getElementById('duracion-humano');
    const posponerInput = document.getElementById('posponerMinutos');
    const maxPosponerInput = document.getElementById('maxPosposiciones');
    const jsonPreview = document.getElementById('json-preview');

    let horas = [];
    try {
        const parsed = JSON.parse(horasInput.value || '[]');
        if (Array.isArray(parsed)) {
            horas = parsed;
        }
    } catch {
        horas = [];
    }

    function normalizarHoras() {
        const unicas = Array.from(new Set(horas.filter((h) => /^\d{2}:\d{2}$/.test(h))));
        unicas.sort();
        horas = unicas;
        horasInput.value = JSON.stringify(horas);
    }

    function renderHoras() {
        normalizarHoras();
        chipsContainer.innerHTML = '';

        if (horas.length === 0) {
            const vacio = document.createElement('span');
            vacio.className = 'muted';
            vacio.style.margin = '4px';
            vacio.textContent = 'No hay horas seleccionadas. Agrega una hora o usa el generador.';
            chipsContainer.appendChild(vacio);
            actualizarPreview();
            return;
        }

        horas.forEach((hora) => {
            const chip = document.createElement('span');
            chip.className = 'hour-chip';

            const texto = document.createElement('span');
            texto.textContent = hora;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('aria-label', `Quitar ${hora}`);
            btn.textContent = '×';
            btn.addEventListener('click', () => {
                horas = horas.filter((item) => item !== hora);
                renderHoras();
            });

            chip.appendChild(texto);
            chip.appendChild(btn);
            chipsContainer.appendChild(chip);
        });

        actualizarPreview();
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

    function actualizarDuracionTexto() {
        const seg = Number(duracionInput.value || 0);
        if (seg < 60) {
            duracionHumano.textContent = `Equivale a ${seg} segundos.`;
        } else {
            const min = Math.floor(seg / 60);
            const rest = seg % 60;
            duracionHumano.textContent = rest === 0
                ? `Equivale a ${min} minuto(s).`
                : `Equivale a ${min} min ${rest} s.`;
        }
    }

    function actualizarPreview() {
        const dias = Array.from(document.querySelectorAll('.day-checkbox:checked')).map((el) => el.value);
        const preview = {
            version: (window.__PAUSAS_VERSION__ || 1) + 1,
            horasPausa: horas,
            diasLaborables: dias,
            duracionSegundos: Number(duracionInput.value || 300),
            posponerMinutos: Number(posponerInput.value || 10),
            maxPosposiciones: Number(maxPosponerInput.value || 2),
        };
        jsonPreview.textContent = JSON.stringify(preview, null, 2);
        actualizarDuracionTexto();
    }

    btnAgregarHora.addEventListener('click', () => {
        const valor = (nuevaHoraInput.value || '').trim();
        if (/^\d{2}:\d{2}$/.test(valor)) {
            horas.push(valor);
            renderHoras();
        }
    });

    btnLimpiarHoras.addEventListener('click', () => {
        horas = [];
        renderHoras();
    });

    btnGenerar.addEventListener('click', () => {
        const inicio = genInicio.value;
        const fin = genFin.value;
        const intervalo = Number(genIntervalo.value || 0);
        if (!/^\d{2}:\d{2}$/.test(inicio) || !/^\d{2}:\d{2}$/.test(fin) || intervalo < 1) {
            return;
        }

        const startMin = aMinutos(inicio);
        const endMin = aMinutos(fin);
        if (endMin < startMin) {
            alert('La hora final debe ser igual o posterior a la hora inicial.');
            return;
        }

        const generadas = [];
        for (let t = startMin; t <= endMin; t += intervalo) {
            generadas.push(aHHMM(t));
            if (generadas.length >= 60) {
                break;
            }
        }
        horas = generadas;
        renderHoras();
    });

    document.querySelectorAll('[data-preset-duracion]').forEach((btn) => {
        btn.addEventListener('click', () => {
            duracionInput.value = btn.getAttribute('data-preset-duracion');
            posponerInput.value = btn.getAttribute('data-preset-posponer');
            maxPosponerInput.value = btn.getAttribute('data-preset-max');
            actualizarPreview();
        });
    });

    document.querySelectorAll('.day-checkbox').forEach((cb) => cb.addEventListener('change', actualizarPreview));
    [duracionInput, posponerInput, maxPosponerInput].forEach((el) => el.addEventListener('input', actualizarPreview));

    renderHoras();
})();
