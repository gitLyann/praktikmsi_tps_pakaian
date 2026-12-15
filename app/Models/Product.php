<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    // Menghubungkan ke tabel 'products' yang sudah ada di phpMyAdmin
    protected $table = 'products';

    protected $fillable = [
        'category_id',
        'name',
        'type',
        'size',
        'color',
        'image',
        'description',
        'price',
        'cost_price',
        'stock',
    ];

    protected $casts = [
        'price' => 'float',
        'cost_price' => 'float',
        'stock' => 'integer',
    ];

    // Relasi ke Kategori
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    // Relasi ke daftar favorit produk
    public function favorites()
    {
        return $this->hasMany(Favorite::class);
    }

    // Relasi ke penawaran pemasok untuk produk ini
    public function productSuppliers()
    {
        return $this->hasMany(ProductSupplier::class);
    }

    // Relasi ke pemasok yang bisa memasok produk ini
    public function suppliers()
    {
        return $this->belongsToMany(Supplier::class, 'product_suppliers');
    }

    // Relasi ke rekomendasi restock DSS untuk produk ini
    public function restockRecommendations()
    {
        return $this->hasMany(DssRestockRecommendation::class);
    }

    // Relasi ke keranjang
    public function cartItems()
    {
        return $this->hasMany(Cart::class);
    }

    // Relasi ke baris detail transaksi (dipakai menghitung jumlah terjual)
    public function transactionDetails()
    {
        return $this->hasMany(TransactionDetail::class);
    }

    // Path gambar relatif terhadap folder public, atau null bila produk belum punya foto
    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset($this->image) : null;
    }
}
