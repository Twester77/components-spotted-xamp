<?php
// 1. LIGAR O BUFFER E SILENCIAR ERROS ANTES DE QUALQUER OUTRA COISA
require_once __DIR__ . '/auth_check.php';
require_once 'includes/upload_engine.php';
include_once __DIR__ . '/fenda_debug.php';

fenda_log('🔵 INÍCIO processa-perfil.php');

// IDE Copilot — 2026-12-14: limita redirects ao caminho PHP local e preserva somente contexto público permitido.
$url_origem = 'feed.php';
$parametros_origem = [];
$referer = $_SERVER['HTTP_REFERER'] ?? '';
$referer_partes = is_string($referer) && $referer !== '' ? parse_url($referer) : false;
$host_header = $_SERVER['HTTP_HOST'] ?? '';
$host_partes = is_string($host_header) && $host_header !== '' ? parse_url('//' . $host_header) : false;

if (is_array($referer_partes) && is_array($host_partes)) {
    $esquema_referer = strtolower($referer_partes['scheme'] ?? '');
    $host_referer = strtolower($referer_partes['host'] ?? '');
    $host_atual = strtolower($host_partes['host'] ?? '');
    $esquema_valido = $esquema_referer === '' || in_array($esquema_referer, ['http', 'https'], true);
    $host_valido = $host_referer === '' || ($host_atual !== '' && $host_referer === $host_atual);
    $porta_valida = !isset($referer_partes['port'])
        || !isset($host_partes['port'])
        || (int)$referer_partes['port'] === (int)$host_partes['port'];
    $caminho_referer = $referer_partes['path'] ?? '';

    if (
        $esquema_valido
        && $host_valido
        && $porta_valida
        && is_string($caminho_referer)
        && $caminho_referer !== ''
    ) {
        $pagina_origem = basename($caminho_referer);
        if (preg_match('/^[a-zA-Z0-9_-]+\.php$/D', $pagina_origem) && is_file(__DIR__ . DIRECTORY_SEPARATOR . $pagina_origem)) {
            $url_origem = $pagina_origem;
            $query_referer = [];
            parse_str($referer_partes['query'] ?? '', $query_referer);
            foreach (['user', 'modo'] as $chave_permitida) {
                if (
                    isset($query_referer[$chave_permitida])
                    && is_string($query_referer[$chave_permitida])
                    && strlen($query_referer[$chave_permitida]) <= 200
                ) {
                    $parametros_origem[$chave_permitida] = $query_referer[$chave_permitida];
                }
            }
        }
    }
}

$redirecionar = static function ($chave_status = null, $valor_status = null) use ($url_origem, $parametros_origem) {
    $parametros = $parametros_origem;
    unset($parametros['sucesso'], $parametros['erro']);
    if (in_array($chave_status, ['sucesso', 'erro'], true) && is_string($valor_status)) {
        $parametros[$chave_status] = $valor_status;
    }

    $destino = $url_origem;
    if ($parametros) {
        $destino .= '?' . http_build_query($parametros, '', '&', PHP_QUERY_RFC3986);
    }
    header('Location: ' . $destino);
    exit();
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fenda_log('🔴 REDIRECIONANDO para ' . $url_origem . ' (método não POST)');
    $redirecionar();
}

if (!isset($_SESSION['usuario_id'])) {
    fenda_log('🔴 REDIRECIONANDO para perfil.php (sem sessão)');
    header("Location: perfil.php");
    exit();
}

// IDE Copilot — 2026-12-14: o alvo das consultas e do UPDATE vem exclusivamente da sessão, nunca do GET/POST.
$usuario_id = $_SESSION['usuario_id'];
fenda_log('🔵 Usuário ID ' . $usuario_id . ' processando perfil');

// --- Captura dos dados textuais ---
$novo_nome     = strip_tags($_POST['nome'] ?? '');
$nova_bio      = strip_tags($_POST['bio'] ?? '');
$novo_username = strip_tags($_POST['username'] ?? '');

if (preg_match('/\s/', $novo_username)) {
    fenda_log('🔴 REDIRECIONANDO para ' . $url_origem . '?erro=username_espaco');
    $redirecionar('erro', 'username_espaco');
}

