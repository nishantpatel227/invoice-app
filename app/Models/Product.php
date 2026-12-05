<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Something the business sells often: added to an invoice line in one click. */
class Product extends Model
{
    public const UNITS = ['hour', 'day', 'item', 'month', 'project', 'word', 'km'];

    protected $fillable = ['team_id', 'name', 'description', 'unit_price', 'unit', 'tax_code', 'is_active'];

    protected $casts = ['unit_price' => 'float', 'is_active' => 'boolean'];

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
