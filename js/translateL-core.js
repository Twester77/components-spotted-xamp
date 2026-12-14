/* ============================================================================
 * translateL-core.js — Protocolo translateL (Swipe Acessível)
 * ============================================================================
 * Versão:    0.2.3 (Fase 3.3 — Sinônimos Genéricos e getTopManagedCard)
 * Branch:    feature/translateL-balanga
 * Spec:      docs/arquitetura.md, docs/api.md, docs/acessibilidade.md
 *
 * 🎯 FILOSOFIA:
 * O core é agnóstico. O fallback acessível vive DENTRO do card (inline) e é
 * revelado por CSS puro (:focus-within). O hook onBeforeSwipe permite que o
 * consumidor decida (síncrona ou assincronamente) se uma saída deve prosseguir.
 *
 * 🐚 LEGADO (v0.2.1 → v0.2.3):
 *   - API pública para VoiceController: getState, getTopManagedCard,
 *     getTopIdleCard, emit, parseVoiceCommand, getDefaults, announceGlobal,
 *     voiceLock
 *   - voiceLock(true) encerra recognitions individuais ativos (_stopVoiceIfActive)
 *   - onSwipeCancelled + evento 'translate-l-swipe-cancelled' (bubbles: true)
 *   - accessibility.labels aceita string ou função label(card)
 *   - DEFAULTS.voice.commands ampliado com aliases agnósticos de navegação
 *   - presets.balanga com comandos de voz dedicados (vou / não vou / talvez)
 * ============================================================================ */

