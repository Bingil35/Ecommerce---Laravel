<?php

namespace App\Events;

class CustomerReviewModerated
{
    public function __construct(public string $reviewId, public string $status) {}
}
