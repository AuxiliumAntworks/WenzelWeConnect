<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Immutable per-recognition instruction snapshots inside the protected AI configuration. */
final class AiInstructionVersionService
{
    public static function rules(string $id, array $profile): array
    {
        $rules = ['instructions'=>$profile['instructions'] ?? '', 'additional_instructions'=>$profile['additional_instructions']];
        foreach (AiRecognitionCatalog::all()[$id]['options'] as $field=>$metadata) {
            if (!empty($metadata['versioned'])) { $rules[$field] = $profile[$field]; }
        }
        foreach (AiRecognitionCatalog::all()[$id]['text_fields'] ?? [] as $field=>$metadata) { $rules[$field] = $profile[$field] ?? $metadata['default']; }
        return $rules;
    }

    public static function recordChanges(array $settings, array $previous): array
    {
        foreach (AiRecognitionCatalog::all() as $id=>$definition) {
            if (self::rules($id, $settings['recognitions'][$id]) === self::rules($id, $previous['recognitions'][$id])) { continue; }
            $settings = self::baseline($settings, $id, $previous['recognitions'][$id]);
            $version = self::append($settings, $id, $settings['recognitions'][$id], 'Gespeicherte Änderung');
            $settings['active_instruction_versions'][$id] = $version;
        }
        return $settings;
    }

    public static function create(array $settings, string $id, array $profile, string $name): array
    {
        $settings = self::baseline($settings, $id, $settings['recognitions'][$id]);
        $version = self::append($settings, $id, $profile, $name);
        return ['settings'=>$settings, 'version'=>$version];
    }

    public static function activate(array $settings, string $id, int $version): array
    {
        foreach ($settings['instruction_versions'][$id] ?? [] as $snapshot) {
            if ($snapshot['id'] !== $version) { continue; }
            $defaults=['instructions'=>''];
            foreach (AiRecognitionCatalog::all()[$id]['text_fields'] ?? [] as $field=>$metadata) { $defaults[$field]=$metadata['default']; }
            $settings['recognitions'][$id] = array_replace($settings['recognitions'][$id], $defaults, $snapshot['rules']);
            $settings['active_instruction_versions'][$id] = $version;
            return $settings;
        }
        throw new RuntimeException('Die gewählte Anweisungsversion wurde für diese Erkennung nicht gefunden.');
    }

    private static function baseline(array $settings, string $id, array $profile): array
    {
        if (empty($settings['instruction_versions'][$id])) {
            $settings['active_instruction_versions'][$id] = self::append($settings, $id, $profile, 'Bisheriger Stand');
        }
        return $settings;
    }

    private static function append(array &$settings, string $id, array $profile, string $name): int
    {
        $history = $settings['instruction_versions'][$id] ?? [];
        if (count($history) >= 100) { throw new RuntimeException('Für diese Erkennung sind bereits 100 Anweisungsversionen gespeichert. Vorhandene Versionen bleiben verfügbar.'); }
        if (!mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > 120 || preg_match('/[\x00-\x1f\x7f]/u', $name)) {
            throw new RuntimeException('Der Versionsname darf höchstens 120 Zeichen und keine Steuerzeichen enthalten.');
        }
        $version = $history ? max(array_column($history, 'id')) + 1 : 1;
        $definition = AiRecognitionCatalog::all()[$id];
        $history[] = [
            'id'=>$version,'name'=>trim($name) !== '' ? trim($name) : 'Version '.$version,
            'created_at'=>gmdate('c'), 'rules'=>self::rules($id, $profile),
            'instructions'=>$definition['service']::instructions($profile),
            'editable_instructions'=>$definition['service']::editableInstructions($profile),
        ];
        $settings['instruction_versions'][$id] = $history;
        return $version;
    }
}
