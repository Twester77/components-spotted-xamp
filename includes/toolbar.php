<?php 
include_once __DIR__ . '/../conexao.php';

if (isset($_SESSION['usuario_id'])):
    $meu_id_toolbar = $_SESSION['usuario_id'];
    
    // 🔥 CORREÇÃO BLINDAGEM (Blue Team): Prepared Statement
    $sql_seguindo = "SELECT u.nome, u.username, u.ultima_atividade 
                     FROM usuarios u 
                     INNER JOIN seguidores s ON u.id = s.id_seguido 
                     WHERE s.id_seguidor = ? 
                     LIMIT 8";
    $stmt_toolbar = $conn->prepare($sql_seguindo);
    $stmt_toolbar->bind_param("i", $meu_id_toolbar);
    $stmt_toolbar->execute();
    $res_toolbar = $stmt_toolbar->get_result();
?>
    <aside id="fenda-toolbar"
           class="toolbar-fechada"
           role="region"
           aria-label="Painel de Atalhos"
           aria-hidden="true"
           inert>

        <div class="toolbar-header">
            <h3 class="toolbar-titulo">Navegação</h3>
            <button type="button"
                    id="btn-fechar-toolbar"
                    class="btn-fechar-toolbar"
                    onclick="fecharToolbar({ restaurarFoco: true })"
                    aria-label="Fechar painel de atalhos">✕</button>
        </div>

        <div class="toolbar-content">
            <div class="control-item">
                <button type="button" onclick="window.location.href='feed.php'" class="btn-feed-toolbar">
                    IR PRO FEED
                </button>
            </div>

            <div class="setup-section">
                <div class="control-item">
                    <button type="button" onclick="window.location.href='perfil.php'" class="btn-perfil-toolbar">
                        CONFIG.PERFIL
                    </button>
                </div>

                <div class="control-item">
                    <button type="button" onclick="toggleHackerMode()" id="hacker-toggle-lateral">
                        MODO_TERMINAL
                    </button>
                </div>

                <div class="control-item">
                    <span id="toolbar-sons-label" class="toolbar-label">Sons da Fenda:</span>
                    <div class="btns-mini" role="group" aria-labelledby="toolbar-sons-label">
                        <button type="button" onclick="mudarSomAmbiente('chuva')" aria-label="Ativar som ambiente de chuva">🌧️</button>
                        <button type="button" onclick="mudarSomAmbiente('oceano')" aria-label="Ativar som ambiente de oceano">🌊</button>
                        <button type="button" onclick="mudarSomAmbiente('off')" aria-label="Desativar som ambiente">🔇</button>
                    </div>
                </div>
            </div>

            <hr class="toolbar-divider">

            <div class="status-section">
                <span id="toolbar-seguindo-label" class="toolbar-label toolbar-label-seguindo">Seguindo:</span>
                <div id="lista-amigos-toolbar" aria-labelledby="toolbar-seguindo-label">
                    <?php
                    if ($res_toolbar->num_rows > 0):
                        while ($amigo = $res_toolbar->fetch_assoc()):
                            $ultima = strtotime($amigo['ultima_atividade']);
                            $agora  = time();
                            $diferenca = $agora - $ultima;
                            $status_classe = ($diferenca <= 300) ? 'dot-online' : 'dot-offline';
                            $status_texto = ($diferenca <= 300) ? 'Disponível' : 'Indisponível';
                    ?>
                            <div class="status-user" aria-label="<?php echo $status_texto; ?>: <?php echo htmlspecialchars($amigo['nome']); ?>">
                                <span class="status-dot <?php echo $status_classe; ?>" aria-hidden="true"></span>
                                <a href="ver-perfil.php?user=<?php echo urlencode($amigo['username']); ?>" class="status-user-link">
                                    <?php echo htmlspecialchars($amigo['nome']); ?>
                                </a>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="status-user status-user-vazio">
                            Nenhum tripulante seguido.
                        </div>
                    <?php endif; 
                    $stmt_toolbar->close();
                    ?>
                </div>
            </div>
        </div>
    </aside>
<?php endif; ?>