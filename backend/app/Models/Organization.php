<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'email',
        'status',
        'wallet_balance',
        'has_sms',
        'has_call_transfer',
        'has_caller_memory',
        'max_concurrent_calls',
    ];

    protected function casts(): array
    {
        return [
            'wallet_balance' => 'decimal:4',
            'has_sms' => 'boolean',
            'has_call_transfer' => 'boolean',
            'has_caller_memory' => 'boolean',
            'max_concurrent_calls' => 'integer',
        ];
    }

    public function agents(): HasMany
    {
        return $this->hasMany(Agent::class);
    }

    public function callTransactions(): HasMany
    {
        return $this->hasMany(CallTransaction::class);
    }

    public function packagePurchases(): HasMany
    {
        return $this->hasMany(PackagePurchase::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }
}
