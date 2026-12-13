<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Content;

use PDO;
use UsinaDocs\Core\Media\MediaLibrary;

final class ContentPackageService
{
    private const FORMAT='usinadocs-content-package';
    private const VERSION='0.1';
    private const LANGUAGES=['pt'=>'pt-BR','en'=>'en','es'=>'es'];

    private const TYPES = EditorialService::CONTENT_TYPES;

    public function __construct(private readonly PDO $db, private readonly ?MediaLibrary $media = null) {}

    public function exportPublishedPage(string $pageId):?array
    {
        $pageStatement=$this->db->prepare('SELECT p.id,p.site_id,p.created_at,p.updated_at,s.name AS site_name,s.slug AS site_slug, m.content_type, c.media_id AS cover_media_id FROM pages p JOIN sites s ON s.id=p.site_id LEFT JOIN page_metadata m ON m.page_id=p.id LEFT JOIN page_covers c ON c.page_id=p.id WHERE p.id=:id');
        $pageStatement->execute(['id'=>$pageId]);$page=$pageStatement->fetch(PDO::FETCH_ASSOC);if($page===false)return null;
        $localizations=$this->db->prepare("SELECT pl.language_code,pl.slug,r.id AS revision_id,r.number,r.title,r.summary,r.created_at,r.published_at FROM page_localizations pl JOIN page_revisions r ON r.id=pl.published_revision_id AND r.status='published' WHERE pl.page_id=:page ORDER BY pl.language_code");
        $localizations->execute(['page'=>$pageId]);$published=$localizations->fetchAll(PDO::FETCH_ASSOC);if($published===[])return null;
        $folder=$this->safeFolder($pageId);$files=[];$pageLocalizations=[];$imageIds=[];
        foreach($published as $revision){$language=self::LANGUAGES[$revision['language_code']]??$revision['language_code'];$pageLocalizations[]=['language'=>$language,'slug'=>$revision['slug'],'published_revision_id'=>$revision['revision_id']];$blocks=$this->db->prepare('SELECT id,type,position,data FROM blocks WHERE page_revision_id=:revision ORDER BY position');$blocks->execute(['revision'=>$revision['revision_id']]);$blockRows=array_map(static fn(array $block):array=>['id'=>$block['id'],'type'=>$block['type'],'position'=>(int)$block['position'],'data'=>json_decode($block['data'],true,512,JSON_THROW_ON_ERROR)],$blocks->fetchAll(PDO::FETCH_ASSOC));$imageIds=array_merge($imageIds,PackageImages::ids($page,$blockRows));$revisionDocument=['id'=>$revision['revision_id'],'page_id'=>$pageId,'language'=>$language,'number'=>(int)$revision['number'],'status'=>'published','title'=>$revision['title'],'summary'=>$revision['summary'],'created_at'=>$revision['created_at'],'published_at'=>$revision['published_at'],'blocks'=>$blockRows,'references'=>[]];$path=sprintf('pages/%s/revisions/%04d.%s.json',$folder,(int)$revision['number'],$language);$files[$path]=$this->json($revisionDocument);}
        // EN: Export explicit classification; an unclassified legacy article stays unclassified.
        // PT: Exporta a classificação explícita; artigo antigo sem classificação permanece assim.
        $meta = (new ArticleEditorial($this->db))->get($pageId);
        $editorial = $meta['classified'] ? ['kind'=>$meta['kind'], 'related_guide_id'=>$meta['related_guide_id']] : null;
        $pagePath='pages/'.$folder.'/page.json';$files[$pagePath]=$this->json(['id'=>$pageId,'site_id'=>$page['site_id'],'created_at'=>$page['created_at'],'updated_at'=>$page['updated_at'],'localizations'=>$pageLocalizations,'content_type'=>$page['content_type']??'reference','cover_media_id'=>$page['cover_media_id'],'public_status'=>(new PagePublicStatus($this->db))->of($pageId),'editorial_reviewed_at'=>(new PageEditorialReview($this->db))->of($pageId),'evidence'=>$this->portableEvidence($pageId)] + ($editorial === null ? [] : ['article_editorial'=>$editorial]) + $this->portableSection($pageId, $page['content_type'] ?? null));
        // Put the binaries in the same integrity inventory as the revision documents.
        // Coloca os arquivos de imagem no mesmo inventário de integridade dos documentos de revisão.
        $assets = [];
        if ($this->media !== null) {
            foreach (array_unique($imageIds) as $id) $assets[] = PackageImages::addToExport($this->media, $id, $files);
            $files['media/media.json'] = $this->json($assets);
        }
        ksort($files);
        $inventory=[];foreach($files as $path=>$content)$inventory[]=['path'=>$path,'sha256'=>hash('sha256',$content)];
        $manifest=['format'=>self::FORMAT,'format_version'=>self::VERSION,'package_id'=>$this->uuid(),'created_at'=>gmdate('Y-m-d\TH:i:s\Z'),'created_by'=>['name'=>'Usina Docs'],'site'=>['id'=>$page['site_id'],'name'=>$page['site_name'],'slug'=>$page['site_slug']],'default_language'=>'pt-BR','languages'=>array_values(array_unique(array_column($pageLocalizations,'language'))),'contents'=>['pages'=>1,'controlled_documents'=>0,'courses'=>0,'revisions'=>count($published),'media'=>count($assets)],'files'=>$inventory];
        $files=['manifest.json'=>$this->json($manifest)]+$files;$checksumLines=[];foreach($files as $path=>$content)$checksumLines[]=hash('sha256',$content).'  '.$path;$files['checksums.sha256']=implode("\n",$checksumLines)."\n";
        return ['filename'=>$folder.'-usinadocs-0.1.zip','content'=>$this->zip($files),'manifest'=>$manifest];
    }