$novo_username = strtolower(preg_replace('/[^a-zA-Z0-9\._]/', '', $novo_username));
if (empty($novo_username) || strlen($novo_username) < 5) {
    fenda_log('🔴 REDIRECIONANDO para ' . $url_origem . '?erro=username_curto');
    $redirecionar('erro', 'username_curto');
}

$sql_check = "SELECT id FROM usuarios WHERE username = ? AND id != ?";
$stmt_check = mysqli_prepare($conn, $sql_check);
if ($stmt_check) {
    mysqli_stmt_bind_param($stmt_check, "si", $novo_username, $usuario_id);
    mysqli_stmt_execute($stmt_check);
    mysqli_stmt_store_result($stmt_check);
    if (mysqli_stmt_num_rows($stmt_check) > 0) {
        mysqli_stmt_close($stmt_check);
        fenda_log('🔴 REDIRECIONANDO para ' . $url_origem . '?erro=username_duplicado');
        $redirecionar('erro', 'username_duplicado');
    }
    mysqli_stmt_close($stmt_check);
}

$nova_atletica = $_POST['atletica_id'] ?? 'ads';
$nova_vibe     = $_POST['pref_vibe_padrao'] ?? 'vibe-glass';
$nova_cor      = $_POST['pref_cor_padrao'] ?? '#70cde4';
$novo_swipe    = isset($_POST['pref_swipe']) ? (int)$_POST['pref_swipe'] : 0;
$nova_bolha    = isset($_POST['pref_bolhas']) ? (int)$_POST['pref_bolhas'] : 0;
$nova_trilha   = $_POST['pref_som_trilha'] ?? 'off';
$nova_notif    = $_POST['pref_som_notif'] ?? 'padrao';
$novo_pip      = isset($_POST['pref_pip']) ? (int)$_POST['pref_pip'] : 0;
$novo_badge    = isset($_POST['pref_badge']) ? (int)$_POST['pref_badge'] : 0;
$nova_notif_comunidade = isset($_POST['pref_notif_comunidade']) ? (int)$_POST['pref_notif_comunidade'] : 0;

// 🔥 NOVA PREFERÊNCIA
$novo_swipe_balanga = isset($_POST['pref_swipe_balanga']) ? (int)$_POST['pref_swipe_balanga'] : 0;
fenda_log("📝 preferência swipe balanga recebida: " . $novo_swipe_balanga);

// 🫧 HORIZONTE – 2026-10-20: Captura a preferência de estilo de comentário (Cascata/WhatsApp)
$pref_estilo_comentario = $_POST['pref_estilo_comentario'] ?? 'whatsapp';
if (!in_array($pref_estilo_comentario, ['whatsapp', 'cascata'], true)) {
    $pref_estilo_comentario = 'whatsapp';
}

// ============================================================
// 🔒 AUDITORIA CORRENTE – 2026-10-13 (Sprint 2, Bloco 1.3)
//    Sanitização de preferências visuais (whitelist + regex).
// ============================================================
$vibes_validas = ['vibe-glass', 'vibe-neon', 'vibe-dark', 'vibe-light', 'vibe-ads'];
if (!in_array($nova_vibe, $vibes_validas, true)) {
    fenda_log('[PERFIL] pref_vibe_padrao inválida (fallback): ' . $nova_vibe);
    $nova_vibe = 'vibe-glass';
}

if (!is_string($nova_cor) || !preg_match('/^#[0-9a-fA-F]{3}$|^#[0-9a-fA-F]{6}$/', $nova_cor)) {
    fenda_log('[PERFIL] pref_cor_padrao inválida (fallback): ' . $nova_cor);
    $nova_cor = '#70cde4';
}

// 🚀 UPLOAD
$caminhosEnviados = [];
$foto_nome = null;
$capa_nome = null;

