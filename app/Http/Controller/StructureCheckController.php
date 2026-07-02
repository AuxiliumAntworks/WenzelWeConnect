<?php

namespace App\Http\Controller;

use App\Auth\Auth;

final class StructureCheckController extends AbstractController
{
    public function show(): string
    {
        Auth::requireLogin();

        $root = dirname(__DIR__, 3);
        $checks = [];
        foreach ([
            'app/Http/Router.php',
            'app/Http/routes.php',
            'app/Http/Controller/AbstractController.php',
            'app/Views/ViewRenderer.php',
            'app/Services',
            'public/assets/admin',
        ] as $relativePath) {
            $checks[] = [
                'path' => $relativePath,
                'ok' => file_exists($root.'/'.$relativePath),
            ];
        }

        $indexPath = $root.'/public/index.php';
        $indexLines = is_file($indexPath) ? count(file($indexPath) ?: []) : 0;

        return $this->render('tools/structure-check', [
            'checks' => $checks,
            'indexLines' => $indexLines,
        ]);
    }
}
