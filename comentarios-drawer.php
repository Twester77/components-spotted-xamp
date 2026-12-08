<?php
/**
 * comentarios-drawer.php – Endpoint exclusivo para a Lingueta (Fase 5)
 */

include_once 'conexao.php';
include_once __DIR__ . '/fenda_debug.php';
require_once __DIR__ . '/includes/upload_engine.php';
require_once __DIR__ . '/includes/cascata-helper.php';

// 🔥 GARANTE CSRF TOKEN (igual ao comentarios-post)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 🔒 Sanitização de preferências visuais (defesa em profundidade)
if (!function_exists('sanitizarVibe')) {
    function sanitizarVibe($vibe) {
        $vibes_validas = ['vibe-glass', 'vibe-neon', 'vibe-dark', 'vibe-light', 'vibe-ads'];
        return in_array($vibe, $vibes_validas, true) ? $vibe : 'vibe-glass';
    }
}
if (!function_exists('sanitizarCorBorda')) {
    function sanitizarCorBorda($cor) {
        if (is_string($cor) && preg_match('/^#[0-9a-fA-F]{3}$|^#[0-9a-fA-F]{6}$/', $cor)) {
            return $cor;
        }
        return '#70cde4';
    }
}

// ============================================================
// 🔥 PADRONIZAÇÃO DA SIG (MARCA NOTIFICAÇÃO COMO LIDA)
// ============================================================
if (isset($_GET['notif_id'], $_GET['sig']) && is_string($_GET['sig'])) {
    $notif_id = (int)$_GET['notif_id'];
    $sig_recebida = $_GET['sig'];
    $user_id = (int)($_SESSION['usuario_id'] ?? 0);

    if ($notif_id > 0 && $user_id > 0) {
        $sig_esperada = hash_hmac('sha256', $notif_id . '|' . $user_id, FENDA_HMAC_KEY);
        if (hash_equals($sig_esperada, $sig_recebida)) {
            $stmt_notif = $conn->prepare("UPDATE notificacoes SET lida = 1 WHERE id = ? AND usuario_id = ?");
            $stmt_notif->bind_param("ii", $notif_id, $user_id);
            $stmt_notif->execute();
            $stmt_notif->close();
            fenda_log("🟢 [DRAWER] Notificação $notif_id marcada como lida para usuário $user_id");
        }
    }
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id == 0) {
    http_response_code(400);
    echo '<p style="text-align:center; padding:20px; color:#ff6b6b;">ID inválido.</p>';
    exit();
}

// 🔒 VERIFICA SE É PERDIDOS (mesma regra do comentarios-post)
$is_perdidos = false;
$stmt_check = $conn->prepare("SELECT categoria, status FROM mensagens WHERE id = ?");
$stmt_check->bind_param("i", $id);
$stmt_check->execute();
$check_post = $stmt_check->get_result()->fetch_assoc();
if ($check_post && $check_post['categoria'] === 'perdidos') {
    $is_perdidos = true;
}
$stmt_check->close();

// 🚫 SE NÃO FOR PERDIDOS E O USUÁRIO NÃO ESTIVER LOGADO, BLOQUEIA
// (Não usamos header() aqui porque estamos dentro de um fetch AJAX)
if (!isset($_SESSION['usuario_id']) && !$is_perdidos) {
    http_response_code(403);
    echo '<div style="display:flex; flex-direction:column; align-items:center; justify-content:center; height:100%; color:#ff6b6b; padding:20px; text-align:center;">
            <i class="fas fa-lock" style="font-size:2rem; margin-bottom:10px;" aria-hidden="true"></i>
            <p>Você precisa estar logado para ver os comentários deste post.</p>
          </div>';
    exit();
}

// ============================================================
// PUXA PREFERÊNCIAS E DADOS DO POST
// ============================================================
$pref_estilo_comentario = 'whatsapp';
$vibe_default = 'vibe-glass';
$cor_default = '#70cde4';

if (isset($_SESSION['usuario_id'])) {
    $uid = $_SESSION['usuario_id'];
    $res = mysqli_query($conn, "SELECT pref_estilo_comentario, pref_vibe_padrao, pref_cor_padrao FROM usuarios WHERE id = '$uid'");
    if ($row = mysqli_fetch_assoc($res)) {
        $pref_estilo_comentario = $row['pref_estilo_comentario'] ?? 'whatsapp';
        $vibe_default = $row['pref_vibe_padrao'] ?? 'vibe-glass';
        $cor_default = $row['pref_cor_padrao'] ?? '#70cde4';
    }
}

