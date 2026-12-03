# Nota de continuidade — iPhone 5C / Safari 10

**Data:** 2026-12-03  
**Branch:** `main`  
**Estado:** Experimento estacionado; alterações atuais ainda locais, sem commit ou deploy.  
**Dispositivo reportado:** iPhone 5C, iOS 10.3.3 / Safari 10, testado em localhost pela rede local.

## Decisão

Não ampliar agora o escopo para "compatibilidade total" com Safari 10. Preservar os ajustes cirúrgicos já feitos e priorizar o trabalho de `translateL` v0.2.2. Qualquer retomada deve ser progressiva e limitada às falhas reproduzidas no aparelho; não adicionar prefixos `-webkit-` em massa nem alterar o protocolo `translateL`.

## O que já foi corrigido e validado

- O `<dialog>` de confirmação não deve mais aparecer fechado em Safari sem suporte nativo: CSS oculta `dialog:not([open])`, e `js/fenda-main.js` oferece `show()`/`close()` apenas quando ausentes, sincronizando o atributo e a propriedade `open` usada pela trava de foco.
- O texto do terminal Hacker pode quebrar em larguras de até 320px.
- Foram adicionados fallbacks CSS pontuais de viewport, scroll e Flexbox/Grid em `root.css`, `layout.css`, `feed.css`, `comentarios.css` e `lightbox.css`.
- O botão de bússola não encolhe no layout Flexbox; o rodapé tem espaço inferior adicional.
- A quebra de usernames e texto contínuo foi reforçada nos balões de comentário.
- Os `-webkit-sticky` acrescentados pelo Léo em `comentarios.css` e `lightbox.css` foram preservados.

Checagens feitas: CSS sem diagnósticos no editor, `node --check js/fenda-main.js`, `php -l` em `index.php`, `feed.php`, `comentarios-post.php` e `comentarios-drawer.php`, além de `git diff --check` e `git diff --cached --check`. Isso não substitui validação manual de todos os fluxos no aparelho.

## Problemas ainda relatados no aparelho

- A tela de boot (`#bios-boot` / `.hacker-boot-screen`) ainda cobre o conteúdo de `index.php`; a quebra da linha longa foi corrigida, mas o ciclo de vida/fechamento do overlay precisa ser investigado separadamente.
- Léo relatou que páginas longas como `index.php`, `perdidos.php`, `quem-somos.php` e `diretrizes.php` não rolam verticalmente de forma confiável no Safari 10.
- O rodapé ainda pode ficar parcialmente sob a barra inferior do Safari; validar a reserva de espaço com a barra visível e recolhida.
- Conferir no aparelho se listas de comentários e drawers continuam roláveis depois de abrir/fechar modais.

## Próximo passo se retomado

1. Investigar primeiro o estado de `#bios-boot`: quando deveria desaparecer, qual script o oculta e se a falha ocorre só no Safari 10.
2. Reproduzir a rolagem em uma página longa sem modal aberto; conferir alturas fixas em `html`/`body`, `overflow` e o elemento que deve rolar. Evitar prender a página ao viewport sem necessidade.
3. Testar separadamente o footer com a barra inferior do Safari visível e recolhida.
4. Revalidar dialog, foco, Escape, scroll de drawer e listas para não regredir acessibilidade.
5. Só então decidir se há um fallback pequeno adicional; manter o restante como progressive enhancement.

Não alterar `js/translateL-core.js`, `js/translateL-voice-controller.js`, `css/translatel.css` nem integrações do protocolo. Não fazer merge ou troca de branch como parte deste experimento.
