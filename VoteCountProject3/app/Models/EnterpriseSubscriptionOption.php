<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EnterpriseSubscriptionOption extends Model
{
    use HasFactory, HasUuid;

    protected $table = 'enterprise_subscription_options';

    protected $fillable = [
        'uuid',
        'slug',
        'name',
        'description',
        'pricing_type',
        'price',
        'unit_label',
        'max_quantity',
        'quota_key',
        'quota_increment',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'max_quantity' => 'integer',
        'quota_increment' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}
