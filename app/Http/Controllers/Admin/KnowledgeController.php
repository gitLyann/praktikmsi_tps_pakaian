<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeFeedback;
use App\Models\KnowledgeRead;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Pengelolaan Knowledge Management System (KMS) oleh Manager.
 *
 * Manager menulis SOP/panduan/aturan/FAQ, menerbitkan atau menariknya ke
 * draft, mengelola kategori, serta meninjau masukan staf. Semua route di
 * controller ini dilindungi middleware role:admin.
 */
class KnowledgeController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeManager();

        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $type = (string) $request->query('type', 'all');
        $categoryId = (int) $request->query('kategori', 0);

        $query = KnowledgeArticle::query()
            ->with(['category', 'creator'])
            ->withCount([
                'reads as staff_reads_count' => fn ($builder) => $builder
                    ->whereHas('user', fn ($userQuery) => $userQuery->where('role', 'staff')),
                'feedback as pending_feedback_count' => fn ($builder) => $builder
                    ->where('status', 'pending'),
            ]);

        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';

            $query->where(function ($builder) use ($like) {
                $builder->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(summary) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(body) LIKE ?', [$like]);
            });
        }

        if (array_key_exists($status, KnowledgeArticle::STATUSES)) {
            $query->where('status', $status);
        }

        if (array_key_exists($type, KnowledgeArticle::TYPES)) {
            $query->where('type', $type);
        }

        if ($categoryId > 0) {
            $query->where('knowledge_category_id', $categoryId);
        }

        $articles = $query->orderByDesc('updated_at')->paginate(12)->withQueryString();

        $categories = KnowledgeCategory::query()
            ->withCount([
                'articles',
                'articles as published_articles_count' => fn ($builder) => $builder
                    ->where('status', 'published'),
            ])
            ->ordered()
            ->get();

        $staffCount = User::query()->where('role', 'staff')->count();

        $summary = [
            'published' => KnowledgeArticle::query()->where('status', 'published')->count(),
            'draft' => KnowledgeArticle::query()->where('status', 'draft')->count(),
            'new_feedback' => KnowledgeFeedback::query()->where('status', 'pending')->count(),
            'staff' => $staffCount,
            'read_rate' => $this->overallReadRate($staffCount),
        ];

        return view('admin.kms.index', compact(
            'articles',
            'categories',
            'search',
            'status',
            'type',
            'categoryId',
            'staffCount',
            'summary'
        ));
    }

    public function create(): View
    {
        $this->authorizeManager();

        $article = new KnowledgeArticle([
            'type' => 'sop',
            'visibility' => 'internal',
            'status' => 'draft',
        ]);

        return view('admin.kms.form', [
            'article' => $article,
            'categories' => $this->categoryOptions(),
            'mode' => 'create',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManager();

        $data = $this->validated($request);
        $data['slug'] = KnowledgeArticle::uniqueSlug($data['title']);
        $data['created_by'] = Auth::id();
        $data['updated_by'] = Auth::id();
        $data['published_at'] = $data['status'] === 'published' ? now() : null;

        $article = KnowledgeArticle::create($data);

        return redirect()
            ->route('admin.kms.articles.show', $article)
            ->with('success', 'Artikel "'.$article->title.'" berhasil dibuat.');
    }

    public function show(KnowledgeArticle $article): View
    {
        $this->authorizeManager();

        $article->load(['category', 'creator', 'updater']);

        $staffCount = User::query()->where('role', 'staff')->count();
        $staffReads = $article->reads()
            ->whereHas('user', fn ($query) => $query->where('role', 'staff'))
            ->count();

        $feedback = $article->feedback()
            ->with(['user', 'reviewer'])
            ->latest()
            ->get();

        $readers = $article->reads()
            ->with('user')
            ->whereHas('user', fn ($query) => $query->where('role', 'staff'))
            ->latest('read_at')
            ->limit(10)
            ->get();

        return view('admin.kms.show', compact(
            'article',
            'staffCount',
            'staffReads',
            'feedback',
            'readers'
        ));
    }

    public function edit(KnowledgeArticle $article): View
    {
        $this->authorizeManager();

        return view('admin.kms.form', [
            'article' => $article,
            'categories' => $this->categoryOptions(),
            'mode' => 'edit',
        ]);
    }

    public function update(Request $request, KnowledgeArticle $article): RedirectResponse
    {
        $this->authorizeManager();

        $data = $this->validated($request);
        $data['updated_by'] = Auth::id();

        if ($data['status'] === 'published') {
            $data['published_at'] = $article->published_at ?? now();
        } else {
            $data['published_at'] = null;
        }

        $article->update($data);

        return redirect()
            ->route('admin.kms.articles.show', $article)
            ->with('success', 'Artikel "'.$article->title.'" berhasil diperbarui.');
    }

    public function destroy(KnowledgeArticle $article): RedirectResponse
    {
        $this->authorizeManager();

        $title = $article->title;
        $article->delete();

        return redirect()
            ->route('admin.kms')
            ->with('success', 'Artikel "'.$title.'" berhasil dihapus.');
    }

    public function publish(KnowledgeArticle $article): RedirectResponse
    {
        $this->authorizeManager();

        $article->update([
            'status' => 'published',
            'published_at' => $article->published_at ?? now(),
            'updated_by' => Auth::id(),
        ]);

        return redirect()
            ->route('admin.kms.articles.show', $article)
            ->with('success', 'Artikel "'.$article->title.'" berhasil diterbitkan.');
    }

    public function draft(KnowledgeArticle $article): RedirectResponse
    {
        $this->authorizeManager();

        $article->update([
            'status' => 'draft',
            'published_at' => null,
            'updated_by' => Auth::id(),
        ]);

        return redirect()
            ->route('admin.kms.articles.show', $article)
            ->with('success', 'Artikel "'.$article->title.'" ditarik kembali ke draft.');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $this->authorizeManager();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['slug'] = KnowledgeCategory::uniqueSlug($data['name']);

        $category = KnowledgeCategory::create($data);

        return redirect()
            ->route('admin.kms')
            ->with('success', 'Kategori "'.$category->name.'" berhasil ditambahkan.');
    }

    public function updateCategory(Request $request, KnowledgeCategory $category): RedirectResponse
    {
        $this->authorizeManager();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        $category->update($data);

        return redirect()
            ->route('admin.kms')
            ->with('success', 'Kategori "'.$category->name.'" berhasil diperbarui.');
    }

    public function destroyCategory(KnowledgeCategory $category): RedirectResponse
    {
        $this->authorizeManager();

        if ($category->articles()->exists()) {
            return redirect()
                ->route('admin.kms')
                ->with('error', 'Kategori "'.$category->name.'" tidak bisa dihapus karena masih dipakai artikel. Pindahkan artikelnya terlebih dahulu.');
        }

        $name = $category->name;
        $category->delete();

        return redirect()
            ->route('admin.kms')
            ->with('success', 'Kategori "'.$name.'" berhasil dihapus.');
    }

    public function feedback(Request $request): View
    {
        $this->authorizeManager();

        $status = (string) $request->query('status', 'all');

        $query = KnowledgeFeedback::query()
            ->with(['article', 'user', 'reviewer'])
            ->latest();

        if (array_key_exists($status, KnowledgeFeedback::STATUSES)) {
            $query->where('status', $status);
        }

        $feedback = $query->paginate(15)->withQueryString();

        $counts = [
            'pending' => KnowledgeFeedback::query()->where('status', 'pending')->count(),
            'accepted' => KnowledgeFeedback::query()->where('status', 'accepted')->count(),
            'rejected' => KnowledgeFeedback::query()->where('status', 'rejected')->count(),
        ];

        return view('admin.kms.feedback', compact('feedback', 'status', 'counts'));
    }

    public function reviewFeedback(Request $request, KnowledgeFeedback $feedback): RedirectResponse
    {
        $this->authorizeManager();

        $data = $request->validate([
            'decision' => ['required', Rule::in(['accepted', 'rejected'])],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $feedback->update([
            'status' => $data['decision'],
            'review_note' => $data['review_note'] ?? null,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        $label = $data['decision'] === 'accepted' ? 'diterima' : 'ditolak';

        return redirect()
            ->route('admin.kms.feedback')
            ->with('success', 'Masukan dari '.($feedback->user?->name ?? 'staf').' berhasil '.$label.'.');
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'knowledge_category_id' => ['required', 'integer', Rule::exists('knowledge_categories', 'id')],
            'type' => ['required', Rule::in(array_keys(KnowledgeArticle::TYPES))],
            'visibility' => ['required', Rule::in(array_keys(KnowledgeArticle::VISIBILITIES))],
            'status' => ['required', Rule::in(array_keys(KnowledgeArticle::STATUSES))],
            'summary' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'related_feature' => ['nullable', Rule::in(array_keys(KnowledgeArticle::RELATED_FEATURES))],
        ]);
    }

    private function categoryOptions(): Collection
    {
        return KnowledgeCategory::query()->ordered()->get();
    }

    private function overallReadRate(int $staffCount): int
    {
        if ($staffCount <= 0) {
            return 0;
        }

        $sopIds = KnowledgeArticle::query()
            ->where('status', 'published')
            ->where('type', 'sop')
            ->pluck('id');

        if ($sopIds->isEmpty()) {
            return 0;
        }

        $reads = KnowledgeRead::query()
            ->whereIn('knowledge_article_id', $sopIds)
            ->whereHas('user', fn ($query) => $query->where('role', 'staff'))
            ->count();

        return KnowledgeArticle::readPercent($staffCount * $sopIds->count(), $reads);
    }

    private function authorizeManager(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);
    }
}
