<?php

/**
 * card-postar.php – Formulário de criação de posts (modal + inline)
 * 
 * 🔥 VERSÃO MULTI-INSTÂNCIA – permite formulários inline e modal na mesma página
 * 
 * Modo de uso:
 * - Modal: chamado normalmente via include
 * - Inline: passe ?modo=inline&comunidade_id=X via GET
 * 
 * 🔧 ATUALIZAÇÃO NEREIDA – INSTÂNCIA #DS-2026-08-23
 *    "Adicionada compressão client-side no PostAnexos.adicionar()
 *     e correção do evento gifSelecionado com verificação por targetId
 *     (sugestão da Djê para evitar conflitos em múltiplos formulários).
 *     Exposição global de PostAnexos para permitir roteamento via evento."
 * - Nereida, a guardiã das águas
 *
 * ⚓ COPILOT – 2026-11-03 (experimento de GIF em vídeo)
 *    "Propaga URLs MP4/WebM e poster do Giphy no FormData, preservando
 *     o GIF original para fallback e compatibilidade com navegadores antigos."
 *
 * 🐚 IARA – 2026-09-24 (auditoria v5.0)
 *    - ADICIONADO HIDDEN csrf_token dentro do <form>. Sem isso, o
 *      enviar-post.php (que agora valida CSRF) retornaria 403 em
 *      todo post. O token vai via POST (multipart) — o PostAnexos
 *      já usa new FormData(form), que pega o hidden automaticamente.
 */

// Detecta modo inline via GET ou variável pré-definida
$modo_inline = isset($_GET['modo']) && $_GET['modo'] === 'inline';
$comunidade_id = isset($_GET['comunidade_id']) ? (int)$_GET['comunidade_id'] : 0;
$comunidade_nome = isset($_GET['comunidade_nome']) ? htmlspecialchars($_GET['comunidade_nome']) : 'Comunidade';
$postar_instance_id = 'post-' . bin2hex(random_bytes(5));
$gif_target_id = $postar_instance_id . '-gif-url-vivo';

// Se a variável $modo_inline já foi definida (ex: via include no comunidade.php)
if (isset($modo_inline) && $modo_inline === true) {
    // Já está definido
} else {
    $modo_inline = false;
}

// Se a variável $comunidade_id já foi definida (ex: via include no comunidade.php)
if (isset($comunidade_id) && $comunidade_id > 0) {
    // Já está definido
} else {
    $comunidade_id = isset($_GET['comunidade_id']) ? (int)$_GET['comunidade_id'] : 0;
}