try { $b2 = B2Client::getInstance(); } catch (Exception $e) { $b2 = null; }

$post_esta_ativo = ($check_post && $check_post['status'] === 'ativo');
$drawer_id_prefix = 'drawer-' . (int)$id . '-' . bin2hex(random_bytes(5));
$drawer_script_base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$giphy_script_url = ($drawer_script_base === '' ? '' : $drawer_script_base) . '/js/fenda-giphy.js';
?>

<div class="layout-wrapper" id="drawer-comentarios-wrapper" style="display: flex; flex-direction: column;">
    <main class="lista-scrollavel" id="<?= $drawer_id_prefix ?>-conteudo-rolavel">
        <div class="fenda-estatica-context"></div>
        
        <div class="lista-comentarios-social">
            <?php
            $sql_c = "SELECT c.*, (SELECT comentario FROM comentarios WHERE id = c.parent_id) as parent_comentario
                      FROM comentarios c 
                      WHERE c.id_mensagem = ? AND c.status = 'ativo'
                      ORDER BY COALESCE(c.parent_id, c.id), c.id ASC";
            $stmt_c = $conn->prepare($sql_c);
            $stmt_c->bind_param("i", $id);
            $stmt_c->execute();
            $res_c = $stmt_c->get_result();

            $todos_comentarios = [];
            while ($c = $res_c->fetch_assoc()) {
                $todos_comentarios[] = $c;
            }

            if (count($todos_comentarios) > 0) {
                if ($pref_estilo_comentario === 'cascata') {
                    echo renderizarArvoreCascata($todos_comentarios, null, 0, $b2);
                } else {
                    foreach ($todos_comentarios as $c) {
                        $vibe = sanitizarVibe($c['pref_vibe_comentario'] ?? 'vibe-glass');
                        $cor_borda = sanitizarCorBorda($c['pref_cor_borda'] ?? '#70cde4');
                        $id_autor_comentario = $c['id_usuario'] ?? $c['usuario_id'] ?? 0;
                        $sou_eu = (isset($_SESSION['usuario_id']) && !empty($id_autor_comentario) && (int)$id_autor_comentario === (int)$_SESSION['usuario_id']) ? 'meu-comentario' : '';
                        $classe_filho = !empty($c['parent_id']) ? "comentario-filho" : "";

                        $trecho_resposta = '';
                        if (!empty($c['parent_id']) && !empty($c['parent_comentario'])) {
                            $texto_puro = strip_tags($c['parent_comentario']);
                            $texto_cortado = mb_substr($texto_puro, 0, 50);
                            $trecho_resposta = mb_strlen($texto_puro) > 50 ? $texto_cortado . '...' : $texto_cortado;
                        }
                        ?>
                        <div class="comentario-linha <?php echo $sou_eu === 'meu-comentario' ? 'comentario-linha-proprio' : ''; ?> <?php echo $classe_filho ? 'comentario-linha-filha' : ''; ?>">
                            <div class="comentario-item <?php echo $vibe . ' ' . $classe_filho . ' ' . $sou_eu; ?>" id="comentario-<?php echo $c['id']; ?>" style="--cor-borda-glow: <?php echo $cor_borda; ?>;">
                                <div class="comentario-meta">
                                    <strong class="comentario-autor"><?php echo !empty($c['usuario_nome']) ? "@" . htmlspecialchars($c['usuario_nome']) : "👤 Anônimo"; ?></strong>
                                </div>
                                <?php if (!empty($c['parent_id'])): ?>
                                    <div class="indicador-resposta" role="button" tabindex="0" aria-label="Ir para o comentário respondido" onclick="event.stopPropagation(); irParaMensagem(<?php echo $c['parent_id']; ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();event.stopPropagation();irParaMensagem(<?php echo $c['parent_id']; ?>);}">
                                        <i class="fas fa-reply" aria-hidden="true"></i> <small><?php echo htmlspecialchars($trecho_resposta); ?></small>
                                    </div>
                                <?php endif; ?>
                                <p class="comentario-texto"><?php echo nl2br(formatarMencoes($c['comentario'])); ?></p>
                                <?php
                                $anexos_exibicao = null;
                                if (!empty($c['anexos'])) {
                                    $anexos_exibicao = json_decode($c['anexos'], true);
                                    if (json_last_error() !== JSON_ERROR_NONE || !is_array($anexos_exibicao)) $anexos_exibicao = null;
                                }
                                if (!empty($anexos_exibicao) && is_array($anexos_exibicao)):
                                ?>
                                    <div class="comentario-media-wrapper-grid">
                                        <?php foreach ($anexos_exibicao as $anexo): ?>
                                            <?php if ($anexo['tipo'] === 'imagem' && !empty($anexo['caminho'])): ?>
                                                <?php $img_url = obterUrlComFallback($anexo['caminho'], 'comentarios/' . htmlspecialchars($anexo['caminho']), $b2, true); ?>
                                                <div class="comentario-media-item"><img src="<?= htmlspecialchars($img_url) ?>" class="comentario-img" alt="Imagem anexada ao comentário" loading="lazy" onerror="this.style.display='none'"></div>
                                            <?php elseif ($anexo['tipo'] === 'gif' && !empty($anexo['url'])): ?>
                                                <div class="comentario-media-item"><img src="<?= htmlspecialchars($anexo['url']) ?>" class="comentario-img gif-externo" alt="GIF anexado ao comentário" loading="lazy"></div>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php elseif (!empty($c['imagem_url'])): ?>
                                    <?php
                                    $img_comentario = $c['imagem_url'];
                                    if (!filter_var($img_comentario, FILTER_VALIDATE_URL)) {
                                        $img_comentario = obterUrlComFallback($c['imagem_url'], 'comentarios/' . htmlspecialchars($c['imagem_url']), $b2, true);
                                    }
                                    $alt_comentario = filter_var($c['imagem_url'], FILTER_VALIDATE_URL) ? 'GIF anexado ao comentário' : 'Imagem anexada ao comentário';
                                    ?>
                                    <div class="comentario-media-wrapper">
                                        <img src="<?= htmlspecialchars($img_comentario) ?>" class="comentario-img <?= filter_var($c['imagem_url'], FILTER_VALIDATE_URL) ? 'gif-externo' : '' ?>" alt="<?= $alt_comentario ?>" loading="lazy" onerror="this.style.display='none'">
                                    </div>
                                <?php endif; ?>
                                <div class="comentario-rodape"><span class="comentario-data"><?= exibirDataHoraBrasil($c['data_comentario'], 'H:i') ?></span></div>
                            </div>
                            <button type="button" id="comentario-acoes-<?php echo (int)$c['id']; ?>" class="comentario-menu-toggle" aria-label="Ações do comentário" aria-haspopup="true" aria-expanded="false" aria-controls="comentario-menu-<?php echo (int)$c['id']; ?>" title="Ações do comentário"><i class="fas fa-ellipsis-h" aria-hidden="true"></i></button>
                        </div>
                        <?php
                    }
                }
            } else {
                echo '<p class="sem-comentarios">Ninguém fofocou nada ainda... Seja o primeiro!</p>';
            }
            ?>
        </div>
    </main>

    <?php if ($post_esta_ativo): ?>
        <footer class="fixed-input" style="position: relative; flex-shrink: 0;">
            <section class="sessao-fofoca-focada" id="<?= $drawer_id_prefix ?>-fofocar">
                <!-- GRID DE ANEXOS -->
                <div id="<?= $drawer_id_prefix ?>-anexos-grid" class="anexos-grid" style="display: none;" aria-label="Anexos selecionados"></div>
                
                <div class="textarea-wrapper">
                    <button type="button" id="<?= $drawer_id_prefix ?>-btn-attach-gaveta" class="btn-attach-gaveta" title="Anexar arquivo ou GIF" aria-label="Anexar arquivo ou GIF" aria-expanded="false" aria-controls="<?= $drawer_id_prefix ?>-gaveta-opcoes">
                        <i class="fas fa-paperclip" aria-hidden="true"></i>
                    </button>
                    <div class="textarea-container">
                        <div id="<?= $drawer_id_prefix ?>-resposta-indicador" class="resposta-indicador" role="status" aria-live="polite">
                            <i class="fas fa-reply" aria-hidden="true"></i>
                            <strong id="<?= $drawer_id_prefix ?>-texto-nome-resposta">...</strong>
                            <button type="button" class="cancelar-resposta" onclick="cancelarResposta()" aria-label="Cancelar resposta"><span aria-hidden="true">✕</span></button>
                        </div>
                        <textarea name="comentario" class="textarea-chat" placeholder="Digite sua mensagem..." aria-label="Digite sua mensagem" maxlength="500" id="<?= $drawer_id_prefix ?>-comentario-textarea"></textarea>
                        <span id="<?= $drawer_id_prefix ?>-char-count" class="char-counter-inline" aria-label="Caracteres restantes">500</span>
                    </div>
                    <button type="submit" form="<?= $drawer_id_prefix ?>-form-comentario" id="<?= $drawer_id_prefix ?>-btn-enviar-chat" class="btn-enviar-chat" aria-label="Enviar comentário">
                        <i class="fas fa-paper-plane" aria-hidden="true"></i>
                    </button>
                </div>
                
                <!-- GAVETA DE OPÇÕES -->
                <!-- IDE Copilot — 2026-12-07: Estilo rotula o select; Imagem é botão nativo e a gaveta fecha com Esc devolvendo foco. -->
                <div id="<?= $drawer_id_prefix ?>-gaveta-opcoes" class="gaveta-opcoes" aria-hidden="true" inert>
                    <label for="<?= $drawer_id_prefix ?>-vibe-comentario" class="btn-toggle-gaveta">
                        <i class="fas fa-palette" aria-hidden="true"></i> Estilo
                    </label>
                    <div class="customizacao-rapida">
                        <select name="pref_vibe_comentario" id="<?= $drawer_id_prefix ?>-vibe-comentario" class="input-mini" aria-label="Estilo visual do comentário">
                            <option value="vibe-glass" <?php echo ($vibe_default == 'vibe-glass') ? 'selected' : ''; ?>>Glass</option>
                            <option value="vibe-neon" <?php echo ($vibe_default == 'vibe-neon') ? 'selected' : ''; ?>>Neon</option>
                            <option value="vibe-dark" <?php echo ($vibe_default == 'vibe-dark') ? 'selected' : ''; ?>>Dark</option>
                            <option value="vibe-light" <?php echo ($vibe_default == 'vibe-light') ? 'selected' : ''; ?>>Light</option>
                            <option value="vibe-ads" <?php echo ($vibe_default == 'vibe-ads') ? 'selected' : ''; ?>>ADS (Overclock)</option>
                        </select>
                        <input type="color" name="pref_cor_borda" id="<?= $drawer_id_prefix ?>-cor-borda" class="color-mini" value="<?php echo $cor_default; ?>" aria-label="Cor da borda do comentário">
                    </div>
                    <button type="button" id="<?= $drawer_id_prefix ?>-btn-anexar-img" class="btn-attach-opcao" aria-label="Anexar imagem ao comentário" aria-controls="<?= $drawer_id_prefix ?>-input-img-comentario"><i class="fas fa-image" aria-hidden="true"></i> Imagem</button>
                    <button type="button" id="<?= $drawer_id_prefix ?>-btn-gif" class="btn-attach-opcao btn-gif" aria-label="Buscar GIFs ou stickers para comentário">
                        <i class="fas fa-grin-tongue-squint" aria-hidden="true"></i> GIF/Sticker
                    </button>
                </div>
                
                <input type="file" name="imagem_comentario" id="<?= $drawer_id_prefix ?>-input-img-comentario" accept="image/*" style="display:none;">
                <form action="enviar-comentario.php" method="POST" enctype="multipart/form-data" class="form-chat" id="<?= $drawer_id_prefix ?>-form-comentario" style="display: none;">
                    <input type="hidden" name="id_mensagem" value="<?php echo $id; ?>">
                    <input type="hidden" name="parent_id" id="<?= $drawer_id_prefix ?>-input_parent_id" value="">
                    <input type="hidden" name="pref_vibe_comentario" id="<?= $drawer_id_prefix ?>-hidden-vibe" value="">
                    <input type="hidden" name="pref_cor_borda" id="<?= $drawer_id_prefix ?>-hidden-cor" value="">
                    <textarea name="comentario" id="<?= $drawer_id_prefix ?>-hidden-textarea"></textarea>
                    <input type="hidden" name="csrf_token" id="<?= $drawer_id_prefix ?>-csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="gif_url" id="<?= $drawer_id_prefix ?>-gif-url-comentario" value="">
                </form>
                <input type="text" name="honeypot" class="honeypot" tabindex="-1" autocomplete="off" style="display: none !important; position: absolute; left: -9999px;">
            </section>
        </footer>
    <?php endif; ?>
