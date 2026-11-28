# Plano de recursos a partir do AdvPL Guia

> **Situação: aprovado parcialmente em 28/11/2026.** A Onda 1 foi aprovada para execução antes da primeira Alpha (ver seção 8). As Ondas 2 a 4 continuam como proposta e só serão iniciadas após nova decisão.

Levantamento de 28/11/2026, comparando o `core/` do Usina Docs (branch `main`, após o PR #79) com o repositório `advpl-usinabr-site`, que publica `advpl.usinabr.com.br`. English summary: [AdvPL Guide feature plan](../en/advpl-guide-feature-plan.md).

## 1. Objetivo

O Usina Docs nasceu depois do AdvPL Guia para reaproveitar o que o guia ensinou. Este plano:

1. registra o que o Usina Docs já oferece como CMS;
2. lista os recursos que o AdvPL Guia oferece e o núcleo ainda não tem;
3. separa o que é genérico (vai para o núcleo) do que é específico de AdvPL/Protheus (fica em extensão ou conteúdo);
4. propõe ondas de implementação, com critérios de aceite, para decidirmos o plano de ação;
5. registra as lições aprendidas que o núcleo deve evitar repetir.

## 2. O que o Usina Docs já oferece

| Área | Recursos já no núcleo |
| --- | --- |
| Conteúdo | Páginas estruturadas em blocos, rascunhos, publicação, revisões imutáveis, histórico visual com comparação e restauração, descarte de rascunho, ocultação e arquivamento. |
| Modelos | Editor versionado de modelos editoriais com artefatos obrigatórios; tipos de conteúdo `reference`, `article`, `lesson`, `class` e `entry_point`. |
| Artefatos | Artefatos reutilizáveis versionados (imagem, tabela, citação, diagrama, questionário, YouTube), referências fixadas por revisão e mapa de impacto. |
| Idiomas | PT, EN e ES versionados para páginas e artefatos, detecção de tradução desatualizada, tela de revisão de traduções, rotas localizadas e preferência de idioma do leitor. |
| Mídia e referências | Biblioteca de mídia com origem e licença, carregamento sob demanda, referências bibliográficas estruturadas. |
| Leitores e engajamento | Login Google/Microsoft com grupos Leitor, Editor e Administrador; comentários moderados; contagem de visualizações por edição de idioma; preferências de tema. |
| Publicação | Lote de publicação (release), seções editoriais, hashtags com glossário localizado, autores com biografia, avisos/indicador crítico, documentos legais localizados, página inicial de notícias, publicação em redes sociais. |
| SEO e operação | Sitemap dinâmico, `canonical` e `hreflang`, aparência do site, CSRF em todo POST, pacote de conteúdo (exportação/importação com checksums), CI em PHP 8.2/8.3, deploy automático com backup e rollback da instalação de notícias. |

## 3. O que o AdvPL Guia oferece

O guia é um site PHP sem framework, com conteúdo mantido em arquivos PHP (cerca de 780 arquivos `includes/content*.php`), parte dos dados em MySQL e parte em JSON com lock. Os recursos relevantes para um CMS são:

| # | Recurso do AdvPL Guia | Onde está | Situação no Usina Docs |
| --- | --- | --- | --- |
| A1 | Situação pública `published` / `review` / `soon`, com aviso visível “Em revisão” e lista “Em breve” | `CONTENT-RULES.md`, `includes/editorial.php` | Ausente (só rascunho/publicado) |
| A2 | Datas visíveis de criação (imutável) e de última revisão, em `America/Sao_Paulo`, com `<time datetime>` | `CONTENT-RULES.md` | Parcial (datas internas de revisão, sem regra pública) |
| A3 | Registro de evidência: o que foi lido, compilado, executado e o que segue pendente | `docs/*-PESQUISA.md`, campo `pe_doc_status` | Ausente |
| A4 | Validador que impede publicar sem campos essenciais e oculta blocos vazios | `includes/editorial.php` | Parcial (artefatos obrigatórios do modelo) |
| B1 | 14 modelos de página: classe, função, comando, ponto de entrada, timeline de PEs, diretiva, fundamento, curso, guia, guia de solução prática, artigo, integração, coleção, fonte histórica | `includes/page-models.php` | Parcial (5 tipos) |
| B2 | Exemplos de código com versões PT/EN/ES (variáveis e comentários localizados), destaque de sintaxe, botão copiar, imagem de resultado sob demanda | `CONTENT-RULES.md`, `SOURCE-COMMENT-RULES.md` | Ausente como artefato de código |
| B3 | Guia de solução prática: etapas com ação, conferência, dica, diagnóstico sintoma/causa/ação, checklist de homologação | `includes/solution-guide.php` | Ausente |
| B4 | Timeline e mapa de execução com vocabulário de formas (decisão, dados, evento, extensão, loop) | `includes/entry-point-timeline.php`, `docs/ESPECIFICACAO-MAPAS-DE-EXECUCAO.md` | Parcial (artefato de diagrama genérico) |
| B5 | Jornada de decisão por cartas que leva a um roteiro com etapas fixas e blocos condicionais | `guia-ambiente.php`, `includes/content-guia-ambiente.php` | Ausente |
| C1 | Pesquisa global sobre conteúdo nativo, com registros para métodos, parâmetros, propriedades, exemplos e seções, âncoras estáveis e abertura de blocos recolhidos | `includes/search-content.php` | Ausente (só busca administrativa por título) |
| C2 | Links contextuais automáticos a partir do catálogo, com prévia (tipo, assinatura, resumo) ao passar o mouse ou focar | `link-index.php`, `CONTENT-RULES.md` | Ausente |
| C3 | Índice por finalidade (“O que deseja fazer?”) com modo por objetivo e modo técnico, filtro e estado vazio | `grupos-funcoes.php`, `includes/function-goals.php` | Ausente |
| C4 | JSON-LD `TechArticle`/`Article` + `BreadcrumbList`, `datePublished`/`dateModified`, `hreflang` com `x-default` | `CONTENT-RULES.md` | Parcial (sem JSON-LD e sem `x-default`) |
| D1 | Avaliação Curtir/Descurtir por conta, idempotente, compartilhada entre idiomas, com painel de ranking e aprovação | `includes/article-ratings*.php`, `admin-ratings.php` | Ausente |
| D2 | Visualizações com incremento diário, importação de histórico com hash da origem e falha explícita (nunca zero falso) | `includes/page-views*.php`, `docs/CONTADOR-E-BACKUP.md` | Parcial (total por edição, sem série diária) |
| E1 | Solicitação de publicação e fila pública de pautas, com voto por conta, consolidação de títulos e limite por hora | `solicitar-publicacao.php`, `pautas.php`, `docs/FILA-EDITORIAL.md` | Ausente |
| E2 | Apoio externo (Apoia.se) com intenção registrada e confirmação administrativa por referência única com hash | `docs/FILA-EDITORIAL.md`, `SPONSORED-CONTENT.md` | Ausente |
| E3 | Prioridade orientada por demanda (editorial, demanda, lacuna, tendência, votos) | `EDITORIAL-PRIORITY.md`, `includes/editorial-demand.php` | Ausente |
| E4 | Planejamento editorial unificado: tarefas derivadas do catálogo, traduções faltantes, revisões e pautas, com responsável, prazo, próxima ação, estados e histórico | `admin-editorial-planner.php`, `docs/PLANEJAMENTO-EDITORIAL.md` | Parcial (revisão de traduções, sem planejamento) |
| F1 | Backup do banco pelo painel, com snapshot transacional de todas as tabelas | `admin-database-backup.php`, `includes/database-backup.php` | Ausente no painel (existe só no deploy de notícias) |
| F2 | Verificador de links internos/externos e de `canonical`, sem gerar visualizações artificiais | `tools/check-function-goal-links.py` | Ausente |
| G1 | Treinamento: matrícula, progresso por aula, questionários, pontos, conquistas, indicadores, programa L0–L7 | `training/` | Planejado na Fase 5 |
| H1 | Emulador AdvPL, anúncios com consentimento, serviço “plus” de download | `emulator-frame.php`, `cookies.php` | Fora do núcleo (ver seção 5) |

## 4. Propostas de implementação

Cada proposta indica a área do núcleo, o tamanho estimado (P, M, G) e o critério de aceite. Os tamanhos são relativos e servem só para comparar; não são prazos.

### Onda 1 — Fundamentos editoriais para migrar o piloto (antes da primeira Alpha)

Sem estes itens, as páginas do AdvPL Guia perderiam informação ao serem importadas.

| ID | Proposta | Tamanho | Critério de aceite |
| --- | --- | --- | --- |
| P1 | **Situação pública da página** (`published`, `review`, `soon`) separada do estado interno rascunho/publicado. `review` mostra aviso visível em PT/EN/ES; `soon` aparece em coleções sem página técnica. | M | Migração nova, sem alterar revisões existentes; pacote de conteúdo exporta e importa a situação; testes cobrem aviso e coleções. |
| P2 | **Datas públicas de criação e revisão** com `<time datetime>`, criação imutável e revisão atualizada só por ação editorial explícita. | P | Criação preservada ao republicar; revisão separada da data técnica da revisão imutável; aparece no JSON-LD. |
| P3 | **Registro de evidência por página**: fontes consultadas, escopo de versão, verificações feitas (leitura, compilação, execução) e pendências, visível ao editor e, opcionalmente, ao leitor. | M | Modelo pode exigir o registro; ausência bloqueia `published` quando exigida; texto genérico, sem termos de AdvPL. |
| P4 | **Artefato de exemplo de código** com variantes por idioma, linguagem declarada, destaque de sintaxe acessível (não só cor), botão copiar e imagem de resultado sob demanda. | M | Reaproveita artefatos versionados e tradução; copiar usa o texto puro; alvo de 44 px e foco visível. |
| P5 | **Modelos técnicos representativos**: função/comando, classe com métodos recolhíveis, ponto de entrada e artigo, montados no editor de modelos existente. Conclui o item aberto da Fase 1. | G | Uma página real de cada tipo do AdvPL Guia recriada sem perda de campos visíveis. |
| P6 | **SEO completo**: JSON-LD `TechArticle`/`Article`/`BreadcrumbList` gerado só com dados visíveis e `hreflang` com `x-default`. | P | Teste valida JSON e a reciprocidade de `hreflang`; sitemap inalterado. |
| P7 | **Importador do AdvPL Guia para pacote de conteúdo**: ferramenta externa ao núcleo que lê os bundles PHP e gera um pacote 0.1, mais o inventário de URLs, redirecionamentos e mídia (item 4 do próximo ciclo). | G | Conjunto representativo importado em homologação; relatório lista campos descartados; nenhuma URL pública quebrada. |

### Onda 2 — Descoberta e sinais do leitor

| ID | Proposta | Tamanho | Critério de aceite |
| --- | --- | --- | --- |
| P8 | **Pesquisa pública** sobre o conteúdo publicado, indexando blocos e campos estruturados (métodos, parâmetros, exemplos, seções) com âncoras estáveis; identificadores técnicos sem distinção de caixa; prioridade para correspondência exata. SQLite FTS5 como primeira opção. | G | Índice reconstruído a partir das revisões publicadas, nunca de uma cópia editorial paralela; abrir resultado expande o bloco recolhido. |
| P9 | **Links contextuais com prévia**: termos do catálogo viram links no texto editorial, nunca em código, títulos, referências ou links existentes; prévia compacta com tipo, assinatura e resumo. | M | Desligável por site e por página; funciona sem hover; nova página reconhecida automaticamente. |
| P10 | **Coleções e índice por finalidade**: modelo `collection` com grupos, filtros, estados publicados/em revisão/em breve e modo por objetivo. | M | O índice usa a última revisão publicada de cada página e nunca promete página inexistente. |
| P11 | **Avaliação Curtir/Descurtir** por conta, idempotente, compartilhada entre idiomas, com painel de ranking e aprovação, sem dados pessoais na tabela. | M | Repetir a requisição não soma voto; falha do banco aparece como indisponível, nunca como zero. |
| P12 | **Visualizações diárias** (série por dia e fuso do site) e importação de histórico com hash da origem. | P | Importação idempotente; robôs e páginas administrativas excluídos; totais existentes preservados. |

### Onda 3 — Operação editorial e participação

| ID | Proposta | Tamanho | Critério de aceite |
| --- | --- | --- | --- |
| P13 | **Planejamento editorial unificado**: tarefas manuais e derivadas (tradução faltante ou desatualizada, página em `review`, item `soon`, pauta), com responsável, prazo, próxima ação, estados Planejado/Em andamento/Bloqueado/Concluído/Arquivado e histórico. | G | Nada é concluído silenciosamente quando a origem some; salvar planejamento não publica nem altera conteúdo. |
| P14 | **Fila participativa de pautas**: solicitação por leitor autenticado, voto por conta, consolidação por título normalizado, limite por hora, estados públicos e moderação. | M | Leitura pública; POST com CSRF; nenhum dado pessoal exibido. |
| P15 | **Apoio externo configurável**: URL HTTPS por site, intenção registrada, confirmação manual com referência única guardada como hash. Sem gateway de pagamento no núcleo. | P | Botão desativável; a mesma referência não conta duas vezes. |
| P16 | **Prioridade orientada por demanda**: notas editorial, demanda, lacuna e tendência, mais votos; pesquisas sem resultado (P8) viram sinal agregado, sem guardar a consulta com identificação do leitor. | M | Fórmula documentada e configurável; pontuação nunca exibida como quantidade de pedidos. |
| P17 | **Backup e restauração pelo painel** com snapshot transacional e teste de restauração; base para o item 6 do próximo ciclo e para o marco Beta. | M | Restauração em banco vazio reproduz o site; segredos fora do arquivo. |
| P18 | **Verificador de links e metadados** (CLI) para links internos, externos, `canonical` e `hreflang`, com identificador excluído da contagem de visualizações. | P | Relatório JSON; roda na CI contra a instalação de homologação. |

### Onda 4 — Modelos avançados e aprendizagem

| ID | Proposta | Tamanho | Critério de aceite |
| --- | --- | --- | --- |
| P19 | **Guia de solução prática**: etapas com ação, conferência, dica e exemplos vinculados; diagnóstico sintoma/causa/ação; checklist; navegação lateral no desktop e fluxo único no celular. Serve também a procedimentos controlados (Fase 4). | G | Âncoras por etapa integradas à pesquisa; PT/EN/ES completos. |
| P20 | **Artefato de fluxo/timeline** com vocabulário de formas e significado repetido em texto, para mapas de execução e procedimentos. | M | Legível a partir de 320 px; cor nunca é o único sinal. |
| P21 | **Jornada de decisão**: perguntas em cartas que levam a um roteiro com etapas fixas e blocos condicionais (`when`), cada bloco com fonte, verificação e situação própria. | G | Etapa sem bloco aparece como “em elaboração”; rota com bloco em rascunho mostra aviso. |
| P22 | **Módulo de Treinamentos**: seguir a Fase 5 e o documento [Módulo de Treinamentos](modulo-treinamentos.md), usando o piloto `training/` do AdvPL Guia como fonte de regras, não de código. | G | Conforme a Fase 5. |

## 5. O que deve ficar fora do núcleo

| Recurso | Motivo | Proposta |
| --- | --- | --- |
| Emulador AdvPL | Específico de uma linguagem e de um ambiente. | Extensão do site AdvPL Guia, incorporada por um bloco de incorporação genérico. |
| Anúncios (AdSense) e consentimento de cookies | Monetização é decisão de cada instalação. | Ponto de extensão para scripts de terceiros condicionado a consentimento; documentos legais já existem no núcleo. |
| Serviço “plus” (download de roteiros) | Modelo de negócio do guia. | Fora do escopo até haver uma decisão sobre conteúdo pago. |
| Regras editoriais de AdvPL (TDN, PARAMIXB, releases Protheus) | Conteúdo, não plataforma. | Ficam nos modelos e nas instruções editoriais do site AdvPL Guia; o núcleo oferece só os campos genéricos. |

## 6. Lições aprendidas a não repetir

1. **Conteúdo como código.** No guia, cada página é um arquivo PHP com arrays; revisar, traduzir e pesquisar exige editar fontes. No Usina Docs, o conteúdo fica no banco, versionado, e o pacote de conteúdo é o formato de troca.
2. **Armazenamento misto.** Visualizações e avaliações estão em MySQL, a fila editorial em JSON com `flock`. O núcleo deve usar uma única camada de banco e migrações para tudo que for estado.
3. **Painéis paralelos.** Cronograma, prioridade, traduções, solicitações e pautas tinham painéis separados até a consolidação de 28/10/2026. Os recursos da Onda 3 devem nascer como uma única fila.
4. **Regras que divergem do renderizador.** O guia mantém as regras em Markdown e as aplica à mão. No Usina Docs, as regras obrigatórias devem estar no modelo editorial (campos, validação, bloqueio de publicação).
5. **Arquivos auxiliares no repositório.** O guia tem cópias `.bak` e arquivos de configuração versionados na raiz. O núcleo já separa configuração e dados de instância; a verificação automática de segredos da Fase 0 deve ser priorizada.
6. **Falhas que parecem dados.** O guia aprendeu a nunca mostrar zero quando o banco falha. Todo contador e painel do núcleo deve seguir a mesma regra.
7. **Evidência honesta.** Separar “lido”, “compilado” e “executado” é um diferencial do guia e vale para qualquer área (procedimentos, ciências, documentos controlados). Por isso P3 está na Onda 1.

## 7. Relação com o roadmap

| Roadmap | Propostas |
| --- | --- |
| Próximo ciclo, item 3 (campos e modelos editoriais) | P1, P2, P3, P4, P5 |
| Próximo ciclo, item 4 (inventário do AdvPL Guia) | P7, P18 |
| Próximo ciclo, item 6 (backup e restauração) | P17 |
| Fase 1 (modelos representativos) | P5, P19 |
| Fase 3 (mídia e referências) | P4 |
| Fase 4 (documentos controlados) | P3, P13, P19, P20 |
| Fase 5 (treinamentos) | P22 |
| Fase 6 (piloto AdvPL Guia) | P6, P7, P8, P9, P10, P11, P12 |
| Extensão (fora do núcleo): participação e demanda | P14, P15, P16 |

## 8. Decisões

### Registradas em 28/11/2026

1. **Ordem das ondas:** a Onda 1 (P1–P7) é executada inteira antes da primeira Alpha, começando por P1. Cada proposta tem sua issue no GitHub.
2. **Pesquisa (P8):** usar SQLite FTS5 no núcleo, sem serviço externo.
3. **Participação (P14–P16):** pautas, apoio externo e prioridade por demanda ficam como **extensão**, fora do núcleo, para mantê-lo enxuto. O núcleo pode oferecer apenas os pontos de extensão necessários.
4. **Importador (P7):** ferramenta temporária fora do núcleo, em `tools/advpl-guide-importer/`, que gera pacotes 0.1 e o inventário de URLs. O núcleo continua conhecendo apenas pacotes.

### Ainda em aberto

5. **Situação pública (P1):** três estados fixos (`published`, `review`, `soon`) ou conjunto configurável por site. A primeira implementação adota os três estados fixos, que podem ser ampliados depois sem quebrar dados.
6. **Treinamentos (P22):** manter na Fase 5 ou antecipar o curso livre do piloto para a Alpha.

Cada proposta aprovada vira uma issue com escopo, testes e critério de aceite, e o roadmap é atualizado na mesma alteração.
