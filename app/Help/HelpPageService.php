<?php
namespace App\Help;

final class HelpPageService
{
    public static function index(string $query): array
    {
        $articles = HelpService::search($query, 100);
        $categories = [];
        foreach (HelpService::search('', 200) as $article) { $categories[(string)($article['category'] ?? 'Weitere Themen')][] = $article; }
        ksort($categories);
        return compact('query', 'articles', 'categories');
    }
    public static function article(string $slug): ?array
    {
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
