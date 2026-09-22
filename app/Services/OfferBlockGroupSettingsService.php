<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;

final class OfferBlockGroupSettingsService
{
    public function handle(): void
    {
        require_login(); Auth::requirePermission('offers.blocks'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Http\OfferBlockPrerequisites::requireEditor(); $pdo=Database::pdo();
    
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            $action = (string)($_POST['action'] ?? '');
            if ($action === 'save_group') {
                $id = (int)($_POST['id'] ?? 0);
                $oldCode = '';
                if ($id > 0) {
                    $oldStmt = $pdo->prepare('SELECT code FROM offer_block_groups WHERE id=:id LIMIT 1');
                    $oldStmt->execute([':id'=>$id]);
                    $oldCode = (string)$oldStmt->fetchColumn();
                }
    
                $name = trim((string)($_POST['name'] ?? ''));
                if ($name === '') { $name = 'Neue Kategorie'; }
                $code = trim((string)($_POST['code'] ?? ''));
                if ($code === '') { $code = \App\Services\OfferBlockNameService::slug($name); }
                $code = preg_replace('/[^a-z0-9_\-\.]+/i', '_', strtolower($code));
                $code = trim((string)$code, '._-');
                if ($code === '') { $code = 'kategorie'; }
    
                $baseCode = $code;
                $i = 2;
                while (true) {
                    $checkSql = 'SELECT COUNT(*) FROM offer_block_groups WHERE code=:code';
                    $checkParams = [':code'=>$code];
                    if ($id > 0) { $checkSql .= ' AND id<>:id'; $checkParams[':id'] = $id; }
                    $check = $pdo->prepare($checkSql);
                    $check->execute($checkParams);
                    if ((int)$check->fetchColumn() === 0) { break; }
                    $code = $baseCode . '_' . $i++;
                }
    
                $data = [
                    ':code'=>$code,
                    ':name'=>$name,
                    ':description'=>trim((string)($_POST['description'] ?? '')),
                    ':default_number_prefix'=>trim((string)($_POST['default_number_prefix'] ?? '')),
                    ':sort_order'=>(int)($_POST['sort_order'] ?? 100),
                    ':is_active'=>isset($_POST['is_active']) ? 1 : 0,
                ];
                $groupSet = ['code=:code','name=:name','description=:description','default_number_prefix=:default_number_prefix','sort_order=:sort_order','is_active=:is_active'];
                $insertCols = ['code','name','description','default_number_prefix','sort_order','is_active','created_at','updated_at'];
                $insertVals = [':code',':name',':description',':default_number_prefix',':sort_order',':is_active','NOW()','NOW()'];
                if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_groups','icon')) { $data[':icon'] = trim((string)($_POST['icon'] ?? '')); $groupSet[]='icon=:icon'; $insertCols[]='icon'; $insertVals[]=':icon'; }
                if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_groups','color')) { $data[':color'] = trim((string)($_POST['color'] ?? '')); $groupSet[]='color=:color'; $insertCols[]='color'; $insertVals[]=':color'; }
                if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_groups','is_required_offer')) { $data[':is_required_offer'] = isset($_POST['is_required_offer']) ? 1 : 0; $groupSet[]='is_required_offer=:is_required_offer'; $insertCols[]='is_required_offer'; $insertVals[]=':is_required_offer'; }
                if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_groups','is_required_pdf')) { $data[':is_required_pdf'] = isset($_POST['is_required_pdf']) ? 1 : 0; $groupSet[]='is_required_pdf=:is_required_pdf'; $insertCols[]='is_required_pdf'; $insertVals[]=':is_required_pdf'; }
                if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_groups','is_validation_relevant')) { $data[':is_validation_relevant'] = isset($_POST['is_validation_relevant']) ? 1 : 0; $groupSet[]='is_validation_relevant=:is_validation_relevant'; $insertCols[]='is_validation_relevant'; $insertVals[]=':is_validation_relevant'; }
    
                if ($id > 0) {
                    $data[':id'] = $id;
                    $stmt = $pdo->prepare('UPDATE offer_block_groups SET '.implode(', ', $groupSet).', updated_at=NOW() WHERE id=:id');
                    $stmt->execute($data);
    
                    if ($oldCode !== '' && $oldCode !== $code) {
                        $updBlocks = $pdo->prepare('UPDATE offer_blocks SET group_code=:new_code, updated_by=:updated_by, updated_at=NOW() WHERE group_code=:old_code');
                        $updBlocks->execute([':new_code'=>$code, ':updated_by'=>current_user_id(), ':old_code'=>$oldCode]);
                        $updInstances = $pdo->prepare('UPDATE offer_block_instances SET group_code=:new_code, updated_by=:updated_by, updated_at=NOW() WHERE group_code=:old_code');
                        $updInstances->execute([':new_code'=>$code, ':updated_by'=>current_user_id(), ':old_code'=>$oldCode]);
                    }
    
                    Audit::log('offer.block_group.updated', current_user_id(), 'offer_block_group', (string)$id, ['code'=>$code, 'old_code'=>$oldCode]);
                } else {
                    $stmt = $pdo->prepare('INSERT INTO offer_block_groups ('.implode(',', $insertCols).') VALUES ('.implode(',', $insertVals).')');
                    $stmt->execute($data);
                    $id = (int)$pdo->lastInsertIdForTable('offer_block_groups');
                    Audit::log('offer.block_group.created', current_user_id(), 'offer_block_group', (string)$id, ['code'=>$code]);
                }
                redirect('/system/settings/block-groups?edit='.$id.'&saved=1');
            }
    
            if ($action === 'delete_group') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id > 0) {
                    $stmt = $pdo->prepare('SELECT code FROM offer_block_groups WHERE id=:id LIMIT 1');
                    $stmt->execute([':id'=>$id]);
                    $code = (string)$stmt->fetchColumn();
                    if ($code !== '') {
                        $useBlocks = $pdo->prepare('SELECT COUNT(*) FROM offer_blocks WHERE group_code=:code');
                        $useBlocks->execute([':code'=>$code]);
                        $useInstances = $pdo->prepare('SELECT COUNT(*) FROM offer_block_instances WHERE group_code=:code');
                        $useInstances->execute([':code'=>$code]);
                        $used = (int)$useBlocks->fetchColumn() + (int)$useInstances->fetchColumn();
                        if ($used > 0) {
                            $deactivate = $pdo->prepare('UPDATE offer_block_groups SET is_active=0, updated_at=NOW() WHERE id=:id');
                            $deactivate->execute([':id'=>$id]);
                            Audit::log('offer.block_group.deactivated', current_user_id(), 'offer_block_group', (string)$id, ['code'=>$code, 'used'=>$used]);
                        } else {
                            $delete = $pdo->prepare('DELETE FROM offer_block_groups WHERE id=:id');
                            $delete->execute([':id'=>$id]);
                            Audit::log('offer.block_group.deleted', current_user_id(), 'offer_block_group', (string)$id, ['code'=>$code]);
                        }
                    }
                }
                redirect('/system/settings/block-groups?saved=1');
            }
        }
    
        $groupsStmt = $pdo->query('SELECT g.*, (SELECT COUNT(*) FROM offer_blocks b WHERE b.group_code=g.code) AS block_count, (SELECT COUNT(*) FROM offer_block_instances i WHERE i.group_code=g.code) AS instance_count FROM offer_block_groups g ORDER BY g.sort_order, g.name');
        $groups = $groupsStmt ? $groupsStmt->fetchAll() : [];
        $editId = (int)($_GET['edit'] ?? 0);
        $editGroup = null;
        foreach ($groups as $g) { if ((int)$g['id'] === $editId) { $editGroup = $g; break; } }
    
        $groupHasIcon = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_groups', 'icon');
        $groupHasColor = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_groups', 'color');
        $groupHasRequiredOffer = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_groups', 'is_required_offer');
        $groupHasRequiredPdf = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_groups', 'is_required_pdf');
        $groupHasValidation = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_groups', 'is_validation_relevant');
        echo (new \App\Views\ViewRenderer())->render('settings/block-groups',get_defined_vars());
        exit;
    }
}

