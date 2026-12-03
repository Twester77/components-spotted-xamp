<?php
/**
 * enviar-post.php – Processa envio de posts (AJAX ou tradicional)
 *
 * 🔒 Segurança: CSRF (POST ou header X-CSRF-Token), prepared statements, rollback atômico.
 * 🖼️ Suporte a múltiplos anexos (imagens + GIFs) com compressão client-side.
 *
 * 🔧 ATUALIZAÇÃO NEREIDA – INSTÂNCIA #DS-2026-08-26
 *    "Adicionados logs detalhados em cada etapa do processamento de anexos
 *     para diagnóstico em produção (Vercel). Logs via error_log() e
 *     respostas JSON com mensagens de erro mais descritivas."
 * - Nereida, a guardiã das águas
 *
 * 🔧 ATUALIZAÇÃO ONDINA – INSTÂNCIA #DS-2026-08-17
 *    "Adicionados logs básicos e rollback atômico para múltiplos anexos."
 * - Ondina
 *
 * 🐚 IARA – 2026-09-24 (auditoria v5.0)
 *    - ADICIONADA VALIDAÇÃO CSRF OBRIGATÓRIA (item #1 do Bloco 1).
 *
 * 🐚 HORIZONTE – 2026-10-19 (Sprint 2.5 / Rate limits)
 *    - Adicionado Rate Limiting Persistente (fenda_rate_limits) para evitar spam.
 *    - Limite: 10 posts/min por usuário e 20 posts/min por IP.
 *
 * ⚓ PORTO – 2026-10-30 (v9.0 / F1)
 *    - GIFs externos validados via validarUrlGiphy() (upload_engine.php).
 *      Antes: strpos($gif_url, 'giphy.com'), que aceita
 *      evil.com/?ref=giphy.com (bypass de whitelist).
 *      Agora: parse_url() + whitelist de hosts legítimos da Giphy.
 *
 * ⚓ COPILOT – 2026-11-03 (experimento de GIF em vídeo)
 *    - Persiste URLs WebM/MP4 e poster somente após validar HTTPS e host
 *      Giphy, mantendo a URL GIF como fallback retrocompatível.
 */

require_once __DIR__ . '/auth_check.php';
require_once 'includes/upload_engine.php';

// ============================================================
// 0. CONFIGURAÇÃO INICIAL (limpeza de buffer)
// ============================================================
ob_start();

// ============================================================
// 0.1 DETECTA SE É REQUISIÇÃO AJAX
// ============================================================
$is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// ============================================================
// 0.2 VALIDAÇÃO CSRF (obrigatória)
// ============================================================
$token_recebido = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$token_sessao   = $_SESSION['csrf_token'] ?? '';

if (empty($token_sessao) || empty($token_recebido) || !hash_equals($token_sessao, $token_recebido)) {
    error_log('[enviar-post] 🔴 CSRF inválido. Recebido: ' . substr((string)$token_recebido, 0, 16) . '...');
    http_response_code(403);
    ob_clean();
    if ($is_ajax) {
        echo json_encode(['status' => 'error', 'message' => 'Token de segurança inválido ou expirado. Recarregue a página.']);
    } else {
        $_SESSION['erro_post'] = 'Token de segurança inválido. Recarregue a página e tente novamente.';
        $destino = $_SERVER['HTTP_REFERER'] ?? 'feed.php';
        header("Location: " . $destino);
    }
    exit();
}

