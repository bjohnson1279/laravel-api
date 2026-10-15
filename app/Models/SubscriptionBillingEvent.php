<?php
// Generated scalar mapping. SQL commands own business writes.
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\HasCanonicalSchema;
class SubscriptionBillingEvent extends Model {
    use HasCanonicalSchema;
    protected $table = 'subscription_billing_events';
    protected $guarded = ['*'];
}
