<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\OfferBlockTemplateFieldException;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

final class OfferBlockTemplateController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('offers.edit');
        \App\Http\OfferModuleAccess::requireReady();
        \App\Http\OfferBlockPrerequisites::requireBlocks();

        $pdo = Database::pdo();
        if (!\App\Services\OfferBlockReadinessService::templates($pdo)) {
            return $this->render('settings/block-templates-missing');
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->handlePost($pdo);
        }

        $serviceGroupsReady=\App\Services\OfferServiceGroupPolicy::ready($pdo);
        if (!$serviceGroupsReady) \App\Services\OfferBlockOrderingService::normalizeAllTemplates($pdo);

        return $this->renderForm($pdo, $serviceGroupsReady, max(0, (int)($_GET['edit'] ?? 0)));
    }

    /**
     * Renders the template form. With $posted, a rejected submission is shown again on the
     * same form (HTTP 422) with the user's input kept and the affected field marked.
     *
     * @param array<string,mixed>|null $posted
     * @param array<string,string> $fieldErrors
     */
    private function renderForm(PDO $pdo, bool $serviceGroupsReady, int $editId, ?array $posted = null, array $fieldErrors = []): string
    {
        $edit = null;
        $selected = [];
        if ($editId > 0) {
            $statement = $pdo->prepare('SELECT * FROM offer_block_template_sets WHERE id=:id LIMIT 1');
            $statement->execute([':id' => $editId]);
            $edit = $statement->fetch() ?: null;

            if ($posted === null) {
                $selection = $pdo->prepare('SELECT block_id FROM offer_block_template_items WHERE template_id=:id ORDER BY sort_order,id');
                $selection->execute([':id' => $editId]);
                $selected = array_map('intval', array_column($selection->fetchAll() ?: [], 'block_id'));
            }
        }

        $form = $edit ?: ['id' => 0, 'name' => '', 'code' => '', 'description' => '', 'sort_order' => 100, 'is_active' => 1];
        $serviceOrder = [];
        $postedServiceGroups = null;
        if ($posted !== null) {
            $form = array_merge($form, [
                'name' => trim((string)($posted['name'] ?? '')),
                'description' => trim((string)($posted['description'] ?? '')),
                'sort_order' => (int)($posted['sort_order'] ?? 100),
                'is_active' => isset($posted['is_active']) ? 1 : 0,
            ]);
            if (!$edit) {
                $form['code'] = trim((string)($posted['code'] ?? ''));
            }
            $selected = array_values(array_unique(array_filter(
                array_map('intval', (array)($posted['block_ids'] ?? [])),
                static fn(int $value): bool => $value > 0
            )));
            [$postedServiceGroups, $serviceOrder] = $this->postedServiceGroups($posted);
        }
        $setColumns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_block_template_sets');
        $where = isset($setColumns['is_active']) ? ' WHERE COALESCE(t.is_active,1)=1' : '';
        $templates = $pdo->query(
            'SELECT t.*, (SELECT COUNT(*) FROM offer_block_template_items i WHERE i.template_id=t.id) AS item_count '
            .'FROM offer_block_template_sets t'.$where.' ORDER BY t.sort_order,t.name'
        )->fetchAll() ?: [];

        $hasSector = \App\Services\OfferBlockSectorSchemaService::hasLegacyColumn($pdo) && \App\Services\OfferBlockSectorSchemaService::tableExists($pdo, 'offer_block_sectors');
        $sectorSelect = $hasSector ? ', b.sector_code, s.name AS sector_name' : ', \'general\' AS sector_code, \'Allgemein\' AS sector_name';
        $sectorJoin = $hasSector ? ' LEFT JOIN offer_block_sectors s ON s.code=b.sector_code' : '';
        $structureSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'structure_area_key')
            ? ', b.structure_area_key'
            : ', \'\' AS structure_area_key';
        $order = $hasSector ? 'COALESCE(s.sort_order,10), g.sort_order,b.sort_order,b.name' : 'g.sort_order,b.sort_order,b.name';
        $blocks = $pdo->query(
            'SELECT b.*, '
            .'c.name AS category_name,g.name AS group_name,g.default_number_prefix,g.sort_order AS group_sort_order'
            .$sectorSelect.$structureSelect.' FROM offer_blocks b LEFT JOIN offer_block_categories c ON c.id=b.category_id '
            .'LEFT JOIN offer_block_groups g ON g.code=b.group_code'.$sectorJoin.' WHERE b.is_active=1 ORDER BY '.$order
        )->fetchAll() ?: [];
        $blocks = \App\Services\OfferBlockOrderingService::sortTemplates($blocks);

        $serviceGroups=[];
        if ($serviceGroupsReady) {
            $blocks=array_values(array_filter($blocks,fn($b)=>!\App\Services\OfferServiceGroupPolicy::isGeneral($b) && $b['code']!=='logistics.services'));
            $selected=array_values(array_intersect($selected,array_map(fn($b)=>(int)$b['id'],$blocks)));
            $serviceGroups=$postedServiceGroups ?? (json_decode((string)($form['service_groups_json']??''),true)?:\App\Services\OfferServiceTemplateService::proposal(array_values(array_filter($blocks,fn($b)=>in_array((int)$b['id'],$selected,true)))));
        }
        $tenantRelease = $this->tenantReleaseView($pdo, $edit, $posted);
        if ($posted !== null) {
            http_response_code(422);
        }
        return $this->render('settings/block-templates', [
            'tenantRelease' => $tenantRelease,
            'serviceGroupsReady'=>$serviceGroupsReady,
            'serviceGroups'=>$serviceGroups,
            'serviceOrder'=>$serviceOrder,
            'fieldErrors'=>$fieldErrors,
            'edit' => $edit,
            'form' => $form,
            'templates' => $templates,
            'blocks' => $blocks,
            'blockSectors' => \App\Services\OfferBlockSectorService::forBlocks($pdo, $blocks),
            'selected' => $selected,
            'templateNumberMap' => \App\Services\OfferBlockNumberingService::templateNumberMap($blocks),
            'mandatoryCodes' => $serviceGroupsReady?[]:\App\Services\OfferBlockTemplateService::mandatoryCodes(),
        ]);
    }

    private function handlePost(PDO $pdo): string
    {
        \csrf_check();
        $action = (string)($_POST['action'] ?? 'save_template');
        if ($action === 'delete_template') {
            return $this->delete($pdo);
        }

        $id = max(0, (int)($_POST['id'] ?? 0));
        $name = trim((string)($_POST['name'] ?? '')) ?: 'Neue Vorlage';
        $postedCode = trim((string)($_POST['code'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $sortOrder = (int)($_POST['sort_order'] ?? 100);
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $blockIds = array_values(array_unique(array_filter(
            array_map('intval', (array)($_POST['block_ids'] ?? [])),
            static fn(int $value): bool => $value > 0
        )));

        $serviceGroupsReady=\App\Services\OfferServiceGroupPolicy::ready($pdo);
        if (!$serviceGroupsReady && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_blocks')) {
            $mandatoryCodes = \App\Services\OfferBlockTemplateService::mandatoryCodes();
            $placeholders = implode(',', array_fill(0, count($mandatoryCodes), '?'));
            $statement = $pdo->prepare('SELECT id FROM offer_blocks WHERE code IN ('.$placeholders.') AND is_active=1');
            $statement->execute($mandatoryCodes);
            $blockIds = array_values(array_unique(array_merge(
                $blockIds,
                array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN) ?: [])
            )));
        }

        try {
            $pdo->beginTransaction();
            $existing = $this->existingTemplate($pdo, $id);
            $serviceGroupsJson=null;
            if ($serviceGroupsReady) {
                (new \App\Services\OfferServiceGroupService($pdo))->authorizeActor((int)\current_user_id(),true);
                if (!isset($_POST['service_groups_present'])) throw new RuntimeException('Bitte die Vorlage neu öffnen und die Leistungsgruppen festlegen. Bestehende Vorlagendaten wurden nicht geändert.');
                if (!hash_equals(hash('sha256',json_encode($existing,JSON_THROW_ON_ERROR)),(string)($_POST['service_template_revision']??''))) throw new RuntimeException('Die Vorlage wurde inzwischen geändert. Bitte neu öffnen; Ihre Änderung wurde nicht gespeichert.');
                $library=$pdo->query('SELECT * FROM offer_blocks WHERE is_active=1')->fetchAll(PDO::FETCH_ASSOC);
                try {
                    $plan=\App\Services\OfferServiceTemplateService::fromPost($pdo,$_POST,$library);
                } catch (DomainException $invalidGroups) {
                    throw new OfferBlockTemplateFieldException('service_groups', $invalidGroups->getMessage(), $invalidGroups);
                }
                $serviceGroupsJson=json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            }

            $this->assertUniqueName($pdo, $name, $id);
            $code = $this->templateCode($pdo, $existing, $postedCode, $name, $id);
            $setColumns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_block_template_sets');
            $itemColumns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_block_template_items');

            $id = $this->saveTemplateSet($pdo, $setColumns, $id, [
                'name' => $name,
                'code' => $code,
                'description' => $description,
                'sort_order' => $sortOrder,
                'is_active' => $isActive,
                ...($serviceGroupsReady?['service_groups_json'=>$serviceGroupsJson]:[]),
            ]);
            $this->saveTemplateItems($pdo, $itemColumns, $id, $blockIds);
            $this->saveTenantRelease($pdo, $id);
            $pdo->commit();
        } catch (OfferBlockTemplateFieldException $invalid) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return $this->renderForm($pdo, $serviceGroupsReady, max(0, (int)($_POST['id'] ?? 0)), $_POST, [$invalid->field => $invalid->getMessage()]);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return $this->render('settings/block-templates-error', [
                'title' => 'Vorlage konnte nicht gespeichert werden',
                'message' => $exception->getMessage(),
                'returnUrl' => '/system/settings/block-templates'.($id > 0 ? '?edit='.$id : ''),
            ]);
        }

        $this->redirect('/system/settings/block-templates?edit='.$id.'&saved=1');
    }

    private function delete(PDO $pdo): string
    {
        $id = max(0, (int)($_POST['id'] ?? 0));
        if ($id <= 0) {
            $this->redirect('/system/settings/block-templates?deleted=1');
        }

        try {
            $setColumns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_block_template_sets');
            if (isset($setColumns['is_active'])) {
                $assignments = ['is_active=0'];
                $parameters = [':id' => $id];
                if (isset($setColumns['updated_by'])) {
                    $assignments[] = 'updated_by=:updated_by';
                    $parameters[':updated_by'] = \current_user_id();
                }
                if (isset($setColumns['updated_at'])) {
                    $assignments[] = 'updated_at=NOW()';
                }
                $pdo->prepare('UPDATE offer_block_template_sets SET '.implode(', ', $assignments).' WHERE id=:id')->execute($parameters);
                $mode = 'soft_delete';
            } else {
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM offer_block_template_items WHERE template_id=:id')->execute([':id' => $id]);
                $pdo->prepare('DELETE FROM offer_block_template_sets WHERE id=:id')->execute([':id' => $id]);
                $pdo->commit();
                $mode = 'hard_delete';
            }
            Audit::log('offer.block_template.deleted', \current_user_id(), 'offer_block_template_set', (string)$id, ['mode' => $mode]);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return $this->render('settings/block-templates-error', [
                'title' => 'Vorlage konnte nicht gelöscht werden',
                'message' => $exception->getMessage(),
                'returnUrl' => '/system/settings/block-templates?edit='.$id,
            ]);
        }

        $this->redirect('/system/settings/block-templates?deleted=1');
    }

    /**
     * Mandantenfreigabe (Nutzerauftrag 26.11.2026). Nur ein aktiver globaler Sysadmin erhält bearbeitbare Felder;
     * alle anderen sehen die Freigabe nur lesend.
     *
     * @param array<string,mixed>|null $edit
     * @param array<string,mixed>|null $posted
     * @return array<string,mixed>
     */
    private function tenantReleaseView(PDO $pdo, ?array $edit, ?array $posted): array
    {
        $release = \App\Services\OfferBlockTemplateTenantRelease::class;
        if (!$release::ready($pdo)) {
            return ['ready' => false];
        }
        $templateId = (int)($edit['id'] ?? 0);
        $allTenants = $edit ? (int)($edit['all_tenants'] ?? 1) === 1 : true;
        $tenantIds = $release::tenantIds($pdo, $templateId);
        $canEdit = \App\Auth\SysadminAccess::allows($pdo, (int)\current_user_id());
        if ($posted !== null && $canEdit && isset($posted['tenant_release_present'])) {
            $allTenants = isset($posted['all_tenants']);
            $tenantIds = array_values(array_filter(array_map('intval', (array)($posted['tenant_ids'] ?? [])), static fn(int $v): bool => $v > 0));
        }
        return [
            'ready' => true,
            'canEdit' => $canEdit,
            'allTenants' => $allTenants,
            'tenantIds' => $tenantIds,
            'options' => $release::tenantOptions($pdo),
            'counts' => $release::tenantCounts($pdo),
        ];
    }

    /** Speichert die Mandantenfreigabe in der laufenden Transaktion; ältere offene Formulare ohne Feld lassen sie unverändert. */
    private function saveTenantRelease(PDO $pdo, int $templateId): void
    {
        if (!isset($_POST['tenant_release_present']) || !\App\Services\OfferBlockTemplateTenantRelease::ready($pdo)) {
            return;
        }
        $actor = (int)\current_user_id();
        $result = \App\Services\OfferBlockTemplateTenantRelease::save(
            $pdo,
            $actor,
            $templateId,
            isset($_POST['all_tenants']),
            array_map('intval', (array)($_POST['tenant_ids'] ?? []))
        );
        if ($result['all_tenants'] !== $result['before_all_tenants'] || $result['tenant_ids'] !== $result['before_tenant_ids']) {
            Audit::log('offer.block_template.tenant_release_changed', $actor, 'offer_block_template_set', (string)$templateId, $result);
        }
    }

    private function existingTemplate(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $statement = $pdo->prepare('SELECT * FROM offer_block_template_sets WHERE id=:id LIMIT 1 FOR UPDATE');
        $statement->execute([':id' => $id]);
        $template = $statement->fetch() ?: null;
        if (!$template) {
            throw new RuntimeException('Die zu bearbeitende Vorlage wurde nicht gefunden. Bitte Vorlagenliste neu laden.');
        }
        return $template;
    }

    private function assertUniqueName(PDO $pdo, string $name, int $id): void
    {
        $sql = 'SELECT id FROM offer_block_template_sets WHERE name=:name AND id<>:id';
        if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_template_sets', 'is_active')) {
            $sql .= ' AND COALESCE(is_active,1)=1';
        }
        $statement = $pdo->prepare($sql.' LIMIT 1');
        $statement->execute([':name' => $name, ':id' => $id]);
        if ($statement->fetch()) {
            throw new OfferBlockTemplateFieldException('name', 'Eine aktive Vorlage mit diesem Namen existiert bereits. Bitte eindeutigen Namen verwenden.');
        }
    }

    /**
     * Rebuilds the submitted service-group definitions for redisplay after a rejected save.
     *
     * @param array<string,mixed> $posted
     * @return array{0:array<int,array{kind:string,title:string,block_ids:list<int>}>,1:array<int,array<int,int>>}
     */
    private function postedServiceGroups(array $posted): array
    {
        $groups = [];
        $membership = (array)($posted['service_membership'] ?? []);
        foreach ((array)($posted['service_groups'] ?? []) as $key => $group) {
            if (!is_array($group) || !is_numeric($key)) {
                continue;
            }
            $key = (int)$key;
            $ids = [];
            foreach ($membership as $blockId => $keys) {
                if (in_array((string)$key, array_map('strval', (array)$keys), true)) {
                    $ids[] = (int)$blockId;
                }
            }
            $groups[$key] = [
                'kind' => (string)($group['kind'] ?? ''),
                'title' => (string)($group['title'] ?? ''),
                'block_ids' => $ids,
            ];
        }
        $order = [];
        foreach ((array)($posted['service_order'] ?? []) as $blockId => $values) {
            foreach ((array)$values as $key => $value) {
                $order[(int)$blockId][(int)$key] = (int)$value;
            }
        }
        return [$groups, $order];
    }

    private function templateCode(PDO $pdo, ?array $existing, string $postedCode, string $name, int $id): string
    {
        if ($existing) {
            $code = trim((string)($existing['code'] ?? ''));
            return $code !== '' ? $code : ($this->slug($name) ?: 'vorlage_'.$id);
        }

        $code = $postedCode !== '' ? $postedCode : ($this->slug($name) ?: 'vorlage_'.time());
        $base = $code;
        $suffix = 2;
        while (true) {
            $statement = $pdo->prepare('SELECT id FROM offer_block_template_sets WHERE code=:code LIMIT 1');
            $statement->execute([':code' => $code]);
            if (!$statement->fetch()) {
                return $code;
            }
            $code = $base.'_'.$suffix++;
        }
    }

    private function slug(string $name): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name;
        return strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '_', $ascii), '_'));
    }

    /** @param array<string,mixed> $columns @param array<string,mixed> $values */
    private function saveTemplateSet(PDO $pdo, array $columns, int $id, array $values): int
    {
        $userId = \current_user_id();
        if ($id > 0) {
            $assignments = [];
            $parameters = [':id' => $id];
            foreach ($values as $column => $value) {
                if (isset($columns[$column])) {
                    $assignments[] = '`'.$column.'`=:'.$column;
                    $parameters[':'.$column] = $value;
                }
            }
            if (isset($columns['updated_by'])) {
                $assignments[] = '`updated_by`=:updated_by';
                $parameters[':updated_by'] = $userId;
            }
            if (isset($columns['updated_at'])) {
                $assignments[] = '`updated_at`=NOW()';
            }
            if (!$assignments) {
                throw new RuntimeException('Keine speicherbaren Spalten in offer_block_template_sets gefunden.');
            }
            $pdo->prepare('UPDATE offer_block_template_sets SET '.implode(', ', $assignments).' WHERE id=:id')->execute($parameters);
            return $id;
        }

        $insertColumns = [];
        $insertValues = [];
        $parameters = [];
        foreach ($values as $column => $value) {
            if (isset($columns[$column])) {
                $insertColumns[] = '`'.$column.'`';
                $insertValues[] = ':'.$column;
                $parameters[':'.$column] = $value;
            }
        }
        foreach (['created_by', 'updated_by'] as $column) {
            if (isset($columns[$column])) {
                $insertColumns[] = '`'.$column.'`';
                $insertValues[] = ':'.$column;
                $parameters[':'.$column] = $userId;
            }
        }
        foreach (['created_at', 'updated_at'] as $column) {
            if (isset($columns[$column])) {
                $insertColumns[] = '`'.$column.'`';
                $insertValues[] = 'NOW()';
            }
        }
        if (!$insertColumns) {
            throw new RuntimeException('Keine speicherbaren Spalten in offer_block_template_sets gefunden.');
        }
        $pdo->prepare(
            'INSERT INTO offer_block_template_sets ('.implode(',', $insertColumns).') VALUES ('.implode(',', $insertValues).')'
        )->execute($parameters);

        // AuditedPDO schreibt nach dem fachlichen INSERT zusätzlich ins Änderungsprotokoll.
        // PDO::lastInsertId() kann deshalb bereits die Audit-ID liefern. Der tabellengebundene
        // Snapshot wird gegen den eindeutigen Vorlagencode geprüft und notfalls darüber aufgelöst.
        $templateId = method_exists($pdo, 'lastInsertIdForTable')
            ? (int)$pdo->lastInsertIdForTable('offer_block_template_sets')
            : (int)$pdo->lastInsertId();
        $code = trim((string)($values['code'] ?? ''));
        if ($templateId > 0 && $code !== '') {
            $verify = $pdo->prepare('SELECT id FROM offer_block_template_sets WHERE id=:id AND code=:code LIMIT 1');
            $verify->execute([':id' => $templateId, ':code' => $code]);
            $templateId = (int)($verify->fetchColumn() ?: 0);
        }
        if ($templateId <= 0 && $code !== '') {
            $lookup = $pdo->prepare('SELECT id FROM offer_block_template_sets WHERE code=:code LIMIT 1');
            $lookup->execute([':code' => $code]);
            $templateId = (int)($lookup->fetchColumn() ?: 0);
        }
        if ($templateId <= 0) {
            throw new RuntimeException('Die neu angelegte Angebotsvorlage konnte nicht eindeutig bestimmt werden.');
        }
        return $templateId;
    }

    /** @param array<string,mixed> $columns @param list<int> $blockIds */
    private function saveTemplateItems(PDO $pdo, array $columns, int $templateId, array $blockIds): void
    {
        $pdo->prepare('DELETE FROM offer_block_template_items WHERE template_id=:id')->execute([':id' => $templateId]);
        if (!$blockIds) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($blockIds), '?'));
        $statement = $pdo->prepare('SELECT * FROM offer_blocks WHERE id IN ('.$placeholders.') AND is_active=1');
        $statement->execute($blockIds);
        $blocks = \App\Services\OfferBlockOrderingService::sortTemplates($statement->fetchAll() ?: []);
        $blockIds = array_map(static fn(array $block): int => (int)$block['id'], $blocks);

        if (!isset($columns['template_id'], $columns['block_id'])) {
            throw new RuntimeException('Die Tabelle offer_block_template_items benötigt mindestens template_id und block_id. Bitte Migration 033 prüfen.');
        }
        $insertColumns = ['`template_id`', '`block_id`'];
        $insertValues = [':template_id', ':block_id'];
        if (isset($columns['sort_order'])) {
            $insertColumns[] = '`sort_order`';
            $insertValues[] = ':sort_order';
        }
        foreach (['created_at', 'updated_at'] as $column) {
            if (isset($columns[$column])) {
                $insertColumns[] = '`'.$column.'`';
                $insertValues[] = 'NOW()';
            }
        }
        $insert = $pdo->prepare(
            'INSERT INTO offer_block_template_items ('.implode(',', $insertColumns).') VALUES ('.implode(',', $insertValues).')'
        );
        $sort = 10;
        foreach ($blockIds as $blockId) {
            $parameters = [':template_id' => $templateId, ':block_id' => $blockId];
            if (isset($columns['sort_order'])) {
                $parameters[':sort_order'] = $sort;
            }
            $insert->execute($parameters);
            $sort += 10;
        }
    }
}
