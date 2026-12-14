# Usina Docs Core

Esta é a base de código ativa do Usina Docs, definida na [ADR-001](../docs/ADR-001-LIGHTWEIGHT-PHP-CORE.md). O protótipo Laravel anterior foi removido da árvore principal e permanece apenas na tag `v0.1.0-laravel-prototype`.

## Executar localmente

```bash
composer install
cp .env.example .env
php bin/migrate.php
php -S 127.0.0.1:8080 -t public
```

No Windows PowerShell, substitua a cópia do ambiente por:

```powershell
Copy-Item .env.example .env
```

Abra `http://127.0.0.1:8080/pt/p/bem-vindo`.

## Versão no rodapé público

O rodapé lê a versão de `core/VERSION`. Em uma implantação baseada no Git, execute `git rev-parse HEAD > core/BUILD_REVISION` na raiz do checkout usado para a entrega. Distribua esse arquivo junto ao Core e atualize-o quando implantar uma nova revisão.

## Página inicial de notícias

Instalações que publicam um jornal, como a Usina News, podem trocar a página inicial de documentação por uma capa com as últimas matérias e as editorias. Defina no `.env`:

```dotenv
USINADOCS_NEWS_HOME=1
USINADOCS_SITE_NAME="Usina News"        # opcional; padrão "Usina News"
USINADOCS_TIMEZONE=America/Sao_Paulo    # opcional; fuso usado nas datas
```

A capa responde em `/` e em `/pt/p/inicio`. Os textos fixos ficam em `config/news-reader-copy.php`, e as editorias são cadastradas em `/admin/sections`.

## Alterar acesso administrativo

Defina `USINADOCS_ADMIN_EMAIL` e `USINADOCS_ADMIN_PASSWORD` no arquivo `.env`. Se o administrador já tiver sido criado, sincronize as novas credenciais sem apagar seu banco:

```bash
composer reset-admin
```

## Testes

```bash
composer test
```

A mesma suíte roda no GitHub Actions em toda pull request.

## Estado atual

O núcleo reproduz o fluxo editorial validado no protótipo — páginas, blocos, rascunhos, publicação, revisões imutáveis e rotas localizadas — e acrescenta modelos e artefatos versionados, traduções, mídia, pacotes de conteúdo, autores, comentários moderados e login por provedores. O guia completo de instalação está em [docs/INSTALL.md](../docs/INSTALL.md).

## Login por Google e Microsoft

Para usar autenticação externa, defina `USINADOCS_AUTH_MODE=oauth` e
`USINADOCS_OAUTH_CONFIG` com o caminho de um arquivo JSON privado, legível
pelo processo do PHP. O arquivo fica fora da pasta pública e do repositório.

```json
{
  "origin": "https://docs.example.com",
  "google": {"client_id": "", "client_secret": ""},
  "microsoft": {"client_id": "", "client_secret": "", "tenant": "common"}
}
```

Registre `/auth/google/callback` e `/auth/microsoft/callback`, com a origem
HTTPS completa, como URLs de retorno dos respectivos aplicativos web. Na
Microsoft, habilite a permissão delegada `User.Read` e escolha as contas
compatíveis com o tenant configurado. Execute `php bin/migrate.php` e,
para o primeiro administrador, `php bin/invite-administrator.php EMAIL`.
O convite é aceito no login com o endereço verificado pelo Google.

O primeiro login cria a conta no grupo Leitor. Administradores podem
atribuir os grupos Editor e Administrador no painel de usuários. A aplicação
identifica a conta pelo provedor e pelo identificador fornecido por ele.
No modo OAuth, a aplicação usa apenas o login pelos provedores e dispensa
`USINADOCS_ADMIN_EMAIL` e `USINADOCS_ADMIN_PASSWORD`.

## Publicação e compartilhamento em redes sociais

Os links de compartilhamento são independentes da divulgação automática. Configurada a
integração, a **primeira publicação** de uma edição elegível enfileira o artigo no mesmo
commit que o torna público. O editor pode marcar **Não divulgar este artigo nas redes sociais**
antes de publicar. Revisões, traduções de um artigo já enviado para a mesma rede e artigos
anteriores não são publicados de novo. O painel escolhe o idioma e permite pausar cada canal.

### Configuração privada do News

Defina `USINADOCS_PUBLIC_ORIGIN=https://news.usinabr.com.br` na configuração da instância.
Tanto o FPM quanto o cron leem `/etc/usina/news-social.env`, ou o caminho absoluto
fora do repositório e da raiz pública informado por `USINADOCS_SOCIAL_ENV_FILE`.
Use permissões restritas ao operador e ao grupo dedicado do serviço (por exemplo,
`0640` em um diretório não público restrito). Nunca cole valores reais no exemplo,
em um chamado, no GitHub, no shell compartilhado ou no chat.

```dotenv
FB_APP_ID=
FB_APP_SECRET=
FB_PAGE_ID=
FB_PAGE_ACCESS_TOKEN=
FB_API_VERSION=v27.0
LI_CLIENT_ID=
LI_CLIENT_SECRET=
LI_ORGANIZATION_ID=
LI_REDIRECT_URI=https://news.usinabr.com.br/linkedin/callback
LI_API_VERSION=202611
LI_ENABLED=false
SOCIAL_TOKEN_KEY=
```