    public function preview(string $zip):array
    {
        $result=['valid'=>false,'errors'=>[],'warnings'=>[],'summary'=>['create'=>0,'update'=>0,'slug_conflicts'=>0,'route_changes'=>0,'revisions'=>0,'unknown_blocks'=>0,'media'=>0],'pages'=>[]];
        try{$files=$this->unzip($zip);}catch(\Throwable $exception){$result['errors'][]=$exception->getMessage();return$result;}
        if(!isset($files['manifest.json'],$files['checksums.sha256'])){$result['errors'][]='O pacote deve conter manifest.json e checksums.sha256.';return$result;}
        try{$manifest=json_decode($files['manifest.json'],true,512,JSON_THROW_ON_ERROR);}catch(\Throwable){$result['errors'][]='O manifesto não contém JSON válido.';return$result;}
        if(($manifest['format']??null)!==self::FORMAT)$result['errors'][]='Formato de pacote incompatível.';
        if(($manifest['format_version']??null)!==self::VERSION)$result['errors'][]='Versão de pacote não suportada.';
        $listed=[];foreach((array)($manifest['files']??[])as$item){$path=(string)($item['path']??'');if(!$this->safePath($path)){$result['errors'][]='Caminho inseguro no manifesto: '.$path;continue;}if(isset($listed[$path])){$result['errors'][]='Arquivo duplicado no manifesto: '.$path;continue;}$listed[$path]=true;if(!isset($files[$path])){$result['errors'][]='Arquivo ausente: '.$path;continue;}if(!hash_equals((string)($item['sha256']??''),hash('sha256',$files[$path])))$result['errors'][]='Checksum inválido: '.$path;}
        foreach($files as $path=>$content)if(!in_array($path,['manifest.json','checksums.sha256'],true)&&!isset($listed[$path]))$result['errors'][]='Arquivo não listado no manifesto: '.$path;
        $checksumMap=[];foreach(preg_split('/\R/',trim($files['checksums.sha256']))?:[] as $line)if(preg_match('/^([a-f0-9]{64})  (.+)$/',$line,$match))$checksumMap[$match[2]]=$match[1];foreach($files as $path=>$content)if($path!=='checksums.sha256'&&(!isset($checksumMap[$path])||!hash_equals($checksumMap[$path],hash('sha256',$content))))$result['errors'][]='Checksum geral inválido: '.$path;
        $assets = [];
        try {
            $assets = $this->imageInventory($files);
            $result['summary']['media'] = count($assets);
            if ($assets !== [] && $this->media === null) throw new \RuntimeException('A biblioteca de mídia não foi configurada.');
        } catch (\RuntimeException|\InvalidArgumentException|\JsonException $error) {
            $result['errors'][] = $error->getMessage();
        }
        foreach (array_keys($files) as $path) {
            if (!preg_match('#^pages/[^/]+/page\.json$#', $path)) continue;
            $this->previewPage($files, $path, $result);
            // Old packages had no inventory, so their existing links remain backward compatible.
            // Pacotes antigos não tinham inventário, então seus links existentes continuam compatíveis.
            if (isset($files['media/media.json'])) {
                try {
                    $page = json_decode($files[$path], true, 512, JSON_THROW_ON_ERROR);
                    foreach ($this->pageImageIds($files, $path, $page) as $id) {
                        if (!isset($assets[$id])) $result['errors'][] = 'Imagem ausente do inventário: '.$id;
                    }
                } catch (\JsonException|\TypeError $error) {
                    $result['errors'][] = 'Estrutura de imagem inválida: '.$path;
                }
            }
        }
        $result['valid']=$result['errors']===[];return$result;
    }