if (isset($_FILES['foto']) && $_FILES['foto']['error'] == 0) {
    $foto_nome = processarUploadSeguro($_FILES['foto'], './uploads', 'user', 2 * 1024 * 1024, $usuario_id);
    if ($foto_nome) {
        $caminhosEnviados[] = $foto_nome;
    }
}
if (isset($_FILES['capa']) && $_FILES['capa']['error'] == 0) {
    $capa_nome = processarUploadSeguro($_FILES['capa'], './uploads', 'capa', 2 * 1024 * 1024, $usuario_id);
    if ($capa_nome) {
        $caminhosEnviados[] = $capa_nome;
    }
}

// BUSCA ANTIGOS
$stmt_busca = mysqli_prepare($conn, "SELECT foto, capa FROM usuarios WHERE id = ?");
mysqli_stmt_bind_param($stmt_busca, "i", $usuario_id);
mysqli_stmt_execute($stmt_busca);
$res_busca = mysqli_stmt_get_result($stmt_busca);
$usuario_atual = mysqli_fetch_assoc($res_busca);
mysqli_stmt_close($stmt_busca);
$foto_antiga = $usuario_atual['foto'] ?? null;
$capa_antiga = $usuario_atual['capa'] ?? null;

// UPDATE
try {
    $fields = [
        'nome' => $novo_nome,
        'bio' => $nova_bio,
        'username' => $novo_username,
        'atletica_id' => $nova_atletica,
        'pref_vibe_padrao' => $nova_vibe,
        'pref_cor_padrao' => $nova_cor,
        'pref_swipe' => $novo_swipe,
        'pref_bolhas' => $nova_bolha,
        'pref_som_trilha' => $nova_trilha,
        'pref_som_notif' => $nova_notif,
        'pref_pip' => $novo_pip,
        'pref_badge' => $novo_badge,
        'pref_notif_comunidade' => $nova_notif_comunidade,
        'pref_estilo_comentario' => $pref_estilo_comentario, // 🫧 HORIZONTE: Cascata
    ];

    if ($foto_nome !== null) {
        $fields['foto'] = $foto_nome;
    }
    if ($capa_nome !== null) {
        $fields['capa'] = $capa_nome;
    }

    // 🔥 ADICIONA NO FINAL
    $fields['pref_swipe_balanga'] = $novo_swipe_balanga;

    $set_parts = [];
    $values = [];
    $types = '';
    foreach ($fields as $campo => $valor) {
        $set_parts[] = "$campo = ?";
        $values[] = $valor;
        if (is_int($valor)) {
            $types .= 'i';
        } else {
            $types .= 's';
        }
    }
    $sql = "UPDATE usuarios SET " . implode(', ', $set_parts) . " WHERE id = ?";
    $values[] = $usuario_id;
    $types .= 'i';

    fenda_log("🟢 SQL: " . $sql);
    fenda_log("🟢 TYPES: " . $types);
    fenda_log("🟢 VALUES: " . print_r($values, true));

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        throw new Exception("Erro ao preparar UPDATE: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param($stmt, $types, ...$values);
    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception("Erro no UPDATE: " . mysqli_stmt_error($stmt));
    }
    mysqli_stmt_close($stmt);

    // ============================================================
    // 🔧 FIX: Só deletar foto/capa antiga do B2 se uma NOVA foi enviada
    // (auditoria Pérola – 2026-09-18)
    // ============================================================
    if ($foto_nome !== null && $foto_antiga && $foto_antiga != $foto_nome) {
        deleteFromB2($foto_antiga, $usuario_id);
    }
    if ($capa_nome !== null && $capa_antiga && $capa_antiga != $capa_nome) {
        deleteFromB2($capa_antiga, $usuario_id);
    }

    $_SESSION['usuario_nome'] = $novo_nome;
    fenda_log('🟢 Perfil atualizado com sucesso para usuário ' . $usuario_id);
    $redirecionar('sucesso', '1');

} catch (Exception $e) {
    fenda_log('🔴 ERRO no UPDATE: ' . $e->getMessage());
    foreach ($caminhosEnviados as $caminho) {
        deleteFromB2($caminho, $usuario_id);
        fenda_log('🔴 [ROLLBACK] Arquivo removido do B2: ' . $caminho);
    }
    $redirecionar('erro', 'update_falhou');
}
