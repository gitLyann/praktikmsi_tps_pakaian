<?php

namespace Tests\Feature;

use App\Models\Chatbot;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeFeedback;
use App\Models\KnowledgeRead;
use App\Models\User;
use Database\Seeders\KnowledgeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class KnowledgeBaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_manage_categories_and_articles_while_other_roles_are_forbidden(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);
        $customer = User::factory()->create(['role' => 'pelanggan']);

        $this->actingAs($admin)
            ->post(route('admin.kms.categories.store'), [
                'name' => 'SOP Operasional',
                'description' => 'Kategori uji coba',
                'sort_order' => 5,
            ])
            ->assertRedirect(route('admin.kms'));

        $category = KnowledgeCategory::query()->where('name', 'SOP Operasional')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.kms.articles.store'), [
                'title' => 'SOP Uji Coba',
                'knowledge_category_id' => $category->id,
                'type' => 'sop',
                'visibility' => 'publik',
                'status' => 'published',
                'summary' => 'Ringkasan SOP uji coba.',
                'body' => "# Tujuan\n\nMemastikan alur uji coba berjalan.",
                'related_feature' => 'transaksi',
            ])
            ->assertRedirect();

        $article = KnowledgeArticle::query()->where('title', 'SOP Uji Coba')->firstOrFail();
        $this->assertSame('published', $article->status);
        $this->assertNotNull($article->published_at);
        $this->assertSame($admin->id, $article->created_by);

        $this->actingAs($admin)
            ->put(route('admin.kms.articles.update', $article), [
                'title' => 'SOP Uji Coba Revisi',
                'knowledge_category_id' => $category->id,
                'type' => 'sop',
                'visibility' => 'internal',
                'status' => 'draft',
                'summary' => 'Ringkasan revisi.',
                'body' => "# Tujuan\n\nRevisi alur uji coba.",
                'related_feature' => null,
            ])
            ->assertRedirect(route('admin.kms.articles.show', $article));

        $article->refresh();
        $this->assertSame('SOP Uji Coba Revisi', $article->title);
        $this->assertSame('draft', $article->status);
        $this->assertNull($article->published_at);

        $this->actingAs($admin)
            ->post(route('admin.kms.articles.publish', $article))
            ->assertRedirect(route('admin.kms.articles.show', $article));

        $this->assertSame('published', $article->fresh()->status);

        $this->actingAs($admin)
            ->delete(route('admin.kms.categories.destroy', $category))
            ->assertRedirect(route('admin.kms'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('knowledge_categories', ['id' => $category->id]);

        $this->actingAs($staff)->get(route('admin.kms'))->assertForbidden();
        $this->actingAs($staff)
            ->post(route('admin.kms.articles.store'), [
                'title' => 'Tidak Boleh',
                'knowledge_category_id' => $category->id,
                'type' => 'sop',
                'visibility' => 'internal',
                'status' => 'draft',
                'body' => 'Isi',
            ])
            ->assertForbidden();

        $this->actingAs($customer)->get(route('admin.kms'))->assertForbidden();
        $this->actingAs($customer)->get(route('staff.kms.index'))->assertForbidden();
    }

    public function test_public_help_only_exposes_published_public_articles(): void
    {
        $public = $this->makeArticle(['title' => 'Bantuan Publik', 'visibility' => 'publik']);
        $internal = $this->makeArticle(['title' => 'SOP Internal', 'visibility' => 'internal']);
        $draft = $this->makeArticle([
            'title' => 'Bantuan Draft',
            'visibility' => 'publik',
            'status' => 'draft',
            'published_at' => null,
        ]);

        $this->get(route('kms.help'))
            ->assertOk()
            ->assertSee('Bantuan Publik')
            ->assertDontSee('SOP Internal')
            ->assertDontSee('Bantuan Draft');

        $this->get(route('kms.help.show', $public))->assertOk()->assertSee('Bantuan Publik');
        $this->get(route('kms.help.show', $internal))->assertNotFound();
        $this->get(route('kms.help.show', $draft))->assertNotFound();

        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)
            ->get(route('staff.kms.index'))
            ->assertOk()
            ->assertSee('SOP Internal')
            ->assertDontSee('Bantuan Draft');

        $this->actingAs($staff)->get(route('staff.kms.show', $draft))->assertNotFound();
    }

    public function test_marking_article_as_read_is_idempotent_and_read_percentage_is_correct(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $firstStaff = User::factory()->create(['role' => 'staff']);
        $secondStaff = User::factory()->create(['role' => 'staff']);

        $article = $this->makeArticle(['title' => 'SOP Konfirmasi Baca', 'type' => 'sop']);

        $this->actingAs($firstStaff)
            ->post(route('staff.kms.read', $article))
            ->assertRedirect(route('staff.kms.show', $article));

        $this->actingAs($firstStaff)
            ->post(route('staff.kms.read', $article))
            ->assertRedirect(route('staff.kms.show', $article));

        $this->assertSame(1, KnowledgeRead::query()
            ->where('knowledge_article_id', $article->id)
            ->where('user_id', $firstStaff->id)
            ->count());

        $this->actingAs($firstStaff)
            ->get(route('staff.kms.index'))
            ->assertOk()
            ->assertSee('Sudah dibaca');

        $this->actingAs($secondStaff)
            ->get(route('staff.kms.index'))
            ->assertOk()
            ->assertSee('Belum dibaca');

        $this->actingAs($admin)
            ->get(route('admin.kms'))
            ->assertOk()
            ->assertSee('50%')
            ->assertSee('1/2 staf');
    }

    public function test_staff_feedback_can_be_accepted_or_rejected_by_manager(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);

        $article = $this->makeArticle(['title' => 'SOP Masukan']);

        $this->actingAs($staff)
            ->post(route('staff.kms.feedback.store', $article), [
                'message' => 'Langkah ketiga perlu ditambah verifikasi kode pembayaran.',
            ])
            ->assertRedirect(route('staff.kms.show', $article));

        $feedback = KnowledgeFeedback::query()->firstOrFail();
        $this->assertSame('pending', $feedback->status);
        $this->assertSame($staff->id, $feedback->user_id);

        $this->actingAs($staff)
            ->post(route('admin.kms.feedback.review', $feedback), [
                'decision' => 'accepted',
                'review_note' => 'Akan diperbarui pada revisi SOP.',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.kms.feedback.review', $feedback), [
                'decision' => 'accepted',
                'review_note' => 'Akan diperbarui pada revisi SOP.',
            ])
            ->assertRedirect(route('admin.kms.feedback'));

        $feedback->refresh();
        $this->assertSame('accepted', $feedback->status);
        $this->assertSame('Akan diperbarui pada revisi SOP.', $feedback->review_note);
        $this->assertSame($admin->id, $feedback->reviewed_by);
        $this->assertNotNull($feedback->reviewed_at);

        $second = KnowledgeFeedback::factory()->create([
            'knowledge_article_id' => $article->id,
            'user_id' => $staff->id,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.kms.feedback.review', $second), [
                'decision' => 'rejected',
                'review_note' => 'Tidak sesuai kebijakan retur.',
            ])
            ->assertRedirect(route('admin.kms.feedback'));

        $second->refresh();
        $this->assertSame('rejected', $second->status);
        $this->assertSame('Tidak sesuai kebijakan retur.', $second->review_note);
    }

    public function test_article_body_escapes_raw_html_and_scripts(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $article = $this->makeArticle([
            'body' => "# Judul\n\n<script>alert('xss')</script>\n\nTeks aman.",
        ]);

        $response = $this->actingAs($staff)->get(route('staff.kms.show', $article));

        $response->assertOk();
        $response->assertDontSee("<script>alert('xss')</script>", false);
        $response->assertSee('&lt;script&gt;', false);
    }

    public function test_related_sop_component_only_shows_matching_feature(): void
    {
        $this->makeArticle(['title' => 'SOP Konfirmasi Transaksi', 'related_feature' => 'transaksi']);
        $this->makeArticle(['title' => 'SOP Pengajuan Restock', 'related_feature' => 'restock']);

        $html = Blade::render('<x-kms.related feature="transaksi" />');

        $this->assertStringContainsString('SOP Konfirmasi Transaksi', $html);
        $this->assertStringNotContainsString('SOP Pengajuan Restock', $html);

        $empty = Blade::render('<x-kms.related feature="stok" />');
        $this->assertSame('', trim($empty));

        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)
            ->get(route('staff.transaksi'))
            ->assertOk()
            ->assertSee('SOP Konfirmasi Transaksi');

        $this->actingAs($staff)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('SOP Pengajuan Restock');
    }

    public function test_knowledge_seeder_copies_chatbot_faqs_idempotently(): void
    {
        Chatbot::query()->create([
            'queries' => 'jam operasional,jam buka',
            'replies' => "Toko buka 09.00 - 21.00 WIB.\nSenin sampai Minggu.",
        ]);

        $this->seed(KnowledgeSeeder::class);
        $this->seed(KnowledgeSeeder::class);

        $article = KnowledgeArticle::query()
            ->where('type', 'faq')
            ->where('visibility', 'publik')
            ->where('slug', 'faq-jam-operasional')
            ->first();

        $this->assertNotNull($article);
        $this->assertSame(1, KnowledgeArticle::query()->where('slug', 'faq-jam-operasional')->count());
        $this->assertTrue(Chatbot::query()->where('queries', 'jam operasional,jam buka')->exists());
        $this->assertSame(4, KnowledgeCategory::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeArticle(array $overrides = []): KnowledgeArticle
    {
        return KnowledgeArticle::factory()->create(array_merge([
            'knowledge_category_id' => KnowledgeCategory::factory(),
            'type' => 'sop',
            'visibility' => 'internal',
            'status' => 'published',
            'published_at' => now(),
            'related_feature' => null,
            'created_by' => null,
        ], $overrides));
    }
}