// ============================================================
// 1. VERIFICAÇÕES INICIAIS
// ============================================================
if (!isset($_SESSION['usuario_id'])) {
    ob_clean();
    header("Location: index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    ob_clean();
    echo json_encode(['status' => 'error', 'message' => 'Método não permitido.']);
    exit();
}

// ============================================================
// 🔒 1.5 RATE LIMITING PERSISTENTE
// 🐚 HORIZONTE – 2026-10-19
// ============================================================
$usuario_id_rate = (int)$_SESSION['usuario_id'];
$ip_rate = function_exists('obterIPReal') ? obterIPReal() : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
$endpoint_rate = 'enviar_post';

// Garante que a tabela exista (fallback local)
$conn->query("CREATE TABLE IF NOT EXISTS fenda_rate_limits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    endpoint VARCHAR(64) NOT NULL,
    usuario_id INT NULL,
    ip_address VARCHAR(45) NOT NULL,
    tentativa TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_endpoint (endpoint),
    INDEX idx_usuario (usuario_id),
    INDEX idx_ip (ip_address),
    INDEX idx_tentativa (tentativa)
)");

// Verifica limite por user (10/min) e IP (20/min)
$stmt_rate = $conn->prepare("
    SELECT
        (SELECT COUNT(*) FROM fenda_rate_limits WHERE endpoint = ? AND usuario_id = ? AND tentativa > NOW() - INTERVAL 1 MINUTE) AS user_total,
        (SELECT COUNT(*) FROM fenda_rate_limits WHERE endpoint = ? AND ip_address = ? AND tentativa > NOW() - INTERVAL 1 MINUTE) AS ip_total
");
$stmt_rate->bind_param('siis', $endpoint_rate, $usuario_id_rate, $endpoint_rate, $ip_rate);
$stmt_rate->execute();
$result_rate = $stmt_rate->get_result()->fetch_assoc();
$stmt_rate->close();

if ((int)($result_rate['user_total'] ?? 0) >= 10 || (int)($result_rate['ip_total'] ?? 0) >= 20) {
    error_log("[enviar-post] 🔴 Rate limit excedido. User: $usuario_id_rate, IP: $ip_rate");
    http_response_code(429);
    ob_clean();
    if ($is_ajax) {
        echo json_encode(['status' => 'error', 'message' => 'Você está postando rápido demais. Aguarde um minuto.']);
    } else {
        $_SESSION['erro_post'] = 'Você está postando rápido demais. Aguarde um minuto.';
        header("Location: feed.php");
    }
    exit();
}

// Registra a tentativa
$stmt_log_rate = $conn->prepare("INSERT INTO fenda_rate_limits (endpoint, usuario_id, ip_address) VALUES (?, ?, ?)");
$stmt_log_rate->bind_param('sis', $endpoint_rate, $usuario_id_rate, $ip_rate);
$stmt_log_rate->execute();
$stmt_log_rate->close();

// ============================================================
// 2. CAPTURA DOS DADOS DO FORMULÁRIO
// ============================================================
$mensagem      = is_string($_POST['mensagem'] ?? null) ? $_POST['mensagem'] : '';
$categoria     = $_POST['categoria'] ?? 'anonimo';
$subcategoria  = $_POST['subcategoria'] ?? '';
$usuario_id    = $_SESSION['usuario_id'];
$comunidade_id = isset($_POST['comunidade_id']) && (int)$_POST['comunidade_id'] > 0
    ? (int)$_POST['comunidade_id']
    : null;

error_log("[enviar-post] 🟢 Iniciando processamento para usuário $usuario_id (AJAX: " . ($is_ajax ? 'sim' : 'não') . ")");

// ============================================================
// 3. VALIDAÇÃO DA COMUNIDADE (COM PREPARED STATEMENTS)
// ============================================================
if ($comunidade_id !== null) {
    error_log("[enviar-post] 🔍 Validando comunidade ID: $comunidade_id");
    // 3.1 Verifica se a comunidade existe
    $stmt_check = $conn->prepare("SELECT id FROM comunidades WHERE id = ?");
    $stmt_check->bind_param("i", $comunidade_id);
    $stmt_check->execute();
    $res_check = $stmt_check->get_result();
    if ($res_check->num_rows === 0) {
        $stmt_check->close();
        error_log("[enviar-post] ❌ Comunidade $comunidade_id não encontrada.");
        if ($is_ajax) {
            http_response_code(404);
            ob_clean();
            echo json_encode(['status' => 'error', 'message' => 'Comunidade não encontrada.']);
            exit();
        } else {
            $_SESSION['erro_post'] = 'Comunidade inválida.';
            header("Location: feed.php");
            exit();
        }
    }
    $stmt_check->close();

    // 3.2 Verifica se o usuário é membro da comunidade
    $stmt_membro = $conn->prepare("SELECT 1 FROM comunidade_membros WHERE comunidade_id = ? AND usuario_id = ?");
    $stmt_membro->bind_param("ii", $comunidade_id, $usuario_id);
    $stmt_membro->execute();
    $res_membro = $stmt_membro->get_result();
    if ($res_membro->num_rows === 0) {
        $stmt_membro->close();
        error_log("[enviar-post] ❌ Usuário $usuario_id não é membro da comunidade $comunidade_id");
        if ($is_ajax) {
            http_response_code(403);
            ob_clean();
            echo json_encode(['status' => 'error', 'message' => 'Você precisa ser membro da comunidade para postar.']);
            exit();
        } else {
            $_SESSION['erro_post'] = 'Você precisa ser membro da comunidade para postar.';
            header("Location: comunidade.php?id=" . $comunidade_id);
            exit();
        }
    }
    $stmt_membro->close();

    // 3.3 VERIFICA SE O USUÁRIO NÃO ESTÁ BANIDO
    $stmt_ban = $conn->prepare("SELECT status FROM comunidade_membros WHERE comunidade_id = ? AND usuario_id = ?");
    $stmt_ban->bind_param("ii", $comunidade_id, $usuario_id);
    $stmt_ban->execute();
    $res_ban = $stmt_ban->get_result();
    $membro = $res_ban->fetch_assoc();
    $stmt_ban->close();

    if (!$membro || $membro['status'] !== 'ativo') {
        error_log("[enviar-post] ❌ Usuário $usuario_id banido ou inativo na comunidade $comunidade_id");
        if ($is_ajax) {
            http_response_code(403);
            ob_clean();
            echo json_encode(['status' => 'error', 'message' => 'Você não tem permissão para postar nesta comunidade.']);
            exit();
        } else {
            $_SESSION['erro_post'] = 'Você não tem permissão para postar nesta comunidade.';
            header("Location: comunidade.php?id=" . $comunidade_id);
            exit();
        }
    }
    error_log("[enviar-post] ✅ Usuário $usuario_id validado na comunidade $comunidade_id");
}

// IDE Copilot | 2026-12-03: Valida texto e midia antes de iniciar uploads ou persistir o post.
$tem_anexo_enviado = false;
if (isset($_FILES['anexos']['name'], $_FILES['anexos']['error']) && is_array($_FILES['anexos']['name']) && is_array($_FILES['anexos']['error'])) {
    foreach ($_FILES['anexos']['name'] as $indice => $nome_arquivo) {
        if (
            is_string($nome_arquivo) && trim($nome_arquivo) !== '' &&
            ($_FILES['anexos']['error'][$indice] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
        ) {
            $tem_anexo_enviado = true;
            break;
        }
    }
}

if (
    !$tem_anexo_enviado && isset($_FILES['imagem']) &&
    ($_FILES['imagem']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK &&
    is_string($_FILES['imagem']['name'] ?? null) && trim($_FILES['imagem']['name']) !== ''
) {
    $tem_anexo_enviado = true;
}

$gif_urls_recebidos = isset($_POST['gif_urls']) && is_array($_POST['gif_urls']) ? $_POST['gif_urls'] : [];
$tem_gif_valido = false;
foreach ($gif_urls_recebidos as $gif_url_recebido) {
    if (is_string($gif_url_recebido) && validarUrlGiphy(trim($gif_url_recebido))) {
        $tem_gif_valido = true;
        break;
    }
}

$erro_validacao_post = null;
if (trim($mensagem) === '' && !$tem_anexo_enviado && !$tem_gif_valido) {
    $erro_validacao_post = 'Escreva algo ou adicione uma imagem/GIF.';
} elseif (mb_strlen($mensagem, 'UTF-8') > 600) {
    $erro_validacao_post = 'O texto do post deve ter no máximo 600 caracteres.';
}

if ($erro_validacao_post !== null) {
    if ($is_ajax) {
        http_response_code(422);
        ob_clean();
        echo json_encode(['status' => 'error', 'message' => $erro_validacao_post]);
        exit();
    }

    $_SESSION['erro_post'] = $erro_validacao_post;
    $destino = $comunidade_id !== null ? "comunidade.php?id=$comunidade_id" : 'feed.php';
    header("Location: " . $destino);
    exit();
}

// ============================================================
// 4. PROCESSAMENTO DE ANEXOS (MÚLTIPLOS + GIFs)
// ============================================================
$imagem_url = null;
$anexos_json = null;
$caminhosEnviados = [];
$anexosArray = [];
$contadorItens = 0;
const MAX_ANEXOS = 4;

$obter_metadados_dimensoes = static function (string $arquivo, string $descricao): array {
    $dimensoes = getimagesize($arquivo);
    if ($dimensoes === false) {
        error_log("[enviar-post] ⚠️ Não foi possível obter as dimensões de $descricao");
        return [];
    }

    return [
        'width' => (int)$dimensoes[0],
        'height' => (int)$dimensoes[1]
    ];
};

error_log("[enviar-post] 📎 Processando anexos...");

// 4.1 - GIFs externos
$gif_urls = isset($_POST['gif_urls']) && is_array($_POST['gif_urls']) ? $_POST['gif_urls'] : [];
$gif_widths = isset($_POST['gif_widths']) && is_array($_POST['gif_widths']) ? $_POST['gif_widths'] : [];
$gif_heights = isset($_POST['gif_heights']) && is_array($_POST['gif_heights']) ? $_POST['gif_heights'] : [];
$gif_mp4s = isset($_POST['gif_mp4s']) && is_array($_POST['gif_mp4s']) ? $_POST['gif_mp4s'] : [];
$gif_webms = isset($_POST['gif_webms']) && is_array($_POST['gif_webms']) ? $_POST['gif_webms'] : [];
$gif_posters = isset($_POST['gif_posters']) && is_array($_POST['gif_posters']) ? $_POST['gif_posters'] : [];
$validar_url_giphy_https = static function ($url): ?string {
    if (!is_string($url) || strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https') {
        return null;
    }

    return validarUrlGiphy($url) ? $url : null;
};
if (!empty($gif_urls)) {
    error_log("[enviar-post] 🎬 GIFs recebidos: " . count($gif_urls));
    foreach ($gif_urls as $index => $gif_url) {
        $gif_url = trim($gif_url);
        if ($contadorItens >= MAX_ANEXOS) {
            error_log("[enviar-post] ⚠️ Limite de $MAX_ANEXOS anexos atingido (GIFs)");
            break;
        }

        // ⚓ PORTO – 2026-10-30 (F1): whitelist de host da Giphy.
        //    Antes: strpos($gif_url, 'giphy.com') aceitava
        //    evil.com/?ref=giphy.com. Agora parse_url + whitelist.
        if (validarUrlGiphy($gif_url)) {
            if (empty($imagem_url)) $imagem_url = $gif_url;
            $anexo_gif = ['id' => 'anexo-' . uniqid() . '-' . bin2hex(random_bytes(4)), 'tipo' => 'gif', 'url' => $gif_url];
            $largura = filter_var($gif_widths[$index] ?? null, FILTER_VALIDATE_INT);
            $altura = filter_var($gif_heights[$index] ?? null, FILTER_VALIDATE_INT);
            if ($largura !== false && $altura !== false
                && $largura > 0 && $altura > 0 && $largura <= 10000 && $altura <= 10000) {
                $anexo_gif['width'] = $largura;
                $anexo_gif['height'] = $altura;
            }
            $poster = $validar_url_giphy_https($gif_posters[$index] ?? null);
            $mp4 = $validar_url_giphy_https($gif_mp4s[$index] ?? null);
            $webm = $validar_url_giphy_https($gif_webms[$index] ?? null);
            if ($poster !== null) {
                $anexo_gif['poster'] = $poster;
            }
            if ($mp4 !== null) {
                $anexo_gif['mp4'] = $mp4;
            }
            if ($webm !== null) {
                $anexo_gif['webm'] = $webm;
            }
            $anexosArray[] = $anexo_gif;
            $contadorItens++;
            error_log("[enviar-post] ✅ GIF adicionado: $gif_url");
        } else {
            error_log("[enviar-post] ⚠️ GIF ignorado (host não-Giphy): $gif_url");
        }
    }
}

// 4.2 - Múltiplos arquivos (imagens)
if (isset($_FILES['anexos']) && is_array($_FILES['anexos']['name']) && count(array_filter($_FILES['anexos']['name'])) > 0) {
    $totalArquivos = count($_FILES['anexos']['tmp_name']);
    error_log("[enviar-post] 🖼️ Processando $totalArquivos imagens...");
    $erroUpload = false;
    $ultimoErro = '';
    foreach ($_FILES['anexos']['tmp_name'] as $key => $tmp_name) {
        if ($contadorItens >= MAX_ANEXOS) {
            error_log("[enviar-post] ⚠️ Limite de $MAX_ANEXOS anexos atingido (imagens)");
            break;
        }
        if ($_FILES['anexos']['error'][$key] !== 0) {
            $ultimoErro = "Erro no upload da imagem $key: " . $_FILES['anexos']['error'][$key];
            error_log("[enviar-post] ❌ " . $ultimoErro);
            $erroUpload = true;
            break;
        }
        $file_data = [
            'name'     => $_FILES['anexos']['name'][$key],
            'type'     => $_FILES['anexos']['type'][$key],
            'tmp_name' => $tmp_name,
            'error'    => $_FILES['anexos']['error'][$key],
            'size'     => $_FILES['anexos']['size'][$key]
        ];
        error_log("[enviar-post] 📤 Enviando imagem $key: " . $file_data['name'] . " (" . $file_data['size'] . " bytes)");

        $nome = processarUploadSeguro($file_data, 'postagens', 'post', 2 * 1024 * 1024, $usuario_id);
        if ($nome === false) {
            $ultimoErro = "Falha no processamento da imagem $key (verifique logs do upload_engine)";
            error_log("[enviar-post] ❌ " . $ultimoErro);
            $erroUpload = true;
            break;
        }
        $metadados_dimensoes = $obter_metadados_dimensoes($tmp_name, "imagem $key");
        $caminhosEnviados[] = $nome;
        $anexosArray[] = array_merge(
            ['id' => 'anexo-' . uniqid() . '-' . bin2hex(random_bytes(4)), 'tipo' => 'imagem', 'caminho' => $nome],
            $metadados_dimensoes
        );
        $contadorItens++;
        error_log("[enviar-post] ✅ Imagem enviada com sucesso: $nome");
    }
    if ($erroUpload) {
        error_log("[enviar-post] 🔴 Rollback: deletando " . count($caminhosEnviados) . " arquivos do B2");
        foreach ($caminhosEnviados as $caminho) deleteFromB2($caminho, $usuario_id);
        if ($is_ajax) {
            http_response_code(500);
            ob_clean();
            echo json_encode(['status' => 'error', 'message' => 'Erro ao processar anexos: ' . ($ultimoErro ?: 'verifique o formato/tamanho (máx 2MB)')]);
            exit();
        } else {
            $_SESSION['erro_post'] = 'Erro ao enviar um ou mais anexos.';
            header("Location: " . ($comunidade_id !== null ? "comunidade.php?id=$comunidade_id" : "feed.php"));
            exit();
        }
    }
}

// 4.3 - Fallback para imagem única (sem mkdir)
if (empty($anexosArray) && isset($_FILES['imagem']) && $_FILES['imagem']['error'] === 0) {
    error_log("[enviar-post] 🖼️ Fallback: processando imagem única...");
    $nome = processarUploadSeguro($_FILES['imagem'], 'postagens', 'post', 2 * 1024 * 1024, $usuario_id);
    if ($nome !== false) {
        $metadados_dimensoes = $obter_metadados_dimensoes($_FILES['imagem']['tmp_name'], 'imagem única');
        $imagem_url = $nome;
        $anexosArray[] = array_merge(
            ['id' => 'anexo-' . uniqid() . '-' . bin2hex(random_bytes(4)), 'tipo' => 'imagem', 'caminho' => $nome],
            $metadados_dimensoes
        );
        $caminhosEnviados[] = $nome;
        error_log("[enviar-post] ✅ Imagem única enviada: $nome");
    } else {
        error_log("[enviar-post] ❌ Falha no fallback de imagem única");
        if ($is_ajax) {
            http_response_code(500);
            ob_clean();
            echo json_encode(['status' => 'error', 'message' => 'Falha ao processar a imagem (formato/tamanho inválido ou erro no servidor).']);
            exit();
        } else {
            $_SESSION['erro_post'] = 'Erro ao enviar a imagem.';
            header("Location: " . ($comunidade_id !== null ? "comunidade.php?id=$comunidade_id" : "feed.php"));
            exit();
        }
    }
}

// 4.4 - Define o primeiro anexo como imagem_url
if (!empty($anexosArray)) {
    $primeiro = $anexosArray[0];
    $imagem_url = ($primeiro['tipo'] === 'imagem') ? $primeiro['caminho'] : $primeiro['url'];
    error_log("[enviar-post] 📦 Primeiro anexo definido como imagem_url: $imagem_url");
} else {
    error_log("[enviar-post] 📭 Nenhum anexo processado (apenas texto)");
}

// 4.5 - Converte para JSON
if (!empty($anexosArray)) {
    $anexos_json = json_encode($anexosArray);
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("[enviar-post] ❌ Erro ao codificar JSON: " . json_last_error_msg());
        foreach ($caminhosEnviados as $caminho) deleteFromB2($caminho, $usuario_id);
        if ($is_ajax) {
            http_response_code(500);
            ob_clean();
            echo json_encode(['status' => 'error', 'message' => 'Erro interno ao processar anexos.']);
            exit();
        } else {
            $_SESSION['erro_post'] = 'Erro interno ao processar anexos.';
            header("Location: " . ($comunidade_id !== null ? "comunidade.php?id=$comunidade_id" : "feed.php"));
            exit();
        }
    }
    error_log("[enviar-post] ✅ JSON gerado: " . $anexos_json);
}

// ============================================================
// 5. INSERÇÃO NO BANCO (COM PREPARED STATEMENTS)
// ============================================================
error_log("[enviar-post] 💾 Inserindo post no banco...");
$sql = "INSERT INTO mensagens (mensagem, categoria, subcategoria, usuario_id, imagem_url, anexos, comunidade_id, data_post) 
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
$stmt = $conn->prepare($sql);
$stmt->bind_param("sssissi", $mensagem, $categoria, $subcategoria, $usuario_id, $imagem_url, $anexos_json, $comunidade_id);

if ($stmt->execute()) {
    $post_id = $conn->insert_id;
    $stmt->close();
    error_log("[enviar-post] ✅ Post ID $post_id inserido com sucesso");

    // --- MENÇÕES (com tipo = 'post') ---
    if (preg_match_all('/@([a-zA-Z0-9\._]+)/', $mensagem, $matches)) {
        $mencoes = array_unique($matches[1]);
        error_log("[enviar-post] 🔔 Menções encontradas: " . count($mencoes));
        foreach ($mencoes as $nome_usuario) {
            $nome_usuario_limpo = strtolower($nome_usuario);
            $stmt_busca = $conn->prepare("SELECT id FROM usuarios WHERE LOWER(username) = ?");
            $stmt_busca->bind_param("s", $nome_usuario_limpo);
            $stmt_busca->execute();
            $res = $stmt_busca->get_result();
            if ($alvo = $res->fetch_assoc()) {
                $id_dest = $alvo['id'];
                if ($id_dest != $_SESSION['usuario_id']) {
                    $quem_username = $_SESSION['usuario_username'] ?? "alguem";
                    $msg_n = "@" . $quem_username . " mencionou você em um post!";
                    
                    $st_n = $conn->prepare("INSERT INTO notificacoes (usuario_id, post_id, tipo, mensagem, lida, data_criacao) VALUES (?, ?, 'post', ?, 0, NOW())");
                    $st_n->bind_param("iis", $id_dest, $post_id, $msg_n);
                    $st_n->execute();
                    $st_n->close();
                    error_log("[enviar-post] 🔔 Notificação de menção enviada para $id_dest");
                }
            }
            $stmt_busca->close();
        }
    }

    // --- NOTIFICAÇÃO PARA MEMBROS DA COMUNIDADE (se houver) ---
    if ($comunidade_id !== null) {
        $stmt_nome = $conn->prepare("SELECT nome FROM comunidades WHERE id = ?");
        $stmt_nome->bind_param("i", $comunidade_id);
        $stmt_nome->execute();
        $res_nome = $stmt_nome->get_result();
        $com_nome = $res_nome->fetch_assoc()['nome'] ?? 'Comunidade';
        $stmt_nome->close();

        $mensagem_notif = "📢 Novo post em \"$com_nome\"!";
        $sql_notif = "
            INSERT INTO notificacoes (usuario_id, post_id, mensagem, lida, data_criacao)
            SELECT cm.usuario_id, ?, ?, 0, NOW()
            FROM comunidade_membros cm
            JOIN usuarios u ON cm.usuario_id = u.id
            WHERE cm.comunidade_id = ? 
              AND cm.usuario_id != ? 
              AND u.pref_notif_comunidade = 1
        ";
        $stmt_notif = $conn->prepare($sql_notif);
        $stmt_notif->bind_param("isii", $post_id, $mensagem_notif, $comunidade_id, $usuario_id);
        $stmt_notif->execute();
        $stmt_notif->close();

        error_log("[enviar-post] 🔔 Notificações em lote enviadas para membros da comunidade ID $comunidade_id (post_id = $post_id)");
    
    }

    // ============================================================
    // RESPOSTA
    // ============================================================
    if ($is_ajax) {
        ob_clean();
        echo json_encode(['status' => 'success', 'message' => 'Post publicado com sucesso!']);
        exit();
    } else {
        $_SESSION['sucesso_post'] = 'Sussurro enviado para a Fenda!';
        if ($comunidade_id !== null) {
            header("Location: comunidade.php?id=" . $comunidade_id . "#feed-comunidade");
        } else {
            header("Location: feed.php");
        }
        exit();
    }
} else {
    $erro = $stmt->error;
    $stmt->close();
    error_log("[enviar-post] ❌ Erro ao inserir no banco: " . $erro);
    if (!empty($caminhosEnviados)) {
        error_log("[enviar-post] 🔴 Rollback: deletando " . count($caminhosEnviados) . " arquivos do B2");
        foreach ($caminhosEnviados as $caminho) deleteFromB2($caminho, $usuario_id);
    }
    if ($is_ajax) {
        http_response_code(500);
        ob_clean();
        echo json_encode(['status' => 'error', 'message' => 'Erro ao salvar o post: ' . $erro]);
        exit();
    } else {
        $_SESSION['erro_post'] = 'Erro ao salvar o post: ' . $erro;
        header("Location: " . ($comunidade_id !== null ? "comunidade.php?id=$comunidade_id" : "feed.php"));
        exit();
    }
}