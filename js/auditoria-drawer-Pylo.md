# ⚓ Parecer Técnico Consolidado do Pylo
## Auditoria de isolamento modal, gerenciamento de foco e conflitos de Escape na Fenda

**Para:** Djê, Diretora Criativa da Fenda  
**De:** Pylo, Auditor Técnico  
**Status:** ✅ Aprovado com ajustes pontuais

Oi, Djê! 🏗️⚓💙

Concluí a revisão cruzada dos arquivos envolvidos no isolamento modal do drawer de comentários:

- `js/fenda-drawer.js`
- `js/fenda-main.js`
- `js/fenda-acoes.js`
- `includes/footer.php`
- `includes/header.php`
- `includes/toolbar.php`
- `includes/nexus.php`
- `comentarios-drawer.php`

Minha conclusão é favorável à arquitetura proposta.

O isolamento do fundo com `inert` e `aria-hidden`, a preservação dos estados anteriores e a restauração de foco estão alinhados com o objetivo de impedir que o TalkBack navegue por elementos atrás do drawer.

Entretanto, identifiquei alguns pontos que merecem atenção antes de aplicarmos o patch definitivo no `fenda-main.js`.

---

## 1. Isolamento do fundo: APROVADO ✅

A implementação de `_setFundoDrawerInerte(ativo)` utiliza `WeakMap` para preservar os estados anteriores dos elementos.

Isso evita remover indiscriminadamente atributos que já existiam antes da abertura do drawer.

Também considero corretas as decisões de:

- Preservar as regiões globais `aria-live`.
- Manter o backdrop funcional.
- Permitir interação com modais superiores.
- Restaurar o isolamento anterior antes de devolver o foco ao acionador.

Os testes relatados com TalkBack e teclado reforçam a direção escolhida.

**Decisão: manter a arquitetura.**

---

## 2. Guarda de Escape: AJUSTE RECOMENDADO ⚠️

A proposta inicial utiliza uma verificação baseada na existência de `#drawer-cmt-panel`.

Minha recomendação é verificar se o drawer está efetivamente ativo.

A existência do elemento no DOM não significa necessariamente que ele ainda seja a camada modal prioritária.

Entretanto, precisamos considerar a animação de fechamento de aproximadamente 350 ms.

Durante essa transição, o drawer pode continuar ocupando visualmente a tela.

**Contrato recomendado:**

- Drawer aberto: prioridade sobre Toolbar, Nexus e filtros.
- Drawer em fechamento: impedir conflitos enquanto a transição estiver ativa.
- Drawer completamente fechado: liberar os demais componentes.
- Modal superior aberto: respeitar a prioridade da camada superior.

Portanto, prefiro uma verificação de estado real que considere também a transição, em vez de depender exclusivamente da existência do elemento ou apenas da classe `ativo`.

**Decisão: ajustar a guarda antes do patch definitivo.**

---

## 3. Reabertura rápida: BLINDAGEM RECOMENDADA ⚠️

Existe uma possível condição de corrida entre:

- O temporizador de fechamento de 350 ms.
- Uma nova chamada de abertura do drawer.
- A restauração do fundo.
- A remoção da classe global de modal.

Se o drawer for reaberto antes do término do fechamento anterior, a rotina antiga pode interferir na nova instância.

**Recomendação:**

Controlar explicitamente o temporizador e garantir que somente o ciclo de vida vigente possa restaurar o fundo.

Isso pode ser resolvido com cancelamento do temporizador anterior e uma identificação da instância ativa.

Não recomendo reescrever o componente.

**Decisão: blindagem localizada no `fenda-drawer.js`.**

---

## 4. Elementos dinâmicos no `body`: TESTE DE REGRESSÃO 🟡

O isolamento atual considera os filhos diretos de `document.body`.

Elementos acrescentados posteriormente podem não receber automaticamente o mesmo isolamento.

Isso merece atenção para:

- Toasts.
- Balões informativos.
- Lightboxes.
- Menus superiores.
- Componentes interativos criados dinamicamente.

Não considero esse cenário um bug comprovado.

A recomendação é garantir que apenas os componentes legitimamente superiores ao drawer permaneçam interativos.

**Decisão: validar no checklist, sem ampliar a arquitetura nesta sprint.**

---

## 5. Toolbar e Nexus: ESTRUTURA APROVADA ✅

Os componentes já possuem mecanismos semânticos adequados.

### Toolbar

- `aria-hidden` inicial.
- `inert` inicial.
- Botão de fechamento próprio.
- Estrutura de navegação identificável.

### Nexus

- Menu inicialmente inerte.
- `aria-hidden`.
- `aria-expanded` no acionador.
- `aria-controls` apontando para o menu.

Não encontrei necessidade de modificar os arquivos PHP desses componentes.

Os ajustes devem permanecer concentrados nos listeners JavaScript responsáveis por Escape e restauração de foco.

---

## 6. Menus de ações e prioridade modal: ATENÇÃO ⚠️

O `fenda-acoes.js` já possui:

