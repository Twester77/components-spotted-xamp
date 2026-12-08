<?php
// 1. PRIMEIRO: Conexão e Sessão (Obrigatório, não pode faltar)
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/includes/upload_engine.php';

// 2. SEGUNDO: Segurança (Bloqueia quem não está logado)
if (!isset($_SESSION['usuario_id'])) {
    header("Location: index.php");
    exit();
}

// TERCEIRO: Lógica do "Modo Gaveta"
$isAjax = isset($_GET['modo']) && $_GET['modo'] === 'gaveta';

// QUARTO: Includes Condicionais
if (!$isAjax) {
    include 'includes/header.php';
    include 'includes/navbar.php';
    include 'includes/bolhas.php';
}

//QUINTO: Consulta ao banco (ADICIONADO pref_swipe_balanga)
$id_meu = $_SESSION['usuario_id'];
$query = "SELECT id, nome, foto, bio, capa, username, atletica_id, 
          pref_vibe_padrao, pref_cor_padrao, pref_swipe, pref_bolhas, 
          pref_som_trilha, pref_som_notif, pref_pip, pref_badge, 
          pref_notif_comunidade, pref_swipe_balanga, pref_estilo_comentario 
          FROM usuarios WHERE id = '$id_meu'";
$resultado = mysqli_query($conn, $query);
$dados = mysqli_fetch_assoc($resultado);

// 🛡️ Blindando os nomes dos arquivos
$foto_limpa = !empty($dados['foto']) ? htmlspecialchars($dados['foto'], ENT_QUOTES, 'UTF-8') : '';
$capa_limpa = !empty($dados['capa']) ? htmlspecialchars($dados['capa'], ENT_QUOTES, 'UTF-8') : '';

// 🔥 OBTÉM AS URLs DO B2 COM FALLBACK CENTRALIZADO
try {
    $b2 = B2Client::getInstance();
    // Avatar com fallback centralizado
    $foto_atual = obterUrlComFallback($foto_limpa, 'uploads/ui/default_masculino.webp', $b2, true);
    // Capa com fallback centralizado
    $capa_atual = obterUrlComFallback($capa_limpa, 'uploads/ui/default_capa_masculino.webp', $b2, true);
} catch (Exception $e) {
    error_log('[PERFIL] Falha ao instanciar B2: ' . $e->getMessage());
    $foto_atual = 'uploads/ui/default_masculino.webp';
    $capa_atual = 'uploads/ui/default_capa_masculino.webp';
}

$vibe_default = $dados['pref_vibe_padrao'] ?? 'vibe-glass';
$cor_banco = $dados['pref_cor_padrao'] ?? '#70cde4';
if (substr($cor_banco, 0, 1) !== '#') {
    $cor_banco = '#' . $cor_banco;
}
$trilha_default = $dados['pref_som_trilha'] ?? 'ondas';
$notif_default = $dados['pref_som_notif'] ?? 'padrao';
$cor_default = $cor_banco;
$bolhas_default = $dados['pref_bolhas'] ?? 1;
$classe_presenca = ($id_meu == 1) ? 'perfil-gold' : '';
?>

