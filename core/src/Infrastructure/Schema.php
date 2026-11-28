<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Infrastructure;

use PDO;

final class Schema
{
    public static function migrate(PDO $database, string $projectRoot): void
    {
        foreach (glob($projectRoot.'/database/migrations/*.sql') ?: [] as $migration) {
            $database->exec((string) file_get_contents($migration));
        }
        self::widenContentTypes($database);
    }

    /**
     * SQLite cannot change a CHECK constraint in place, and every migration file runs on each start.
     * Installations created before the "function" type (P5) still hold the old constraint, so the table is
     * rebuilt once, keeping every row, following SQLite's documented table-rebuild procedure.
     *
     * O SQLite não altera uma restrição CHECK no lugar, e todo arquivo de migração roda a cada início.
     * Instalações criadas antes do tipo "function" (P5) ainda têm a restrição antiga, então a tabela é
     * reconstruída uma vez, preservando todas as linhas, conforme o procedimento documentado pelo SQLite.
     */
    private static function widenContentTypes(PDO $database): void
    {
        $definition = (string) $database->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'page_metadata'")->fetchColumn();
        if ($definition === '' || str_contains($definition, "'function'")) {
            return;
        }
        // Foreign keys must be switched off outside the transaction; legacy renaming keeps triggers that mention the table untouched.
        // As chaves estrangeiras são desligadas fora da transação; a renomeação legada mantém intactos os gatilhos que citam a tabela.
        $database->exec('PRAGMA foreign_keys = OFF');
        $database->exec('PRAGMA legacy_alter_table = ON');
        $database->beginTransaction();
        try {
            $database->exec("CREATE TABLE page_metadata_widened (
                page_id TEXT PRIMARY KEY REFERENCES pages(id),
                content_type TEXT NOT NULL DEFAULT 'reference' CHECK (content_type IN ('reference', 'article', 'lesson', 'class', 'entry_point', 'function')),
                updated_at TEXT NOT NULL
            )");
            $database->exec('INSERT INTO page_metadata_widened (page_id, content_type, updated_at) SELECT page_id, content_type, updated_at FROM page_metadata');
            $database->exec('DROP TABLE page_metadata');
            $database->exec('ALTER TABLE page_metadata_widened RENAME TO page_metadata');
            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        } finally {
            $database->exec('PRAGMA legacy_alter_table = OFF');
            $database->exec('PRAGMA foreign_keys = ON');
        }
    }

