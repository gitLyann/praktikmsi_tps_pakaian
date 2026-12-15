<?php

namespace Database\Seeders;

use App\Models\ExpertAttribute;
use App\Models\ExpertOption;
use App\Models\ExpertRule;
use Illuminate\Database\Seeder;

class ExpertSystemSeeder extends Seeder
{
    public function run(): void
    {
        $attributes = [
            [
                'code' => 'acara',
                'name' => 'Acara',
                'question' => 'Outfit ini akan dipakai untuk acara apa?',
                'sort_order' => 1,
                'options' => [
                    ['code' => 'harian', 'label' => 'Santai / harian', 'sort_order' => 1],
                    ['code' => 'kerja', 'label' => 'Kerja / kampus', 'sort_order' => 2],
                    ['code' => 'formal', 'label' => 'Formal / acara resmi', 'sort_order' => 3],
                    ['code' => 'olahraga', 'label' => 'Olahraga / aktif', 'sort_order' => 4],
                    ['code' => 'jalan', 'label' => 'Jalan-jalan / hangout', 'sort_order' => 5],
                ],
            ],
            [
                'code' => 'gaya',
                'name' => 'Gaya',
                'question' => 'Gaya tampilan seperti apa yang kamu inginkan?',
                'sort_order' => 2,
                'options' => [
                    ['code' => 'minimalis', 'label' => 'Minimalis rapi', 'sort_order' => 1],
                    ['code' => 'casual', 'label' => 'Kasual santai', 'sort_order' => 2],
                    ['code' => 'streetwear', 'label' => 'Streetwear', 'sort_order' => 3],
                    ['code' => 'elegan', 'label' => 'Elegan / smart', 'sort_order' => 4],
                    ['code' => 'sporty', 'label' => 'Sporty aktif', 'sort_order' => 5],
                ],
            ],
            [
                'code' => 'cuaca',
                'name' => 'Cuaca',
                'question' => 'Cuaca saat kamu akan memakai outfit ini bagaimana?',
                'sort_order' => 3,
                'options' => [
                    ['code' => 'panas', 'label' => 'Panas / terik', 'sort_order' => 1],
                    ['code' => 'hujan', 'label' => 'Hujan / sejuk', 'sort_order' => 2],
                    ['code' => 'dingin', 'label' => 'Dingin / AC', 'sort_order' => 3],
                ],
            ],
            [
                'code' => 'budget',
                'name' => 'Budget',
                'question' => 'Berapa kisaran budget yang kamu siapkan?',
                'sort_order' => 4,
                'options' => [
                    ['code' => 'lt_150', 'label' => 'Di bawah Rp 150.000', 'sort_order' => 1],
                    ['code' => '150_300', 'label' => 'Rp 150.000 - Rp 300.000', 'sort_order' => 2],
                    ['code' => '300_500', 'label' => 'Rp 300.000 - Rp 500.000', 'sort_order' => 3],
                    ['code' => 'gt_500', 'label' => 'Di atas Rp 500.000', 'sort_order' => 4],
                ],
            ],
            [
                'code' => 'warna',
                'name' => 'Warna',
                'question' => 'Preferensi warna yang kamu suka?',
                'sort_order' => 5,
                'options' => [
                    ['code' => 'netral', 'label' => 'Netral (hitam/putih/abu/cream)', 'sort_order' => 1],
                    ['code' => 'gelap', 'label' => 'Gelap (navy/hitam/cokelat tua)', 'sort_order' => 2],
                    ['code' => 'terang', 'label' => 'Terang / cerah', 'sort_order' => 3],
                    ['code' => 'earth', 'label' => 'Earth tone (cokelat/hijau/beige)', 'sort_order' => 4],
                ],
            ],
            [
                'code' => 'jenis_kelamin',
                'name' => 'Preferensi Gaya',
                'question' => 'Preferensi gaya pakaian yang ingin ditampilkan?',
                'sort_order' => 6,
                'options' => [
                    ['code' => 'pria', 'label' => 'Gaya pria', 'sort_order' => 1],
                    ['code' => 'wanita', 'label' => 'Gaya wanita', 'sort_order' => 2],
                    ['code' => 'unisex', 'label' => 'Unisex / bebas', 'sort_order' => 3],
                ],
            ],
        ];

        foreach ($attributes as $attr) {
            $attribute = ExpertAttribute::query()->updateOrCreate(
                ['code' => $attr['code']],
                [
                    'name' => $attr['name'],
                    'question' => $attr['question'],
                    'sort_order' => $attr['sort_order'],
                    'is_active' => true,
                ]
            );

            foreach ($attr['options'] as $opt) {
                ExpertOption::query()->updateOrCreate(
                    ['expert_attribute_id' => $attribute->id, 'code' => $opt['code']],
                    ['label' => $opt['label'], 'sort_order' => $opt['sort_order']]
                );
            }
        }

        $rules = [
            ['name' => 'Kasual Harian Panas', 'priority' => 90, 'cf' => 0.90, 'conditions' => ['acara' => 'harian', 'gaya' => 'casual', 'cuaca' => 'panas'], 'conclusion' => ['style' => 'Kasual santai adem', 'categories' => ['Atasan', 'Celana'], 'color_tone' => 'terang/netral', 'tip' => 'Pilih atasan ringan dan celana santai yang nyaman untuk cuaca panas.']],
            ['name' => 'Kerja Minimalis Rapi', 'priority' => 95, 'cf' => 0.92, 'conditions' => ['acara' => 'kerja', 'gaya' => 'minimalis'], 'conclusion' => ['style' => 'Smart minimalis', 'categories' => ['Atasan', 'Celana'], 'color_tone' => 'netral', 'tip' => 'Padukan atasan polos dengan celana rapi untuk tampilan profesional.']],
            ['name' => 'Kerja Elegan', 'priority' => 93, 'cf' => 0.90, 'conditions' => ['acara' => 'kerja', 'gaya' => 'elegan'], 'conclusion' => ['style' => 'Elegan profesional', 'categories' => ['Atasan', 'Celana', 'Outer'], 'color_tone' => 'netral/gelap', 'tip' => 'Tambahkan outer rapi untuk kesan profesional yang lebih kuat.']],
            ['name' => 'Formal Resmi', 'priority' => 98, 'cf' => 0.95, 'conditions' => ['acara' => 'formal', 'gaya' => 'elegan'], 'conclusion' => ['style' => 'Formal elegan', 'categories' => ['Atasan', 'Celana', 'Outer'], 'color_tone' => 'gelap/netral', 'tip' => 'Pilih warna netral atau gelap dengan potongan rapi untuk acara resmi.']],
            ['name' => 'Formal Minimalis', 'priority' => 94, 'cf' => 0.90, 'conditions' => ['acara' => 'formal', 'gaya' => 'minimalis'], 'conclusion' => ['style' => 'Formal minimalis', 'categories' => ['Atasan', 'Celana'], 'color_tone' => 'netral', 'tip' => 'Gunakan siluet bersih dan warna netral agar tetap formal tanpa berlebihan.']],
            ['name' => 'Hangout Streetwear', 'priority' => 92, 'cf' => 0.90, 'conditions' => ['acara' => 'jalan', 'gaya' => 'streetwear'], 'conclusion' => ['style' => 'Streetwear santai', 'categories' => ['Atasan', 'Outer', 'Celana'], 'color_tone' => 'gelap/kontras', 'tip' => 'Layer outer dengan atasan santai untuk look streetwear yang standout.']],
            ['name' => 'Hangout Kasual', 'priority' => 88, 'cf' => 0.88, 'conditions' => ['acara' => 'jalan', 'gaya' => 'casual'], 'conclusion' => ['style' => 'Kasual hangout', 'categories' => ['Atasan', 'Celana'], 'color_tone' => 'bebas', 'tip' => 'Pilih kombinasi atasan dan celana yang nyaman untuk jalan santai.']],
            ['name' => 'Cuaca Hujan Outer', 'priority' => 85, 'cf' => 0.86, 'conditions' => ['cuaca' => 'hujan', 'gaya' => 'casual'], 'conclusion' => ['style' => 'Kasual hangat', 'categories' => ['Outer', 'Atasan', 'Celana'], 'color_tone' => 'gelap/earth', 'tip' => 'Pakai outer atau layer tambahan agar tetap nyaman saat hujan/sejuk.']],
            ['name' => 'Dingin Layering', 'priority' => 87, 'cf' => 0.88, 'conditions' => ['cuaca' => 'dingin'], 'conclusion' => ['style' => 'Layering hangat', 'categories' => ['Outer', 'Atasan', 'Celana'], 'color_tone' => 'netral/gelap', 'tip' => 'Gunakan outer sebagai layer utama saat cuaca dingin atau ruangan ber-AC.']],
            ['name' => 'Olahraga Sporty', 'priority' => 96, 'cf' => 0.93, 'conditions' => ['acara' => 'olahraga', 'gaya' => 'sporty'], 'conclusion' => ['style' => 'Sporty aktif', 'categories' => ['Atasan', 'Celana'], 'color_tone' => 'terang/kontras', 'tip' => 'Pilih atasan dan celana yang fleksibel untuk bergerak aktif.']],
            ['name' => 'Budget Hemat Harian', 'priority' => 80, 'cf' => 0.82, 'conditions' => ['budget' => 'lt_150', 'acara' => 'harian'], 'conclusion' => ['style' => 'Hemat tetap rapi', 'categories' => ['Atasan', 'Aksesori'], 'color_tone' => 'netral', 'tip' => 'Fokus pada atasan basic yang mudah dipadu-padankan dengan budget hemat.']],
            ['name' => 'Budget Menengah Kerja', 'priority' => 83, 'cf' => 0.84, 'conditions' => ['budget' => '150_300', 'acara' => 'kerja'], 'conclusion' => ['style' => 'Kerja smart budget', 'categories' => ['Atasan', 'Celana'], 'color_tone' => 'netral', 'tip' => 'Pilih satu atasan rapi dan celana netral untuk kebutuhan kerja/kampus.']],
            ['name' => 'Earth Tone Santai', 'priority' => 78, 'cf' => 0.82, 'conditions' => ['warna' => 'earth', 'gaya' => 'casual'], 'conclusion' => ['style' => 'Earth tone casual', 'categories' => ['Atasan', 'Celana', 'Outer'], 'color_tone' => 'earth', 'tip' => 'Warna earth tone mudah dipadukan dan memberi kesan hangat.']],
            ['name' => 'Wanita Elegan Formal', 'priority' => 91, 'cf' => 0.89, 'conditions' => ['jenis_kelamin' => 'wanita', 'acara' => 'formal'], 'conclusion' => ['style' => 'Elegan feminin', 'categories' => ['Atasan', 'Celana', 'Outer'], 'color_tone' => 'netral/terang', 'tip' => 'Pilih atasan berpotongan rapi dengan warna lembut untuk kesan elegan.']],
            ['name' => 'Pria Streetwear Jalan', 'priority' => 89, 'cf' => 0.88, 'conditions' => ['jenis_kelamin' => 'pria', 'acara' => 'jalan', 'gaya' => 'streetwear'], 'conclusion' => ['style' => 'Streetwear pria', 'categories' => ['Outer', 'Atasan', 'Celana'], 'color_tone' => 'gelap/kontras', 'tip' => 'Kombinasikan outer dengan atasan simple dan celana santai.']],
        ];

        foreach ($rules as $rule) {
            ExpertRule::query()->updateOrCreate(
                ['name' => $rule['name']],
                [
                    'conditions' => $rule['conditions'],
                    'conclusion' => $rule['conclusion'],
                    'cf' => $rule['cf'],
                    'is_active' => true,
                    'priority' => $rule['priority'],
                ]
            );
        }
    }
}
