<?php
// Like the guide, a fixes file edits the catalog in place after it is loaded.
// Como no guia, um arquivo de correções altera o catálogo no próprio lugar depois de carregado.
foreach ($entries as &$entry) {
    if (($entry['slug'] ?? '') === 'dbseek') {
        $entry['summary'] = 'Pesquisa uma chave no índice ativo.';
    }
}
unset($entry);
