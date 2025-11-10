<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'payment_number',
        'status',
        'amount',
        'currency',
        'idempotency_key',
        'authorized_at',
        'captured_at',
        'voided_at',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'integer',
        'authorized_at' => 'datetime',
        'captured_at' => 'datetime',
        'voided_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function refunds()
    {
        return $this->hasMany(Refund::class);
    }

    public function scopeAuthorized($query)
    {
        return $query->where('status', 'AUTHORIZED');
    }

    public function scopeCaptured($query)
    {
        return $query->where('status', 'CAPTURED');
    }

    public function totalRefunded(): int
    {
        return $this->refunds()->where('status', 'COMPLETED')->sum('amount');
    }

    public function canBeRefunded(): bool
    {
        return in_array($this->status, ['CAPTURED', 'REFUNDED']) && 
               $this->totalRefunded() < $this->amount;
    }
}