    public static function seed(PDO $database): void
    {
        $now = gmdate('c');
        $database->exec("INSERT OR IGNORE INTO sites (id, slug, name) VALUES ('site-usinadocs', 'usinadocs', 'Usina Docs')");
        $database->exec("INSERT OR IGNORE INTO languages (code, name, native_name) VALUES ('pt', 'Portuguese', 'Português'), ('en', 'English', 'English'), ('es', 'Spanish', 'Español')");
        $database->exec("INSERT OR IGNORE INTO pages (id, site_id, created_at, updated_at) VALUES ('page-welcome', 'site-usinadocs', '$now', '$now')");
        $database->exec("INSERT OR IGNORE INTO page_revisions (id, page_id, language_code, number, status, title, summary, created_at, published_at) VALUES ('revision-welcome-pt', 'page-welcome', 'pt', 1, 'published', 'Bem-vindo ao Usina Docs', 'Uma base leve para documentação e aprendizado.', '$now', '$now')");
        $database->exec("INSERT OR IGNORE INTO page_localizations (page_id, language_code, slug, published_revision_id) VALUES ('page-welcome', 'pt', 'bem-vindo', 'revision-welcome-pt')");
        $database->exec("INSERT OR IGNORE INTO page_metadata (page_id, content_type, updated_at) VALUES ('page-welcome', 'article', '$now')");
        $models = [
            ['model-reference', 'reference', 'Referência técnica', 'Sintaxe, explicação, exemplos e fontes para consulta rápida.', [['heading','Título de seção',0],['text','Texto',1],['code','Código',0],['table','Tabela',0],['diagram','Diagrama',0],['image','Imagem',0],['reference','Referência',1],['citation','Citação',0],['notice','Aviso',0]]],
            ['model-article', 'article', 'Artigo', 'Leitura editorial com contexto, ilustrações, citações e referências.', [['heading','Título de seção',0],['text','Texto',1],['table','Tabela',0],['diagram','Diagrama',0],['image','Imagem',0],['citation','Citação',0],['list','Lista',0],['notice','Aviso',0],['related','Páginas relacionadas',0],['reference','Referência',1]]],
            ['model-lesson', 'lesson', 'Aula', 'Conteúdo progressivo com explicação, exemplos e momentos de reforço.', [['heading','Etapa da aula',1],['text','Explicação',1],['code','Exemplo de código',0],['table','Tabela',0],['diagram','Diagrama',0],['quiz','Quiz',0],['image','Ilustração',0],['citation','Citação',0],['notice','Dica ou cuidado',0],['reference','Referência',0]]],
            // Technical models (P5) follow the fields the AdvPL Guide shows for functions, commands, classes and entry points.
            // Os modelos técnicos (P5) seguem os campos que o AdvPL Guia mostra para funções, comandos, classes e pontos de entrada.
            ['model-function', 'function', 'Função ou comando', 'Sintaxe, retorno, parâmetros, exemplos, cuidados e fontes de uma função ou comando.', [['signature','Sintaxe e retorno',1],['text','Descrição',1],['parameters','Parâmetros',0],['code','Exemplo',0],['list','Observações e boas práticas',0],['notice','Aviso',0],['heading','Seção',0],['related','Páginas relacionadas',0],['reference','Referência',1]]],
            ['model-class', 'class', 'Classe', 'Construtor, métodos recolhíveis, exemplos e observações técnicas.', [['signature','Construtor',1],['text','Descrição',1],['parameters','Parâmetros do construtor',0],['method','Método',1],['code','Exemplo',0],['list','Observações e boas práticas',0],['notice','Observação',0],['heading','Seção',0],['related','Páginas relacionadas',0],['reference','Referência',1]]],
            ['model-entry-point', 'entry_point', 'Ponto de entrada', 'Chamada, contexto de execução, parâmetros, retorno e cuidados de implementação.', [['signature','Chamada e retorno',1],['text','Descrição',1],['parameters','Parâmetros e contexto',0],['code','Exemplo',0],['list','Boas práticas e armadilhas',0],['notice','Cuidado',0],['heading','Seção',0],['related','Páginas relacionadas',0],['reference','Referência',1]]],
        ];
        $model = $database->prepare('INSERT OR IGNORE INTO editorial_models (id, content_type, label, description) VALUES (:id, :content_type, :label, :description)');
        $artifact = $database->prepare('INSERT OR IGNORE INTO editorial_model_artifacts (id, model_id, artifact_type, label, is_required, position) VALUES (:id, :model, :type, :label, :required, :position)');
        // Artifacts and the first revision are seeded only with a new model. An installation that already has the model
        // keeps its published history; editors adopt the new technical artifacts through the model editor.
        // Artefatos e a primeira revisão só são semeados com um modelo novo. Uma instalação que já tem o modelo
        // preserva o histórico publicado; os editores adotam os novos artefatos técnicos pelo editor de modelos.
        $created = [];
        foreach ($models as [$id, $type, $label, $description, $artifacts]) { $model->execute(['id'=>$id,'content_type'=>$type,'label'=>$label,'description'=>$description]); if ($model->rowCount() === 0) continue; $created[$id] = true; foreach ($artifacts as $position=>[$artifactType,$artifactLabel,$required]) $artifact->execute(['id'=>$id.'-'.$artifactType,'model'=>$id,'type'=>$artifactType,'label'=>$artifactLabel,'required'=>$required,'position'=>$position+1]); }
        $modelRevision = $database->prepare("INSERT OR IGNORE INTO editorial_model_revisions (id, model_id, number, status, label, description, created_at, published_at) VALUES (:id, :model, 1, 'published', :label, :description, :created, :published)");
        $revisionArtifact = $database->prepare('INSERT OR IGNORE INTO editorial_model_revision_artifacts (id, model_revision_id, artifact_type, label, is_required, position) VALUES (:id, :revision, :type, :label, :required, :position)');
        foreach ($models as [$id, $type, $label, $description, $artifacts]) {
            if (!isset($created[$id])) continue;
            $revisionId = 'model-revision-'.$type.'-1';
            $modelRevision->execute(['id'=>$revisionId,'model'=>$id,'label'=>$label,'description'=>$description,'created'=>$now,'published'=>$now]);
            foreach ($artifacts as $position=>[$artifactType,$artifactLabel,$required]) $revisionArtifact->execute(['id'=>$revisionId.'-'.$artifactType,'revision'=>$revisionId,'type'=>$artifactType,'label'=>$artifactLabel,'required'=>$required,'position'=>$position+1]);
        }

        $text = json_encode(['title' => 'Conhecimento reutilizável', 'body' => 'Uma mesma explicação pode atender à consulta, à revisão e a uma aula, sem duplicação editorial.'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $code = json_encode(['language' => 'text', 'code' => 'Página → Revisão → Blocos → Traduções', 'caption' => 'Modelo editorial'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $statement = $database->prepare('INSERT OR IGNORE INTO blocks (id, page_revision_id, type, position, data) VALUES (:id, :revision, :type, :position, :data)');
        foreach ([['block-welcome-text', 'text', 1, $text], ['block-welcome-code', 'code', 2, $code]] as [$id, $type, $position, $data]) {
            $statement->execute(['id' => $id, 'revision' => 'revision-welcome-pt', 'type' => $type, 'position' => $position, 'data' => $data]);
        }

        // OAuth installations bootstrap administrators through a verified invitation.
        if (($_ENV['USINADOCS_AUTH_MODE'] ?? '') === 'oauth') return;

        $email = $_ENV['USINADOCS_ADMIN_EMAIL'] ?? 'admin@example.test';
        $password = $_ENV['USINADOCS_ADMIN_PASSWORD'] ?? 'change-this-password';
        $user = $database->prepare('INSERT OR IGNORE INTO users (id, email, name, password_hash, role, created_at) VALUES (:id, :email, :name, :password_hash, :role, :created_at)');
        $user->execute(['id' => 'user-admin', 'email' => $email, 'name' => 'Administrator', 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'administrator', 'created_at' => $now]);
    }
}
