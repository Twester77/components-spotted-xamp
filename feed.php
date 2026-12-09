<?php
require_once __DIR__ . '/auth_check.php';
include_once __DIR__ . '/fenda_debug.php';

fenda_log('🟢 INÍCIO feed.php');

if (!isset($_SESSION['usuario_id'])) {
    fenda_log('🔴 REDIRECIONANDO para index.php (feed.php sem sessão)');
    header("Location: index.php");
    exit();
}

include 'includes/header.php';
include 'includes/navbar.php';
include 'includes/bolhas.php';
?>

<!-- 🔥 BARRA DE BUSCA GLOBAL (Fase 6) -->
<?php
$placeholder_busca = 'Buscar no feed...';
include 'includes/barra-busca.php';
?>

<!-- Adicionado aria-label para indicar que este bloco é uma barra de ferramentas de controle -->
<div class="controles-feed-topo" role="toolbar" aria-label="Controles do Feed">
    <button type="button" id="btn-abrir-filtros" class="btn-fenda-padrao" onclick="toggleFiltrosMobile()" aria-expanded="false" aria-controls="gaveta-filtros-swipe">
        <i class="fas fa-filter" aria-hidden="true"></i> CATEGORIAS
    </button>

    <div id="gaveta-filtros-swipe" class="filtros-wrapper-retratil" role="region" aria-label="Painel de Filtros por Categoria" aria-hidden="true">
        <?php include 'includes/filtros.php'; ?>
    </div>
</div>

<main class="main-fenda-total" id="conteudo-principal">
    <?php if ($ativar_modo_app): ?>
        <div class="feedback-swipe feedback-direita" aria-hidden="true">🩶 AMEI</div>
        <div class="feedback-swipe feedback-esquerda" aria-hidden="true">🗑️ DESCARTAR</div>
        <div class="feedback-swipe feedback-cima" aria-hidden="true">💬 COMENTAR</div>
    <?php endif; ?>
    <div class="container-feed" role="feed" aria-busy="false" aria-live="polite">
    </div>
</main>

<div class="container-load-more">
    <button id="btn-load-more" class="btn-fenda-padrao">Exibir Mais Resultados</button>
</div>

<?php if ($ativar_modo_app): ?>
    <!-- Integração Protocolo translateL (v0.2.3) -->
    <script src="<?= asset_versao('js/translateL-core.js') ?>"></script>
    <script src="<?= asset_versao('js/translateL-voice-controller.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset_versao('css/translatel.css') ?>">
<?php endif; ?>

