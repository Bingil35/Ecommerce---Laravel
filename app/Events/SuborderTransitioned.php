<?php

namespace App\Events;

class SuborderTransitioned
{
    public function __construct(public string $suborderId, public string $from, public string $to) {}
}