// Classes CSS diferentes para cada modo
$container_class = $modo_inline ? 'card-postar-inline' : 'form-container form-container-vivo';
$modo_atributo = $modo_inline ? 'inline' : 'modal';
?>
<?php if ($modo_inline): ?>
    <!-- ============================================================
    MODO INLINE – formulário fixo com toggle (para comunidades)
    ============================================================ -->
    <div class="card-postar-inline-wrapper">
        <button class="btn-toggle-postar" onclick="togglePostarInline()" type="button">
            <i class="fas fa-chevron-down" id="toggle-postar-icon" aria-hidden="true"></i>
            <span id="toggle-postar-texto">Novo post na comunidade</span>
        </button>
        <div class="postar-inline-conteudo" id="postar-inline-conteudo" style="display: none;">
        <?php endif; ?>

        <!-- ============================================================
    FORMULÁRIO PRINCIPAL (compartilhado entre modal e inline)
    ============================================================ -->
        <section id="postar" class="main-novo-post <?php echo $modo_inline ? 'modo-inline' : ''; ?>" data-post-instance="<?php echo htmlspecialchars($postar_instance_id, ENT_QUOTES, 'UTF-8'); ?>">
            <div class="<?php echo $container_class; ?>">

                <form action="enviar-post.php" method="POST" enctype="multipart/form-data" id="form-postar-vivo">

                    <!-- 🔥 CSRF TOKEN (auditoria Iara – 2026-09-24) -->
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                    <!-- 🔥 CAMPO OCULTO: comunidade_id (se estiver em modo comunidade) -->
                    <?php if ($comunidade_id > 0): ?>
                        <input type="hidden" name="comunidade_id" value="<?php echo $comunidade_id; ?>">
                        <input type="hidden" name="modo_origem" value="comunidade">
                    <?php endif; ?>

                    <!-- Categoria -->
                    <div class="campo-categoria-vivo">
                        <select name="categoria" id="categoria-vivo" aria-label="Selecione a categoria">
                            <?php if ($comunidade_id > 0): ?>
                                <option value="comunidade" selected>👥 Comunidade</option>
                            <?php else: ?>
                                <option value="anonimo">🕵️ Anônimo</option>
                                <option value="academico">❓ Dúvidas Acadêmicas</option>
                                <option value="elogio">💖 Correio Elegante</option>
                                <option value="tenho-ranco">👌 Ranço</option>
                                <option value="acaba-pelo-amor-de-deus">😭 Eu não estou suportando mais</option>
                                <option value="caronas">🚗 Caronas</option>
                                <option value="esportes">🏀 Esportes</option>
                                <option value="games">🎮 Games</option>
                            <?php endif; ?>
                        </select>
                        <?php if ($comunidade_id > 0): ?>
                            <small style="color: #ffbc00; font-size: 0.84rem; display: block; margin-top: 4px;">
                                <i class="fas fa-users" aria-hidden="true"></i> Postando em: <?php echo $comunidade_nome; ?>
                            </small>
                        <?php endif; ?>
                    </div>

                    <!-- Área de texto -->
                    <div class="area-texto-vivo area-post-vivo">
                        <textarea name="mensagem" id="mensagem-vivo" placeholder="<?php echo $modo_inline ? 'Digite algo para a comunidade...' : 'O que tá rolando na UNIFEV?'; ?>" required maxlength="600"></textarea>

                        <!-- Grid de anexos -->
                        <div id="anexos-grid-post" class="anexos-grid" style="display: none;"></div>
                    </div>

                    <!-- Barra de ações -->
                    <div class="barra-acoes-vivo">
                        <div class="acoes-esquerda">
                            <div class="btn-acao btn-acao-vivo btn-imagem-vivo" role="button" tabindex="0" aria-label="Adicionar imagem" title="Adicionar imagem">
                                <i class="fas fa-image" aria-hidden="true"></i>
                            </div>
                            <input type="file" name="imagem" id="imagem-vivo" accept="image/*" style="display: none;" multiple>

                            <button type="button" id="btn-gif-vivo" class="btn-acao btn-acao-vivo" title="Buscar GIF/Sticker" aria-label="Buscar GIF ou sticker">
                                <i class="fas fa-grin-tongue-squint" aria-hidden="true"></i>
                            </button>
                            <input type="hidden" name="gif_url" id="<?php echo htmlspecialchars($gif_target_id, ENT_QUOTES, 'UTF-8'); ?>" value="">
                        </div>

                        <div class="acoes-direita">
                            <span class="contador-caracteres" id="contador-vivo">0/600</span>
                            <?php if (!$modo_inline): ?>
                                <button type="button" class="btn-cancelar btn-cancelar-vivo" onclick="fecharModalPostLimpo()">Cancelar</button>
                            <?php endif; ?>
                            <button type="submit" class="btn-lancar btn-lancar-vivo" id="btn-publicar-vivo">Publicar</button>
                        </div>
                    </div>

                </form>

                <?php if (!$modo_inline): ?>
                    <div class="link-pagina-especializada">
                        <small>🔍 Perdeu algo? <a href="perdidos.php">Página Especializada</a></small>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($modo_inline): ?>
        </div><!-- .postar-inline-conteudo -->
    </div><!-- .card-postar-inline-wrapper -->

    <script>
        // ============================================================
        // TOGGLE DO FORMULÁRIO INLINE
        // ============================================================
        function togglePostarInline() {
            const conteudo = document.getElementById('postar-inline-conteudo');
            const icon = document.getElementById('toggle-postar-icon');
            const texto = document.getElementById('toggle-postar-texto');
            if (conteudo.style.display === 'none' || conteudo.style.display === '') {
                conteudo.style.display = 'block';
                const section = conteudo.querySelector('.main-novo-post');
                if (section && section._postAnexos) window.PostAnexos = section._postAnexos;
                icon.className = 'fas fa-chevron-up';
                texto.textContent = 'Cancelar post';
            } else {
                conteudo.style.display = 'none';
                icon.className = 'fas fa-chevron-down';
                texto.textContent = 'Novo post na comunidade';
            }
        }

        // Se houver erro no formulário, mantém aberto
        <?php if (isset($_SESSION['erro_post'])): ?>
            document.addEventListener('DOMContentLoaded', function() {
                const conteudo = document.getElementById('postar-inline-conteudo');
                const icon = document.getElementById('toggle-postar-icon');
                const texto = document.getElementById('toggle-postar-texto');
                if (conteudo) {
                    conteudo.style.display = 'block';
                    icon.className = 'fas fa-chevron-up';
                    texto.textContent = 'Cancelar post';
                }
            });
        <?php endif; ?>
    </script>
