(() => {
    if (window.__cniDavisDictadoInicializado) return;
    window.__cniDavisDictadoInicializado = true;

    const obtenerReconocedor = () => window.SpeechRecognition || window.webkitSpeechRecognition;

    const detenerDictadoActivo = () => {
        const actual = window.__cniDavisReconocedorActivo;
        if (actual) {
            window.__cniDavisReconocedorActivo = null;
            try {
                actual.stop();
            } catch (_) {
                // El reconocedor puede haber terminado por sí mismo.
            }
        }
    };

    document.addEventListener('click', (evento) => {
        const boton = evento.target.closest('[data-davis-mic]');
        if (!boton) return;

        const formulario = boton.closest('.cni-ai-composer');
        const textarea = formulario?.querySelector('textarea[wire\\:model="pregunta"]');
        const estado = formulario?.querySelector('[data-davis-mic-status]');
        if (!textarea || !estado) return;

        const Reconocedor = obtenerReconocedor();
        if (!Reconocedor) {
            estado.textContent = 'Este navegador no ofrece dictado por voz. Puedes escribir tu pregunta.';
            return;
        }

        if (boton.getAttribute('aria-pressed') === 'true') {
            detenerDictadoActivo();
            return;
        }

        detenerDictadoActivo();

        let reconocedor;
        try {
            reconocedor = new Reconocedor();
            reconocedor.lang = 'es-PE';
            reconocedor.continuous = false;
            reconocedor.interimResults = true;
        } catch (_) {
            estado.textContent = 'No se pudo iniciar el dictado en este navegador.';
            return;
        }

        let transcripcionFinal = '';
        let errorReconocimiento = false;
        boton.setAttribute('aria-pressed', 'true');
        boton.querySelector('span').textContent = 'Detener';
        estado.textContent = 'Escuchando. Habla con claridad y detén el dictado al terminar.';
        window.__cniDavisReconocedorActivo = reconocedor;

        reconocedor.onresult = (resultado) => {
            const fragmentos = [];
            let parcial = '';
            for (let indice = 0; indice < resultado.results.length; indice += 1) {
                const elemento = resultado.results[indice];
                if (!elemento?.[0]?.transcript) continue;
                if (elemento.isFinal) fragmentos.push(elemento[0].transcript.trim());
                else parcial += elemento[0].transcript;
            }
            transcripcionFinal = fragmentos.filter(Boolean).join(' ').trim();
            if (parcial.trim()) estado.textContent = `Reconociendo: ${parcial.trim()}`;
        };

        reconocedor.onerror = (error) => {
            errorReconocimiento = true;
            const mensajesError = {
                'not-allowed': 'El micrófono está bloqueado. Permítelo en los ajustes del sitio y vuelve a intentar.',
                'service-not-allowed': 'El navegador no autorizó el servicio de reconocimiento de voz para este sitio.',
                'audio-capture': 'No se encontró un micrófono disponible. Revisa que esté conectado y habilitado en Windows.',
                network: 'El reconocimiento de voz del navegador perdió conexión. Revisa Internet y vuelve a intentar.',
                'no-speech': 'No se detectó voz. Revisa el micrófono y habla después de pulsar Dictar.',
                'language-not-supported': 'El navegador no admite el idioma de dictado configurado.',
                aborted: 'Se detuvo el dictado antes de reconocer la voz.',
            };
            estado.textContent = mensajesError[error.error]
                || 'El navegador no pudo completar el reconocimiento de voz. Revisa el permiso y el micrófono, o escribe tu pregunta.';
        };

        reconocedor.onend = () => {
            if (window.__cniDavisReconocedorActivo === reconocedor) {
                window.__cniDavisReconocedorActivo = null;
            }
            boton.setAttribute('aria-pressed', 'false');
            const etiqueta = boton.querySelector('span');
            if (etiqueta) etiqueta.textContent = 'Dictar';

            if (!textarea.isConnected || errorReconocimiento) return;
            if (!transcripcionFinal) {
                estado.textContent = 'No se detectó voz. Puedes volver a intentarlo o escribir tu pregunta.';
                return;
            }

            const separador = textarea.value.trim() ? ' ' : '';
            const disponible = Math.max(0, textarea.maxLength - textarea.value.length - separador.length);
            const texto = transcripcionFinal.slice(0, disponible);
            textarea.value = `${textarea.value}${separador}${texto}`;
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
            estado.textContent = texto.length < transcripcionFinal.length
                ? 'El dictado alcanzó el límite de 2000 caracteres. Revisa y edita el texto antes de enviarlo.'
                : 'Transcripción lista. Revísala y corrígela antes de enviarla a Davis.';
            textarea.focus();
        };

        try {
            reconocedor.start();
        } catch (_) {
            window.__cniDavisReconocedorActivo = null;
            boton.setAttribute('aria-pressed', 'false');
            boton.querySelector('span').textContent = 'Dictar';
            estado.textContent = 'No se pudo iniciar el micrófono. Revisa los permisos del navegador.';
        }
    });

    document.addEventListener('keydown', (evento) => {
        const formulario = evento.target.closest?.('.cni-ai-composer');
        const textarea = formulario?.querySelector('textarea[wire\\:model="pregunta"]');
        if (!textarea || evento.key !== 'Enter' || evento.shiftKey || evento.isComposing) return;

        evento.preventDefault();
        const enviar = formulario?.querySelector('[data-davis-submit]');
        if (!formulario || !enviar || enviar.disabled) return;
        formulario.requestSubmit(enviar);
    });

    document.addEventListener('livewire:navigating', detenerDictadoActivo);
})();