As versões são configuráveis; escolha releases suportadas pelo aplicativo usando o
[calendário da Graph API](https://developers.facebook.com/docs/graph-api/changelog/versions/)
e o [calendário do LinkedIn](https://learn.microsoft.com/en-us/linkedin/marketing/versioning).
`FB_APP_ID` e `FB_APP_SECRET` não são enviados na publicação de posts; quando configurados, são usados
só para consultar o vencimento do token na Meta. Para publicar, é preciso o token de Página. Gere a chave de 32 bytes em Base64 com `openssl rand -base64 32` e guarde-a
separada do backup do banco. Se trocar ou perder a chave, reconecte o LinkedIn.
Somente os tokens OAuth do LinkedIn ficam no SQLite, cifrados com AES-256-GCM.
O token de Página provisionado manualmente fica no arquivo privado, fora do banco e do Git.

### Facebook: token da Página

1. No [Graph API Explorer](https://developers.facebook.com/tools/explorer/), selecione o app
   correto e autorize um token de **usuário** com `pages_manage_posts`, `pages_read_engagement`
   e `pages_show_list` para a Página Usina.BR. Em modo de desenvolvimento, a conta usada
   precisa das funções exigidas no app e na Página. Ver a postagem como administrador
   em modo de desenvolvimento não comprova alcance público.
2. No [Access Token Debugger](https://developers.facebook.com/tools/debug/accesstoken/),
   confira as permissões e, se a opção estiver disponível, estenda o token de usuário.
   Para a troca manual, use o [fluxo oficial de tokens de longa duração](https://developers.facebook.com/docs/facebook-login/guides/access-tokens/get-long-lived/).
3. Faça `GET /me/accounts?fields=id,name,access_token` com esse token de usuário. Na
   **mesma entrada da Página Usina.BR**, copie `id` para `FB_PAGE_ID` e
   `access_token` para `FB_PAGE_ACCESS_TOKEN`. Não use ID do aplicativo ou token pessoal.
   Antes de cada envio, o publicador exige que `/me` autentique exatamente como a Página.
4. No painel **Redes sociais**, confirme esse mesmo ID e o idioma; confira a fila antes de ativar.

### LinkedIn: após a aprovação

1. Mantenha `LI_ENABLED=false` enquanto a Community Management API estiver em aprovação.
   O painel mostra **Pendente de aprovação**; a fila não chama a API nessa fase.
   O Development Tier destina-se a ensaios. Confirme o acesso Standard para automação
   em produção conforme a [documentação do LinkedIn](https://learn.microsoft.com/en-us/linkedin/marketing/increasing-access).
2. Depois de aprovado, confirme no app a URL exata `LI_REDIRECT_URI` de cima,
   configure ID/segredo do app, ID da organização, chave e versão da API. No Apache,
   registre o caminho da rota OAuth sem a query string (ou exclua apenas essa rota do log
   de acesso), para não reter o código de autorização. Não use logs de depuração detalhados.
3. Ative `LI_ENABLED=true`. Em **Redes sociais**, confira o ID da organização e clique em
   **Conectar LinkedIn**. Autorize em uma conta administradora da Página com os escopos
   `w_organization_social` e `r_organization_social`.
4. Se o LinkedIn conceder refresh token, o worker tenta renovar antes do vencimento. Caso
   contrário, o painel avisa quando faltarem até sete dias e é preciso reconectar manualmente.

### Fila, operação e diagnóstico

Execute a CLI a cada minuto: `php /caminho/core/bin/publish-social.php`, com cURL, OpenSSL
e PDO SQLite. No News, preserve a configuração PHP que o cron já usa. Um argumento antigo
apontando para `news-social.json` é ignorado: não há mais fallback para tokens antigos.
A operação usa o cron, mesmo sem acessar o painel. Um destino precisa coincidir entre a
configuração privada e o painel. Nenhum dos publicadores aceita perfil pessoal.

Antes de ativar um canal ou instalar credenciais válidas, pause-o e confira a fila.
Na migração, a fila histórica fica retida em revisão. Ela não pode ser liberada pelo
botão comum de reenfileirar, nem selecionada pelo agendador. O botão continua disponível
para recusas explícitas de entregas novas. O painel mostra resultado,
tentativas e os links de posts confirmados. Falhas de rede
sem certeza de entrega ficam **a confirmar**, sem reenvio automático. Verifique na rede
antes de intervir. Recusas explícitas podem ser reenfileiradas após correção; cada nova
série tem no máximo três tentativas automáticas com espaçamento crescente quando seguro.
O histórico original é mantido. Não preencha tokens de testes no ambiente público.

## Sitemap

Com `USINADOCS_PUBLIC_ORIGIN` configurada, o núcleo disponibiliza `/sitemap.xml` e anuncia o endereço em `/robots.txt`. Encaminhe requisições GET e HEAD desses dois caminhos ao front controller no servidor web.

Em **Painel editorial → Sitemap**, o modo **Automática** consulta as versões públicas e inclui novas publicações na próxima leitura do XML. **Manual** mantém a cópia criada ao salvar. Salve novamente para atualizar essa cópia.


### Fórmulas LaTeX / LaTeX formulas

Em um bloco **Código**, informe a linguagem **latex** (ou **tex** ou **math**) e escreva a expressão sem delimitadores externos. O texto original permanece disponível para cópia e como alternativa quando a fórmula não puder ser renderizada. Blocos de outras linguagens não são interpretados como fórmulas.

In a **Code** block, set the language to **latex** (or **tex** or **math**) and enter the expression without outer delimiters. The original source remains available for copying and as a fallback. Code in other languages is not interpreted as math.

The local MathML renderer uses [KaTeX 0.19.1](https://github.com/KaTeX/KaTeX/releases/tag/v0.19.1), under the MIT license. To update it, copy dist/katex.min.js and LICENSE from the pinned npm package and bump the versioned route in both PHP and Twig. Bump the route suffix for adapter-only changes.
