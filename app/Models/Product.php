<?php

namespace App\Models;

use App\Models\Image;
use App\Models\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Product extends Model
{
    use HasFactory;
    protected $fillable = [
        'name',
        'slugs',
        'price',
        'image',
        'category',
        'description',
        'weight',
        'order',
        'status',
    ];
    // Sent along with the live-search JSON so both renderings of a card agree.
    protected $appends = ['stock_label'];

    // Null means buyable; otherwise the words the shop shows. Set by the admin's product status.
    public function getStockLabelAttribute(): ?string
    {
        return match ((int) $this->status) {
            80 => null,
            98 => 'Sold',
            default => 'Out of Stock',
        };
    }

    public function attributes()
    {
        return $this->hasMany(Attribute::class, 'product_id', 'id');
    }
    public function images(){
        return $this->hasMany(Image::class);
    }

    // One active attribute per size (lowest id). The subquery is correlated to the outer
    // product_id so it only touches the loaded products, not the whole attributes table.
    public function scopeWithSizeVariants($query)
    {
        return $query->with(['attributes' => fn ($q) => $q
            ->whereIn('attributes.id', fn ($sub) => $sub->selectRaw('MIN(a.id)')
                ->from('attributes as a')
                ->whereColumn('a.product_id', 'attributes.product_id')
                ->where('a.status', 80)
                ->groupBy('a.size'))
            ->orderBy('attributes.order')]);
    }
}
