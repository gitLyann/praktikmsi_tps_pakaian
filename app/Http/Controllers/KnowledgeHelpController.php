<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeArticle;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Pusat Bantuan publik.
 *
 * Hanya artikel berstatus `published` dan bervisibilitas `publik` yang boleh
 * tampil. Artikel internal atau draft selalu menghasilkan 404.
 */
class KnowledgeHelpController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $query = KnowledgeArticle::query()
            ->publiclyVisible()
            ->with('category');

        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';

            $query->where(function ($builder) use ($like) {
                $builder->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(summary) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(body) LIKE ?', [$like]);
            });
        }

        $groups = $query->get()
            ->sortBy(fn (KnowledgeArticle $article) => sprintf(
                '%03d-%s',
                $article->category?->sort_order ?? 99,
                mb_strtolower($article->title)
            ))
            ->groupBy(fn (KnowledgeArticle $article) => $article->category?->name ?? 'Umum');

        return view('kms.help', [
            'groups' => $groups,
            'search' => $search,
            'total' => $groups->flatten()->count(),
        ]);
    }

    public function show(KnowledgeArticle $article): View
    {
        abort_unless($article->isPublished() && $article->isPublic(), 404);

        $article->load('category');

        $related = KnowledgeArticle::query()
            ->publiclyVisible()
            ->where('knowledge_category_id', $article->knowledge_category_id)
            ->whereKeyNot($article->getKey())
            ->orderByDesc('published_at')
            ->limit(5)
            ->get();

        return view('kms.help-show', compact('article', 'related'));
    }
}