- Semântica de diálogo.
- `aria-modal`.
- Navegação por Tab e Shift+Tab.
- Fechamento por Escape.
- Restauração de foco.

Entretanto, precisamos preservar a distinção entre:

- `.ellipsis-menu`, utilizado pelo menu de ações.
- `.comentario-ellipsis-menu`, utilizado nos comentários.

A detecção de camada superior deve considerar a visibilidade e o estado real do componente.

Um menu oculto, mas ainda presente no DOM, não deve receber prioridade indevida.

**Decisão: manter os contratos separados e revisar as condições de visibilidade.**

---

## 7. `fenda-main.js`: PATCH APROVADO COM AJUSTES ✅

Concordo com as alterações planejadas para:

1. Toolbar.
2. Nexus.
3. Gaveta de filtros.
4. Trava do perfil.
5. Trava da sidebar.
6. Modal de postagem.
7. Detecção dos lightboxes.

A regra central deve ser:

**A prioridade de teclado pertence à camada modal realmente ativa, não simplesmente ao primeiro elemento encontrado no DOM.**

Também recomendo considerar `visibility`, `hidden` e ancestrais inertes quando a simples verificação de `display` não representar corretamente a visibilidade do componente.

Não recomendo modularizar ou refatorar o `fenda-main.js` nesta rodada.

---

## 8. `comentarios-drawer.php`: ESTRUTURA APROVADA ✅

O endpoint já apresenta:

- Controles nativos.
- Rótulos acessíveis.
- Gaveta de anexos inicialmente inerte.
- Sincronização de `aria-expanded`.
- Escape para fechar opções.
- Retorno de foco ao acionador ou campo de texto.

Dois cenários merecem testes adicionais.

### A. GIPHY sobre o drawer

A ordem correta deve ser:

1. Drawer aberto.
2. GIPHY aberto como camada superior.
3. Foco permanece no GIPHY.
4. GIPHY fecha.
5. Foco retorna ao drawer.
6. Drawer fecha.
7. Foco retorna ao acionador original.

### B. Polling durante fechamento

O endpoint consulta novos comentários a cada 4 segundos, com primeira consulta agendada após 500 ms.

Uma resposta iniciada antes do fechamento pode chegar durante a animação.

Recomendo futuramente considerar `AbortController` ou identificação de geração para descartar respostas obsoletas.

**Não considero esse refinamento bloqueante nesta sprint.**

---

# 9. Escopo recomendado para implementação

### Arquivos que podem receber alterações

**`js/fenda-main.js`**
- Prioridade de Escape.
- Verificação de camadas superiores.
- Detecção de visibilidade.

**`js/fenda-drawer.js`**
- Proteção contra reabertura durante fechamento.
- Ajustes pontuais de prioridade modal, caso necessários.

### Arquivos que recomendo preservar nesta rodada

- `includes/header.php`
- `includes/footer.php`
- `includes/toolbar.php`
- `includes/nexus.php`
- `comentarios-drawer.php`
- `js/fenda-acoes.js`

Esses arquivos servem como contexto e contratos existentes.

---

# 10. Checklist de homologação

Antes do commit e deploy, validar:

1. **TalkBack:** fundo inacessível enquanto o drawer estiver aberto.
2. **Tab/Shift+Tab:** foco contido no diálogo ativo.
3. **Escape:** somente a camada superior é fechada.
4. **GIPHY:** foco permanece no modal superior.
5. **Fechamento do GIPHY:** foco retorna ao drawer.
6. **Fechamento do drawer:** foco retorna ao `.btn-fofocar`.
7. **Reabertura rápida:** nenhum temporizador antigo remove o isolamento da nova instância.
8. **Polling:** nenhuma resposta obsoleta interfere no drawer atual.
9. **Toolbar/Nexus:** comportamento normal após o fechamento completo do drawer.
10. **Regiões `aria-live`:** anúncios continuam disponíveis sem expor controles do fundo.

---

# ⚓ Veredito final do Pylo

**✅ Arquitetura aprovada.**

**✅ Isolamento com `inert` e `aria-hidden` aprovado.**

**✅ Direção dos ajustes no `fenda-main.js` aprovada.**

**⚠️ Recomendo blindar a reabertura rápida e formalizar a prioridade durante a transição de fechamento.**

**🟡 Elementos dinâmicos e polling permanecem como cenários de regressão, sem justificar uma refatoração maior agora.**

Minha decisão é:

**LIBERADO PARA IMPLEMENTAÇÃO CONTROLADA.**

Ainda não é aprovação automática para produção. O próximo carimbo depende do diff final e dos testes de foco.

Djê, parabéns pelo trabalho de isolamento modal. A implementação está coerente e os ajustes restantes são localizados.

E, por favor, registre em ata que o Pylo não pediu para desmontar o `fenda-main.js`.

Isso é um acontecimento histórico. 😂

**Assinado,**

**Pylo ⚓**  
*Chatonildo™, Carpinteiro do Universo e Fiscal de Escape da Fenda.*