    public function import(string $zip,string $strategy='create_only'):array
    {
        if(!in_array($strategy,['create_only','keep_local','import_revision'],true))$strategy='create_only';$preview=$this->preview($zip);$blocking=$preview['summary']['slug_conflicts']>0||$preview['summary']['route_changes']>0||$preview['summary']['unknown_blocks']>0||($strategy==='create_only'&&$preview['summary']['update']>0);
        if(!$preview['valid']||$blocking)return['imported'=>false,'pages'=>0,'updated'=>0,'skipped'=>0,'revisions'=>0,'errors'=>array_merge($preview['errors'],$blocking?['A política escolhida não permite os conflitos detectados na prévia.']:[])];
        $files = $this->unzip($zip);
        $assets = $this->imageInventory($files);
        $written = [];
        $pages = $updated = $skipped = $revisions = 0;
        $this->db->beginTransaction();
        try {
            foreach (array_keys($files) as $path) {
                if (!preg_match('#^pages/[^/]+/page\.json$#', $path)) continue;
                $page = json_decode($files[$path], true, 512, JSON_THROW_ON_ERROR);
                $exists = $this->db->prepare('SELECT 1 FROM pages WHERE id=:id');
                $exists->execute(['id' => $page['id']]);
                $existing = (bool) $exists->fetchColumn();
                // EN: Keeping local revisions still permits recovery of files already registered on this instance.
                // PT: Manter as revisões locais ainda permite recuperar arquivos já cadastrados nesta instância.
                $keepLocal = $existing && $strategy === 'keep_local';
                foreach ($this->pageImageIds($files, $path, $page) as $id) {
                    if (!isset($assets[$id])) continue;
                    $asset = $assets[$id];
                    $restored = $this->media->restorePackageImage($asset, $files[$asset['path']], $keepLocal);
                    if ($restored !== null) $written[] = $restored;
                }
                if ($keepLocal) {
                    $skipped++;
                    continue;
                }
                if ($existing) {
                    $this->updatePage($files, $path, $page, $revisions);
                    $updated++;
                } else {
                    $this->importPage($files, $path, $page, $revisions);
                    $pages++;
                }
                $this->applyPageMetadata($page);
            }
            $this->db->commit();
            return ['imported'=>true,'pages'=>$pages,'updated'=>$updated,'skipped'=>$skipped,'revisions'=>$revisions,'media_written'=>count($written),'errors'=>[]];
        } catch (\Throwable $exception) {
            // Keep the write lock while compensating for files that SQLite cannot roll back.
            // Mantém a trava de escrita enquanto remove arquivos que o SQLite não pode reverter.
            foreach ($written as $path) unlink($path);
            $this->db->rollBack();
            return ['imported'=>false,'pages'=>0,'updated'=>0,'skipped'=>0,'revisions'=>0,'errors'=>['A transação foi cancelada: '.$exception->getMessage()]];
        }
    }

