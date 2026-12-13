<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeFeedback;
use App\Models\KnowledgeRead;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Pusat Pengetahuan (KMS) untuk staf.
 *
 * Staf hanya dapat membaca artikel yang sudah terbit, menandainya sebagai
 * sudah dibaca, dan mengirim masukan/usulan perbaikan. Staf tidak memiliki
 * akses ke pengelolaan artikel.
 */
class KnowledgeController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', 'all');
        $categoryId = (int) $request->query('kategori', 0);

        $query = KnowledgeArticle::query()
            ->published()
            ->with('category')
            ->withExists([
                'reads as is_read' => fn ($builder) => $builder
                    ->where('user_id', Auth::id()),
            ]);

        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';

            $query->where(function ($builder) use ($like) {
                $builder->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(summary) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(body) LIKE ?', [$like]);
            });
        }

        if (array_key_exists($type, KnowledgeArticle::TYPES)) {
            $query->where('type', $type);
        }

        if ($categoryId > 0) {
            $query->where('knowledge_category_id', $categoryId);
        }

        $articles = $query->orderByDesc('published_at')->paginate(10)->withQueryString();

        $categories = KnowledgeCategory::query()
            ->whereHas('articles', fn ($builder) => $builder->where('status', 'published'))
            ->ordered()
            ->get();

        return view('staff.kms.index', compact('articles', 'categories', 'search', 'type', 'categoryId'));
    }

    public function show(KnowledgeArticle $article): View
    {
        abort_unless($article->isPublished(), 404);

        $article->load(['category', 'creator']);

        $isRead = $article->isReadBy(Auth::user());

        $ownFeedback = $article->feedback()
            ->with('reviewer')
            ->where('user_id', Auth::id())
            ->latest()
            ->get();

        $related = KnowledgeArticle::query()
            ->published()
            ->where('knowledge_category_id', $article->knowledge_category_id)
            ->whereKeyNot($article->getKey())
            ->orderByDesc('published_at')
            ->limit(5)
            ->get();

        return view('staff.kms.show', compact('article', 'isRead', 'ownFeedback', 'related'));
    }

    public function read(KnowledgeArticle $article): RedirectResponse
    {
        abort_unless($article->isPublished(), 404);

        KnowledgeRead::firstOrCreate(
            [
                'knowledge_article_id' => $article->getKey(),
                'user_id' => Auth::id(),
            ],
            ['read_at' => now()]
        );

        return redirect()
            ->route('staff.kms.show', $article)
            ->with('success', 'Artikel "'.$article->title.'" ditandai sudah dibaca.');
    }

    public function storeFeedback(Request $request, KnowledgeArticle $article): RedirectResponse
    {
        abort_unless($article->isPublished(), 404);

        $data = $request->validate([
            'message' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        KnowledgeFeedback::create([
            'knowledge_article_id' => $article->getKey(),
            'user_id' => Auth::id(),
            'status' => 'pending',
            'message' => $data['message'],
        ]);

        return redirect()
            ->route('staff.kms.show', $article)
            ->with('success', 'Terima kasih. Masukan Anda sudah dikirim ke Manager untuk ditinjau.');
    }
}
