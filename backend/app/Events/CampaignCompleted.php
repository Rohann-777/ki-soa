<?php

namespace App\Events;

use App\Models\Batch;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Un lot (campagne) vient d'être clôturé.
 */
class CampaignCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Batch $batch) {}
}
