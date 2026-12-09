// ==================== INTEGRAÇÃO COM GIPHY API (GIFs e Stickers) ====================
(function() {
    'use strict';

    const GIPHY_API_KEY = 'lGufKJv8wtztDnSovFTMFHhcJm1kofhL';
    const ENDPOINTS = {
        gifs: 'https://api.giphy.com/v1/gifs/search',
        stickers: 'https://api.giphy.com/v1/stickers/search'
    };
    const CONFIG = {
        limit: 20,
        debounceMs: 500,
        rating: 'g'
    };

    let activeModal = null;
    let currentTab = 'gifs';
    let searchInput = null;
    let resultsContainer = null;
    let debounceTimer = null;
    let gifTargetInputId = 'hidden-gif-url';
    let isSelecting = false;
    let triggerAnterior = null;
    let giphyKeyHandler = null;
    let giphyFocusHandler = null;

    window.setGiphyTarget = function(targetId) {
        gifTargetInputId = targetId;
    };

    // ============================================================
    // MODAL DO GIPHY
    // ============================================================
    function obterFocaveisModal(modal) {
        const seletor = 'button:not([disabled]), input:not([disabled]), [role="button"][tabindex="0"]';
        return Array.from(modal.querySelectorAll(seletor)).filter((element) => {
            const style = window.getComputedStyle(element);
            return style.display !== 'none' && style.visibility !== 'hidden';
        });
    }

    function criarModal() {
        if (activeModal) return activeModal;

        const overlay = document.createElement('div');
        overlay.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            z-index: 1000010;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, system-ui, sans-serif;
        `;

        const modal = document.createElement('div');
        modal.id = 'modal-giphy-fenda';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'titulo-modal-giphy');
        modal.style.cssText = `
            background: rgba(36, 36, 58, 0.45);
            border-radius: 24px;
            width: 85%;
            max-width: 650px;
            max-height: 85vh;
            -webkit-backdrop-filter: blur(1px);
            backdrop-filter: blur(1px);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            border: 1px solid rgba(255, 140, 0, 0.5);
            box-shadow: 0 10px 25px rgba(0,0,0,0.4);
        `;

        // Cabeçalho
        const header = document.createElement('div');
        header.style.cssText = `
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 14px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        `;
        const title = document.createElement('h3');
        title.id = 'titulo-modal-giphy';
        title.textContent = 'Escolha um GIF ou Sticker';
        title.style.cssText = 'margin:0; color:#fff; font-size:1.2rem;';
        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.innerHTML = '<span aria-hidden="true">✖</span>';
        closeBtn.setAttribute('aria-label', 'Fechar seletor de GIFs');
        closeBtn.style.cssText = `
            background: none;
            border: none;
            color: #fff;
            font-size: 1.4rem;
            cursor: pointer;
            padding: 0 8px;
        `;
        closeBtn.onclick = fecharModal;
        header.appendChild(title);
        header.appendChild(closeBtn);

        // Abas
        const tabs = document.createElement('div');
        tabs.style.cssText = `
            display: flex;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        `;
        const tabGifs = document.createElement('button');
        tabGifs.type = 'button';
        tabGifs.textContent = 'GIFs';
        tabGifs.style.cssText = `
            flex: 1;
            background: none;
            border: none;
            padding: 12px;
            color: #fff;
            cursor: pointer;
            transition: 0.3s;
            font-weight: bold;
        `;
        const tabStickers = document.createElement('button');
        tabStickers.type = 'button';
        tabStickers.textContent = 'Stickers';
        tabStickers.style.cssText = `
            flex: 1;
            background: none;
            border: none;
            padding: 12px;
            color: #fff;
            cursor: pointer;
            transition: 0.2s;
            font-weight: bold;
        `;

        function setActiveTab(active) {
            tabGifs.style.background = active === 'gifs' ? 'rgba(255,140,0,0.3)' : 'none';
            tabGifs.style.borderBottom = active === 'gifs' ? '2px solid #ff8c00' : 'none';
            tabStickers.style.background = active === 'stickers' ? 'rgba(255,140,0,0.3)' : 'none';
            tabStickers.style.borderBottom = active === 'stickers' ? '2px solid #ff8c00' : 'none';
        }
        setActiveTab('gifs');

        tabGifs.onclick = () => {
            currentTab = 'gifs';
            setActiveTab('gifs');
            realizarBusca();
        };
        tabStickers.onclick = () => {
            currentTab = 'stickers';
            setActiveTab('stickers');
            realizarBusca();
        };
        tabs.appendChild(tabGifs);
        tabs.appendChild(tabStickers);

        // Barra de busca
        const searchBar = document.createElement('div');
        searchBar.style.cssText = 'padding: 10px;';
        searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.placeholder = 'Buscar...';
        searchInput.setAttribute('aria-label', 'Buscar GIFs ou stickers');
        searchInput.style.cssText = `
            width: 100%;
            padding: 10px 16px;
            background: rgba(255,255,255,0.1);
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: 40px;
            color: #fff;
            font-size: 1rem;
            outline: none;
        `;
        searchInput.addEventListener('input', () => {
            if (debounceTimer) clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => realizarBusca(), CONFIG.debounceMs);
        });
        searchBar.appendChild(searchInput);

        // Container dos resultados
        resultsContainer = document.createElement('div');
        resultsContainer.style.cssText = `
            overflow-y: auto;
            padding: 8px;
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
            gap: 10px;
            max-height: 40vh;
        `;

        modal.appendChild(header);
        modal.appendChild(tabs);
        modal.appendChild(searchBar);
        modal.appendChild(resultsContainer);
        overlay.appendChild(modal);

        document.body.appendChild(overlay);
        activeModal = overlay;

        giphyKeyHandler = (event) => {
            if (event.target instanceof Element && event.target.closest('.translate-l-fallback')) return;
            if (!activeModal) return;

            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                event.stopImmediatePropagation();
                fecharModal();
                return;
            }

            if (event.key !== 'Tab') return;
            const focaveis = obterFocaveisModal(modal);
            if (!focaveis.length) {
                event.preventDefault();
                searchInput.focus();
                return;
            }
            const primeiro = focaveis[0];
            const ultimo = focaveis[focaveis.length - 1];
            if (event.shiftKey && (document.activeElement === primeiro || !modal.contains(document.activeElement))) {
                event.preventDefault();
                ultimo.focus();
            } else if (!event.shiftKey && (document.activeElement === ultimo || !modal.contains(document.activeElement))) {
                event.preventDefault();
                primeiro.focus();
            }
        };
        giphyFocusHandler = (event) => {
            if (event.target instanceof Element && event.target.closest('.translate-l-fallback')) return;
            if (activeModal && !activeModal.contains(event.target) && searchInput) searchInput.focus();
        };
        document.addEventListener('keydown', giphyKeyHandler, true);
        document.addEventListener('focusin', giphyFocusHandler, true);

        realizarBusca();
        return overlay;
    }

    // ============================================================
    // BUSCA E RENDERIZAÇÃO
    // ============================================================
    async function realizarBusca() {
        if (!resultsContainer) return;
        const query = searchInput.value.trim();
        const endpoint = currentTab === 'gifs' ? ENDPOINTS.gifs : ENDPOINTS.stickers;

        let url = `${endpoint}?api_key=${GIPHY_API_KEY}&limit=${CONFIG.limit}&rating=${CONFIG.rating}`;
        if (query) {
            url += `&q=${encodeURIComponent(query)}`;
        } else {
            url = `${currentTab === 'gifs' ? 'https://api.giphy.com/v1/gifs/trending' : 'https://api.giphy.com/v1/stickers/trending'}?api_key=${GIPHY_API_KEY}&limit=${CONFIG.limit}&rating=${CONFIG.rating}`;
        }

        resultsContainer.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:40px; color:#aaa;">Carregando...</div>';

        try {
            const response = await fetch(url);
            const data = await response.json();
            if (data.data && data.data.length) {
                mostrarResultados(data.data);
            } else {
                resultsContainer.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:40px; color:#aaa;">Nenhum resultado encontrado.</div>';
            }
        } catch (err) {
            console.error('Erro ao buscar GIFs:', err);
            resultsContainer.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:40px; color:#aaa;">Erro ao carregar. Tente novamente.</div>';
        }
    }

    /* COPILOT – 2026-11-03: conserva poster, fallback GIF e variantes de vídeo da Giphy. */
    function mostrarResultados(gifs) {
        resultsContainer.innerHTML = '';
        gifs.forEach(gif => {
            const imagemGif = gif.images.fixed_height_downsampled?.url
                ? gif.images.fixed_height_downsampled
                : gif.images.original;
            const imgUrl = imagemGif?.url;
            if (!imgUrl) return;
            const imagemVideo = gif.images.fixed_height || gif.images.original;
            const mp4Url = imagemVideo?.mp4 || gif.images.original?.mp4 || null;
            const webmUrl = imagemVideo?.webm || gif.images.original?.webm || null;
            const posterUrl = gif.images.fixed_height_still?.url
                || gif.images.original_still?.url
                || imgUrl;
            const largura = Number(imagemGif.width);
            const altura = Number(imagemGif.height);
            const dimensoesValidas = Number.isInteger(largura) && Number.isInteger(altura)
                && largura > 0 && altura > 0 && largura <= 10000 && altura <= 10000;

            const item = document.createElement('div');
            const tituloAcessivel = (gif.title || gif.slug || '').trim();
            const tipoAcessivel = currentTab === 'stickers' ? 'Sticker' : 'GIF';
            const rotuloAcessivel = `${tipoAcessivel}${tituloAcessivel ? `: ${tituloAcessivel}` : ''}`;
            item.setAttribute('role', 'button');
            item.setAttribute('tabindex', '0');
            item.setAttribute('aria-label', rotuloAcessivel);
            item.style.cssText = `
                cursor: pointer;
                border-radius: 12px;
                overflow: hidden;
                align-content:center;
                transition: transform 0.2s;
                background: rgba(0,0,0,0.3);
            `;
            item.addEventListener('mouseenter', () => item.style.transform = 'scale(1.02)');
            item.addEventListener('mouseleave', () => item.style.transform = 'scale(1)');
            const selecionarEsteGif = () => selecionarGif(
                imgUrl,
                dimensoesValidas ? largura : null,
                dimensoesValidas ? altura : null,
                { mp4: mp4Url, webm: webmUrl, poster: posterUrl }
            );
            item.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                selecionarEsteGif();
            });
            item.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                event.stopPropagation();
                selecionarEsteGif();
            });

            const img = document.createElement('img');
            img.src = imgUrl;
            img.alt = rotuloAcessivel;
            img.style.cssText = 'width: 100%; height: auto; display: block;';
            if (dimensoesValidas) {
                img.width = largura;
                img.height = altura;
            }
            item.appendChild(img);
            resultsContainer.appendChild(item);
        });
    }

    // ============================================================
    // SELEÇÃO DO GIF – VERSÃO PURIFICADA (SEM CHAMADA GLOBAL)
    // ============================================================
    function selecionarGif(url, width, height, videos = {}) {
        if (isSelecting) {
            console.warn('[GIPHY] Seleção em andamento, ignorando clique duplicado.');
            return;
        }
        isSelecting = true;

        fecharModal();

        // 🔥 PASSO 1: Atualiza o hidden input específico
        const hiddenGif = document.getElementById(gifTargetInputId);
        if (hiddenGif) {
            hiddenGif.value = url;
            console.log(`[GIPHY] URL salva em #${gifTargetInputId}`);
        } else {
            console.warn(`[GIPHY] Input #${gifTargetInputId} não encontrado.`);
        }

        // 🔥 PASSO 2: Dispara evento customizado para que os ouvintes decidam o que fazer
        // NÃO chamamos mais window.adicionarGif aqui – cada formulário escuta e age.
        document.dispatchEvent(new CustomEvent('gifSelecionado', {
            detail: {
                url: url,
                targetId: gifTargetInputId,
                width: width,
                height: height,
                mp4: videos.mp4,
                webm: videos.webm,
                poster: videos.poster
            }
        }));

        // 🔥 PASSO 3: Foca no campo de texto (se houver)
        const alvoAtivo = document.getElementById(gifTargetInputId);
        const containerAlvo = alvoAtivo
            && (alvoAtivo.closest('.main-novo-post, .sessao-fofoca-focada') || alvoAtivo.closest('form'));
        const campoTextoAlvo = containerAlvo
            && containerAlvo.querySelector('.textarea-chat, #mensagem-vivo');
        const campoTexto = campoTextoAlvo
            || document.querySelector('.textarea-chat') ||
                           document.querySelector('#modal-postar-fenda textarea');
        if (campoTexto) campoTexto.focus();

        setTimeout(() => { isSelecting = false; }, 300);
    }

    function fecharModal() {
        if (activeModal) {
            document.removeEventListener('keydown', giphyKeyHandler, true);
            document.removeEventListener('focusin', giphyFocusHandler, true);
            giphyKeyHandler = null;
            giphyFocusHandler = null;
            if (debounceTimer) {
                clearTimeout(debounceTimer);
                debounceTimer = null;
            }
            activeModal.remove();
            activeModal = null;
            searchInput = null;
            resultsContainer = null;
            const focoRestaurado = (
                triggerAnterior &&
                triggerAnterior !== document.body &&
                document.body.contains(triggerAnterior) &&
                typeof triggerAnterior.focus === 'function'
            ) ? triggerAnterior : null;
            triggerAnterior = null;
            if (focoRestaurado) focoRestaurado.focus();
        }
    }

    window.abrirGiphyModal = function() {
        if (!activeModal) triggerAnterior = document.activeElement;
        criarModal();
        if (searchInput) searchInput.focus();
    };
})();