/* ============================================================================
 * translateL-voice-controller.js — Controlador da Pilha Ativa
 * ============================================================================
 * Versão:    1.0 (companion da v0.2.2 — com hotfix B3 de pilha vazia)
 * Branch:    feature/translateL-v0.2.2
 * Spec:      docs/api.md §Controller, docs/acessibilidade.md §Voice Controller
 *
 * 🎯 FILOSOFIA:
 * Módulo OPCIONAL. Singleton de página que comanda a pilha de cards via voz,
 * substituindo os microfones individuais dos cards (voiceLock) enquanto ativo.
 * Só exibe o botão em body.modo-swipe-ativo. Auto-desliga em modal, fora do
 * swipe ou por inatividade (15s padrão). Respeita echo do TTS do TalkBack.
 * Quando a pilha esvazia, oferece recarga por voz e devolve o foco ao radar.
 *
 * 🐚 COMO USAR:
 *   var ctrl = new TranslateLVoiceController({
 *       container: document.querySelector('.container-feed'),
 *       preset: TranslateL.presets.feed(),
 *       inactivityMs: 15000
 *   });
 *   ctrl.attach();
 * ============================================================================ */

(function (global) {
    'use strict';

    if (!global.TranslateL) {
        console.warn('[voiceController] translateL-core.js não carregado. Ignorando.');
        return;
    }

    var STATE = { OFF: 'OFF', ON: 'ON' };

    var DEFAULTS = {
        container: null,
        preset: null,
        inactivityMs: 15000,
        echoWindowMs: 1000,
        lang: 'pt-BR',
        echoTokens: [
            'ativado', 'desativado', 'comandos de voz',
            'interruptor', 'interruptor, ativado', 'interruptor, desativado',
            'comandos de voz, interruptor, ativado', 'comandos de voz, interruptor, desativado'
        ],
        reloadAliases: ['recarregar', 'atualizar', 'mais', 'mais cards', 'novos cards', 'carregar mais', 'buscar mais'],
        reloadPollIntervalMs: 200,
        reloadPollMaxAttempts: 30,
        buttonSelector: null,
        buttonLabelOff: '🎙️ Navegação por Voz',
        buttonLabelOn: '⏹️ Parar Navegação',
        onArm: null,
        onDisarm: null
    };

    function deepMerge(target, source) {
        if (!source) return target;
        var out = {}; Object.keys(target || {}).forEach(function (k) { out[k] = target[k]; });
        Object.keys(source || {}).forEach(function (k) {
            var t = target ? target[k] : undefined, s = source[k];
            if (s && typeof s === 'object' && !Array.isArray(s) && t && typeof t === 'object' && !Array.isArray(t)) out[k] = deepMerge(t, s);
            else out[k] = s;
        });
        return out;
    }

    function HAS_SR() {
        return !!(global.SpeechRecognition || global.webkitSpeechRecognition);
    }

    function VoiceController(userOpts) {
        this.opts = deepMerge(DEFAULTS, userOpts || {});
        this.state = STATE.OFF;
        this.recognition = null;
        this.inactivityTimer = null;
        this.reloadCheckInterval = null;
        this.armTimestamp = 0;
        this.observer = null;
        this.button = null;
        this.emptyStackAnnounced = false;
        this._onBodyClassChange = this._onBodyClassChange.bind(this);
        this._onButtonClick = this._onButtonClick.bind(this);
        this._onSwipeCancelled = this._onSwipeCancelled.bind(this);
    }

    VoiceController.prototype.attach = function () {
        if (!this.opts.container) {
            console.warn('[voiceController] container obrigatório.');
            return false;
        }
        if (!HAS_SR()) {
            console.info('[voiceController] SpeechRecognition indisponível.');
            return false;
        }
        this._attachButton();
        this.opts.container.addEventListener('translate-l-swipe-cancelled', this._onSwipeCancelled);
        if (typeof MutationObserver === 'function') {
            this.observer = new MutationObserver(this._onBodyClassChange);
            this.observer.observe(document.body, { attributes: true, attributeFilter: ['class'] });
        }
        this._syncButtonVisibility();
        console.info('[voiceController] v1.0 anexado.');
        return true;
    };

    VoiceController.prototype.arm = function () {
        if (this.state === STATE.ON) return true;
        if (!HAS_SR()) return false;
        if (!this._isContextAllowed()) {
            TranslateL.announceGlobal('Navegação por Voz indisponível agora.');
            return false;
        }

        var Rec = global.SpeechRecognition || global.webkitSpeechRecognition;
        var self = this;
        try {
            this.recognition = new Rec();
        } catch (e) {
            console.error('[voiceController] falha ao criar SpeechRecognition:', e);
            return false;
        }

        this.recognition.lang = this.opts.lang;
        this.recognition.continuous = true;
        this.recognition.interimResults = true;
        this.recognition.maxAlternatives = 5;
        this.recognition.onresult = function (e) { self._onResult(e); };
        this.recognition.onerror = function (e) { self._onError(e); };
        this.recognition.onend = function () { self._onEnd(); };
        this.recognition.onstart = function () { self._onStart(); };

        TranslateL.voiceLock(true);
        this.state = STATE.ON;
        this.armTimestamp = Date.now();
        this.emptyStackAnnounced = false;
        this._resetInactivity();

        try {
            this.recognition.start();
        } catch (e) {
            console.error('[voiceController] start falhou:', e);
            TranslateL.voiceLock(false);
            this.state = STATE.OFF;
            this.recognition = null;
            return false;
        }

        this._updateButtonUI();
        TranslateL.announceGlobal('Navegação por Voz ativada.');
        if (typeof this.opts.onArm === 'function') {
            try { this.opts.onArm(); } catch (e) { console.warn(e); }
        }
        return true;
    };

    VoiceController.prototype.disarm = function (reason) {
        if (this.state !== STATE.ON) return;
        this.state = STATE.OFF;
        this._clearTimers();
        if (this.recognition) {
            try { this.recognition.stop(); } catch (e) {}
            this.recognition = null;
        }
        this.emptyStackAnnounced = false;
        TranslateL.voiceLock(false);
        this._updateButtonUI();
        TranslateL.announceGlobal('Navegação por Voz desativada.');
        if (typeof this.opts.onDisarm === 'function') {
            try { this.opts.onDisarm(reason); } catch (e) { console.warn(e); }
        }
    };

    VoiceController.prototype.isActive = function () {
        return this.state === STATE.ON;
    };

    VoiceController.prototype.destroy = function () {
        this.disarm('destroy');
        if (this.observer) {
            this.observer.disconnect();
            this.observer = null;
        }
        if (this.opts.container && this._onSwipeCancelled) {
            try { this.opts.container.removeEventListener('translate-l-swipe-cancelled', this._onSwipeCancelled); } catch (e) {}
        }
        if (this.button) {
            this.button.removeEventListener('click', this._onButtonClick);
            if (this.button.parentNode) this.button.parentNode.removeChild(this.button);
            this.button = null;
        }
    };

    VoiceController.prototype._attachButton = function () {
        if (this.opts.buttonSelector) {
            this.button = document.querySelector(this.opts.buttonSelector);
            if (this.button) this.button.addEventListener('click', this._onButtonClick);
            return;
        }
        var existing = document.querySelector('.translate-l-voice-controller-btn');
        if (existing) {
            this.button = existing;
            this.button.addEventListener('click', this._onButtonClick);
            return;
        }
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'translate-l-voice-controller-btn';
        btn.setAttribute('aria-pressed', 'false');
        btn.setAttribute('aria-label', this.opts.buttonLabelOff);
        btn.textContent = this.opts.buttonLabelOff;
        btn.style.cssText = [
            'position:fixed', 'bottom:24px', 'right:18px', 'z-index:9999',
            'display:none', 'align-items:center', 'gap:6px',
            'padding:10px 16px', 'border-radius:24px',
            'border:1px solid #ffd900', 'background:rgba(24, 24, 36, 0.96)',
            'color:#fff', 'font-family:inherit', 'font-size:0.92rem',
            'font-size:clamp(0.88rem, 2cqi, 1.2rem)',
            'font-weight:600', 'cursor:pointer',
            'box-shadow:0 4px 16px rgba(0,0,0,0.5)'
        ].join(';');
        btn.addEventListener('click', this._onButtonClick);
        document.body.appendChild(btn);
        this.button = btn;
    };

    VoiceController.prototype._onButtonClick = function () {
        if (this.state === STATE.ON) this.disarm('usuário');
        else this.arm();
    };

    VoiceController.prototype._updateButtonUI = function () {
        if (!this.button) return;
        var on = this.state === STATE.ON;
        this.button.setAttribute('aria-pressed', on ? 'true' : 'false');
        this.button.setAttribute('aria-label', on ? this.opts.buttonLabelOn : this.opts.buttonLabelOff);
        this.button.textContent = on ? this.opts.buttonLabelOn : this.opts.buttonLabelOff;
    };

    VoiceController.prototype._syncButtonVisibility = function () {
        if (!this.button) return;
        var visible = document.body.classList.contains('modo-swipe-ativo');
        this.button.style.display = visible ? 'inline-flex' : 'none';
        if (!visible && this.state === STATE.ON) this.disarm('modo-swipe desativado');
    };

    VoiceController.prototype._onBodyClassChange = function () {
        this._syncButtonVisibility();
    };

    VoiceController.prototype._onSwipeCancelled = function () {
        this.emptyStackAnnounced = false;
        TranslateL.announceGlobal('Ação cancelada.');
    };

    VoiceController.prototype._isContextAllowed = function () {
        if (!document.body.classList.contains('modo-swipe-ativo')) return false;
        if (document.body.classList.contains('modal-aberto')) return false;
        if (global._modalAberto) return false;
        var dlg = document.getElementById('dialog-confirmacao');
        if (dlg && dlg.open) return false;
        return true;
    };

    VoiceController.prototype._resetInactivity = function () {
        var self = this;
        if (this.inactivityTimer) clearTimeout(this.inactivityTimer);
        this.inactivityTimer = setTimeout(function () {
            if (self.state === STATE.ON) {
                self.disarm('inatividade');
                TranslateL.announceGlobal('Navegação por Voz desativada por inatividade.');
            }
        }, this.opts.inactivityMs);
    };

    VoiceController.prototype._clearTimers = function () {
        if (this.inactivityTimer) { clearTimeout(this.inactivityTimer); this.inactivityTimer = null; }
        if (this.reloadCheckInterval) { clearInterval(this.reloadCheckInterval); this.reloadCheckInterval = null; }
    };

    VoiceController.prototype._onStart = function () {
        this._resetInactivity();
    };

    VoiceController.prototype._onResult = function (event) {
        if (this.state !== STATE.ON) return;
        if (!this._isContextAllowed()) return;
        this._resetInactivity();

        var commands = this._getCommands();
        var parseFn = TranslateL.parseVoiceCommand;

        for (var r = event.resultIndex; r < event.results.length; r++) {
            var result = event.results[r];
            if (!result || !result.isFinal) continue;

            for (var i = 0; i < result.length; i++) {
                var alt = result[i];
                if (!alt || !alt.transcript) continue;
                var transcript = String(alt.transcript).trim();
                var norm = this._normalize(transcript);

                if (Date.now() - this.armTimestamp < this.opts.echoWindowMs && this._isEcho(norm)) {
                    console.info('[voiceController] eco ignorado:', transcript);
                    continue;
                }

                // v0.2.2 hotfix (B3): se a pilha está vazia, qualquer comando que não seja
                // reload cai em "empty stack mode"; reload dispara na primeira tentativa.
                if (this._countManagedCards() === 0) {
                    if (this._isReloadAlias(norm)) {
                        if (!this.emptyStackAnnounced) {
                            this.emptyStackAnnounced = true;
                            TranslateL.announceGlobal('Pilha de cards encerrada. Buscando novos cards...');
                        }
                        this._handleReloadCommand();
                    } else {
                        if (!this.emptyStackAnnounced) this._enterEmptyStackMode();
                    }
                    return;
                }

                var action = parseFn.call(null, transcript, commands);
                if (action) {
                    this._dispatch(action, transcript);
                    return;
                }
            }
        }
    };

    VoiceController.prototype._dispatch = function (action, transcript) {
        var container = this.opts.container;
        if (!container) return;

        var topCard = null;
        for (var i = 0; i < container.children.length; i++) {
            var el = container.children[i];
            if (TranslateL.getState(el) !== null) {
                topCard = el;
                break;
            }
        }

        if (!topCard) {
            this._enterEmptyStackMode();
            return;
        }

        this.emptyStackAnnounced = false;

        var state = TranslateL.getState(topCard);
        if (state !== 'IDLE') {
            TranslateL.announceGlobal(state === 'PENDING' ? 'Aguardando confirmação.' : 'Aguardando o card anterior.');
            return;
        }

        TranslateL.announceGlobal('Comando: ' + transcript);
        TranslateL.emit(topCard, action, { via: 'voice', transcript: transcript });
    };

    VoiceController.prototype._enterEmptyStackMode = function () {
        var reloadBtn = this._findReloadButton();
        if (reloadBtn && typeof reloadBtn.focus === 'function') {
            try { reloadBtn.focus(); } catch (e) {}
        }

        if (this.emptyStackAnnounced) {
            TranslateL.announceGlobal('Diga "recarregar" para buscar novos cards.');
            return;
        }

        this.emptyStackAnnounced = true;
        TranslateL.announceGlobal('Pilha de cards encerrada. Diga "recarregar", "atualizar" ou "mais" para buscar novos cards.');
    };

    VoiceController.prototype._findReloadButton = function () {
        var container = this.opts.container;
        if (container) {
            var radarBtn = container.querySelector('.fim-dos-cards-vibe button, .bt-radar button');
            if (radarBtn) return radarBtn;
        }
        var feedBtn = document.getElementById('btn-load-more');
        if (feedBtn && feedBtn.offsetParent !== null) return feedBtn;
        var btBtn = document.getElementById('bt-btn-load-more');
        if (btBtn && btBtn.offsetParent !== null) return btBtn;
        return null;
    };

    VoiceController.prototype._handleReloadCommand = function () {
        var reloadFn = null;
        if (typeof global.reiniciarPilhaFenda === 'function') reloadFn = global.reiniciarPilhaFenda;
        else if (typeof global.btRecarregarPilha === 'function') reloadFn = global.btRecarregarPilha;

        if (!reloadFn) {
            TranslateL.announceGlobal('Recarga indisponível.');
            return;
        }

        TranslateL.announceGlobal('Buscando novos cards...');
        try { reloadFn(); } catch (e) { console.error('[voiceController] reload falhou:', e); }

        this._awaitNewCards();
    };

    VoiceController.prototype._awaitNewCards = function () {
        var self = this;
        var attempts = 0;
        var maxAttempts = this.opts.reloadPollMaxAttempts;
        if (this.reloadCheckInterval) clearInterval(this.reloadCheckInterval);
        this.reloadCheckInterval = setInterval(function () {
            attempts++;
            var count = self._countManagedCards();
            if (count > 0) {
                clearInterval(self.reloadCheckInterval);
                self.reloadCheckInterval = null;
                self.emptyStackAnnounced = false;
                TranslateL.announceGlobal(count === 1 ? '1 novo card encontrado.' : count + ' novos cards encontrados.');
                var top = TranslateL.getTopIdleCard(self.opts.container);
                if (top) {
                    var firstBtn = top.querySelector('.translate-l-fallback button');
                    if (firstBtn && typeof firstBtn.focus === 'function') {
                        try { firstBtn.focus(); } catch (e) {}
                    }
                }
            } else if (attempts >= maxAttempts) {
                clearInterval(self.reloadCheckInterval);
                self.reloadCheckInterval = null;
                TranslateL.announceGlobal('Nenhum card novo no momento.');
            }
        }, this.opts.reloadPollIntervalMs);
    };

    VoiceController.prototype._countManagedCards = function () {
        var container = this.opts.container;
        if (!container) return 0;
        var count = 0;
        for (var i = 0; i < container.children.length; i++) {
            if (TranslateL.getState(container.children[i]) !== null) count++;
        }
        return count;
    };

    VoiceController.prototype._isReloadAlias = function (norm) {
        if (!norm) return false;
        for (var i = 0; i < this.opts.reloadAliases.length; i++) {
            if (this._normalize(this.opts.reloadAliases[i]) === norm) return true;
        }
        return false;
    };

    VoiceController.prototype._normalize = function (str) {
        if (!str) return '';
        var s = String(str).toLowerCase().trim();
        if (s.normalize) {
            try { s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, ''); } catch (e) {}
        }
        return s;
    };

    VoiceController.prototype._isEcho = function (norm) {
        if (!norm) return false;
        for (var i = 0; i < this.opts.echoTokens.length; i++) {
            if (this._normalize(this.opts.echoTokens[i]) === norm) return true;
        }
        return false;
    };

    VoiceController.prototype._getCommands = function () {
        if (this.opts.preset && this.opts.preset.voice && this.opts.preset.voice.commands) {
            return this.opts.preset.voice.commands;
        }
        if (typeof TranslateL.getDefaults === 'function') {
            return TranslateL.getDefaults().voice.commands;
        }
        return {};
    };

    VoiceController.prototype._onError = function (event) {
        console.warn('[voiceController] erro:', event.error);
        if (event.error === 'no-speech') { this._resetInactivity(); return; }
        if (event.error === 'aborted') return;
        this.disarm('erro: ' + event.error);
    };

    VoiceController.prototype._onEnd = function () {
        var self = this;
        if (this.state !== STATE.ON) return;
        setTimeout(function () {
            if (self.state === STATE.ON && self.recognition) {
                try { self.recognition.start(); } catch (e) {
                    self.disarm('rearme falhou');
                }
            }
        }, 100);
    };

    global.TranslateLVoiceController = VoiceController;

})(window);