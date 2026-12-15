<?php
// footer.php
// 🔥 BLINDAGEM: garante que $basePath sempre tenha um valor válido
// (evita warning de variável indefinida caso o header não seja incluído)
$basePath = $basePath ?? '';
$u_id = $_SESSION['usuario_id'] ?? 0;

// ==================== SENSOR DE ASSETS AUTOMÁTICO (FALLBACK) ====================
// A função asset_versao() já deve estar definida no header.php, mas garantimos fallback seguro
if (!function_exists('asset_versao')) {
    function asset_versao($path)
    {
        $fullPath = __DIR__ . '/../' . $path;
        if (file_exists($fullPath)) {
            return $path . '?v=' . filemtime($fullPath);
        }
        return $path . '?v=1.0.0'; // Fallback de segurança
    }
}
?>
<footer class="footer-global">

    <!-- ============================================ -->
    <!-- CONTEÚDO INSTITUCIONAL (será escondido no comentarios-post) -->
    <!-- ============================================ -->
    <div class="footer-texto-institucional">
        <p><strong>Aviso:</strong> "A Fenda" é uma plataforma independente e colaborativa. Não possuímos vínculo administrativo ou oficial com a UNIFEV. O conteúdo é de responsabilidade exclusiva de seus autores.</p>

        <p class="fenda-contato">
            <strong>Entre em contato:
                <a href="tel:011140670707070">(011) 1406 7070 7070</a> ou um e-mail para
                <a href="mailto:contato.fev@fendauniversity.com.br">contato.fev@fendauniversity.com.br</a>
            </strong>
        </p>

        <p>&copy; <?php echo date('Y'); ?> Desenvolvido por Leonardo - Todos os Direitos Reservados</p>
    </div>
    <!-- FIM DO CONTEÚDO INSTITUCIONAL -->
</footer>

<!-- MODAIS, TOOLBARS, SCRIPTS E ÁUDIO (PERMANECEM EM TODAS AS PÁGINAS) -->

<?php if ($u_id > 0): ?>
    <div id="drawer-backdrop" class="drawer-backdrop" onclick="fecharPerfilDrawer()"></div>
    
<!-- ✨ DJÊ – 2026-11-27: alterado de role="region" para role="dialog" + aria-modal="true"
         para leitores de tela (TalkBack/VoiceOver) isolarem a navegação dentro da gaveta -->
    <div id="perfil-drawer"
        class="drawer-perfil-container"
        role="dialog"
        aria-modal="true"
        aria-label="Configurações de Perfil"
        aria-hidden="true"
        inert>

        <button type="button" class="btn-fechar-drawer" onclick="fecharPerfilDrawer()" aria-label="Fechar">
            <i class="fas fa-times"></i>
        </button>

        <div id="conteudo-perfil"></div>
    </div>
<?php endif; ?>


<?php include_once 'toolbar.php'; ?>
<?php
// Inclui o Nexus apenas se NÃO estiver em páginas de comunidade
$paginas_comunidade = ['comunidade.php', 'lista-comunidades.php', 'criar-comunidade.php', 'editar-comunidade.php'];
$pagina_atual = basename($_SERVER['PHP_SELF']);
if (!in_array($pagina_atual, $paginas_comunidade)) {
    include 'nexus.php';
}
?>

<div id="notificacao-status-global" class="sr-only" aria-live="polite" role="status" aria-atomic="true"></div>
<!-- IDE Copilot — 2026-12-14: live region assertiva global para anunciar erros sem alterar a apresentação visual. -->
<div id="notificacao-alerta-global" class="sr-only" role="alert" aria-live="assertive" aria-atomic="true"></div>

<?php if (isset($_SESSION['usuario_id'])): ?>
    <button type="button" class="fab-postar" onclick="abrirModalPost()" title="Sussurrar para a Fenda" aria-label="Sussurrar para a Fenda (Criar nova publicação)">
        <i class="fas fa-plus" aria-hidden="true"></i>
    </button>

    <div id="modal-postar-fenda" class="fenda-modal-overlay" style="display:none;" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="titulo-modal-postar">
        <div class="fenda-modal-content">
            <h2 id="titulo-modal-postar" class="sr-only">Criar Nova Publicação</h2>
            <button type="button" onclick="fecharModalPost()" class="btn-fechar-modal" aria-label="Fechar janela modal">&times;</button>
            <div class="modal-body-ajuste">
                <?php include 'includes/card-postar.php'; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Modal de Sair -->
<div id="modal-sair-fenda" class="fenda-modal-overlay" style="display:none;" role="alertdialog" aria-modal="true" aria-hidden="true" aria-labelledby="titulo-modal-sair" aria-describedby="desc-modal-sair">
    <div class="fenda-modal-content">
        <div class="fenda-modal-icon" aria-hidden="true">⚓</div>
        <h2 id="titulo-modal-sair">Vai zarpar, marujo?</h2>
        <p id="desc-modal-sair">Tem certeza que deseja sair da Fenda e voltar para a terra firme?</p>
        <div class="fenda-modal-buttons">
            <button type="button" onclick="fecharModalSair()" class="btn-ficar-terra"> Ficar em Terra Firme</button>
            <a href="logout.php" class="btn-zarpar" role="button"> Zarpar (Sair)</a>
        </div>
    </div>
</div>

<!-- Áudio de background -->
<audio id="som-oceano" loop preload="none" aria-hidden="true">
    <source src="sons/oceano.opus" type="audio/opus">
    <source src="sons/oceano.m4a" type="audio/mp4">
    <source src="sons/oceano.mp3" type="audio/mpeg">
