<?php
include_once __DIR__ . '/../conexao.php';

// ==================== SENSOR DE ASSETS AUTOMÁTICO ====================
// Gera URL com timestamp da última modificação do arquivo para quebrar cache do navegador

function asset_versao($path)
{
    $fullPath = __DIR__ . '/../' . $path;
    if (file_exists($fullPath)) {
        return $path . '?v=' . filemtime($fullPath);
    }
    return $path . '?v=1.0.0';
}

// ==================== SESSÃO E CONTEXTO ====================
$u_id = $_SESSION['usuario_id'] ?? 0;

// ==================== ROTA E ESTADO DA PÁGINA ====================
$pagina_atual = basename($_SERVER['PHP_SELF']);
$is_post_page = ($pagina_atual === 'comentarios-post.php');

// ==================== PREFERÊNCIAS DEFAULT ====================
$pref_swipe_real = 0;
$pref_swipe_balanga = 0;
$pref_estilo_comentario = 'whatsapp';


if ($u_id > 0 && isset($conn)) {
    // Preferência de swipe do feed
    $stmt_pref = $conn->prepare("SELECT pref_swipe FROM usuarios WHERE id = ?");
    $stmt_pref->bind_param("i", $u_id);
    $stmt_pref->execute();
    $resultado_header_pessoal = $stmt_pref->get_result()->fetch_assoc();
    $pref_swipe_real = $resultado_header_pessoal['pref_swipe'] ?? 0;
    $stmt_pref->close();

    // Preferência de swipe do Balanga Teras (apenas se estiver na página)
    if ($pagina_atual == 'balanga-teras.php') {
        $stmt_balanga = $conn->prepare("SELECT pref_swipe_balanga FROM usuarios WHERE id = ?");
        $stmt_balanga->bind_param("i", $u_id);
        $stmt_balanga->execute();
        $resultado_balanga = $stmt_balanga->get_result()->fetch_assoc();
        $pref_swipe_balanga = $resultado_balanga['pref_swipe_balanga'] ?? 0;
        $stmt_balanga->close();
    }
}

// 🫧 HORIZONTE – 2026-10-20: Busca pref_estilo_comentario direto do banco
// (não depende da sessão, que só é populada em auth-bridge/confirma-login)
$pref_estilo_comentario = 'whatsapp';
if ($u_id > 0 && isset($conn)) {
    $stmt_estilo = $conn->prepare("SELECT pref_estilo_comentario FROM usuarios WHERE id = ?");
    $stmt_estilo->bind_param("i", $u_id);
    $stmt_estilo->execute();
    $res_estilo = $stmt_estilo->get_result()->fetch_assoc();
    $pref_estilo_comentario = $res_estilo['pref_estilo_comentario'] ?? 'whatsapp';
    $stmt_estilo->close();
}

$ativar_modo_app = ($pref_swipe_real == 1 && $pagina_atual == 'feed.php');
$ativar_modo_tinder = ($pref_swipe_balanga == 1 && $pagina_atual == 'balanga-teras.php');

$classe_tema = $tema_classe ?? '';
$classe_pref = ($ativar_modo_app) ? 'modo-swipe-ativo feed-empilhado' : 'allow-hover';
$classe_tinder = $ativar_modo_tinder ? 'modo-tinder-ativo' : '';

$classe_estilo = 'estilo-' . $pref_estilo_comentario;

