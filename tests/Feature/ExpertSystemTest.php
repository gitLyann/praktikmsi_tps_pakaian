<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ExpertConsultation;
use App\Models\ExpertRule;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\ExpertSystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpertSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_open_consultation_start_page(): void
    {
        $this->seed(ExpertSystemSeeder::class);

        $this->get(route('toko.konsultasi.mulai'))
            ->assertOk()
            ->assertSee('Konsultasi Gaya')
            ->assertSee('Outfit ini akan dipakai untuk acara apa?');
    }

    public function test_consultation_wizard_saves_answers_and_returns_matching_recommendation(): void
    {
        $this->seed(ExpertSystemSeeder::class);
        $category = Category::query()->firstOrCreate(['name' => 'Outer']);
        Category::query()->firstOrCreate(['name' => 'Atasan']);
        Category::query()->firstOrCreate(['name' => 'Celana']);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Jaket Hangout Streetwear',
            'type' => 'Jaket',
            'size' => 'L',
            'color' => 'Hitam',
            'price' => 250000,
            'stock' => 10,
            'description' => 'Cocok untuk hangout.',
        ]);

        $this->post(route('toko.konsultasi.jawab'), ['attribute_code' => 'acara', 'value' => 'jalan'])->assertRedirect(route('toko.konsultasi.mulai'));
        $this->post(route('toko.konsultasi.jawab'), ['attribute_code' => 'gaya', 'value' => 'streetwear'])->assertRedirect(route('toko.konsultasi.mulai'));
        $this->post(route('toko.konsultasi.jawab'), ['attribute_code' => 'cuaca', 'value' => 'panas'])->assertRedirect(route('toko.konsultasi.mulai'));
        $this->post(route('toko.konsultasi.jawab'), ['attribute_code' => 'budget', 'value' => '150_300'])->assertRedirect(route('toko.konsultasi.mulai'));
        $this->post(route('toko.konsultasi.jawab'), ['attribute_code' => 'warna', 'value' => 'gelap'])->assertRedirect(route('toko.konsultasi.mulai'));
        $response = $this->post(route('toko.konsultasi.jawab'), ['attribute_code' => 'jenis_kelamin', 'value' => 'pria']);
        $response->assertRedirect(route('toko.konsultasi.hasil'));

        $this->get(route('toko.konsultasi.hasil'))
            ->assertOk()
            ->assertSee('Hasil Konsultasi Gaya')
            ->assertSee('Streetwear santai')
            ->assertSee($product->name)
            ->assertSee('Kenapa rekomendasi ini?');

        $this->assertDatabaseCount('expert_consultations', 1);
        $consultation = ExpertConsultation::query()->first();
        $this->assertNotNull($consultation);
        $this->assertSame('jalan', $consultation->answers['acara'] ?? null);
        $this->assertFalse((bool) $consultation->is_fallback);
        $this->assertGreaterThan(0, (int) $consultation->confidence);
    }

    public function test_fallback_result_is_shown_when_no_rule_matches(): void
    {
        $this->seed(ExpertSystemSeeder::class);
        $category = Category::query()->firstOrCreate(['name' => 'Atasan']);
        Product::create([
            'category_id' => $category->id,
            'name' => 'Kaos Netral Best Seller',
            'type' => 'Kaos',
            'size' => 'M',
            'color' => 'Putih',
            'price' => 99000,
            'stock' => 20,
        ]);

        ExpertRule::query()->update(['is_active' => false]);

        $answers = [
            'acara' => 'harian',
            'gaya' => 'casual',
            'cuaca' => 'panas',
            'budget' => 'lt_150',
            'warna' => 'netral',
            'jenis_kelamin' => 'unisex',
        ];

        $response = $this->withSession(['expert_consultation' => $answers])->get(route('toko.konsultasi.hasil'));
        $response->assertOk();
        $response->assertSee('Belum ada aturan yang cocok persis');
        $response->assertSee('Kaos Netral Best Seller');

        $consultation = ExpertConsultation::query()->latest('id')->first();
        $this->assertNotNull($consultation);
        $this->assertTrue((bool) $consultation->is_fallback);
        $this->assertSame(0, (int) $consultation->confidence);
    }

    public function test_manager_can_open_rules_page_and_staff_is_forbidden(): void
    {
        $this->seed(ExpertSystemSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($admin)->get(route('admin.es.rules.index'))
            ->assertOk()
            ->assertSee('Aturan Pakar')
            ->assertSee('Riwayat Konsultasi');

        $this->actingAs($staff)->get(route('admin.es.rules.index'))->assertForbidden();
    }
}