    private function imageInventory(array $files): array
    {
        $inventory = isset($files['media/media.json']) ? json_decode($files['media/media.json'], true, 512, JSON_THROW_ON_ERROR) : [];
        if (!is_array($inventory)) throw new \InvalidArgumentException('Inventário de mídia inválido.');
        $result = [];
        foreach ($inventory as $asset) {
            if (!is_array($asset)) throw new \InvalidArgumentException('Entrada de mídia inválida.');
            PackageImages::check($asset, $files);
            if (isset($result[$asset['id']])) throw new \InvalidArgumentException('Imagem duplicada no inventário.');
            $result[$asset['id']] = $asset;
        }

        return $result;
    }

    private function pageImageIds(array $files, string $path, array $page): array
    {
        $blocks = [];
        $prefix = dirname($path).'/revisions/';
        foreach ($files as $name => $content) {
            if (str_starts_with($name, $prefix) && str_ends_with($name, '.json')) {
                $revision = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
                $blocks = array_merge($blocks, $revision['blocks'] ?? []);
            }
        }

        return PackageImages::ids($page, $blocks);
    }

    private function portableEvidence(string $pageId): ?array
    {
        $evidence = (new PageEvidence($this->db))->of($pageId);
        if ($evidence === null) return null;
        unset($evidence['updated_at']);

        return $evidence;
    }

    /**
     * EN: Articles carry their editorial section by slug, so a restored or migrated article returns to the
     * same homepage section. Other content types omit the key because sections belong only to articles.
     * PT: Artigos levam a editoria pelo identificador, para que um artigo restaurado ou migrado volte à mesma
     * seção da capa. Outros tipos omitem a chave, porque editorias pertencem apenas a artigos.
     */
    private function portableSection(string $pageId, ?string $contentType): array
    {
        if ($contentType !== 'article') return [];

        return ['article_section' => (new ArticleSections($this->db))->sectionFor($pageId)];
    }

    private function applyPageMetadata(array $page): void
    {
        // A legacy package can update the text without resetting its destination's type or cover.
        // Um pacote antigo pode atualizar o texto sem redefinir o tipo ou a capa no destino.
        if (isset($page['content_type'])) {
            $query = $this->db->prepare('UPDATE page_metadata SET content_type=:type WHERE page_id=:page');
            $query->execute(['type'=>$page['content_type'], 'page'=>$page['id']]);
        }
        // EN: The section is assigned after the content type, because only articles can hold one. A missing key
        // (older packages) keeps the destination's section; null removes it.
        // PT: A editoria é atribuída depois do tipo de conteúdo, porque só artigos podem tê-la. A chave ausente
        // (pacotes antigos) preserva a editoria do destino; null a remove.
        if (array_key_exists('article_section', $page)) {
            (new ArticleSections($this->db))->assign((string) $page['id'], (string) ($page['article_section'] ?? ''));
        }
        // EN: Relations can be imported only after their explicitly classified guide exists at the destination.
        // PT: Relações só podem ser importadas depois que o guia explicitamente classificado existir no destino.
        if (isset($page['article_editorial'])) {
            $metadata = $page['article_editorial'];
            (new ArticleEditorial($this->db))->save((string) $page['id'], $metadata['kind'], $metadata['related_guide_id'] ?? null);
        }
        // Packages written before the public status existed omit the key and keep the destination's status.
        // Pacotes anteriores à situação pública omitem a chave e preservam a situação do destino.
        if (array_key_exists('public_status', $page)) {
            (new PagePublicStatus($this->db))->set((string) $page['id'], (string) $page['public_status']);
        }
        // The review date travels as recorded; null clears it. Older packages omit the key and keep the destination's date.
        // A data de revisão viaja como foi registrada; null a remove. Pacotes antigos omitem a chave e preservam a data do destino.
        // Evidence travels without its local update time; null clears it, a missing key keeps the destination's record.
        // A evidência viaja sem o horário local de atualização; null a remove, a chave ausente preserva o registro do destino.
        if (array_key_exists('evidence', $page)) {
            $evidence = new PageEvidence($this->db);
            is_array($page['evidence']) ? $evidence->save((string) $page['id'], $page['evidence']) : $evidence->clear((string) $page['id']);
        }
        if (array_key_exists('editorial_reviewed_at', $page)) {
            $reviews = new PageEditorialReview($this->db);
            $page['editorial_reviewed_at'] === null
                ? $reviews->clear((string) $page['id'])
                : $reviews->record((string) $page['id'], (string) $page['editorial_reviewed_at']);
        }
        if (array_key_exists('cover_media_id', $page)) {
            $query = $this->db->prepare('DELETE FROM page_covers WHERE page_id=:page');
            $query->execute(['page'=>$page['id']]);
            if ($page['cover_media_id'] !== null) {
                $query = $this->db->prepare('INSERT INTO page_covers (page_id, media_id) VALUES (:page,:media)');
                $query->execute(['page'=>$page['id'], 'media'=>$page['cover_media_id']]);
            }
        }
    }