<main class="main-perfil-container-config <?php echo $classe_presenca; ?>">

    <form action="processa-perfil.php" method="POST" enctype="multipart/form-data" id="form-perfil">
        <div class="perfil-header-container">
            <div class="capa-wrapper">
                <?php if (!empty($dados['capa'])): ?>
                    <img src="<?php echo $capa_atual; ?>" class="img-capa-preview" alt="Sua imagem de capa de perfil"
                        onerror="this.src='uploads/ui/default_capa_masculino.webp';">
                <?php else: ?>
                    <div class="capa-default-fenda" style="background: linear-gradient(135deg, #004a8f 0%, #00a896 100%); display: flex; align-items: center; justify-content: center;">
                        <span style="color: white; font-weight: bold; font-size: 1.3rem;">BEM-VINDO À FENDA!</span>
                    </div>
                <?php endif; ?>
                <!-- IDE Copilot — 2026-12-07: uploads de capa/avatar entram no Tab e ativam o input por Enter/Espaço via fenda-main.js. -->
                <label id="label-capa" for="input-capa-perfil" class="btn-mudar-capa" tabindex="0" role="button" aria-label="Alterar imagem de capa">
                    <i class="fas fa-camera" aria-hidden="true"></i>
                    <input type="file" id="input-capa-perfil" name="capa" style="display:none;" aria-labelledby="label-capa">
                </label>
            </div>
        </div>

        <div class="avatar-wrapper">
            <img src="<?php echo $foto_atual; ?>" class="img-avatar-perfil" alt="Sua foto de avatar"
                onerror="this.src='uploads/ui/fallback-avatar.webp';">
            <label id="label-avatar" for="input-avatar-perfil" class="btn-mudar-avatar" tabindex="0" role="button" aria-label="Alterar foto do avatar">
                <i class="fas fa-pencil-alt" aria-hidden="true"></i>
                <input type="file" id="input-avatar-perfil" name="foto" style="display:none;" aria-labelledby="label-avatar">
            </label>
        </div>

        <div class="form-perfil-corpo">
            <h2 class="titulo-pagina">Configurações de Habitante</h2>

            <!-- ============================================================
                 Campo Nome
                 🔥 IARA – 2026-09-25
                 - HTML puro. A validação em tempo real vive no fenda-main.js
                   (dentro da função configurarFormularioPerfil), porque
                   <script> injetado via innerHTML não executa no drawer.
            ============================================================ -->
            <div class="campo-grupo" id="campo-nome-wrap">
                <label for="nome"><i class="fas fa-user-tag" aria-hidden="true"></i> Nome de Exibição</label>
                <input type="text" id="nome" name="nome"
                    value="<?php echo htmlspecialchars($dados['nome'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    placeholder="Como quer ser chamado no feed?"
                    pattern="[a-zA-ZÀ-ÿ\s]{2,25}" minlength="2" maxlength="25"
                    title="Digite um nome válido de 2 a 25 letras." required
                    autocomplete="name" aria-describedby="nome-helper">
                <small id="nome-helper" style="display:block; margin-top:5px;">
                    Apenas letras e espaços. De 2 a 25 caracteres. Sem números nem símbolos.
                </small>
            </div>

            <div class="campo-grupo" id="campo-username-wrap">
                <label for="username"><i class="fas fa-at" aria-hidden="true"></i> Seu Username (@ para menções)</label>
                <div class="input-username-wrapper">
                    <span>@</span>
                    <input type="text" id="username" name="username"
                        value="<?php echo htmlspecialchars($dados['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        pattern="[a-z0-9_\.]{5,18}" minlength="5" maxlength="18"
                        title="Apenas letras minúsculas, números, underline (_) ou ponto (.). Sem espaços! (De 5 a 18 caracteres)"
                        oninput="this.value = this.value.toLowerCase().replace(/\s/g, '')" required
                        aria-describedby="username-helper"
                        autocomplete="username">
                </div>
                <small id="username-helper" style="display:block; margin-top:5px;">
                    Apenas letras minúsculas, números, underline (_) ou ponto (.). Sem espaços. (5 a 18 caracteres)
                </small>
            </div>

            <div class="campo-grupo">
                <label for="atletica_id">Sua Atlética</label>
                <select name="atletica_id" id="atletica_id" class="input-fenda-select">
                    <option value="">Selecione sua Atlética...</option>
                    <option value="ads" <?php echo ($dados['atletica_id'] == 'ads') ? 'selected' : ''; ?>>Análise e Desenvolvimento de Sistemas (Overclock)</option>
                    <option value="agronomia" <?php echo ($dados['atletica_id'] == 'agronomia') ? 'selected' : ''; ?>>Engenharia Agronômica (Usagro)</option>
                    <option value="arquitetura" <?php echo ($dados['atletica_id'] == 'arquitetura') ? 'selected' : ''; ?>>Arquitetura (Arcana)</option>
                    <option value="biomedicina" <?php echo ($dados['atletica_id'] == 'biomedicina') ? 'selected' : ''; ?>>Biomedicina (Leptospirados)</option>
                    <option value="contabeis" <?php echo ($dados['atletica_id'] == 'contabeis') ? 'selected' : ''; ?>>Ciências Contábeis (Panda)</option>
                    <option value="direito" <?php echo ($dados['atletica_id'] == 'direito') ? 'selected' : ''; ?>>Direito (Soberana)</option>
                    <option value="ed-fisica" <?php echo ($dados['atletica_id'] == 'ed-fisica') ? 'selected' : ''; ?>>Educação Física (Demolidores)</option>
                    <option value="enfermagem" <?php echo ($dados['atletica_id'] == 'enfermagem') ? 'selected' : ''; ?>>Enfermagem (Ferma)</option>
                    <option value="eng-comp" <?php echo ($dados['atletica_id'] == 'eng-comp') ? 'selected' : ''; ?>>Engenharia de Computação (Octabit)</option>
                    <option value="eng-mecanica" <?php echo ($dados['atletica_id'] == 'eng-mecanica') ? 'selected' : ''; ?>>Engenharia Mecânica (MEC) </option>
                    <option value="farmacia" <?php echo ($dados['atletica_id'] == 'farmacia') ? 'selected' : ''; ?>>Farmácia (Narcótica)</option>
                    <option value="fisioterapia" <?php echo ($dados['atletica_id'] == 'fisioterapia') ? 'selected' : ''; ?>>Fisioterapia (Fisio) </option>
                    <option value="medicina" <?php echo ($dados['atletica_id'] == 'medicina') ? 'selected' : ''; ?>>Medicina (Javalaria)</option>
                    <option value="nutricao" <?php echo ($dados['atletica_id'] == 'nutricao') ? 'selected' : ''; ?>>Nutrição (Devoradores)</option>
                    <option value="pedagogia" <?php echo ($dados['atletica_id'] == 'pedagogia') ? 'selected' : ''; ?>>Pedagogia (Mediadores)</option>
                    <option value="psicologia" <?php echo ($dados['atletica_id'] == 'psicologia') ? 'selected' : ''; ?>>Psicologia (Psicose)</option>
                    <option value="propaganda" <?php echo ($dados['atletica_id'] == 'propaganda') ? 'selected' : ''; ?>>Publicidade (Puleiro)</option>
                    <option value="veterinaria" <?php echo ($dados['atletica_id'] == 'veterinaria') ? 'selected' : ''; ?>>Medicina Veterinária (MedVet)</option>
                </select>
            </div>

            <div class="campo-grupo">
                <label for="bio"><i class="fas fa-pencil-alt" aria-hidden="true"></i> Sua Bio</label>
                <textarea id="bio" name="bio" placeholder="Conte um pouco sobre você para a Fenda..." maxlength="350"><?php echo htmlspecialchars($dados['bio'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
            </div>

            <div class="campo-grupo" style="margin-top: 15px;">
                <label>Configurações de Áudio e Interface</label>
                <div class="audio-settings-card">
                    <input type="hidden" name="pref_som_trilha" id="drawer_input_pref_som_trilha" value="<?php echo $dados['pref_som_trilha']; ?>">
                    <input type="hidden" name="pref_som_notif" id="drawer_input_pref_som_notif" value="<?php echo $dados['pref_som_notif']; ?>">
                    <input type="hidden" name="pref_bolhas" id="drawer_input_pref_bolhas" value="<?php echo $dados['pref_bolhas']; ?>">

                    <span style="font-size: 0.9rem; color: #888; color:oklch(0.6268 0 0); font-weight: bold; text-transform: uppercase;">Som Ambiente</span>
                    <div class="audio-choices-container">
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_trilha'] == 'chuva') ? 'active' : '' ?>" data-som="chuva" aria-pressed="<?= ($dados['pref_som_trilha'] == 'chuva') ? 'true' : 'false' ?>" onclick="mudarSomAmbiente('chuva')">Chuva</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_trilha'] == 'ondas') ? 'active' : '' ?>" data-som="ondas" aria-pressed="<?= ($dados['pref_som_trilha'] == 'ondas') ? 'true' : 'false' ?>" onclick="mudarSomAmbiente('ondas')">Oceano</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_trilha'] == 'off') ? 'active' : '' ?>" data-som="off" aria-pressed="<?= ($dados['pref_som_trilha'] == 'off') ? 'true' : 'false' ?>" onclick="mudarSomAmbiente('off')">Mudo</button>
                    </div>

                    <div style="margin: 10px 0; border-top: 1px solid rgba(255,255,255,0.05);"></div>

                    <span style="font-size: 0.9rem; color: #888; font-weight: bold; text-transform: uppercase;">Notificações</span>
                    <div class="audio-choices-container">
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'padrao') ? 'active' : '' ?>" data-notif="padrao" aria-pressed="<?= ($dados['pref_som_notif'] == 'padrao') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('padrao')"><i class="fas fa-dot-circle" aria-hidden="true"></i> Padrão</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'cs') ? 'active' : '' ?>" data-notif="cs" aria-pressed="<?= ($dados['pref_som_notif'] == 'cs') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('cs')"><i class="fas fa-crosshairs" aria-hidden="true"></i> CS</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'resident') ? 'active' : '' ?>" data-notif="resident" aria-pressed="<?= ($dados['pref_som_notif'] == 'resident') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('resident')"><i class="fas fa-biohazard" aria-hidden="true"></i> RE</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'off') ? 'active' : '' ?>" data-notif="off" aria-pressed="<?= ($dados['pref_som_notif'] == 'off') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('off')"><i class="fas fa-bell-slash" aria-hidden="true"></i> Mudo</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'starwars') ? 'active' : '' ?>" data-notif="starwars" aria-pressed="<?= ($dados['pref_som_notif'] == 'starwars') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('starwars')"><i class="fas fa-jedi" aria-hidden="true"></i> Star Wars</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'mario') ? 'active' : '' ?>" data-notif="mario" aria-pressed="<?= ($dados['pref_som_notif'] == 'mario') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('mario')"><img src="imagensfoto/mushroom.png" width="18" style="vertical-align: middle;" alt=""> Mario</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'pokemon') ? 'active' : '' ?>" data-notif="pokemon" aria-pressed="<?= ($dados['pref_som_notif'] == 'pokemon') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('pokemon')"><img src="imagensfoto/pokebola.png" width="18" style="vertical-align: middle;" alt=""> Pokémon</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'digimon') ? 'active' : '' ?>" data-notif="digimon" aria-pressed="<?= ($dados['pref_som_notif'] == 'digimon') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('digimon')"><img src="imagensfoto/digivice.png" width="20" style="vertical-align: middle;" alt=""> Digimon</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'dbz') ? 'active' : '' ?>" data-notif="dbz" aria-pressed="<?= ($dados['pref_som_notif'] == 'dbz') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('dbz')"><img src="imagensfoto/esferas-nuvem.png" width="20" style="vertical-align: middle;" alt=""> DBZ</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'naruto') ? 'active' : '' ?>" data-notif="naruto" aria-pressed="<?= ($dados['pref_som_notif'] == 'naruto') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('naruto')"><img src="imagensfoto/kunai.png" width="20" style="vertical-align: middle;" alt=""> Naruto</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'streetfighter') ? 'active' : '' ?>" data-notif="streetfighter" aria-pressed="<?= ($dados['pref_som_notif'] == 'streetfighter') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('streetfighter')"><i class="fa-solid fa-hand-fist" aria-hidden="true"></i> Street Fighter</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'desgraca1') ? 'active' : '' ?>" data-notif="desgraca1" aria-pressed="<?= ($dados['pref_som_notif'] == 'desgraca1') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('desgraca1')"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Desgraça</button>
                        <button type="button" class="btn-audio-choice <?= ($dados['pref_som_notif'] == 'desgraca2') ? 'active' : '' ?>" data-notif="desgraca2" aria-pressed="<?= ($dados['pref_som_notif'] == 'desgraca2') ? 'true' : 'false' ?>" onclick="mudarTemaNotif('desgraca2')"><i class="fa-solid fa-skull" aria-hidden="true"></i> Quero dormir</button>
                    </div>

                    <div style="margin: 10px 0; border-top: 1px solid rgba(255,255,255,0.05);"></div>

                    <span style="font-size: 0.9rem; color: #888; font-weight: bold; text-transform: uppercase;">(De)feitos Visuais</span>
                    <div class="audio-choices-container">
                        <button type="button" class="btn-audio-choice btn-bolhas-on <?= ($dados['pref_bolhas'] == 1) ? 'active' : '' ?>" aria-pressed="<?= ($dados['pref_bolhas'] == 1) ? 'true' : 'false' ?>" onclick="setBolhasLocal(1)"> Bolhas On</button>
                        <button type="button" class="btn-audio-choice btn-bolhas-off <?= ($dados['pref_bolhas'] == 0) ? 'active' : '' ?>" aria-pressed="<?= ($dados['pref_bolhas'] == 0) ? 'true' : 'false' ?>" onclick="setBolhasLocal(0)"> Desligar</button>
                    </div>
                </div>
            </div>

            <div style="margin: 10px 0; border-top: 1px solid rgba(255,255,255,0.05);"></div>

            <div class="campo-grupo">
                <label for="pref_vibe_padrao">Vibe da Aura</label>
                <select name="pref_vibe_padrao" id="pref_vibe_padrao" class="input-fenda">
                    <option value="vibe-glass" <?php echo ($vibe_default == 'vibe-glass') ? 'selected' : ''; ?>>Padrão (Vidro)</option>
                    <option value="vibe-neon" <?php echo ($vibe_default == 'vibe-neon') ? 'selected' : ''; ?>>Neon (Preto Profundo)</option>
                    <option value="vibe-dark" <?php echo ($vibe_default == 'vibe-dark') ? 'selected' : ''; ?>>Dark (Eigengrau)</option>
                    <option value="vibe-light" <?php echo ($vibe_default == 'vibe-light') ? 'selected' : ''; ?>>Light (Solar)</option>
                    <option value="vibe-ads" <?php echo ($dados['pref_vibe_padrao'] == 'vibe-ads') ? 'selected' : ''; ?>>ADS (Overclock)</option>
                </select>
            </div>

            <!-- 🫧 BRASA – Seletor de Estilo de Comentários -->
            <div class="campo-grupo">
                <label for="pref_estilo_comentario">
                    <i class="fas fa-comments" aria-hidden="true"></i> Estilo dos Comentários
                </label>
                <select name="pref_estilo_comentario" id="pref_estilo_comentario" class="input-fenda-select">
                    <option value="whatsapp" <?php echo ($dados['pref_estilo_comentario'] ?? 'whatsapp') === 'whatsapp' ? 'selected' : ''; ?>>WhatsApp (Bolhas)</option>
                    <option value="cascata" <?php echo ($dados['pref_estilo_comentario'] ?? 'whatsapp') === 'cascata' ? 'selected' : ''; ?>>Cascata (Reddit-style)</option>
                </select>
                <small style=" margin-top:5px;">
                    Escolha como os comentários são exibidos para você.
                </small>
            </div>

            <!-- ✨ DJÊ – 2026-11-27: Vinculação ARIA (aria-labelledby / aria-describedby) nos switches e label for na Cor da Aura -->
            <!-- PiP -->
            <div class="config-item">
                <span id="lbl-pref-pip">Notificações Flutuantes (PiP):</span>
                <label class="switch">
                    <input type="checkbox" name="pref_pip" value="1"
                        aria-labelledby="lbl-pref-pip"
                        aria-describedby="desc-pref-pip"
                        <?php echo (isset($dados['pref_pip']) && $dados['pref_pip'] == 1) ? 'checked' : ''; ?>>
                    <span class="slider round" aria-hidden="true"></span>
                </label>
                <small id="desc-pref-pip">Receba notificações em janela flutuante (experimental, disponível apenas em desktop Chrome/Edge)</small>
            </div>

            <!-- Badge -->
            <div class="config-item">
                <span id="lbl-pref-badge">Badge no Ícone:</span>
                <label class="switch">
                    <input type="checkbox" name="pref_badge" value="1"
                        aria-labelledby="lbl-pref-badge"
                        aria-describedby="desc-pref-badge"
                        <?php echo (isset($dados['pref_badge']) && $dados['pref_badge'] == 1) ? 'checked' : ''; ?>>
                    <span class="slider round" aria-hidden="true"></span>
                </label>
                <small id="desc-pref-badge">Em apps instalados e sistemas compatíveis, mostra notificações não lidas no ícone enquanto a Fenda está aberta. Com o app fechado, a atualização exige notificações push.</small>
            </div>

            <!-- Notificações da Comunidade -->
            <div class="config-item">
                <span id="lbl-pref-notif-comunidade">Notificações da Comunidade:</span>
                <label class="switch">
                    <input type="checkbox" name="pref_notif_comunidade" value="1"
                        aria-labelledby="lbl-pref-notif-comunidade"
                        aria-describedby="desc-pref-notif-comunidade"
                        <?php echo (isset($dados['pref_notif_comunidade']) && $dados['pref_notif_comunidade'] == 1) ? 'checked' : ''; ?>>
                    <span class="slider round" aria-hidden="true"></span>
                </label>
                <small id="desc-pref-notif-comunidade">Receba notificações de novos posts nas comunidades que você participa</small>
            </div>

            <!-- 🔥 Toggle: Modo Swipe Balanga Teras (COM HIDDEN + CHECKBOX) -->
            <div class="config-item">
                <span id="lbl-pref-swipe-balanga">Modo Swipe Balanga Teras (Beta):</span>
                <label class="switch">
                    <!-- Hidden garante envio 0 quando desmarcado -->
                    <input type="hidden" name="pref_swipe_balanga" value="0">
                    <input type="checkbox" name="pref_swipe_balanga" value="1"
                        aria-labelledby="lbl-pref-swipe-balanga"
                        aria-describedby="desc-pref-swipe-balanga"
                        <?php echo (isset($dados['pref_swipe_balanga']) && $dados['pref_swipe_balanga'] == 1) ? 'checked' : ''; ?>>
                    <span class="slider round" aria-hidden="true"></span>
                </label>
                <small id="desc-pref-swipe-balanga">Ative o modo Pilha para os eventos do Balanga Teras (Swipe)</small>
            </div>

            <!-- Modo Swipe Feed -->
            <div class="config-item">
                <span id="lbl-pref-swipe">Modo Swipe no Feed (Beta):</span>
                <label class="switch">
                    <input type="checkbox" name="pref_swipe" value="1"
                        aria-labelledby="lbl-pref-swipe"
                        aria-describedby="desc-pref-swipe"
                        <?php echo ($dados['pref_swipe'] == 1) ? 'checked' : ''; ?>>
                    <span class="slider round" aria-hidden="true"></span>
                </label>
                <small id="desc-pref-swipe">Isso mudará seu feed para o modo empilhado (Swipe)</small>
            </div>

            <div class="campo-grupo">
                <label for="pref_cor_padrao">Cor da Aura</label>
                <input type="color" id="pref_cor_padrao" name="pref_cor_padrao" value="<?php echo $cor_default; ?>" style="border: none; background: none; cursor: pointer;">
            </div>

            <div class="perfil-controles">
                <button type="submit" class="btn-editar-atalho">SALVAR ALTERAÇÕES</button>
                <a href="ver-perfil.php?user=<?php echo htmlspecialchars($dados['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="btn-editar-atalho">
                    VER PERFIL PÚBLICO
                </a>
            </div>
        </div>
    </form>
</main>


<?php
// SÉTIMO: Footer condicional
if (!$isAjax) {
    include 'includes/footer.php';
}
?>