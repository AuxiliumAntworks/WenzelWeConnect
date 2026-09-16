<?php
namespace App\Services;
use PDO;
use App\Core\DatabaseSchema;

final class ImprovementSuggestionListService
{
    public static function data(PDO $pdo, array $input): array {
        $ready = DatabaseSchema::tableExists($pdo, 'improvement_suggestions');
        $hasReferrer = $ready && DatabaseSchema::hasColumn($pdo, 'improvement_suggestions','referrer_url');
        $hasConfirmation = $ready && DatabaseSchema::hasColumn($pdo, 'improvement_suggestions','confirmation_sent_at');
        if (!$ready) { return compact('ready','hasReferrer','hasConfirmation'); }
    $status = trim((string)($input['status'] ?? ''));
    $category = trim((string)($input['category'] ?? ''));
    $q = trim((string)($input['q'] ?? ''));
    $where = []; $params = [];
    if (in_array($status, ['new','in_progress','done','rejected'], true)) { $where[] = 'status=:status'; $params[':status']=$status; }
    if (in_array($category, ['improvement','bug','usability','other'], true)) { $where[] = 'category=:category'; $params[':category']=$category; }
    if ($q !== '') { $where[] = '(subject LIKE :q_subject OR description LIKE :q_description OR user_name LIKE :q_user_name OR user_email LIKE :q_user_email OR page_url LIKE :q_page_url)'; foreach (['subject','description','user_name','user_email','page_url'] as $field) { $params[':q_'.$field]='%'.$q.'%'; } }
    $sql = 'SELECT * FROM improvement_suggestions'.($where ? ' WHERE '.implode(' AND ',$where) : '').' ORDER BY created_at DESC LIMIT 250';
    $stmt = $pdo->prepare($sql); $stmt->execute($params); $suggestions = $stmt->fetchAll() ?: [];
    $counts = ['new'=>0,'in_progress'=>0,'done'=>0,'rejected'=>0];
    foreach (($pdo->query('SELECT status, COUNT(*) AS total FROM improvement_suggestions GROUP BY status')->fetchAll() ?: []) as $countRow) { $counts[(string)$countRow['status']] = (int)$countRow['total']; }
        return compact('ready','hasReferrer','hasConfirmation','status','category','q','suggestions','counts');
    }
}
