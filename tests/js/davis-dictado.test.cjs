const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(
    path.join(__dirname, '..', '..', 'public', 'js', 'davis-dictado.js'),
    'utf8',
);

class CampoTexto {
    constructor(value = '') {
        this.value = value;
        this.maxLength = 2000;
        this.isConnected = true;
        this.inputEvents = 0;
        this.focused = false;
    }

    dispatchEvent(event) {
        assert.equal(event.type, 'input');
        this.inputEvents += 1;
        return true;
    }

    focus() {
        this.focused = true;
    }

    closest(selector) {
        return selector === '.cni-ai-composer' ? this.form : null;
    }
}

class Boton {
    constructor(form) {
        this.form = form;
        this.attributes = new Map([['aria-pressed', 'false']]);
        this.label = { textContent: 'Dictar' };
    }

    closest(selector) {
        return selector === '[data-davis-mic]' ? this : this.form;
    }

    getAttribute(name) {
        return this.attributes.get(name) ?? null;
    }

    setAttribute(name, value) {
        this.attributes.set(name, value);
    }

    querySelector() {
        return this.label;
    }
}

function crearEntorno(Recognition = null, initialText = '') {
    const listeners = new Map();
    let enviado = false;
    let reconocedorCreado = null;
    const textarea = new CampoTexto(initialText);
    const status = { textContent: '' };
    const submitter = { disabled: false };
    const form = {
        querySelector(selector) {
            if (selector.startsWith('textarea[')) return textarea;
            if (selector === '[data-davis-mic-status]') return status;
            if (selector === '[data-davis-submit]') return submitter;
            return null;
        },
        submit() {
            enviado = true;
        },
        requestSubmit(button) {
            assert.equal(button, submitter);
            enviado = true;
        },
    };
    textarea.form = form;
    const button = new Boton(form);
    class FakeRecognition extends (Recognition ?? class {}) {
        constructor() {
            super();
            reconocedorCreado = this;
        }

        start() {
            this.started = true;
        }

        stop() {
            this.onend?.();
        }
    }
    const window = Recognition ? { SpeechRecognition: FakeRecognition } : {};
    const document = {
        addEventListener(name, callback) {
            listeners.set(name, callback);
        },
    };
    class FakeEvent {
        constructor(type, options) {
            this.type = type;
            this.bubbles = options.bubbles;
        }
    }

    vm.runInNewContext(source, { window, document, Event: FakeEvent });

    return {
        clickMic() {
            listeners.get('click')({ target: button });
        },
        pressEnter(shiftKey = false, isComposing = false) {
            const event = {
                target: textarea,
                key: 'Enter',
                shiftKey,
                isComposing,
                prevented: false,
                preventDefault() { this.prevented = true; },
            };
            listeners.get('keydown')(event);
            return event;
        },
        finishWith(transcript, isFinal = true) {
            const result = [{ transcript }];
            result.isFinal = isFinal;
            reconocedorCreado.onresult({ results: [result] });
            reconocedorCreado.onend();
        },
        textarea,
        status,
        button,
        get recognition() { return reconocedorCreado; },
        get submitted() { return enviado; },
    };
}

test('el dictado añade la transcripción revisable y no envía el formulario', () => {
    const fake = crearEntorno(class {}, 'Tengo una pregunta:');
    fake.clickMic();
    assert.equal(fake.recognition.started, true);
    fake.finishWith('¿Cómo refuerzo la comprensión?');

    assert.equal(fake.textarea.value, 'Tengo una pregunta: ¿Cómo refuerzo la comprensión?');
    assert.equal(fake.textarea.inputEvents, 1);
    assert.equal(fake.textarea.focused, true);
    assert.match(fake.status.textContent, /Revísala y corrígela/);
    assert.equal(fake.submitted, false);
    assert.equal(fake.button.getAttribute('aria-pressed'), 'false');
});

test('el dictado respeta el máximo de 2000 caracteres', () => {
    const fake = crearEntorno(class {}, 'x'.repeat(1995));
    fake.clickMic();
    fake.finishWith('palabras reconocidas');

    assert.equal(fake.textarea.value.length, 2000);
    assert.match(fake.status.textContent, /límite de 2000 caracteres/);
    assert.equal(fake.submitted, false);
});

test('el navegador sin reconocimiento ofrece entrada escrita como alternativa', () => {
    const fake = crearEntorno();
    fake.clickMic();

    assert.match(fake.status.textContent, /no ofrece dictado por voz/);
    assert.equal(fake.textarea.value, '');
    assert.equal(fake.submitted, false);
});

test('el error de permiso del micrófono da instrucciones concretas', () => {
    const fake = crearEntorno(class {});
    fake.clickMic();
    fake.recognition.onerror({ error: 'not-allowed' });

    assert.match(fake.status.textContent, /El micrófono está bloqueado/);
    assert.equal(fake.submitted, false);
});

test('el error de red del reconocimiento se distingue del permiso', () => {
    const fake = crearEntorno(class {});
    fake.clickMic();
    fake.recognition.onerror({ error: 'network' });

    assert.match(fake.status.textContent, /perdió conexión/);
    assert.equal(fake.submitted, false);
});

test('Enter envía Davis y Shift+Enter conserva el salto de línea', () => {
    const fake = crearEntorno(class {});
    const enter = fake.pressEnter();
    assert.equal(enter.prevented, true);
    assert.equal(fake.submitted, true);

    const multiline = crearEntorno(class {});
    const shiftEnter = multiline.pressEnter(true);
    assert.equal(shiftEnter.prevented, false);
    assert.equal(multiline.submitted, false);
});

test('Enter durante composición de texto no envía el formulario', () => {
    const fake = crearEntorno(class {});
    const event = fake.pressEnter(false, true);
    assert.equal(event.prevented, false);
    assert.equal(fake.submitted, false);
});
