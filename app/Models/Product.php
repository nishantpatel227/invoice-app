<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something the business sells often: added to an invoice line in one click. */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    public const UNITS = ['hour', 'day', 'item', 'month', 'project', 'word', 'km'];

    protected $fillable = ['team_id', 'name', 'description', 'unit_price', 'unit', 'tax_code', 'is_active'];

    protected $casts = ['unit_price' => 'float', 'is_active' => 'boolean'];

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
