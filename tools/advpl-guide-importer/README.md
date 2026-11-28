# Importador do AdvPL Guia / AdvPL Guide importer

Ferramenta de migração **fora do núcleo** (decisão de 28/11/2026, proposta P7 do [plano de recursos](../../docs/pt-BR/plano-recursos-advpl-guia.md)). Ela lê os bundles PHP do site `advpl.usinabr.com.br` e gera pacotes de conteúdo no formato 0.1 ([CONTENT-PACKAGE.md](../../docs/CONTENT-PACKAGE.md)). O núcleo continua conhecendo apenas pacotes: nenhuma regra específica do AdvPL Guia entra no CMS.

A migration tool kept **outside the core** (decided on 2026-11-28, proposal P7). It reads the PHP bundles of `advpl.usinabr.com.br` and writes content packages in format 0.1. The core only ever sees packages.

## Uso / Usage

```bash
# 1. Gerar pacotes e inventário / Generate packages and inventory
php tools/advpl-guide-importer/bin/advpl-guide-import.php \
    --source=/caminho/advpl-usinabr-site --out=/tmp/advpl-import \
    [--only=alltrim,fwbreadcrumb,pe-f040fab] [--batch=200] [--new-origin=https://docs.exemplo]

# 2. Ensaiar a importação em um núcleo temporário (requer composer install em core/)
#    Rehearse the import on a temporary core (requires composer install in core/)
php tools/advpl-guide-importer/bin/advpl-guide-verify.php --out=/tmp/advpl-import
```

O ensaio importa todos os pacotes pelo mesmo serviço usado no painel e acessa cada endereço novo e cada link interno de "páginas relacionadas". Código de saída 1 indica pacote recusado ou endereço quebrado.

Depois do ensaio, importe os pacotes `advpl-guide-NNN.zip` em homologação pelo painel (**Pacotes**), um de cada vez, conferindo a prévia. Uma nova execução com o mesmo conteúdo gera os mesmos arquivos; com conteúdo alterado, cria uma nova revisão das páginas já importadas (estratégia "importar revisão").

## Arquivos gerados / Output

| Arquivo | Conteúdo |
| --- | --- |
| `advpl-guide-NNN.zip` | Pacotes 0.1, até `--batch` páginas cada. |
| `url-inventory.csv` | Uma linha por edição: idioma, URL antiga, caminho novo, página, tipo e situação. |
| `redirects.htaccess` | Regras 301 da URL antiga para a nova, para o host antigo depois da publicação. |
| `report.json` | Resumo, páginas ignoradas, mídia a migrar, campos descartados com o motivo, links que continuam no guia e artefatos obrigatórios ausentes. |

## Conversão / Mapping

| AdvPL Guia | Usina Docs |
| --- | --- |
| `function`, `command` (ou kind Função/Comando) | tipo `function` |
| `class` | tipo `class` |
| `entry-point` | tipo `entry_point` |
| `foundation`, `guide`, `solution-guide` | tipo `reference` |
| `article` | tipo `article` |
| `collection` | ignorado até a P10 (coleções) |
| `signature` + `returns` | bloco `signature` |
| `description` | bloco `text` |
| `parameters` (com `requirement`, `default`, `note` na descrição) | bloco `parameters` |
| `methods` | blocos `method` (exemplo do método vira bloco `code`) |
| `examples` / `example` | blocos `code` com resultado esperado |
| `notes`, `practices` (uma vez se idênticos), `pitfalls` | blocos `list` |
| `related` | bloco `related`; links internos quando o destino é importado, senão para o guia |
| `references`, `source` | blocos `reference` |
| `status` | `public_status` |
| `created_iso`, `reviewed_iso` | criação e `editorial_reviewed_at` (UTC) |
| `translations.en` / `translations.es` | edições `en` e `es` |

Campos como `tags`, `seo_title`, `seo_description`, `reviewer` e as datas em texto são descartados e aparecem no relatório com o motivo. Imagens de exemplos são listadas em `report.json` para envio manual à biblioteca de mídia; prévias do emulador continuam na extensão do AdvPL Guia.

## Testes / Tests

Os testes ficam em `tests/` e rodam com a suíte do núcleo (`cd core && vendor/bin/phpunit`, suíte `Tools`), usando uma fixture com os nomes de campos reais do guia.
