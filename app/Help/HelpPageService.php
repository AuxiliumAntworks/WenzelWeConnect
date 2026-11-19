<?php
namespace App\Help;

final class HelpPageService
{
    public static function index(string $query): array
    {
        $articles = HelpService::search($query, 100);
        $all = HelpService::search('', 200);
        // Nutzerauftrag 18.11.2026: bearbeitbares Hilfedokument Budgetplanung (Datenbank) neben den Dateiartikeln.
        $budget = BudgetHelpService::article();
        if ($budget !== null) {
            $all[] = $budget;
            $score = BudgetHelpService::score($budget, $query);
            if ($score !== null) {
                $articles[] = $budget + ['_score' => $score];
                usort($articles, static fn(array $a, array $b): int => (($b['_score'] ?? 0) <=> ($a['_score'] ?? 0)) ?: strcmp((string)$a['title'], (string)$b['title']));
            }
        }
        $categories = [];
        foreach ($all as $article) { $categories[(string)($article['category'] ?? 'Weitere Themen')][] = $article; }
        ksort($categories);
        return compact('query', 'articles', 'categories');
    }
    public static function article(string $slug): ?array
    {
        if (trim($slug, '/') === BudgetHelpService::SLUG) {
            $budget = BudgetHelpService::article();
            return $budget === null ? null : ['slug' => BudgetHelpService::SLUG, 'article' => $budget, 'category' => BudgetHelpService::CATEGORY, 'categoryArticles' => [$budget], 'relatedArticles' => []];
        }
        $article = HelpService::article($slug);
        if (!$article || !HelpService::articleAllowed($article)) { return null; }
        $category = trim((string)($article['category'] ?? 'Hilfe')) ?: 'Hilfe';
        $categoryArticles = array_values(array_filter(HelpService::articles(), static fn(array $item): bool => (string)($item['category'] ?? '') === $category && HelpService::articleAllowed($item)));
        $relatedArticles = [];
        foreach ((array)($article['related'] ?? []) as $relatedSlug) {
            $related = HelpService::article((string)$relatedSlug);
            if ($related && HelpService::articleAllowed($related)) { $relatedArticles[] = $related; }
        }
        return compact('slug', 'article', 'category', 'categoryArticles', 'relatedArticles');
    }
}