$classes_finais = trim($ativar_modo_app ? "$classe_pref $classe_tema $classe_estilo" : "$classe_pref $classe_tema $classe_tinder is-touch-device $classe_estilo");
?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="theme-color" content="#1a1a2eb6">
    <meta name="description" content="A Fenda - Spotted Universitário da UNIFEV. Compartilhe ideias, comentários e interaja com a comunidade de forma anônima ou pública.">
    <meta name="keywords" content="spotted, unifev, spotted universitário, fenda, comunidade, votuporanga">
    <meta name="author" content="A Fenda">
    <meta property="og:title" content="A Fenda - Spotted Universitário">
    <meta property="og:description" content="A comunidade digital da UNIFEV. Participe com comentários, reações e muito mais.">
    <meta property="og:image" content="https://fendauniversity.com.br/uploads/ui/favicon.png">
    <meta property="og:url" content="www.fendauniversity.com.br">
    <meta property="og:type" content="website">
    <meta name="twitter:card" content="summary">

    <title>A Fenda - Spotted Universitário (Votuporanga)</title>

    <!-- PWA Manifest -->
    <?php
    // 🔥 CÁLCULO DE BASE PATH HÍBRIDO (serverless-safe)
    $request_path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $basePath = preg_replace('#/[^/]*\.php$#', '', $request_path);
    $basePath = rtrim($basePath, '/');
    ?>
    <link rel="manifest" href="<?= $basePath ?>/manifest.json">

    <!-- CSS com Cache Busting Automático -->
    <link rel="stylesheet" href="<?= asset_versao('css/root.css') ?>">
    <link rel="stylesheet" href="<?= asset_versao('css/layout.css') ?>">
    <link rel="stylesheet" href="<?= asset_versao('css/formularios.css') ?>">
    <link rel="stylesheet" href="<?= asset_versao('css/animacoes.css') ?>">

    <!-- Central do Habitante ( antigo feed-pessoal.php) -->
    <?php if ($pagina_atual == 'central.php'): ?>
        <link rel="stylesheet" href="<?= asset_versao('css/central.css') ?>">
    <?php endif; ?>

    <!-- 🔥 PERFIL PÚBLICO (ver-perfil.php, gerenciar-depoimentos.php, escrever-depoimento.php) -->
    <?php if (in_array($pagina_atual, ['ver-perfil.php', 'gerenciar-depoimentos.php', 'escrever-depoimento.php'])): ?>
        <link rel="stylesheet" href="<?= asset_versao('css/perfil-publico.css') ?>">
    <?php endif; ?>

    <!-- 🔥 COMUNIDADES -->
    <?php if (in_array($pagina_atual, ['lista-comunidades.php', 'comunidade.php', 'criar-comunidade.php', 'editar-comunidade.php'])): ?>
        <link rel="stylesheet" href="<?= asset_versao('css/comunidades.css') ?>">
    <?php endif; ?>

    <!-- Lightbox -->
    <?php if ($pagina_atual == 'feed.php' || $pagina_atual == 'ver-perfil.php' || $pagina_atual == 'balanga-teras.php' || $pagina_atual == 'comentarios-post.php' || $pagina_atual == 'central.php' || $pagina_atual == 'comunidade.php'): ?>
        <link rel="stylesheet" href="<?= asset_versao('css/lightbox.css') ?>">
    <?php endif; ?>

    <?php if ($pagina_atual == 'feed.php' || $pagina_atual == 'ver-perfil.php' || $pagina_atual == 'perdidos.php' || $pagina_atual == 'comunidade.php' || $pagina_atual == 'central.php'): ?>
        <link rel="stylesheet" href="<?= asset_versao('css/feed.css') ?>">
    <?php endif; ?>

        <!-- Comentários (Carrega no Feed, Central, Comunidade, Perfil e na página cheia) -->
    <?php if (in_array($pagina_atual, ['comentarios-post.php', 'feed.php', 'central.php', 'comunidade.php', 'ver-perfil.php'])): ?>
        <!-- Base (WhatsApp e Layout) -->
        <link rel="stylesheet" href="<?= asset_versao('css/comentarios.css') ?>">
        
        <!-- Cascata (Árvore e Drawer) - Carrega apenas se o usuário escolheu Cascata -->
        <?php if (($pref_estilo_comentario ?? 'whatsapp') === 'cascata'): ?>
            <link rel="stylesheet" href="<?= asset_versao('css/comentarios-cascata.css') ?>">
        <?php endif; ?>
    <?php endif; ?>

    <!-- Swipe só é necessário quando a preferência ativa o modo empilhado -->
    <?php if ($pagina_atual == 'feed.php' && $ativar_modo_app): ?>
        <link rel="stylesheet" href="<?= asset_versao('css/swipe.css') ?>">
    <?php endif; ?>

    <!-- Eventos -->
    <?php if (in_array($pagina_atual, ['balanga-teras.php', 'evento.php', 'criar-evento.php', 'swipe-eventos.php', 'editar-evento.php'])): ?>
        <link rel="stylesheet" href="<?= asset_versao('css/eventos.css') ?>">
    <?php endif; ?>

    <!-- Ícones e favicon -->
    <link rel="icon" type="image/png" href="uploads/ui/favicon.png">
    <link rel="apple-touch-icon" href="uploads/ui/favicon.png">

    <!-- Fontes e ícones externos -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- 🌅 FAGULHA — Skin hacker (Fase 4/5). Carrega sempre; só aplica
     quando [data-theme="hacker"] está no <html>. -->
    <link rel="stylesheet" href="<?= asset_versao('css/skin-hacker.css') ?>">
