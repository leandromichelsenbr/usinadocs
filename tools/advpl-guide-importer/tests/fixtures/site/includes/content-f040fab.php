<?php
// Entry-point supplement served at /topic/pe-f040fab/ by the guide's router.
// Suplemento de ponto de entrada servido em /topic/pe-f040fab/ pelo roteador do guia.
return [[
    'model' => 'entry-point', 'slug' => 'pe-f040fab', 'kind' => 'Ponto de entrada', 'title' => 'F040FAB', 'status' => 'review',
    'signature' => 'ExecBlock("F040FAB", .F., .F., nSavRec)', 'summary' => 'Complementa a gravação do título.',
    'description' => 'O índice oficial relaciona F040FAB ao contas a receber.',
    'parameters' => [['name' => 'PARAMIXB', 'type' => 'Contextual', 'required' => false, 'description' => 'Quarto argumento de ExecBlock.', 'requirement' => 'Contexto de execução']],
    'returns' => 'Contrato não confirmado.',
    'pitfalls' => ['Não presumir que PARAMIXB seja array.'],
    'references' => [['text' => 'TOTVS. Pontos de Entrada.', 'url' => 'https://tdn.totvs.com/display/PROT/Pontos+de+Entrada']],
    'created_iso' => '2026-10-20T09:02:11-03:00', 'reviewed_iso' => '2026-10-20T09:42:28-03:00',
    'pe_doc_status' => 'partial',
]];
