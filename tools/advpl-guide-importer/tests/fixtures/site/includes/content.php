<?php
// Fixture shaped like the AdvPL Guide catalog: real field names, trimmed texts.
// Fixture no formato do catálogo do AdvPL Guia: nomes de campos reais, textos reduzidos.
$entries = [
    // Older entry without a model: the visible kind decides the type, and code keeps literal "\n" sequences.
    // Entrada antiga sem modelo: o kind visível decide o tipo, e o código guarda sequências "\n" literais.
    ['slug' => 'dbseek', 'kind' => 'Função', 'title' => 'DbSeek', 'signature' => 'DbSeek( <xChave>, [lSoftSeek] )', 'summary' => 'Pesquisa uma chave.', 'description' => 'Posiciona o registro.',
     'examples' => [['title' => 'Busca', 'code' => 'DbSetOrder(1)\nDbSeek(xFilial("SA1"))', 'result' => 'Registro posicionado.']],
     'references' => [['text' => 'TOTVS. DbSeek.', 'url' => 'https://tdn.totvs.com/display/tec/DBSeek']], 'related' => [], 'translations' => []],
    ['slug' => 'duplicado', 'kind' => 'Função', 'title' => 'Versão antiga', 'summary' => 'Antiga', 'description' => 'Antiga', 'signature' => 'Antiga()', 'references' => [['text' => 'Fonte']]],
    [
        'model' => 'function', 'slug' => 'alltrim', 'title' => 'AllTrim', 'status' => 'review', 'tags' => ['AllTrim'], 'reviewer' => 'Usina.BR',
        '_require_editorial_dates' => true, 'mystery' => 'campo sem uso conhecido',
        'created_iso' => '2026-08-24T23:20:00-03:00', 'created_at' => '24/08/2026 às 23:20',
        'reviewed_iso' => '2026-10-28T10:48:16-03:00', 'reviewed_at' => '28/10/2026 às 10:48',
        'kind' => 'Função', 'summary' => 'Remove espaços nas extremidades.', 'description' => 'AllTrim remove os espaços à esquerda e à direita.',
        'signature' => 'AllTrim(xValue) -> cTrimmed', 'returns' => 'Caractere.', 'original_language' => 'Português',
        'seo_title' => 'AllTrim — AdvPL', 'seo_description' => 'Remove espaços.',
        'parameters' => [['name' => 'xValue', 'type' => 'Variável', 'required' => true, 'description' => 'Texto.', 'default' => '""']],
        'methods' => [],
        'examples' => [['title' => 'Exemplo comentado', 'code' => "Local cSaida := AllTrim(cEntrada)\nConOut(cSaida)", 'result' => 'Exibe [AB  CD].', 'image' => ['src' => '/assets/examples/alltrim.png', 'alt' => 'Console']]],
        'notes' => ['Não recorte chaves de largura fixa.'], 'practices' => ['Não recorte chaves de largura fixa.'],
        'references' => [['text' => 'TOTVS. AllTrim. Consulta em 2026-10-28.', 'url' => 'https://tdn.totvs.com/display/tec/AllTrim']],
        'related' => [['slug' => 'valtype', 'title' => 'ValType', 'kind' => 'Função'], ['slug' => 'fwbreadcrumb', 'title' => 'FWBreadCrumb', 'kind' => 'Classe']],
        'translations' => [
            'en' => ['title' => 'AllTrim', 'kind' => 'Function', 'summary' => 'Removes edge spaces.', 'description' => 'AllTrim removes leading and trailing spaces.',
                'returns' => 'Character.', 'parameters' => [['name' => 'xValue', 'type' => 'Variant', 'required' => true, 'description' => 'Text.']],
                'examples' => [['title' => 'Commented example', 'code' => "Local cOutput := AllTrim(cInput)", 'result' => 'Displays [AB  CD].']],
                'notes' => ['Do not trim fixed-width keys.'], 'practices' => ['Validate the type first.'],
                'references' => [['text' => 'TOTVS. AllTrim. Accessed on 2026-10-28.', 'url' => 'https://tdn.totvs.com/display/tec/AllTrim']],
                'related' => [['slug' => 'valtype', 'title' => 'ValType', 'kind' => 'Function'], ['slug' => 'fwbreadcrumb', 'title' => 'FWBreadCrumb', 'kind' => 'Class']]],
            'es' => ['title' => 'AllTrim', 'summary' => 'Elimina espacios de extremos.', 'description' => 'AllTrim elimina espacios.',
                'references' => [['text' => 'TOTVS. AllTrim.', 'url' => 'https://tdn.totvs.com/display/tec/AllTrim']],
                'related' => [['slug' => 'fwbreadcrumb', 'title' => 'FWBreadCrumb', 'kind' => 'Clase']]],
        ],
    ],
    [
        'model' => 'class', 'slug' => 'fwbreadcrumb', 'title' => 'FWBreadCrumb', 'status' => 'published', 'kind' => 'Classe',
        'created_iso' => '2026-10-26T21:34:34-03:00', 'summary' => 'Trilha de navegação.', 'description' => 'Constrói uma trilha de rotinas.',
        'signature' => 'FWBreadCrumb():New(oOwner, [lForce])', 'returns' => '',
        'parameters' => [['name' => 'oOwner', 'type' => 'Objeto', 'required' => true, 'description' => 'Container.']],
        'methods' => [
            ['name' => 'New', 'signature' => 'FWBreadCrumb():New(oOwner)', 'description' => 'Recebe o container.', 'returns' => ''],
            ['name' => 'SetPath', 'signature' => 'o:SetPath(aPath)', 'description' => 'Array de pares.', 'returns' => '', 'example' => 'o:SetPath({{"A","Início"}})'],
        ],
        'examples' => [], 'notes' => [],
        'references' => [['text' => 'TOTVS. FWBreadCrumb.', 'url' => 'https://tdn.totvs.com/display/framework/FWBreadCrumb']],
        'related' => [['slug' => 'mapa-fina040', 'path' => 'fina040-pontos-entrada', 'title' => 'FINA040', 'kind' => 'Mapa de rotina']],
    ],
    ['model' => 'collection', 'slug' => 'indice-pontos-de-entrada', 'kind' => 'Índice', 'title' => 'Índice', 'summary' => '', 'description' => ''],
    ['slug' => 'duplicado', 'kind' => 'Função', 'title' => 'Versão atual', 'summary' => 'Atual', 'description' => 'Atual', 'signature' => 'Atual()', 'references' => [['text' => 'Fonte']]],
];
return $entries;
