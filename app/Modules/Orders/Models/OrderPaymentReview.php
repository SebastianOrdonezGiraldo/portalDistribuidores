<?php

namespace App\Modules\Orders\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who validated or rejected a payment receipt, when and why.
 *
 * @property int $id
 * @property string $decision
 * @property string|null $note
 */
class OrderPaymentReview extends Model
{
    public const VALIDATED = 'validated';

    public const REJECTED = 'rejected';

    protected $fillable = ['order_id', 'reviewed_by_user_id', 'decision', 'note'];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
