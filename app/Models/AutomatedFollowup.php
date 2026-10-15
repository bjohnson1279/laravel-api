<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutomatedFollowup extends Model
{
    use HasCanonicalSchema;
    use HasFactory, HasUuids;

    protected $table = 'automated_followups';

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'campaign_id',
        'sequence_type',
        'scheduled_date',
        'sent_status',
    ];

    protected $casts = [
        'scheduled_date' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
