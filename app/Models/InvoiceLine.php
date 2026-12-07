<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceLine extends Model
{
    public const FIELDS = ['description', 'quantity', 'unit_price', 'amount', 'vat_rate'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'unit_price' => 'float', 'amount' => 'float', 'vat_rate' => 'float'];
    }
}