<script>
    // ==================== MOTOR DE LAYOUT UNIVERSAL (HÍBRIDO) ====================
    function recalcFeedLayout() {
        if (!document.body.classList.contains('modo-swipe-ativo')) return;

        var vw = window.innerWidth;
        var vh = window.innerHeight;
        var isLandscape = vw > vh;

        var larguraDisponivel = Math.max(1, vw - 24);
        var larguraAlvo = isLandscape ?
            Math.min(vw * 0.82, 800) :
            Math.min(vw * 0.68, 390);
        var larguraMinima = isLandscape ? 280 : 250;
        var cardWidth = Math.round(Math.min(larguraDisponivel, Math.max(larguraMinima, larguraAlvo)));

        var maxCardHeight = isLandscape ? Math.round(Math.min(vh * 0.85, 550)) : Math.round(Math.min(vh * 0.92, 700));

        var cardPadding = Math.round(Math.min(32, Math.max(12, cardWidth * 0.05)));
        var fontSize = Math.max(0.9, Math.min(cardWidth / 230, 1.5));
        var fontSizeUser = Math.max(0.7, Math.min(cardWidth / 600, 0.95));
        var fontSizeCategory = Math.max(0.85, Math.min(cardWidth / 480, 1.4));
        var textMaxHeight = Math.round(Math.max(80, cardWidth * 0.25));
        var avatarSize = Math.round(Math.max(38, Math.min(cardWidth * 0.12, 56)));
        var innerDynamicHeight = Math.round(maxCardHeight * 0.55);

        var root = document.documentElement;
        root.style.setProperty('--card-width', cardWidth + 'px');
        root.style.setProperty('--card-padding', cardPadding + 'px');
        root.style.setProperty('--card-font-size', fontSize + 'rem');
        root.style.setProperty('--text-max-height', textMaxHeight + 'px');
        root.style.setProperty('--card-max-height', maxCardHeight + 'px');
        root.style.setProperty('--avatar-size', avatarSize + 'px');
        root.style.setProperty('--img-bg', isLandscape ? '#000' : 'transparent');
        root.style.setProperty('--img-fit', isLandscape ? 'contain' : 'cover');
        root.style.setProperty('--user-info-font-size', fontSizeUser + 'rem');
        root.style.setProperty('--category-icon-font-size', fontSizeCategory + 'rem');
        root.style.setProperty('--img-max-height', isLandscape ? innerDynamicHeight + 'px' : 'none');
        root.style.setProperty('--inner-dynamic-height', innerDynamicHeight + 'px');
    }

    var layoutTimeout;

    function debounceLayout() {
        clearTimeout(layoutTimeout);
        layoutTimeout = setTimeout(recalcFeedLayout, 120);
    }

    window.addEventListener('load', recalcFeedLayout);
    window.addEventListener('resize', debounceLayout);
    window.addEventListener('orientationchange', debounceLayout);

    function reforcarLayoutNosCards() {
        recalcFeedLayout();
    }

    // ==================== DECLARAÇÃO GLOBAL ====================
    window._modalAberto = false;

    // ================================================================
    //  🔥 NOVO POPUP DE REAÇÕES RÁPIDAS (LONG PRESS) – COM FOCUS TRAP
    // ================================================================

    (function injectPopupStyles() {
        if (document.getElementById('fenda-reaction-styles')) return;
        const style = document.createElement('style');
        style.id = 'fenda-reaction-styles';
        style.textContent = `
            .reactions-popup-overlay {
                position: fixed;
                inset: 0; /* substitui top/left/width/height com mais segurança */
                background: rgba(0, 0, 0, 0.35);
                -webkit-backdrop-filter: blur(3px); backdrop-filter: blur(3px);
                padding: 16px; 
                padding: clamp(12px, 1.5vw, 18px);
                z-index: 30000; display: none; justify-content: center;
                justify-content: safe center;
                 /* 🔥 SOLUÇÃO PARA LANDSCAPE E MOBILE: */
                overflow-y: auto;
                overscroll-behavior: contain; /* impede o feed de trás de rolar junto */
                touch-action: pan-y;          /* garante rolagem vertical imediata */ 
                font-family: 'Inter', system-ui, sans-serif;
            }
            .reactions-popup-overlay.active { display: flex; }
            .reactions-popup-card {
                background: rgba(20, 20, 32, 0.95); border: 1px solid rgba(255, 188, 0, 0.3);
                border-radius: 24px; padding: 20px 16px 18px 16px; max-width: 500px; width: 100%;
                box-shadow: 0 12px 25px rgba(0, 0, 0, 0.7); transform: scale(0.95) translateY(10px);
                animation: popIn 0.25s cubic-bezier(0.34, 1.56, 0.64, 1) forwards;
                -webkit-user-select:none; -moz-user-select:none;
                user-select: none; /* 🔥 CENTRALIZA SEM CORTAR O TOPO NO SCROLL: */
                margin: auto;
                margin-inline: auto;
                touch-action: manipulation; position: relative;
            }
            .reactions-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 6px; margin-bottom: 10px; }
            .reaction-emoji {
                font-size: clamp(1.1rem, 3vw, 1.65rem); padding: 4px 2px; text-align: center;
                border-radius: 16px; cursor: pointer; transition: all 0.15s ease;
                background: rgba(255, 255, 255, 0.03); border: 2px solid transparent; line-height: 1.4;
            }
            .reaction-emoji:hover { background: rgba(255, 255, 255, 0.10); transform: scale(1.12); }
            .reaction-emoji:focus-visible { outline: 2px solid #ffbc00; background: rgba(255, 188, 0, 0.15); border-color: #ffbc00; }
            .reactions-divider { border: none; border-top: 1px solid rgba(255, 255, 255, 0.06); margin: 8px 0 12px 0; }
            .reactions-actions { display: flex; flex-direction: column; gap: 4px; }
            .reactions-actions .action-btn {
                background: rgba(255, 255, 255, 0.03); border: none; border-radius: 60px;
                padding: 8px 14px; min-height: 40px; color: rgba(255, 255, 255, 0.6);
                font-size: 0.9rem; font-weight: 500; cursor: pointer; transition: 0.2s;
                display: flex; align-items: center; justify-content: center; width: 100%; font-family: inherit;
            }
            .reactions-actions .action-btn:hover, .reactions-actions .action-btn:focus-visible { background: rgba(255, 255, 255, 0.06); color: #fff; outline: 2px solid #ffbc00; }
            .reactions-actions .action-btn.danger { color: rgba(255, 100, 100, 0.6); }
            .reactions-actions .action-btn.danger:hover, .reactions-actions .action-btn.danger:focus-visible { background: rgba(255, 50, 50, 0.18); color: #ff6b6b; }
            .reactions-actions .action-btn.primary { color: #6af; }
            .reactions-actions .action-btn.primary:hover, .reactions-actions .action-btn.primary:focus-visible { background: rgba(0, 150, 255, 0.12); color: #8bf; }
            .reactions-actions .action-btn.bookmark { color: #f0c27f; }
            .reactions-actions .action-btn.bookmark:hover, .reactions-actions .action-btn.bookmark:focus-visible { background: rgba(255, 188, 0, 0.08); color: #ffbc00; }
            .plus-one-anim { position: fixed; pointer-events: none; z-index: 30001; font-size: 2.3rem; font-weight: 800; text-shadow: 0 4px 20px rgba(0, 0, 0, 0.5); animation: floatUp 0.9s ease-out forwards; }
            @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
            @keyframes popIn { to { transform: scale(1) translateY(0); } }
            @keyframes floatUp { 0% { opacity: 1; transform: translateY(0) scale(1); } 100% { opacity: 0; transform: translateY(-100px) scale(1.3); } }
            @media (max-width: 360px) {
                .reactions-popup-card { max-width: 300px; padding: 14px 10px 12px 10px; border-radius: 14px; }
                .reactions-grid { grid-template-columns: repeat(4, 1fr); grid-template-rows: auto auto; gap: 2px; max-width: 260px; margin: 0 auto 12px auto; }
                .reaction-emoji { font-size: clamp(1rem, 4vw, 1.4rem); padding: 4px 1px; border-radius: 12px; }
                .reactions-actions .action-btn { font-size: 0.75rem; padding: 5px 8px; margin-top:5px; }
            }
            @media (max-width: 480px) {
                .reactions-popup-card { padding: 16px 12px 14px 12px; border-radius: 18px; }
                .reaction-emoji { font-size: clamp(1.1rem, 4vw, 1.6rem); padding: 4px 1px; }
                .plus-one-anim { font-size: 1.8rem; }
            }
        `;
        document.head.appendChild(style);
    })();

    window.mostrarMenuAcoes = function(postId, isOwner, cardElement) {
        if (window._activeModal) return;
        window._modalAberto = true;
        const targetCard = cardElement || null;
        const previouslyFocused = document.activeElement;

        let auraColor = '#ffbc00';
        if (targetCard) {
            const computed = getComputedStyle(targetCard);
            auraColor = computed.getPropertyValue('--aura-color') || computed.borderColor || '#ffbc00';
        }
        if (window.FendaConfig && window.FendaConfig.auraColor) {
            auraColor = window.FendaConfig.auraColor;
        }

        const REACTIONS = {
            'amei': '💖',
            'perplecto': '😲',
            'haha': '😂',
            'ranco': '🙄',
            'forca': '🫂',
            'triste': '😢',
            'tendi-nada': '🤔'
        };

        const overlay = document.createElement('div');
        overlay.className = 'reactions-popup-overlay active';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-label', 'Menu de ações do post');

        const popup = document.createElement('div');
        popup.className = 'reactions-popup-card';
        popup.setAttribute('tabindex', '-1');

        const grid = document.createElement('div');
        grid.className = 'reactions-grid';

        Object.entries(REACTIONS).forEach(([tipo, emoji]) => {
            const btn = document.createElement('div');
            btn.className = 'reaction-emoji';
            btn.setAttribute('tabindex', '0');
            btn.setAttribute('role', 'button');
            btn.setAttribute('aria-label', 'Reagir com ' + emoji);
            btn.textContent = emoji;
            btn.dataset.reaction = tipo;

            const triggerReaction = function(e) {
                e.stopPropagation();
                fecharPopup();
                if (typeof window.enviarReacao === 'function') window.enviarReacao(postId, tipo);
                criarAnimacaoMaisUm(emoji, targetCard, auraColor);
                if (navigator.vibrate) navigator.vibrate(20);
            };

            btn.addEventListener('click', triggerReaction);
            btn.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    triggerReaction(e);
                }
            });
            grid.appendChild(btn);
        });

        const divider = document.createElement('hr');
        divider.className = 'reactions-divider';

        const actions = document.createElement('div');
        actions.className = 'reactions-actions';

        const criarBtn = (html, classe, cb) => {
            const btn = document.createElement('button');
            btn.className = 'action-btn ' + classe;
            btn.innerHTML = html;
            btn.addEventListener('click', cb);
            actions.appendChild(btn);
        };

        criarBtn(' Ver mais detalhes', 'primary', function(e) {
            e.stopPropagation();
            fecharPopup();
            if (typeof window.abrirLightbox === 'function') window.abrirLightbox(postId);
        });

        criarBtn(' Ler Depois', 'bookmark', function(e) {
            e.stopPropagation();
            fecharPopup();
            if (typeof window.exibirToast === 'function') window.exibirToast('Salvar posts para ler depois estará disponível em breve.', 'info');
            else alert('Salvar posts para ler depois estará disponível em breve.');
        });

        if (isOwner) {
            criarBtn(' Expurgar da Fenda', 'danger', function(e) {
                e.stopPropagation();
                fecharPopup();
                if (typeof window.confirmarExclusao === 'function') window.confirmarExclusao(postId);
                else alert('Erro de segurança. Recarregue a página e tente novamente.');
            });
        } else {
            criarBtn(' Denunciar (em breve)', 'danger', function(e) {
                e.stopPropagation();
                fecharPopup();
                if (typeof window.exibirToast === 'function') window.exibirToast('A denúncia de posts ainda não está disponível.', 'info');
                else alert('A denúncia de posts ainda não está disponível.');
            });
        }

        criarBtn('✖️ Voltar ao Feed', '', fecharPopup);

        popup.appendChild(grid);
        popup.appendChild(divider);
        popup.appendChild(actions);
        overlay.appendChild(popup);
        document.body.appendChild(overlay);

        // 🔥 Adiciona a classe para desligar o blur dos cards
        document.body.classList.add('menu-aberto');

        // Focus Trap
        setTimeout(() => {
            const focusable = popup.querySelectorAll('button, [role="button"], [tabindex="0"]');
            if (focusable.length > 0) focusable[0].focus();
        }, 50);

        function fecharPopup() {
            if (overlay.parentNode) overlay.remove();
            window._modalAberto = false;
            window._activeModal = null;

            // 🔥 Remove a classe para restaurar o blur
            document.body.classList.remove('menu-aberto');

            if (targetCard && targetCard.classList) {
                targetCard.classList.remove('card-long-press-active');
                if (window.TranslateL) TranslateL.clearLongPress(targetCard);
            }
            document.removeEventListener('keydown', trapFocus);
            if (previouslyFocused && previouslyFocused.focus) {
                previouslyFocused.focus();
            }
        }

        overlay.addEventListener('click', function(e) {
            if (e.target === overlay) fecharPopup();
        });

        // Lógica de Focus Trap
        function trapFocus(e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                fecharPopup();
                return;
            }
            if (e.key !== 'Tab') return;

            const focusable = Array.from(popup.querySelectorAll('button, [role="button"], [tabindex="0"]'));
            if (focusable.length === 0) return;

            const first = focusable[0];
            const last = focusable[focusable.length - 1];

            if (e.shiftKey) {
                if (document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                }
            } else {
                if (document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        }

        document.addEventListener('keydown', trapFocus);

        window._activeModal = overlay;
        if (navigator.vibrate) navigator.vibrate(30);
    };

    // ==================== ANIMAÇÃO "+1" ====================
    function criarAnimacaoMaisUm(emoji, cardElement, auraColor) {
        if (!cardElement) return;
        const rect = cardElement.getBoundingClientRect();
        const x = rect.left + rect.width / 2;
        const y = rect.top + 20;
        const anterior = document.querySelector('.plus-one-anim');
        if (anterior) anterior.remove();
        const el = document.createElement('div');
        el.className = 'plus-one-anim';
        el.textContent = '+1 ' + emoji;
        el.style.left = (x - 30) + 'px';
        el.style.top = (y - 30) + 'px';
        el.style.color = auraColor;
        el.style.textShadow = `0 0 30px ${auraColor}55, 0 4px 20px rgba(0,0,0,0.5)`;
        document.body.appendChild(el);
        el.addEventListener('animationend', () => el.remove());
        setTimeout(() => {
            if (el.parentNode) el.remove();
        }, 1500);
    }

    // ==================== LONG PRESS NO MODO GRID ====================
    function initGridLongPress() {
        let timer = null,
            pressedCard = null,
            startX = 0,
            startY = 0;
        const MOVE_THRESHOLD = 10;

        function onPointerDown(e) {
            if (window._modalAberto || document.body.classList.contains('modo-swipe-ativo')) return;
            const card = e.target.closest('.spotted-card');
            if (!card || e.target.closest('button, a, input, textarea, select, .reacoes-popup, .reacao-wrapper')) return;
            e.preventDefault();
            pressedCard = card;
            startX = e.clientX;
            startY = e.clientY;
            timer = setTimeout(() => {
                if (pressedCard) {
                    const postId = pressedCard.dataset.id;
                    const isOwner = pressedCard.classList.contains('post-admin-gold');
                    if (postId) window.mostrarMenuAcoes(postId, isOwner, pressedCard);
                    cleanup();
                }
            }, 300);
        }

        function onPointerMove(e) {
            if (!pressedCard) return;
            const dx = Math.abs(e.clientX - startX);
            const dy = Math.abs(e.clientY - startY);
            if (dx > MOVE_THRESHOLD || dy > MOVE_THRESHOLD) cleanup();
        }

        function onPointerUp() {
            cleanup();
        }

        function cleanup() {
            if (timer) clearTimeout(timer);
            timer = null;
            pressedCard = null;
            startX = startY = 0;
        }
        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('pointermove', onPointerMove);
        document.addEventListener('pointerup', onPointerUp);
        document.addEventListener('pointercancel', onPointerUp);
    }

    // ==================== GERENCIAMENTO DO FEED (AJAX) ====================
    let offset = 0,
        loadingMore = false,
        currentCategoria = '',
        feedAcabou = false;
    const btnLoad = document.getElementById('btn-load-more');
    const feedContainer = document.querySelector('.container-feed');

    // v0.2.3 — vocabulário contextual da Fenda (deepMerge substitui arrays; manter defaults + extras).
    const presetFeedFenda = window.TranslateL ? TranslateL.presets.feed({
        voice: {
            commands: {
                right: [
                    'amei', 'curtir', 'like', 'gostei', 'direita', 'laiq', 'lik',
                    'coracao', 'coração', 'aprovar', 'aceitar'
                ],
                left: [
                    'descartar', 'passar', 'proximo', 'próximo', 'nao', 'não',
                    'esquerda', 'now', 'nou', 'no', 'not',
                    'remover', 'tirar', 'excluir',
                    'remover da pilha', 'tirar da pilha'
                ],
                up: [
                    'comentar', 'fofocar', 'abrir comentarios', 'abrir comentários',
                    'ver comentarios', 'ver comentários',
                    'cima', 'acima', 'sima', 'cimah'
                ],
                menu: [
                    'menu', 'opcoes', 'opções', 'acoes', 'ações', 'segurar', 'long press',
                    'mais opcoes', 'mais opções',
                    'expurgar'
                ]
            }
        }
    }) : null;

    function carregarFeedGeral(reset = false) {
        if (loadingMore) return;
        loadingMore = true;
        if (reset) {
            offset = 0;
            feedAcabou = false;
            if (feedContainer) feedContainer.innerHTML = '';
            if (btnLoad) {
                btnLoad.disabled = false;
                btnLoad.innerText = "Exibir Mais Resultados";
                btnLoad.style.display = 'inline-block';
            }
        }
        if (feedContainer) feedContainer.setAttribute('aria-busy', 'true');
        if (btnLoad) btnLoad.disabled = true;

        const urlParams = new URLSearchParams(window.location.search);
        const categoria = urlParams.get('categoria') || '';
        const busca = urlParams.get('q') || '';
        currentCategoria = categoria;

        fetch(`motor-feed.php?offset=${offset}&categoria=${categoria}&q=${encodeURIComponent(busca)}&tipo=geral`)
            .then(response => response.text())
            .then(data => {
                if (data.trim() === "FIM_DADOS") {
                    feedAcabou = true;
                    // 🔥 FIX: Verifica se o container está vazio, e não o offset
                    if (feedContainer && feedContainer.querySelectorAll('.spotted-card').length === 0) {
                        if (document.body.classList.contains('modo-swipe-ativo')) {
                            feedContainer.innerHTML = '';
                            exibirRadar();
                        } else {
                            feedContainer.innerHTML = "<p style='text-align:center; color:#ccc; font-size:clamp(0.85rem, 2.5vw, 1.3rem)'>Nenhum post encontrado.</p>";
                        }
                    }
                    if (btnLoad) {
                        btnLoad.innerText = "FIM DO FEED";
                        btnLoad.disabled = true;
                    }
                } else {
                    feedAcabou = false;
                    if (feedContainer) {
                        const qtdAntes = feedContainer.children.length;
                        if (offset === 0) feedContainer.innerHTML = '';
                        feedContainer.insertAdjacentHTML('beforeend', data);

                        if (typeof window.inicializarVideosGifFeed === 'function') window.inicializarVideosGifFeed(feedContainer);
                        if (window.TranslateL) TranslateL.rebind(feedContainer, presetFeedFenda);
                        if (typeof configurarPosts === 'function' && !document.body.classList.contains('modo-swipe-ativo')) configurarPosts();

                        const novosCards = Array.from(feedContainer.children).slice(qtdAntes);
                        const isSwipe = document.body.classList.contains('modo-swipe-ativo');
                        novosCards.forEach((card, idx) => {
                            if (isSwipe) {
                                card.classList.add('swipe-distribuicao');
                                card.style.animationDelay = `${Math.min(idx * 0.12, 0.6)}s`;
                                card.addEventListener('animationend', () => {
                                    card.classList.remove('swipe-distribuicao');
                                    card.style.animationDelay = '';
                                }, {
                                    once: true
                                });
                            } else {
                                card.classList.add('grid-card-entrada');
                                card.style.animationDelay = `${Math.min(idx * 0.05, 0.4)}s`;
                                card.addEventListener('animationend', () => {
                                    card.classList.remove('grid-card-entrada');
                                    card.style.animationDelay = '';
                                }, {
                                    once: true
                                });
                            }
                        });

                        if (isSwipe && feedContainer && !feedContainer.classList.contains('feed-empilhado')) feedContainer.classList.add('feed-empilhado');
                        setTimeout(() => {
                            if (typeof reforcarLayoutNosCards === 'function') reforcarLayoutNosCards();
                        }, 50);
                    }
                    offset += 10;
                    if (btnLoad) btnLoad.disabled = false;
                }
                if (feedContainer) feedContainer.setAttribute('aria-busy', 'false');
            })
            .catch(err => {
                console.error("[AJAX] Erro no feed:", err);
                if (btnLoad) btnLoad.disabled = false;
            })
            .finally(() => {
                loadingMore = false;
                if (feedContainer) feedContainer.setAttribute('aria-busy', 'false');
                if (btnLoad && !document.body.classList.contains('modo-swipe-ativo') && btnLoad.innerText !== "FIM DO FEED") btnLoad.disabled = false;
            });
    }

    function exibirRadar() {
        if (!document.body.classList.contains('modo-swipe-ativo') || feedContainer.querySelector('.fim-dos-cards-vibe')) return;
        feedContainer.insertAdjacentHTML('beforeend', `
            <div class="fim-dos-cards-vibe">
                <i class="fas fa-ghost" style="display:block;"></i>
                <strong>A Fenda foi Limpa!</strong>
                <p>Você leu tudo por aqui ou o feed chegou ao fim.</p>
                <button onclick="window.reiniciarPilhaFenda()" class="btn-fenda-padrao" style=" cursor:pointer; font-weight:bold;">
                    <i class="fas fa-sync-alt" style="margin-right:10px;"></i> RADAR DE MARACUTAIA
                </button>
            </div>
        `);
    }

    if (btnLoad) {
        btnLoad.addEventListener('click', function(e) {
            e.preventDefault();
            if (document.body.classList.contains('modo-swipe-ativo') || loadingMore) return;
            carregarFeedGeral(false);
        });
    }

    document.addEventListener('click', function(e) {
        const btnReagir = e.target.closest('.btn-reagir');
        if (btnReagir) {
            e.stopPropagation();
            const wrapper = btnReagir.closest('.reacao-wrapper');
            document.querySelectorAll('.reacao-wrapper.popup-ativo').forEach(w => {
                if (w !== wrapper) w.classList.remove('popup-ativo');
            });
            wrapper.classList.toggle('popup-ativo');
            return;
        }
        if (e.target.closest('.reacoes-popup')) return;
        document.querySelectorAll('.reacao-wrapper.popup-ativo').forEach(w => w.classList.remove('popup-ativo'));
    });

    let radarBloqueado = false;

    window.abastecerPilhaFenda = function() {
        if (!feedContainer || !document.body.classList.contains('modo-swipe-ativo')) return;
        if (!feedAcabou) {
            if (feedContainer.querySelectorAll('.spotted-card').length <= 4 && btnLoad && !btnLoad.disabled && !loadingMore) carregarFeedGeral(false);
            return;
        }
        if (feedContainer.querySelectorAll('.spotted-card').length === 0) exibirRadar();
    };

    window.reiniciarPilhaFenda = function() {
        if (radarBloqueado) return;
        radarBloqueado = true;
        if (typeof window.fecharLightbox === 'function') window.fecharLightbox();
        offset = 0;
        feedAcabou = false;
        if (feedContainer) {
            const radarExistente = feedContainer.querySelector('.fim-dos-cards-vibe');
            if (radarExistente) radarExistente.remove();
            feedContainer.innerHTML = `<div style="text-align:center; padding:40px; color:#ff8c00;"><i class="fas fa-sync-alt fa-spin" style="font-size:2rem; margin-bottom:10px;"></i><p style="color:#fff;">Escaneando novas maracutaias...</p></div>`;
        }
        if (btnLoad) {
            btnLoad.disabled = false;
            btnLoad.innerText = "Exibir Mais Resultados";
            btnLoad.style.display = 'inline-block';
        }
        carregarFeedGeral(true);
        setTimeout(() => {
            radarBloqueado = false;
        }, 1500);
    };

    const observerModoSwipe = new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
            if (mutation.attributeName === 'class') {
                if (!document.body.classList.contains('modo-swipe-ativo')) {
                    if (typeof configurarPosts === 'function') configurarPosts();
                }
            }
        });
    });
    observerModoSwipe.observe(document.body, {
        attributes: true,
        attributeFilter: ['class']
    });

    // ==================== INICIALIZAÇÃO ====================
    initGridLongPress();
    carregarFeedGeral(false);

    document.addEventListener('DOMContentLoaded', function () {
        if (!window.TranslateLVoiceController) return;
        var containerFeed = feedContainer || document.querySelector('.container-feed');
        if (!containerFeed) return;

        window._fendaVoiceCtrl = new TranslateLVoiceController({
            container: containerFeed,
            preset: presetFeedFenda,
            reloadAliases: [
                'recarregar', 'atualizar', 'mais', 'mais cards', 'novos cards',
                'carregar mais', 'buscar mais', 'recarregar pilha', 'reload',
                'dar reload', 'confirmar reload', 'reempilhar', 'encher pilha',
                'encher a pilha', 'radar de maracutaia'
            ],
            disarmAliases: [
                'desativar voz', 'parar navegacao', 'parar navegação',
                'parar navegacal', 'parar navegacau',
                'desligar microfone', 'fechar microfone'
            ],
            inactivityMs: 15000
        });
        window._fendaVoiceCtrl.attach();
    });
</script>

<?php include 'includes/footer.php'; ?>