<?php include_once __DIR__ . '/../conexao.php';?>
<section class="filtros-container">
    <?php $todos_ativo = !isset($_GET['categoria']) || $_GET['categoria'] == ''; ?>
    <a href="feed.php"
       class="filtro-btn <?php echo $todos_ativo ? 'ativo' : ''; ?>"
       <?php echo $todos_ativo ? 'aria-current="true"' : ''; ?>>
        #TODOS
    </a>

    <?php
    // Busca as categorias existentes
    $sql_categorias = "SELECT DISTINCT categoria FROM mensagens WHERE categoria IS NOT NULL AND categoria != '' ORDER BY categoria ASC";
    $res_cats = mysqli_query($conn, $sql_categorias);

    while($cat = mysqli_fetch_assoc($res_cats)) {
        $nome_cat = $cat['categoria'];
        $eh_ativo = (isset($_GET['categoria']) && $_GET['categoria'] == $nome_cat);
        $selected_class = $eh_ativo ? 'ativo' : '';
        $aria_current = $eh_ativo ? ' aria-current="true"' : '';
        
        // O urlencode protege contra espaços ou caracteres especiais
        echo "<a href='feed.php?categoria=" . urlencode($nome_cat) . "' class='filtro-btn $selected_class'$aria_current>#" . strtoupper($nome_cat) . "</a>";
    }
    ?>
</section>
