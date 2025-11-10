<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Refund extends Model
{
    protected $fillable = [
        'payment_id',
        'refund_number',
        'status',
        'amount',
        'currency',
        'reason',
        'completed_at',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'integer',
        'completed_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'COMPLETED');
    }
}