    private function previewPage(array $files,string $path,array &$result):void
    {
        try{$page=json_decode($files[$path],true,512,JSON_THROW_ON_ERROR);}catch(\Throwable){$result['errors'][]='Página com JSON inválido: '.$path;return;}$id=(string)($page['id']??'');if($id===''){$result['errors'][]='Página sem identificador: '.$path;return;}$exists=$this->db->prepare('SELECT 1 FROM pages WHERE id=:id');$exists->execute(['id'=>$id]);$action=$exists->fetchColumn()?'update':'create';$result['summary'][$action]++;
        if (array_key_exists('content_type', $page) && !in_array($page['content_type'], self::TYPES, true)) {
            $result['errors'][] = 'Tipo de conteúdo inválido: '.$path;
        }
        // EN: Reject invalid or unresolved relationships during preview, before the import transaction.
        // PT: Rejeita relações inválidas ou sem destino na prévia, antes da transação de importação.
        if (array_key_exists('article_editorial', $page)) {
            $meta = $page['article_editorial'];
            if (!is_array($meta) || !in_array($meta['kind'] ?? null, ['news', 'guide'], true)
                || (($page['content_type'] ?? 'reference') !== 'article')
                || (isset($meta['related_guide_id']) && (!is_string($meta['related_guide_id']) || $meta['related_guide_id'] === $id || $meta['kind'] !== 'news'))) {
                $result['errors'][] = 'Classificação editorial inválida: '.$path;
            } elseif (isset($meta['related_guide_id'])) {
                $guide = $this->db->prepare("SELECT 1 FROM article_editorial WHERE page_id=? AND kind='guide'");
                $guide->execute([$meta['related_guide_id']]);
                if (!$guide->fetchColumn()) $result['errors'][] = 'Importe o guia relacionado antes da notícia: '.$path;
            }
        }
        // EN: Validate the section during preview so an unknown or blocked section never aborts the transaction later.
        // PT: Valida a editoria na prévia para que uma editoria inexistente ou bloqueada nunca derrube a transação depois.
        if (array_key_exists('article_section', $page) && $page['article_section'] !== null) {
            $section = $page['article_section'];
            $sections = new ArticleSections($this->db);
            if (!is_string($section) || ($page['content_type'] ?? 'reference') !== 'article') {
                $result['errors'][] = 'Editoria inválida: '.$path;
            } elseif (!$sections->canAssign($action === 'update' ? $id : null, $section)) {
                $result['errors'][] = 'Editoria inexistente ou bloqueada no destino ('.$section.'): '.$path;
            }
        }
        if (array_key_exists('public_status', $page) && !PagePublicStatus::isValid($page['public_status'])) {
            $result['errors'][] = 'Situação pública inválida: '.$path;
        }
        if (isset($page['evidence'])) {
            try {
                if (!is_array($page['evidence'])) throw new \InvalidArgumentException('formato inválido');
                PageEvidence::normalize($page['evidence']);
            } catch (\InvalidArgumentException $error) {
                $result['errors'][] = 'Evidência inválida em '.$path.': '.$error->getMessage();
            }
        }
        if (isset($page['editorial_reviewed_at']) && !PageEditorialReview::isTimestamp($page['editorial_reviewed_at'])) {
            $result['errors'][] = 'Data de revisão editorial inválida: '.$path;
        }
        if (isset($page['cover_media_id']) && (!is_string($page['cover_media_id']) || $page['cover_media_id'] === '')) {
            $result['errors'][] = 'Identificador de capa inválido: '.$path;
        }
        $slugs=[];foreach((array)($page['localizations']??[])as$localization){$language=$this->databaseLanguage((string)($localization['language']??''));$slug=(string)($localization['slug']??'');$conflict=$this->db->prepare('SELECT page_id FROM page_localizations WHERE language_code=:language AND slug=:slug AND page_id<>:page');$conflict->execute(['language'=>$language,'slug'=>$slug,'page'=>$id]);if($conflict->fetchColumn()){$result['summary']['slug_conflicts']++;$result['warnings'][]='Conflito de slug '.$language.': '.$slug;}$current=$this->db->prepare('SELECT slug FROM page_localizations WHERE page_id=:page AND language_code=:language');$current->execute(['page'=>$id,'language'=>$language]);$currentSlug=$current->fetchColumn();if($currentSlug!==false&&$currentSlug!==$slug){$result['summary']['route_changes']++;$result['warnings'][]='Mudança de endereço bloqueada '.$language.': '.$currentSlug.' → '.$slug;}$slugs[$language]=$slug;}
        // Recognize the same video block in portable packages and in the public renderer.
        // Reconhece o mesmo bloco de vídeo nos pacotes portáveis e na renderização pública.
        // Hashtags are revision data, so the ordinary block export/import round-trips them.
        // Hashtags são dados da revisão, por isso são preservadas na exportação e importação dos blocos.
        $prefix=dirname($path).'/revisions/';$revisions=0;foreach($files as $revisionPath=>$content)if(str_starts_with($revisionPath,$prefix)&&str_ends_with($revisionPath,'.json')){try{$revision=json_decode($content,true,512,JSON_THROW_ON_ERROR);}catch(\Throwable){$result['errors'][]='Revisão com JSON inválido: '.$revisionPath;continue;}$revisions++;foreach((array)($revision['blocks']??[])as$block)if(!in_array((string)($block['type']??''),['heading','text','code','table','diagram','quiz','image','youtube','media','reference','citation','notice','callout','procedure_step','checklist','assessment','reusable_artifact',ArticleTags::BLOCK,...TechnicalBlocks::TYPES],true)){$result['summary']['unknown_blocks']++;$result['warnings'][]='Tipo de bloco desconhecido: '.(string)($block['type']??'');}}
        $result['summary']['revisions']+=$revisions;$result['pages'][]=['id'=>$id,'action'=>$action,'localizations'=>$slugs,'revisions'=>$revisions];
    }