(function (global) {
    'use strict';

    var VERSION = '0.2.3';

    var STATE = {
        IDLE: 'IDLE', PRESSING: 'PRESSING', DRAGGING: 'DRAGGING',
        LONG_PRESS: 'LONG_PRESS', MENU: 'MENU', DECIDE: 'DECIDE',
        PENDING: 'PENDING',
        EXITING: 'EXITING', SPRING_BACK: 'SPRING_BACK', REMOVED: 'REMOVED'
    };

    var DEFAULTS = {
        threshold: 120, moveStartThreshold: 10, rotationFactor: 25,
        scaleOnDrag: 1.02, scaleOnExit: 0.95, exitAnimationDuration: 450,
        springDuration: 400, longPressDelay: 400, upSwipeTolerance: 80,
        upSwipeBehavior: 'navigate',
        modeClass: null, bodyDraggingClass: 'translate-l-arrastando',
        dragClass: 'translate-l-dragging', transitionClass: 'translate-l-transition',
        longPressClass: 'translate-l-long-press',
        feedbackSelectors: { right: null, left: null, up: null },
        feedbackPosition: 'viewport', feedbackMaxDistance: 150,
        injectCoreCSS: 'auto',
        hooks: {
            onSwipeRight: null, onSwipeLeft: null, onSwipeUp: null,
            onBeforeSwipe: null, onSwipeCancelled: null,
            onLongPress: null, onBeforeLongPress: null, onVoiceCommand: null,
            onDragStart: null, onDragEnd: null, onCardRemoved: null,
            onCardsLoaded: null, onPauseMedia: null, onResumeMedia: null
        },
        accessibility: {
            injectFallback: true, fallbackStrategy: 'sr-only-reveal',
            labels: { right: 'Curtir', left: 'Descartar', up: 'Comentar', menu: 'Abrir menu de ações', voice: 'Comandos de voz' },
            respectReducedMotion: true
        },
        voice: {
            enabled: false, lang: 'pt-BR',
            commands: {
                right: [
                    'amei', 'curtir', 'like', 'gostei', 'direita', 'laiq', 'lik',
                    'coracao', 'coração', 'aprovar', 'aceitar'
                ],
                left: [
                    'descartar', 'passar', 'proximo', 'próximo', 'nao', 'não',
                    'esquerda', 'now', 'nou', 'no', 'not',
                    'remover', 'tirar', 'excluir'
                ],
                up: [
                    'comentar', 'fofocar', 'abrir comentarios', 'abrir comentários',
                    'ver comentarios', 'ver comentários',
                    'cima', 'acima', 'sima', 'cimah'
                ],
                menu: [
                    'menu', 'opcoes', 'opções', 'acoes', 'ações', 'segurar', 'long press',
                    'mais opcoes', 'mais opções'
                ]
            }
        }
    };

    var HAS = (function () {
        var probe = document.createElement('div');
        var supportFn = (typeof CSS !== 'undefined' && CSS.supports) ? CSS.supports : function () { return false; };
        return {
            pointerEvent: 'PointerEvent' in window, pointerCapture: 'setPointerCapture' in probe,
            customEvent: typeof window.CustomEvent === 'function',
            speechRecognition: !!(window.SpeechRecognition || window.webkitSpeechRecognition),
            speechSynthesis: 'speechSynthesis' in window, matchMedia: typeof window.matchMedia === 'function',
            requestAnimationFrame: typeof window.requestAnimationFrame === 'function',
            focusWithin: supportFn.call(CSS, 'selector(:focus-within)'), focusVisible: supportFn.call(CSS, 'selector(:focus-visible)')
        };
    })();

    function noop() {}
    function rAF(fn) { if (HAS.requestAnimationFrame) return window.requestAnimationFrame(fn); return setTimeout(fn, 16); }
    function cAF(id) { if (typeof window.cancelAnimationFrame === 'function') return window.cancelAnimationFrame(id); return clearTimeout(id); }
    function closest(el, selector) {
        if (!el || el.nodeType !== 1) return null;
        if (el.closest) return el.closest(selector);
        var matches = el.matches || el.msMatchesSelector || el.webkitMatchesSelector;
        while (el && el !== document) { if (matches && matches.call(el, selector)) return el; el = el.parentElement; }
        return null;
    }
    function prefersReducedMotion() { return HAS.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches; }
    function safeCall(fn, a, b, c, d) { if (typeof fn !== 'function') return; try { fn(a, b, c, d); } catch (err) { console.error('[translateL] hook error:', err); } }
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
    function mergeOptions(userOptions) { return deepMerge(DEFAULTS, userOptions || {}); }

    function resolveLabel(labelOrFn, card) {
        if (typeof labelOrFn === 'function') {
            try { return String(labelOrFn(card) || ''); }
            catch (e) { console.error('[translateL] label fn error:', e); return ''; }
        }
        return labelOrFn != null ? String(labelOrFn) : '';
    }

    function normalizarTexto(str) {
        if (!str) return '';
        var s = String(str).toLowerCase().trim();
        if (s.normalize) {
            try { s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, ''); } catch (e) {}
        }
        return s;
    }

    function matchesWordBoundary(text, needle) {
        if (!needle) return false;
        var idx = text.indexOf(needle);
        while (idx !== -1) {
            var before = idx === 0 ? ' ' : text.charAt(idx - 1);
            var after = (idx + needle.length >= text.length) ? ' ' : text.charAt(idx + needle.length);
            var isWordBefore = /[a-z0-9]/i.test(before);
            var isWordAfter = /[a-z0-9]/i.test(after);
            if (!isWordBefore && !isWordAfter) return true;
            idx = text.indexOf(needle, idx + 1);
        }
        return false;
    }

    var contexts = new WeakMap(),
        managedCards = new WeakSet(),
        allManagedCards = new Set(),
        containerListeners = new WeakSet(),
        activeByPointer = new Map(),
        voiceLocked = false;

    function getContext(card) { return contexts.get(card) || null; }
    function getTopManagedCard(container) {
        if (!container) return null;
        var children = container.children;
        for (var i = 0; i < children.length; i++) { if (managedCards.has(children[i])) return children[i]; }
        return null;
    }

    function ensureFallbackCSS() {
        if (document.getElementById('translate-l-fallback-css')) return;
        var style = document.createElement('style');
        style.id = 'translate-l-fallback-css';
        style.textContent =
            '.translate-l-fallback{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);clip-path:inset(50%);white-space:nowrap;border:0;}' +
            '.translate-l-fallback:focus-within{position:absolute;bottom:12px;left:12px;right:12px;z-index:20;width:auto;height:auto;margin:0;overflow:visible;clip:auto;clip-path:none;white-space:normal;background:rgba(15,15,22,0.96);border:1px solid #ffbc00;border-radius:16px;padding:10px 14px;display:flex;gap:8px;flex-wrap:wrap;justify-content:center;box-shadow:0 8px 25px rgba(0,0,0,0.6);}' +
            '.translate-l-fallback button{background:rgba(255,255,255,0.05);border:1px solid rgba(255,188,0,0.4);border-radius:20px;padding:6px 12px;color:#fff;cursor:pointer;font-family:inherit;font-size:0.85rem;font-weight:500;}' +
            '.translate-l-fallback button:hover:not(:disabled){background:rgba(255,188,0,0.2);border-color:#ffbc00;}' +
            '.translate-l-fallback button:disabled{opacity:0.45;cursor:not-allowed;}' +
            '.translate-l-fallback button:focus-visible{outline:2px solid #ffbc00;outline-offset:2px;}' +
            '.translate-l-live,.translate-l-live-global{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);}';
        document.head.appendChild(style);
    }

    function ensureCoreEngineCSS() {
        if (document.getElementById('translate-l-core-css')) return;
        var style = document.createElement('style');
        style.id = 'translate-l-core-css';
        style.textContent =
            '.translate-l-card{touch-action:none;-ms-touch-action:none;user-select:none;-webkit-user-select:none;-moz-user-select:none;-ms-user-select:none;-webkit-touch-callout:none;-webkit-user-drag:none;cursor:grab;cursor:-webkit-grab;will-change:transform,opacity;-webkit-backface-visibility:hidden;backface-visibility:hidden;}' +
            '.translate-l-card[data-translate-l-scrollable="true"]{touch-action:pan-y;}' +
            '.translate-l-card.translate-l-dragging{cursor:grabbing;cursor:-webkit-grabbing;transition:none;}' +
            '.translate-l-card.translate-l-transition{transition:transform 0.4s cubic-bezier(.175,.885,.32,1.275);}' +
            '.translate-l-card.translate-l-long-press{box-shadow:0 4px 10px rgba(255,140,0,.4);background-image:linear-gradient(120deg,rgba(255,255,255,0) 40%,rgba(255,255,255,.5) 50%,rgba(255,255,255,0) 60%);background-size:200% 100%;animation:translateLShimmer .6s infinite ease-in-out;}' +
            '@keyframes translateLShimmer{from{background-position:200% 0}to{background-position:-200% 0}}' +
            '@media (prefers-reduced-motion: reduce){.translate-l-card.translate-l-transition{transition-duration:.01ms;}.translate-l-card.translate-l-long-press{animation:none;}}';
        document.head.appendChild(style);
    }

    function applyVoiceLock(ctx) {
        if (!ctx || !ctx.fallbackEl) return;
        var btn = ctx.fallbackEl.querySelector('[data-translate-l-action="voice"]');
        if (!btn) return;
        btn.disabled = voiceLocked;
        if (voiceLocked) btn.setAttribute('aria-disabled', 'true');
        else btn.removeAttribute('aria-disabled');
    }

    function injectFallback(ctx) {
        if (!ctx.options.accessibility.injectFallback) return;
        ensureFallbackCSS();

        var card = ctx.card, labels = ctx.options.accessibility.labels;
        var lblRight = resolveLabel(labels.right, card) || 'Curtir';
        var lblLeft = resolveLabel(labels.left, card) || 'Descartar';
        var lblUp = resolveLabel(labels.up, card) || 'Comentar';
        var lblMenu = resolveLabel(labels.menu, card) || 'Abrir menu de ações';
        var lblVoice = resolveLabel(labels.voice, card) || 'Comandos de voz';

        var fallback = document.createElement('div');
        fallback.className = 'translate-l-fallback';
        fallback.setAttribute('role', 'group');
        fallback.setAttribute('aria-label', 'Ações do card');

        var acoes = [
            { action: 'right', label: lblRight, text: '💖 ' + lblRight },
            { action: 'left', label: lblLeft, text: '🗑️ ' + lblLeft },
            { action: 'up', label: lblUp, text: '💬 ' + lblUp },
            { action: 'menu', label: lblMenu, text: '⋮ Menu' }
        ];
        if (HAS.speechRecognition && ctx.options.voice.enabled) {
            acoes.push({ action: 'voice', label: lblVoice, text: '🎤 Voz', pressed: 'false' });
        }

        acoes.forEach(function (item) {
            var btn = document.createElement('button');
            btn.type = 'button'; btn.setAttribute('data-translate-l-action', item.action);
            btn.setAttribute('aria-label', item.label); btn.textContent = item.text;
            if (item.action === 'voice') btn.setAttribute('aria-pressed', item.pressed);
            fallback.appendChild(btn);
        });

        fallback.addEventListener('click', function (e) {
            var btn = closest(e.target, 'button[data-translate-l-action]');
            if (!btn || btn.disabled) return;
            var action = btn.getAttribute('data-translate-l-action');
            if (action === 'voice') { emitAction(ctx, 'voice', { listening: !ctx.voiceActive }); return; }
            emitAction(ctx, action);
        });

        if (window.getComputedStyle(card).position === 'static') {
            card.style.position = 'relative';
        }

        card.appendChild(fallback);
        ctx.fallbackEl = fallback;
        applyVoiceLock(ctx);
    }

    function syncTopCardFocus(container) {
        if (!container) return;
        var topCard = getTopManagedCard(container), children = container.children;
        for (var i = 0; i < children.length; i++) {
            var card = children[i];
            if (!managedCards.has(card)) continue;

            if (card === topCard) {
                card.removeAttribute('aria-hidden');
                card.removeAttribute('inert');
            } else {
                if (card.contains(document.activeElement) && document.activeElement !== document.body) {
                    document.activeElement.blur();
                }
                card.setAttribute('aria-hidden', 'true');
                if ('inert' in HTMLElement.prototype) {
                    card.setAttribute('inert', '');
                }
            }
        }
    }

    function emitAction(ctx, action, extra) {
        var detail = { action: action, card: ctx.card, id: ctx.id, translateL: true };
        if (extra) Object.keys(extra).forEach(function (k) { detail[k] = extra[k]; });
        var evt;
        if (HAS.customEvent) {
            try { evt = new CustomEvent('translate-l-action', { detail: detail, bubbles: true, cancelable: true }); }
            catch (e) { evt = document.createEvent('CustomEvent'); evt.initCustomEvent('translate-l-action', true, true, detail); }
        } else { evt = document.createEvent('Event'); evt.initEvent('translate-l-action', true, true); evt.detail = detail; }
        ctx.card.dispatchEvent(evt);
    }

    function emitSwipeCancelled(ctx, direction) {
        safeCall(ctx.options.hooks.onSwipeCancelled, ctx.card, ctx.id, direction);
        var detail = { card: ctx.card, id: ctx.id, direction: direction || null, translateL: true };
        var evt;
        if (HAS.customEvent) {
            try { evt = new CustomEvent('translate-l-swipe-cancelled', { detail: detail, bubbles: true, cancelable: true }); }
            catch (e) { evt = document.createEvent('CustomEvent'); evt.initCustomEvent('translate-l-swipe-cancelled', true, true, detail); }
        } else { evt = document.createEvent('Event'); evt.initEvent('translate-l-swipe-cancelled', true, true); evt.detail = detail; }
        ctx.card.dispatchEvent(evt);
    }

    function announce(ctx, message) {
        var card = ctx.card, el = card.querySelector('.translate-l-live');
        if (!el) { el = document.createElement('div'); el.className = 'translate-l-live'; el.setAttribute('aria-live', 'polite'); el.setAttribute('aria-atomic', 'true'); card.appendChild(el); }
        el.textContent = ''; setTimeout(function () { el.textContent = message; }, 30);
    }

    function announceGlobal(message) {
        if (!document.body) return;
        ensureFallbackCSS();
        var el = document.querySelector('.translate-l-live-global');
        if (!el) {
            el = document.createElement('div');
            el.className = 'translate-l-live-global';
            el.setAttribute('aria-live', 'polite');
            el.setAttribute('aria-atomic', 'true');
            document.body.appendChild(el);
        }
        el.textContent = '';
        setTimeout(function () { el.textContent = message; }, 30);
    }

    function setupVoice(ctx) {
        if (!HAS.speechRecognition) { console.info('[translateL] SpeechRecognition indisponível.'); return; }
        var Rec = window.SpeechRecognition || window.webkitSpeechRecognition;
        var rec = new Rec();
        rec.lang = ctx.options.voice.lang;
        rec.continuous = true;
        rec.interimResults = true;
        rec.maxAlternatives = 5;

        rec.onstart = function () {
            ctx.voiceHandled = false;
            if (ctx.voiceTimer) { clearTimeout(ctx.voiceTimer); ctx.voiceTimer = null; }
            ctx.voiceTimer = setTimeout(function () {
                if (ctx.voiceActive) {
                    console.info('[translateL] Voz: teto de 8000ms atingido, encerrando.');
                    try { rec.stop(); } catch (e) {}
                }
            }, 8000);
        };

        rec.onresult = function (event) {
            if (ctx.voiceHandled) return;
            var commands = ctx.options.voice.commands;
            var action = null, transcriptEscolhido = '', lastUnrecognized = '';

            for (var r = event.resultIndex; r < event.results.length; r++) {
                var result = event.results[r];
                if (!result || !result.isFinal) continue;
                for (var i = 0; i < result.length; i++) {
                    var alt = result[i];
                    if (!alt || !alt.transcript) continue;
                    var a = parseVoiceCommand(alt.transcript, commands);
                    if (a) { action = a; transcriptEscolhido = alt.transcript; break; }
                }
                if (action) break;
                lastUnrecognized = (result[0] && result[0].transcript) || '';
            }

            if (action) {
                ctx.voiceHandled = true;
                announce(ctx, 'Comando reconhecido: ' + transcriptEscolhido);
                safeCall(ctx.options.hooks.onVoiceCommand, action, ctx.card, ctx.id);
                emitAction(ctx, action, { via: 'voice', transcript: transcriptEscolhido });
                try { rec.stop(); } catch (e) {}
            } else if (lastUnrecognized) {
                console.info('[translateL] Voz não reconhecida (aguardando):', lastUnrecognized);
            }
        };

        rec.onspeechend = function () {
            console.info('[translateL] Voz: onspeechend disparado.');
        };
        rec.onsoundend = function () {
            console.info('[translateL] Voz: onsoundend disparado.');
        };

        rec.onerror = function (event) {
            console.warn('[translateL] Voz erro:', event.error);
            ctx.voiceHandled = true;
            ctx.voiceActive = false;
            if (ctx.voiceTimer) { clearTimeout(ctx.voiceTimer); ctx.voiceTimer = null; }
            updateVoiceButton(ctx);
            if (event.error === 'no-speech') announce(ctx, 'Nenhuma fala detectada.');
            else if (event.error === 'not-allowed') announce(ctx, 'Permissão de microfone negada.');
            else if (event.error !== 'aborted') announce(ctx, 'Não foi possível ouvir o comando.');
        };

        rec.onend = function () {
            if (ctx.voiceTimer) { clearTimeout(ctx.voiceTimer); ctx.voiceTimer = null; }
            var wasActive = ctx.voiceActive;
            ctx.voiceActive = false;
            updateVoiceButton(ctx);
            if (wasActive && !ctx.voiceHandled) announce(ctx, 'Escuta encerrada.');
        };

        ctx.recognition = rec;
    }

    function _stopVoiceIfActive(ctx) {
        if (!ctx || !ctx.voiceActive) return false;
        ctx.voiceHandled = true;
        if (ctx.voiceTimer) { clearTimeout(ctx.voiceTimer); ctx.voiceTimer = null; }
        try { if (ctx.recognition) ctx.recognition.stop(); } catch (e) {}
        ctx.voiceActive = false;
        updateVoiceButton(ctx);
        return true;
    }

    function toggleVoice(ctx, btnRef) {
        if (voiceLocked) return;
        if (!ctx.recognition) { announce(ctx, 'Comando de voz indisponível.'); return; }
        if (ctx.voiceActive) {
            _stopVoiceIfActive(ctx);
            return;
        }
        ctx.voiceHandled = false;
        try { ctx.recognition.start(); ctx.voiceActive = true; } catch (e) { ctx.voiceActive = false; }
        updateVoiceButton(ctx, btnRef);
    }

    function updateVoiceButton(ctx, btnRef) {
        var btn = btnRef || (ctx.fallbackEl ? ctx.fallbackEl.querySelector('[data-translate-l-action="voice"]') : null);
        if (!btn) return;
        btn.setAttribute('aria-pressed', ctx.voiceActive ? 'true' : 'false');
        btn.textContent = ctx.voiceActive ? '⏹️ Parar' : '🎤 Voz';
    }

    function parseVoiceCommand(transcript, commands) {
        var lower = normalizarTexto(transcript);
        if (!lower) return null;
        var dirs = ['up', 'left', 'right', 'menu'];

        for (var i = 0; i < dirs.length; i++) {
            var list = commands[dirs[i]] || [];
            for (var j = 0; j < list.length; j++) {
                if (normalizarTexto(list[j]) === lower) return dirs[i];
            }
        }
        for (var k = 0; k < dirs.length; k++) {
            var list2 = commands[dirs[k]] || [];
            for (var l = 0; l < list2.length; l++) {
                var n1 = normalizarTexto(list2[l]);
                if (n1 && matchesWordBoundary(lower, n1)) return dirs[k];
            }
        }
        for (var m = 0; m < dirs.length; m++) {
            var list3 = commands[dirs[m]] || [];
            for (var n = 0; n < list3.length; n++) {
                var n2 = normalizarTexto(list3[n]);
                if (n2 && lower.indexOf(n2) !== -1) return dirs[m];
            }
        }
        return null;
    }

    function flashFeedback(ctx, direction, duration) {
        var sels = ctx.options.feedbackSelectors;
        if (!sels) return;
        var sel = sels[direction];
        if (!sel) return;
        var root = (ctx.options.feedbackPosition === 'container') ? ctx.card.parentElement : document;
        if (!root) return;
        var el = root.querySelector(sel);
        if (!el) return;
        var reduceMotion = ctx.options.accessibility.respectReducedMotion && prefersReducedMotion();
        try { el.style.transition = 'none'; el.style.opacity = '1'; } catch (e) { return; }
        setTimeout(function () {
            try {
                el.style.transition = reduceMotion ? 'none' : ('opacity ' + Math.max(120, Math.floor((duration || 450) * 0.5)) + 'ms ease-in');
                el.style.opacity = '0';
            } catch (e) {}
        }, reduceMotion ? 100 : Math.max(80, Math.floor((duration || 450) * 0.3)));
    }

    function runBeforeSwipeHook(ctx, direction, onProceed) {
        var hook = ctx.options.hooks.onBeforeSwipe;
        if (typeof hook !== 'function') { onProceed(); return; }

        var previousState = ctx.state;
        ctx.state = STATE.PENDING;
        var result;
        try { result = hook(ctx.card, ctx.id, direction); }
        catch (err) {
            console.error('[translateL] onBeforeSwipe error (proceeding):', err);
            if (ctx.state === STATE.PENDING) { ctx.state = previousState; onProceed(); }
            return;
        }

        if (result && typeof result.then === 'function') {
            result.then(function (val) {
                if (ctx.state !== STATE.PENDING) return;
                if (val === false) {
                    enterSpringBack(ctx);
                    emitSwipeCancelled(ctx, direction);
                } else {
                    onProceed();
                }
            }).catch(function (err) {
                console.error('[translateL] onBeforeSwipe promise error:', err);
                if (ctx.state === STATE.PENDING) {
                    enterSpringBack(ctx);
                    emitSwipeCancelled(ctx, direction);
                }
            });
        } else if (result === false) {
            enterSpringBack(ctx);
            emitSwipeCancelled(ctx, direction);
        } else {
            onProceed();
        }
    }

    function onContainerPointerDown(e) {
        var card = null, node = e.target;
        while (node && node !== e.currentTarget) { if (managedCards.has(node)) { card = node; break; } node = node.parentElement; }
        if (!card) return;
        var ctx = getContext(card);
        if (!ctx) return;
        if (!e.isPrimary) return;
        if (ctx.options.modeClass) { if (!document.body.classList.contains(ctx.options.modeClass)) return; }
        else { if (!document.body.classList.contains('modo-swipe-ativo') && !document.body.classList.contains('modo-tinder-ativo')) return; }
        var topCard = getTopManagedCard(card.parentElement);
        if (card !== topCard) return;
        if (closest(e.target, 'button, a, input, textarea, select, .reacao-wrapper, .reacoes-popup, [data-translate-l-fallback], .translate-l-fallback')) return;
        if (ctx.state !== STATE.IDLE) return;
        if (activeByPointer.has(e.pointerId)) return;

        e.preventDefault(); e.stopPropagation();
        ctx.state = STATE.PRESSING; ctx.pointerId = e.pointerId;
        ctx.startX = e.clientX; ctx.startY = e.clientY; ctx.currentX = 0; ctx.currentY = 0; ctx.moveDetected = false;
        activeByPointer.set(e.pointerId, ctx);
        if (HAS.pointerCapture && card.setPointerCapture) { try { card.setPointerCapture(e.pointerId); } catch (err) {} }
        safeCall(ctx.options.hooks.onBeforeLongPress, card, ctx.id);
        ctx.longPressTimer = setTimeout(function () { if (ctx.state !== STATE.PRESSING || ctx.moveDetected) return; enterLongPress(ctx); }, ctx.options.longPressDelay);
    }

    function onWindowPointerMove(e) {
        var ctx = activeByPointer.get(e.pointerId);
        if (!ctx || (ctx.state !== STATE.PRESSING && ctx.state !== STATE.DRAGGING)) return;
        var dx = e.clientX - ctx.startX, dy = e.clientY - ctx.startY;
        if (ctx.state === STATE.PRESSING) {
            var moveThresh = ctx.options.moveStartThreshold;
            if (Math.abs(dx) < moveThresh && Math.abs(dy) < moveThresh) return;
            if (ctx.longPressTimer) { clearTimeout(ctx.longPressTimer); ctx.longPressTimer = null; }
            ctx.moveDetected = true; enterDragging(ctx);
        }
        if (ctx.state === STATE.DRAGGING) {
            ctx.currentX = Math.round(dx); ctx.currentY = Math.round(dy);
            e.preventDefault();
            if (ctx.rafId) cAF(ctx.rafId);
            ctx.rafId = rAF(function () {
                ctx.rafId = null;
                if (ctx.state !== STATE.DRAGGING) return;
                applyTransform(ctx);
            });
        }
    }

    function onWindowPointerUp(e) {
        var ctx = activeByPointer.get(e.pointerId);
        if (!ctx) return;
        activeByPointer.delete(e.pointerId);
        if (ctx.longPressTimer) { clearTimeout(ctx.longPressTimer); ctx.longPressTimer = null; }
        if (ctx.rafId) { cAF(ctx.rafId); ctx.rafId = null; }
        if (ctx.state === STATE.PRESSING) { enterIdle(ctx); return; }
        if (ctx.state === STATE.DRAGGING) { enterDecide(ctx); }
    }

    function enterDragging(ctx) {
        ctx.state = STATE.DRAGGING;
        ctx.card.style.transition = 'none';
        ctx.card.classList.remove(ctx.options.transitionClass);
        ctx.card.classList.add(ctx.options.dragClass);
        if (ctx.options.bodyDraggingClass) document.body.classList.add(ctx.options.bodyDraggingClass);
        safeCall(ctx.options.hooks.onPauseMedia, ctx.card);
        safeCall(ctx.options.hooks.onDragStart, ctx.card);
    }

    function enterDecide(ctx) {
        ctx.state = STATE.DECIDE;
        var dx = ctx.currentX, dy = ctx.currentY, opts = ctx.options;
        if (dx > opts.threshold) {
            runBeforeSwipeHook(ctx, 'right', function () { enterExiting(ctx, 'right', 800, dy); });
        } else if (dx < -opts.threshold) {
            runBeforeSwipeHook(ctx, 'left', function () { enterExiting(ctx, 'left', -800, dy); });
        } else if (dy < -opts.threshold && Math.abs(dx) < opts.upSwipeTolerance) {
            runBeforeSwipeHook(ctx, 'up', function () { enterUpAction(ctx); });
        } else {
            enterSpringBack(ctx);
        }
    }

    function enterUpAction(ctx, opts) {
        var programmatic = opts && opts.programmatic === true;
        var cardOpts = ctx.options;
        if (cardOpts.upSwipeBehavior === 'swipe') {
            enterExiting(ctx, 'up', 0, -800, opts);
            return;
        }

        var reduceMotion = cardOpts.accessibility.respectReducedMotion && prefersReducedMotion();
        var duration = reduceMotion ? 0 : cardOpts.exitAnimationDuration;
        ctx.card.classList.remove(cardOpts.dragClass);
        if (cardOpts.bodyDraggingClass) document.body.classList.remove(cardOpts.bodyDraggingClass);

        resetFeedback(ctx);
        if (programmatic) flashFeedback(ctx, 'up', duration);

        var targetY = ctx.currentY - 40;
        ctx.card.style.transition = 'transform ' + duration + 'ms ease-out, opacity ' + duration + 'ms';
        ctx.card.style.transform = 'translate(calc(-50% + ' + ctx.currentX + 'px), calc(-50% + ' + targetY + 'px)) rotate(0deg) scale(' + cardOpts.scaleOnDrag + ')';
        safeCall(cardOpts.hooks.onDragEnd, ctx.card, 'up');
        safeCall(cardOpts.hooks.onSwipeUp, ctx.card, ctx.id);
        ctx.state = STATE.SPRING_BACK;
        setTimeout(function () {
            if (ctx.state === STATE.SPRING_BACK) {
                resetTransform(ctx);
                safeCall(cardOpts.hooks.onResumeMedia, ctx.card);
                setTimeout(function () { if (ctx.state === STATE.SPRING_BACK) { ctx.state = STATE.IDLE; ctx.pointerId = null; ctx.card.style.transition = ''; } }, cardOpts.springDuration + 50);
            }
        }, duration + 20);
    }

    function enterExiting(ctx, direction, exitX, exitY, opts) {
        var programmatic = opts && opts.programmatic === true;
        ctx.state = STATE.EXITING;
        var reduceMotion = ctx.options.accessibility.respectReducedMotion && prefersReducedMotion();
        var duration = reduceMotion ? 0 : ctx.options.exitAnimationDuration;
        ctx.card.style.pointerEvents = 'none';
        ctx.card.classList.remove(ctx.options.dragClass);
        if (ctx.options.bodyDraggingClass) document.body.classList.remove(ctx.options.bodyDraggingClass);
        resetFeedback(ctx);
        if (programmatic) flashFeedback(ctx, direction, duration);
        var rotate = (exitX / ctx.options.rotationFactor).toFixed(1);
        ctx.card.style.transition = 'transform ' + duration + 'ms ease-out, opacity ' + duration + 'ms';
        ctx.card.style.transform = 'translate(calc(-50% + ' + exitX + 'px), calc(-50% + ' + exitY + 'px)) rotate(' + rotate + 'deg) scale(' + ctx.options.scaleOnExit + ')';
        ctx.card.style.opacity = '0';
        safeCall(ctx.options.hooks.onDragEnd, ctx.card, direction);
        if (direction === 'right') safeCall(ctx.options.hooks.onSwipeRight, ctx.card, ctx.id);
        else if (direction === 'left') safeCall(ctx.options.hooks.onSwipeLeft, ctx.card, ctx.id);
        else if (direction === 'up') safeCall(ctx.options.hooks.onSwipeUp, ctx.card, ctx.id);
        setTimeout(function () { if (ctx.state === STATE.EXITING) enterRemoved(ctx, direction); }, duration + 20);
    }

    function enterRemoved(ctx, direction) {
        ctx.state = STATE.REMOVED;
        safeCall(ctx.options.hooks.onResumeMedia, ctx.card);
        var container = ctx.card.parentElement;
        if (ctx.card && ctx.card.parentNode) ctx.card.parentNode.removeChild(ctx.card);
        if (container) syncTopCardFocus(container);
        safeCall(ctx.options.hooks.onCardRemoved, ctx.card, ctx.id, direction);
        activeByPointer.delete(ctx.pointerId);
        contexts.delete(ctx.card); managedCards.delete(ctx.card); allManagedCards.delete(ctx.card);
    }

    function enterSpringBack(ctx) {
        ctx.state = STATE.SPRING_BACK;
        ctx.card.classList.remove(ctx.options.dragClass);
        if (ctx.options.bodyDraggingClass) document.body.classList.remove(ctx.options.bodyDraggingClass);
        resetTransform(ctx); resetFeedback(ctx);
        safeCall(ctx.options.hooks.onResumeMedia, ctx.card);
        safeCall(ctx.options.hooks.onDragEnd, ctx.card, 'cancelled');
        setTimeout(function () { if (ctx.state === STATE.SPRING_BACK) { ctx.state = STATE.IDLE; ctx.pointerId = null; ctx.currentX = 0; ctx.currentY = 0; ctx.card.style.transition = ''; } }, ctx.options.springDuration + 50);
    }

    function enterLongPress(ctx) {
        ctx.state = STATE.LONG_PRESS;
        var isOwner = ctx.card.getAttribute('data-owner') === 'true' || ctx.card.dataset.owner === 'true';
        ctx.card.classList.add(ctx.options.longPressClass);
        safeCall(ctx.options.hooks.onLongPress, ctx.card, ctx.id, isOwner);
        ctx.longPressTimeout = setTimeout(function () { if (ctx.state === STATE.LONG_PRESS) TranslateL.clearLongPress(ctx.card); }, 5000);
    }

    function enterIdle(ctx) {
        ctx.state = STATE.IDLE; ctx.pointerId = null; ctx.currentX = 0; ctx.currentY = 0; ctx.moveDetected = false;
        ctx.card.classList.remove(ctx.options.longPressClass); ctx.card.classList.remove(ctx.options.dragClass);
        if (ctx.options.bodyDraggingClass) document.body.classList.remove(ctx.options.bodyDraggingClass);
        resetFeedback(ctx);
    }

    function resetFeedback(ctx) {
        var sels = ctx.options.feedbackSelectors;
        if (!sels) return;
        var root = (ctx.options.feedbackPosition === 'container') ? ctx.card.parentElement : document;
        if (!root) return;
        [sels.right, sels.left, sels.up].forEach(function (sel) { if (sel) { var el = root.querySelector(sel); if (el) el.style.opacity = '0'; } });
    }

    function applyTransform(ctx) {
        var dx = ctx.currentX, dy = ctx.currentY;
        var rotate = Number((dx / ctx.options.rotationFactor).toFixed(1));
        var scale = (ctx.options.accessibility.respectReducedMotion && prefersReducedMotion()) ? 1 : ctx.options.scaleOnDrag;
        ctx.card.style.transform = 'translate(calc(-50% + ' + dx + 'px), calc(-50% + ' + dy + 'px)) rotate(' + rotate + 'deg) scale(' + scale + ')';
        ctx.card.style.setProperty('--pos-x', dx + 'px'); ctx.card.style.setProperty('--pos-y', dy + 'px'); ctx.card.style.setProperty('--swipe-rot', rotate + 'deg');
        updateFeedback(ctx, dx, dy);
    }

    function resetTransform(ctx) {
        ctx.card.style.setProperty('--pos-x', '0px'); ctx.card.style.setProperty('--pos-y', '0px'); ctx.card.style.setProperty('--swipe-rot', '0deg'); ctx.card.style.transform = '';
    }

    function updateFeedback(ctx, dx, dy) {
        var sels = ctx.options.feedbackSelectors;
        if (!sels || (!sels.right && !sels.left && !sels.up)) return;
        var root = (ctx.options.feedbackPosition === 'container') ? ctx.card.parentElement : document;
        if (!root) return;
        var elRight = sels.right ? root.querySelector(sels.right) : null, elLeft = sels.left ? root.querySelector(sels.left) : null, elUp = sels.up ? root.querySelector(sels.up) : null;
        var max = ctx.options.feedbackMaxDistance, oRight = 0, oLeft = 0, oUp = 0;
        if (dx > 40) oRight = easeInOutOpacity(dx, max); else if (dx < -40) oLeft = easeInOutOpacity(dx, max); else if (dy < -40 && Math.abs(dx) < 40) oUp = easeInOutOpacity(dy, max);
        if (elRight) elRight.style.opacity = String(oRight); if (elLeft) elLeft.style.opacity = String(oLeft); if (elUp) elUp.style.opacity = String(oUp);
    }

    function easeInOutOpacity(dist, max) { var t = Math.min(Math.abs(dist) / (max || 150), 1); return t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2; }

    var TranslateL = {
        version: VERSION,
        init: function (card, userOptions) {
            if (!card || card.nodeType !== 1) return;
            var id = card.getAttribute('data-id');
            if (!id) { console.warn('[translateL] card sem data-id.'); return; }
            var opts = mergeOptions(userOptions);
            if (opts.modeClass && (!document.body || !document.body.classList.contains(opts.modeClass))) return;
            var existing = contexts.get(card);
            if (existing) { existing.options = mergeOptions(userOptions); return existing; }
            var ctx = {
                card: card, id: String(id), options: opts, state: STATE.IDLE,
                pointerId: null, startX: 0, startY: 0, currentX: 0, currentY: 0,
                longPressTimer: null, longPressTimeout: null, moveDetected: false,
                voiceActive: false, voiceHandled: false, voiceTimer: null,
                recognition: null, fallbackEl: null, rafId: null,
                initialInlineStyles: {
                    transform: card.style.transform,
                    transition: card.style.transition,
                    opacity: card.style.opacity,
                    pointerEvents: card.style.pointerEvents,
                    position: card.style.position
                },
                translateLActionHandler: null
            };
            contexts.set(card, ctx); managedCards.add(card); allManagedCards.add(card);
            if (opts.injectCoreCSS !== 'never') { ensureCoreEngineCSS(); card.classList.add('translate-l-card'); }
            injectFallback(ctx);
            if (opts.voice.enabled && HAS.speechRecognition) setupVoice(ctx);

            ctx.translateLActionHandler = function (e) {
                var currentCtx = contexts.get(card);
                if (!currentCtx || currentCtx.state !== STATE.IDLE) return;
                if (currentCtx.options.modeClass && (!document.body || !document.body.classList.contains(currentCtx.options.modeClass))) return;
                var action = e.detail.action;
                if (action === 'right') {
                    runBeforeSwipeHook(currentCtx, 'right', function () { enterExiting(currentCtx, 'right', 800, 0, { programmatic: true }); });
                } else if (action === 'left') {
                    runBeforeSwipeHook(currentCtx, 'left', function () { enterExiting(currentCtx, 'left', -800, 0, { programmatic: true }); });
                } else if (action === 'up') {
                    runBeforeSwipeHook(currentCtx, 'up', function () { enterUpAction(currentCtx, { programmatic: true }); });
                } else if (action === 'menu') {
                    var isOwner = currentCtx.card.getAttribute('data-owner') === 'true' || currentCtx.card.dataset.owner === 'true';
                    safeCall(currentCtx.options.hooks.onLongPress, currentCtx.card, currentCtx.id, isOwner);
                } else if (action === 'voice') {
                    toggleVoice(currentCtx);
                }
            };
            card.addEventListener('translate-l-action', ctx.translateLActionHandler);

            var container = card.parentElement;
            if (container && !containerListeners.has(container)) { container.addEventListener('pointerdown', onContainerPointerDown); containerListeners.add(container); }
            if (container) syncTopCardFocus(container);
            return ctx;
        },
        destroy: function (card) {
            var ctx = contexts.get(card); if (!ctx) return;
            TranslateL.stop(card);
            if (ctx.voiceTimer) { clearTimeout(ctx.voiceTimer); ctx.voiceTimer = null; }
            if (ctx.recognition) { try { ctx.recognition.stop(); } catch (e) {} ctx.recognition = null; }
            if (ctx.fallbackEl && ctx.fallbackEl.parentNode) ctx.fallbackEl.parentNode.removeChild(ctx.fallbackEl);
            if (ctx.translateLActionHandler) card.removeEventListener('translate-l-action', ctx.translateLActionHandler);
            card.classList.remove('translate-l-card', 'translate-l-dragging', 'translate-l-transition', 'translate-l-long-press', 'translate-l-fallback-open');
            card.style.transform = ctx.initialInlineStyles.transform || '';
            card.style.transition = ctx.initialInlineStyles.transition || '';
            card.style.opacity = ctx.initialInlineStyles.opacity || '';
            card.style.pointerEvents = ctx.initialInlineStyles.pointerEvents || '';
            card.style.position = ctx.initialInlineStyles.position || '';
            var container = card.parentElement;
            contexts.delete(card); managedCards.delete(card); allManagedCards.delete(card);
            if (container) syncTopCardFocus(container);
        },
        stop: function (card) {
            var ctx = contexts.get(card); if (!ctx) return;
            if (ctx.longPressTimer) { clearTimeout(ctx.longPressTimer); ctx.longPressTimer = null; }
            if (ctx.rafId) { cAF(ctx.rafId); ctx.rafId = null; }
            if (ctx.pointerId != null) activeByPointer.delete(ctx.pointerId);
            if (ctx.voiceTimer) { clearTimeout(ctx.voiceTimer); ctx.voiceTimer = null; }
            resetTransform(ctx); enterIdle(ctx);
        },
        rebind: function (container, userOptions) {
            if (!container || !container.querySelectorAll) return;
            var cards = container.querySelectorAll('[data-id]'), novos = [];
            for (var i = 0; i < cards.length; i++) {
                if (!managedCards.has(cards[i]) && TranslateL.init(cards[i], userOptions)) novos.push(cards[i]);
            }
            if (novos.length) { var anyCtx = contexts.get(novos[0]); if (anyCtx) safeCall(anyCtx.options.hooks.onCardsLoaded, novos); }
            syncTopCardFocus(container); return novos;
        },
        clearLongPress: function (card) {
            var ctx = contexts.get(card); if (!ctx) return;
            ctx.card.classList.remove(ctx.options.longPressClass);
            if (ctx.longPressTimeout) { clearTimeout(ctx.longPressTimeout); ctx.longPressTimeout = null; }
            if (ctx.state === STATE.LONG_PRESS) { ctx.state = STATE.IDLE; ctx.pointerId = null; }
        },
        getState: function (card) {
            var ctx = contexts.get(card);
            return ctx ? ctx.state : null;
        },
        getTopManagedCard: function (container) {
            return getTopManagedCard(container);
        },
        getTopIdleCard: function (container) {
            if (!container) return null;
            var children = container.children;
            for (var i = 0; i < children.length; i++) {
                var ctx = contexts.get(children[i]);
                if (ctx && ctx.state === STATE.IDLE) return children[i];
            }
            return null;
        },
        emit: function (card, action, extra) {
            var ctx = contexts.get(card);
            if (!ctx) return false;
            emitAction(ctx, action, extra);
            return true;
        },
        announceGlobal: announceGlobal,
        parseVoiceCommand: parseVoiceCommand,
        getDefaults: function () { return deepMerge({}, DEFAULTS); },
        voiceLock: function (active) {
            var v = active === true;
            if (v === voiceLocked) return;
            voiceLocked = v;
            allManagedCards.forEach(function (card) {
                var ctx = contexts.get(card);
                if (!ctx) return;
                if (v) _stopVoiceIfActive(ctx);
                applyVoiceLock(ctx);
            });
            console.info('[translateL] voiceLock =', v);
        },
        presets: {}
    };

    TranslateL.presets.feed = function (userOverrides) {
        var preset = {
            modeClass: 'modo-swipe-ativo', bodyDraggingClass: 'fenda-arrastando', dragClass: 'translate-l-dragging', transitionClass: 'translate-l-transition', longPressClass: 'translate-l-long-press',
            feedbackSelectors: { right: '.feedback-swipe.feedback-direita', left: '.feedback-swipe.feedback-esquerda', up: '.feedback-swipe.feedback-cima' }, feedbackPosition: 'viewport',
            upSwipeBehavior: 'navigate',
            hooks: {
                onSwipeRight: function (card, id) { if (typeof window.enviarReacao === 'function') { try { var p = window.enviarReacao(id, 'amei'); if (p && p.catch) p.catch(noop); } catch (e) { console.error(e); } } },
                // v0.2.1+: swipe-left em post próprio apenas descarta o card da pilha.
                // A exclusão de fato fica no menu de long press ("Expurgar da Fenda").
                onSwipeLeft: function (card, id) {},
                onSwipeUp: function (card, id) { window.location.href = 'comentarios-post.php?id=' + encodeURIComponent(id) + '#fofocar'; },
                onLongPress: function (card, id, isOwner) { if (typeof window.mostrarMenuAcoes === 'function') window.mostrarMenuAcoes(id, isOwner, card); },
                onBeforeLongPress: function (card, id) { if (typeof window.forcarParadaSwipe === 'function') window.forcarParadaSwipe(); },
                onPauseMedia: function (card) { if (typeof window.pausarVideosGifDoCard === 'function') window.pausarVideosGifDoCard(card); },
                onResumeMedia: function (card) { if (typeof window.retomarVideosGifDoCard === 'function') window.retomarVideosGifDoCard(card); },
                onCardRemoved: function () { if (typeof window.abastecerPilhaFenda === 'function') window.abastecerPilhaFenda(); }
            },
            accessibility: {
                labels: {
                    right: 'Curtir',
                    left: function (card) {
                        var isOwner = card && (card.getAttribute('data-owner') === 'true' || card.dataset.owner === 'true');
                        return isOwner ? 'Remover da pilha' : 'Descartar';
                    },
                    up: 'Comentar',
                    menu: 'Abrir menu de ações',
                    voice: 'Comandos de voz'
                }
            },
            voice: { enabled: true, lang: 'pt-BR' }
        };
        return deepMerge(preset, userOverrides);
    };

    TranslateL.presets.balanga = function (userOverrides) {
        var preset = {
            modeClass: 'modo-tinder-ativo', bodyDraggingClass: 'bt-arrastando', dragClass: 'translate-l-dragging', transitionClass: 'translate-l-transition', longPressClass: 'translate-l-long-press',
            feedbackSelectors: { right: '.bt-feedback.bt-feedback-direita', left: '.bt-feedback.bt-feedback-esquerda', up: '.bt-feedback.bt-feedback-cima' }, feedbackPosition: 'viewport',
            upSwipeBehavior: 'swipe',
            hooks: {
                onSwipeRight: function (card, id) { if (typeof window.enviarRespostaEvento === 'function') window.enviarRespostaEvento(id, 'vou', card); else console.warn('enviarRespostaEvento não exposto.'); },
                onSwipeLeft: function (card, id) { if (typeof window.enviarRespostaEvento === 'function') window.enviarRespostaEvento(id, 'nao_vou', card); },
                onSwipeUp: function (card, id) { if (typeof window.enviarRespostaEvento === 'function') window.enviarRespostaEvento(id, 'talvez', card); },
                onBeforeLongPress: function (card, id) { if (typeof window.forcarParadaSwipe === 'function') window.forcarParadaSwipe(); },
                onCardRemoved: function () { if (typeof window.btAbastecerPilha === 'function') window.btAbastecerPilha(); }
            },
            accessibility: { labels: { right: 'Vou', left: 'Não vou', up: 'Talvez', menu: 'Abrir menu do evento', voice: 'Comandos de voz' } },
            voice: {
                enabled: true,
                lang: 'pt-BR',
                commands: {
                    right: ['vou', 'vou sim', 'eu vou', 'confirmar presenca', 'confirmar presença'],
                    left: ['nao vou', 'não vou', 'nao posso', 'não posso', 'nao irei', 'não irei'],
                    up: ['talvez', 'talvez eu va', 'talvez eu vá', 'incerto'],
                    menu: ['menu', 'opcoes', 'opções', 'acoes', 'ações', 'segurar', 'long press', 'mais opcoes', 'mais opções', 'abrir menu', 'abrir opcoes' , 'abrir opções']
                }
            }
        };
        return deepMerge(preset, userOverrides);
    };

    window.addEventListener('pointermove', onWindowPointerMove, { passive: false });
    window.addEventListener('pointerup', onWindowPointerUp);
    window.addEventListener('pointercancel', onWindowPointerUp);

    global.TranslateL = TranslateL;

    console.info('[translateL] v' + VERSION + ' carregado. Features:', 'pointer=' + HAS.pointerEvent, 'capture=' + HAS.pointerCapture, 'speechRec=' + HAS.speechRecognition, 'focusWithin=' + HAS.focusWithin, 'focusVisible=' + HAS.focusVisible);

})(window);