</audio>


<?php if (isset($_SESSION['usuario_id'])):
    $stmt_footer = $conn->prepare("SELECT pref_som_trilha, pref_som_notif, pref_bolhas, pref_pip, pref_badge, pref_notif_comunidade FROM usuarios WHERE id = ?");
    $stmt_footer->bind_param("i", $_SESSION['usuario_id']);
    $stmt_footer->execute();
    $res_pref = $stmt_footer->get_result()->fetch_assoc();
?>
    <input type="hidden" name="pref_som_trilha" id="input_pref_som_trilha" value="<?php echo $res_pref['pref_som_trilha'] ?? 'ondas'; ?>">
    <input type="hidden" name="pref_som_notif" id="input_pref_som_notif" value="<?php echo $res_pref['pref_som_notif'] ?? 'padrao'; ?>">
    <input type="hidden" name="pref_bolhas" id="input_pref_bolhas" value="<?php echo $res_pref['pref_bolhas'] ?? 1; ?>">
    <input type="hidden" name="pref_pip" id="input_pref_pip" value="<?php echo $res_pref['pref_pip'] ?? 0; ?>">
    <input type="hidden" name="pref_badge" id="input_pref_badge" value="<?php echo $res_pref['pref_badge'] ?? 1; ?>">
    <!--  NOVO: Input hidden para preferência de swipe do Balanga Teras -->
    <input type="hidden" name="pref_swipe_balanga" id="input_pref_swipe_balanga" value="<?php echo $res_pref['pref_swipe_balanga'] ?? 0; ?>">
    <!--  NOVO: Input hidden para preferência de notificações da comunidade -->
    <input type="hidden" name="pref_notif_comunidade" id="input_pref_notif_comunidade" value="<?php echo $res_pref['pref_notif_comunidade'] ?? 1; ?>">

    <!--  CSRF Token (global) - adicionado aqui -->
    <input type="hidden" name="csrf_token" id="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
<?php endif; ?>

<!-- ==================== DIALOG DE CONFIRMAÇÃO (NATIVO - GLOBAL) ==================== -->
<dialog id="dialog-confirmacao" class="dialog-confirmacao">
    <div class="dialog-conteudo">
        <h3 id="dialog-titulo">⚠️ Confirmação</h3>
        <p id="dialog-mensagem">Deseja realmente excluir?</p>
        <div class="dialog-botoes">
            <button id="dialog-btn-sim" class="dialog-btn dialog-btn-sim">SIM, EXCLUIR</button>
            <button id="dialog-btn-nao" class="dialog-btn dialog-btn-nao">CANCELAR</button>
        </div>
    </div>
</dialog>

<!-- CONFIGURAÇÕES GLOBAIS PARA O JAVASCRIPT    -->
<?php if (isset($_SESSION['usuario_id'])):
    // Tenta pegar da query do footer, se não existir, tenta da sessão, se não, assume 1 (ativo)
    $pref_badge = $res_pref['pref_badge'] ?? $_SESSION['pref_badge'] ?? 1;
?>
    <script>
        window.FendaConfig = window.FendaConfig || {};
        window.FendaConfig.badgeAtivo = <?php echo ($pref_badge == 1) ? 'true' : 'false'; ?>;
        console.log('[FendaConfig] badgeAtivo =', window.FendaConfig.badgeAtivo);
    </script>
<?php endif; ?>

<!-- ============================================================
     LIGHTBOX UNIVERSAL – MODAL PARA POSTS
     ============================================================ -->
<div id="lightbox-modal" class="lightbox-overlay" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="lightbox-titulo" aria-hidden="true" inert>
    <div class="lightbox-content">
        <h2 id="lightbox-titulo" class="sr-only">Detalhes da publicação</h2>
        <button type="button" class="lightbox-fechar-btn" onclick="fecharLightbox()" aria-label="Fechar">
            <i class="fas fa-times" aria-hidden="true"></i>
        </button>
        <div id="lightbox-body">
            <!-- O conteúdo será carregado via AJAX -->
        </div>
    </div>
</div>

<script src="<?= asset_versao('js/fenda-drawer.js') ?>"></script>
<!-- SCRIPTS PRINCIPAIS (CARREGADOS NO RODAPÉ)  -->
<script src="<?= asset_versao('js/fenda-main.js') ?>"></script>
<script src="<?= asset_versao('js/fenda-acoes.js') ?>"></script>

<!-- ESCUDO DOS 99,999% - CONTROLLER CHANGE     -->
<script>
        (function() {
        if ('serviceWorker' in navigator) {
            // 🔥 BLINDAGEM: garante que $basePath sempre tenha um valor válido
            // (evita warning de variável indefinida caso o header não seja incluído)
            const basePath = '<?= $basePath ?? '' ?>';

            navigator.serviceWorker.addEventListener('controllerchange', function() {
                console.log('[PWA] Service Worker atualizou. Recarregando página.');
                window.location.reload();
            });

            if (!localStorage.getItem('fenda_sw_exorcism_done_v1')) {
                window.addEventListener('load', function() {
                    navigator.serviceWorker.register(basePath + '/sw.js')
                        .then(function(registration) {
                            console.log('[PWA] SW registrado (fallback):', registration.scope);
                        })
                        .catch(function(error) {
                            console.warn('[PWA] Falha no registro:', error);
                        });
                });
            }
        }
    })();
</script>

<script src="<?= asset_versao('js/motor-sessoes.js') ?>"></script>

</body>

</html>