<?php endif; ?>

<!-- ============================================================
    SCRIPTS (compartilhados)
    ============================================================ -->
<script src="js/fenda-mencoes.js"></script>
<script src="<?= asset_versao('js/fenda-giphy.js') ?>"></script>

<script>
    (function() {
        'use strict';

        // ============================================================
        // 🔥 INICIALIZAÇÃO POR INSTÂNCIA (modal ou inline)
        // ============================================================
        // ============================================================
        // 🔥 FUNÇÃO DO BALÃO DE FALA (contextual)
        // ============================================================
        const liveAnnouncementTimers = new WeakMap();
        function exibirBalao(mensagem, tipo, elementoRef, duracao = 2500) {
            // IDE Copilot — 2026-12-14: reutiliza o anúncio global quando disponível; mantém fallback acessível isolado.
            if (typeof window.exibirBalao === 'function') {
                window.exibirBalao(mensagem, tipo, elementoRef, duracao);
                return;
            }

            const regiaoId = tipo === 'erro' || tipo === 'error'
                ? 'notificacao-alerta-global'
                : 'notificacao-status-global';
            const regiao = document.getElementById(regiaoId);
            if (regiao) {
                const textoLimpo = String(mensagem == null ? '' : mensagem)
                    .replace(/[\u{2300}-\u{23FF}\u{2600}-\u{27BF}\u{1F000}-\u{1FAFF}\u{FE0E}\u{FE0F}\u{200D}\u{20E3}]/gu, ' ')
                    .replace(/[•·▪▫◆◇★☆✓✔✗✘]/g, ' ')
                    .replace(/\s+/g, ' ')
                    .trim();
                const timerAnterior = liveAnnouncementTimers.get(regiao);
                if (timerAnterior) window.clearTimeout(timerAnterior);
                regiao.textContent = '';
                const timer = window.setTimeout(() => {
                    if (document.body.contains(regiao)) regiao.textContent = textoLimpo;
                    liveAnnouncementTimers.delete(regiao);
                }, 30);
                liveAnnouncementTimers.set(regiao, timer);
            }

            const balaoAntigo = document.querySelector('.balao-fenda');
            if (balaoAntigo) balaoAntigo.remove();

            const balao = document.createElement('div');
            balao.className = 'balao-fenda ' + tipo;

            const icones = {
                sucesso: '✅',
                erro: '❌',
                info: 'ℹ️'
            };
            const icone = document.createElement('span');
            icone.className = 'balao-icone';
            icone.textContent = icones[tipo] || '💬';
            balao.appendChild(icone);

            const texto = document.createElement('span');
            texto.textContent = mensagem;
            balao.appendChild(texto);

            if (elementoRef) {
                const rect = elementoRef.getBoundingClientRect();
                const top = rect.top - 10;
                const left = rect.left + rect.width / 2 - 50;
                balao.style.top = (top - 60) + 'px';
                balao.style.left = Math.max(10, left) + 'px';
            } else {
                balao.style.top = '50%';
                balao.style.left = '50%';
                balao.style.transform = 'translate(-50%, -50%)';
            }

            document.body.appendChild(balao);

            setTimeout(() => {
                if (balao.parentNode) {
                    balao.style.opacity = '0';
                    setTimeout(() => balao.remove(), 300);
                }
            }, duracao);
        }

        // ============================================================
        // IDE Copilot — 2026-12-07: cada instância consulta apenas seu formulário e identifica seu target GIPHY.
        // ELEMENTOS (com verificação de existência)
        // ============================================================
        const postInstanceId = <?php echo json_encode($postar_instance_id); ?>;
        const gifTargetId = <?php echo json_encode($gif_target_id); ?>;
        const section = document.querySelector(`.main-novo-post[data-post-instance="${postInstanceId}"]`);
        if (!section) {
            console.error('[card-postar] Container desta instância não encontrado.');
            return;
        }

        const textarea = section.querySelector('#mensagem-vivo');
        const inputFile = section.querySelector('#imagem-vivo');
        const contador = section.querySelector('#contador-vivo');
        const form = section.querySelector('#form-postar-vivo');
        const gridElement = section.querySelector('#anexos-grid-post');
        const btnPublicar = section.querySelector('#btn-publicar-vivo');
        const gifHiddenInput = section.querySelector('input[name="gif_url"]');
        const categoria = section.querySelector('#categoria-vivo');
        const btnImagem = section.querySelector('.btn-imagem-vivo');
        const btnGif = section.querySelector('#btn-gif-vivo');
        const isInline = <?php echo $modo_inline ? 'true' : 'false'; ?>;

        console.log('[card-postar] Modo:', isInline ? 'inline' : 'modal');
        console.log('[card-postar] Elementos encontrados:', {
            textarea: !!textarea,
            inputFile: !!inputFile,
            contador: !!contador,
            form: !!form,
            gridElement: !!gridElement,
            btnPublicar: !!btnPublicar,
            gifHiddenInput: !!gifHiddenInput
        });

        if (!textarea || !form || !btnPublicar) {
            console.error('[card-postar] Elementos essenciais não encontrados. Abortando.');
            return;
        }

        if (categoria) {
            categoria.disabled = false;
            categoria.removeAttribute('tabindex');
            categoria.setAttribute('aria-label', 'Selecione a categoria');
        }

        // ============================================================
        // 🔥 GERENCIADOR DE ANEXOS (PostAnexos) COM COMPRESSÃO
        // ============================================================
        const PostAnexos = {
            anexos: [],
            maxItems: 4,
            gridElement: gridElement,

            async adicionar(file, tipo = 'imagem', url = null, dimensoes = null, videos = null) {
                console.log('[PostAnexos] adicionar() chamado com:', {
                    tipo,
                    url: url || 'N/A',
                    file: file ? file.name : 'N/A'
                });
                console.log('[PostAnexos] Estado atual:', this.anexos.map(a => a.tipo + (a.url ? ' (GIF)' : ' (IMG)')));

                if (tipo === 'imagem' && file) {
                    const maxSize = 2 * 1024 * 1024;
                    const tiposPermitidos = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];
                    if (file.size > maxSize) {
                        exibirBalao(`Arquivo excede 2MB (${(file.size / 1024 / 1024).toFixed(1)}MB)`, 'erro', btnPublicar);
                        return false;
                    }
                    if (!tiposPermitidos.includes(file.type)) {
                        exibirBalao('Formato não suportado. Use JPG, PNG, WEBP ou GIF.', 'erro', btnPublicar);
                        return false;
                    }
                    const tamanhoKB = Math.round(file.size / 1024);
                    exibirBalao(`Arquivo aceito (${tamanhoKB} KB)`, 'sucesso', btnPublicar);

                    // 🔥 COMPRESSÃO: aplica se a função existir (global)
                    if (typeof window.comprimirImagemClientSide === 'function') {
                        try {
                            const blobComprimido = await window.comprimirImagemClientSide(file, 0.7, 1200, 1200);
                            const nomeBase = file.name.replace(/\.[^.]+$/, '') + '.webp';
                            const arquivoComprimido = new File([blobComprimido], nomeBase, { type: 'image/webp' });
                            file = arquivoComprimido;
                            console.log(`[PostAnexos] Imagem comprimida: ${(file.size / 1024).toFixed(1)} KB`);
                        } catch (err) {
                            console.warn('[PostAnexos] Falha na compressão, usando original:', err);
                            // mantém o original
                        }
                    } else {
                        console.warn('[PostAnexos] comprimirImagemClientSide não encontrada, usando original.');
                    }
                }

                if (tipo === 'gif' && url) {
                    const existe = this.anexos.some(item => item.tipo === 'gif' && item.url === url);
                    if (existe) {
                        exibirBalao('Este GIF já foi adicionado.', 'info', btnPublicar);
                        return false;
                    }
                    exibirBalao('GIF adicionado!', 'sucesso', btnPublicar);
                    if (inputFile) inputFile.value = ''; // limpa seleção de arquivo
                }

                if (this.anexos.length >= this.maxItems) {
                    exibirBalao(`Máximo de ${this.maxItems} anexos por post.`, 'erro', btnPublicar);
                    return false;
                }

                const id = 'anexo-' + Date.now() + '-' + Math.random().toString(36).substr(2, 6);
                const preview = tipo === 'gif' ? url : URL.createObjectURL(file);
                const largura = Number(dimensoes && dimensoes.width);
                const altura = Number(dimensoes && dimensoes.height);
                const dimensoesValidas = Number.isInteger(largura) && Number.isInteger(altura)
                    && largura > 0 && altura > 0 && largura <= 10000 && altura <= 10000;
                const mp4 = videos && typeof videos.mp4 === 'string' ? videos.mp4 : '';
                const webm = videos && typeof videos.webm === 'string' ? videos.webm : '';
                const poster = videos && typeof videos.poster === 'string' ? videos.poster : '';

                this.anexos.push({
                    id,
                    tipo,
                    file: tipo === 'imagem' ? file : null,
                    url: tipo === 'gif' ? url : null,
                    width: dimensoesValidas ? largura : null,
                    height: dimensoesValidas ? altura : null,
                    mp4: tipo === 'gif' ? mp4 : '',
                    webm: tipo === 'gif' ? webm : '',
                    poster: tipo === 'gif' ? poster : '',
                    preview,
                    status: 'pending'
                });

                console.log('[PostAnexos] Novo estado:', this.anexos.map(a => a.tipo + (a.url ? ' (GIF)' : ' (IMG)')));

                // 🔥 RENDERIZAÇÃO IMEDIATA (NÃO ESPERA O FLUXO DE TARGET)
                this.renderizar();
                this.verificarConteudo();

                // 🔥 Dispara evento para sincronização (opcional)
                if (tipo === 'gif' && url) {
                    document.dispatchEvent(new CustomEvent('gifAdicionado', {
                        detail: { url: url, targetId: gifTargetId }
                    }));
                }

                return true;
            },

            remover(index) {
                if (index < 0 || index >= this.anexos.length) return;
                const item = this.anexos[index];
                if (item.preview && item.tipo === 'imagem') {
                    URL.revokeObjectURL(item.preview);
                }
                this.anexos.splice(index, 1);
                console.log('[PostAnexos] removido índice', index, '. Novo estado:', this.anexos.map(a => a.tipo));
                this.renderizar();
                this.verificarConteudo();
            },

            limparTodos() {
                this.anexos.forEach(item => {
                    if (item.preview && item.tipo === 'imagem') {
                        URL.revokeObjectURL(item.preview);
                    }
                });
                this.anexos = [];
                console.log('[PostAnexos] Todos os anexos removidos.');
                this.renderizar();
                this.verificarConteudo();
            },

            renderizar() {
                if (!this.gridElement) {
                    console.warn('[PostAnexos] gridElement não encontrado.');
                    return;
                }
                if (this.anexos.length === 0) {
                    this.gridElement.style.display = 'none';
                    this.gridElement.innerHTML = '';
                    return;
                }
                this.gridElement.style.display = 'flex';
                this.gridElement.innerHTML = '';

                this.anexos.forEach((item, index) => {
                    const div = document.createElement('div');
                    div.className = 'anexo-item';
                    div.dataset.index = index;

                    const img = document.createElement('img');
                    img.src = item.preview;
                    img.alt = 'Anexo ' + (index + 1);
                    img.loading = 'lazy';
                    if (item.width && item.height) {
                        img.width = item.width;
                        img.height = item.height;
                    }
                    div.appendChild(img);

                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'btn-remover-anexo';
                    btn.innerHTML = '<span aria-hidden="true">✕</span>';
                    btn.setAttribute('aria-label', 'Remover anexo ' + (index + 1));
                    btn.title = 'Remover anexo';
                    btn.dataset.index = index;
                    btn.addEventListener('click', (e) => {
                        e.stopPropagation();
                        this.remover(index);
                    });
                    div.appendChild(btn);

                    img.addEventListener('click', () => {
                        if (typeof window.abrirLightboxManual === 'function') {
                            window.abrirLightboxManual(item.preview);
                        } else {
                            window.open(item.preview, '_blank');
                        }
                    });

                    this.gridElement.appendChild(div);
                });
            },

            verificarConteudo() {
                const temTexto = textarea.value.trim().length > 0;
                const temAnexo = this.anexos.length > 0;
                if (temTexto || temAnexo) {
                    btnPublicar.disabled = false;
                    btnPublicar.style.opacity = '1';
                } else {
                    btnPublicar.disabled = true;
                    btnPublicar.style.opacity = '0.5';
                }
            },

            prepararFormData(formData) {
                this.anexos.forEach((item) => {
                    if (item.file) {
                        formData.append('anexos[]', item.file);
                    } else if (item.tipo === 'gif' && item.url) {
                        formData.append('gif_urls[]', item.url);
                        formData.append('gif_widths[]', item.width || '');
                        formData.append('gif_heights[]', item.height || '');
                        formData.append('gif_mp4s[]', item.mp4 || '');
                        formData.append('gif_webms[]', item.webm || '');
                        formData.append('gif_posters[]', item.poster || '');
                    }
                });
            }
        };

        // ============================================================
        // EVENTOS
        // ============================================================
        textarea.addEventListener('input', function() {
            const len = this.value.length;
            if (contador) {
                contador.textContent = len + '/600';
                contador.style.color = len >= 550 ? '#ff3c00d0' : '#888';
            }
            PostAnexos.verificarConteudo();
        });

        const ativarInstancia = () => {
            window.PostAnexos = PostAnexos;
        };
        section._postAnexos = PostAnexos;
        section.addEventListener('focusin', ativarInstancia);
        section.addEventListener('pointerdown', ativarInstancia);
        const modalRoot = section.closest('#modal-postar-fenda');
        if (modalRoot) {
            modalRoot.addEventListener('focusin', ativarInstancia);
            modalRoot.addEventListener('pointerdown', ativarInstancia);
        }

        if (btnImagem && inputFile) {
            btnImagem.addEventListener('click', () => {
                ativarInstancia();
                inputFile.click();
            });
            btnImagem.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                ativarInstancia();
                inputFile.click();
            });
        }

        if (btnGif) {
            btnGif.addEventListener('click', () => {
                ativarInstancia();
                if (typeof window.setGiphyTarget !== 'function' || typeof window.abrirGiphyModal !== 'function') {
                    console.error('[card-postar] Seletor GIPHY indisponível nesta página.');
                    return;
                }
                window.setGiphyTarget(gifTargetId);
                window.abrirGiphyModal();
            });
        }

        if (inputFile) {
            inputFile.addEventListener('change', function() {
                console.log('[inputFile] change disparado. Files:', this.files.length);
                if (this.files.length > 0) {
                    for (let i = 0; i < this.files.length; i++) {
                        const file = this.files[i];
                        if (PostAnexos.anexos.length >= PostAnexos.maxItems) {
                            exibirBalao(`Máximo de ${PostAnexos.maxItems} anexos.`, 'erro', btnPublicar);
                            break;
                        }
                        PostAnexos.adicionar(file, 'imagem');
                    }
                    this.value = '';
                }
            });
        }

        // ============================================================
        // 🔥 EVENTO GIF SELECIONADO – COM VERIFICAÇÃO POR TARGET (DJÊ)
        // ============================================================
        document.addEventListener('gifSelecionado', function(e) {
            console.log('[gifSelecionado] Evento recebido no card-postar:', e.detail);

            // Verifica se o evento foi disparado para este formulário
            if (!e.detail || e.detail.targetId !== gifTargetId) {
                console.log('[card-postar] GIF disparado para outro formulário. Ignorando.');
                return;
            }

            if (e.detail && e.detail.url) {
                if (gifHiddenInput) {
                    gifHiddenInput.value = e.detail.url;
                    console.log('[gifHiddenInput] valor atualizado para:', e.detail.url);
                } else {
                    console.warn('[gifHiddenInput] campo não encontrado.');
                }
                PostAnexos.adicionar(null, 'gif', e.detail.url, {
                    width: e.detail.width,
                    height: e.detail.height
                }, {
                    mp4: e.detail.mp4,
                    webm: e.detail.webm,
                    poster: e.detail.poster
                });
            }
        });

        // ============================================================
        // ENVIO DO FORMULÁRIO
        // ============================================================
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            ativarInstancia();

            const texto = textarea.value.trim();
            const temAnexo = PostAnexos.anexos.length > 0;

            if (texto === '' && !temAnexo) {
                exibirBalao('Escreva algo ou adicione uma imagem/GIF.', 'info', btnPublicar);
                return;
            }

            const formData = new FormData(form);
            PostAnexos.prepararFormData(formData);

            btnPublicar.disabled = true;
            const originalText = btnPublicar.innerHTML;
            btnPublicar.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Publicando...';
            exibirBalao('Enviando post...', 'info', btnPublicar, 1500);

            fetch('enviar-post.php', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(async response => {
                    if (response.redirected) {
                        window.location.href = response.url;
                        return;
                    }
                    const text = await response.text();
                    if (!response.ok) {
                        try {
                            const errorJson = JSON.parse(text);
                            throw new Error(errorJson.message || 'Erro no servidor');
                        } catch (e) {
                            throw new Error(text || 'Erro desconhecido');
                        }
                    }
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        throw new Error('Resposta inválida do servidor');
                    }
                })
                .then(data => {
                    if (data && data.status === 'success') {
                        exibirBalao('Post publicado com sucesso! 🎉', 'sucesso', btnPublicar);
                        PostAnexos.limparTodos();
                        textarea.value = '';
                        if (contador) contador.textContent = '0/600';
                        PostAnexos.verificarConteudo();
                        PostAnexos.fechar();
                    } else {
                        const msg = data?.message || 'Falha ao publicar.';
                        exibirBalao('Erro: ' + msg, 'erro', btnPublicar);
                    }
                })
                .catch(err => {
                    console.error('Erro na requisição:', err);
                    exibirBalao('❌ ' + err.message, 'erro', btnPublicar);
                })
                .finally(() => {
                    btnPublicar.disabled = false;
                    btnPublicar.innerHTML = originalText;
                });
        });

        PostAnexos.fechar = function() {
            PostAnexos.limparTodos();
            if (isInline) {
                const inlineWrapper = section.closest('.card-postar-inline-wrapper');
                const conteudo = inlineWrapper && inlineWrapper.querySelector('.postar-inline-conteudo');
                const icon = inlineWrapper && inlineWrapper.querySelector('.btn-toggle-postar i');
                const texto = inlineWrapper && inlineWrapper.querySelector('#toggle-postar-texto');
                if (conteudo) {
                    conteudo.style.display = 'none';
                    if (icon) icon.className = 'fas fa-chevron-down';
                    if (texto) texto.textContent = 'Novo post na comunidade';
                }
                return;
            }
            if (typeof fecharModalPost === 'function') {
                fecharModalPost();
            } else {
                const modal = document.getElementById('modal-postar-fenda');
                if (modal) modal.style.display = 'none';
                document.body.classList.remove('modal-aberto');
                document.body.style.overflow = 'auto';
            }
        };

        window.fecharModalPostLimpo = function() {
            const instanciaAtiva = window.PostAnexos;
            if (instanciaAtiva && typeof instanciaAtiva.fechar === 'function') {
                instanciaAtiva.fechar();
            }
        };

        // ============================================================
        // EXPOSIÇÃO GLOBAL DO PostAnexos (instância ativa)
        // ============================================================
        window.PostAnexos = PostAnexos;

        // Inicializa
        if (contador) contador.textContent = '0/600';
        PostAnexos.verificarConteudo();
        console.log('[card-postar] Inicialização concluída. PostAnexos disponível globalmente.');

    })();
</script>