</head>

<body class="<?php echo $classes_finais; ?> <?php echo (isset($is_post_page) && $is_post_page) ? 'pagina-post' : ''; ?>">
    <header class="header-principal header-visivel">
        <div class="header-left">
            <div class="hamburger-floating-container">
                <button id="btn-menu-hamburguer"
                    aria-label="Abrir menu de navegação"
                    aria-expanded="false"
                    aria-controls="sidebar-fenda">
                    <svg class="btn-menu-hamburguer" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 7l6 -3l6 3l6 -3v13l-6 3l-6 -3l-6 3v-13" />
                        <path d="M9 12v.01" />
                        <path d="M6 13v.01" />
                        <path d="M17 15l-4 -4" />
                        <path d="M13 15l4 -4" />
                    </svg>
                </button>
            </div>

            <h1>A Fenda - Spotted Universitário</h1>
        </div>

        <?php if ($u_id > 0): ?>
            <div class="header-right">
                <div class="header-icons">
                    <a href="buscar-usuario.php" class="btn-header" title="Pesquisar Habitantes" aria-label="Pesquisar habitantes">
                        <i class="fas fa-search" aria-hidden="true"></i>
                    </a>

                    <!-- 🔥 ECO-04: Sino de Notificações acessível por teclado e leitor de tela -->
                    <div class="notificacao-wrapper">
                        <?php
                        $total_n = 0;
                        if (isset($conn)) {
                            $stmt_count_header = $conn->prepare("SELECT COUNT(*) as total FROM notificacoes WHERE usuario_id = ? AND lida = 0");
                            $stmt_count_header->bind_param("i", $u_id);
                            $stmt_count_header->execute();
                            $res_header_notif = $stmt_count_header->get_result()->fetch_assoc();
                            $total_n = (int)($res_header_notif['total'] ?? 0);
                        }

                        // IDE Copilot — 2026-12-14: informa a contagem inicial de não lidas ao leitor de tela.
                        $aria_notificacoes = $total_n === 0
                            ? 'Notificações, nenhuma não lida'
                            : ($total_n === 1
                                ? 'Notificações, 1 não lida'
                                : "Notificações, {$total_n} não lidas");
                        ?>
                        <button type="button" class="notificacao-trigger" 
                                onclick="toggleJanelaNotificacoes()" 
                                aria-label="<?php echo htmlspecialchars($aria_notificacoes, ENT_QUOTES, 'UTF-8'); ?>"
                                aria-expanded="false" 
                                aria-controls="dropdown-notificacoes">
                            <i class="fa-solid fa-bell" aria-hidden="true"></i>

                            <span id="badge-alertas" class="badge-alertas" style="<?php echo ($total_n > 0) ? '' : 'display:none;'; ?>">
                                <?php echo $total_n; ?>
                            </span>
                        </button>
                        
                        <div id="dropdown-notificacoes" class="notificacao-dropdown-content" aria-hidden="true">
                            <p style="padding:10px; color:#999;">Carregando fofocas...</p>
                        </div>
                    </div>

                    <!-- 🔥 ECO-05: Botão de configurações semântico em vez de <a href="#"> -->
                    <button type="button"
                        class="btn-config"
                        onclick="event.preventDefault(); abrirPerfilDrawer();"
                        title="Configurações do Perfil"
                        aria-label="Configurar seu perfil"
                        aria-expanded="false"
                        aria-controls="perfil-drawer">
                        <i class="fas fa-cog" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        <?php endif; ?>
    </header>

    <!-- ========================================== -->
    <!--  MOTOR GLOBAL DE TOASTS DA FENDA UNIVERSITY -->
    <!-- ========================================== -->
    <?php
    $exibir_toast = false;
    $toast_mensagem = "";
    $toast_classe = "";
    $toast_icone = "";

    // 🔴 1. CAPTURA DE ERROS GLOBAIS
    if (isset($_GET['erro'])) {
        $exibir_toast = true;
        $toast_classe = "toast-erro-global";
        $toast_icone = "fa-solid fa-triangle-exclamation";

        switch ($_GET['erro']) {
            case 'username_duplicado':
                $toast_mensagem = "Este nome de usuário já está em uso por outro habitante!";
                break;
            case 'username_espaco':
                $toast_mensagem = "O nome de usuário não pode conter espaços em branco!";
                break;
            case 'username_curto':
                $toast_mensagem = "Username muito curto! Escolha um com no mínimo 5 caracteres.";
                break;
            case 'perfil_invalido':
                $toast_mensagem = " Usuário não especificado ou inexistente.";
                break;
            default:
                $toast_mensagem = "Ops! Algo deu errado. Tente novamente.";
                break;
        }
    }

    // 🟢 2. CAPTURA DE SUCESSOS GLOBAIS
    if (isset($_GET['sucesso'])) {
        $exibir_toast = true;
        $toast_classe = "toast-sucesso-global";
        $toast_icone = "fa-solid fa-circle-check";

        switch ($_GET['sucesso']) {
            case 'perfil':
            case 'perfil_atualizado':
                $toast_mensagem = "Perfil atualizado com sucesso! ";
                break;
            case 'postado':
                $toast_mensagem = "Sussurro enviado com sucesso para a Fenda! ";
                break;
            default:
                $toast_mensagem = "Perfil atualizado com sucesso! ";
                break;
        }
    }

    // 🎬 3. RENDERIZAÇÃO DO TOAST
    if ($exibir_toast):
    ?>
        <div id="toast-fenda-global" class="toast-fenda <?php echo $toast_classe; ?>" role="alert" aria-live="assertive" aria-atomic="true">
            <i class="<?php echo $toast_icone; ?>" aria-hidden="true"></i>
            <span style="margin-left: 10px; z-index:999999;"><?php echo $toast_mensagem; ?></span>
        </div>

        <script>
            setTimeout(() => {
                const toastGlobal = document.getElementById('toast-fenda-global');
                if (toastGlobal) {
                    toastGlobal.style.opacity = '0';
                    setTimeout(() => toastGlobal.remove(), 500);
                }
                // IDE Copilot — 2026-12-14: remove apenas parâmetros de feedback, preservando query restante e hash.
                const url = new URL(window.location.href);
                url.searchParams.delete('erro');
                url.searchParams.delete('sucesso');
                window.history.replaceState({}, '', url.pathname + url.search + url.hash);
            }, 4000);
        </script>
    <?php endif; ?>

    <?php
    // IDE Copilot | 2026-12-03: Exibe feedbacks de sessao uma vez e preserva o estado do post inline.
    $flash_erro_post = is_string($_SESSION['erro_post'] ?? null) ? $_SESSION['erro_post'] : '';
    $mensagens_flash = [];
    $chaves_flash = [
        'erro_post' => 'erro',
        'sucesso_post' => 'sucesso',
        'erro_depoimento' => 'erro',
        'sucesso_depoimento' => 'sucesso',
        'erro_evento' => 'erro',
        'sucesso_evento' => 'sucesso',
        'erro_comunidade' => 'erro',
        'sucesso_comunidade' => 'sucesso',
    ];

    foreach ($chaves_flash as $chave => $tipo) {
        if (!isset($_SESSION[$chave])) {
            continue;
        }

        $mensagem = $_SESSION[$chave];
        unset($_SESSION[$chave]);

        if (is_string($mensagem) && trim($mensagem) !== '') {
            $mensagens_flash[] = [$mensagem, $tipo];
        }
    }

    if (isset($_SESSION['toast_mensagem'])) {
        $mensagem = $_SESSION['toast_mensagem'];
        $tipo = $_SESSION['toast_tipo'] ?? 'info';
        unset($_SESSION['toast_mensagem'], $_SESSION['toast_tipo']);

        if (is_string($mensagem) && trim($mensagem) !== '') {
            $tipo = in_array($tipo, ['erro', 'sucesso', 'info'], true) ? $tipo : 'info';
            $mensagens_flash[] = [$mensagem, $tipo];
        }
    }
    ?>

    <?php if ($mensagens_flash): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const mensagensFlash = <?php echo json_encode($mensagens_flash, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
                mensagensFlash.forEach(([mensagem, tipo], indice) => {
                    setTimeout(() => {
                        if (typeof window.exibirBalaoFenda === 'function') {
                            window.exibirBalaoFenda(mensagem, tipo);
                        }
                    }, indice * 2800);
                });
            });
        </script>
    <?php endif; ?>

    <!-- ============================================================
         SUPABASE SDK E FUNÇÕES DE AUTENTICAÇÃO (GLOBAL)
         ============================================================ -->
    <script src="https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2"></script>
    <script>
        // Inicializa o cliente Supabase (apenas uma vez)
        if (typeof window.supabase === 'undefined') {
            const SUPABASE_URL = '<?php echo getenv('SUPABASE_URL') ?: 'https://SEU_PROJETO.supabase.co'; ?>';
            const SUPABASE_ANON_KEY = '<?php echo getenv('SUPABASE_ANON_KEY') ?: 'SUA_CHAVE_ANON_AQUI'; ?>';
            window.supabase = window.supabase.createClient(SUPABASE_URL, SUPABASE_ANON_KEY);
        }

        // Funções globais (apenas se não existirem)
        if (typeof window.logarUsuario === 'undefined') {
            window.logarUsuario = async function(email, senha) {
                try {
                    const {
                        data,
                        error
                    } = await window.supabase.auth.signInWithPassword({
                        email: email,
                        password: senha
                    });
                    if (error) throw error;
                    const token = data.session.access_token;
                    const response = await fetch('/auth-bridge.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            token: token
                        })
                    });
                    const result = await response.json();
                    if (result.success) {
                        window.location.href = result.redirect;
                    } else {
                        alert('Erro ao criar sessão: ' + (result.error || 'Tente novamente'));
                    }
                } catch (err) {
                    console.error('[LOGIN] Erro:', err.message);
                    alert('Erro ao fazer login: ' + err.message);
                }
            };
        }

        if (typeof window.deslogarUsuario === 'undefined') {
            window.deslogarUsuario = async function() {
                try {
                    const {
                        error
                    } = await window.supabase.auth.signOut();
                    if (error) throw error;
                    window.location.href = '/logout.php';
                } catch (err) {
                    console.error('[LOGOUT] Erro:', err.message);
                    alert('Erro ao sair: ' + err.message);
                }
            };
        }

        if (typeof window.verificarSessaoSupabase === 'undefined') {
            window.verificarSessaoSupabase = async function() {
                try {
                    const {
                        data,
                        error
                    } = await window.supabase.auth.getSession();
                    if (error) throw error;
                    return data.session;
                } catch (err) {
                    console.error('[SESSAO] Erro:', err.message);
                    return null;
                }
            };
        }

        if (typeof window.cadastrarUsuario === 'undefined') {
            window.cadastrarUsuario = async function(nome, email, senha, atletica_id, pref_cor_padrao, pref_vibe_padrao) {
                try {
                    const {
                        data,
                        error
                    } = await window.supabase.auth.signUp({
                        email: email,
                        password: senha,
                        options: {
                            data: {
                                nome: nome,
                                atletica_id: atletica_id,
                                pref_cor_padrao: pref_cor_padrao,
                                pref_vibe_padrao: pref_vibe_padrao,
                                pref_swipe: 0,
                                pref_bolhas: 1,
                                pref_som_trilha: 'ondas',
                                pref_som_notif: 'padrao',
                                pref_pip: 0,
                                pref_badge: 1
                            }
                        }
                    });
                    if (error) throw error;
                    if (data.user) {
                        window.location.href = 'sucesso.php?email=' + encodeURIComponent(email);
                    }
                } catch (err) {
                    console.error('[CADASTRO] Erro:', err.message);
                    alert('Erro ao cadastrar: ' + err.message);
                }
            };
        }
    </script>