</div>

<script>

// ✨ DJÊ – 2026-11-29 (auditoria a11y / drawer de comentários):
//    - Listener de input do campoTexto convertido para function() (preserva
//      o contexto this no auto-resize e na atualização de #char-count).
//    - Indicadores de resposta (.indicador-resposta), botões de opções (⋯) e
//      #gaveta-opcoes padronizados com ARIA e suporte a Enter/Espaço.

(function inicializarDrawerJS() {
    console.log('[DRAWER] Iniciando JS interno...');
    if (typeof window._drawerDocClick === 'function') {
        document.removeEventListener('click', window._drawerDocClick);
        window._drawerDocClick = null;
    }
    if (typeof window._drawerGifHandler === 'function') {
        document.removeEventListener('gifSelecionado', window._drawerGifHandler);
        window._drawerGifHandler = null;
    }
    if (window._drawerJSInitialized) {
        if (window._drawerPollingInterval) {
            clearInterval(window._drawerPollingInterval);
            window._drawerPollingInterval = null;
        }
    }
    window._drawerJSInitialized = true;

    if (typeof AnexosManager !== 'undefined' && AnexosManager.init) {
        AnexosManager.init();
    }

    const DRAWER_ID_PREFIX = <?= json_encode($drawer_id_prefix) ?>;
    const GIF_TARGET_ID = `${DRAWER_ID_PREFIX}-gif-url-comentario`;
    const GIPHY_SCRIPT_URL = <?= json_encode($giphy_script_url, JSON_UNESCAPED_SLASHES) ?>;
    const wrapper = document.getElementById('drawer-comentarios-wrapper');
    if (!wrapper) return;

    const listaComentarios = wrapper.querySelector('.lista-comentarios-social');
    if (!listaComentarios) return;

    const POST_ID = <?php echo (int)$id; ?>;
    const IS_CASCATA = <?= json_encode($pref_estilo_comentario === 'cascata') ?>;
    const campoTexto = wrapper.querySelector('.textarea-chat');
    const contadorChar = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-char-count`);
    const btnEnviar = wrapper.querySelector('.btn-enviar-chat');
    const btnGaveta = wrapper.querySelector('.btn-attach-gaveta');
    const gaveta = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-gaveta-opcoes`);
    const inputFile = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-input-img-comentario`);
    const hiddenVibe = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-hidden-vibe`);
    const hiddenCor = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-hidden-cor`);
    const hiddenTextarea = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-hidden-textarea`);
    const selectVibe = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-vibe-comentario`);
    const inputCor = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-cor-borda`);
    const form = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-form-comentario`);
    const inputParent = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-input_parent_id`);
    const indicador = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-resposta-indicador`);
    const textoNome = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-texto-nome-resposta`);
    const gifInput = wrapper.querySelector(`#${GIF_TARGET_ID}`);
    
    let gavetaAberta = false;

    function carregarGiphy() {
        if (typeof window.abrirGiphyModal === 'function' && typeof window.setGiphyTarget === 'function') {
            return Promise.resolve();
        }
        if (!window._fendaGiphyLoadPromise) {
            window._fendaGiphyLoadPromise = new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = GIPHY_SCRIPT_URL;
                script.onload = () => {
                    if (typeof window.abrirGiphyModal === 'function' && typeof window.setGiphyTarget === 'function') {
                        resolve();
                    } else {
                        reject(new Error('O seletor GIPHY carregou sem expor as funções esperadas.'));
                    }
                };
                script.onerror = () => reject(new Error(`Não foi possível carregar ${GIPHY_SCRIPT_URL}.`));
                document.head.appendChild(script);
            }).catch((error) => {
                window._fendaGiphyLoadPromise = null;
                throw error;
            });
        }
        return window._fendaGiphyLoadPromise;
    }

    // IDE Copilot — 2026-12-07: Mantém o nome acessível do seletor sincronizado com o estilo atualmente escolhido.
    function atualizarAriaLabelEstilo() {
        if (!selectVibe) return;
        const opcao = selectVibe.options[selectVibe.selectedIndex];
        if (opcao) selectVibe.setAttribute('aria-label', `Estilo visual do comentário: ${opcao.textContent.trim()}`);
    }
    if (selectVibe) {
        atualizarAriaLabelEstilo();
        selectVibe.addEventListener('change', atualizarAriaLabelEstilo);
    }

    function verificarConteudo() {
        if (typeof AnexosManager !== 'undefined' && AnexosManager.verificarConteudo) {
            AnexosManager.verificarConteudo();
            return;
        }
        const temTexto = campoTexto && campoTexto.value.trim().length > 0;
        const temImagem = inputFile && inputFile.files && inputFile.files.length > 0;
        const temGif = gifInput && gifInput.value !== '';
        const temMidia = temImagem || temGif;
        if (temTexto || temMidia) {
            btnEnviar.classList.add('visivel');
            btnEnviar.style.display = 'flex';
            btnGaveta.style.display = 'none';
        } else {
            btnEnviar.classList.remove('visivel');
            btnEnviar.style.display = 'none';
            btnGaveta.style.display = 'flex';
        }
    }

    if (campoTexto) {
        campoTexto.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = this.scrollHeight + 'px';
            if (contadorChar) contadorChar.textContent = (500 - this.value.length);
            verificarConteudo();
        });
        verificarConteudo();
    }

    if (btnGaveta && gaveta) {
        btnGaveta.addEventListener('click', (e) => {
            e.stopPropagation();
            gavetaAberta = !gavetaAberta;
            gaveta.inert = !gavetaAberta;
            gaveta.setAttribute('aria-hidden', gavetaAberta ? 'false' : 'true');
            gaveta.style.display = gavetaAberta ? 'flex' : 'none';
            btnGaveta.setAttribute('aria-expanded', gavetaAberta ? 'true' : 'false');
            if (gavetaAberta && selectVibe) selectVibe.focus();
        });
        window._drawerDocClick = (e) => {
            if (!btnGaveta.contains(e.target) && !gaveta.contains(e.target)) {
                gaveta.inert = true;
                gaveta.setAttribute('aria-hidden', 'true');
                gaveta.style.display = 'none';
                gavetaAberta = false;
                if (btnGaveta) btnGaveta.setAttribute('aria-expanded', 'false');
            }
        };
        document.addEventListener('click', window._drawerDocClick);
    }

    const btnGif = wrapper.querySelector('.btn-gif');
    if (btnGif) {
        btnGif.addEventListener('click', () => {
            carregarGiphy()
                .then(() => {
                    window.setGiphyTarget(GIF_TARGET_ID);
                    window.abrirGiphyModal();
                })
                .catch((error) => {
                    console.error('[DRAWER] Não foi possível abrir o seletor GIPHY:', error);
                    if (typeof window.exibirToast === 'function') {
                        window.exibirToast('Não foi possível carregar GIFs. Tente novamente.', 'erro');
                    }
                });
        });
    }

    // IDE Copilot — 2026-12-07: Esc fecha as opções sem capturar teclas do fallback TranslateL.
    wrapper.addEventListener('keydown', (event) => {
        if (!gavetaAberta || event.key !== 'Escape') return;
        if (event.target instanceof Element && event.target.closest('.translate-l-fallback')) return;
        event.preventDefault();
        event.stopPropagation();
        gaveta.inert = true;
        gaveta.setAttribute('aria-hidden', 'true');
        gaveta.style.display = 'none';
        gavetaAberta = false;
        if (btnGaveta) btnGaveta.setAttribute('aria-expanded', 'false');
        if (btnGaveta && btnGaveta.offsetParent !== null) btnGaveta.focus();
        else if (campoTexto) campoTexto.focus();
    });

    const btnAnexarImg = wrapper.querySelector(`#${DRAWER_ID_PREFIX}-btn-anexar-img`);
    if (btnAnexarImg && inputFile) {
        btnAnexarImg.addEventListener('click', () => inputFile.click());
    }

    if (inputFile) {
        inputFile.addEventListener('change', function() {
            if (this.files.length > 0) {
                for (let i = 0; i < this.files.length; i++) {
                    const file = this.files[i];
                    if (typeof window.adicionarAnexo === 'function') window.adicionarAnexo(file);
                }
                this.value = '';
                verificarConteudo();
            }
        });
    }

    window._drawerGifHandler = function(e) {
        if (!e.detail || e.detail.targetId !== GIF_TARGET_ID) return;
        if (e.detail && e.detail.url) {
            if (typeof window.adicionarGif === 'function') window.adicionarGif(e.detail.url);
            if(inputFile) inputFile.value = '';
            verificarConteudo();
        }
    };
    document.addEventListener('gifSelecionado', window._drawerGifHandler);

    function atualizarHiddenPrefs() {
        if (hiddenVibe) hiddenVibe.value = selectVibe.value;
        if (hiddenCor) hiddenCor.value = inputCor.value;
        if (hiddenTextarea) hiddenTextarea.value = campoTexto.value;
    }

    if (form && btnEnviar) {
        const novoBtnEnviar = btnEnviar.cloneNode(true);
        btnEnviar.parentNode.replaceChild(novoBtnEnviar, btnEnviar);
        
        novoBtnEnviar.addEventListener('click', function(e) {
            e.preventDefault();
            const textoAtual = campoTexto ? campoTexto.value.trim() : '';
            let temAnexo = false;
            if (typeof AnexosManager !== 'undefined' && AnexosManager.anexos) {
                temAnexo = AnexosManager.anexos.length > 0;
            } else {
                const gifInput = wrapper.querySelector('input[name="gif_url"]');
                temAnexo = (inputFile && inputFile.files && inputFile.files.length > 0) || (gifInput && gifInput.value !== '');
            }

            if (textoAtual === '' && !temAnexo) {
                if (typeof window.exibirBalao === 'function') window.exibirBalao('Escreva algo ou adicione uma imagem/GIF.', 'info');
                return;
            }

            atualizarHiddenPrefs();

            let formData;
            if (typeof AnexosManager !== 'undefined' && AnexosManager.prepararFormData) {
                formData = AnexosManager.prepararFormData(form);
            } else {
                formData = new FormData(form);
                if (inputFile && inputFile.files && inputFile.files[0]) {
                    formData.append('imagem_comentario', inputFile.files[0]);
                }
                const gifInput = wrapper.querySelector('input[name="gif_url"]');
                if (gifInput && gifInput.value) {
                    formData.append('gif_url', gifInput.value);
                }
            }
            
            novoBtnEnviar.disabled = true;
            novoBtnEnviar.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i>';

            fetch('enviar-comentario.php', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    if (typeof window.exibirBalao === 'function') window.exibirBalao('Enviado!', 'sucesso');
                    const parentIdEnviado = inputParent.value;
                    campoTexto.value = '';
                    campoTexto.style.height = 'auto';
                    inputParent.value = '';
                    if (indicador) indicador.classList.remove('visivel');
                    if (contadorChar) contadorChar.textContent = '500';
                    if (typeof AnexosManager !== 'undefined' && AnexosManager.limparTodos) {
                        AnexosManager.limparTodos();
                    } else {
                        if (inputFile) inputFile.value = '';
                        const gifInput = wrapper.querySelector('input[name="gif_url"]');
                        if (gifInput) gifInput.value = '';
                    }
                    if (gaveta) {
                        gaveta.inert = true;
                        gaveta.setAttribute('aria-hidden', 'true');
                        gaveta.style.display = 'none';
                    }
                    gavetaAberta = false;
                    if (btnGaveta) btnGaveta.setAttribute('aria-expanded', 'false');
                    verificarConteudo();
                    
                    if (IS_CASCATA && parentIdEnviado) {
                        const paiItem = document.getElementById('comentario-' + parentIdEnviado);
                        if (paiItem) {
                            const paiLinha = paiItem.closest('.comentario-linha');
                            if (paiLinha) {
                                const nivelPaiClass = Array.from(paiLinha.classList).find(c => c.startsWith('nivel-'));
                                let nivel = nivelPaiClass ? Math.min(parseInt(nivelPaiClass.replace('nivel-', '')) + 1, 2) : 1;
                                
                                const tempDiv = document.createElement('div');
                                tempDiv.innerHTML = data.html;
                                const novaLinha = tempDiv.firstElementChild;
                                if (novaLinha) {
                                    novaLinha.classList.add('nivel-' + nivel);
                                    paiLinha.appendChild(novaLinha);
                                }
                            }
                        }
                    } else {
                        listaComentarios.insertAdjacentHTML('beforeend', data.html);
                    }
                    if (typeof window.initLightboxGlobal === 'function') window.initLightboxGlobal();
                } else {
                    if (typeof window.exibirBalao === 'function') window.exibirBalao(data.message || 'Erro', 'erro');
                }
            })
            .catch(err => {
                console.error(err);
                if (typeof window.exibirBalao === 'function') window.exibirBalao('Erro de rede', 'erro');
            })
            .finally(() => {
                novoBtnEnviar.disabled = false;
                novoBtnEnviar.innerHTML = '<i class="fas fa-paper-plane" aria-hidden="true"></i>';
            });
        });
    }

    window.prepararResposta = function(id, username) {
        if (inputParent) inputParent.value = parseInt(id);
        if (indicador && textoNome) {
            textoNome.textContent = `Respondendo a ${username}...`;
            indicador.classList.add('visivel');
        }
        if (campoTexto) {
            campoTexto.placeholder = "Escreva sua resposta...";
            campoTexto.classList.add('com-resposta');
            campoTexto.focus();
            verificarConteudo();
        }
    };

    window.cancelarResposta = function() {
        if (inputParent) inputParent.value = '';
        if (indicador) indicador.classList.remove('visivel');
        if (campoTexto) {
            campoTexto.placeholder = "Digite sua mensagem...";
            campoTexto.classList.remove('com-resposta');
            verificarConteudo();
        }
    };

    let ultimoId = 0;
    listaComentarios.querySelectorAll('.comentario-item').forEach(el => {
        const match = el.id && el.id.match(/^comentario-(\d+)$/);
        if (match) {
            const num = parseInt(match[1], 10);
            if (!isNaN(num) && num > ultimoId) ultimoId = num;
        }
    });

    function buscarNovos() {
        if (!document.getElementById('drawer-comentarios-wrapper')) {
            if (window._drawerPollingInterval) {
                clearInterval(window._drawerPollingInterval);
                window._drawerPollingInterval = null;
            }
            return;
        }

        const url = `includes/comentarios-novos.php?id_mensagem=${POST_ID}&ultimo_id=${ultimoId}&_=${Date.now()}`;
        fetch(url)
            .then(res => res.json())
            .then(data => {
                if (!data || data.status !== 'success' || !data.novos) return;
                
                const semComentarios = listaComentarios.querySelector('.sem-comentarios');
                if (semComentarios) semComentarios.remove();

                data.novos.forEach(novo => {
                    if (document.getElementById('comentario-' + novo.id)) return;
                    
                    if (IS_CASCATA && novo.parent_id) {
                        const paiItem = document.getElementById('comentario-' + novo.parent_id);
                        if (paiItem) {
                            const paiLinha = paiItem.closest('.comentario-linha');
                            if (paiLinha) {
                                const nivelPaiClass = Array.from(paiLinha.classList).find(c => c.startsWith('nivel-'));
                                let nivel = nivelPaiClass ? Math.min(parseInt(nivelPaiClass.replace('nivel-', '')) + 1, 2) : 1;
                                
                                const tempDiv = document.createElement('div');
                                tempDiv.innerHTML = novo.html;
                                const novaLinha = tempDiv.firstElementChild;
                                if (novaLinha) {
                                    novaLinha.classList.add('nivel-' + nivel);
                                    paiLinha.appendChild(novaLinha);
                                }
                            }
                        } else {
                            listaComentarios.insertAdjacentHTML('beforeend', novo.html);
                        }
                    } else {
                        listaComentarios.insertAdjacentHTML('beforeend', novo.html);
                    }
                });
                ultimoId = data.ultimo_id;
                if (typeof window.initLightboxGlobal === 'function') window.initLightboxGlobal();
            })
            .catch(err => console.warn('[DRAWER POLLING] Erro:', err));
    }

    if (!window._drawerPollingInterval) {
        window._drawerPollingInterval = setInterval(buscarNovos, 4000);
        setTimeout(buscarNovos, 500);
    }

    if (typeof window.initLightboxGlobal === 'function') window.initLightboxGlobal();

})();
</script>