    private function importPage(array $files,string $path,array $page,int &$revisionCount):void
    {
        $id=(string)$page['id'];$site=(string)$this->db->query('SELECT id FROM sites ORDER BY id LIMIT 1')->fetchColumn();if($site==='')throw new \RuntimeException('A instalação não possui site de destino.');$created=(string)($page['created_at']??gmdate('c'));$updated=(string)($page['updated_at']??$created);$this->db->prepare('INSERT INTO pages (id,site_id,created_at,updated_at) VALUES (:id,:site,:created,:updated)')->execute(['id'=>$id,'site'=>$site,'created'=>$created,'updated'=>$updated]);$this->db->prepare("INSERT INTO page_metadata (page_id,content_type,updated_at) VALUES (:page,'reference',:updated)")->execute(['page'=>$id,'updated'=>$updated]);
        $localizations=[];foreach((array)$page['localizations']as$localization){$language=$this->databaseLanguage((string)$localization['language']);if(!in_array($language,['pt','en','es'],true))throw new \RuntimeException('Idioma não suportado: '.$language);$localizations[$language]=['slug'=>(string)$localization['slug'],'published_revision_id'=>(string)$localization['published_revision_id']];$this->db->prepare('INSERT INTO page_localizations (page_id,language_code,slug) VALUES (:page,:language,:slug)')->execute(['page'=>$id,'language'=>$language,'slug'=>$localization['slug']]);}
        $prefix=dirname($path).'/revisions/';foreach($files as $revisionPath=>$content)if(str_starts_with($revisionPath,$prefix)&&str_ends_with($revisionPath,'.json')){$revision=json_decode($content,true,512,JSON_THROW_ON_ERROR);if((string)($revision['page_id']??'')!==$id)throw new \RuntimeException('Revisão associada à página incorreta.');$language=$this->databaseLanguage((string)$revision['language']);if(!isset($localizations[$language]))throw new \RuntimeException('Revisão sem localização correspondente.');$revisionId=(string)$revision['id'];$this->db->prepare("INSERT INTO page_revisions (id,page_id,language_code,number,status,title,summary,created_at,published_at) VALUES (:id,:page,:language,:number,'published',:title,:summary,:created,:published)")->execute(['id'=>$revisionId,'page'=>$id,'language'=>$language,'number'=>(int)$revision['number'],'title'=>(string)$revision['title'],'summary'=>(string)($revision['summary']??''),'created'=>(string)$revision['created_at'],'published'=>(string)$revision['published_at']]);$positions=[];foreach((array)($revision['blocks']??[])as$block){$position=(int)($block['position']??0);if($position<1||isset($positions[$position]))throw new \RuntimeException('Posição de bloco inválida ou duplicada.');$positions[$position]=true;$this->db->prepare('INSERT INTO blocks (id,page_revision_id,type,position,data) VALUES (:id,:revision,:type,:position,:data)')->execute(['id'=>(string)$block['id'],'revision'=>$revisionId,'type'=>(string)$block['type'],'position'=>$position,'data'=>json_encode((array)$block['data'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);}$revisionCount++;}
        foreach($localizations as $language=>$localization){$exists=$this->db->prepare('SELECT 1 FROM page_revisions WHERE id=:revision AND page_id=:page AND language_code=:language');$exists->execute(['revision'=>$localization['published_revision_id'],'page'=>$id,'language'=>$language]);if(!$exists->fetchColumn())throw new \RuntimeException('Revisão publicada ausente para '.$language.'.');$this->db->prepare('UPDATE page_localizations SET published_revision_id=:revision WHERE page_id=:page AND language_code=:language')->execute(['revision'=>$localization['published_revision_id'],'page'=>$id,'language'=>$language]);}
    }

    private function updatePage(array $files,string $path,array $page,int &$revisionCount):void
    {
        $id=(string)$page['id'];$localizations=[];foreach((array)$page['localizations']as$localization){$language=$this->databaseLanguage((string)$localization['language']);$slug=(string)$localization['slug'];$current=$this->db->prepare('SELECT slug FROM page_localizations WHERE page_id=:page AND language_code=:language');$current->execute(['page'=>$id,'language'=>$language]);$currentSlug=$current->fetchColumn();if($currentSlug===false)$this->db->prepare('INSERT INTO page_localizations (page_id,language_code,slug) VALUES (:page,:language,:slug)')->execute(['page'=>$id,'language'=>$language,'slug'=>$slug]);elseif($currentSlug!==$slug)throw new \RuntimeException('Mudança de endereço não autorizada.');$localizations[$language]=(string)$localization['published_revision_id'];}
        $prefix=dirname($path).'/revisions/';foreach($files as $revisionPath=>$content)if(str_starts_with($revisionPath,$prefix)&&str_ends_with($revisionPath,'.json')){$revision=json_decode($content,true,512,JSON_THROW_ON_ERROR);$revisionId=(string)$revision['id'];$language=$this->databaseLanguage((string)$revision['language']);$exists=$this->db->prepare('SELECT page_id,language_code FROM page_revisions WHERE id=:id');$exists->execute(['id'=>$revisionId]);$existing=$exists->fetch(PDO::FETCH_ASSOC);if($existing!==false){if($existing['page_id']!==$id||$existing['language_code']!==$language)throw new \RuntimeException('Identificador de revisão já pertence a outro conteúdo.');continue;}$number=(int)$this->db->query('SELECT COALESCE(MAX(number),0)+1 FROM page_revisions WHERE page_id='.$this->db->quote($id))->fetchColumn();$this->db->prepare("INSERT INTO page_revisions (id,page_id,language_code,number,status,title,summary,created_at,published_at) VALUES (:id,:page,:language,:number,'published',:title,:summary,:created,:published)")->execute(['id'=>$revisionId,'page'=>$id,'language'=>$language,'number'=>$number,'title'=>(string)$revision['title'],'summary'=>(string)($revision['summary']??''),'created'=>(string)$revision['created_at'],'published'=>(string)$revision['published_at']]);foreach((array)($revision['blocks']??[])as$block)$this->db->prepare('INSERT INTO blocks (id,page_revision_id,type,position,data) VALUES (:id,:revision,:type,:position,:data)')->execute(['id'=>(string)$block['id'],'revision'=>$revisionId,'type'=>(string)$block['type'],'position'=>(int)$block['position'],'data'=>json_encode((array)$block['data'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);$revisionCount++;}
        foreach($localizations as $language=>$revisionId){$exists=$this->db->prepare('SELECT 1 FROM page_revisions WHERE id=:revision AND page_id=:page AND language_code=:language');$exists->execute(['revision'=>$revisionId,'page'=>$id,'language'=>$language]);if(!$exists->fetchColumn())throw new \RuntimeException('Revisão publicada ausente para atualização.');$this->db->prepare('UPDATE page_localizations SET published_revision_id=:revision WHERE page_id=:page AND language_code=:language')->execute(['revision'=>$revisionId,'page'=>$id,'language'=>$language]);}$this->db->prepare('UPDATE pages SET updated_at=:updated WHERE id=:id')->execute(['updated'=>gmdate('c'),'id'=>$id]);
    }

    private function zip(array $files):string{$body='';$central='';$offset=0;$count=0;foreach($files as $name=>$content){$crc=(int)sprintf('%u',crc32($content));$size=strlen($content);$local=pack('VvvvvvVVVvv',0x04034b50,20,0,0,0,0,$crc,$size,$size,strlen($name),0).$name.$content;$body.=$local;$central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,0,0,$crc,$size,$size,strlen($name),0,0,0,0,0,$offset).$name;$offset+=strlen($local);$count++;}return$body.$central.pack('VvvvvVVv',0x06054b50,0,0,$count,$count,strlen($central),strlen($body),0);}
    private function unzip(string $zip):array{$files=[];$offset=0;$length=strlen($zip);while($offset+4<=$length){$signature=unpack('V',substr($zip,$offset,4))[1];if($signature===0x02014b50||$signature===0x06054b50)break;if($signature!==0x04034b50)throw new \InvalidArgumentException('Arquivo ZIP inválido.');$header=unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vname/vextra',substr($zip,$offset+4,26));if($header['flags']!==0||$header['method']!==0)throw new \InvalidArgumentException('O ZIP deve usar arquivos armazenados sem compressão.');$name=substr($zip,$offset+30,$header['name']);if(!$this->safePath($name)||isset($files[$name]))throw new \InvalidArgumentException('Caminho ZIP inseguro ou duplicado.');$start=$offset+30+$header['name']+$header['extra'];$content=substr($zip,$start,$header['compressed']);if(strlen($content)!==$header['size']||(int)sprintf('%u',crc32($content))!==(int)sprintf('%u',$header['crc']))throw new \InvalidArgumentException('Conteúdo ZIP corrompido.');$files[$name]=$content;$offset=$start+$header['compressed'];}return$files;}
    private function safePath(string $path):bool{return$path!==''&&!str_starts_with($path,'/')&&!str_starts_with($path,'\\')&&!preg_match('/^[A-Za-z]:/',$path)&&!in_array('..',explode('/',str_replace('\\','/',$path)),true);}
    private function safeFolder(string $id):string{$folder=preg_replace('/[^a-zA-Z0-9_-]+/','-',$id)??'page';return trim($folder,'-')?:'page';}
    private function databaseLanguage(string $language):string{return$language==='pt-BR'?'pt':$language;}
    private function json(array $value):string{return json_encode($value,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";}
    private function uuid():string{$bytes=random_bytes(16);$bytes[6]=chr((ord($bytes[6])&0x0f)|0x40);$bytes[8]=chr((ord($bytes[8])&0x3f)|0x80);$hex=bin2hex($bytes);return substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20);}
}
